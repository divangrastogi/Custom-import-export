<?php
/**
 * CEI_Default_Provider_Helper_Trait — Helper methods for default provider.
 *
 * Split from class-cei-default-provider.php to stay under the 200-line limit.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trait containing helper methods for CEI_Default_Provider.
 */
trait CEI_Default_Provider_Helper_Trait {

	/**
	 * Export post meta, skipping internal keys except ACF field keys.
	 *
	 * @param int $post_id
	 * @return array
	 */
	private function export_meta( int $post_id ): array {
		$meta   = get_post_meta( $post_id );
		$export = array();

		foreach ( $meta as $key => $vals ) {
			// Skip internal keys except ACF field keys.
			if ( strpos( $key, '_' ) === 0 ) {
				// Keep ACF field keys (their value is a string starting with "field_").
				$val = $vals[0] ?? '';
				if ( ! is_string( $val ) || strpos( $val, 'field_' ) !== 0 ) {
					continue;
				}
			}

			$value = maybe_unserialize( $vals[0] );

			/**
			 * Filter a specific meta key's export value.
			 *
			 * @param mixed $value   The meta value.
			 * @param int   $post_id
			 */
			$export[ $key ] = apply_filters( "cei_export_meta_{$key}", $value, $post_id );
		}

		return $export;
	}

	/**
	 * Import post meta.
	 *
	 * @param int   $post_id
	 * @param array $meta
	 * @return void
	 */
	private function import_meta( int $post_id, array $meta ): void {
		foreach ( $meta as $key => $value ) {

			/**
			 * Filter a specific meta key's import value.
			 *
			 * @param mixed $value   The meta value.
			 * @param int   $post_id
			 */
			$value = apply_filters( "cei_import_meta_{$key}", $value, $post_id );
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * Export taxonomy terms for a post.
	 *
	 * @param int $post_id
	 * @return array
	 */
	private function export_terms( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$taxonomies   = get_object_taxonomies( $post->post_type, 'names' );
		$terms_export = array();

		foreach ( $taxonomies as $tax ) {
			$terms = wp_get_post_terms( $post_id, $tax, array( 'fields' => 'all' ) );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				$entry = array(
					'taxonomy' => $term->taxonomy,
					'slug'     => $term->slug,
					'name'     => $term->name,
					'parent'   => $term->parent ? get_term( $term->parent, $tax )->slug : '',
				);

				/**
				 * Filter export data for a specific taxonomy.
				 *
				 * @param array $entry   The term data.
				 * @param int   $post_id
				 */
				$terms_export[] = apply_filters( "cei_export_term_{$tax}", $entry, $post_id );
			}
		}

		return $terms_export;
	}

	/**
	 * Import taxonomy terms for a post.
	 *
	 * @param int   $post_id
	 * @param array $terms
	 * @return void
	 */
	private function import_terms( int $post_id, array $terms ): void {
		foreach ( $terms as $t ) {
			$taxonomy = $t['taxonomy'] ?? '';
			$slug     = $t['slug'] ?? '';
			if ( empty( $taxonomy ) || empty( $slug ) ) {
				continue;
			}

			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term ) {
				wp_set_object_terms( $post_id, (int) $term->term_id, $taxonomy, true );
			}
		}
	}

	/**
	 * Scan meta array for file attachment URLs.
	 *
	 * @param array $meta
	 * @return array
	 */
	private function scan_meta_for_attachments( array $meta ): array {
		$attachments = array();
		$url_pattern = '/https?:\/\/[^\s"\'<>]+\.(jpe?g|png|gif|webp|pdf|docx?|xlsx?|zip|mp4|mp3)/i';

		foreach ( $meta as $key => $value ) {
			if ( is_string( $value ) && preg_match( $url_pattern, $value, $m ) ) {
				$attachments[] = array(
					'url'         => $m[0],
					'source_meta' => $key,
				);
			} elseif ( is_array( $value ) ) {
				array_walk_recursive(
					$value,
					function ( $v ) use ( &$attachments, $url_pattern, $key ) {
						if ( is_string( $v ) && preg_match( $url_pattern, $v, $m ) ) {
							$attachments[] = array(
								'url'         => $m[0],
								'source_meta' => $key,
							);
						}
					}
				);
			}
		}

		return $attachments;
	}
}
