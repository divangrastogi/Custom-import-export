<?php
/**
 * CEI_Admin — Admin action handlers.
 *
 * Handles export/import form submissions and admin page registration.
 * Render methods live in CEI_Admin_Render (see class-cei-admin-render.php).
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin action handlers for background-job-aware export & import.
 */
class CEI_Admin {

	/** Register admin hooks. */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_admin_pages' ) );
		add_action( 'admin_post_cei_export', array( self::class, 'handle_export' ) );
		add_action( 'admin_post_cei_import', array( self::class, 'handle_import' ) );
	}

	/** Register Tools submenu pages. Render callbacks in CEI_Admin_Render. */
	public static function add_admin_pages(): void {
		add_menu_page(
			__( 'CPT Migration Hub', 'custom-export-import' ),
			__( 'CPT Migration Hub', 'custom-export-import' ),
			'manage_options',
			'cei-dashboard',
			array( 'CEI_Admin_Render', 'render_dashboard_page' ),
			'dashicons-migrate',
			99
		);
	}

	/** Handle export submission — start background job. */
	public static function handle_export(): void {
		self::check_cap();
		check_admin_referer( 'cei_export_action', 'cei_export_nonce' );
		$pts = isset( $_POST['cei_export_pt'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cei_export_pt'] ) ) : array();
		$prv = isset( $_POST['cei_export_providers'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cei_export_providers'] ) ) : array();
		$job = new CEI_Job(
			'export',
			array(
				'post_types' => $pts,
				'providers'  => $prv,
				'batch_size' => absint( get_option( 'cei_batch_size', 50 ) ),
			)
		);
		CEI_Background_Processor::start_job( $job );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'cei-dashboard',
					'tab'    => 'export',
					'job_id' => $job->id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Handle import submission — save file, start background job. */
	public static function handle_import(): void {
		self::check_cap();
		check_admin_referer( 'cei_import_action', 'cei_import_nonce' );
		if ( ! isset( $_FILES['cei_import_file'], $_FILES['cei_import_file']['error'] ) || UPLOAD_ERR_OK !== $_FILES['cei_import_file']['error'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'      => 'cei-dashboard',
						'tab'       => 'import',
						'cei_error' => 'upload',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}
		$ud  = wp_upload_dir();
		$dir = $ud['basedir'] . '/cei-imports/';
		wp_mkdir_p( $dir );
		$filename = sanitize_file_name( basename( $_FILES['cei_import_file']['name'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
 
		// Validate file is JSON.
		$file_info = wp_check_filetype_and_ext( $_FILES['cei_import_file']['tmp_name'], $filename ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $file_info['type'] || 'json' !== $file_info['ext'] ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'      => 'cei-dashboard',
						'tab'       => 'import',
						'cei_error' => 'invalid_file',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$fp = $dir . time() . '-' . $filename;
		move_uploaded_file( $_FILES['cei_import_file']['tmp_name'], $fp ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$strategy = isset( $_POST['cei_strategy'] ) ? sanitize_text_field( wp_unslash( $_POST['cei_strategy'] ) ) : 'skip';
		$dry_run  = isset( $_POST['cei_dry_run'] ) && '1' === $_POST['cei_dry_run'];
		$job      = new CEI_Job(
			'import',
			array(
				'file_path'  => $fp,
				'strategy'   => $strategy,
				'dry_run'    => $dry_run,
				'batch_size' => absint( get_option( 'cei_batch_size', 50 ) ),
			)
		);
		CEI_Background_Processor::start_job( $job );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'cei-dashboard',
					'tab'    => 'import',
					'job_id' => $job->id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Capability gate. */
	public static function check_cap(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Access denied.' );
		}
	}

	/**
	 * Retrieve total size of export JSON files.
	 *
	 * @return string
	 */
	public static function get_exports_total_size(): string {
		$upload_dir = wp_upload_dir();
		$dir        = $upload_dir['basedir'] . '/cei-exports/';
		$size       = 0;
		if ( is_dir( $dir ) ) {
			$files = glob( $dir . '/*.json' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) ) {
						$size += filesize( $file );
					}
				}
			}
		}
		return size_format( $size );
	}

	/**
	 * Retrieve count of logs in database.
	 *
	 * @return int
	 */
	public static function get_logs_total_count(): int {
		return count( CEI_Logger::get_log() );
	}
}
