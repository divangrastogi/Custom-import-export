# Changelog

All notable changes to CPT Export & Import are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [2.0.0] — 2026-06-01

### Added
- **Premium Cron Management Panel**: Added a dedicated, real-time WP-Cron status and scheduling monitor to the Bento Maintenance tab. Supports real-time active indicators, interactive triggers, and copy-to-clipboard blocks for CLI events.
- **Split-File Architecture**: Re-structured and split massive administrative classes into focused, single-concern subclasses strictly keeping every file under the 200-line limit:
  - `CEI_Admin_Maintenance_Form` to coordinate dashboard visual markup.
  - `CEI_Admin_Ajax_Maintenance` to execute secure storage actions and whitelisted cron cancellations.
- **Secure AJAX Cron Cancellation (`cei_cancel_cron`)**: Implemented a secure AJAX controller for immediate scheduling cancellation, using action-specific CSRF nonces (`cei_cancel_cron_{event_name}`), strict whitelist enforcement, and a fail-safe that automatically aborts/fails active background processor jobs during batch cancellation.
- **High-Fidelity Dashboard Styling**: Re-designed the admin interface into a unified **Bento Grid Dashboard**. Incorporates clean CSS Grid styling, visual status panels, and a responsive active-job progress card.
- **Interactive Tab Controls**: Seamless client-side tab triggers (`.cei-tab-trigger` and `.cei-panel-card`) in the admin script to transition between Export and Import forms without reloading the browser.
- **Drag-and-Drop Auto-Detection**: An advanced drag-and-drop upload zone (`#cei-drag-drop-zone`) powered by browser-side `FileReader` API. Local JSON files are parsed on the fly, instantly detecting and displaying the package type (*Post Migration Package*, *Taxonomy Terms Package*, or *Generic JSON File*) and record counts in a custom **Detection Banner** before submission.
- **Taxonomy Exports & Imports**: Integrated the dynamic taxonomy and term export engine. Includes a hooked UI selector (`CEI_Admin_Taxonomy`) to pick taxonomies, background batch processing for terms (`CEI_Background_Processor_Taxonomy_Trait`), term metadata preservation (`get_term_meta`), and automatic parent-term resolution on import.
- **Asynchronous REST Handlers**: Full program control via `/wp-json/cei/v1`. Endpoints include:
  - `POST /cei/v1/export` to dispatch asynchronous CPT exports (returns `202 Accepted` status and Job UUID).
  - `POST /cei/v1/import` to upload JSON payloads and dispatch asynchronous import pipelines.
  - `GET /cei/v1/log` to read job audit records.
  - `GET /cei/v1/providers` to list registered adapters.
- **Advanced WP-CLI Commands**:
  - `wp cei export` for targeted backups of post types.
  - `wp cei import` supporting `--strategy` override, `--dry-run` validation, and `--post_types` filtering.
  - `wp cei log` mapping logs to CSV, table, or JSON streams.
  - `wp cei list-providers` inspecting environmental data extensions.
- **Storage Purging & Log Cleaning**: Integrated the new storage purging and database log cleaning features. Includes dashboard maintenance buttons mapped to `wp_ajax_cei_purge_exports` and `wp_ajax_cei_clear_logs` AJAX handlers to delete orphaned server files and drop temporary job trackers (`cei_job_%`) in `wp_options` safely.
- **Notice-Free Visual Workspace**: Hardened the CPT Migration Hub dashboard against administrative clutter by implementing a 100% notice-free workspace. Disabled standard core WordPress notices, PHP compatibility alerts, and CPT warning banners inside the hub, maintaining a clean, premium visual design.
- **E2E Sidebar Download Enhancements**: Added nonced sidebar timeline download linkages inside the "Activity Tracker" persistent sidebar. Successful exports generate dynamic download links using `wp_nonce_url()` and dynamic UUID v4 job logs, allowing instant download access without distracting admin page notices.
- **Background Polling Auto-Redirect**: Implemented an automatic browser redirect in the client-side JS status controller upon background job completion or failure. The controller automatically appends the `new=1` query argument to the URL and redirects the browser, triggering the server-side purger to delete the active job option keys (`cei_job_{uuid}`) permanently to restore a clean options panel without modal notices.
- **Manual Active Migration Cancellation Banner**: Added a dedicated glassmorphic alert panel rendered automatically when a background post or taxonomy migration is active, equipped with a safe, action-specific nonced cancellation button (`#cei-btn-cancel-active-migration`).
- **Active Migration Cancellation AJAX Endpoint (`cei_cancel_active_migration`)**: Implemented a secure AJAX controller to immediately abort active migrations, fail the active database job, cleanly unschedule pending `cei_process_batch` WP-Cron events via `wp_unschedule_event()`, and safely prune temporary JSON chunk files (`{job_id}-chunk-*.json`) from `/wp-content/uploads/cei-imports/chunks/`.

### Changed
- **Backend Performance Optimizations**:
  - **Memory-Safe File Chunking**: Refined the background import process to read, parse, and split massive uploaded JSON files into distinct batch slice files (`{job_id}-chunk-{index}.json`) under `/uploads/cei-imports/chunks/` using `array_chunk()`. Each tick only loads one tiny slice into memory.
  - **Incremental File Streams**: Modified the exporter batch loops to append JSON rows sequentially into the target file on disk via `fopen` and `fwrite`, rather than assembling massive objects in memory.
  - **Automatic Chunk Cleanup**: Each processed chunk file is deleted from disk (`wp_delete_file`) immediately after its entries are imported, maintaining zero disk overhead on host filesystems.
  - **Dynamic Cache Flushing**: Forces a local memory cache flush (`wp_cache_flush`) every 20 records inside importer pipelines to prevent memory leaks in the WordPress object cache.

### Fixed
- **ACF Meta Key Filters**: Refined the default postmeta scanner to skip all internal, `_`-prefixed keys *unless* they are ACF field key indicators (which start with `field_`), ensuring ACF relationships and field layouts remain completely intact on target environments.
- **Media Attachment Duplication**: Resolved duplication of images and media. Incorporates a custom meta lookup (`_cei_original_url`) that validates URL indexes in postmeta before initiating new media library downloads, with a stable fallback to `guid` queries.
- **Export Functionality & Redirect Consolidation**: Resolved critical export process errors and consolidated redundant taxonomy export redirects into a single, unified, notice-free admin flow.

### Security
- **AJAX Nonce Security Fixes**: Hardened the progress polling API against Cross-Site Request Forgery (CSRF). Polling requests now require a secure, localized AJAX nonce (`ajaxNonce` generated via `wp_create_nonce('cei_ajax_nonce')`) which is verified server-side on every request using `check_ajax_referer('cei_ajax_nonce', 'nonce')`.
- **Programmatic API Permissions**: Protected the entire REST API namespace with robust capability callbacks verifying the executing application possesses `manage_options` privileges.
- **File Upload Safeguards**: Hardened file imports with `wp_check_filetype_and_ext` validation, ensuring only files with actual `.json` extensions and valid JSON mimetypes are processed.
- **Prepared Options Queries**: Hardened database queries within the `CEI_Job` model using prepared statement parameters via `$wpdb->prepare()`.

---

## [1.0.0] — 2026-05-30

### Added
- **Initial Core Architecture**: Provider-based extensibility model (`CEI_Data_Provider`) and central mapping registry (`CEI_Registry`).
- **Cron Batch Processor**: Basic cron-driven queue engine for export and import tasks using option records for persistence.
- **Default Core Provider**: Initial support for core post fields, basic taxonomies (categories/tags), and featured images.
- **Admin Settings Screen**: Settings page under **Settings → CPT Export & Import** utilizing the WordPress Settings API to save enabled post types, default strategies, and batch sizes.
- **Deduplication Engine**: Slug-detection matching (`post_name`) allowing three import strategies: `skip`, `update`, or `duplicate`.
- **System Event Logging**: Basic option-based logging with pruning triggers.
