<?php
/**
 * CEI Logger — event log stored in wp_options.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores import/export events in a serialized wp_option array.
 *
 * All methods are static. Auto-prunes to MAX_ENTRIES on write.
 *
 * @since 1.0.0
 */
class CEI_Logger {

	const OPTION_KEY  = 'cei_event_log';
	const MAX_ENTRIES = 100;

	/**
	 * Log an event.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action  'export' or 'import'.
	 * @param string $status  'success', 'partial', or 'failed'.
	 * @param array  $summary Optional. Summary data (counts, etc.).
	 * @return int Entry ID.
	 */
	public static function log( string $action, string $status, array $summary = array() ): int {
		$log = get_option( self::OPTION_KEY, array() );

		$entry = array(
			'id'         => count( $log ) > 0 ? max( wp_list_pluck( $log, 'id' ) ) + 1 : 1,
			'user_id'    => get_current_user_id(),
			'user_name'  => get_the_author_meta( 'display_name', get_current_user_id() ),
			'action'     => $action,
			'status'     => $status,
			'summary'    => $summary,
			'created_at' => current_time( 'mysql' ),
		);

		array_unshift( $log, $entry );

		// Prune.
		if ( count( $log ) > self::MAX_ENTRIES ) {
			$log = array_slice( $log, 0, self::MAX_ENTRIES );
		}

		update_option( self::OPTION_KEY, $log );

		return $entry['id'];
	}

	/**
	 * Get all log entries (newest first).
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_log(): array {
		return get_option( self::OPTION_KEY, array() );
	}

	/**
	 * Clear all logs.
	 *
	 * @since 1.0.0
	 */
	public static function clear(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Prune old logs via WP-Cron.
	 *
	 * @since 1.0.0
	 */
	public static function prune(): void {
		$log = self::get_log();

		if ( count( $log ) > self::MAX_ENTRIES ) {
			$log = array_slice( $log, 0, self::MAX_ENTRIES );
			update_option( self::OPTION_KEY, $log );
		}
	}
}
