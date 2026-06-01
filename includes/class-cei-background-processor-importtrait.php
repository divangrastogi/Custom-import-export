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

		// Initialization step: parse original file and chunk it
		if ( 0 === $processed ) {
			if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
				$job->status                    = CEI_Job::STATUS_FAILED;
				$job->progress['errors'][]      = __( 'Import file not found.', 'custom-export-import' );
				$job->progress['completed_at']  = current_time( 'mysql' );
				$job->save();
				return;
			}

			$raw  = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
			$data = json_decode( $raw, true );

			if ( ! is_array( $data ) || ! isset( $data['posts'] ) || ! is_array( $data['posts'] ) ) {
				$job->status                    = CEI_Job::STATUS_FAILED;
				$job->progress['errors'][]      = __( 'Invalid import JSON: missing posts array.', 'custom-export-import' );
				$job->progress['completed_at']  = current_time( 'mysql' );
				$job->save();
				return;
			}

			$all_posts = $data['posts'];
			$total     = count( $all_posts );
			$job->progress['total'] = $total;

			if ( 0 === $total ) {
				$job->status                   = CEI_Job::STATUS_COMPLETED;
				$job->progress['completed_at'] = current_time( 'mysql' );
				$job->save();
				return;
			}

			// Chunk posts and write chunk files
			$chunks = array_chunk( $all_posts, $batch_size );
			$chunk_files = array();
			$upload_dir = wp_upload_dir();
			$chunks_dir = $upload_dir['basedir'] . '/cei-imports/chunks/';
			wp_mkdir_p( $chunks_dir );
			file_put_contents( $chunks_dir . '.htaccess', "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $chunks_dir . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

			foreach ( $chunks as $index => $chunk ) {
				$chunk_file = $chunks_dir . $job->id . '-chunk-' . $index . '.json';
				file_put_contents( $chunk_file, wp_json_encode( $chunk ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$chunk_files[] = $chunk_file;
			}

			$job->config['chunk_files'] = $chunk_files;
			$job->progress['current_chunk'] = 0;
			$job->save();

			// Clean up the original uploaded file to save disk space
			if ( file_exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}
		}

		$total         = $job->progress['total'];
		$current_chunk = absint( $job->progress['current_chunk'] ?? 0 );
		$chunk_files   = $job->config['chunk_files'] ?? array();
		$chunk_file    = $chunk_files[ $current_chunk ] ?? '';

		if ( empty( $chunk_file ) || ! file_exists( $chunk_file ) ) {
			$job->status                    = CEI_Job::STATUS_FAILED;
			$job->progress['errors'][]      = sprintf( __( 'Chunk file %d not found.', 'custom-export-import' ), $current_chunk );
			$job->progress['completed_at']  = current_time( 'mysql' );
			$job->save();
			return;
		}

		$raw   = file_get_contents( $chunk_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
		$batch = json_decode( $raw, true );

		if ( ! is_array( $batch ) ) {
			$job->status                    = CEI_Job::STATUS_FAILED;
			$job->progress['errors'][]      = sprintf( __( 'Invalid JSON in chunk file %d.', 'custom-export-import' ), $current_chunk );
			$job->progress['completed_at']  = current_time( 'mysql' );
			$job->save();
			return;
		}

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

		// Delete the processed chunk file
		wp_delete_file( $chunk_file );

		$job->progress['processed']     = $processed;
		$job->progress['current_chunk'] = $current_chunk + 1;

		if ( $processed >= $total ) {
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
		}

		$job->save();
	}
}
