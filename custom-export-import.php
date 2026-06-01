<?php
/**
 * Plugin Name: CPT Export & Import
 * Plugin URI:  https://example.com/cei
 * Description: Export and import WordPress CPT data with provider-based extensibility. Handles posts, meta, ACF, taxonomies, media, and custom table data via hookable providers.
 * Version:     1.0.0
 * Author:      Your Name
 * Text Domain: custom-export-import
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires WP:  5.8
 */

defined( 'ABSPATH' ) || exit;

define( 'CEI_VERSION', '1.0.0' );
define( 'CEI_FILE', __FILE__ );
define( 'CEI_DIR', plugin_dir_path( __FILE__ ) );
define( 'CEI_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' .
			esc_html__( 'CPT Export & Import requires PHP 7.4 or higher.', 'custom-export-import' ) .
			'</p></div>';
		}
	);
	return;
}

// Autoloader.
spl_autoload_register(
	function ( $class ) {
		$prefix = 'CEI_';
		if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$base_dir     = CEI_DIR . 'includes/';
		$provider_dir = CEI_DIR . 'providers/';

		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( file_exists( $base_dir . $file ) ) {
			require_once $base_dir . $file;
		} elseif ( file_exists( $provider_dir . $file ) ) {
			require_once $provider_dir . $file;
		}
	}
);

// Activation / deactivation.
register_activation_hook( CEI_FILE, array( 'CEI_Plugin', 'activate' ) );
register_deactivation_hook( CEI_FILE, array( 'CEI_Plugin', 'deactivate' ) );

// Load textdomain.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'custom-export-import', false, dirname( plugin_basename( CEI_FILE ) ) . '/languages' );
	}
);

// Bootstrap.
require_once CEI_DIR . 'includes/class-cei-plugin.php';
CEI_Plugin::init();
