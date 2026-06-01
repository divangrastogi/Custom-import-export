<?php
/**
 * CEI REST Controller
 * REST API endpoints for the Custom Export Import plugin.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-rest-controller.php.
// Hooks: rest_api_init (wired via CEI_Plugin::init_components).
// DB:    none directly (delegates to CEI_Logger).
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * REST API controller for CPT Export & Import.
 *
 * Registers routes and delegates handler logic to CEI_REST_Handlers.
 *
 * @since 1.0.0
 *
 * @see WP_REST_Controller
 */
class CEI_REST_Controller extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'cei/v1';

	/**
	 * Initialize the REST controller and register routes.
	 *
	 * @since 1.0.0
	 */
	public static function init(): void {
		$controller = new self();
		$controller->register_routes();
	}

	/**
	 * Register all REST API routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/export',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'CEI_REST_Handlers', 'handle_export' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'post_types' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Post types to export.', 'custom-export-import' ),
					),
					'providers'  => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Provider IDs to include.', 'custom-export-import' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'CEI_REST_Handlers', 'handle_import' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'strategy' => array(
						'type'        => 'string',
						'enum'        => array( 'skip', 'update', 'duplicate' ),
						'default'     => 'skip',
						'description' => __( 'Import strategy.', 'custom-export-import' ),
					),
					'dry_run'  => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'Preview only.', 'custom-export-import' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/log',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'CEI_REST_Handlers', 'handle_log' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'limit' => array(
						'type'    => 'integer',
						'default' => 20,
						'minimum' => 1,
						'maximum' => 100,
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/providers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'CEI_REST_Handlers', 'handle_providers' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	/**
	 * Check if the current user has permission to use the endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if user can manage_options.
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}
}
