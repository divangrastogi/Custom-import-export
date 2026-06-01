<?php
/**
 * CEI_CLI_Info — Info commands trait for WP-CLI (log, list-providers).
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/trait-cei-cli-info.php
// Used-by: CEI_CLI class in class-cei-cli.php
// Hooks: none
// DB:   reads cei_event_log option via CEI_Logger
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Info commands for the CEI WP-CLI interface.
 *
 * @since 1.0.0
 */
trait CEI_CLI_Info {

	/**
	 * Show recent import/export log entries.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format: table, csv, json. Default: table.
	 *
	 * [--limit=<limit>]
	 * : Number of entries to show. Default: 20.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cei log
	 *     wp cei log --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function log( $args, $assoc_args ) {
		$log   = CEI_Logger::get_log();
		$limit = intval( $assoc_args['limit'] ?? 20 );

		if ( empty( $log ) ) {
			WP_CLI::line( __( 'No log entries found.', 'custom-export-import' ) );
			return;
		}

		$log  = array_slice( $log, -$limit );
		$log  = array_reverse( $log );
		$rows = array();

		foreach ( $log as $entry ) {
			$rows[] = array(
				'Time'    => $entry['created_at'] ?? '',
				'Action'  => $entry['action'] ?? '',
				'Status'  => $entry['status'] ?? '',
				'Details' => wp_json_encode( $entry['summary'] ?? array() ),
			);
		}

		$format = $assoc_args['format'] ?? 'table';
		WP_CLI\Utils\format_items( $format, $rows, array( 'Time', 'Action', 'Status', 'Details' ) );
	}

	/**
	 * List registered data providers.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format: table, csv, json. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cei list-providers
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_providers( $args, $assoc_args ) {
		$providers = CEI_Registry::get_providers();

		if ( empty( $providers ) ) {
			WP_CLI::line( __( 'No providers registered.', 'custom-export-import' ) );
			return;
		}

		$rows = array();
		foreach ( $providers as $id => $provider ) {
			$rows[] = array(
				'ID'          => $id,
				'Label'       => $provider->get_label(),
				'Description' => $provider->get_description(),
				'Default On'  => $provider->is_enabled_by_default() ? __( 'Yes', 'custom-export-import' ) : __( 'No', 'custom-export-import' ),
			);
		}

		$format = $assoc_args['format'] ?? 'table';
		WP_CLI\Utils\format_items( $format, $rows, array( 'ID', 'Label', 'Description', 'Default On' ) );
	}
}

/*
 * ── BACKEND CONTRACT FULFILLED ──────────────────
 * Commands : wp cei log [--format=...] [--limit=...]
 *            wp cei list-providers [--format=...]
 * Log      : Reads from CEI_Logger::get_log()
 * Providers: Lists via CEI_Registry::get_providers()
 * Trait    : CEI_CLI_Info → used by CEI_CLI
 * ──────────────────────────────────────────────
 */
