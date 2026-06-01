# CPT Export & Import (CEI) Plugin — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use subagent-driven-development (recommended) to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Convert the existing single-file CPT export snippet into a full provider-based data portability plugin with settings, hooks, and pipeline architecture.

**Architecture:** Provider-based pipeline. A central Registry holds `CEI_Data_Provider` instances. The Exporter iterates posts + calls each provider's `export()`. The Importer parses JSON + calls each provider's `import()`. All wired via `CEI_Plugin` coordinator. Default provider handles core WP data (post fields, meta, terms, media). Developers add custom table support by registering providers.

**Tech Stack:** WordPress 5.8+, PHP 7.4+, no external libraries. Admin-only (no frontend).

---

## File Map

```
custom-export-import.php                      # Plugin bootstrap + autoloader
uninstall.php                                 # Cleanup
includes/
  class-cei-plugin.php                        # Coordinator — creates all objects, wires hooks
  class-cei-registry.php                      # Provider + transformer registry
  class-cei-data-provider.php                 # Abstract base for all providers
  class-cei-transformer.php                   # Abstract base for transformers
  class-cei-settings.php                      # Settings → CPT Export/Import page
  class-cei-admin.php                         # Tools → Export/Import pages
  class-cei-exporter.php                      # Export pipeline engine
  class-cei-importer.php                      # Import pipeline engine
  class-cei-media-handler.php                 # Attachment sideload/download
  class-cei-logger.php                        # Options-based event logger
  class-cei-cli.php                           # WP-CLI commands
  class-cei-rest-controller.php               # REST API endpoints
providers/
  class-cei-default-provider.php              # Built-in: post fields + meta + terms + media
```

---

### Task 1: Bootstrap + Autoloader

**Files:**
- Modify: `wp-content/plugins/custom-export-import/custom-export-import.php`

**Responsibility:** Plugin header, ABSPATH guard, PHP version check, autoloader, activation/deactivation hooks, loads main plugin class.

- [ ] **Write the bootstrap file**

```php
<?php
/**
 * Plugin Name: CPT Export & Import
 * Plugin URI:  https://example.com/cei
 * Description: Export and import WordPress CPT data with provider-based extensibility. Handles posts, meta, ACF, taxonomies, media, and custom table data via hookable providers.
 * Version:     1.0.0
 * Author:      Your Name
 * Text Domain: custom-export-import
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires WP:  5.8
 */

defined('ABSPATH') || exit;

define('CEI_VERSION', '1.0.0');
define('CEI_FILE', __FILE__);
define('CEI_DIR', plugin_dir_path(__FILE__));
define('CEI_URL', plugin_dir_url(__FILE__));

if (version_compare(PHP_VERSION, '7.4', '<')) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p>' .
            esc_html__('CPT Export & Import requires PHP 7.4 or higher.', 'custom-export-import') .
            '</p></div>';
    });
    return;
}

// Autoloader.
spl_autoload_register(function ($class) {
    $prefix = 'CEI_';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $base_dir = CEI_DIR . 'includes/';
    $provider_dir = CEI_DIR . 'providers/';

    $file = 'class-' . strtolower(str_replace('_', '-', $class)) . '.php';
    if (file_exists($base_dir . $file)) {
        require_once $base_dir . $file;
    } elseif (file_exists($provider_dir . $file)) {
        require_once $provider_dir . $file;
    }
});

// Activation / deactivation.
register_activation_hook(CEI_FILE, ['CEI_Plugin', 'activate']);
register_deactivation_hook(CEI_FILE, ['CEI_Plugin', 'deactivate']);

// Bootstrap.
require_once CEI_DIR . 'includes/class-cei-plugin.php';
CEI_Plugin::init();
```

- [ ] **Verify file exists and parses correctly**

- [ ] **Commit**

---

### Task 2: Abstract Data Provider Base

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-data-provider.php`

**Responsibility:** Abstract base class that all providers extend. Defines the contract.

```php
<?php
/**
 * CEI_Data_Provider
 * Abstract base for all export/import data providers.
 * Each provider handles one slice of data (e.g., post meta, custom table).
 */
defined('ABSPATH') || exit;

abstract class CEI_Data_Provider {

    // Unique string key (e.g., 'project_assignments').
    abstract public function get_id(): string;

    // Human-readable label for admin UI.
    abstract public function get_label(): string;

    // Short description shown in admin.
    abstract public function get_description(): string;

    // Minimum capability to use this provider.
    public function get_capability(): string {
        return 'manage_options';
    }

    // Whether this provider is checked by default in admin.
    public function is_enabled_by_default(): bool {
        return true;
    }

    /**
     * Export data for a given post ID.
     * @param int $post_id
     * @return array Scalar-safe data (will be JSON-encoded).
     */
    abstract public function export(int $post_id): array;

    /**
     * Import data for a given post ID.
     * @param int   $post_id
     * @param array $data     Data previously returned by export().
     */
    abstract public function import(int $post_id, array $data): void;

    /**
     * Validate data before import.
     * @param array $data
     * @return bool True if data is valid.
     */
    public function validate(array $data): bool {
        return true;
    }

    /**
     * Called before import starts. Providers can do setup here.
     * @param array $import_data The full parsed import document.
     */
    public function before_import(array $import_data): void {}

    /**
     * Called after import completes. Providers can do cleanup here.
     * @param array $import_data The full parsed import document.
     */
    public function after_import(array $import_data): void {}
}
```

- [ ] **Commit**

---

### Task 3: Abstract Transformer Base

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-transformer.php`

```php
<?php
defined('ABSPATH') || exit;

abstract class CEI_Transformer {
    abstract public function get_id(): string;

    /**
     * Transform data during export or import.
     * @param array $data    The data array.
     * @param array $context Context keys: 'direction' (export|import), 'post_id', 'provider_id'.
     * @return array Modified data.
     */
    abstract public function transform(array $data, array $context): array;
}
```

- [ ] **Commit**

---

### Task 4: Registry

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-registry.php`

**Responsibility:** Holds all registered providers and transformers. API: `register()`, `get_provider()`, `get_providers()`, `register_transformer()`, `get_transformers()`.

```php
<?php
defined('ABSPATH') || exit;

class CEI_Registry {
    private static $providers = [];
    private static $transformers = [];

    /**
     * Register a data provider.
     * @param CEI_Data_Provider $provider
     * @throws Exception If provider ID already registered.
     */
    public static function register(CEI_Data_Provider $provider): void {
        $id = $provider->get_id();
        if (isset(self::$providers[$id])) {
            throw new Exception(sprintf(
                __('Provider "%s" is already registered.', 'custom-export-import'),
                $id
            ));
        }
        self::$providers[$id] = $provider;
    }

    /**
     * Get a registered provider by ID.
     */
    public static function get_provider(string $id): ?CEI_Data_Provider {
        return self::$providers[$id] ?? null;
    }

    /**
     * Get all registered providers.
     * @return CEI_Data_Provider[]
     */
    public static function get_providers(): array {
        return self::$providers;
    }

    /**
     * Register a data transformer.
     */
    public static function register_transformer(CEI_Transformer $transformer): void {
        self::$transformers[$transformer->get_id()] = $transformer;
    }

    /**
     * Get all registered transformers.
     * @return CEI_Transformer[]
     */
    public static function get_transformers(): array {
        return self::$transformers;
    }
}
```

- [ ] **Commit**

---

### Task 5: Logger

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-logger.php`

**Responsibility:** Stores events in `wp_options` as a serialized array. Auto-prunes to 100 entries.

- [ ] **Write `class-cei-logger.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Logger {
    const OPTION_KEY = 'cei_event_log';
    const MAX_ENTRIES = 100;

    /**
     * Log an event.
     * @param string $action  'export' or 'import'.
     * @param string $status  'success', 'partial', or 'failed'.
     * @param array  $summary Summary data (counts, etc.).
     * @return int Entry ID.
     */
    public static function log(string $action, string $status, array $summary = []): int {
        $log = get_option(self::OPTION_KEY, []);
        $entry = [
            'id'         => count($log) > 0 ? max(wp_list_pluck($log, 'id')) + 1 : 1,
            'user_id'    => get_current_user_id(),
            'user_name'  => get_the_author_meta('display_name', get_current_user_id()),
            'action'     => $action,
            'status'     => $status,
            'summary'    => $summary,
            'created_at' => current_time('mysql'),
        ];
        array_unshift($log, $entry);

        // Prune.
        if (count($log) > self::MAX_ENTRIES) {
            $log = array_slice($log, 0, self::MAX_ENTRIES);
        }

        update_option(self::OPTION_KEY, $log);
        return $entry['id'];
    }

    /**
     * Get all log entries (newest first).
     * @return array
     */
    public static function get_log(): array {
        return get_option(self::OPTION_KEY, []);
    }

    /**
     * Clear all logs.
     */
    public static function clear(): void {
        delete_option(self::OPTION_KEY);
    }

    /**
     * Prune old logs via WP-Cron.
     */
    public static function prune(): void {
        $log = self::get_log();
        if (count($log) > self::MAX_ENTRIES) {
            $log = array_slice($log, 0, self::MAX_ENTRIES);
            update_option(self::OPTION_KEY, $log);
        }
    }
}
```

- [ ] **Commit**

---

### Task 6: Media Handler

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-media-handler.php`

**Responsibility:** Downloads remote files via `download_url()` + `media_handle_sideload()`. Deduplicates. Scans meta for file URLs/IDs.

- [ ] **Write `class-cei-media-handler.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Media_Handler {

    /**
     * Import a featured image from URL.
     * @param int    $post_id
     * @param string $image_url
     * @return int|false Attachment ID on success, false on failure.
     */
    public static function import_featured_image(int $post_id, string $image_url) {
        if (empty($image_url)) {
            return false;
        }

        // Check if attachment already exists by URL.
        $existing = self::get_attachment_by_url($image_url);
        if ($existing) {
            set_post_thumbnail($post_id, $existing);
            return $existing;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url(esc_url_raw($image_url));
        if (is_wp_error($tmp)) {
            return false;
        }

        $file_array = [
            'name'     => basename($image_url),
            'tmp_name' => $tmp,
        ];

        $att_id = media_handle_sideload($file_array, $post_id);
        if (is_wp_error($att_id)) {
            wp_delete_file($tmp);
            return false;
        }

        set_post_thumbnail($post_id, $att_id);
        return $att_id;
    }

    /**
     * Import a generic file (attachment) from URL.
     * @param int    $post_id
     * @param string $file_url
     * @param array  $file_data Optional { filename, mime_type }.
     * @return int|false Attachment ID on success, false on failure.
     */
    public static function import_attachment(int $post_id, string $file_url, array $file_data = []) {
        if (empty($file_url)) {
            return false;
        }

        /**
         * Filter to override attachment download behavior.
         * @param false|int $result   Default false (proceed with download).
         * @param string    $file_url
         * @param int       $post_id
         */
        $override = apply_filters('cei_import_attachment', false, $file_url, $post_id);
        if (false !== $override) {
            return $override;
        }

        $existing = self::get_attachment_by_url($file_url);
        if ($existing) {
            return $existing;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url(esc_url_raw($file_url));
        if (is_wp_error($tmp)) {
            return false;
        }

        $name = ! empty($file_data['filename']) ? $file_data['filename'] : basename($file_url);
        $file_array = [
            'name'     => $name,
            'tmp_name' => $tmp,
        ];

        $att_id = media_handle_sideload($file_array, $post_id);
        if (is_wp_error($att_id)) {
            wp_delete_file($tmp);
            return false;
        }

        return $att_id;
    }

    /**
     * Find attachment ID by URL.
     */
    private static function get_attachment_by_url(string $url): int {
        global $wpdb;
        $attachment = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE guid = %s AND post_type = 'attachment'",
            esc_url_raw($url)
        ));
        return $attachment ? (int) $attachment : 0;
    }

    /**
     * Scan meta array for attachment URLs and import them.
     * Returns array of imported attachment IDs keyed by meta key.
     * @param int   $post_id
     * @param array $meta
     * @return array
     */
    public static function import_attachments_from_meta(int $post_id, array $meta): array {
        $imported = [];
        foreach ($meta as $key => $value) {
            if (is_string($value) && preg_match('/https?:\/\/[^\s"]+\.(jpe?g|png|gif|webp|pdf|docx?|xlsx?)/i', $value, $m)) {
                $att_id = self::import_attachment($post_id, $m[0]);
                if ($att_id) {
                    $imported[$key] = $att_id;
                }
            }
        }
        return $imported;
    }
}
```

- [ ] **Commit**

---

### Task 7: Default Provider (Core WordPress Data)

**Files:**
- Create: `wp-content/plugins/custom-export-import/providers/class-cei-default-provider.php`

**Responsibility:** Handles export/import of: post fields (title, slug, content, excerpt, menu_order, status, date), post meta (all non-underscore + ACF values), featured image, taxonomy terms, and file attachments.

- [ ] **Write `class-cei-default-provider.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Default_Provider extends CEI_Data_Provider {
    public function get_id(): string {
        return 'default';
    }

    public function get_label(): string {
        return __('Core Post Data', 'custom-export-import');
    }

    public function get_description(): string {
        return __('Post fields, meta, featured image, taxonomies, and file attachments.', 'custom-export-import');
    }

    public function export(int $post_id): array {
        $post = get_post($post_id);
        if (! $post) {
            return [];
        }

        $data = [
            'post_title'   => $post->post_title,
            'post_name'    => $post->post_name,
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'post_status'  => $post->post_status,
            'post_date'    => $post->post_date,
            'menu_order'   => $post->menu_order,
            'meta'         => $this->export_meta($post_id),
            'thumbnail_url' => '',
            'terms'        => $this->export_terms($post_id),
            'attachments'  => [],
        ];

        // Featured image.
        $thumb_id = get_post_thumbnail_id($post_id);
        if ($thumb_id) {
            $data['thumbnail_url'] = wp_get_attachment_url($thumb_id);
        }

        // Scan meta for attachment URLs.
        $data['attachments'] = $this->scan_meta_for_attachments($data['meta']);

        return $data;
    }

    public function import(int $post_id, array $data): void {
        // Update post fields (only if provided).
        $update = [];
        foreach (['post_title', 'post_content', 'post_excerpt', 'post_date', 'menu_order', 'post_status'] as $field) {
            if (isset($data[$field])) {
                $update[$field] = $data[$field];
            }
        }
        if (! empty($update)) {
            $update['ID'] = $post_id;
            wp_update_post($update);
        }

        // Import meta.
        if (! empty($data['meta'])) {
            $this->import_meta($post_id, $data['meta']);
        }

        // Import featured image.
        if (! empty($data['thumbnail_url'])) {
            CEI_Media_Handler::import_featured_image($post_id, $data['thumbnail_url']);
        }

        // Import taxonomy terms.
        if (! empty($data['terms'])) {
            $this->import_terms($post_id, $data['terms']);
        }

        // Import attachments.
        if (! empty($data['attachments'])) {
            foreach ($data['attachments'] as $att) {
                $url = is_array($att) ? ($att['url'] ?? '') : $att;
                if (! empty($url)) {
                    CEI_Media_Handler::import_attachment($post_id, $url, is_array($att) ? $att : []);
                }
            }
        }
    }

    private function export_meta(int $post_id): array {
        $meta = get_post_meta($post_id);
        $export = [];
        foreach ($meta as $key => $vals) {
            // Skip internal keys except ACF field keys.
            if (strpos($key, '_') === 0) {
                // Keep ACF field keys (start with _).
                if (! preg_match('/^_/', $key) || ! preg_match('/^_[a-z]/', $key)) {
                    continue;
                }
            }

            $value = maybe_unserialize($vals[0]);
            /**
             * Filter a specific meta key's export value.
             * @param mixed $value   The meta value.
             * @param int   $post_id
             */
            $export[$key] = apply_filters("cei_export_meta_{$key}", $value, $post_id);
        }
        return $export;
    }

    private function import_meta(int $post_id, array $meta): void {
        foreach ($meta as $key => $value) {
            /**
             * Filter a specific meta key's import value.
             * @param mixed $value   The meta value.
             * @param int   $post_id
             */
            $value = apply_filters("cei_import_meta_{$key}", $value, $post_id);
            update_post_meta($post_id, $key, $value);
        }
    }

    private function export_terms(int $post_id): array {
        $post = get_post($post_id);
        if (! $post) return [];

        $taxonomies = get_object_taxonomies($post->post_type, 'names');
        $terms_export = [];

        foreach ($taxonomies as $tax) {
            $terms = wp_get_post_terms($post_id, $tax, ['fields' => 'all']);
            if (is_wp_error($terms) || empty($terms)) continue;

            foreach ($terms as $term) {
                $entry = [
                    'taxonomy' => $term->taxonomy,
                    'slug'     => $term->slug,
                    'name'     => $term->name,
                    'parent'   => $term->parent ? get_term($term->parent, $tax)->slug : '',
                ];
                /**
                 * Filter export data for a specific taxonomy.
                 * @param array $entry   The term data.
                 * @param int   $post_id
                 */
                $terms_export[] = apply_filters("cei_export_term_{$tax}", $entry, $post_id);
            }
        }

        return $terms_export;
    }

    private function import_terms(int $post_id, array $terms): void {
        foreach ($terms as $t) {
            $taxonomy = $t['taxonomy'] ?? '';
            $slug     = $t['slug'] ?? '';
            if (empty($taxonomy) || empty($slug)) continue;

            $term = get_term_by('slug', $slug, $taxonomy);
            if ($term) {
                wp_set_object_terms($post_id, (int) $term->term_id, $taxonomy, true);
            }
        }
    }

    private function scan_meta_for_attachments(array $meta): array {
        $attachments = [];
        $url_pattern = '/https?:\/\/[^\s"\'<>]+\.(jpe?g|png|gif|webp|pdf|docx?|xlsx?|zip|mp4|mp3)/i';

        foreach ($meta as $key => $value) {
            if (is_string($value) && preg_match($url_pattern, $value, $m)) {
                $attachments[] = ['url' => $m[0], 'source_meta' => $key];
            } elseif (is_array($value)) {
                array_walk_recursive($value, function($v) use (&$attachments, $url_pattern, $key) {
                    if (is_string($v) && preg_match($url_pattern, $v, $m)) {
                        $attachments[] = ['url' => $m[0], 'source_meta' => $key];
                    }
                });
            }
        }

        return $attachments;
    }

    public function validate(array $data): bool {
        return isset($data['post_title']) && isset($data['post_name']);
    }
}
```

- [ ] **Commit**

---

### Task 8: Exporter Engine

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-exporter.php`

**Responsibility:** Orchestrates the full export pipeline. Accepts post type(s) and provider filter, queries posts, runs each provider's export for each post, applies transformers, encodes output.

- [ ] **Write `class-cei-exporter.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Exporter {

    /**
     * Run an export.
     * @param array $args {
     *   @type array $post_types     Post types to export.
     *   @type array $providers      Provider IDs to include (empty = all).
     *   @type array $post_status    Statuses to query.
     *   @type int   $posts_per_page -1 for all.
     *   @type array $post__in       Specific post IDs.
     * }
     * @return array Export data array.
     */
    public static function export(array $args = []): array {
        $defaults = [
            'post_types'     => [],
            'providers'      => [],
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'post__in'       => [],
        ];
        $args = wp_parse_args($args, $defaults);

        /**
         * Fires before export starts.
         * @param array $args
         */
        do_action('cei_before_export', $args);

        if (empty($args['post_types'])) {
            $args['post_types'] = get_option('cei_enabled_post_types', []);
        }

        /**
         * Filter which post types are exported.
         * @param array $post_types
         * @param array $args
         */
        $post_types = apply_filters('cei_export_post_types', $args['post_types'], $args);

        $data = [
            'version'        => CEI_VERSION,
            'plugin'         => 'custom-export-import',
            'exported_at'    => current_time('mysql'),
            'site_url'       => site_url(),
            'post_types'     => $post_types,
            'providers_used' => [],
            'strategy'       => 'skip',
            'posts'          => [],
        ];

        foreach ($post_types as $pt) {
            $query_args = [
                'post_type'      => $pt,
                'post_status'    => $args['post_status'],
                'posts_per_page' => $args['posts_per_page'],
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
            ];
            if (! empty($args['post__in'])) {
                $query_args['post__in'] = $args['post__in'];
            }

            /** Filter WP_Query args for export. */
            $query_args = apply_filters('cei_export_query_args', $query_args);
            $posts = get_posts($query_args);

            foreach ($posts as $post) {
                $entry = [
                    'post_type' => $post->post_type,
                ];

                // Run enabled providers.
                $providers = self::get_providers_for_export($args['providers']);
                foreach ($providers as $pid => $provider) {
                    $provider_data = $provider->export($post->ID);
                    if ($pid === 'default') {
                        // Default provider's data goes top-level.
                        $entry = array_merge($entry, $provider_data);
                    } else {
                        // Custom providers go into 'custom' bucket.
                        if (! isset($entry['custom'])) {
                            $entry['custom'] = [];
                        }
                        $entry['custom'][$pid] = $provider_data;
                    }
                    $data['providers_used'][$pid] = $pid;
                }

                /** Filter the complete post export data. */
                $entry = apply_filters('cei_export_post_data', $entry, $post->ID);
                /** Per-post-type filter. */
                $entry = apply_filters("cei_export_post_{$post->post_type}_data", $entry, $post->ID);

                // Apply transformers.
                $entry = self::apply_transformers($entry, [
                    'direction' => 'export',
                    'post_id'   => $post->ID,
                ]);

                $data['posts'][] = $entry;
                do_action('cei_post_exported', $post->ID, $entry);
            }
        }

        $data['providers_used'] = array_values($data['providers_used']);

        /**
         * Fires after export completes.
         * @param array $data
         * @param int   $post_count Count of exported posts.
         */
        do_action('cei_after_export', $data, count($data['posts']));

        return $data;
    }

    /**
     * Export and stream as JSON download.
     * @param array $args
     */
    public static function export_and_download(array $args = []): void {
        $data = self::export($args);

        /**
         * Filter the export format/encoder.
         * @param string $format 'json'
         * @param array  $data
         */
        $format = apply_filters('cei_export_format', 'json', $data);

        if ($format === 'json') {
            $filename = apply_filters('cei_export_filename', 'cpt-export-' . date('Y-m-d') . '.json', $data['post_types']);
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    private static function get_providers_for_export(array $provider_ids): array {
        $all = CEI_Registry::get_providers();
        if (empty($provider_ids)) {
            return $all;
        }
        return array_intersect_key($all, array_flip($provider_ids));
    }

    private static function apply_transformers(array $data, array $context): array {
        $transformers = CEI_Registry::get_transformers();
        /** Filter which transformers run during export. */
        $transformers = apply_filters('cei_export_transformers', $transformers);
        foreach ($transformers as $transformer) {
            $data = $transformer->transform($data, $context);
        }
        return $data;
    }
}
```

- [ ] **Commit**

---

### Task 9: Importer Engine

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-importer.php`

**Responsibility:** Parses JSON, validates, runs import pipeline per post (skip/update/duplicate), calls providers, handles errors, returns summary.

- [ ] **Write `class-cei-importer.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Importer {

    /**
     * Run an import from a JSON file path.
     * @param string $file_path Absolute path to JSON file.
     * @param array  $args {
     *   @type string $strategy  'skip', 'update', 'duplicate'.
     *   @type bool   $dry_run   If true, only preview without writing.
     *   @type array  $providers Provider IDs to run (empty = all).
     * }
     * @return array {
     *   @type int    $total
     *   @type int    $imported
     *   @type int    $skipped
     *   @type int    $failed
     *   @type array  $errors
     * }
     */
    public static function import(string $file_path, array $args = []): array {
        $defaults = [
            'strategy'  => get_option('cei_default_strategy', 'skip'),
            'dry_run'   => false,
            'providers' => [],
        ];
        $args = wp_parse_args($args, $defaults);

        $results = [
            'total'    => 0,
            'imported' => 0,
            'skipped'  => 0,
            'updated'  => 0,
            'failed'   => 0,
            'errors'   => [],
        ];

        // Parse and validate.
        $raw = file_get_contents($file_path);
        $data = json_decode($raw, true);

        if (! $data || ! isset($data['posts']) || ! is_array($data['posts'])) {
            $results['errors'][] = __('Invalid JSON: missing posts array.', 'custom-export-import');
            return $results;
        }

        $valid = apply_filters('cei_pre_import_validate_file', true, $data);
        if (! $valid) {
            $results['errors'][] = __('File validation failed.', 'custom-export-import');
            return $results;
        }

        /**
         * Fires before import starts.
         * @param array $data
         * @param array $args
         */
        do_action('cei_before_import', $data, $args);

        $results['total'] = count($data['posts']);

        // Notify providers.
        $providers = self::get_providers_for_import($args['providers']);
        foreach ($providers as $provider) {
            $provider->before_import($data);
        }

        $batch_index = 0;
        foreach ($data['posts'] as $entry) {
            $batch_index++;

            /**
             * Filter/modify/skip a post before import.
             * @param array|null $entry_or_null Null to skip.
             * @param array      $entry
             */
            $entry = apply_filters('cei_pre_import_post', $entry, $entry);
            if (null === $entry) {
                $results['skipped']++;
                continue;
            }

            $strategy = apply_filters('cei_import_strategy', $args['strategy'], $entry);

            // Check existing post by slug.
            $existing = get_posts([
                'name'           => $entry['post_name'] ?? '',
                'post_type'      => $entry['post_type'] ?? '',
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            ]);
            $exists = ! empty($existing);

            if ('skip' === $strategy && $exists) {
                $results['skipped']++;
                continue;
            }

            if ($args['dry_run']) {
                $results[$exists ? 'updated' : 'imported']++;
                continue;
            }

            try {
                $post_id = null;
                if ('update' === $strategy && $exists) {
                    $post_id = $existing[0];
                    $results['updated']++;
                } else {
                    $slug = $entry['post_name'] ?? '';
                    if ('duplicate' === $strategy && $exists) {
                        $slug = $slug . '-import-' . time();
                    }

                    $post_id = wp_insert_post([
                        'post_title'   => $entry['post_title'] ?? '',
                        'post_name'    => $slug,
                        'post_content' => $entry['post_content'] ?? '',
                        'post_excerpt' => $entry['post_excerpt'] ?? '',
                        'post_type'    => $entry['post_type'] ?? 'post',
                        'post_status'  => $entry['post_status'] ?? 'publish',
                        'menu_order'   => $entry['menu_order'] ?? 0,
                        'post_date'    => $entry['post_date'] ?? current_time('mysql'),
                    ]);

                    if (is_wp_error($post_id)) {
                        throw new Exception($post_id->get_error_message());
                    }
                    $results['imported']++;
                }

                // Run each provider.
                foreach ($providers as $pid => $provider) {
                    // Default provider data is top-level, others in 'custom' bucket.
                    if ($pid === 'default') {
                        $provider->import($post_id, $entry);
                    } elseif (isset($entry['custom'][$pid])) {
                        $provider->import($post_id, $entry['custom'][$pid]);
                    }
                }

                /**
                 * Fires after a post is imported.
                 * @param int   $post_id
                 * @param array $entry
                 * @param string $strategy
                 */
                do_action('cei_post_imported', $post_id, $entry, $strategy);

                // Process custom data action for devs.
                if (isset($entry['custom'])) {
                    /**
                     * Process custom provider data during import.
                     * @param array $custom   Custom data bucket.
                     * @param int   $post_id
                     */
                    do_action('cei_import_custom_data', $entry['custom'], $post_id);
                }

                // Flush cache periodically.
                if ($batch_index % 20 === 0) {
                    wp_cache_flush();
                }

            } catch (Exception $e) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    __('Post "%s": %s', 'custom-export-import'),
                    $entry['post_title'] ?? 'unknown',
                    $e->getMessage()
                );
            }
        }

        // Notify providers.
        foreach ($providers as $provider) {
            $provider->after_import($data);
        }

        /**
         * Fires after import completes.
         * @param array $results
         * @param array $data
         */
        do_action('cei_import_complete', $results, $data);

        return $results;
    }

    private static function get_providers_for_import(array $provider_ids): array {
        $all = CEI_Registry::get_providers();
        if (empty($provider_ids)) {
            return $all;
        }
        return array_intersect_key($all, array_flip($provider_ids));
    }
}
```

- [ ] **Commit**

---

### Task 10: Settings Page

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-settings.php`

**Responsibility:** Settings API page under Settings → CPT Export/Import. Fields: enabled post types (multi-checkbox), default import strategy, batch size.

- [ ] **Write `class-cei-settings.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Settings {

    const PAGE_SLUG  = 'cei-settings';
    const OPTION_KEY = 'cei_enabled_post_types';
    const STRATEGY_KEY = 'cei_default_strategy';

    public static function init(): void {
        add_action('admin_menu', [self::class, 'add_settings_page']);
        add_action('admin_init', [self::class, 'register_settings']);
    }

    public static function add_settings_page(): void {
        add_options_page(
            __('CPT Export & Import', 'custom-export-import'),
            __('CPT Export & Import', 'custom-export-import'),
            'manage_options',
            self::PAGE_SLUG,
            [self::class, 'render_page']
        );
    }

    public static function register_settings(): void {
        register_setting('cei_settings_group', self::OPTION_KEY, [
            'sanitize_callback' => [self::class, 'sanitize_post_types'],
        ]);
        register_setting('cei_settings_group', self::STRATEGY_KEY, [
            'default' => 'skip',
        ]);
        register_setting('cei_settings_group', 'cei_batch_size', [
            'default'           => 50,
            'sanitize_callback' => 'absint',
        ]);

        add_settings_section(
            'cei_main_section',
            __('Export/Import Settings', 'custom-export-import'),
            '__return_empty_string',
            self::PAGE_SLUG
        );

        add_settings_field(
            'cei_post_types',
            __('Enabled Post Types', 'custom-export-import'),
            [self::class, 'render_post_types_field'],
            self::PAGE_SLUG,
            'cei_main_section'
        );

        add_settings_field(
            'cei_strategy',
            __('Default Import Strategy', 'custom-export-import'),
            [self::class, 'render_strategy_field'],
            self::PAGE_SLUG,
            'cei_main_section'
        );

        add_settings_field(
            'cei_batch_size',
            __('Batch Size', 'custom-export-import'),
            [self::class, 'render_batch_size_field'],
            self::PAGE_SLUG,
            'cei_main_section'
        );

        /**
         * Fires so other plugins can add fields to settings page.
         */
        do_action('cei_settings_page');
    }

    public static function render_page(): void {
        if (! current_user_can('manage_options')) {
            wp_die(__('Access denied.', 'custom-export-import'));
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('CPT Export & Import Settings', 'custom-export-import'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('cei_settings_group');
                do_settings_sections(self::PAGE_SLUG);
                submit_button();
                ?>
            </form>
            <hr>
            <h2><?php esc_html_e('Quick Links', 'custom-export-import'); ?></h2>
            <p>
                <a href="<?php echo esc_url(admin_url('tools.php?page=cei-export')); ?>" class="button">
                    <?php esc_html_e('Go to Export Page', 'custom-export-import'); ?>
                </a>
                &nbsp;
                <a href="<?php echo esc_url(admin_url('tools.php?page=cei-import')); ?>" class="button">
                    <?php esc_html_e('Go to Import Page', 'custom-export-import'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    public static function render_post_types_field(): void {
        $saved = get_option(self::OPTION_KEY, []);
        if (! is_array($saved)) $saved = [];

        /**
         * Filter the list of available post types.
         * @param array $post_types
         */
        $post_types = apply_filters('cei_enabled_post_types', get_post_types(['public' => true], 'objects'));

        foreach ($post_types as $pt) {
            if ($pt->name === 'attachment') continue;
            $checked = in_array($pt->name, $saved, true) ? 'checked' : '';
            $count = wp_count_posts($pt->name);
            $total = ($count->publish ?? 0) + ($count->draft ?? 0);
            printf(
                '<p><label><input type="checkbox" name="%s[]" value="%s" %s> %s (%s — %d %s)</label></p>',
                esc_attr(self::OPTION_KEY),
                esc_attr($pt->name),
                $checked,
                esc_html($pt->label),
                esc_html($pt->name),
                intval($total),
                esc_html__('posts', 'custom-export-import')
            );
        }
    }

    public static function render_strategy_field(): void {
        $saved = get_option(self::STRATEGY_KEY, 'skip');
        $strategies = [
            'skip'      => __('Skip existing posts (recommended)', 'custom-export-import'),
            'update'    => __('Overwrite existing post data', 'custom-export-import'),
            'duplicate' => __('Create duplicates with modified slugs', 'custom-export-import'),
        ];
        echo '<select name="' . esc_attr(self::STRATEGY_KEY) . '">';
        foreach ($strategies as $val => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($val),
                selected($saved, $val, false),
                esc_html($label)
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('Default behavior when importing a post that already exists on the site.', 'custom-export-import') . '</p>';
    }

    public static function render_batch_size_field(): void {
        $saved = get_option('cei_batch_size', 50);
        printf(
            '<input type="number" name="cei_batch_size" value="%d" min="10" max="500" step="10">',
            intval($saved)
        );
        echo '<p class="description">' . esc_html__('Number of posts processed per batch during large imports/exports.', 'custom-export-import') . '</p>';
    }

    public static function sanitize_post_types($input): array {
        if (! is_array($input)) return [];
        $valid = array_keys(get_post_types(['public' => true]));
        return array_intersect($input, $valid);
    }

    public static function get_enabled_post_types(): array {
        $types = get_option(self::OPTION_KEY, []);
        if (empty($types)) {
            // Default: show all public post types except attachment.
            $types = array_diff(
                array_keys(get_post_types(['public' => true])),
                ['attachment']
            );
        }
        return apply_filters('cei_enabled_post_types', $types);
    }
}
```

- [ ] **Commit**

---

### Task 11: Admin Pages (Export + Import UI)

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-admin.php`

**Responsibility:** Two Tools submenu pages — Export CPT Data and Import CPT Data.

- [ ] **Write `class-cei-admin.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Admin {

    public static function init(): void {
        add_action('admin_menu', [self::class, 'add_admin_pages']);
        add_action('admin_post_cei_export', [self::class, 'handle_export']);
        add_action('admin_post_cei_import', [self::class, 'handle_import']);
    }

    public static function add_admin_pages(): void {
        add_management_page(
            __('Export CPT Data', 'custom-export-import'),
            __('Export CPT Data', 'custom-export-import'),
            'manage_options',
            'cei-export',
            [self::class, 'render_export_page']
        );
        add_management_page(
            __('Import CPT Data', 'custom-export-import'),
            __('Import CPT Data', 'custom-export-import'),
            'manage_options',
            'cei-import',
            [self::class, 'render_import_page']
        );
    }

    public static function render_export_page(): void {
        if (! current_user_can('manage_options')) wp_die('Access denied.');

        $post_types = CEI_Settings::get_enabled_post_types();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Export CPT Data', 'custom-export-import'); ?></h1>
            <p><?php esc_html_e('Select post types and providers to export. A JSON file will be downloaded.', 'custom-export-import'); ?></p>

            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <?php wp_nonce_field('cei_export_action', 'cei_export_nonce'); ?>
                <input type="hidden" name="action" value="cei_export">

                <h2><?php esc_html_e('Post Types', 'custom-export-import'); ?></h2>
                <?php if (empty($post_types)): ?>
                    <p><em><?php esc_html_e('No post types enabled. Go to Settings → CPT Export & Import to enable post types.', 'custom-export-import'); ?></em></p>
                <?php else: ?>
                    <?php foreach ($post_types as $pt): ?>
                        <?php $pto = get_post_type_object($pt); ?>
                        <p>
                            <label>
                                <input type="checkbox" name="cei_export_pt[]" value="<?php echo esc_attr($pt); ?>" checked>
                                <?php echo esc_html($pto->label ?? $pt); ?>
                            </label>
                        </p>
                    <?php endforeach; ?>
                <?php endif; ?>

                <h2><?php esc_html_e('Data Providers', 'custom-export-import'); ?></h2>
                <?php foreach (CEI_Registry::get_providers() as $id => $provider): ?>
                    <p>
                        <label>
                            <input type="checkbox" name="cei_export_providers[]" value="<?php echo esc_attr($id); ?>"
                                <?php checked($provider->is_enabled_by_default()); ?>>
                            <strong><?php echo esc_html($provider->get_label()); ?></strong>
                            — <?php echo esc_html($provider->get_description()); ?>
                        </label>
                    </p>
                <?php endforeach; ?>
                <?php do_action('cei_admin_page_export'); ?>

                <?php submit_button(__('Download Export JSON', 'custom-export-import'), 'primary'); ?>
            </form>
        </div>
        <?php
    }

    public static function render_import_page(): void {
        if (! current_user_can('manage_options')) wp_die('Access denied.');

        // Show results from previous import.
        if (isset($_GET['cei_results'])) {
            $results = get_transient('cei_import_results');
            if ($results) {
                self::render_results($results);
                delete_transient('cei_import_results');
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Import CPT Data', 'custom-export-import'); ?></h1>
            <p><?php esc_html_e('Upload a JSON file previously exported via the CPT Export tool.', 'custom-export-import'); ?></p>

            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('cei_import_action', 'cei_import_nonce'); ?>
                <input type="hidden" name="action" value="cei_import">

                <table class="form-table">
                    <tr>
                        <th><label for="import_file"><?php esc_html_e('JSON File', 'custom-export-import'); ?></label></th>
                        <td><input type="file" name="cei_import_file" id="import_file" accept=".json" required></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Import Strategy', 'custom-export-import'); ?></th>
                        <td>
                            <select name="cei_strategy">
                                <option value="skip"><?php esc_html_e('Skip existing', 'custom-export-import'); ?></option>
                                <option value="update"><?php esc_html_e('Update existing', 'custom-export-import'); ?></option>
                                <option value="duplicate"><?php esc_html_e('Create duplicate', 'custom-export-import'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Dry Run', 'custom-export-import'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="cei_dry_run" value="1">
                                <?php esc_html_e('Preview only — do not write any data', 'custom-export-import'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
                <?php do_action('cei_admin_page_import'); ?>

                <?php submit_button(__('Import JSON', 'custom-export-import'), 'primary'); ?>
            </form>
        </div>
        <?php
    }

    public static function handle_export(): void {
        if (! current_user_can('manage_options')) wp_die('Access denied.');
        check_admin_referer('cei_export_action', 'cei_export_nonce');

        $post_types = isset($_POST['cei_export_pt']) ? array_map('sanitize_text_field', $_POST['cei_export_pt']) : [];
        $providers  = isset($_POST['cei_export_providers']) ? array_map('sanitize_text_field', $_POST['cei_export_providers']) : [];

        CEI_Exporter::export_and_download([
            'post_types' => $post_types,
            'providers'  => $providers,
        ]);
    }

    public static function handle_import(): void {
        if (! current_user_can('manage_options')) wp_die('Access denied.');
        check_admin_referer('cei_import_action', 'cei_import_nonce');

        if (! isset($_FILES['cei_import_file']) || $_FILES['cei_import_file']['error'] !== UPLOAD_ERR_OK) {
            wp_redirect(add_query_arg(['page' => 'cei-import', 'cei_error' => 'upload'], admin_url('tools.php')));
            exit;
        }

        $file_path = $_FILES['cei_import_file']['tmp_name'];
        $strategy  = isset($_POST['cei_strategy']) ? sanitize_text_field($_POST['cei_strategy']) : 'skip';
        $dry_run   = isset($_POST['cei_dry_run']) && '1' === $_POST['cei_dry_run'];

        $results = CEI_Importer::import($file_path, [
            'strategy' => $strategy,
            'dry_run'  => $dry_run,
        ]);

        // Log the event.
        $status = $results['failed'] > 0 ? ($results['imported'] > 0 ? 'partial' : 'failed') : 'success';
        CEI_Logger::log('import', $status, $results);

        set_transient('cei_import_results', $results, 60);
        wp_redirect(add_query_arg(['page' => 'cei-import', 'cei_results' => '1'], admin_url('tools.php')));
        exit;
    }

    private static function render_results(array $results): void {
        $class = $results['failed'] > 0 ? 'notice-warning' : 'notice-success';
        if ($results['failed'] > 0 && $results['imported'] === 0 && $results['updated'] === 0) {
            $class = 'notice-error';
        }
        ?>
        <div class="notice <?php echo $class; ?> is-dismissible">
            <h3><?php esc_html_e('Import Results', 'custom-export-import'); ?></h3>
            <ul>
                <li><?php printf(esc_html__('Total entries: %d', 'custom-export-import'), $results['total']); ?></li>
                <li><?php printf(esc_html__('Imported: %d', 'custom-export-import'), $results['imported']); ?></li>
                <li><?php printf(esc_html__('Updated: %d', 'custom-export-import'), $results['updated']); ?></li>
                <li><?php printf(esc_html__('Skipped: %d', 'custom-export-import'), $results['skipped']); ?></li>
                <li><?php printf(esc_html__('Failed: %d', 'custom-export-import'), $results['failed']); ?></li>
            </ul>
            <?php if (! empty($results['errors'])): ?>
                <details>
                    <summary><?php esc_html_e('View errors', 'custom-export-import'); ?></summary>
                    <ul>
                        <?php foreach ($results['errors'] as $err): ?>
                            <li><code><?php echo esc_html($err); ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        </div>
        <?php
    }
}
```

- [ ] **Commit**

---

### Task 12: Plugin Coordinator

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-plugin.php`

**Responsibility:** Wires everything together. Registers default provider, sets up WP-Cron for log pruning, initializes all components.

- [ ] **Write `class-cei-plugin.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_Plugin {

    private static $instance = null;

    public static function init(): void {
        if (null !== self::$instance) return;
        self::$instance = new self();
    }

    private function __construct() {
        $this->load_dependencies();
        $this->register_default_provider();
        $this->init_components();
        $this->schedule_cron();
    }

    private function load_dependencies(): void {
        $files = [
            'class-cei-registry.php',
            'class-cei-data-provider.php',
            'class-cei-transformer.php',
            'class-cei-logger.php',
            'class-cei-media-handler.php',
            'class-cei-settings.php',
            'class-cei-admin.php',
            'class-cei-exporter.php',
            'class-cei-importer.php',
        ];
        foreach ($files as $file) {
            $path = CEI_DIR . 'includes/' . $file;
            if (file_exists($path)) {
                require_once $path;
            }
        }
        // Load providers.
        $provider_path = CEI_DIR . 'providers/class-cei-default-provider.php';
        if (file_exists($provider_path)) {
            require_once $provider_path;
        }
    }

    private function register_default_provider(): void {
        try {
            CEI_Registry::register(new CEI_Default_Provider());
        } catch (Exception $e) {
            // Silently handle duplicate registration.
        }

        /**
         * Allow third-party providers to register.
         * @param CEI_Registry $registry
         */
        do_action('cei_register_providers', new CEI_Registry());
    }

    private function init_components(): void {
        CEI_Settings::init();
        CEI_Admin::init();

        // Load CLI in WP-CLI context.
        if (defined('WP_CLI') && WP_CLI) {
            $cli_file = CEI_DIR . 'includes/class-cei-cli.php';
            if (file_exists($cli_file)) {
                require_once $cli_file;
            }
        }

        // Load REST controller.
        add_action('rest_api_init', function () {
            $rest_file = CEI_DIR . 'includes/class-cei-rest-controller.php';
            if (file_exists($rest_file)) {
                require_once $rest_file;
                CEI_REST_Controller::init();
            }
        });
    }

    private function schedule_cron(): void {
        if (! wp_next_scheduled('cei_prune_logs')) {
            wp_schedule_event(time(), 'daily', 'cei_prune_logs');
        }
        add_action('cei_prune_logs', ['CEI_Logger', 'prune']);
    }

    public static function activate(): void {
        // Set default options if not set.
        if (false === get_option('cei_default_strategy')) {
            update_option('cei_default_strategy', 'skip');
        }
        if (false === get_option('cei_batch_size')) {
            update_option('cei_batch_size', 50);
        }
        // Flush rewrite rules for REST API.
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        $timestamp = wp_next_scheduled('cei_prune_logs');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'cei_prune_logs');
        }
    }
}
```

- [ ] **Commit**

---

### Task 13: Uninstall Script

**Files:**
- Create: `wp-content/plugins/custom-export-import/uninstall.php`

- [ ] **Write `uninstall.php`**

```php
<?php
/**
 * Uninstall handler for CPT Export & Import.
 * Cleans up all plugin options.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

$options = [
    'cei_enabled_post_types',
    'cei_default_strategy',
    'cei_batch_size',
    'cei_event_log',
];

foreach ($options as $option) {
    if (is_multisite()) {
        delete_site_option($option);
    } else {
        delete_option($option);
    }
}
```

- [ ] **Commit**

---

### Task 14: WP-CLI Commands

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-cli.php`

- [ ] **Write `class-cei-cli.php`**

```php
<?php
defined('ABSPATH') || exit;

if (! class_exists('WP_CLI')) return;

class CEI_CLI extends WP_CLI_Command {

    /**
     * Export CPT data to a JSON file.
     *
     * ## OPTIONS
     *
     * [--post_type=<types>]
     * : Comma-separated post types. Default: all enabled.
     *
     * [--provider=<providers>]
     * : Comma-separated provider IDs. Default: all.
     *
     * [--output=<file>]
     * : Output file path. Default: cpt-export-{date}.json
     *
     * [--post__in=<ids>]
     * : Comma-separated post IDs.
     *
     * ## EXAMPLES
     *     wp cei export --post_type=career,employee --output=backup.json
     */
    public function export($args, $assoc_args) {
        $post_types = isset($assoc_args['post_type']) ? explode(',', $assoc_args['post_type']) : [];
        $providers  = isset($assoc_args['provider']) ? explode(',', $assoc_args['provider']) : [];
        $post__in   = isset($assoc_args['post__in']) ? array_map('intval', explode(',', $assoc_args['post__in'])) : [];
        $output     = $assoc_args['output'] ?? 'cpt-export-' . date('Y-m-d') . '.json';

        $data = CEI_Exporter::export([
            'post_types' => $post_types,
            'providers'  => $providers,
            'post__in'   => $post__in,
        ]);

        $written = file_put_contents($output, wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        if (false === $written) {
            WP_CLI::error(__('Failed to write export file.', 'custom-export-import'));
        }

        CEI_Logger::log('export', 'success', ['total' => count($data['posts']), 'file' => $output]);
        WP_CLI::success(sprintf(__('Exported %d posts to %s', 'custom-export-import'), count($data['posts']), $output));
    }

    /**
     * Import CPT data from a JSON file.
     *
     * ## OPTIONS
     *
     * <file>
     * : Path to the JSON file.
     *
     * [--strategy=<strategy>]
     * : Import strategy: skip, update, duplicate. Default: skip.
     *
     * [--dry-run]
     * : Preview only.
     *
     * ## EXAMPLES
     *     wp cei import backup.json --strategy=update
     *     wp cei import backup.json --dry-run
     */
    public function import($args, $assoc_args) {
        $file     = $args[0] ?? '';
        $strategy = $assoc_args['strategy'] ?? 'skip';
        $dry_run  = isset($assoc_args['dry-run']);

        if (! file_exists($file)) {
            WP_CLI::error(__('File not found.', 'custom-export-import'));
        }

        $results = CEI_Importer::import($file, [
            'strategy' => $strategy,
            'dry_run'  => $dry_run,
        ]);

        WP_CLI::line(sprintf(__('Total: %d | Imported: %d | Updated: %d | Skipped: %d | Failed: %d', 'custom-export-import'),
            $results['total'], $results['imported'], $results['updated'], $results['skipped'], $results['failed']
        ));

        if (! empty($results['errors'])) {
            foreach ($results['errors'] as $err) {
                WP_CLI::warning($err);
            }
        }

        if ($results['failed'] > 0) {
            WP_CLI::error(__('Import completed with errors.', 'custom-export-import'), false);
        } else {
            WP_CLI::success(__('Import completed successfully.', 'custom-export-import'));
        }
    }

    /**
     * List registered data providers.
     */
    public function providers() {
        $providers = CEI_Registry::get_providers();
        if (empty($providers)) {
            WP_CLI::line(__('No providers registered.', 'custom-export-import'));
            return;
        }

        $items = [];
        foreach ($providers as $id => $provider) {
            $items[] = [
                'ID'          => $id,
                'Label'       => $provider->get_label(),
                'Description' => $provider->get_description(),
            ];
        }

        WP_CLI\Utils\format_items('table', $items, ['ID', 'Label', 'Description']);
    }

    /**
     * Get or set plugin settings.
     *
     * ## OPTIONS
     *
     * <command>
     * : get or set
     *
     * [<key>]
     * : Setting key.
     *
     * [<value>]
     * : Setting value (for set).
     */
    public function settings($args, $assoc_args) {
        $command = $args[0] ?? 'get';
        $key     = $args[1] ?? '';
        $value   = $args[2] ?? '';

        if ('get' === $command) {
            if ($key) {
                WP_CLI::line(get_option($key, ''));
            } else {
                WP_CLI::line('enabled_post_types: ' . implode(', ', get_option('cei_enabled_post_types', [])));
                WP_CLI::line('default_strategy: ' . get_option('cei_default_strategy', 'skip'));
                WP_CLI::line('batch_size: ' . get_option('cei_batch_size', 50));
            }
        } elseif ('set' === $command && $key && $value) {
            if ($key === 'enabled_post_types') {
                update_option('cei_enabled_post_types', explode(',', $value));
            } else {
                update_option($key, $value);
            }
            WP_CLI::success(sprintf(__('Setting %s updated.', 'custom-export-import'), $key));
        }
    }
}

WP_CLI::add_command('cei', 'CEI_CLI');
```

- [ ] **Commit**

---

### Task 15: REST API Controller

**Files:**
- Create: `wp-content/plugins/custom-export-import/includes/class-cei-rest-controller.php`

- [ ] **Write `class-cei-rest-controller.php`**

```php
<?php
defined('ABSPATH') || exit;

class CEI_REST_Controller {

    const API_NAMESPACE = 'cei/v1';

    public static function init(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void {
        register_rest_route(self::API_NAMESPACE, '/export', [
            'methods'             => 'POST',
            'callback'            => [self::class, 'handle_export'],
            'permission_callback' => [self::class, 'check_export_permission'],
            'args'                => self::get_export_schema(),
        ]);

        register_rest_route(self::API_NAMESPACE, '/providers', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'handle_providers'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::API_NAMESPACE, '/logs', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'handle_logs'],
            'permission_callback' => [self::class, 'check_export_permission'],
        ]);
    }

    public static function check_export_permission(): bool {
        return current_user_can('manage_options');
    }

    public static function get_export_schema(): array {
        $schema = [
            'post_types' => [
                'type'        => 'array',
                'items'       => ['type' => 'string'],
                'description' => 'Post types to export.',
            ],
            'providers'  => [
                'type'        => 'array',
                'items'       => ['type' => 'string'],
                'description' => 'Provider IDs to include.',
            ],
        ];
        return apply_filters('cei_rest_schema', $schema, '/export');
    }

    public static function handle_export(\WP_REST_Request $request): \WP_REST_Response {
        $data = CEI_Exporter::export([
            'post_types' => $request->get_param('post_types') ?: [],
            'providers'  => $request->get_param('providers') ?: [],
        ]);

        CEI_Logger::log('export', 'success', ['total' => count($data['posts']), 'source' => 'rest']);

        return new \WP_REST_Response([
            'success' => true,
            'data'    => $data,
        ]);
    }

    public static function handle_providers(): \WP_REST_Response {
        $providers = [];
        foreach (CEI_Registry::get_providers() as $id => $provider) {
            $providers[] = [
                'id'          => $id,
                'label'       => $provider->get_label(),
                'description' => $provider->get_description(),
            ];
        }
        return new \WP_REST_Response(['providers' => $providers]);
    }

    public static function handle_logs(): \WP_REST_Response {
        return new \WP_REST_Response(['logs' => CEI_Logger::get_log()]);
    }
}
```

- [ ] **Commit**

---

### Task 16: Readme File

**Files:**
- Create: `wp-content/plugins/custom-export-import/readme.txt`

- [ ] **Write `readme.txt`** — WordPress.org-style plugin readme with description, installation, hooks reference, and FAQ.

---

### Task 17: Final Verification

- [ ] **Verify all PHP files parse without syntax errors**
  ```bash
  php -d error_reporting=0 -r "foreach (glob('wp-content/plugins/custom-export-import/{*.php,includes/*.php,providers/*.php}', GLOB_BRACE) as \$f) { echo php_check_syntax(\$f) ? '.' : '!'; }"
  ```

- [ ] **Activate plugin in WordPress admin**
- [ ] **Run WPCS check on the plugin directory**
- [ ] **Verify Settings page appears:** Settings → CPT Export & Import
- [ ] **Verify Tools pages appear:** Tools → Export CPT Data, Tools → Import CPT Data
- [ ] **Verify export works:** Select a CPT → download JSON → inspect content
- [ ] **Verify import works:** Upload JSON → verify posts created
- [ ] **Verify WP-CLI command:** `wp cei providers list`
- [ ] **Verify REST endpoint:** `curl -X POST https://site.com/wp-json/cei/v1/export`
- [ ] **Commit all files**
