<?php
/**
 * CEI_Admin_Render_Tabs_Trait — Tabs rendering helpers.
 *
 * Split from class-cei-admin-render.php to stay under the 200-line limit.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trait containing tab rendering methods for CEI_Admin_Render.
 */
trait CEI_Admin_Render_Tabs_Trait {

	/** Render the Export Tab. */
	private static function render_export_tab(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['new'] ) ) {
			$jobs = CEI_Job::get_jobs( 'export', -1, CEI_Job::STATUS_COMPLETED );
			foreach ( $jobs as $j ) {
				$j->delete();
			}
		}
		$active = CEI_Job::get_active( 'export' );
		if ( $active ) {
			self::render_progress( $active );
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
					'<a href="' . esc_url( $download_url ) . '" class="button button-primary">' . esc_html__( 'Download JSON', 'custom-export-import' ) . '</a>',
					'export'
				);
				return;
			}
		}
		CEI_Admin_Forms::render_form( 'export' );
	}

	/** Render the Import Tab. */
	private static function render_import_tab(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['new'] ) ) {
			$jobs = CEI_Job::get_jobs( 'import', -1, CEI_Job::STATUS_COMPLETED );
			foreach ( $jobs as $j ) {
				$j->delete();
			}
		}
		$active = CEI_Job::get_active( 'import' );
		if ( $active ) {
			self::render_progress( $active );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['new'] ) ) {
			$c = CEI_Job::get_jobs( 'import', 1, CEI_Job::STATUS_COMPLETED );
			if ( ! empty( $c ) ) {
				self::render_completed( self::get_results_html( $c[0]->progress ), 'import' );
				return;
			}
		}
		CEI_Admin_Forms::render_form( 'import' );
	}

	/** Render the Settings Tab (Bento Glassmorphic). */
	private static function render_settings_tab(): void {
		if ( class_exists( 'CEI_Admin_Settings_Form' ) ) {
			CEI_Admin_Settings_Form::render_settings_form();
		}
	}

	/** Render the Maintenance Tab (Bento Glassmorphic). */
	private static function render_maintenance_tab(): void {
		if ( class_exists( 'CEI_Admin_Settings_Form' ) ) {
			CEI_Admin_Settings_Form::render_maintenance_tab();
		}
	}

	/** Render the Persistent Sidebar Activity Tracker. */
	private static function render_sidebar_activity_tracker(): void {
		$log_entries = CEI_Logger::get_log();
		?>
		<div class="cei-bento-card cei-glass-card cei-activity-tracker-card" style="background:#fff; padding:20px; border-radius:8px; border:1px solid #ccd0d4; box-shadow:0 1px 1px rgba(0,0,0,.04);">
			<h3 style="margin-top:0; border-bottom:1px solid #eee; padding-bottom:10px;">
				<span class="dashicons dashicons-list-view" style="vertical-align:text-bottom; margin-right:5px;"></span>
				<?php esc_html_e( 'Activity Tracker', 'custom-export-import' ); ?>
			</h3>
			<?php if ( empty( $log_entries ) ) : ?>
				<p style="color:#666; font-style:italic;"><?php esc_html_e( 'No migration events recorded yet.', 'custom-export-import' ); ?></p>
			<?php else : ?>
				<ul class="cei-activity-timeline" style="margin:0; padding:0; list-style:none;">
					<?php foreach ( array_slice( $log_entries, 0, 5 ) as $entry ) : ?>
						<li class="cei-timeline-item" style="margin-bottom:15px; border-bottom:1px solid #f9f9f9; padding-bottom:10px;">
							<div class="cei-timeline-meta" style="font-size:11px; color:#888;">
								<?php echo esc_html( $entry['created_at'] ); ?>
							</div>
							<div class="cei-timeline-action" style="font-weight:600; font-size:13px; margin:2px 0;">
								<?php echo esc_html( ucfirst( $entry['action'] ) ); ?>: 
								<span class="cei-badge cei-badge-<?php echo esc_attr( $entry['status'] ); ?>" style="font-size:10px; padding:2px 6px; border-radius:4px; font-weight:normal; background:<?php echo 'success' === $entry['status'] ? '#e5f5fa' : '#fbeae5'; ?>; color:<?php echo 'success' === $entry['status'] ? '#007cba' : '#d63638'; ?>;">
									<?php echo esc_html( strtoupper( $entry['status'] ) ); ?>
								</span>
							</div>
							<div class="cei-timeline-desc" style="font-size:12px; color:#555;">
								<?php
								$sum = $entry['summary'] ?? array();
								if ( 'export' === $entry['action'] ) {
									printf( esc_html__( 'Exported %d items.', 'custom-export-import' ), intval( $sum['total'] ?? 0 ) );
									if ( 'success' === $entry['status'] && ! empty( $sum['job_id'] ) ) {
										$download_url = wp_nonce_url(
											add_query_arg(
												array(
													'action' => 'cei_download_export',
													'job_id' => $sum['job_id'],
												),
												admin_url( 'admin-post.php' )
											),
											'cei_download_export',
											'nonce'
										);
										echo ' <a href="' . esc_url( $download_url ) . '" class="cei-sidebar-download-link" style="color:#007cba; text-decoration:underline; margin-left:5px;">' . esc_html__( 'Download JSON', 'custom-export-import' ) . '</a>';
									}
								} else {
									printf( esc_html__( 'Imported %d, Updated %d, Skipped %d.', 'custom-export-import' ), intval( $sum['imported'] ?? 0 ), intval( $sum['updated'] ?? 0 ), intval( $sum['skipped'] ?? 0 ) );
								}
								?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}
}
