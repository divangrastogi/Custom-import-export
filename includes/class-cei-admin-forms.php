<?php
/**
 * CEI_Admin_Forms — Redesigned Premium Admin Forms.
 *
 * Renders highly visual, modern export and import forms with bento integration.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

class CEI_Admin_Forms {

	/**
	 * Main form entry point.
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

	/**
	 * Renders a stunning export form with a visual grid.
	 */
	private static function render_export_form(): void {
		$pts = CEI_Settings::get_enabled_post_types();
		?>
		<div class="cei-form-container">
			<div class="cei-form-intro">
				<h2><?php esc_html_e( 'Export Data Configuration', 'custom-export-import' ); ?></h2>
				<p><?php esc_html_e( 'Configure your data migration package. Exports run asynchronously in the background.', 'custom-export-import' ); ?></p>
			</div>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="cei-modern-form">
				<?php wp_nonce_field( 'cei_export_action', 'cei_export_nonce' ); ?>
				<input type="hidden" name="action" value="cei_export">

				<!-- Export Type Toggle placeholder (injected by taxonomy plugin at runtime) -->
				<?php do_action( 'cei_admin_page_export' ); ?>

				<!-- Post Types Panel -->
				<div class="cei-form-fieldset" id="cei-post-types-selection">
					<h3><?php esc_html_e( 'Select Post Types', 'custom-export-import' ); ?></h3>
					<p class="cei-field-desc"><?php esc_html_e( 'Choose which content types will be packaged into the JSON archive.', 'custom-export-import' ); ?></p>
					
					<?php if ( ! empty( $pts ) ) : ?>
						<div class="cei-checkbox-grid">
							<?php
							foreach ( $pts as $pt ) {
								$pto = get_post_type_object( $pt );
								$count = wp_count_posts( $pt );
								$total = ( $count->publish ?? 0 ) + ( $count->draft ?? 0 );
								?>
								<label class="cei-checkbox-card">
									<input type="checkbox" name="cei_export_pt[]" value="<?php echo esc_attr( $pt ); ?>" checked>
									<span class="cei-checkbox-custom"></span>
									<span class="cei-checkbox-label-group">
										<strong class="cei-cb-title"><?php echo esc_html( $pto->label ?? $pt ); ?></strong>
										<span class="cei-cb-meta"><?php printf( esc_html( _n( '%d post', '%d posts', $total, 'custom-export-import' ) ), intval( $total ) ); ?></span>
									</span>
								</label>
								<?php
							}
							?>
						</div>
					<?php endif; ?>
				</div>

				<!-- Data Providers Panel -->
				<div class="cei-form-fieldset">
					<h2><?php esc_html_e( 'Data Providers', 'custom-export-import' ); ?></h2>
					<p class="cei-field-desc"><?php esc_html_e( 'Toggle additional data structures to bundle with selected posts.', 'custom-export-import' ); ?></p>
					
					<div class="cei-providers-list">
						<?php foreach ( CEI_Registry::get_providers() as $id => $pr ) : ?>
							<label class="cei-provider-row">
								<div class="cei-provider-check-group">
									<input type="checkbox" name="cei_export_providers[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $pr->is_enabled_by_default(), true ); ?>>
									<span class="cei-checkbox-custom"></span>
								</div>
								<div class="cei-provider-meta">
									<strong class="cei-provider-label"><?php echo esc_html( $pr->get_label() ); ?></strong>
									<p class="cei-provider-desc"><?php echo esc_html( $pr->get_description() ); ?></p>
								</div>
							</label>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="cei-form-submit">
					<button type="submit" class="cei-btn-submit" name="submit">
						<?php esc_html_e( 'Generate Export Archive', 'custom-export-import' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders a premium import form with drag-and-drop auto-detection.
	 */
	private static function render_import_form(): void {
		?>
		<div class="cei-form-container">
			<div class="cei-form-intro">
				<h2><?php esc_html_e( 'Import Data Package', 'custom-export-import' ); ?></h2>
				<p><?php esc_html_e( 'Upload your previously exported JSON file to restore custom post types and taxonomies.', 'custom-export-import' ); ?></p>
			</div>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data" class="cei-modern-form">
				<?php wp_nonce_field( 'cei_import_action', 'cei_import_nonce' ); ?>
				<input type="hidden" name="action" value="cei_import">

				<!-- Drag and Drop Upload Box -->
				<div class="cei-form-fieldset">
					<h3><?php esc_html_e( 'JSON Archive File', 'custom-export-import' ); ?></h3>
					<div class="cei-drag-drop-zone" id="cei-drag-drop-zone">
						<div class="cei-upload-icon-box">
							<svg width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z"/></svg>
						</div>
						<p class="cei-upload-text"><?php esc_html_e( 'Drag your JSON export file here or click to browse.', 'custom-export-import' ); ?></p>
						<p class="cei-upload-subtext"><?php esc_html_e( 'Supports standard custom-export-import packages up to 32MB', 'custom-export-import' ); ?></p>
						<input type="file" name="cei_import_file" id="import_file" accept=".json" required>
						
						<!-- Detection Feedback banner -->
						<div id="cei-detection-banner" class="cei-detection-banner cei-hidden">
							<div class="cei-banner-success-indicator">✓</div>
							<div class="cei-banner-details">
								<h4 id="cei-detect-title"><?php esc_html_e( 'Auto-Detected Package', 'custom-export-import' ); ?></h4>
								<p id="cei-detect-info"></p>
							</div>
						</div>
					</div>
				</div>

				<!-- Settings Fieldset -->
				<div class="cei-form-fieldset">
					<h3><?php esc_html_e( 'Import Configuration', 'custom-export-import' ); ?></h3>
					
					<div class="cei-input-group">
						<label for="cei_strategy" class="cei-label-title"><?php esc_html_e( 'Conflict Resolution Strategy', 'custom-export-import' ); ?></label>
						<p class="cei-field-desc"><?php esc_html_e( 'Specify how to handle incoming records that match existing post slugs.', 'custom-export-import' ); ?></p>
						<div class="cei-select-wrapper">
							<select name="cei_strategy" id="cei_strategy">
								<option value="skip" selected><?php esc_html_e( 'Skip existing records (Keep original)', 'custom-export-import' ); ?></option>
								<option value="update"><?php esc_html_e( 'Overwrite existing records (Merge changes)', 'custom-export-import' ); ?></option>
								<option value="duplicate"><?php esc_html_e( 'Create duplicates (Generate new unique slug)', 'custom-export-import' ); ?></option>
							</select>
						</div>
					</div>

					<!-- Dry Run Row Toggle -->
					<div class="cei-toggle-row">
						<div class="cei-toggle-meta">
							<strong class="cei-toggle-title"><?php esc_html_e( 'Dry Run Simulation', 'custom-export-import' ); ?></strong>
							<p class="cei-field-desc"><?php esc_html_e( 'Perform the entire import in memory and generate reports without writing to the database.', 'custom-export-import' ); ?></p>
						</div>
						<label class="cei-switch-label">
							<input type="checkbox" name="cei_dry_run" id="cei_dry_run" value="1">
							<span class="cei-switch-slider"></span>
						</label>
					</div>
				</div>

				<?php do_action( 'cei_admin_page_import' ); ?>

				<div class="cei-form-submit">
					<button type="submit" class="cei-btn-submit" name="submit">
						<?php esc_html_e( 'Initialize Import Sequence', 'custom-export-import' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}
}
