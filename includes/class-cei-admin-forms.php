<?php
/**
 * CEI_Admin_Forms — Admin form rendering.
 *
 * Renders the export and import forms with improved accessibility
 * (fieldset legends, labeled controls, CSS classes).
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders export and import forms for the CEI admin pages.
 */
class CEI_Admin_Forms {

	/**
	 * Shared form renderer with improved accessibility.
	 *
	 * @param string $type 'export' or 'import'.
	 */
	public static function render_form( string $type ): void {
		if ( 'export' === $type ) {
			self::render_export_form();
		} else {
			self::render_import_form();
		}
	}

	/** Render the export form with fieldset groups and intro text. */
	private static function render_export_form(): void {
		$pts = CEI_Settings::get_enabled_post_types();
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Export CPT Data', 'custom-export-import' ) . '</h1>';
		echo '<p class="cei-page-intro">' . esc_html__( 'Select the post types and data providers to export. The export runs in the background and you will be able to download the JSON file when complete.', 'custom-export-import' ) . '</p>';
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		wp_nonce_field( 'cei_export_action', 'cei_export_nonce' );
		echo '<input type="hidden" name="action" value="cei_export">';

		echo '<fieldset class="cei-form-section">';
		echo '<legend><h2>' . esc_html__( 'Post Types', 'custom-export-import' ) . '</h2></legend>';
		if ( empty( $pts ) ) {
			echo '<p><em>' . esc_html__( 'No post types enabled.', 'custom-export-import' ) . '</em></p>';
		} else {
			foreach ( $pts as $pt ) {
				$pto = get_post_type_object( $pt );
				echo '<p><label><input type="checkbox" name="cei_export_pt[]" value="' . esc_attr( $pt ) . '" checked> ' . esc_html( $pto->label ?? $pt ) . '</label></p>';
			}
		}
		echo '</fieldset>';

		echo '<fieldset class="cei-form-section">';
		echo '<legend><h2>' . esc_html__( 'Data Providers', 'custom-export-import' ) . '</h2></legend>';
		foreach ( CEI_Registry::get_providers() as $id => $pr ) {
			echo '<p><label><input type="checkbox" name="cei_export_providers[]" value="' . esc_attr( $id ) . '" ' . checked( $pr->is_enabled_by_default(), true, false ) . '> <strong>' . esc_html( $pr->get_label() ) . '</strong> &mdash; ' . esc_html( $pr->get_description() ) . '</label></p>';
		}
		echo '</fieldset>';

		/**
		 * Fires on the export admin page for extensions.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cei_admin_page_export' );
		submit_button( __( 'Start Export', 'custom-export-import' ), 'primary', 'submit', true, array( 'class' => 'cei-start-button' ) );
		echo '</form></div>';
	}

	/** Render the import form with labeled controls and fieldset groups. */
	private static function render_import_form(): void {
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Import CPT Data', 'custom-export-import' ) . '</h1>';
		echo '<p class="cei-page-intro">' . esc_html__( 'Upload a valid JSON export file and choose your import strategy. The import runs in the background.', 'custom-export-import' ) . '</p>';
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" enctype="multipart/form-data">';
		wp_nonce_field( 'cei_import_action', 'cei_import_nonce' );
		echo '<input type="hidden" name="action" value="cei_import">';

		echo '<fieldset class="cei-form-section">';
		echo '<legend><h2>' . esc_html__( 'Import Settings', 'custom-export-import' ) . '</h2></legend>';
		echo '<table class="form-table">';
		echo '<tr><th><label for="import_file">' . esc_html__( 'JSON File', 'custom-export-import' ) . '</label></th>';
		echo '<td><input type="file" name="cei_import_file" id="import_file" accept=".json" required></td></tr>';
		echo '<tr><th><label for="cei_strategy">' . esc_html__( 'Strategy', 'custom-export-import' ) . '</label></th>';
		echo '<td><select name="cei_strategy" id="cei_strategy">';
		echo '<option value="skip">' . esc_html__( 'Skip', 'custom-export-import' ) . '</option>';
		echo '<option value="update">' . esc_html__( 'Update', 'custom-export-import' ) . '</option>';
		echo '<option value="duplicate">' . esc_html__( 'Duplicate', 'custom-export-import' ) . '</option>';
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Dry Run', 'custom-export-import' ) . '</th>';
		echo '<td><label for="cei_dry_run"><input type="checkbox" name="cei_dry_run" id="cei_dry_run" value="1"> ' . esc_html__( 'Preview only', 'custom-export-import' ) . '</label></td></tr>';
		echo '</table>';
		echo '</fieldset>';

		/**
		 * Fires on the import admin page for extensions.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cei_admin_page_import' );
		submit_button( __( 'Start Import', 'custom-export-import' ), 'primary', 'submit', true, array( 'class' => 'cei-start-button' ) );
		echo '</form></div>';
	}
}
