# Changelog

All notable changes to CPT Export & Import are documented in this file.

## [1.0.0] — 2026-05-30

### Added

#### Core Architecture
- Provider-based extensibility system via `CEI_Data_Provider` abstract class and `CEI_Registry`
- Transformer chain support via `CEI_Transformer` abstract class
- Cron-driven background job processor (`CEI_Background_Processor`) with configurable batch processing
- Job state management in `wp_options` with full lifecycle (queued → running → completed → failed)
- Incremental JSON file writing for memory-safe exports of any size
- Event log (`CEI_Logger`) stored in `wp_options` with auto-pruning to 100 entries
- Daily cron task for log pruning (`cei_prune_logs`)
- Uninstall script cleaning all plugin options and scheduled cron events

#### Export
- Export any public post type to JSON format
- Configurable selection of post types and data providers per export
- Support for post statuses: publish, draft, pending, private
- Streaming JSON download with proper Content-Disposition headers
- Export file directory protected via `.htaccess` deny rule
- REST endpoint `POST /wp-json/cei/v1/export` for programmatic export

#### Import
- Import from valid CEI-format JSON files with extraction/upload
- Three conflict strategies: skip, update, duplicate
- Dry-run mode to preview import results without database writes
- Slug-based deduplication (existing post detection by `post_name`)
- Automatic cache flush every 20 imported posts
- Error collection with per-post error messages
- REST endpoint `POST /wp-json/cei/v1/import` for programmatic import

#### Default Provider (Core Post Data)
- Export/import of post fields: title, name, content, excerpt, status, date, menu order
- Export/import of all post meta (excluding internal `_`-prefixed keys except ACF field keys)
- Featured image export as URL, re-downloaded on import via `media_handle_sideload`
- Taxonomy term export (taxonomy, slug, name, parent slug)
- Term re-association on import via `wp_set_object_terms`
- Attachment URL scanning in meta fields (images, PDFs, documents, media files)
- Remote file download for featured images and attachments with deduplication by URL

#### Media Handler
- Import featured images from URL with existing-attachment dedup
- Import generic file attachments from URL with metadata overrides
- Recursive meta scanning for embedded file URLs
- Filter `cei_import_attachment` for overriding download behaviour

#### Admin UI
- Export page under **Tools → Export CPT Data** with post type and provider checkboxes
- Import page under **Tools → Import CPT Data** with file upload, strategy selector, and dry-run toggle
- Auto-updating progress bar with processed/total counters
- Job completion detection with "Download JSON" button for exports
- Import results summary (imported, updated, skipped, failed counts with expandable error details)
- AJAX polling every 3 seconds via `cei-admin.js` with 30-minute timeout
- Error messages for upload failures and invalid file types

#### Settings
- Settings page under **Settings → CPT Export & Import** using WordPress Settings API
- Enabled post types selector with per-type post counts
- Default import strategy selector (skip/update/duplicate)
- Configurable batch size (10–500, default 50)
- Quick links to export and import pages
- Filter `cei_enabled_post_types` for customising available types
- Action `cei_settings_page` for third-party field registration

#### WP-CLI
- `wp cei export` — Export post types to JSON with `--post_types`, `--providers`, `--dir` options
- `wp cei import <file>` — Import JSON file with `--strategy`, `--dry-run` options
- `wp cei log` — View event log with `--format` (table/csv/json) and `--limit` options
- `wp cei list-providers` — List registered providers with metadata
- All commands register under the `wp cei` namespace

#### REST API
- `POST /wp-json/cei/v1/export` — Export data with `post_types` and `providers` parameters
- `POST /wp-json/cei/v1/import` — Upload and import file with `strategy` and `dry_run` parameters
- `GET /wp-json/cei/v1/log` — Retrieve recent log entries with `limit` parameter
- `GET /wp-json/cei/v1/providers` — List registered providers with labels and descriptions
- All endpoints protected by `manage_options` capability check

### Security
- Nonce verification on all form submissions (`cei_export_nonce`, `cei_import_nonce`)
- Nonce verification on AJAX endpoint (`cei_ajax_nonce`)
- Nonce verification on export download (`cei_download_export`)
- Capability check (`manage_options`) on every admin page, AJAX handler, and REST endpoint
- Input sanitisation via `sanitize_text_field`, `absint`, `sanitize_file_name` on all user input
- File type validation via `wp_check_filetype_and_ext` — only `.json` files accepted
- Export directory protected with `.htaccess Deny from all`
- Output escaping via `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post` in all admin views
- Prepared SQL statements via `$wpdb->prepare()` for all custom queries
- ABSPATH guards on every PHP file

---
Security: APPROVED | QA: APPROVED | Version: 1.0.0
