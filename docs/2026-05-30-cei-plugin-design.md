# CPT Export & Import (CEI) Plugin — Design Specification

> **Date:** 2026-05-30
> **Status:** Approved for implementation
> **Plugin URI:** `wp-content/plugins/custom-export-import/`

---

## 1. Overview

Convert the existing single-file CPT export/import snippet into a full-fledged WordPress plugin with provider-based architecture, comprehensive hook surface, selective export, multiple import strategies, and support for custom table data via a registration API.

### 1.1 Core Philosophy

The plugin acts as a **data portability framework**, not just a tool. A Provider Registry allows any developer to register self-contained data handlers that participate in export/import pipelines alongside the default WordPress data handlers.

---

## 2. File Structure

```
wp-content/plugins/custom-export-import/
├── custom-export-import.php               # Bootstrap — loader, constants, activation
├── uninstall.php                          # Cleanup on uninstall
├── readme.txt                             # WordPress.org-style plugin readme
├── docs/
│   └── 2026-05-30-cei-plugin-design.md    # This spec
├── languages/                             # i18n (future)
├── includes/
│   ├── class-cei-plugin.php               # Plugin coordinator — hooks wiring
│   ├── class-cei-registry.php             # Provider & transformer registry
│   ├── class-cei-data-provider.php        # Abstract base for all data providers
│   ├── class-cei-transformer.php          # Abstract base for data transformers
│   ├── class-cei-settings.php             # Settings API page (Settings → CPT Export)
│   ├── class-cei-admin.php                # Export/Import admin pages (Tools menu)
│   ├── class-cei-exporter.php             # Export engine — orchestrates pipeline
│   ├── class-cei-importer.php             # Import engine — orchestrates pipeline
│   ├── class-cei-media-handler.php        # Attachment sideload/download + URL scanning
│   ├── class-cei-logger.php               # Event logger for audit trail
│   ├── class-cei-cli.php                  # WP-CLI commands
│   └── class-cei-rest-controller.php      # REST API endpoints
└── providers/
    └── class-cei-default-provider.php     # Built-in: post fields + meta + terms + media
```

Each file MUST stay under 200 lines. If any file exceeds this limit during implementation, split by concern (e.g., `class-cei-admin-export.php`, `class-cei-admin-import.php`).

---

## 3. Settings Page

**Location:** Settings → CPT Export/Import (`options-general.php?page=cei-settings`)

**Capability:** `manage_options`

**Fields:**

| Field | Type | Description |
|-------|------|-------------|
| Enabled Post Types | Multi-checkbox | All public post types. Saved as `cei_enabled_post_types` array option. |
| Default Import Strategy | Select | `skip`, `update`, `duplicate`. Default: `skip`. |
| Batch Size | Number (20-500) | Posts processed per batch for large operations. Default: 50. |

**Hooks:**
- `cei_settings_sanitize` — filter to validate/modify settings before save
- `cei_settings_page` — action to add custom fields to the settings page

---

## 4. Provider Architecture

### 4.1 CEI_Data_Provider (Abstract Base Class)

```php
abstract class CEI_Data_Provider {
    abstract public function get_id(): string;          // Unique slug
    abstract public function get_label(): string;       // Human-readable name
    abstract public function get_description(): string;  // Shown in admin UI

    // Capability: controls visibility in admin
    public function get_capability(): string {
        return 'manage_options';
    }

    // Export: given a post_id, return data array (scalar-only for JSON safety)
    abstract public function export(int $post_id): array;

    // Import: given post_id + data from export, persist it
    abstract public function import(int $post_id, array $data): void;

    // Optional: validate data before import
    public function validate(array $data): bool {
        return true;
    }

    // Optional: what to show in admin (checked = active by default)
    public function is_enabled_by_default(): bool {
        return true;
    }
}
```

### 4.2 Registration API

Providers register via:

```php
do_action('cei_register_providers', $registry);
```

Inside the callback:

```php
$registry->register(new My_Custom_Table_Provider());
```

The registry stores providers in an internal array, keyed by `get_id()`.

### 4.3 Built-in Default Provider

`CEI_Default_Provider` handles:
- Post fields (title, slug, content, excerpt, menu_order, status, date)
- All post meta (excluding `_`-prefixed keys unless ACF-related — uses `cei_export_meta_{$key}` filter)
- Taxonomy terms (with term hierarchy preserved)
- Featured image
- Attachments found in meta fields (scans for URLs, attachment IDs)

---

## 5. Export Pipeline

### 5.1 Admin UI (Tools → Export CPT Data)

1. Dropdown or checkboxes for each **enabled** post type (from settings)
2. Checkbox list of **providers** to include (default: all active)
3. **Export strategy** per post type: all posts / date range / specific IDs
4. **Post status** filter: publish/draft/any
5. "Include media files" toggle
6. "Export" button

### 5.2 Export Flow

```
1. cei_before_export action
2. Query posts per selected post type (cei_export_query_args filter)
3. For each post:
   a. Build core post array (cei_export_post_data filter, cei_export_post_{$type}_data)
   b. Loop through each registered provider → provider->export($post_id)
   c. Apply transformers (cei_export_transformer filter)
   d. Collect into posts[]
4. Build final document:
   - version, exported_at, site_url
   - post_types selected
   - posts[]
   - providers_used[]
5. cei_export_format filter — encode output (default: JSON)
6. cei_after_export action
7. Stream download
```

### 5.3 Per-Field Hooks

| Hook | Type | Args | Purpose |
|------|------|------|---------|
| `cei_export_meta_{$key}` | filter | `$value, $post_id` | Transform/skip a specific meta key |
| `cei_export_term_{$taxonomy}` | filter | `$terms, $post_id` | Transform taxonomy data |
| `cei_export_attachment` | filter | `$attachment_data, $post_id` | Transform/redact attachment info |

---

## 6. Import Pipeline

### 6.1 Admin UI (Tools → Import CPT Data)

1. File upload (`.json`) with format validation
2. Strategy override: skip / update / duplicate (overrides default from settings)
3. **Dry run** toggle — preview before executing
4. Provider selection — choose which registered providers to run
5. "Import" button

### 6.2 Import Flow

```
1. cei_pre_import_validate_file filter — validate JSON structure
2. Parse document, extract metadata
3. cei_import_strategy filter — determine strategy per post
4. For each post:
   a. cei_pre_import_post filter — skip or modify
   b. Check slug existence → apply strategy (skip/update/duplicate)
   c. Insert/update post
   d. Loop through providers matching providers_used
      → provider->import($new_post_id, $data)
   e. Handle attachments via CEI_Media_Handler
   f. cei_post_imported action
5. cei_import_complete action
6. Show summary report
```

### 6.3 Import Strategies

| Strategy | Behavior |
|----------|----------|
| `skip` (default) | Skip if any post in import has same `post_name` + `post_type` |
| `update` | Overwrite existing post fields, meta, terms. Removes stale data. |
| `duplicate` | Append `-import-{N}` suffix to slug, create fresh |

### 6.4 Per-Field Import Hooks

| Hook | Type | Args | Purpose |
|------|------|------|---------|
| `cei_import_meta_{$key}` | filter | `$value, $post_id` | Transform a meta value on import |
| `cei_import_attachment` | filter | `$url, $post_id` | Override how a file URL is downloaded |

---

## 7. Media Handler

Handles downloading and attaching media files during import.

**Capabilities:**
- `download_url()` + `media_handle_sideload()` for remote files
- Scans meta fields for image URLs or attachment IDs
- Deduplicates by filename + file size (not just URL — handles moved sites)
- Batches downloads to avoid server timeouts
- `cei_import_attachment` filter allows replacing the download logic entirely

---

## 8. Data Transformers (Pipeline)

Transformers are chainable data modifiers that run during export and import.

```php
abstract class CEI_Transformer {
    abstract public function get_id(): string;
    abstract public function transform(array $data, array $context): array;
}
```

**Registration:**
```php
add_filter('cei_export_transformers', function($transformers) {
    $transformers[] = new My_Encrypt_Transformer();
    return $transformers;
});
```

Transformers run in order during export (before encoding) and in reverse order during import (after decoding).

---

## 9. WP-CLI Commands

```bash
# Export
wp cei export --post_type=career,employee --provider=default --format=json --output=export.json
wp cei export --post_type=career --post__in=1,2,3

# Import
wp cei import --file=export.json --strategy=update
wp cei import --file=export.json --dry-run

# Providers
wp cei provider list
wp cei provider status <id>

# Settings
wp cei settings get
wp cei settings set enabled_post_types career,employee
```

### Hook Surface for CLI
- `cei_cli_before_command` — action before CLI command
- `cei_cli_after_command` — action after CLI command
- `cei_cli_args` — filter to modify parsed CLI arguments

---

## 10. REST API Endpoints

| Method | Route | Capability | Purpose |
|--------|-------|------------|---------|
| POST | `/cei/v1/export` | `export` | Trigger export, returns download URL |
| POST | `/cei/v1/import` | `import` | Upload file and trigger import |
| GET | `/cei/v1/providers` | `read` | List registered providers |
| GET | `/cei/v1/logs` | `read` | Get recent import/export logs |

Each endpoint verifies nonce + capability. Body schema validated via `cei_rest_schema` filter.

---

## 11. Event Logger

Stores events as a serialized array in `wp_options` under `cei_event_log`. Automatically prunes to last 100 entries when a new entry is added.

**Entry structure:**

| Key | Type | Purpose |
|-----|------|---------|
| id | int | Auto-incrementing entry ID |
| user_id | int | Who performed the action |
| user_name | string | Display name at time of action |
| action | string | `export` / `import` |
| status | string | `success` / `partial` / `failed` |
| summary | array | Counts: total, succeeded, skipped, failed |
| created_at | string | MySQL timestamp |

**Hooks:**
- `cei_log_event` — action to manually log
- `cei_prune_logs` — action to clean old logs (connected to WP Cron)

> **Future:** Custom `wp_cei_logs` table can be added for high-volume logging without changing the hook API.

---

## 12. Complete Hook/Filter Index

### Filters

| Filter | Args | Description |
|--------|------|-------------|
| `cei_enabled_post_types` | `$types` | Modify allowed post types list |
| `cei_register_providers` | `$registry` | Register custom data providers |
| `cei_export_transformers` | `$transformers` | Register export data transformers |
| `cei_import_transformers` | `$transformers` | Register import data transformers |
| `cei_export_post_types` | `$types, $args` | Override which post types are exported |
| `cei_export_query_args` | `$args` | Modify WP_Query args for export |
| `cei_export_post_data` | `$data, $post_id` | Filter entire post export data |
| `cei_export_post_{$type}_data` | `$data, $post_id` | Per-post-type export filter |
| `cei_export_meta_{$key}` | `$value, $post_id` | Per-meta-key export filter |
| `cei_export_term_{$taxonomy}` | `$terms, $post_id` | Per-taxonomy export filter |
| `cei_export_attachment` | `$attachment, $post_id` | Filter attachment export data |
| `cei_export_format` | `$format, $data` | Override export format/encoder |
| `cei_pre_import_validate_file` | `$valid, $file_data` | Custom import file validation |
| `cei_pre_import_post` | `$post_data, $entry` | Skip/modify post before import |
| `cei_import_strategy` | `$strategy, $entry` | Override import strategy per post |
| `cei_import_meta_{$key}` | `$value, $post_id` | Per-meta-key import filter |
| `cei_import_attachment` | `$result, $url, $post_id` | Override attachment download |
| `cei_rest_schema` | `$schema, $route` | Modify REST API request schema |
| `cei_cli_args` | `$args, $command` | Modify CLI command arguments |
| `cei_settings_sanitize` | `$settings` | Validate settings before save |
| `cei_export_filename` | `$filename, $post_types` | Customize export filename |
| `cei_providers_to_run` | `$providers, $context` | Filter which providers run |

### Actions

| Action | Args | Description |
|--------|------|-------------|
| `cei_before_export` | `$args` | Before export starts |
| `cei_after_export` | `$args, $post_count` | After export completes |
| `cei_before_import` | `$args` | Before import starts |
| `cei_after_import` | `$args, $results` | After import completes |
| `cei_post_exported` | `$post_id, $data` | After each post exported |
| `cei_post_imported` | `$post_id, $entry, $strategy` | After each post imported |
| `cei_import_batch_done` | `$batch_index, $results` | After each batch during large imports |
| `cei_export_batch_done` | `$batch_index, $count` | After each batch during large exports |
| `cei_log_event` | `$action, $status, $summary` | Manually log an event |
| `cei_prune_logs` | none | WP-Cron: clean old logs |
| `cei_cli_before_command` | `$command, $args` | Before CLI command runs |
| `cei_cli_after_command` | `$command, $args, $result` | After CLI command runs |
| `cei_settings_page` | none | Add custom fields to settings page |
| `cei_admin_page_export` | none | Add custom UI to export page |
| `cei_admin_page_import` | none | Add custom UI to import page |

---

## 13. Security Model

| Concern | Implementation |
|---------|---------------|
| Capability check | `current_user_can('manage_options')` on all admin pages |
| Nonce verification | `wp_nonce_field()` + `check_admin_referer()` on all form submissions |
| File upload validation | Check MIME type (`.json`), file size limits, `finfo` detection |
| JSON parsing | `json_decode()` with depth + size limits |
| SQL queries | All `$wpdb->prepare()` — no raw SQL interpolation |
| File downloads | `download_url()` validates + `media_handle_sideload()` handles |
| Meta handling | `sanitize_post_meta()` before each meta write |
| REST API | Nonce + capability on every endpoint |
| CLI | Only CLI-capable users (`WP_CLI::add_command` default caps) |
| Object injection prevention | `wp_json_decode` with associative=true, no unserialize |

---

## 14. Error Handling

- Export failures: log + skip post, continue with remaining
- Import failures: log + skip entry, continue with remaining
- File download failures: log warning, skip attachment, continue
- Summary report always shows: total, succeeded, skipped, failed per category

---

## 15. JSON Export Format

```json
{
  "version": "1.1",
  "plugin": "custom-export-import",
  "exported_at": "2026-05-30 14:30:00",
  "site_url": "https://source-site.com",
  "post_types": ["career", "employee"],
  "providers_used": ["default", "project_assignments"],
  "strategy": "skip",
  "posts": [
    {
      "post_type": "career",
      "post_title": "Senior Engineer",
      "post_name": "senior-engineer",
      "post_content": "<p>Full description...</p>",
      "post_excerpt": "",
      "post_status": "publish",
      "menu_order": 0,
      "post_date": "2026-01-15 10:00:00",
      "meta": {
        "salary_range": "80k-120k",
        "location": "Remote",
        "_cei_attachment_ids": [42, 43]
      },
      "thumbnail_url": "https://source-site.com/uploads/team-photo.jpg",
      "terms": [
        {"taxonomy": "department", "slug": "engineering", "name": "Engineering"}
      ],
      "attachments": [
        {
          "url": "https://source-site.com/uploads/brochure.pdf",
          "filename": "brochure.pdf",
          "mime_type": "application/pdf",
          "size": 245760
        }
      ],
      "custom": {
        "project_assignments": [
          {"project_id": 5, "role": "lead", "hours": 40}
        ]
      }
    }
  ]
}
```

The `custom` object at the post level is the bucket for all registered providers (non-default). Each provider stores its data under its own key matching `get_id()`.

---

## 16. Edge Cases

| Case | Handling |
|------|----------|
| Slug collision | Strategy decides: skip / update / duplicate |
| Missing thumbnail URL on import | Skip gracefully, log warning |
| Corrupted JSON file | Validate before import, show specific error |
| Site URL mismatch | Warning banner but allow continuation |
| Post type doesn't exist on target | Skip those posts, log error |
| Taxonomy term doesn't exist on target | Create term if possible, else skip |
| File download fails (404) | Skip that file, log, continue |
| Very large export (10k+ posts) | Batch processing via AJAX or WP-Cron |
| PHP memory limit | Chunked processing, `wp_suspend_cache_invalidation()` during bulk |
| Multisite | Per-site settings, site ID in log entries |
| Concurrent imports | Lock via `wp_cache_add()` semaphore |
| ACF field key references | Export ACF values as-is (they're in postmeta), skip field key rewrites |

---

## 17. Dependencies

- WordPress 5.8+ (uses `wp_json_encode` with flags, `wp_opcache_invalidate`)
- PHP 7.4+ (typed properties, arrow functions optional)
- No required external libraries
- Optional: WP-CLI for CLI commands
- Optional: ACF (handled automatically, no special dependency)

---

## 18. Implementation Order

1. Core bootstrap + constants + file structure
2. `CEI_Registry` + `CEI_Data_Provider` abstract
3. `CEI_Default_Provider` (post + meta + terms)
4. `CEI_Settings` (settings page)
5. `CEI_Admin` (export/import pages)
6. `CEI_Exporter` (export engine)
7. `CEI_Importer` (import engine)
8. `CEI_Media_Handler` (file downloads)
9. `CEI_Logger` (event logging)
10. `CEI_CLI` (WP-CLI commands)
11. `CEI_REST_Controller` (REST API)
12. `CEI_Transformer` + transformer pipeline
13. Final hooks integration + documentation
