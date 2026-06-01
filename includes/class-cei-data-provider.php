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
