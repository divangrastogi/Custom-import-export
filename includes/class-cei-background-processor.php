<?php
/**
 * CEI_Background_Processor — Cron-based batch processing engine.
 *
 * Processes export and import jobs in small batches via WP-Cron.
 * Supports resume on failure and survives page reloads.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Background job processor for export and import operations.
 *
 * Hooks into a custom cron schedule to process one batch of work
 * per tick, then reschedules itself if more work remains.
 */
class CEI_Background_Processor {

	use CEI_Background_Processor_ImportTrait;

	/** Cron hook name. @var string */
	const HOOK = 'cei_process_batch';

	/** Initialize processor — hook into cron action. */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'process_jobs' ) );
	}

	/** Process any active jobs. Called by cron. */
	public static function process_jobs(): void {
		$job = CEI_Job::get_active();
		if ( ! $job ) {
			return;
		}

		$job->status = CEI_Job::STATUS_RUNNING;
		if ( empty( $job->progress['started_at'] ) ) {
			$job->progress['started_at'] = current_time( 'mysql' );
		}
		$job->save();

		try {
			if ( 'export' === $job->type ) {
				self::process_export_batch( $job );
			} elseif ( 'import' === $job->type ) {
				self::process_import_batch( $job );
			}
		} catch ( \Exception $e ) {
			$job->status                    = CEI_Job::STATUS_FAILED;
			$job->progress['errors'][]      = $e->getMessage();
			$job->progress['completed_at']  = current_time( 'mysql' );
			$job->save();
			return;
		}

		if ( CEI_Job::STATUS_RUNNING === $job->status ) {
			self::schedule_tick();
		}
	}

	/** Process one batch of export work. */
	private static function process_export_batch( CEI_Job $job ): void {
		$batch_size   = absint( $job->config['batch_size'] ?? 50 );
		$processed    = $job->progress['processed'] ?? 0;
		$post_types   = ! empty( $job->config['post_types'] ) ? $job->config['post_types'] : CEI_Settings::get_enabled_post_types();
		$provider_ids = $job->config['providers'] ?? array();

		// First run: count total and init output file.
		if ( 0 === $processed ) {
			$total = 0;
			foreach ( $post_types as $pt ) {
				$counts = wp_count_posts( $pt );
				if ( $counts ) {
					$total += ( $counts->publish ?? 0 ) + ( $counts->draft ?? 0 )
						+ ( $counts->pending ?? 0 ) + ( $counts->private ?? 0 );
				}
			}
			$job->progress['total'] = $total;

			if ( 0 === $total ) {
				$job->status                   = CEI_Job::STATUS_COMPLETED;
				$job->progress['completed_at'] = current_time( 'mysql' );
				$job->save();
				return;
			}

			$upload_dir                    = wp_upload_dir();
			$output_dir                    = $upload_dir['basedir'] . '/cei-exports/';
			wp_mkdir_p( $output_dir );

			// Protect from public access.
			file_put_contents( $output_dir . '.htaccess', "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $output_dir . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

			$short_id                      = substr( $job->id, 0, 8 );
			$job->config['output_file']    = $output_dir . 'export-' . $short_id . '.json';

			// Start JSON array.
			file_put_contents( $job->config['output_file'], "[\n" ); // phpcs:ignore
			$job->save();
		}

		$total     = $job->progress['total'];
		$file_path = $job->config['output_file'];

		if ( empty( $file_path ) ) {
			throw new \Exception( __( 'Export output file path not set.', 'custom-export-import' ) );
		}

		// Query this batch across all post types.
		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => $batch_size,
				'offset'         => $processed,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		if ( empty( $posts ) ) {
			self::finalize_json_array( $file_path, $processed );
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
			$job->save();
			return;
		}

		$fp = fopen( $file_path, 'a' ); // phpcs:ignore

		foreach ( $posts as $post ) {
			try {
				$entry  = CEI_Exporter::export_post_data( $post->ID, $provider_ids );
				$prefix = ( $processed > 0 ) ? ",\n" : '';
				fwrite( $fp, $prefix . wp_json_encode( $entry, JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore
				++$processed;
			} catch ( \Exception $e ) {
				$job->progress['errors'][] = sprintf(
					/* translators: %1$d: post ID, %2$s: error message */
					__( 'Post #%1$d export error: %2$s', 'custom-export-import' ),
					$post->ID,
					$e->getMessage()
				);
				$job->progress['failed'] = ( $job->progress['failed'] ?? 0 ) + 1;
				++$processed;
			}
		}

		fclose( $fp ); // phpcs:ignore

		$job->progress['processed'] = $processed;

		if ( $processed >= $total ) {
			self::finalize_json_array( $file_path, $processed );
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
		}

		$job->save();
	}

	/** Close a JSON array built incrementally. */
	private static function finalize_json_array( string $file_path, int $count ): void {
		if ( $count > 0 ) {
			file_put_contents( $file_path, "\n]", FILE_APPEND ); // phpcs:ignore
		} else {
			// Overwrite — file only has "[\n", write valid empty array.
			file_put_contents( $file_path, '[]' ); // phpcs:ignore
		}
	}

	/** Schedule next tick in 5 seconds. */
	public static function schedule_tick(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
	}

	/** Start a new job and trigger the first tick. */
	public static function start_job( CEI_Job $job ): void {
		$job->save();

		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}

		wp_schedule_single_event( time() + 2, self::HOOK );
	}
}
