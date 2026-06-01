<?php
/**
 * CEI_Admin_Ajax_Maintenance — AJAX endpoints for Maintenance & WP-Cron Operations.
 *
 * Provides endpoints for purging export files, clearing migration logs, and canceling cron jobs.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

class CEI_Admin_Ajax_Maintenance {

	/**
	 * Delete all generated export JSON files from the uploads directory.
	 *
	 * @since 2.0.0
	 */
	public static function purge_exports(): void {
		check_ajax_referer( 'cei_purge_exports', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'custom-export-import' ) ) );
		}

		$upload_dir = wp_upload_dir();
		$dir        = $upload_dir['basedir'] . '/cei-exports/';
		$count      = 0;

		if ( is_dir( $dir ) ) {
			$files = glob( $dir . '/*.json' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) ) {
						wp_delete_file( $file );
						$count++;
					}
				}
			}
		}

		wp_send_json_success(
			array(
				'message'      => sprintf( __( 'Purged %d export files.', 'custom-export-import' ), $count ),
				'current_size' => '0 B',
			)
		);
	}

	/**
	 * Clear all logs history in wp_options.
	 *
	 * @since 2.0.0
	 */
	public static function clear_logs(): void {
		check_ajax_referer( 'cei_clear_logs', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'custom-export-import' ) ) );
		}

		CEI_Logger::clear();

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'cei_job_%'
			)
		);

		wp_send_json_success(
			array(
				'message' => __( 'Plugin migration logs cleared successfully.', 'custom-export-import' ),
			)
		);
	}

	/**
	 * Securely unschedule WP-Cron events.
	 *
	 * @since 2.0.0
	 */
	public static function cancel_cron(): void {
		// 1. Retrieve and sanitize the cron_name input parameter.
		$cron_name = '';
		if ( isset( $_POST['cron_name'] ) ) {
			$cron_name = sanitize_text_field( wp_unslash( $_POST['cron_name'] ) );
		} elseif ( isset( $_GET['cron_name'] ) ) {
			$cron_name = sanitize_text_field( wp_unslash( $_GET['cron_name'] ) );
		}

		// 2. Ensure cron_name is strictly in the allowed whitelist.
		$whitelist = array( 'cei_prune_logs', 'cei_process_batch' );
		if ( ! in_array( $cron_name, $whitelist, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid cron event name.', 'custom-export-import' ) ) );
		}

		// 3. Verify the action-specific CSRF nonce.
		check_ajax_referer( 'cei_cancel_cron_' . $cron_name, 'nonce' );

		// 4. Verify capabilities.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'custom-export-import' ) ) );
		}

		// 5. Retrieve the next scheduled timestamp and unschedule it.
		$timestamp = wp_next_scheduled( $cron_name );
		if ( ! $timestamp ) {
			wp_send_json_error( array( 'message' => __( 'Cron event is not scheduled.', 'custom-export-import' ) ) );
		}

		$unscheduled = wp_unschedule_event( $timestamp, $cron_name );
		if ( ! $unscheduled ) {
			wp_send_json_error( array( 'message' => __( 'Failed to unschedule cron event.', 'custom-export-import' ) ) );
		}

		// 6. If cei_process_batch is cancelled, mark current active job to failed and log.
		if ( 'cei_process_batch' === $cron_name ) {
			$active_job = CEI_Job::get_active();
			if ( $active_job ) {
				$active_job->status = CEI_Job::STATUS_FAILED;
				$active_job->save();
				CEI_Logger::log(
					$active_job->type,
					'failed',
					array(
						'message' => __( 'Job execution cancelled by administrator via WP-Cron manager.', 'custom-export-import' ),
					)
				);
			} else {
				CEI_Logger::log(
					'import',
					'failed',
					array(
						'message' => __( 'Batch process cron unscheduled by administrator, but no active job was found.', 'custom-export-import' ),
					)
				);
			}
		}

		// 7. Return success payload.
		wp_send_json_success(
			array(
				'message' => sprintf( __( 'Successfully unscheduled cron event "%s".', 'custom-export-import' ), $cron_name ),
			)
		);
	}

	/** Force stop and cancel any currently active migration. */
	public static function cancel_active_migration(): void {
		check_ajax_referer( 'cei_cancel_active_migration', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'custom-export-import' ) ) );
		}
		$active_job = CEI_Job::get_active();
		if ( ! $active_job ) {
			wp_send_json_error( array( 'message' => __( 'No active migration found.', 'custom-export-import' ) ) );
		}
		$active_job->status              = CEI_Job::STATUS_FAILED;
		$active_job->progress['errors'][] = __( 'Migration manually cancelled by administrator.', 'custom-export-import' );
		$active_job->save();
		$timestamp = wp_next_scheduled( 'cei_process_batch' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'cei_process_batch' );
		}
		$upload_dir = wp_upload_dir();
		$pattern    = $upload_dir['basedir'] . '/cei-imports/chunks/' . $active_job->id . '-chunk-*.json';
		$files      = glob( $pattern );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
		CEI_Logger::log( $active_job->type, 'failed', array( 'message' => __( 'Migration manually cancelled by administrator.', 'custom-export-import' ) ) );
		wp_send_json_success( array( 'message' => __( 'Migration cancelled successfully.', 'custom-export-import' ) ) );
	}
}
