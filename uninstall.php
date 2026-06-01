<?php
/**
 * Uninstall script for Custom Export Import.
 *
 * @package Custom_Export_Import
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove options.
delete_option('cei_enabled_post_types');
delete_option('cei_default_strategy');
delete_option('cei_batch_size');
delete_option('cei_event_log');

// Remove dynamic background jobs.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'cei_job_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

// Clear scheduled cron.
$timestamp = wp_next_scheduled('cei_prune_logs');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'cei_prune_logs');
}
