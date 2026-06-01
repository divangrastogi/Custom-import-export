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

// Load helper trait dependency.
$helper_trait = CEI_DIR . 'providers/trait-cei-default-provider-helper.php';
if ( file_exists( $helper_trait ) ) {
	require_once $helper_trait;
}

/**
 * Core post data provider for CPT Export & Import.
 */
class CEI_Default_Provider extends CEI_Data_Provider {

	use CEI_Default_Provider_Helper_Trait;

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
}
