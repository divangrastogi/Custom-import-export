<?php
/**
 * CEI_Media_Handler — download remote files and attach to posts.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles downloading remote files via download_url() + media_handle_sideload().
 *
 * All methods are static.
 *
 * @since 1.0.0
 */
class CEI_Media_Handler {

	/**
	 * Import a featured image from URL.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $image_url Remote image URL.
	 * @return int|false Attachment ID on success, false on failure.
	 */
	public static function import_featured_image( int $post_id, string $image_url ) {
		if ( empty( $image_url ) ) {
			return false;
		}

		// Check if attachment already exists by URL.
		$existing = self::get_attachment_by_url( $image_url );
		if ( $existing ) {
			set_post_thumbnail( $post_id, $existing );
			return $existing;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( esc_url_raw( $image_url ) );
		if ( is_wp_error( $tmp ) ) {
			return false;
		}

		$file_array = array(
			'name'     => basename( $image_url ),
			'tmp_name' => $tmp,
		);

		$att_id = media_handle_sideload( $file_array, $post_id );
		if ( is_wp_error( $att_id ) ) {
			wp_delete_file( $tmp );
			return false;
		}

		update_post_meta( $att_id, '_cei_original_url', esc_url_raw( $image_url ) );
		set_post_thumbnail( $post_id, $att_id );
		return $att_id;
	}

	/**
	 * Import a generic file (attachment) from URL.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $file_url  Remote file URL.
	 * @param array  $file_data Optional. Overrides for filename, mime_type, etc.
	 * @return int|false Attachment ID on success, false on failure.
	 */
	public static function import_attachment( int $post_id, string $file_url, array $file_data = array() ) {
		if ( empty( $file_url ) ) {
			return false;
		}

		/**
		 * Filter to override attachment download behavior.
		 *
		 * @since 1.0.0
		 *
		 * @param false|int $result   Default false (proceed with download).
		 * @param string    $file_url Remote file URL.
		 * @param int       $post_id  Post ID.
		 */
		$override = apply_filters( 'cei_import_attachment', false, $file_url, $post_id );
		if ( false !== $override ) {
			return $override;
		}

		$existing = self::get_attachment_by_url( $file_url );
		if ( $existing ) {
			return $existing;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( esc_url_raw( $file_url ) );
		if ( is_wp_error( $tmp ) ) {
			return false;
		}

		$name       = ! empty( $file_data['filename'] ) ? $file_data['filename'] : basename( $file_url );
		$file_array = array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);

		$att_id = media_handle_sideload( $file_array, $post_id );
		if ( is_wp_error( $att_id ) ) {
			wp_delete_file( $tmp );
			return false;
		}

		update_post_meta( $att_id, '_cei_original_url', esc_url_raw( $file_url ) );
		return $att_id;
	}

	/**
	 * Find attachment ID by URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Attachment URL.
	 * @return int Attachment ID or 0 if not found.
	 */
	private static function get_attachment_by_url( string $url ): int {
		global $wpdb;

		// 1. Try querying via custom postmeta '_cei_original_url' first.
		$attachment = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_cei_original_url' AND meta_value = %s LIMIT 1",
				esc_url_raw( $url )
			)
		);

		if ( $attachment ) {
			return (int) $attachment;
		}

		// 2. Fallback to querying by attachment guid (for legacy uploads).
		$attachment = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_type = 'attachment' LIMIT 1",
				esc_url_raw( $url )
			)
		);

		return $attachment ? (int) $attachment : 0;
	}

	/**
	 * Scan meta array for attachment URLs and import them.
	 *
	 * Returns an array of imported attachment IDs keyed by meta key.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Meta data to scan.
	 * @return array Imported attachment IDs keyed by meta key.
	 */
	public static function import_attachments_from_meta( int $post_id, array $meta ): array {
		$imported = array();

		foreach ( $meta as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/https?:\/\/[^\s"]+\.(jpe?g|png|gif|webp|pdf|docx?|xlsx?)/i', $value, $m ) ) {
				$att_id = self::import_attachment( $post_id, $m[0] );
				if ( $att_id ) {
					$imported[ $key ] = $att_id;
				}
			}
		}

		return $imported;
	}
}
