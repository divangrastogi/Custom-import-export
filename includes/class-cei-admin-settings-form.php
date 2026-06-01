<?php
/**
 * CEI_Admin_Settings_Form — Premium Settings & Maintenance Forms.
 *
 * Renders the custom glassmorphism settings forms and the storage maintenance controls.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

class CEI_Admin_Settings_Form {

	/**
	 * Renders the premium settings form within our dashboard tab.
	 */
	public static function render_settings_form(): void {
		$saved_pt = get_option( 'cei_enabled_post_types', array() );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$saved_strategy = get_option( 'cei_default_strategy', 'skip' );
		$batch_size = get_option( 'cei_batch_size', 50 );

		?>
		<div class="cei-form-container">
			<div class="cei-form-intro">
				<h2><?php esc_html_e( 'System Settings', 'custom-export-import' ); ?></h2>
				<p><?php esc_html_e( 'Fine-tune core plugin parameters, default strategies, and custom post type configurations.', 'custom-export-import' ); ?></p>
			</div>

			<form method="post" action="options.php" class="cei-modern-form">
				<?php settings_fields( 'cei_settings_group' ); ?>

				<!-- General Settings Group -->
				<div class="cei-form-fieldset">
					<h3><?php esc_html_e( 'General Configuration', 'custom-export-import' ); ?></h3>
					
					<div class="cei-input-group">
						<label for="cei_batch_size" class="cei-label-title"><?php esc_html_e( 'Operation Batch Size', 'custom-export-import' ); ?></label>
						<p class="cei-field-desc"><?php esc_html_e( 'Defines the number of items processed per database transaction batch (Higher sizes speed up migrations but consume more memory).', 'custom-export-import' ); ?></p>
						<input type="number" name="cei_batch_size" id="cei_batch_size" value="<?php echo intval( $batch_size ); ?>" min="10" max="500" step="10" class="cei-number-input">
					</div>
				</div>

				<!-- Import Strategy Card -->
				<div class="cei-form-fieldset">
					<h3><?php esc_html_e( 'Default Import Conflict Strategy', 'custom-export-import' ); ?></h3>
					
					<div class="cei-input-group">
						<p class="cei-field-desc"><?php esc_html_e( 'Configure system behavior when an imported record has the same post slug as an existing record.', 'custom-export-import' ); ?></p>
						<div class="cei-select-wrapper">
							<select name="cei_default_strategy" id="cei_default_strategy">
								<option value="skip" <?php selected( $saved_strategy, 'skip' ); ?>><?php esc_html_e( 'Skip existing records (Protect original)', 'custom-export-import' ); ?></option>
								<option value="update" <?php selected( $saved_strategy, 'update' ); ?>><?php esc_html_e( 'Overwrite existing records (Merge incoming data)', 'custom-export-import' ); ?></option>
								<option value="duplicate" <?php selected( $saved_strategy, 'duplicate' ); ?>><?php esc_html_e( 'Create duplicates (Generate unique slugs)', 'custom-export-import' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<!-- Post Types Card Checklist -->
				<div class="cei-form-fieldset">
					<h3><?php esc_html_e( 'Enabled Migration Targets', 'custom-export-import' ); ?></h3>
					<p class="cei-field-desc"><?php esc_html_e( 'Select which custom post types are allowed to be packaged or overwritten by the engine.', 'custom-export-import' ); ?></p>
					
					<div class="cei-checkbox-grid">
						<?php
						foreach ( $post_types as $pt ) {
							if ( 'attachment' === $pt->name ) {
								continue;
							}
							$count = wp_count_posts( $pt->name );
							$total = ( $count->publish ?? 0 ) + ( $count->draft ?? 0 );
							$is_checked = in_array( $pt->name, $saved_pt, true ) || empty( $saved_pt );
							?>
							<label class="cei-checkbox-card">
								<input type="checkbox" name="cei_enabled_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( $is_checked ); ?>>
								<span class="cei-checkbox-custom"></span>
								<span class="cei-checkbox-label-group">
									<strong class="cei-cb-title"><?php echo esc_html( $pt->label ); ?></strong>
									<span class="cei-cb-meta"><?php echo esc_html( $pt->name ); ?></span>
								</span>
							</label>
							<?php
						}
						?>
					</div>
				</div>

				<div class="cei-form-submit">
					<button type="submit" class="cei-btn-submit" name="submit">
						<?php esc_html_e( 'Save System Settings', 'custom-export-import' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders the storage maintenance and system logs audit panels.
	 */
	public static function render_maintenance_tab(): void {
		if ( class_exists( 'CEI_Admin_Maintenance_Form' ) ) {
			CEI_Admin_Maintenance_Form::render_maintenance_tab();
		}
	}
}
