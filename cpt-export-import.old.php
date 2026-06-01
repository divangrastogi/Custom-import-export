<?php
/**
 * Plugin Name: CPT Export & Import (Career + Employee)
 * Description: Temporary utility to export/import Career & Employee CPTs with ACF data, featured images, and taxonomy terms.
 * Version: 1.0
 */

if (! defined('ABSPATH')) exit;

class CPT_Export_Import
{
    private $post_types = ['career', 'employee'];

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_pages']);
        add_action('admin_post_cpt_export', [$this, 'handle_export']);
        add_action('admin_post_cpt_import', [$this, 'handle_import']);
    }

    public function add_admin_pages()
    {
        add_management_page(
            'CPT Export',
            'CPT Export',
            'manage_options',
            'cpt-export',
            [$this, 'render_export_page']
        );
        add_management_page(
            'CPT Import',
            'CPT Import',
            'manage_options',
            'cpt-import',
            [$this, 'render_import_page']
        );
    }

    /* ── RENDER PAGES ── */

    public function render_export_page()
    {
        if (! current_user_can('manage_options')) wp_die('Access denied.');
?>
        <div class="wrap">
            <h1>Export Career & Employee Data</h1>
            <p>Downloads a JSON file containing all Career & Employee posts with ACF fields, featured images, and taxonomy terms.</p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <?php wp_nonce_field('cpt_export_action', 'cpt_export_nonce'); ?>
                <input type="hidden" name="action" value="cpt_export">
                <?php submit_button('Download Export JSON', 'primary'); ?>
            </form>
        </div>
<?php
    }

    public function render_import_page()
    {
        if (! current_user_can('manage_options')) wp_die('Access denied.');

        if (isset($_GET['imported'])) {
            $count = intval($_GET['imported']);
            echo '<div class="notice notice-success"><p>Import complete. ' . esc_html($count) . ' posts processed.</p></div>';
        }
        if (isset($_GET['error'])) {
            echo '<div class="notice notice-error"><p>' . esc_html($_GET['error']) . '</p></div>';
        }
?>
        <div class="wrap">
            <h1>Import Career & Employee Data</h1>
            <p>Upload a JSON file previously exported via the CPT Export tool. Existing posts with the same slug will be skipped.</p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('cpt_import_action', 'cpt_import_nonce'); ?>
                <input type="hidden" name="action" value="cpt_import">
                <p><input type="file" name="import_file" accept=".json" required></p>
                <?php submit_button('Import JSON', 'primary'); ?>
            </form>
        </div>
<?php
    }

    /* ── EXPORT ── */

    public function handle_export()
    {
        if (! current_user_can('manage_options')) wp_die('Access denied.');
        check_admin_referer('cpt_export_action', 'cpt_export_nonce');

        $data = [
            'exported_at' => current_time('mysql'),
            'site_url'    => site_url(),
            'posts'       => [],
        ];

        foreach ($this->post_types as $pt) {
            $posts = get_posts([
                'post_type'      => $pt,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
            ]);

            foreach ($posts as $post) {
                $entry = [
                    'post_type'    => $post->post_type,
                    'post_title'   => $post->post_title,
                    'post_name'    => $post->post_name,
                    'post_content' => $post->post_content,
                    'post_excerpt' => $post->post_excerpt,
                    'menu_order'   => $post->menu_order,
                    'meta'         => [],
                    'image_url'    => '',
                    'terms'        => [],
                ];

                $meta = get_post_meta($post->ID);
                foreach ($meta as $key => $vals) {
                    if (strpos($key, '_') === 0) continue;
                    $entry['meta'][$key] = maybe_unserialize($vals[0]);
                }

                $thumb_id = get_post_thumbnail_id($post->ID);
                if ($thumb_id) {
                    $entry['image_url'] = wp_get_attachment_url($thumb_id);
                }

                $taxonomies = get_object_taxonomies($post->post_type, 'names');
                foreach ($taxonomies as $tax) {
                    $terms = wp_get_post_terms($post->ID, $tax, ['fields' => 'all']);
                    if (! is_wp_error($terms) && ! empty($terms)) {
                        foreach ($terms as $term) {
                            $entry['terms'][] = [
                                'taxonomy' => $term->taxonomy,
                                'slug'     => $term->slug,
                                'name'     => $term->name,
                            ];
                        }
                    }
                }

                $data['posts'][] = $entry;
            }
        }

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="cpt-export-' . date('Y-m-d') . '.json"');
        echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* ── IMPORT ── */

    public function handle_import()
    {
        if (! current_user_can('manage_options')) wp_die('Access denied.');
        check_admin_referer('cpt_import_action', 'cpt_import_nonce');

        if (! isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            wp_redirect(add_query_arg(['page' => 'cpt-import', 'error' => urlencode('File upload failed.')], admin_url('tools.php')));
            exit;
        }

        $json = file_get_contents($_FILES['import_file']['tmp_name']);
        $data = json_decode($json, true);

        if (! $data || ! isset($data['posts'])) {
            wp_redirect(add_query_arg(['page' => 'cpt-import', 'error' => urlencode('Invalid JSON format.')], admin_url('tools.php')));
            exit;
        }

        $count = 0;
        foreach ($data['posts'] as $entry) {
            $existing = get_posts([
                'name'           => $entry['post_name'],
                'post_type'      => $entry['post_type'],
                'post_status'    => 'any',
                'posts_per_page' => 1,
            ]);

            if (! empty($existing)) continue;

            $post_id = wp_insert_post([
                'post_title'   => $entry['post_title'],
                'post_name'    => $entry['post_name'],
                'post_content' => $entry['post_content'],
                'post_excerpt' => $entry['post_excerpt'],
                'post_type'    => $entry['post_type'],
                'post_status'  => 'publish',
                'menu_order'   => $entry['menu_order'],
            ]);

            if (is_wp_error($post_id)) continue;

            foreach ($entry['meta'] as $key => $val) {
                update_post_meta($post_id, $key, $val);
            }

            if (! empty($entry['image_url'])) {
                $this->import_image($post_id, $entry['image_url']);
            }

            if (! empty($entry['terms'])) {
                foreach ($entry['terms'] as $t) {
                    $term = get_term_by('slug', $t['slug'], $t['taxonomy']);
                    if ($term) {
                        wp_set_object_terms($post_id, (int) $term->term_id, $t['taxonomy'], true);
                    }
                }
            }

            $count++;
        }

        wp_redirect(add_query_arg(['page' => 'cpt-import', 'imported' => $count], admin_url('tools.php')));
        exit;
    }

    private function import_image($post_id, $image_url)
    {
        if (! filter_var($image_url, FILTER_VALIDATE_URL)) return;

        $attachment_id = $this->get_attachment_by_url($image_url);
        if ($attachment_id) {
            set_post_thumbnail($post_id, $attachment_id);
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url($image_url);
        if (is_wp_error($tmp)) return;

        $file_array = [
            'name'     => basename($image_url),
            'tmp_name' => $tmp,
        ];

        $att_id = media_handle_sideload($file_array, $post_id);
        if (is_wp_error($att_id)) {
            @unlink($tmp);
            return;
        }

        set_post_thumbnail($post_id, $att_id);
    }

    private function get_attachment_by_url($url)
    {
        global $wpdb;
        $attachment = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE guid = %s AND post_type = 'attachment'",
            $url
        ));
        return $attachment ? (int) $attachment : 0;
    }
}

new CPT_Export_Import();
