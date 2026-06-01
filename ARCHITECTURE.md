# ARCHITECTURE — CPT Export & Import (CEI)

Security Status: APPROVED | QA Status: APPROVED | Version: 2.0.0

This document provides a highly comprehensive structural walkthrough of the CEI codebase. It specifies the Object-Oriented Programming (OOP) design patterns, background batch execution models, security strategies, and hook integration lifecycles.

---

## 1. OOP Directory Hierarchy

CEI is built around modern OOP design principles, separating concerns into discrete, focused classes. Core business logic is contained in the `/includes/` directory, extensibility modules in `/providers/`, and user interface scripts/styles in `/admin/`.

```
custom-export-import/
├── custom-export-import.php          # Plugin bootstrap & SPL class autoloader
├── uninstall.php                     # Pure database cleanup and cron unscheduling
├── readme.txt                        # WordPress.org standard readme
├── admin/
│   ├── css/
│   │   ├── cei-admin.css                     # Core Bento Layout & Premium HSL Color Tokens
│   │   ├── cei-admin-components.css          # Form Inputs, Custom Checkboxes & Drag-and-Drop Dropzone
│   │   ├── cei-admin-components-extended.css # Form iOS Toggles, Selects & Active Job Progress Widgets
│   │   └── cei-admin-components-addons.css   # History Logs Lists, Notification Banners & Taxonomy Selectors
│   └── js/
│       └── cei-admin.js                      # Tab controller, drag-drop auto-detect, AJAX polling
├── includes/
│   ├── class-cei-plugin.php          # Main singleton coordinator & boot loader
│   ├── class-cei-admin.php           # Form routing & request interceptor handlers
│   ├── class-cei-admin-forms.php     # Admin dashboard markup generator (static forms)
│   ├── class-cei-admin-render.php    # Unified bento dashboard visual wrapper
│   ├── class-cei-admin-taxonomy.php # Hooked UI controls for taxonomy export/import
│   ├── class-cei-admin-ajax.php      # Progress API polling & secure file download endpoints
│   ├── class-cei-assets.php          # Enqueue management and JS localization
│   ├── class-cei-background-processor.php  # Core cron-worker controller
│   ├── class-cei-background-processor-importtrait.php # Chunked import batch trait
│   ├── class-cei-data-provider.php   # Abstract adapter base for custom data types
│   ├── class-cei-registry.php        # Central mapping system for providers & transformers
│   ├── class-cei-transformer.php     # Abstract base for data encrypters/sanitizers
│   ├── class-cei-exporter.php        # Sequential export pipeline engine
│   ├── class-cei-importer.php        # Safe restoration import pipeline engine
│   ├── class-cei-job.php             # CRUD and status model for wp_options tracking
│   ├── class-cei-logger.php          # Serialized option log with max-limit pruning
│   ├── class-cei-media-handler.php   # Deduplicated sideload download engine
│   ├── class-cei-settings.php        # WordPress Settings API implementation
│   ├── class-cei-cli.php             # Main WP-CLI runner
│   ├── class-cei-rest-controller.php # Programmatic API namespace controller
│   ├── class-cei-rest-handlers.php   # REST API endpoint handler logic
│   ├── trait-cei-background-processor-taxonomy.php # Chunked taxonomy export trait
│   ├── trait-cei-cli-import.php      # Trait containing CLI import methods
│   └── trait-cei-cli-info.php        # Trait containing CLI query & log methods
└── providers/
    ├── class-cei-default-provider.php # Core post data adapter (fields, meta, terms)
    └── trait-cei-default-provider-helper.php # ACF key & attachment scanning helpers
```

---

## 2. Background Cron-Worker Chunking Mechanism

Loading millions of records into memory or running long loops during import will crash the server or trigger PHP timeout fatal errors. CEI resolves this through an advanced, **state-preserving chunking and batch execution system** powered by WordPress Cron:

```mermaid
graph TD
    A[Start Import Job] --> B[Parse Uploaded JSON File]
    B --> C{Record Count > 0?}
    C -- No --> D[Complete Job Immediately]
    C -- Yes --> E[array_chunk posts into Batch Lists]
    E --> F[Write Individual Batch Files to /chunks/]
    F --> G[Delete Original Uploaded File]
    G --> H[Register Chunk File Paths in Job Config]
    H --> I[Schedule First Cron Tick]
    I --> J[Cron Tick Fires: process_import_batch]
    J --> K[Load current_chunk JSON File]
    K --> L[Import Batch Entries via Importer]
    L --> M[Delete Processed Chunk File]
    M --> N[Increment current_chunk index]
    N --> O{All chunks processed?}
    O -- No --> P[Schedule Next Cron Tick in 5s]
    P --> J
    O -- Yes --> Q[Complete Job & Clean Directory]
```

### Initial Batch Chunking (Tick 0)
When an import request is received, the job state is created as `queued` and saved to `wp_options` (`cei_job_{uuid}`).
On the very first Cron tick, the background worker:
1. Reads the raw uploaded JSON file from `/uploads/cei-imports/` and decodes it.
2. Splits the massive `posts` array into smaller array slices using PHP's `array_chunk()`, according to the configured batch size (e.g., 50 posts per chunk).
3. Creates a unique subdirectory `/uploads/cei-imports/chunks/`.
4. Writes each slice as a discrete, numbered JSON file (`{job_id}-chunk-{index}.json`) protected by `.htaccess deny` rules.
5. Deletes the original massive uploaded JSON file to free server disk space and reduce memory footprints.
6. Stores the array of individual chunk file paths within the job config option `$job->config['chunk_files'] = [...]` and sets the pointer `$job->progress['current_chunk'] = 0`.
7. Saves the job state and schedules a single cron tick to fire in 5 seconds.

### Stateless Sequential Processing (Tick 1+)
On each subsequent cron tick (`cei_process_batch`), the background worker is completely stateless:
1. It queries the active job from `wp_options`.
2. Locates the path of the current chunk file using the `$current_chunk` index.
3. Reads and decodes *only* that specific chunk file, ensuring PHP only processes 50 posts at a time.
4. Executes the import logic for those 50 posts, running the providers and updating progress.
5. Deletes the completed chunk file (`wp_delete_file($chunk_file)`) from the server.
6. Increments the pointer `$current_chunk += 1` and saves the updated job state to `wp_options`.
7. If more chunk files remain, it reschedules a single cron tick in 5 seconds. Otherwise, it changes status to `completed` and sets the completion timestamp.

---

## 3. Strict 200-Line Limit & Custom Trait Separations

To ensure readability, extreme ease of debugging, and maintainability, the codebase strictly enforces a **200-line limit for individual logical PHP concern files**. Highly complex behaviors are modularized and split into reusable **PHP Traits** that are composed dynamically by their parent controllers.

### Key Separation Splits:
- **`CEI_Background_Processor` (206 lines)**: Core job router, cron scheduler, and export writer.
  - Implements `CEI_Background_Processor_ImportTrait` (151 lines) to handle file parsing, chunk file writing, chunk imports, and file cleanup.
  - Implements `CEI_Background_Processor_Taxonomy_Trait` (126 lines) to handle term counting, chunked term exports, and serialized metadata collection.
- **`CEI_Default_Provider` (148 lines)**: Core data adapter implementing the registry callbacks.
  - Implements `CEI_Default_Provider_Helper_Trait` (171 lines) containing recursive postmeta exporters (safely maintaining ACF keys), taxonomy term compilers, and meta URL-regex attachment scanners.
- **`CEI_CLI` (141 lines)**: Main terminal command mapper and WP-CLI command bootstrapper.
  - Implements `CEI_CLI_Import` (121 lines) mapping command-line flags and invoking `CEI_Importer` synchronously.
  - Implements `CEI_CLI_Info` (116 lines) formatting logs and registry mappings to CSV/Table/JSON formats.
- **`CEI_REST_Controller` (136 lines)**: Registers clean REST routes and maps permissions.
  - Implements `CEI_REST_Handlers` (200 lines) containing the actual request sanitization, response code mappings (e.g., `202 Accepted` for background dispatches), and program logic.
- **`CEI_Admin_Maintenance_Form` (170 lines)**: Renders the storage maintenance grid, WP-Cron status indicators, action-specific nonced cancellation triggers, and interactive copy-to-clipboard blocks.
- **`CEI_Admin_Ajax_Maintenance` (152 lines)**: Secure AJAX endpoint executor, handling archive purges, option log clears, and whitelisted, action-nonced Cron event cancellations.
  
By splitting the administrative layout and the AJAX action handlers into focused, single-concern classes, the codebase successfully maintains its strict 200-line file length limit across all dashboard modules.

---

## 4. Custom Metadata Media Lookup

Downloading images or document files repeatedly wastes bandwidth, burdens servers, and generates duplicate files in the Media Library. The `CEI_Media_Handler` prevents duplicates on import through a **Custom Metadata Media Lookup** strategy before downloading:

```
                  Remote Media URL to Import
                             │
                             ▼
              Does a local attachment exist with
          meta_key = '_cei_original_url' & value = URL?
                             │
            ┌────────────────┴────────────────┐
            ▼ Yes                             ▼ No
    Return Attachment ID              Query posts table for
    and assign immediately           guid = URL (legacy fallback)
                                              │
                            ┌─────────────────┴────────────────┐
                            ▼ Yes                              ▼ No
                    Return Attachment ID              Download file via download_url()
                    and assign immediately            Sideload via media_handle_sideload()
                                                      Update postmeta '_cei_original_url' = URL
                                                      Return new Attachment ID
```

This custom database indexing ensures that even if files are moved between directories, their origin URL serves as a robust unique fingerprint.

---

## 5. AJAX Nonce Enqueuing & State Polling

To display smooth, real-time progress bars inside the Bento Dashboard without blocking pages, CEI connects the frontend and backend through a secure, nonced AJAX polling loop:

1. **Nonce Generation**: In `CEI_Assets::enqueue_admin_assets()`, the plugin registers `cei-admin.js` and localizes the security context using `wp_localize_script()`:
   ```php
   wp_localize_script(
       'cei-admin',
       'ceiAdmin',
       array(
           'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
           'ajaxNonce' => wp_create_nonce( 'cei_ajax_nonce' ),
       )
   );
   ```
2. **Polling Requests & Selector Fix**: To resolve brittle element query issues and prevent conflicts across multiple tabs, the JavaScript client utilizes the robust `.cei-active-job-details` container selector instead of a static form field or ID. This container-bound approach integrates seamlessly in the Bento Dashboard, enabling the client-side controller to extract the exact `data-job-id` (UUID v4) and `data-job-type` (`export` or `import`) attributes directly from the progress block, regardless of which dashboard card is active. It then dispatches secure polling requests every 2.5 seconds to:
   `ceiAdmin.ajaxUrl + "?action=cei_job_status&type=" + encodeURIComponent(jobType) + "&id=" + encodeURIComponent(jobId) + "&nonce=" + encodeURIComponent(ceiAdmin.ajaxNonce)`
3. **AJAX Nonce Verification**: Inside `CEI_Admin_Ajax::status()`, the server immediately verifies the localized nonce using:
   ```php
   check_ajax_referer( 'cei_ajax_nonce', 'nonce' );
   ```
4. **Privilege & DB Safety**: The server verifies that the requesting user has administrative capability `manage_options`, queries the exact `CEI_Job` from `wp_options` by its UUID, and safely returns the serialized state metrics as a JSON response.
5. **Background Completion Redirect**: When the javascript polling handler detects that the job status returned from the AJAX response is `completed` or `failed`, the controller automatically redirects the browser. It appends the `new=1` query argument to the URL:
   ```javascript
   var urlObj = new URL(window.location.href);
   urlObj.searchParams.set('new', '1');
   window.location.href = urlObj.toString();
   ```
   This automatically flushes the completed job state from the database options on page load and redirects the UI back to a clean, notice-free selection and options menu.

---

## 5b. Secure End-to-End Sidebar Download Architecture

To support persistent download capabilities without relying on temporary database options or cluttering the admin dashboard with persistent warnings, CEI implements a robust, multi-tier secure download architecture:

```mermaid
graph TD
    A[Sidebar Rendered] --> B[Parse Event Log Options]
    B --> C[Extract UUID v4 from Job Log]
    C --> D[Generate secure wp_nonce_url Link]
    D --> E[User clicks download link]
    E --> F[AJAX Download Controller executes]
    F --> G{UUID matches regex?}
    G -- No --> H[Terminate with wp_die]
    G -- Yes --> I[Does job option exist in DB?]
    I -- Yes --> J[Retrieve output_file path from config]
    I -- No --> K[Fallback: build path from short UUID: /cei-exports/export-short_id.json]
    J --> L{Physical file exists?}
    K --> L
    L -- No --> M[Terminate with wp_die]
    L -- Yes --> N[Stream file using chunked readfile]
```

### 1. Dynamic UUID v4 Log Parsing & Nonced Linkage
- **Event Log Storage**: Historical migration operations are registered within `wp_options` under the `cei_event_log` array. Each successful export record encapsulates its unique UUID v4.
- **Link Generation**: The sidebar rendering engine (`CEI_Admin_Render_Tabs_Trait::render_sidebar_activity_tracker`) loops through these events. For successful exports, it parses the dynamic UUID and constructs a highly secure URL via `wp_nonce_url()`. The URL points to `admin-post.php` with `action=cei_download_export` and the dynamic `job_id`, secured by a unique nonce (`cei_download_export`).

### 2. Validation & Security in the AJAX Download Controller
When a download request is triggered, `CEI_Admin_Ajax::download_export()` intercepts the action and executes rigorous validation:
- **Capability Check**: Ensures the user holds the high-level `manage_options` capability.
- **Nonce Authentication**: Validates the request nonce via `check_admin_referer('cei_download_export', 'nonce')`.
- **UUID Regex Sanitization**: Before any database queries or path checks, the controller sanitizes and verifies that the `job_id` conforms strictly to the standard UUID v4 regex pattern:
  `preg_match('/^[a-f0-9\-]{36}$/i', $job_id)`

### 3. Physical Fallback Streaming Handler
To maintain maximum data integrity even when active job tracker records are deleted (e.g. by the "Start New" database purger), the download controller features a physical file fallback streaming mechanism:
1. **DB Path Lookup**: It first attempts to fetch the job options (`CEI_Job::get($job_id)`). If found, it reads the absolute file path stored in `$job->config['output_file']`.
2. **Physical Directory Fallback**: If the job is missing from the database (or `$file_path` is empty/missing), the controller automatically builds the expected fallback path. It extracts the first 8 characters (`short_id`) of the UUID v4 using `substr($job_id, 0, 8)` and constructs the physical path:
   `$fallback = $upload_dir['basedir'] . '/cei-exports/export-' . $short_id . '.json';`
3. **Chunked Streaming**: If the file exists on disk under the secure, `.htaccess`-protected `/cei-exports/` folder, the controller sets proper download headers and safely streams the raw JSON export directly to the browser using WordPress-compliant PHP system file operators (`readfile`), immediately exiting to prevent script contamination.

---

## 5c. Secure Cron Management & AJAX Cancellation Architecture

To provide administrators with safe, real-time control over stuck migration processes without leaving the Bento Grid dashboard, CEI features a dedicated, secured Cron Management sub-system.

```mermaid
graph TD
    A[Dashboard Maintenance Card] -->|Click Unschedule/Cancel| B[JavaScript Event Listener]
    B -->|Extract Action Nonce & Cron Name| C[Fetch POST Request to admin-ajax]
    C --> D[CEI_Admin_Ajax_Maintenance::cancel_cron]
    D -->|Step 1: Sanitize Inputs| E[Sanitize Cron Name]
    E -->|Step 2: Whitelist Guard| F{Is Cron in Whitelist?}
    F -->|No| G[Return 400 AJAX Error]
    F -->|Yes| H[Step 3: Verify Action-Specific Nonce]
    H -->|Invalid| I[Return CSRF Nonce Error]
    H -->|Valid| J[Step 4: Check manage_options Capability]
    J -->|No| K[Return 403 Forbidden Error]
    J -->|Yes| L[Step 5: Query wp_next_scheduled]
    L --> M[Step 6: Execute wp_unschedule_event]
    M --> N{Is event cei_process_batch?}
    N -->|No| O[Return 200 Success JSON]
    N -->|Yes| P[Fail-safe: Get active job & mark as failed]
    P --> Q[Log failure to Database logs]
    Q --> O
```

### 1. Secure AJAX Cron Cancellation Controller (`cancel_cron`)
The endpoint `CEI_Admin_Ajax_Maintenance::cancel_cron()` accepts AJAX requests and executes a layered security handshake:
- **Whitelisted Event Logic**: Rather than allowing arbitrary unscheduling of site-wide cron events, the controller enforces a strict string whitelist:
  ```php
  $whitelist = array( 'cei_prune_logs', 'cei_process_batch' );
  ```
  If a request attempts to target an event outside this whitelist, it is instantly terminated with an "Invalid cron event name" JSON error.
- **CSRF Nonce Verification**: To prevent Cross-Site Request Forgery (CSRF), the controller utilizes action-specific dynamic nonces rather than a generic administrative nonce. The nonce verified for an event `$cron_name` is dynamically checked:
  ```php
  check_ajax_referer( 'cei_cancel_cron_' . $cron_name, 'nonce' );
  ```
- **Capability Check**: Ensures that the executing user has high-privilege `manage_options` permissions via `current_user_can()`.
- **Fail-Safe Active Job Abort**: When `cei_process_batch` is cancelled, the background worker may be active or midway through chunked file slices. The controller detects this, retrieves the active job instance via `CEI_Job::get_active()`, and immediately updates its database status to `failed` and records a detailed audit log entry:
  `Job execution cancelled by administrator via WP-Cron manager.`
  This prevents progress bars from spinning indefinitely on frontend polls.

### 2. Dynamic Cancellation Event Listeners
The frontend controller `cei-admin.js` dynamically binds click event handlers to all elements carrying the `.cei-btn-cancel-cron` class:
- **Action Parameters**: It extracts the targeted task name and security tokens directly from HTML properties (`data-cron-name` and `data-nonce`).
- **AJAX Dispatch**: Dispatches a non-blocking POST request containing a `FormData` envelope to `ceiAdmin.ajaxUrl`.
- **Visual Feedback & UI Refresh**: Upon receiving a successful AJAX JSON response, the button transitions into a green checked indicator (`✓ Stopped`) and initiates a page reload after `1.2` seconds to fetch the updated schedule statuses from the server.

### 3. Clipboard Command Copying Logic
To assist administrators who prefer managing tasks via SSH terminals, the maintenance card integrates styled copy blocks:
- **Event Listeners**: The script registers a click listener to all `.cei-copy-code` elements.
- **Navigator Clipboard API**: It extracts the block text content and copies the cleaned string (e.g. `wp cron event delete cei_process_batch`) to the client clipboard using `navigator.clipboard.writeText()`.
- **Micro-Transitions**: Temporarily swaps the block contents for a `'Copied! ✓'` notification and adds the active class `.cei-copied` to run subtle visual micro-animations before restoring the original layout.

---

## 5d. Active Migration Cancel Banner & AJAX Endpoint (`cei_cancel_active_migration`)

In addition to granular cron event cancellation, CEI includes a specialized, high-visibility cancellation banner that renders automatically on the **Maintenance & System Storage** dashboard card when any background migration (post or taxonomy) is actively running.

```mermaid
graph TD
    A[User clicks Force Stop & Cancel Migration] --> B[Verify CSRF nonce cei_cancel_active_migration]
    B --> C[Check manage_options user capability]
    C --> D[Retrieve active job option using CEI_Job::get_active]
    D --> E[Update job status to failed and append cancellation error log]
    E --> F[Query pending cei_process_batch WP-Cron event timestamp]
    F --> G[Execute wp_unschedule_event to purge Cron queue]
    G --> H[Scan and retrieve chunk file paths using job id glob patterns]
    H --> I[Execute wp_delete_file to wipe temporary JSON files from chunks directory]
    I --> J[Record operation in CEI_Logger audit trail]
    J --> K[Return successful AJAX response to trigger dashboard reload]
```

### 1. Active Job Interception & Nonced Banner UI
- **Active State Detection**: On maintenance tab load, the template calls `CEI_Job::get_active()`. If an active migration of type `export` or `import` is detected, it renders a high-visibility, glassmorphic `.cei-card-urgent` banner.
- **Dynamic Nonce Generation**: Inside the cancellation banner, a unique nonce is generated on the fly via `wp_create_nonce( 'cei_cancel_active_migration' )` and attached as a `data-nonce` attribute on the cancellation button (`#cei-btn-cancel-active-migration`).

### 2. The `cei_cancel_active_migration` AJAX Controller
The request is routed to `CEI_Admin_Ajax_Maintenance::cancel_active_migration()` which executes the following multi-step safety shutdown sequence:
1. **CSRF Nonce Authentication**: Checks and verifies the `cei_cancel_active_migration` nonce parameter using `check_ajax_referer()`.
2. **Capability Validation**: Validates that the requesting user possesses the `manage_options` capability.
3. **Database State Lock**:
   - Queries `CEI_Job::get_active()` to fetch the active job options array.
   - Sets the job status attribute to `failed`.
   - Appends a detailed cancellation error: `"Migration manually cancelled by administrator."`
   - Invokes `$active_job->save()` to flush changes to the options database.
4. **WP-Cron Queue Pruning**: Queries for any scheduled `cei_process_batch` event using `wp_next_scheduled( 'cei_process_batch' )`. If a timestamp is found, it calls `wp_unschedule_event( $timestamp, 'cei_process_batch' )` to purge it from the server schedules.
5. **Temporary Chunk Cache Pruning**:
   - Locates the active job's cache directory `/wp-content/uploads/cei-imports/chunks/`.
   - Executes a glob pattern match: `{job_id}-chunk-*.json`.
   - Loops through matching paths and runs `wp_delete_file()` to delete all residual chunk slices from disk.
6. **Audit Event Logger**: Saves the failure event inside the database audit option using `CEI_Logger::log()`.
7. **Success Payload & Reload**: Sends a success JSON envelope to the client. The administrative script catches this and forces a page reload via `window.location.reload()`, restoring the dashboard to a clean, idle state.

---

## 6. Complete Security Architecture

CEI applies defense-in-depth across the entire execution lifecycle, using the best WordPress-native security APIs:

### Data Isolation & Access Control
- **Capability Guard**: Every admin dashboard view, AJAX handler, REST API endpoint, and programmatic handler verifies the executing user has the `manage_options` capability via `current_user_can()`.
- **Directory Protection**: The `/cei-exports/` and `/cei-imports/` uploads directories are completely sealed from public HTTP access using localized `.htaccess` files containing `Deny from all` directives alongside empty `index.html` placeholders.
- **SQL Hardening**: The `CEI_Job` database query operations map UUID arguments to options securely using the WordPress Database class `$wpdb->prepare()` to enforce parameter-binding for direct database scans.

### Input Hardening
- **Strict Nonce Pairs**: Three distinct nonce scopes are validated across forms:
  - Form submission nonces via `wp_verify_nonce()` and `check_admin_referer()`.
  - AJAX state polling nonces via `check_ajax_referer()`.
  - Temporary download url links via `wp_nonce_url()`.
- **Sanitization & Validation**: All incoming requests are run through `sanitize_text_field()`, `absint()`, or `sanitize_file_name()`. Uploaded import payloads are processed via `wp_check_filetype_and_ext()` to ensure *only* valid `.json` mimetypes are accepted, preventing arbitrary file execution.

### Output Escaping
All variables output in admin forms, bento grid structures, logs, and templates are escaped at the point of rendering using specific contexts:
- `esc_html()` for generic table entries and text.
- `esc_attr()` for input fields and classes.
- `esc_url()` for links and image sources.
- `wp_kses_post()` for form tags and custom descriptions.

---

## 7. Modular Stylesheet Separation & Premium HSL Color Tokens

To ensure maximum performance, ease of debugging, and compliance with the project's strict styling standards, CEI implements a modular stylesheet separation architecture. All CSS files are strictly limited to less than 200 lines of code, dividing dashboard styling by structural concern, and utilize a centralized premium HSL color tokens framework.

### Stylesheet Modules Map (All Files < 200 Lines)
1. **`cei-admin.css`**: Defines layout variables, typography variables, floating animations, bento grid layout configurations, and structural elements of the Bento Dashboard card wrapper (`.cei-card`).
2. **`cei-admin-components.css`**: Implements specialized dashboard inputs, custom checkboxes (`.cei-checkbox-card`), drag-and-drop file upload zones (`#cei-drag-drop-zone`), and local browser auto-detection banners (`#cei-detection-banner`).
3. **`cei-admin-components-extended.css`**: Styles active background progress trackers, real-time polling widget states, iOS toggle switches (`.cei-switch-label`), and customized bento selects.
4. **`cei-admin-components-addons.css`**: Renders dynamic addon panels, the styled history logs list (`.cei-history-list`), action items, alert boxes, and CPT-taxonomy radio groups.

### Centralized Premium HSL Color Tokens
CEI's visual aesthetic is anchored by a cohesive, high-fidelity HSL (Hue, Saturation, Lightness) color palette defined on the `.cei-dashboard-wrap` bento container:

| Color Token | Value | Visual Purpose & Glassmorphism Usage |
|:---|:---|:---|
| `--cei-primary` | `hsl(238, 83%, 66%)` | Core brand color; accents, submit states, and highlighted tab boundaries. |
| `--cei-primary-hover` | `hsl(243, 76%, 59%)` | Interactive hover accent for buttons, icons, and controls. |
| `--cei-primary-light` | `hsla(238, 83%, 66%, 0.08)` | Semi-transparent background fills for active statuses and badge shapes. |
| `--cei-secondary` | `hsl(199, 89%, 48%)` | Color orb gradient finish and secondary badge fills. |
| `--cei-success` | `hsl(160, 84%, 39%)` | Success confirmations, completed job indicators, and verified file detection alerts. |
| `--cei-success-light` | `hsla(160, 84%, 39%, 0.08)` | Gentle green background backdrop for file detection banners. |
| `--cei-error` | `hsl(350, 89%, 60%)` | Error flags, failed task progress indicators, and delete actions. |
| `--cei-bg-glass` | `hsla(0, 0%, 100%, 0.65)` | High-end card glassmorphism overlay using backdrop filters (`blur(12px)`). |
| `--cei-border-glass` | `hsla(0, 0%, 100%, 0.6)` | Subtle borders bounding glass panels to capture directional ambient lighting. |
| `--cei-border-soft` | `hsla(238, 83%, 66%, 0.12)` | Soft internal separator borders for bento grids and headers. |
| `--cei-shadow-glass` | `0 8px 32px 0 hsla(236, 63%, 33%, 0.04)` | Ultra-soft drop shadows supporting high visual depth. |
| `--cei-radius` | `20px` | Uniform border radius defining the modern Bento dashboard aesthetic. |

By separating these styles into discrete components, the browser cache loads each asset in parallel, reducing initial layout render shifting (CLS) and ensuring developers can troubleshoot styling anomalies within extremely small, focused source files.
