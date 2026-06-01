<?php
/**
 * CEI_Admin_Render — Admin page rendering.
 *
 * Renders export/import admin pages with progress bars and results.
 * Form rendering lives in CEI_Admin_Forms (class-cei-admin-forms.php).
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders CEI admin pages. Delegates form rendering to CEI_Admin_Forms.
 */
class CEI_Admin_Render {

	/** Render export: progress / completed / form. */
	public static function render_export_page(): void {
		CEI_Admin::check_cap();
		$active = CEI_Job::get_active( 'export' );
		if ( $active ) {
			self::render_progress( $active, __( 'Export CPT Data', 'custom-export-import' ) );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['new'] ) ) {
			$c = CEI_Job::get_jobs( 'export', 1, CEI_Job::STATUS_COMPLETED );
			if ( ! empty( $c ) && ! empty( $c[0]->config['output_file'] ) ) {
				$download_url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'cei_download_export',
							'job_id' => $c[0]->id,
						),
						admin_url( 'admin-post.php' )
					),
					'cei_download_export',
					'nonce'
				);
				self::render_completed(
					__( 'Export CPT Data', 'custom-export-import' ),
					'<a href="' . esc_url( $download_url ) . '" class="button button-primary">' . esc_html__( 'Download JSON', 'custom-export-import' ) . '</a>',
					'cei-export'
				);
				return;
			}
		}
		CEI_Admin_Forms::render_form( 'export' );
	}

	/** Render import: progress / completed / form. */
	public static function render_import_page(): void {
		CEI_Admin::check_cap();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['cei_error'] ) && 'upload' === $_GET['cei_error'] ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Upload failed. Please try again with a valid JSON file.', 'custom-export-import' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['cei_error'] ) && 'invalid_file' === $_GET['cei_error'] ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Invalid file type. Only JSON files are allowed. Please select a file with a .json extension.', 'custom-export-import' ) . '</p></div>';
		}
		$active = CEI_Job::get_active( 'import' );
		if ( $active ) {
			self::render_progress( $active, __( 'Import CPT Data', 'custom-export-import' ) );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['new'] ) ) {
			$c = CEI_Job::get_jobs( 'import', 1, CEI_Job::STATUS_COMPLETED );
			if ( ! empty( $c ) ) {
				self::render_completed( __( 'Import CPT Data', 'custom-export-import' ), self::get_results_html( $c[0]->progress ), 'cei-import' );
				return;
			}
		}
		CEI_Admin_Forms::render_form( 'import' );
	}

	/**
	 * Render progress bar with ARIA support.
	 *
	 * @param CEI_Job $j Active job.
	 * @param string  $t Page title.
	 */
	private static function render_progress( CEI_Job $j, string $t ): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $t ); ?></h1>
			<div class="notice notice-info">
				<p><strong><?php esc_html_e( 'Processing...', 'custom-export-import' ); ?></strong></p>
				<div class="cei-progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="<?php esc_attr_e( 'Export progress', 'custom-export-import' ); ?>">
					<div id="cei-progress-fill" class="cei-progress-fill" style="width:0%"></div>
				</div>
				<p id="cei-progress-text" class="cei-progress-text"><?php esc_html_e( 'Initializing...', 'custom-export-import' ); ?></p>
				<p id="cei-progress-status" class="cei-progress-status"><em><?php esc_html_e( 'Auto-updates. Safe to reload.', 'custom-export-import' ); ?></em></p>
			</div>
			<input type="hidden" id="cei-job-id" value="<?php echo esc_attr( $j->id ); ?>">
			<input type="hidden" id="cei-job-type" value="<?php echo esc_attr( $j->type ); ?>">
			<?php wp_nonce_field( 'cei_ajax_nonce', 'cei_ajax_nonce' ); ?>
		</div>
		<?php
	}

	/**
	 * Render completed state.
	 *
	 * @param string $t Page title.
	 * @param string $e Extra HTML (kses-post-safe).
	 * @param string $s Admin slug.
	 */
	private static function render_completed( string $t, string $e, string $s ): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $t ); ?></h1>
			<div class="notice notice-success is-dismissible">
				<?php echo wp_kses_post( $e ); ?>
				<p><a href="<?php echo esc_url( add_query_arg( 'new', '1', admin_url( 'tools.php?page=' . $s ) ) ); ?>" class="button"><?php esc_html_e( 'Start New', 'custom-export-import' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Build results HTML.
	 *
	 * @param array $r Progress data.
	 * @return string
	 */
	private static function get_results_html( array $r ): string {
		$h = '<h3>' . esc_html__( 'Import Results', 'custom-export-import' ) . '</h3><ul>';
		/* translators: %d: total number of items */
		$h .= '<li>' . sprintf( esc_html__( 'Total: %d', 'custom-export-import' ), intval( $r['total'] ?? 0 ) ) . '</li>';
		/* translators: %d: number of imported items */
		$h .= '<li>' . sprintf( esc_html__( 'Imported: %d', 'custom-export-import' ), intval( $r['imported'] ?? 0 ) ) . '</li>';
		/* translators: %d: number of updated items */
		$h .= '<li>' . sprintf( esc_html__( 'Updated: %d', 'custom-export-import' ), intval( $r['updated'] ?? 0 ) ) . '</li>';
		/* translators: %d: number of skipped items */
		$h .= '<li>' . sprintf( esc_html__( 'Skipped: %d', 'custom-export-import' ), intval( $r['skipped'] ?? 0 ) ) . '</li>';
		/* translators: %d: number of failed items */
		$h .= '<li>' . sprintf( esc_html__( 'Failed: %d', 'custom-export-import' ), intval( $r['failed'] ?? 0 ) ) . '</li></ul>';
		if ( ! empty( $r['errors'] ) ) {
			$h .= '<details><summary>' . esc_html__( 'View errors', 'custom-export-import' ) . '</summary><ul>';
			foreach ( $r['errors'] as $e ) {
				$h .= '<li><code>' . esc_html( $e ) . '</code></li>';
			}
			$h .= '</ul></details>';
		}
		return $h;
	}
}
