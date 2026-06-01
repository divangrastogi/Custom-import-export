<?php
/**
 * CEI_Background_Processor_Taxonomy_Trait — Taxonomy batch export processing trait.
 *
 * Split from CEI_Background_Processor to stay under the 200-line limit.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomy export batch processing trait for CEI_Background_Processor.
 */
trait CEI_Background_Processor_Taxonomy_Trait {

	/**
	 * Process one batch of taxonomy export work.
	 *
	 * @param CEI_Job $job The export job.
	 */
	private static function process_taxonomy_export_batch( CEI_Job $job ): void {
		$batch_size = absint( $job->config['batch_size'] ?? 50 );
		$processed  = $job->progress['processed'] ?? 0;
		$taxonomy   = $job->config['taxonomy'] ?? '';

		if ( 0 === $processed ) {
			$total = (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
			$job->progress['total'] = $total;

			if ( 0 === $total ) {
				$job->status                   = CEI_Job::STATUS_COMPLETED;
				$job->progress['completed_at'] = current_time( 'mysql' );
				$job->save();
				return;
			}

			$upload_dir = wp_upload_dir();
			$output_dir = $upload_dir['basedir'] . '/cei-exports/';
			wp_mkdir_p( $output_dir );

			file_put_contents( $output_dir . '.htaccess', "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $output_dir . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

			$short_id                   = substr( $job->id, 0, 8 );
			$job->config['output_file'] = $output_dir . 'export-' . $short_id . '.json';

			file_put_contents( $job->config['output_file'], "[\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$job->save();
		}

		$total     = $job->progress['total'];
		$file_path = $job->config['output_file'];

		if ( empty( $file_path ) ) {
			throw new \Exception( __( 'Export output file path not set.', 'custom-export-import' ) );
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => $batch_size,
				'offset'     => $processed,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			self::finalize_json_array( $file_path, $processed );
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
			$job->save();
			return;
		}

		$fp = fopen( $file_path, 'a' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		foreach ( $terms as $term ) {
			try {
				$entry = array(
					'term_id'     => $term->term_id,
					'taxonomy'    => $term->taxonomy,
					'name'        => $term->name,
					'slug'        => $term->slug,
					'description' => $term->description,
					'parent'      => $term->parent ? get_term( $term->parent, $taxonomy )->slug : '',
				);

				$meta = get_term_meta( $term->term_id );
				$entry['meta'] = array();
				foreach ( $meta as $key => $vals ) {
					$entry['meta'][ $key ] = maybe_unserialize( $vals[0] );
				}

				$prefix = ( $processed > 0 ) ? ",\n" : '';
				fwrite( $fp, $prefix . wp_json_encode( $entry, JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				++$processed;
			} catch ( \Exception $e ) {
				$job->progress['errors'][] = sprintf(
					/* translators: %1$d: term ID, %2$s: error message */
					__( 'Term #%1$d export error: %2$s', 'custom-export-import' ),
					$term->term_id,
					$e->getMessage()
				);
				$job->progress['failed'] = ( $job->progress['failed'] ?? 0 ) + 1;
				++$processed;
			}
		}

		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$job->progress['processed'] = $processed;

		if ( $processed >= $total ) {
			self::finalize_json_array( $file_path, $processed );
			$job->status                  = CEI_Job::STATUS_COMPLETED;
			$job->progress['completed_at'] = current_time( 'mysql' );
		}

		$job->save();
	}
}
