<?php
/**
 * CEI_CLI — WP-CLI commands for export, import, and log management.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/class-cei-cli.php
// Hooks: WP_CLI::add_command( 'cei', 'CEI_CLI' ) (registered at file bottom)
// Uses:  CEI_CLI_Import (trait-cei-cli-import.php), CEI_CLI_Info (trait-cei-cli-info.php)
// DB:   reads cei_event_log option via CEI_Logger; no custom table queries
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

// Load trait dependencies.
$cli_trait_import = CEI_DIR . 'includes/trait-cei-cli-import.php';
$cli_trait_info   = CEI_DIR . 'includes/trait-cei-cli-info.php';

if ( file_exists( $cli_trait_import ) ) {
	require_once $cli_trait_import;
}
if ( file_exists( $cli_trait_info ) ) {
	require_once $cli_trait_info;
}

/**
 * WP-CLI command set for CPT Export & Import.
 *
 * Provides export, import, log, and list-providers commands.
 *
 * @since 1.0.0
 */
class CEI_CLI extends WP_CLI_Command {

	use CEI_CLI_Import;
	use CEI_CLI_Info;

	/**
	 * Export CPT data to a JSON file.
	 *
	 * ## OPTIONS
	 *
	 * [--post_types=<post_types>]
	 * : Comma-separated list of post types to export. Default: all enabled.
	 *
	 * [--providers=<providers>]
	 * : Comma-separated list of provider IDs. Default: all registered.
	 *
	 * [--dir=<dir>]
	 * : Output directory. Default: WP uploads dir.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cei export --post_types=post,page
	 *     wp cei export --providers=default
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function export( $args, $assoc_args ) {
		$post_types = ! empty( $assoc_args['post_types'] )
			? explode( ',', $assoc_args['post_types'] )
			: CEI_Settings::get_enabled_post_types();

		$providers = ! empty( $assoc_args['providers'] )
			? explode( ',', $assoc_args['providers'] )
			: array_keys( CEI_Registry::get_providers() );

		$upload_dir = wp_upload_dir();
		$dir        = ! empty( $assoc_args['dir'] ) ? $assoc_args['dir'] : $upload_dir['basedir'];
		$filename   = 'cei-export-' . current_time( 'Ymd-His' ) . '.json';
		$filepath   = trailingslashit( $dir ) . $filename;

		$data = array();

		foreach ( $post_types as $pt ) {
			$query = new WP_Query(
				array(
					'post_type'      => $pt,
					'posts_per_page' => -1,
					'post_status'    => 'any',
				)
			);

			while ( $query->have_posts() ) {
				$query->the_post();
				$post_id = get_the_ID();

				$item = array();
				foreach ( CEI_Registry::get_providers() as $id => $provider ) {
					if ( ! in_array( $id, $providers, true ) ) {
						continue;
					}
					$item = array_merge( $item, $provider->export( $post_id ) );
				}

				$data[] = $item;
			}
			wp_reset_postdata();
		}

		$json    = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$written = file_put_contents( $filepath, $json ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( false === $written ) {
			WP_CLI::error( __( 'Failed to write export file.', 'custom-export-import' ) );
		}

		WP_CLI::success(
			sprintf(
				/* translators: %1$d: number of posts, %2$s: file path */
				__( 'Exported %1$d posts to %2$s', 'custom-export-import' ),
				count( $data ),
				$filepath
			)
		);
	}
}

// Register the command with WP-CLI.
// This runs only in WP-CLI context (the file is only loaded when WP_CLI is defined).
WP_CLI::add_command( 'cei', 'CEI_CLI' );

/*
 * ── BACKEND CONTRACT FULFILLED ──────────────────
 * Commands : wp cei export | import | log | list-providers
 * Export   : wp cei export --post_types=... [--providers=...] [--dir=...]
 *            JSON file saved to uploads dir or specified --dir
 *            Uses CEI_Settings + CEI_Registry
 * Import   : wp cei import <file> [--strategy=skip|update|duplicate] [--dry-run]
 *            Delegates to CEI_Importer::import(), logs via CEI_Logger
 * Log      : wp cei log [--format=table|csv|json] [--limit=20]
 *            Reads from CEI_Logger::get_log()
 * Providers: wp cei list-providers [--format=table|csv|json]
 *            Lists registered providers via CEI_Registry
 * Files    : class-cei-cli.php + trait-cei-cli-import.php + trait-cei-cli-info.php
 * ──────────────────────────────────────────────
 */
