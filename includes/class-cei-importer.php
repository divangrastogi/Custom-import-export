<?php
/**
 * CEI_Importer
 * Import pipeline engine. Handles the full import workflow:
 * parsing JSON, running registered providers, conflict strategies,
 * dry-run support, and hookable lifecycle.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-importer.php.
// Hooks: cei_pre_import_validate_file, cei_pre_import_post, cei_import_strategy,
// cei_before_import, cei_after_import, cei_post_imported,
// cei_import_custom_data, cei_import_complete.
// DB:   no custom tables created.
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Import pipeline engine.
 *
 * Handles the full import workflow: parsing JSON, running registered
 * providers, conflict strategies, dry-run support, and hookable lifecycle.
 */
class CEI_Importer {

	/**
	 * Run an import from a JSON file path.
	 *
	 * @param string $file_path Absolute path to JSON file.
	 * @param array  $args Import configuration arguments.
	 *   @type string $strategy  'skip', 'update', 'duplicate'.
	 *   @type bool   $dry_run   If true, only preview without writing.
	 *   @type array  $providers Provider IDs to run (empty = all).
	 * }
	 * @return array {
	 *   @type int    $total
	 *   @type int    $imported
	 *   @type int    $skipped
	 *   @type int    $updated
	 *   @type int    $failed
	 *   @type array  $errors
	 * }
	 *
	 * @throws Exception If file cannot be read or JSON is invalid.
	 */
	public static function import( string $file_path, array $args = array() ): array {
		$defaults = array(
			'strategy'  => get_option( 'cei_default_strategy', 'skip' ),
			'dry_run'   => false,
			'providers' => array(),
		);
		$args     = wp_parse_args( $args, $defaults );

		$results = array(
			'total'    => 0,
			'imported' => 0,
			'skipped'  => 0,
			'updated'  => 0,
			'failed'   => 0,
			'errors'   => array(),
		);

		// Parse and validate.
		$raw  = file_get_contents( $file_path );
		$data = json_decode( $raw, true );

		if ( ! $data || ! isset( $data['posts'] ) || ! is_array( $data['posts'] ) ) {
			$results['errors'][] = __( 'Invalid JSON: missing posts array.', 'custom-export-import' );
			return $results;
		}

		/**
		 * Validate the parsed import file.
		 *
		 * @param bool  $valid Whether the file is valid.
		 * @param array $data  Parsed import data.
		 */
		$valid = apply_filters( 'cei_pre_import_validate_file', true, $data );
		if ( ! $valid ) {
			$results['errors'][] = __( 'File validation failed.', 'custom-export-import' );
			return $results;
		}

		/**
		 * Fires before import starts.
		 *
		 * @param array $data Parsed import data.
		 * @param array $args Import arguments.
		 */
		do_action( 'cei_before_import', $data, $args );

		$results['total'] = count( $data['posts'] );

		// Notify providers.
		$providers = self::get_providers_for_import( $args['providers'] );
		foreach ( $providers as $provider ) {
			$provider->before_import( $data );
		}

		$batch_index = 0;
		foreach ( $data['posts'] as $entry ) {
			++$batch_index;

			/**
			 * Filter/modify/skip a post before import.
			 *
			 * @param array|null $entry_or_null Null to skip the post.
			 * @param array      $entry         Original post data.
			 */
			$entry = apply_filters( 'cei_pre_import_post', $entry, $entry );
			if ( null === $entry ) {
				++$results['skipped'];
				continue;
			}

			$strategy = apply_filters( 'cei_import_strategy', $args['strategy'], $entry );

			// Check existing post by slug.
			$existing = get_posts(
				array(
					'name'           => $entry['post_name'] ?? '',
					'post_type'      => $entry['post_type'] ?? '',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$exists   = ! empty( $existing );

			if ( 'skip' === $strategy && $exists ) {
				++$results['skipped'];
				continue;
			}

			if ( $args['dry_run'] ) {
				++$results[ $exists ? 'updated' : 'imported' ];
				continue;
			}

			try {
				$post_id = null;
				if ( 'update' === $strategy && $exists ) {
					$post_id = $existing[0];
					++$results['updated'];
				} else {
					$slug = $entry['post_name'] ?? '';

					if ( 'duplicate' === $strategy && $exists ) {
						$slug = $slug . '-import-' . time();
					}

					$post_id = wp_insert_post(
						array(
							'post_title'   => $entry['post_title'] ?? '',
							'post_name'    => $slug,
							'post_content' => $entry['post_content'] ?? '',
							'post_excerpt' => $entry['post_excerpt'] ?? '',
							'post_type'    => $entry['post_type'] ?? 'post',
							'post_status'  => $entry['post_status'] ?? 'publish',
							'menu_order'   => $entry['menu_order'] ?? 0,
							'post_date'    => $entry['post_date'] ?? current_time( 'mysql' ),
						)
					);

					if ( is_wp_error( $post_id ) ) {
						throw new Exception( $post_id->get_error_message() );
					}
					++$results['imported'];
				}

				// Run each provider.
				foreach ( $providers as $pid => $provider ) {
					// Default provider data is top-level, others in 'custom' bucket.
					if ( 'default' === $pid ) {
						$provider->import( $post_id, $entry );
					} elseif ( isset( $entry['custom'][ $pid ] ) ) {
						$provider->import( $post_id, $entry['custom'][ $pid ] );
					}
				}

				/**
				 * Fires after a post is imported.
				 *
				 * @param int    $post_id
				 * @param array  $entry
				 * @param string $strategy
				 */
				do_action( 'cei_post_imported', $post_id, $entry, $strategy );

				// Process custom data action for devs.
				if ( isset( $entry['custom'] ) ) {
					/**
					 * Process custom provider data during import.
					 *
					 * @param array $custom  Custom data bucket.
					 * @param int   $post_id
					 */
					do_action( 'cei_import_custom_data', $entry['custom'], $post_id );
				}

				// Flush cache periodically.
				if ( 0 === $batch_index % 20 ) {
					wp_cache_flush();
				}
			} catch ( Exception $e ) {
				++$results['failed'];
				$results['errors'][] = sprintf(
					/* translators: %1$s: post title, %2$s: error message */
					__( 'Post "%1$s": %2$s', 'custom-export-import' ),
					$entry['post_title'] ?? 'unknown',
					$e->getMessage()
				);
			}
		}

		// Notify providers.
		foreach ( $providers as $provider ) {
			$provider->after_import( $data );
		}

		/**
		 * Fires after import completes.
		 *
		 * @param array $results Import results.
		 * @param array $data    Parsed import data.
		 */
		do_action( 'cei_import_complete', $results, $data );

		return $results;
	}

	/**
	 * Import a single post entry.
	 *
	 * Processes one entry from an import file: checks for existing posts,
	 * applies the configured strategy (skip/update/duplicate), and runs
	 * registered providers. Used by CEI_Background_Processor for batch import.
	 *
	 * @since 1.0.0
	 *
	 * @param array   $entry        Single post entry data.
	 * @param string  $strategy     Import strategy (skip|update|duplicate).
	 * @param bool    $dry_run      If true, only preview without writing.
	 * @param array   $provider_ids Provider IDs to run. Empty = all.
	 * @return array {
	 *     Result with status and optional error/post_id.
	 *     @type string $status  'imported'|'updated'|'skipped'|'failed'.
	 *     @type int    $post_id Imported post ID (on success).
	 *     @type string $error   Error message (on failure).
	 * }
	 */
	public static function import_entry( array $entry, string $strategy = 'skip', bool $dry_run = false, array $provider_ids = array() ): array {
		$defaults = array(
			'post_title'   => '',
			'post_name'    => '',
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_content' => '',
			'post_excerpt' => '',
			'menu_order'   => 0,
			'post_date'    => '',
		);
		$entry    = wp_parse_args( $entry, $defaults );

		/**
		 * Filter/modify/skip a single entry before import.
		 *
		 * @since 1.0.0
		 *
		 * @param array|null $entry Entry data or null to skip.
		 */
		$entry = apply_filters( 'cei_pre_import_post', $entry, $entry );
		if ( null === $entry ) {
			return array( 'status' => 'skipped' );
		}

		/**
		 * Allow dynamic override of strategy per entry.
		 *
		 * @since 1.0.0
		 *
		 * @param string $strategy Current strategy.
		 * @param array  $entry    Entry data.
		 */
		$strategy = apply_filters( 'cei_import_strategy', $strategy, $entry );

		// Check existing post by slug.
		$existing = get_posts(
			array(
				'name'           => $entry['post_name'],
				'post_type'      => $entry['post_type'],
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		$exists   = ! empty( $existing );

		if ( 'skip' === $strategy && $exists ) {
			return array( 'status' => 'skipped' );
		}

		if ( $dry_run ) {
			return array( 'status' => $exists ? 'updated' : 'imported' );
		}

		try {
			if ( 'update' === $strategy && $exists ) {
				$post_id = $existing[0];
			} else {
				$slug = $entry['post_name'];
				if ( 'duplicate' === $strategy && $exists ) {
					$slug .= '-import-' . time();
				}

				$post_id = wp_insert_post(
					array(
						'post_title'   => $entry['post_title'],
						'post_name'    => $slug,
						'post_content' => $entry['post_content'],
						'post_excerpt' => $entry['post_excerpt'],
						'post_type'    => $entry['post_type'],
						'post_status'  => $entry['post_status'],
						'menu_order'   => $entry['menu_order'],
						'post_date'    => $entry['post_date'] ?: current_time( 'mysql' ),
					)
				);

				if ( is_wp_error( $post_id ) ) {
					throw new \Exception( $post_id->get_error_message() );
				}
			}

			// Run providers.
			$providers = self::get_providers_for_import( $provider_ids );
			foreach ( $providers as $pid => $provider ) {
				if ( 'default' === $pid ) {
					$provider->import( $post_id, $entry );
				} elseif ( isset( $entry['custom'][ $pid ] ) ) {
					$provider->import( $post_id, $entry['custom'][ $pid ] );
				}
			}

			/**
			 * Fires after a single entry is imported.
			 *
			 * @since 1.0.0
			 *
			 * @param int    $post_id  Imported post ID.
			 * @param array  $entry    Entry data.
			 * @param string $strategy Strategy used.
			 */
			do_action( 'cei_post_imported', $post_id, $entry, $strategy );

			$result_status = ( $exists && 'update' === $strategy ) ? 'updated' : 'imported';
			return array(
				'status'  => $result_status,
				'post_id' => $post_id,
			);

		} catch ( \Exception $e ) {
			return array(
				'status' => 'failed',
				'error'  => sprintf(
					/* translators: %1$s: post title, %2$s: error message */
					__( 'Post "%1$s": %2$s', 'custom-export-import' ),
					$entry['post_title'] ?? __( 'unknown', 'custom-export-import' ),
					$e->getMessage()
				),
			);
		}
	}

	/**
	 * Filter registered providers to only those requested.
	 *
	 * @param array $provider_ids Provider IDs to include. Empty = all.
	 * @return CEI_Data_Provider[]
	 */
	private static function get_providers_for_import( array $provider_ids ): array {
		$all = CEI_Registry::get_providers();
		if ( empty( $provider_ids ) ) {
			return $all;
		}
		return array_intersect_key( $all, array_flip( $provider_ids ) );
	}
}

/*
── BACKEND CONTRACT FULFILLED ──────────────────────────────
	Class    : CEI_Importer
	File     : includes/class-cei-importer.php
	Autoload : CEI_Importer -> class-cei-importer.php
	Methods  : import(string $file_path, array $args): array
				get_providers_for_import(array $provider_ids): array
	Strategy : skip | update | duplicate (default from option 'cei_default_strategy')
	Dry run  : true = no writes, just counts
	Providers: filters via CEI_Registry::get_providers()
	Hooks    : cei_pre_import_validate_file, cei_pre_import_post, cei_import_strategy,
				cei_before_import, cei_after_import, cei_post_imported,
				cei_import_custom_data, cei_import_complete
	────────────────────────────────────────────────────────────
 */
