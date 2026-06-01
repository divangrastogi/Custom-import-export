<?php
/**
 * CEI_Admin_Ajax — AJAX endpoint handler for background job progress polling.
 *
 * Provides the cei_job_status endpoint used by the admin progress UI
 * to poll for job progress updates without blocking the page.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-admin-ajax.php.
// Hooks: wp_ajax_cei_job_status.
// DB:    no custom tables created.
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Handles AJAX requests for job status polling.
 *
 * @since 1.0.0
 */
class CEI_Admin_Ajax {

	/**
	 * Register the AJAX action.
	 *
	 * @since 1.0.0
	 */
	public static function init(): void {
		add_action( 'wp_ajax_cei_job_status', array( self::class, 'status' ) );
		add_action( 'admin_post_cei_download_export', array( self::class, 'download_export' ) );
		add_action( 'wp_ajax_cei_purge_exports', array( 'CEI_Admin_Ajax_Maintenance', 'purge_exports' ) );
		add_action( 'wp_ajax_cei_clear_logs', array( 'CEI_Admin_Ajax_Maintenance', 'clear_logs' ) );
		add_action( 'wp_ajax_cei_cancel_cron', array( 'CEI_Admin_Ajax_Maintenance', 'cancel_cron' ) );
		add_action( 'wp_ajax_cei_cancel_active_migration', array( 'CEI_Admin_Ajax_Maintenance', 'cancel_active_migration' ) );
	}

	/**
	 * Return the current job status as JSON.
	 *
	 * Accepts ?type=export|import and ?id=specific-job-uuid.
	 * Returns the job data or null if no matching job exists.
	 *
	 * @since 1.0.0
	 */
	public static function status(): void {
		check_ajax_referer( 'cei_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Access denied.' ) );
		}

		$type = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'export';
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';

		// Specific job look-up.
		if ( ! empty( $id ) ) {
			$job = CEI_Job::get( $id );
			if ( $job ) {
				wp_send_json_success( $job->to_array() );
			}
			wp_send_json_success( null );
		}

		// Check for active job first.
		$job = CEI_Job::get_active( $type );
		if ( $job ) {
			wp_send_json_success( $job->to_array() );
		}

		// Check for recently completed job.
		$completed = CEI_Job::get_jobs( $type, 1, CEI_Job::STATUS_COMPLETED );
		if ( ! empty( $completed ) ) {
			wp_send_json_success( $completed[0]->to_array() );
		}

		// No job found.
		wp_send_json_success( null );
	}

	/**
	 * Serve export file download through admin-post with security checks.
	 *
	 * Requires manage_options capability and a valid nonce.
	 * Sends the JSON file as a download attachment.
	 *
	 * @since 1.0.0
	 */
	public static function download_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Access denied.' );
		}
		check_admin_referer( 'cei_download_export', 'nonce' );

		$job_id    = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$file_path = '';

		if ( preg_match( '/^[a-f0-9\-]{36}$/i', $job_id ) ) {
			$job = CEI_Job::get( $job_id );
			if ( $job && 'export' === $job->type && CEI_Job::STATUS_COMPLETED === $job->status ) {
				$file_path = $job->config['output_file'] ?? '';
			}

			if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
				$upload_dir = wp_upload_dir();
				$short_id   = substr( $job_id, 0, 8 );
				$fallback   = $upload_dir['basedir'] . '/cei-exports/export-' . $short_id . '.json';
				if ( file_exists( $fallback ) ) {
					$file_path = $fallback;
				}
			}
		}

		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			wp_die( 'Export file not found.' );
		}

		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="cpt-export-' . esc_attr( substr( $job_id, 0, 8 ) ) . '.json"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

}

