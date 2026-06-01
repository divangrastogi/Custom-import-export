<?php
/**
 * CEI REST Handlers
 * Handler implementations for CEI REST API endpoints.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-rest-handlers.php.
// Hooks: none — called by CEI_REST_Controller.
// DB:    reads cei_event_log option via CEI_Logger.
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Handler implementations for CEI REST API endpoints.
 *
 * Separated from the controller to keep each file under 200 lines.
 *
 * @since 1.0.0
 */
class CEI_REST_Handlers {

	/**
	 * Handle POST /cei/v1/export — trigger export and return JSON data.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response The export response.
	 */
	public static function handle_export( WP_REST_Request $request ): WP_REST_Response {
		$pt_param   = $request->get_param( 'post_types' );
		$prov_param = $request->get_param( 'providers' );

		$post_types = ! empty( $pt_param ) ? $pt_param : CEI_Settings::get_enabled_post_types();
		$providers  = ! empty( $prov_param ) ? $prov_param : array_keys( CEI_Registry::get_providers() );

		$job = new CEI_Job(
			'export',
			array(
				'post_types' => $post_types,
				'providers'  => $providers,
				'batch_size' => absint( get_option( 'cei_batch_size', 50 ) ),
			)
		);

		CEI_Background_Processor::start_job( $job );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Export job dispatched successfully.', 'custom-export-import' ),
				'job_id'  => $job->id,
				'status'  => $job->status,
			),
			202
		);
	}

	/**
	 * Handle POST /cei/v1/import — import an uploaded JSON file asynchronously.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response The import response.
	 */
	public static function handle_import( WP_REST_Request $request ): WP_REST_Response {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) || UPLOAD_ERR_OK !== $files['file']['error'] ) {
			$error_message = __( 'No file uploaded or upload error.', 'custom-export-import' );
			if ( ! empty( $files['file']['error'] ) ) {
				$error_message .= ' ' . sprintf(
					/* translators: %d: PHP upload error code */
					__( 'Error code: %d', 'custom-export-import' ),
					$files['file']['error']
				);
			}
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => $error_message,
				),
				400
			);
		}

		$filename = sanitize_file_name( basename( $files['file']['name'] ) );
		$file_info = wp_check_filetype_and_ext( $files['file']['tmp_name'], $filename );
		if ( ! $file_info['type'] || 'json' !== $file_info['ext'] ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Invalid file type. Only JSON is allowed.', 'custom-export-import' ),
				),
				400
			);
		}

		$ud  = wp_upload_dir();
		$dir = $ud['basedir'] . '/cei-imports/';
		wp_mkdir_p( $dir );
		$fp  = $dir . time() . '-' . $filename;

		if ( ! move_uploaded_file( $files['file']['tmp_name'], $fp ) ) {
			if ( ! copy( $files['file']['tmp_name'], $fp ) ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'message' => __( 'Failed to move uploaded file.', 'custom-export-import' ),
					),
					500
				);
			}
		}

		$strategy_param = $request->get_param( 'strategy' );
		$strategy       = ! empty( $strategy_param ) ? $strategy_param : 'skip';
		$dry_run        = (bool) $request->get_param( 'dry_run' );

		$job = new CEI_Job(
			'import',
			array(
				'file_path'  => $fp,
				'strategy'   => $strategy,
				'dry_run'    => $dry_run,
				'batch_size' => absint( get_option( 'cei_batch_size', 50 ) ),
			)
		);

		CEI_Background_Processor::start_job( $job );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Import job dispatched successfully.', 'custom-export-import' ),
				'job_id'  => $job->id,
				'status'  => $job->status,
			),
			202
		);
	}

	/**
	 * Handle GET /cei/v1/log — get recent log entries.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response The log entries.
	 */
	public static function handle_log( WP_REST_Request $request ): WP_REST_Response {
		$limit_param = $request->get_param( 'limit' );
		$limit       = ! empty( $limit_param ) ? $limit_param : 20;
		$log         = CEI_Logger::get_log();

		return new WP_REST_Response(
			array(
				'success' => true,
				'total'   => count( $log ),
				'entries' => array_slice( $log, -$limit ),
			)
		);
	}

	/**
	 * Handle GET /cei/v1/providers — list registered providers.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response The providers list.
	 */
	public static function handle_providers( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$providers = CEI_Registry::get_providers();
		$data      = array();

		foreach ( $providers as $id => $provider ) {
			$data[] = array(
				'id'          => $id,
				'label'       => $provider->get_label(),
				'description' => $provider->get_description(),
				'enabled'     => $provider->is_enabled_by_default(),
			);
		}

		return new WP_REST_Response(
			array(
				'success'   => true,
				'total'     => count( $data ),
				'providers' => $data,
			)
		);
	}
}
