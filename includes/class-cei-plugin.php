<?php
/**
 * CEI_Plugin — Plugin Coordinator
 *
 * Wires all CEI components together: loads dependencies, registers the default
 * provider, fires the cei_register_providers action, initializes Settings and
 * Admin, sets up WP-Cron for log pruning, and handles activation/deactivation.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin coordinator for CPT Export & Import.
 *
 * Singleton. All initialization happens via self::init().
 *
 * @since 1.0.0
 */
class CEI_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Initialize the plugin.
	 *
	 * Creates the singleton instance and wires all components.
	 *
	 * @since 1.0.0
	 */
	public static function init(): void {
		if ( null !== self::$instance ) {
			return;
		}
		self::$instance = new self();
	}

	/**
	 * Constructor. Private to enforce singleton.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->register_default_provider();
		$this->init_components();
		$this->schedule_cron();
		$this->register_mime_types();
	}

	/**
	 * Load all required dependency files.
	 *
	 * Uses file_exists checks so missing files don't fatally error.
	 *
	 * @since 1.0.0
	 */
	private function load_dependencies(): void {
		$files = array(
			'class-cei-registry.php',
			'class-cei-data-provider.php',
			'class-cei-transformer.php',
			'class-cei-logger.php',
			'class-cei-media-handler.php',
			'class-cei-settings.php',
			'class-cei-admin.php',
			'class-cei-exporter.php',
			'class-cei-importer.php',
			'class-cei-job.php',
			'class-cei-background-processor.php',
			'class-cei-admin-ajax.php',
		);

		foreach ( $files as $file ) {
			$path = CEI_DIR . 'includes/' . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		// Load providers.
		$provider_path = CEI_DIR . 'providers/class-cei-default-provider.php';
		if ( file_exists( $provider_path ) ) {
			require_once $provider_path;
		}
	}

	/**
	 * Register the default data provider and fire the extension action.
	 *
	 * @since 1.0.0
	 */
	private function register_default_provider(): void {
		try {
			CEI_Registry::register( new CEI_Default_Provider() );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Silently handle duplicate registration.
		}

		/**
		 * Allow third-party providers to register themselves.
		 *
		 * @since 1.0.0
		 *
		 * @param CEI_Registry $registry The provider registry.
		 */
		do_action( 'cei_register_providers', new CEI_Registry() );
	}

	/**
	 * Initialize all plugin components.
	 *
	 * @since 1.0.0
	 */
	private function init_components(): void {
		CEI_Settings::init();
		CEI_Admin::init();
		CEI_Background_Processor::init();
		CEI_Admin_Ajax::init();
		CEI_Assets::init();

		if ( class_exists( 'CEI_Admin_Taxonomy' ) ) {
			CEI_Admin_Taxonomy::init();
		}

		// Load CLI in WP-CLI context.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$cli_file = CEI_DIR . 'includes/class-cei-cli.php';
			if ( file_exists( $cli_file ) ) {
				require_once $cli_file;
			}
		}

		// Load REST controller on rest_api_init.
		add_action(
			'rest_api_init',
			function () {
				$rest_file = CEI_DIR . 'includes/class-cei-rest-controller.php';
				if ( file_exists( $rest_file ) ) {
					require_once $rest_file;
					CEI_REST_Controller::init();
				}
			}
		);
	}

	/**
	 * Schedule daily cron to prune old log entries.
	 *
	 * @since 1.0.0
	 */
	private function schedule_cron(): void {
		if ( ! wp_next_scheduled( 'cei_prune_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'cei_prune_logs' );
		}
		add_action( 'cei_prune_logs', array( 'CEI_Logger', 'prune' ) );
	}

	/**
	 * Register JSON MIME type for file uploads.
	 *
	 * @since 2.0.0
	 */
	private function register_mime_types(): void {
		add_filter(
			'upload_mimes',
			function ( $mimes ) {
				if ( ! isset( $mimes['json'] ) ) {
					$mimes['json'] = 'application/json';
				}
				return $mimes;
			}
		);
	}

	/**
	 * Activation hook.
	 *
	 * Sets default options and flushes rewrite rules for REST API.
	 *
	 * @since 1.0.0
	 */
	public static function activate(): void {
		if ( false === get_option( 'cei_default_strategy' ) ) {
			update_option( 'cei_default_strategy', 'skip' );
		}
		if ( false === get_option( 'cei_batch_size' ) ) {
			update_option( 'cei_batch_size', 50 );
		}
		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook.
	 *
	 * Unschedules the log pruning cron event.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( 'cei_prune_logs' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'cei_prune_logs' );
		}
	}
}
