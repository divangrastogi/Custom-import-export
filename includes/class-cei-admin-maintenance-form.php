<?php
/**
 * CEI_Admin_Maintenance_Form — Storage & Cron Maintenance Form.
 *
 * Renders the maintenance tab containing storage size, log clears, and WP-Cron engines.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

class CEI_Admin_Maintenance_Form {

	/**
	 * Renders the storage maintenance and system logs audit panels.
	 */
	public static function render_maintenance_tab(): void {
		$exports_size = CEI_Admin_Maintenance_Helper::get_exports_size();
		$logs_count   = CEI_Admin_Maintenance_Helper::get_logs_count();

		?>
		<div class="cei-form-container">
			<div class="cei-form-intro">
				<h2><?php esc_html_e( 'Maintenance & System Storage', 'custom-export-import' ); ?></h2>
				<p><?php esc_html_e( 'Manage generated migration files, purge storage caches, and clean database transaction audit tables.', 'custom-export-import' ); ?></p>
			</div>

			<div class="cei-maintenance-grid">
				<?php
				$active_job = CEI_Job::get_active();
				if ( $active_job ) :
					?>
					<div class="cei-maintenance-card cei-card-soft cei-card-urgent" style="grid-column: span 2;">
						<div style="display: flex; align-items: center; gap: 16px;">
							<div class="cei-m-icon">
								<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
							</div>
							<div class="cei-m-content">
								<h3><?php esc_html_e( 'Active Migration Detected', 'custom-export-import' ); ?></h3>
								<p><?php esc_html_e( 'A background migration process is currently running. You can force stop and cancel it below.', 'custom-export-import' ); ?></p>
							</div>
						</div>
						<div style="font-size: 13px; background: rgba(0,0,0,0.02); padding: 12px; border-radius: 6px;">
							<strong><?php esc_html_e( 'Job Type:', 'custom-export-import' ); ?></strong> <?php echo esc_html( ucfirst( $active_job->type ) ); ?><br>
							<strong><?php esc_html_e( 'Job ID:', 'custom-export-import' ); ?></strong> <code><?php echo esc_html( $active_job->id ); ?></code>
						</div>
						<div>
							<button type="button" class="cei-btn-danger" id="cei-btn-cancel-active-migration" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cei_cancel_active_migration' ) ); ?>">
								<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
								<?php esc_html_e( 'Force Stop & Cancel Migration', 'custom-export-import' ); ?>
							</button>
						</div>
					</div>
				<?php endif; ?>
				<!-- Export Storage Card -->
				<div class="cei-maintenance-card cei-card-soft">
					<div class="cei-m-icon">
						<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
					</div>
					<div class="cei-m-content">
						<h3><?php esc_html_e( 'Export Archive Storage', 'custom-export-import' ); ?></h3>
						<p><?php esc_html_e( 'Total size of JSON export archives stored in your server uploads directory.', 'custom-export-import' ); ?></p>
						<div class="cei-m-stat" id="cei-export-storage-stat"><?php echo esc_html( $exports_size ); ?></div>
						<button type="button" class="cei-btn-warn" id="cei-btn-purge-exports" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cei_purge_exports' ) ); ?>">
							<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" class="cei-warning-icon"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
							<?php esc_html_e( 'Purge All Export Files', 'custom-export-import' ); ?>
						</button>
					</div>
				</div>

				<!-- Database Audit Logs Card -->
				<div class="cei-maintenance-card cei-card-soft">
					<div class="cei-m-icon">
						<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
					</div>
					<div class="cei-m-content">
						<h3><?php esc_html_e( 'Database Job Audit Logs', 'custom-export-import' ); ?></h3>
						<p><?php esc_html_e( 'The total number of background job logs and records archived inside your options database.', 'custom-export-import' ); ?></p>
						<div class="cei-m-stat" id="cei-database-logs-stat"><?php printf( esc_html( _n( '%d log record', '%d log records', $logs_count, 'custom-export-import' ) ), intval( $logs_count ) ); ?></div>
						<button type="button" class="cei-btn-danger" id="cei-btn-clear-logs" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cei_clear_logs' ) ); ?>">
							<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
							<?php esc_html_e( 'Clear System Logs', 'custom-export-import' ); ?>
						</button>
					</div>
				</div>

				<!-- WP-Cron Engine & Background Jobs Bento Card (Spanning 2 columns) -->
				<div class="cei-maintenance-card cei-card-soft" style="grid-column: span 2; display: flex; flex-direction: column; gap: 20px; width: 100%; box-sizing: border-box;">
					<div style="display: flex; align-items: center; gap: 16px;">
						<div class="cei-m-icon">
							<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
						</div>
						<div class="cei-m-content">
							<h3 style="margin: 0; font-size: 16px; font-weight: 600;"><?php esc_html_e( 'WP-Cron Engine & Background Jobs', 'custom-export-import' ); ?></h3>
							<p style="margin: 4px 0 0 0; font-size: 13px; color: #666;"><?php esc_html_e( 'Monitor, control, and unschedule active background worker routines.', 'custom-export-import' ); ?></p>
						</div>
					</div>
					<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; width: 100%;">
						<!-- Prune Logs Job -->
						<div class="cei-cron-job-item" style="background: rgba(255,255,255,0.4); border: 1px solid rgba(0,0,0,0.06); padding: 16px; border-radius: 12px;">
							<h4 style="margin: 0 0 8px 0; font-size: 14px; font-weight: 600; display: flex; align-items: center; justify-content: space-between;">
								<span style="font-family: monospace; font-size: 13px; color: #3c434a;">cei_prune_logs</span>
								<?php $prune_scheduled = wp_next_scheduled( 'cei_prune_logs' ); ?>
								<span class="cei-badge" style="background: <?php echo $prune_scheduled ? '#e5f5fa' : '#fbeae5'; ?>; color: <?php echo $prune_scheduled ? '#007cba' : '#d63638'; ?>; font-size: 11px; padding: 2px 8px; border-radius: 4px; font-weight: normal;">
									<?php echo $prune_scheduled ? esc_html__( 'Active', 'custom-export-import' ) : esc_html__( 'Inactive', 'custom-export-import' ); ?>
								</span>
							</h4>
							<p class="cei-field-desc" style="margin-bottom: 8px; font-size: 12px; color: #666;"><?php esc_html_e( 'Cleans up expired background job audit logs daily.', 'custom-export-import' ); ?></p>
							<p style="font-size: 12px; margin: 0 0 12px 0;">
								<strong><?php esc_html_e( 'Next Run:', 'custom-export-import' ); ?></strong>
								<?php echo $prune_scheduled ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $prune_scheduled ) ) : esc_html__( 'Not Scheduled', 'custom-export-import' ); ?>
							</p>
							<div style="font-size: 11px; color: #666; margin-bottom: 6px; font-weight: 600;"><?php esc_html_e( 'CLI Command (Click to copy):', 'custom-export-import' ); ?></div>
							<div class="cei-copy-code" style="width: 100%; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; padding: 8px 10px;">
								<span>wp cron event delete cei_prune_logs</span>
								<svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="opacity: 0.8;"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
							</div>
							<?php if ( $prune_scheduled ) : ?>
								<button type="button" class="cei-btn-warn cei-btn-cancel-cron" style="width: 100%; justify-content: center; font-size: 11px;" data-cron-name="cei_prune_logs" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cei_cancel_cron_cei_prune_logs' ) ); ?>">
									<?php esc_html_e( 'Unschedule Event', 'custom-export-import' ); ?>
								</button>
							<?php else : ?>
								<div class="cei-muted-label" style="text-align: center; font-size: 11px; color: #8c8f94; padding: 6px; border: 1px dashed rgba(0,0,0,0.1); border-radius: 6px; background: rgba(0,0,0,0.02); font-weight: 500;">
									<?php esc_html_e( 'Inactive / Idle', 'custom-export-import' ); ?>
								</div>
							<?php endif; ?>
						</div>
						<!-- Process Batch Job -->
						<div class="cei-cron-job-item" style="background: rgba(255,255,255,0.4); border: 1px solid rgba(0,0,0,0.06); padding: 16px; border-radius: 12px;">
							<h4 style="margin: 0 0 8px 0; font-size: 14px; font-weight: 600; display: flex; align-items: center; justify-content: space-between;">
								<span style="font-family: monospace; font-size: 13px; color: #3c434a;">cei_process_batch</span>
								<?php $batch_scheduled = wp_next_scheduled( 'cei_process_batch' ); ?>
								<span class="cei-badge" style="background: <?php echo $batch_scheduled ? '#e5f5fa' : '#fbeae5'; ?>; color: <?php echo $batch_scheduled ? '#007cba' : '#d63638'; ?>; font-size: 11px; padding: 2px 8px; border-radius: 4px; font-weight: normal;">
									<?php echo $batch_scheduled ? esc_html__( 'Active', 'custom-export-import' ) : esc_html__( 'Idle', 'custom-export-import' ); ?>
								</span>
							</h4>
							<p class="cei-field-desc" style="margin-bottom: 8px; font-size: 12px; color: #666;"><?php esc_html_e( 'Handles the next execution step in active migrations.', 'custom-export-import' ); ?></p>
							<p style="font-size: 12px; margin: 0 0 12px 0;">
								<strong><?php esc_html_e( 'Next Run:', 'custom-export-import' ); ?></strong>
								<?php echo $batch_scheduled ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $batch_scheduled ) ) : esc_html__( 'No active batch running', 'custom-export-import' ); ?>
							</p>
							<div style="font-size: 11px; color: #666; margin-bottom: 6px; font-weight: 600;"><?php esc_html_e( 'CLI Command (Click to copy):', 'custom-export-import' ); ?></div>
							<div class="cei-copy-code" style="width: 100%; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; padding: 8px 10px;">
								<span>wp cron event delete cei_process_batch</span>
								<svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="opacity: 0.8;"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
							</div>
							<?php if ( $batch_scheduled ) : ?>
								<button type="button" class="cei-btn-danger cei-btn-cancel-cron" style="width: 100%; justify-content: center; font-size: 11px;" data-cron-name="cei_process_batch" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cei_cancel_cron_cei_process_batch' ) ); ?>">
									<?php esc_html_e( 'Force Stop Batch', 'custom-export-import' ); ?>
								</button>
							<?php else : ?>
								<div class="cei-muted-label" style="text-align: center; font-size: 11px; color: #8c8f94; padding: 6px; border: 1px dashed rgba(0,0,0,0.1); border-radius: 6px; background: rgba(0,0,0,0.02); font-weight: 500;">
									<?php esc_html_e( 'Inactive / Idle', 'custom-export-import' ); ?>
								</div>
							<?php endif; ?>
						</div>
					</div>

			</div>
		</div>
		<?php
	}
}
