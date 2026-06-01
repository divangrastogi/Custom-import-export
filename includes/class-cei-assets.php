<?php
/**
 * CEI_Assets — Admin asset enqueuing.
 *
 * Handles enqueuing of admin CSS and JavaScript on CEI admin pages.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages admin-side asset registration and enqueuing.
 *
 * @since 2.0.0
 */
class CEI_Assets {

	/**
	 * Register admin asset hooks.
	 *
	 * @since 2.0.0
	 */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue CSS and JS on CEI admin pages.
	 *
	 * @since 2.0.0
	 *
	 * @param string $hook The current admin page hook.
	 */
	public static function enqueue_admin_assets( string $hook ): void {
		if ( ! str_contains( $hook, 'cei-dashboard' ) && ! str_contains( $hook, 'cei-export' ) && ! str_contains( $hook, 'cei-import' ) && ! str_contains( $hook, 'cei-settings' ) ) {
			return;
		}

		$css_file = CEI_DIR . 'admin/css/cei-admin.css';
		if ( file_exists( $css_file ) ) {
			wp_enqueue_style(
				'cei-google-fonts',
				'https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap',
				array(),
				null
			);
			wp_enqueue_style(
				'cei-admin',
				CEI_URL . 'admin/css/cei-admin.css',
				array( 'cei-google-fonts' ),
				CEI_VERSION
			);
			wp_enqueue_style(
				'cei-admin-components',
				CEI_URL . 'admin/css/cei-admin-components.css',
				array( 'cei-admin' ),
				CEI_VERSION
			);
			wp_enqueue_style(
				'cei-admin-components-extended',
				CEI_URL . 'admin/css/cei-admin-components-extended.css',
				array( 'cei-admin-components' ),
				CEI_VERSION
			);
			wp_enqueue_style(
				'cei-admin-components-addons',
				CEI_URL . 'admin/css/cei-admin-components-addons.css',
				array( 'cei-admin-components-extended' ),
				CEI_VERSION
			);
		}

		$js_file = CEI_DIR . 'admin/js/cei-admin.js';
		if ( file_exists( $js_file ) ) {
			wp_enqueue_script(
				'cei-admin',
				CEI_URL . 'admin/js/cei-admin.js',
				array(),
				CEI_VERSION,
				true
			);
			wp_localize_script(
				'cei-admin',
				'ceiAdmin',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'ajaxNonce' => wp_create_nonce( 'cei_ajax_nonce' ),
				)
			);
		}
	}
}
