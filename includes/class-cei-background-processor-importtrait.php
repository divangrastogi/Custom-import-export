<?php
/**
 * CEI_Background_Processor_ImportTrait — Import batch processing logic.
 *
 * Split from CEI_Background_Processor to stay under the 200-line limit.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import batch processing trait for CEI_Background_Processor.
 *
 * Provides process_import_batch() used by the main processor class.
 */
trait CEI_Background_Processor_ImportTrait {

	/**
	 * Process one batch of import work.
	 *
	 * @param CEI_Job $job The import job.
	 */
	private static function process_import_batch( CEI_Job $job ): void {
		$file_path    = $job->config['file_path'] ?? '';
		$batch_size   = absint( $job->config['batch_size'] ?? 50 );
		$processed    = $job->progress['processed'] ?? 0;
		$strategy     = sanitize_text_field( $job->config['strategy'] ?? 'skip' );
		$dry_run      = ! empty( $job->config['dry_run'] );
		$provider_ids = $job->config['providers'] ?? array();

		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			$job->status                    = CEI_Job::STATUS_FAILED;
			$job->progress['errors'][]      = __( 'Import file not found.', 'custom-export-import' );
			$job->progress['completed_at']  = current_time( 'mysql' );
			$job->save();
			return;
		}

		$raw  = file_get_contents( $file_path ); // phpcs:ignore
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) || ! isset( $data['posts'] ) ) {
			$job->status                    = CEI_Job::STATUS_FAILED;
			$job->progress['errors'][]      = __( 'Invalid import JSON: missing posts array.', 'custom-export-import' );
			$job->progress['completed_at']  = current_time( 'mysql' );
			$job->save();
			return;
		}

		$all_posts = $data['posts'];
		$total     = count( $all_posts );

		if ( 0 === $job->progress['total'] ) {
			$job->progress['total'] = $total;
			$job->save();

			if ( 0 === $total ) {
				$job->status                   = CEI_Job::STATUS_COMPLETED;
				$job->progress['completed_at'] = current_time( 'mysql' );
				$job->save();
				return;
			}
		}

		$total = $job->progress['total'];
		$batch = array_slice( $all_posts, $processed, $batch_size );

		foreach ( $batch as $entry ) {
			$result = CEI_Importer::import_entry( $entry, $strategy, $dry_run, $provider_ids );
			++$processed;

			switch ( $result['status'] ) {
				case 'imported':
					$job->progress['imported'] = ( $job->progress['imported'] ?? 0 ) + 1;
					break;
				case 'updated':
					$job->progress['updated'] = ( $job->progress['updated'] ?? 0 ) + 1;
					break;
				case 'skipped':
					$job->progress['skipped'] = ( $job->progress['skipped'] ?? 0 ) + 1;
					break;
				default:
					$job->progress['failed'] = ( $job->progress['failed'] ?? 0 ) + 1;
					if ( ! empty( $result['error'] ) ) {
						$job->progress['errors'][] = $result['error'];
					}
					break;
			}
		}

		$job->progress['processed'] = $processed;

		if ( $processed >= $total ) {
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
		}

		$job->save();
	}
}
