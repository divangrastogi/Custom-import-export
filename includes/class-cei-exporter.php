<?php
/**
 * CEI_Exporter
 * Export pipeline engine. Handles the full export workflow:
 * querying posts, running registered providers, applying transformers,
 * and delivering the final dataset.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-exporter.php.
// Hooks: cei_before_export, cei_after_export, cei_export_post_types, cei_export_query_args,
// cei_export_post_data, cei_export_post_{$post_type}_data, cei_post_exported,
// cei_export_format, cei_export_filename, cei_export_transformers.
// DB: no custom tables created.
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Export pipeline engine.
 *
 * Handles the full export workflow: querying posts, running registered
 * providers, applying transformers, and delivering the final dataset.
 */
class CEI_Exporter {

	/**
	 * Run an export.
	 *
	 * Accepted $args keys:
	 *   - 'post_types'     => array Post types to export.
	 *   - 'providers'      => array Provider IDs to include (empty = all).
	 *   - 'post_status'    => array Statuses to query.
	 *   - 'posts_per_page' => int   -1 for all.
	 *   - 'post__in'       => array Specific post IDs.
	 *
	 * @param array $args Export configuration arguments.
	 * @return array Export data array.
	 */
	public static function export( array $args = array() ): array {
		$defaults = array(
			'post_types'     => array(),
			'providers'      => array(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'post__in'       => array(),
		);
		$args     = wp_parse_args( $args, $defaults );

		/**
		 * Fires before export starts.
		 *
		 * @param array $args Export arguments.
		 */
		do_action( 'cei_before_export', $args );

		if ( empty( $args['post_types'] ) ) {
			$args['post_types'] = get_option( 'cei_enabled_post_types', array() );
		}

		/**
		 * Filter which post types are exported.
		 *
		 * @param array $post_types Post types to export.
		 * @param array $args       Export arguments.
		 */
		$post_types = apply_filters( 'cei_export_post_types', $args['post_types'], $args );

		$data = array(
			'version'        => CEI_VERSION,
			'plugin'         => 'custom-export-import',
			'exported_at'    => current_time( 'mysql' ),
			'site_url'       => site_url(),
			'post_types'     => $post_types,
			'providers_used' => array(),
			'strategy'       => 'skip',
			'posts'          => array(),
		);

		foreach ( $post_types as $pt ) {
			$query_args = array(
				'post_type'      => $pt,
				'post_status'    => $args['post_status'],
				'posts_per_page' => $args['posts_per_page'],
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			);

			if ( ! empty( $args['post__in'] ) ) {
				$query_args['post__in'] = $args['post__in'];
			}

			/**
			 * Filter WP_Query args for export.
			 *
			 * @param array $query_args Query arguments for get_posts().
			 */
			$query_args = apply_filters( 'cei_export_query_args', $query_args );
			$posts      = get_posts( $query_args );

			foreach ( $posts as $post ) {
				$entry = array(
					'post_type' => $post->post_type,
				);

				// Run enabled providers.
				$providers = self::get_providers_for_export( $args['providers'] );
				foreach ( $providers as $pid => $provider ) {
					$provider_data = $provider->export( $post->ID );

					if ( 'default' === $pid ) {
						// Default provider's data goes top-level.
						$entry = array_merge( $entry, $provider_data );
					} else {
						// Custom providers go into 'custom' bucket.
						if ( ! isset( $entry['custom'] ) ) {
							$entry['custom'] = array();
						}
						$entry['custom'][ $pid ] = $provider_data;
					}

					$data['providers_used'][ $pid ] = $pid;
				}

				/**
				 * Filter the complete post export data.
				 *
				 * @param array $entry   Exported post data.
				 * @param int   $post_id Post ID.
				 */
				$entry = apply_filters( 'cei_export_post_data', $entry, $post->ID );

				/**
				 * Per-post-type filter.
				 *
				 * @param array $entry   Exported post data.
				 * @param int   $post_id Post ID.
				 */
				$entry = apply_filters( "cei_export_post_{$post->post_type}_data", $entry, $post->ID );

				// Apply transformers.
				$entry = self::apply_transformers(
					$entry,
					array(
						'direction' => 'export',
						'post_id'   => $post->ID,
					)
				);

				$data['posts'][] = $entry;

				/**
				 * Fires after each post is exported.
				 *
				 * @param int   $post_id Post ID.
				 * @param array $entry   Exported data for this post.
				 */
				do_action( 'cei_post_exported', $post->ID, $entry );
			}
		}

		$data['providers_used'] = array_values( $data['providers_used'] );

		/**
		 * Fires after export completes.
		 *
		 * @param array $data       Full export data.
		 * @param int   $post_count Number of exported posts.
		 */
		do_action( 'cei_after_export', $data, count( $data['posts'] ) );

		return $data;
	}

	/**
	 * Export and stream as JSON download.
	 *
	 * @param array $args Export arguments (same as export()).
	 */
	public static function export_and_download( array $args = array() ): void {
		$data = self::export( $args );

		/**
		 * Filter the export format/encoder.
		 *
		 * @param string $format Export format. Default 'json'.
		 * @param array  $data   Export data.
		 */
		$format = apply_filters( 'cei_export_format', 'json', $data );

		if ( 'json' === $format ) {
			/**
			 * Filter the download filename.
			 *
			 * @param string $filename   Download filename.
			 * @param array  $post_types Exported post types.
			 */
			$filename = apply_filters( 'cei_export_filename', 'cpt-export-' . gmdate( 'Y-m-d' ) . '.json', $data['post_types'] );

			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			exit;
		}
	}

	/**
	 * Filter registered providers to only those requested.
	 *
	 * @param array $provider_ids Provider IDs to include. Empty = all.
	 * @return CEI_Data_Provider[]
	 */
	private static function get_providers_for_export( array $provider_ids ): array {
		$all = CEI_Registry::get_providers();
		if ( empty( $provider_ids ) ) {
			return $all;
		}
		return array_intersect_key( $all, array_flip( $provider_ids ) );
	}

	/**
	 * Run the transformer chain over post data.
	 *
	 * @param array $data    Post data array.
	 * @param array $context Context keys: 'direction', 'post_id'.
	 * @return array Modified data.
	 */
	private static function apply_transformers( array $data, array $context ): array {
		$transformers = CEI_Registry::get_transformers();

		/**
		 * Filter which transformers run during export.
		 *
		 * @param CEI_Transformer[] $transformers Registered transformers.
		 */
		$transformers = apply_filters( 'cei_export_transformers', $transformers );

		foreach ( $transformers as $transformer ) {
			$data = $transformer->transform( $data, $context );
		}

		return $data;
	}

	/**
	 * Export data for a single post.
	 *
	 * Runs registered providers for one post and returns the assembled data.
	 * Used by CEI_Background_Processor for batch processing.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $post_id      Post ID to export.
	 * @param array $provider_ids Provider IDs to include. Empty = all.
	 * @return array Single-post export data.
	 */
	public static function export_post_data( int $post_id, array $provider_ids = array() ): array {
		$entry = array(
			'post_type' => get_post_type( $post_id ),
		);

		$providers = self::get_providers_for_export( $provider_ids );
		foreach ( $providers as $pid => $provider ) {
			$provider_data = $provider->export( $post_id );

			if ( 'default' === $pid ) {
				$entry = array_merge( $entry, $provider_data );
			} else {
				if ( ! isset( $entry['custom'] ) ) {
					$entry['custom'] = array();
				}
				$entry['custom'][ $pid ] = $provider_data;
			}
		}

		/**
		 * Filter the complete single-post export data.
		 *
		 * @since 1.0.0
		 *
		 * @param array $entry   Exported post data.
		 * @param int   $post_id Post ID.
		 */
		return apply_filters( 'cei_export_post_data', $entry, $post_id );
	}
}

/*
── BACKEND CONTRACT FULFILLED ───────────────────────────────
	Endpoint : Static methods, no REST route directly
	Auth     : N/A — consumer must check capabilities
	Nonce    : N/A
	Request  : export(array $args) / export_and_download(array $args)
	Response : Array export data / JSON file download
	DB       : Reads wp_posts via get_posts(), no custom tables
	───────────────────────────────────────────────────────────
 */
