<?php
/**
 * CEI_CLI_Import — Import trait for WP-CLI commands.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

// File: wp-content/plugins/custom-export-import/includes/trait-cei-cli-import.php
// Used-by: CEI_CLI class in class-cei-cli.php
// Hooks: none
// DB: none
// wp-config.php constants required: none.

defined( 'ABSPATH' ) || exit;

/**
 * Import commands for the CEI WP-CLI interface.
 *
 * @since 1.0.0
 */
trait CEI_CLI_Import {

	/**
	 * Import CPT data from a JSON file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the JSON import file.
	 *
	 * [--strategy=<strategy>]
	 * : Import strategy: skip, update, duplicate. Default: skip.
	 *
	 * [--dry-run]
	 * : Preview only, do not write data.
	 *
	 * [--post_types=<post_types>]
	 * : Only import these post types (comma-separated).
	 *
	 * ## EXAMPLES
	 *
	 *     wp cei import ./export.json
	 *     wp cei import ./export.json --strategy=update --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function import( $args, $assoc_args ) {
		$file = $args[0] ?? '';

		if ( ! file_exists( $file ) ) {
			WP_CLI::error( __( 'File not found.', 'custom-export-import' ) );
		}

		$strategy = $assoc_args['strategy'] ?? 'skip';
		$dry_run  = isset( $assoc_args['dry-run'] );

		$results = CEI_Importer::import(
			$file,
			array(
				'strategy' => $strategy,
				'dry_run'  => $dry_run,
			)
		);

		CEI_Logger::log( 'import', $results['failed'] > 0 ? 'partial' : 'success', $results );

		WP_CLI::line(
			sprintf(
				/* translators: %d: total count */
				__( 'Total: %d', 'custom-export-import' ),
				$results['total']
			)
		);
		WP_CLI::line(
			sprintf(
				/* translators: %d: imported count */
				__( 'Imported: %d', 'custom-export-import' ),
				$results['imported']
			)
		);
		WP_CLI::line(
			sprintf(
				/* translators: %d: updated count */
				__( 'Updated: %d', 'custom-export-import' ),
				$results['updated']
			)
		);
		WP_CLI::line(
			sprintf(
				/* translators: %d: skipped count */
				__( 'Skipped: %d', 'custom-export-import' ),
				$results['skipped']
			)
		);
		WP_CLI::line(
			sprintf(
				/* translators: %d: failed count */
				__( 'Failed: %d', 'custom-export-import' ),
				$results['failed']
			)
		);

		if ( $results['failed'] > 0 ) {
			WP_CLI::warning( __( 'Some items failed to import.', 'custom-export-import' ) );
		} else {
			WP_CLI::success( __( 'Import completed.', 'custom-export-import' ) );
		}
	}
}

/*
 * ── BACKEND CONTRACT FULFILLED ──────────────────
 * Command  : wp cei import <file> [--strategy=skip|update|duplicate] [--dry-run]
 * Delegates: CEI_Importer::import()
 * Logs     : CEI_Logger::log( 'import', ... )
 * Trait    : CEI_CLI_Import → used by CEI_CLI
 * ──────────────────────────────────────────────
 */
