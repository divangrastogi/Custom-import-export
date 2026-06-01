# ARCHITECTURE — CPT Export & Import (CEI)

## System Overview

CEI is a WordPress plugin that exports custom post type data (posts, meta, taxonomies, media, ACF fields) to JSON files and imports them back. It uses a **provider-based extensibility model** where each data domain is handled by a dedicated class, a **registry** for providers and transformers, and a **cron-driven background processor** to handle large datasets without blocking the admin UI.

Key architectural decisions:
- **No custom database tables** — job state, event logs, and settings all use `wp_options`
- **Incremental file I/O** — export data is streamed to disk one batch at a time, avoiding memory exhaustion
- **Stateless cron ticks** — each tick reads job state from `wp_options`, processes one batch, and reschedules itself

## Class Hierarchy

```
CEI_Plugin                              # Singleton coordinator
├── CEI_Settings                        # Settings API (post types, strategy, batch size)
├── CEI_Admin                           # Admin page rendering + form handlers
├── CEI_Admin_Ajax                      # AJAX job-status polling + file download
├── CEI_Background_Processor            # Cron batch processing engine
│   └── CEI_Background_Processor_ImportTrait   # Import batch logic (trait)
├── CEI_Exporter                        # Export pipeline engine
├── CEI_Importer                        # Import pipeline engine
├── CEI_Job                             # Job state management (wp_options CRUD)
├── CEI_Logger                          # Event log (wp_options)
├── CEI_Media_Handler                   # Remote file download + sideload
├── CEI_Registry                        # Provider + transformer registry
│   ├── CEI_Data_Provider (abstract)     # Base class for data providers
│   │   └── CEI_Default_Provider         # Core Post Data provider
│   └── CEI_Transformer (abstract)      # Base class for transformers
├── CEI_CLI                             # WP-CLI commands
│   ├── CEI_CLI_Import (trait)          # CLI import command
│   └── CEI_CLI_Info (trait)            # CLI log + list-providers
└── CEI_REST_Controller                 # REST API route registration
    └── CEI_REST_Handlers               # REST handler implementations
```

## Data Flow

### Export Flow

```
User submits "Start Export" form (Tools → Export CPT Data)
      │
      ▼
POST /wp-admin/admin-post.php?action=cei_export
  │  check_admin_referer('cei_export_action', 'cei_export_nonce')
  │  current_user_can('manage_options')
  │  sanitize post types + provider IDs
  │
  ▼
new CEI_Job('export', { post_types, providers, batch_size })
  │  status = 'queued'
  │  saved to wp_options (key: cei_job_{uuid})
  │
  ▼
CEI_Background_Processor::start_job($job)
  │  schedule single cron event in 2 seconds
  │  redirect browser to progress page
  │
  ▼
[WP-Cron tick: cei_process_batch]
  │
  ▼
CEI_Background_Processor::process_jobs()
  │  Load active job from wp_options
  │  status → 'running'
  │
  ├── First tick?
  │     ├── Count total posts via wp_count_posts()
  │     ├── Create output dir: /uploads/cei-exports/
  │     ├── Write .htaccess deny protection
  │     ├── Open JSON file with "[\n"
  │
  ▼
process_export_batch()
  │  Query posts via get_posts() (offset + batch_size)
  │  For each post:
  │    │  CEI_Exporter::export_post_data($post_id, $provider_ids)
  │    │    └── Runs each provider's export() method
  │    │    └── Applies cei_export_post_data filter
  │    │  Write JSON entry to output file (append)
  │
  ▼
progress['processed'] >= progress['total']?
  │
  ├── Yes → finalize JSON ("\n]"), status → 'completed'
  │         Admin JS polls AJAX, detects completion, reloads page
  │         User sees "Download JSON" button
  │
  └── No  → schedule_tick() → next cron event in 5 seconds
```

### Download Export

```
User clicks "Download JSON"
      │
      ▼
POST /wp-admin/admin-post.php?action=cei_download_export&job_id=...&nonce=...
  │  check_admin_referer('cei_download_export', 'nonce')
  │  current_user_can('manage_options')
  │  CEI_Job::get($job_id) → verify completed
  │  readfile($output_file) → stream as attachment
```

### Import Flow

```
User uploads JSON file (Tools → Import CPT Data)
      │
      ▼
POST /wp-admin/admin-post.php?action=cei_import
  │  check_admin_referer('cei_import_action', 'cei_import_nonce')
  │  current_user_can('manage_options')
  │
  ▼
Validate file upload
  │  wp_check_filetype_and_ext → must be .json
  │  Save to /uploads/cei-imports/{timestamp}-{filename}
  │
  ▼
new CEI_Job('import', { file_path, strategy, dry_run, batch_size })
  │  status = 'queued'
  │
  ▼
[WP-Cron tick: cei_process_batch]
  │
  ▼
process_import_batch()
  │  Read entire JSON file from disk
  │  Parse → $data['posts']
  │
  ├── First tick?
  │     └── Store total, return if zero
  │
  ▼
  For each post in batch (array_slice):
    │  CEI_Importer::import_entry($entry, $strategy, $dry_run, $provider_ids)
    │    ├── cei_pre_import_post filter (can skip)
    │    ├── cei_import_strategy filter (per-entry override)
    │    ├── Check existing post by slug
    │    ├── Strategy decision:
    │    │   ├── skip → skip if exists
    │    │   ├── update → update existing fields
    │    │   └── duplicate → create new with suffixed slug
    │    ├── Dry-run → count only
    │    ├── wp_insert_post / wp_update_post
    │    ├── Run each provider's import() method
    │    │   └── Default provider: meta, thumbnail, terms, attachments
    │    ├── cei_post_imported action
    │    └── Cache flush every 20 posts
    │
    ▼
  progress['processed'] >= total?
    │
    ├── Yes → status → 'completed'
    │         Page reloads, shows result summary
    │         (total, imported, updated, skipped, failed + error list)
    │
    └── No  → schedule_tick() → next cron event in 5 seconds
```

### AJAX Progress Polling Flow

```
cei-admin.js (browser)
      │  setTimeout(poll, 1000)
      ▼
GET /wp-admin/admin-ajax.php?action=cei_job_status&type=export&id={job_id}&nonce={nonce}
      │
      ▼
CEI_Admin_Ajax::status()
  │  check_ajax_referer('cei_ajax_nonce', 'nonce')
  │  current_user_can('manage_options')
  │
  ▼
Return job as JSON (status, progress.total, progress.processed, etc.)
      │
      ▼
Browser JS:
  │  status === 'completed' || 'failed' → window.location.reload()
  │  otherwise → update progress bar width + text → setTimeout(poll, 3000)
```

## Job Lifecycle

```
┌────────┐    save()    ┌─────────┐   first tick   ┌─────────┐   all processed   ┌───────────┐
│ CREATED │─────────────▶│ QUEUED  │───────────────▶│ RUNNING │─────────────────▶│ COMPLETED │
└────────┘              └─────────┘                 └─────────┘                  └───────────┘
                                                          │
                                                     exception
                                                          │
                                                          ▼
                                                    ┌─────────┐
                                                    │ FAILED  │
                                                    └─────────┘
```

State stored in `wp_options` under key `cei_job_{uuid}` as serialized array.

### Job Data Schema

```json
{
  "id": "uuid-v4",
  "type": "export|import",
  "status": "queued|running|completed|failed",
  "config": {
    "post_types": ["post", "page"],
    "providers": ["default"],
    "batch_size": 50,
    "output_file": "/path/to/export-abc12345.json",
    "file_path": "/path/to/import-file.json",
    "strategy": "skip",
    "dry_run": false
  },
  "progress": {
    "total": 500,
    "processed": 150,
    "imported": 72,
    "updated": 40,
    "skipped": 30,
    "failed": 8,
    "errors": ["Post #123: ..."],
    "started_at": "2026-05-30 10:00:00",
    "completed_at": null
  },
  "created_at": "2026-05-30 09:59:55",
  "updated_at": "2026-05-30 10:00:05"
}
```

## Storage Layout

### wp_options Entries

| Option Key | Type | Purpose |
|-----------|------|---------|
| `cei_job_{uuid}` | serialized array | Job state (one per job) |
| `cei_enabled_post_types` | serialized array | Settings: enabled post types |
| `cei_default_strategy` | string | Settings: default import strategy |
| `cei_batch_size` | int | Settings: batch size (10–500) |
| `cei_event_log` | serialized array | Recent events (max 100 entries) |

### Filesystem Layout

```
/wp-content/uploads/
├── cei-exports/
│   ├── .htaccess          (Deny from all)
│   ├── index.html
│   └── export-abc12345.json
└── cei-imports/
    └── 1685431234-import.json
```

### No Custom Database Tables

CEI does not create any database tables. All persistent state uses the existing `wp_options` table. This simplifies installation, uninstallation, and avoids schema migration concerns.

## REST API Reference

Base URL: `/wp-json/cei/v1`
Authentication: `manage_options` capability (cookie-based auth for same-site, application password or OAuth for remote)

### POST /cei/v1/export

Trigger an export and return data inline.

**Request body (JSON):**
```json
{
  "post_types": ["post", "page"],
  "providers": ["default"]
}
```

**Response 200:**
```json
{
  "success": true,
  "total": 150,
  "post_types": ["post", "page"],
  "data": [ { "post_type": "post", ... }, ... ]
}
```
Also sets `Content-Disposition: attachment` header for download.

**Errors:** Returns empty data if no posts found (200 with total: 0).

### POST /cei/v1/import

Upload a JSON file and import it.

**Request (multipart/form-data):**
| Field | Type | Required |
|-------|------|----------|
| `file` | file | Yes |
| `strategy` | string | No (default: `skip`) |
| `dry_run` | boolean | No (default: `false`) |

**Response 200:**
```json
{
  "success": true,
  "results": {
    "total": 150,
    "imported": 142,
    "updated": 0,
    "skipped": 8,
    "failed": 0,
    "errors": []
  }
}
```

**Response 400 (upload error):**
```json
{
  "success": false,
  "message": "No file uploaded or upload error."
}
```

### GET /cei/v1/log

Retrieve recent log entries.

**Query parameters:** `limit` (int, default 20, max 100)

**Response 200:**
```json
{
  "success": true,
  "total": 45,
  "entries": [
    {
      "id": 12,
      "user_id": 1,
      "user_name": "admin",
      "action": "import",
      "status": "success",
      "summary": { "total": 50, "imported": 50 },
      "created_at": "2026-05-30 10:00:00"
    }
  ]
}
```

### GET /cei/v1/providers

List all registered providers.

**Response 200:**
```json
{
  "success": true,
  "total": 1,
  "providers": [
    {
      "id": "default",
      "label": "Core Post Data",
      "description": "Post fields, meta, featured image, taxonomies, and file attachments.",
      "enabled": true
    }
  ]
}
```

## Hook Reference

### Actions (18 total)

| Hook | File | Fired |
|------|------|-------|
| `cei_register_providers` | `class-cei-plugin.php:113` | Plugin boot, passes `CEI_Registry` |
| `cei_settings_page` | `class-cei-settings.php:76` | Inside settings field registration |
| `cei_admin_page_export` | `class-cei-admin.php:216` | Bottom of export form |
| `cei_admin_page_import` | `class-cei-admin.php:227` | Bottom of import form |
| `cei_before_export` | `class-cei-exporter.php:57` | Before export loop |
| `cei_after_export` | `class-cei-exporter.php:172` | After export completes |
| `cei_post_exported` | `class-cei-exporter.php:160` | Each exported post |
| `cei_before_import` | `class-cei-importer.php:93` | Before import loop |
| `cei_post_imported` | `class-cei-importer.php:191` | Each imported/updated post |
| `cei_import_custom_data` | `class-cei-importer.php:201` | Custom data available per post |
| `cei_import_complete` | `class-cei-importer.php:230` | After all posts processed |
| `cei_prune_logs` | `class-cei-plugin.php:186` | Daily cron, calls `CEI_Logger::prune()` |

### Filters (17 total)

| Hook | File | Purpose |
|------|------|---------|
| `cei_enabled_post_types` | `class-cei-settings.php:119,187` | Filter available/enabled post types |
| `cei_export_post_types` | `class-cei-exporter.php:69` | Which types to export |
| `cei_export_query_args` | `class-cei-exporter.php:100` | WP_Query args |
| `cei_export_post_data` | `class-cei-exporter.php:133` | Complete post export data |
| `cei_export_post_{$pt}_data` | `class-cei-exporter.php:141` | Per-post-type data |
| `cei_export_format` | `class-cei-exporter.php:191` | Export format string |
| `cei_export_filename` | `class-cei-exporter.php:200` | Download filename |
| `cei_export_transformers` | `class-cei-exporter.php:238` | Transformer chain |
| `cei_export_meta_{$key}` | `class-cei-default-provider.php:180` | Per-meta-key export value |
| `cei_export_term_{$tax}` | `class-cei-default-provider.php:242` | Per-taxonomy term data |
| `cei_pre_import_validate_file` | `class-cei-importer.php:81` | Validate import file |
| `cei_pre_import_post` | `class-cei-importer.php:113,275` | Skip/modify pre-import |
| `cei_import_strategy` | `class-cei-importer.php:119,288` | Override strategy per entry |
| `cei_import_meta_{$key}` | `class-cei-default-provider.php:202` | Per-meta-key import value |
| `cei_import_attachment` | `class-cei-media-handler.php:89` | Override attachment download |

## Security Model

| Layer | Mechanism | Where |
|-------|-----------|-------|
| **Form nonces** | `wp_nonce_field` + `check_admin_referer` | Every admin_post handler |
| **AJAX nonce** | `wp_create_nonce` + `check_ajax_referer` | cei_job_status endpoint |
| **Download nonce** | `wp_nonce_url` + `check_admin_referer` | cei_download_export |
| **Capability** | `current_user_can('manage_options')` | Every admin page, AJAX, REST |
| **Input sanitisation** | `sanitize_text_field`, `absint`, `sanitize_file_name` | All $_POST/$_GET/$_FILES |
| **File type** | `wp_check_filetype_and_ext` | Import uploads — only `.json` allowed |
| **Export directory** | `.htaccess Deny from all` | `/uploads/cei-exports/` |
| **Output escaping** | `esc_html`, `esc_attr`, `esc_url` | All admin UI rendering |
| **SQL queries** | `$wpdb->prepare()` | All custom SQL in CEI_Job |
| **User data in logs** | `get_the_author_meta` (internal) | CEI_Logger |
| **Uninstall cleanup** | `delete_option` on all CEI keys | uninstall.php |

## Key Decisions

| Decision | Rationale | Alternatives Rejected |
|----------|-----------|----------------------|
| **wp_options for job state** | Zero schema management, no migration needed, adequate for single-site job tracking | Custom DB table (overkill for transient job state) |
| **WP-Cron single events** | No server configuration needed, works on any WordPress install | Background processing daemon (ops overhead), immediate synchronous processing (timeouts on large datasets) |
| **Incremental JSON file** | Memory-safe for any dataset size, survives mid-process failures | In-memory array (memory exhaustion on 10k+ posts), temp DB table (unnecessary complexity) |
| **Provider pattern** | Clean separation of concerns, testable, third-party extensible | Monolithic export/import classes (hard to extend) |
| **Slug-based dedup** | Stable across environments (same slug = same post) | ID-based (IDs differ between environments) |
| **Re-reads import file each tick** | Stateless ticks — no need to track position in file between ticks | Streaming parser (state management complexity) |

## Limitations

- **Import re-reads the entire file** on every cron tick — files over 50MB may cause memory pressure on shared hosts
- **No pagination** on the REST export endpoint — all data returned in a single response (use admin UI with background processing for large sets)
- **No built-in scheduling** — exports/imports run immediately upon submission
- **Slug-based deduplication only** — does not check other unique identifiers (e.g., custom ID fields)
- **Single-site focus** — not designed for multisite network-wide operations (but works on individual subsites)
- **No compression** — export files are uncompressed JSON; large exports may be several hundred MB
- **No streaming REST import** — import via REST requires the entire file in one upload (use WP-CLI for large files)

---
Security: APPROVED | QA: APPROVED | Version: 1.0.0
