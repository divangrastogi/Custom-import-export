<?php
/**
 * CEI_Admin_Maintenance_Helper — Helper functions for Storage & Cron Maintenance.
 *
 * Provides helper functions for calculating export storage size and counting log records.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

class CEI_Admin_Maintenance_Helper {

	/**
	 * Calculates the total size on disk of export files.
	 */
	public static function get_exports_size(): string {
		$upload_dir = wp_upload_dir();
		$export_dir = $upload_dir['basedir'] . '/cei-exports/';
		$size       = 0;
		if ( is_dir( $export_dir ) ) {
			$files = glob( $export_dir . '*.{json,zip}', GLOB_BRACE );
			if ( is_array( $files ) ) {
				foreach ( $files as $fp ) {
					if ( file_exists( $fp ) ) {
						$size += filesize( $fp );
					}
				}
			}
		}
		if ( $size <= 0 ) {
			return '0 bytes';
		}
		$units = array( 'B', 'KB', 'MB', 'GB' );
		$i     = 0;
		while ( $size >= 1024 && $i < count( $units ) - 1 ) {
			$size /= 1024;
			$i++;
		}
		return round( $size, 1 ) . ' ' . $units[ $i ];
	}

	/**
	 * Gets the total count of log job records.
	 */
	public static function get_logs_count(): int {
		global $wpdb;
		$like = 'cei_job_%';
		$sql  = "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $like ) );
	}
}
