<?php
/**
 * CEI_Admin_Render — Unified dashboard and tabbed page rendering.
 *
 * Renders the single consolidated CPT Migration Hub dashboard page.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

// Load helper trait dependency.
$helper_trait = CEI_DIR . 'includes/trait-cei-admin-render-tabs.php';
if ( file_exists( $helper_trait ) ) {
	require_once $helper_trait;
}

/**
 * Renders unified CEI dashboard and tab components.
 */
class CEI_Admin_Render {

	use CEI_Admin_Render_Tabs_Trait;

	/** Render the consolidated tabbed dashboard. */
	public static function render_dashboard_page(): void {
		CEI_Admin::check_cap();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'export';
		?>
		<div class="wrap cei-dashboard-wrap">
			<h1><?php esc_html_e( 'CPT Migration Hub', 'custom-export-import' ); ?></h1>
			
			<div class="cei-dashboard-layout cei-bento-grid">
				<!-- Main Tab Content Area (Left side) -->
				<div class="cei-dashboard-main" style="flex: 1; min-width: 0;">
					<h2 class="nav-tab-wrapper">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=cei-dashboard&tab=export' ) ); ?>" class="nav-tab cei-tab-trigger <?php echo 'export' === $tab ? 'nav-tab-active active' : ''; ?>" data-tab="export">
							<?php esc_html_e( 'Export', 'custom-export-import' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=cei-dashboard&tab=import' ) ); ?>" class="nav-tab cei-tab-trigger <?php echo 'import' === $tab ? 'nav-tab-active active' : ''; ?>" data-tab="import">
							<?php esc_html_e( 'Import', 'custom-export-import' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=cei-dashboard&tab=settings' ) ); ?>" class="nav-tab cei-tab-trigger <?php echo 'settings' === $tab ? 'nav-tab-active active' : ''; ?>" data-tab="settings">
							<?php esc_html_e( 'Settings', 'custom-export-import' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=cei-dashboard&tab=maintenance' ) ); ?>" class="nav-tab cei-tab-trigger <?php echo 'maintenance' === $tab ? 'nav-tab-active active' : ''; ?>" data-tab="maintenance">
							<?php esc_html_e( 'Maintenance', 'custom-export-import' ); ?>
						</a>
					</h2>
					<div class="cei-tab-content" style="margin-top: 20px;">
						<?php
						switch ( $tab ) {
							case 'import':
								self::render_import_tab();
								break;
							case 'settings':
								self::render_settings_tab();
								break;
							case 'maintenance':
								self::render_maintenance_tab();
								break;
							case 'export':
							default:
								self::render_export_tab();
								break;
						}
						?>
					</div>
				</div>

				<!-- Persistent Sidebar Activity Tracker (Right side) -->
				<div class="cei-dashboard-sidebar" style="width: 320px; flex-shrink: 0;">
					<?php self::render_sidebar_activity_tracker(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/** Render progress bar. */
	private static function render_progress( CEI_Job $j ): void {
		?>
		<div class="cei-progress-wrapper cei-active-job-details" data-job-id="<?php echo esc_attr( $j->id ); ?>" data-job-type="<?php echo esc_attr( $j->type ); ?>">
			<div class="notice notice-info">
				<p><strong><?php esc_html_e( 'Processing...', 'custom-export-import' ); ?></strong></p>
				<div class="cei-progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="<?php esc_attr_e( 'Job progress', 'custom-export-import' ); ?>">
					<div id="cei-progress-fill" class="cei-progress-fill" style="width:0%"></div>
				</div>
				<p id="cei-progress-text" class="cei-progress-text"><?php esc_html_e( 'Initializing...', 'custom-export-import' ); ?></p>
				<p id="cei-progress-status" class="cei-progress-status"><em><?php esc_html_e( 'Auto-updates. Safe to reload.', 'custom-export-import' ); ?></em></p>
			</div>
		</div>
		<input type="hidden" id="cei-job-id" value="<?php echo esc_attr( $j->id ); ?>">
		<input type="hidden" id="cei-job-type" value="<?php echo esc_attr( $j->type ); ?>">
		<?php wp_nonce_field( 'cei_ajax_nonce', 'cei_ajax_nonce' ); ?>
		<?php
	}

	/** Render completed state. */
	private static function render_completed( string $e, string $t ): void {
		?>
		<div class="notice notice-success">
			<?php echo wp_kses_post( $e ); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=cei-dashboard&tab=' . $t . '&new=1' ) ); ?>" class="button"><?php esc_html_e( 'Start New', 'custom-export-import' ); ?></a></p>
		</div>
		<?php
	}

	/** Build results HTML. */
	private static function get_results_html( array $r ): string {
		$h = '<h3>' . esc_html__( 'Import Results', 'custom-export-import' ) . '</h3><ul>';
		$h .= '<li>' . sprintf( esc_html__( 'Total: %d', 'custom-export-import' ), intval( $r['total'] ?? 0 ) ) . '</li>';
		$h .= '<li>' . sprintf( esc_html__( 'Imported: %d', 'custom-export-import' ), intval( $r['imported'] ?? 0 ) ) . '</li>';
		$h .= '<li>' . sprintf( esc_html__( 'Updated: %d', 'custom-export-import' ), intval( $r['updated'] ?? 0 ) ) . '</li>';
		$h .= '<li>' . sprintf( esc_html__( 'Skipped: %d', 'custom-export-import' ), intval( $r['skipped'] ?? 0 ) ) . '</li>';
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
