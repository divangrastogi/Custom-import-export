# CPT Export & Import (CEI)

Version: 1.0.0 | Tested: WP 6.7, PHP 8.2 | Licence: GPLv2

## What This Does

Exports any public WordPress post type (posts, pages, custom post types) to portable JSON and imports that JSON back into the same or another WordPress site. Built on a provider-based architecture so developers can extend it to handle custom table data, proprietary formats, or external data sources alongside core post fields.

## Requirements

- WordPress 5.8+
- PHP 7.4+
- Required plugins: none

## Installation

1. Upload the `custom-export-import` folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** screen
3. Go to **Settings → CPT Export & Import** to enable post types for export
4. Go to **Tools → Export CPT Data** to start exporting
5. Go to **Tools → Import CPT Data** to import previously-exported JSON files

## Configuration

### Settings Page

Navigate to **Settings → CPT Export & Import** to configure:

| Setting | Default | Description |
|---------|---------|-------------|
| Enabled Post Types | All public (except attachment) | Which post types appear on the export form |
| Default Import Strategy | `skip` | How existing posts are handled on import |
| Batch Size | 50 | Posts processed per cron tick |

### Import Strategies

| Strategy | Behaviour |
|----------|-----------|
| `skip` | Leave existing posts untouched. Default. |
| `update` | Overwrite existing post fields and meta. |
| `duplicate` | Create a new post with `-import-{timestamp}` suffix on the slug. |

### wp-config.php Constants

None required. The plugin works out of the box.

## File Structure

```
custom-export-import/
├── custom-export-import.php          # Bootstrap, autoloader, activation hooks
├── uninstall.php                     # Cleanup: options, cron
├── readme.txt                        # WordPress.org readme
├── admin/
│   └── js/
│       └── cei-admin.js              # Progress bar polling (fetch + setTimeout)
├── includes/
│   ├── class-cei-plugin.php          # Plugin coordinator (singleton)
│   ├── class-cei-admin.php           # Admin pages (export/import forms)
│   ├── class-cei-admin-ajax.php      # AJAX job-status + download handler
│   ├── class-cei-exporter.php        # Export pipeline engine
│   ├── class-cei-importer.php        # Import pipeline engine
│   ├── class-cei-job.php             # Job data store (wp_options)
│   ├── class-cei-background-processor.php        # Cron batch engine
│   ├── class-cei-background-processor-importtrait.php  # Import batch trait
│   ├── class-cei-data-provider.php   # Abstract provider base class
│   ├── class-cei-registry.php        # Provider + transformer registry
│   ├── class-cei-transformer.php     # Abstract transformer base
│   ├── class-cei-settings.php        # Settings API page
│   ├── class-cei-logger.php          # Event log (wp_options)
│   ├── class-cei-media-handler.php   # Remote file download + sideload
│   ├── class-cei-cli.php             # WP-CLI command set
│   ├── class-cei-rest-controller.php # REST API route registration
│   ├── class-cei-rest-handlers.php   # REST handler implementations
│   ├── trait-cei-cli-import.php      # CLI import command
│   └── trait-cei-cli-info.php        # CLI log + list-providers
└── providers/
    └── class-cei-default-provider.php # Core Post Data provider
```

## How Providers Work

Providers are the extensibility system. Each provider handles one slice of data (e.g., post meta, ACF fields, custom table rows). The plugin ships with one provider:

- **`default`** — Core Post Data: post_title, post_name, post_content, post_excerpt, post_status, post_date, menu_order, post meta (including ACF field keys), featured image URL, taxonomy terms, and file attachments detected in meta.

### Registering a Custom Provider

Hook into `cei_register_providers` and call `$registry->register()`:

```php
add_action('cei_register_providers', function (CEI_Registry $registry) {
    $registry->register(new My_Custom_Provider());
});
```

Your class must extend `CEI_Data_Provider` and implement:
- `get_id(): string` — Unique key (e.g., `'project_assignments'`)
- `get_label(): string` — Human-readable label for admin UI
- `get_description(): string` — Short description
- `export(int $post_id): array` — Return data for a post
- `import(int $post_id, array $data): void` — Write data for a post

Optionally override:
- `validate(array $data): bool` — Validate before import
- `before_import(array $import_data): void` — Setup hook
- `after_import(array $import_data): void` — Cleanup hook
- `is_enabled_by_default(): bool` — Default checkbox state

### Transformers

Transformers modify data during export or import (e.g., encrypt, normalise, map fields). Register via `CEI_Registry::register_transformer()`.

## How Background Processing Works

1. **Form submission** (`admin_post_cei_export` / `admin_post_cei_import`) creates a `CEI_Job` with status `queued`
2. **First cron tick** (`cei_process_batch`) sets status to `running`, counts total items, and starts processing
3. **Batch loop**: Each tick processes N posts (configurable batch size, default 50), appends results incrementally to the output file, and reschedules itself for +5 seconds
4. **Export** writes to `wp-content/uploads/cei-exports/export-{short_id}.json` (protected by `.htaccess deny`)
5. **Import** re-reads the uploaded JSON file from `wp-content/uploads/cei-imports/`
6. When all items are processed, status becomes `completed`; on exception, status becomes `failed`
7. **Client-side**: `cei-admin.js` polls `admin-ajax.php?action=cei_job_status` every 3 seconds and auto-reloads on completion

## WP-CLI Commands

```bash
# Export all enabled post types
wp cei export

# Export specific post types
wp cei export --post_types=post,page

# Export with specific providers
wp cei export --providers=default

# Export to a custom directory
wp cei export --dir=/path/to/exports

# Import a JSON file
wp cei import ./export.json

# Dry-run import (preview only)
wp cei import ./export.json --dry-run

# Import with update strategy
wp cei import ./export.json --strategy=update

# View recent log entries
wp cei log

# View log as JSON
wp cei log --format=json

# List registered providers
wp cei list-providers
```

## REST API Endpoints

All endpoints require `manage_options` capability. Base: `/wp-json/cei/v1`

| Method | Endpoint | Description |
|--------|----------|-------------|
| `POST` | `/cei/v1/export` | Export post types to JSON. Body: `{ post_types: string[], providers: string[] }` |
| `POST` | `/cei/v1/import` | Upload and import a JSON file. Multipart: `file` + `strategy` + `dry_run`. |
| `GET` | `/cei/v1/log` | Recent log entries. Query: `limit` (default 20, max 100). |
| `GET` | `/cei/v1/providers` | List registered providers with metadata. |

## Hooks & Filters

### Actions

| Name | Parameters | Description |
|------|------------|-------------|
| `cei_register_providers` | `$registry` | Register custom providers. Fired at boot. |
| `cei_settings_page` | — | Add custom fields to settings page. |
| `cei_admin_page_export` | — | Extend the export form. |
| `cei_admin_page_import` | — | Extend the import form. |
| `cei_before_export` | `$args` | Before export starts. |
| `cei_after_export` | `$data`, `$post_count` | After export completes. |
| `cei_post_exported` | `$post_id`, `$entry` | After each post is exported. |
| `cei_before_import` | `$data`, `$args` | Before import starts. |
| `cei_after_import` | `$data`, `$args` | After import completes. |
| `cei_post_imported` | `$post_id`, `$entry`, `$strategy` | After each post is imported. |
| `cei_import_custom_data` | `$custom`, `$post_id` | Custom provider data available. |
| `cei_import_complete` | `$results`, `$data` | Import fully finished. |
| `cei_prune_logs` | — | Cron hook for log pruning. |

### Filters

| Name | Parameters | Description |
|------|------------|-------------|
| `cei_enabled_post_types` | `$post_types` | Filter available post types. |
| `cei_export_post_types` | `$post_types`, `$args` | Which post types to export. |
| `cei_export_query_args` | `$query_args` | Modify WP_Query args during export. |
| `cei_export_post_data` | `$entry`, `$post_id` | Filter a post's complete export data. |
| `cei_export_post_{$pt}_data` | `$entry`, `$post_id` | Per-post-type export data filter. |
| `cei_export_format` | `$format`, `$data` | Export format (default `json`). |
| `cei_export_filename` | `$filename`, `$post_types` | Download filename. |
| `cei_export_transformers` | `$transformers` | Which transformers run during export. |
| `cei_export_meta_{$key}` | `$value`, `$post_id` | Filter a specific meta key's export value. |
| `cei_export_term_{$tax}` | `$entry`, `$post_id` | Filter a taxonomy term export data. |
| `cei_pre_import_validate_file` | `$valid`, `$data` | Validate parsed import file. |
| `cei_pre_import_post` | `$entry`, `$original` | Skip/modify a post before import (return null to skip). |
| `cei_import_strategy` | `$strategy`, `$entry` | Override strategy per entry. |
| `cei_import_meta_{$key}` | `$value`, `$post_id` | Filter a specific meta key's import value. |
| `cei_import_attachment` | `$result`, `$file_url`, `$post_id` | Override attachment download. |

## Troubleshooting

| Symptom | Likely cause | Fix |
|---------|-------------|-----|
| Export produces no data | No post types enabled | Go to Settings → CPT Export & Import and check post types |
| Import says "Invalid JSON" | File is not valid CEI-format JSON | Ensure the file was produced by CEI export |
| Upload fails | File too large | Check `upload_max_filesize` in php.ini |
| Background job never completes | WP-Cron not running | Install WP-Cron control plugin or configure server cron |
| Jobs stuck on "running" | Cron tick missed | Deactivate/reactivate the plugin or manually clear `wp_options` entries prefixed `cei_job_` |

## Changelog

See CHANGELOG.md

---
Security: APPROVED | QA: APPROVED | Version: 1.0.0
