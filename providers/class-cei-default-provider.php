<?php
/**
 * CEI_Default_Provider
 *
 * Handles export/import of core post data: fields, meta, featured image,
 * taxonomy terms, and file attachments.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/* ── BACKEND CONTRACT FULFILLED ──────────────────
   Provider  : CEI_Default_Provider
   Extends   : CEI_Data_Provider
   File      : providers/class-cei-default-provider.php
   Autoload  : CEI_Default_Provider → class-cei-default-provider.php
   Exports   : post_title, post_name, post_content, post_excerpt,
               post_status, post_date, menu_order, meta, thumbnail_url,
               terms, attachments
   Imports   : same fields + featured image + attachment sideload
   Meta      : exports all non-underscore keys + ACF field keys (@_[a-z])
   Terms     : exports taxonomy, slug, name, parent slug
   Attachments: scans meta for URLs via URL pattern regex
   Hooks     : cei_export_meta_{$key}, cei_import_meta_{$key},
               cei_export_term_{$tax}
   ─────────────────────────────────────────────── */

class CEI_Default_Provider extends CEI_Data_Provider {

	/**
	 * Unique provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'default';
	}

	/**
	 * Human-readable label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Core Post Data', 'custom-export-import' );
	}

	/**
	 * Short description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Post fields, meta, featured image, taxonomies, and file attachments.', 'custom-export-import' );
	}

	/**
	 * Export data for a given post ID.
	 *
	 * @param int $post_id
	 * @return array
	 */
	public function export( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$data = array(
			'post_title'   => $post->post_title,
			'post_name'    => $post->post_name,
			'post_content' => $post->post_content,
			'post_excerpt' => $post->post_excerpt,
			'post_status'  => $post->post_status,
			'post_date'    => $post->post_date,
			'menu_order'   => $post->menu_order,
			'meta'         => $this->export_meta( $post_id ),
			'thumbnail_url'=> '',
			'terms'        => $this->export_terms( $post_id ),
			'attachments'  => array(),
		);

		// Featured image.
		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( $thumb_id ) {
			$data['thumbnail_url'] = wp_get_attachment_url( $thumb_id );
		}

		// Scan meta for attachment URLs.
		$data['attachments'] = $this->scan_meta_for_attachments( $data['meta'] );

		return $data;
	}

	/**
	 * Import data for a given post ID.
	 *
	 * @param int   $post_id
	 * @param array $data
	 * @return void
	 */
	public function import( int $post_id, array $data ): void {
		// Update post fields (only if provided).
		$update = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_date', 'menu_order', 'post_status' ) as $field ) {
			if ( isset( $data[ $field ] ) ) {
				$update[ $field ] = $data[ $field ];
			}
		}
		if ( ! empty( $update ) ) {
			$update['ID'] = $post_id;
			wp_update_post( $update );
		}

		// Import meta.
		if ( ! empty( $data['meta'] ) ) {
			$this->import_meta( $post_id, $data['meta'] );
		}

		// Import featured image.
		if ( ! empty( $data['thumbnail_url'] ) ) {
			CEI_Media_Handler::import_featured_image( $post_id, $data['thumbnail_url'] );
		}

		// Import taxonomy terms.
		if ( ! empty( $data['terms'] ) ) {
			$this->import_terms( $post_id, $data['terms'] );
		}

		// Import attachments.
		if ( ! empty( $data['attachments'] ) ) {
			foreach ( $data['attachments'] as $att ) {
				$url = is_array( $att ) ? ( $att['url'] ?? '' ) : $att;
				if ( ! empty( $url ) ) {
					CEI_Media_Handler::import_attachment( $post_id, $url, is_array( $att ) ? $att : array() );
				}
			}
		}
	}

	/**
	 * Validate data before import.
	 *
	 * @param array $data
	 * @return bool
	 */
	public function validate( array $data ): bool {
		return isset( $data['post_title'] ) && isset( $data['post_name'] );
	}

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
				// Keep ACF field keys (start with _).
				if ( ! preg_match( '/^_[a-z]/', $key ) ) {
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
