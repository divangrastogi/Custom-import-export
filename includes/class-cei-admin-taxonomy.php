<?php
/**
 * CEI_Admin_Taxonomy — Taxonomy export/import admin UI.
 *
 * Adds taxonomy export/import UI sections to the CEI admin pages by hooking
 * into existing CEI actions. Does NOT modify any existing CEI files.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into CEI admin page actions to provide taxonomy export/import UI.
 *
 * @since 2.0.0
 */
class CEI_Admin_Taxonomy {

	/**
	 * Register all hooks.
	 *
	 * @since 2.0.0
	 */
	public static function init(): void {
		add_action( 'cei_admin_page_export', array( self::class, 'render_export_type_selector' ), 5 );
		add_action( 'admin_post_cei_export', array( self::class, 'intercept_export' ), 5 );
		add_action( 'cei_admin_page_import', array( self::class, 'render_import_info' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_taxonomy_js' ) );
	}

	/**
	 * Enqueue taxonomy toggle script on the export page.
	 *
	 * @since 2.0.0
	 */
	public static function enqueue_taxonomy_js(): void {
		if ( function_exists( 'get_current_screen' ) && str_contains( get_current_screen()->id ?? '', 'cei-export' ) ) {
			wp_add_inline_script( 'cei-admin', self::get_toggle_script() );
		}
	}

	/**
	 * Return the taxonomy toggle JavaScript.
	 *
	 * Moves the export type section to the form top and toggles
	 * post type / taxonomy visibility on radio change.
	 *
	 * @since 2.0.0
	 * @return string
	 */
	public static function get_toggle_script(): string {
		return <<<'JS'
( function() {
	var section = document.getElementById( 'cei-export-type-section' );
	var form = section ? section.closest( 'form' ) : null;
	if ( section && form && form.firstChild ) {
		form.insertBefore( section, form.firstChild );
	}
	var radios = document.querySelectorAll( 'input[name="cei_export_type"]' );
	var taxDiv = document.getElementById( 'cei-taxonomy-options' );
	function toggle() {
		var isTax = document.querySelector( 'input[name="cei_export_type"][value="taxonomy"]:checked' );
		if ( taxDiv ) { taxDiv.style.display = isTax ? 'block' : 'none'; }
		document.querySelectorAll( 'input[name="cei_export_pt[]"]' ).forEach( function( cb ) {
			var p = cb.closest( '.cei-checkbox-card' );
			if ( p ) { p.style.display = isTax ? 'none' : 'block'; }
		} );
		document.querySelectorAll( 'h2' ).forEach( function( h2 ) {
			if ( h2.textContent.indexOf( 'Data Providers' ) !== -1 ) {
				h2.style.display = isTax ? 'none' : 'block';
				var n = h2.nextElementSibling;
				while ( n && n.tagName === 'P' ) {
					n.style.display = isTax ? 'none' : 'block';
					n = n.nextElementSibling;
				}
			}
		} );
	}
	radios.forEach( function( r ) { r.addEventListener( 'change', toggle ); } );
	toggle();
} )();
JS;
	}

	/**
	 * Render the export type radio selector and taxonomy dropdown.
	 *
	 * @since 2.0.0
	 */
	public static function render_export_type_selector(): void {
		?>
		<div id="cei-export-type-section">
			<h2><?php esc_html_e( 'Export Type', 'custom-export-import' ); ?></h2>
			<fieldset class="cei-radio-group">
				<legend class="screen-reader-text"><?php esc_html_e( 'Export Type', 'custom-export-import' ); ?></legend>
				<label class="cei-radio-label"><input type="radio" name="cei_export_type" value="post" checked> <?php esc_html_e( 'Posts', 'custom-export-import' ); ?></label>
				<label class="cei-radio-label"><input type="radio" name="cei_export_type" value="taxonomy"> <?php esc_html_e( 'Taxonomies', 'custom-export-import' ); ?></label>
			</fieldset>
			<div id="cei-taxonomy-options" class="cei-taxonomy-options cei-hidden" style="display:none">
				<h2><?php esc_html_e( 'Select Taxonomy', 'custom-export-import' ); ?></h2>
				<select name="cei_export_taxonomy">
					<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) : ?>
						<option value="<?php echo esc_attr( $tax->name ); ?>">
							<?php echo esc_html( $tax->label ); ?> (<?php echo esc_html( $tax->name ); ?>)
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php
	}

	/**
	 * Intercept taxonomy export submissions before the main handler.
	 *
	 * Runs at priority 5 so it fires before CEI_Admin::handle_export() (priority 10).
	 * For taxonomy exports, processes the job and redirects. For post exports,
	 * returns early and lets the main handler run.
	 *
	 * @since 2.0.0
	 */
	public static function intercept_export(): void {
		if ( ! isset( $_POST['cei_export_type'] ) || 'taxonomy' !== $_POST['cei_export_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'custom-export-import' ) );
		}
		check_admin_referer( 'cei_export_action', 'cei_export_nonce' );

		$taxonomy = isset( $_POST['cei_export_taxonomy'] ) ? sanitize_text_field( wp_unslash( $_POST['cei_export_taxonomy'] ) ) : '';

		if ( ! taxonomy_exists( $taxonomy ) ) {
			wp_die( esc_html__( 'Invalid taxonomy.', 'custom-export-import' ) );
		}

		$job = new CEI_Job(
			'export',
			array(
				'export_type' => 'taxonomy',
				'taxonomy'    => $taxonomy,
				'batch_size'  => absint( get_option( 'cei_batch_size', 50 ) ),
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

	/**
	 * Render import info note on the import page.
	 *
	 * @since 2.0.0
	 */
	public static function render_import_info(): void {
		echo '<p class="description">' . esc_html__( 'Taxonomy term imports are auto-detected. Upload a valid term export JSON file.', 'custom-export-import' ) . '</p>';
	}
}
