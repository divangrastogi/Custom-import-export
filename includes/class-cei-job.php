<?php
/**
 * CEI_Job — Job state management for background processing.
 *
 * Stores job state in wp_options as cei_job_{$id}.
 * Supports export and import jobs with progress tracking.
 *
 * @package Custom_Export_Import
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Job data store for background export/import processing.
 *
 * Each job is stored as a serialized array in wp_options
 * with key cei_job_{$id}. Provides CRUD and query methods.
 */
class CEI_Job {

	const STATUS_QUEUED    = 'queued';
	const STATUS_RUNNING   = 'running';
	const STATUS_COMPLETED = 'completed';
	const STATUS_FAILED    = 'failed';

	/**
	 * Job unique ID (UUID v4).
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Job type: 'export' or 'import'.
	 *
	 * @var string
	 */
	public $type;

	/**
	 * Current status.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Job configuration parameters.
	 *
	 * @var array
	 */
	public $config;

	/**
	 * Progress tracking data.
	 *
	 * @var array
	 */
	public $progress;

	/**
	 * Created timestamp (MySQL datetime).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * Updated timestamp (MySQL datetime).
	 *
	 * @var string
	 */
	public $updated_at;

	/**
	 * Constructor.
	 *
	 * @param string $type   Job type ('export'|'import').
	 * @param array  $config Job configuration.
	 */
	public function __construct( string $type, array $config = array() ) {
		$this->id         = wp_generate_uuid4();
		$this->type       = $type;
		$this->status     = self::STATUS_QUEUED;
		$this->config     = $config;
		$this->progress   = array(
			'total'        => 0,
			'processed'    => 0,
			'failed'       => 0,
			'errors'       => array(),
			'started_at'   => null,
			'completed_at' => null,
		);
		$this->created_at = current_time( 'mysql' );
		$this->updated_at = $this->created_at;
	}

	/**
	 * Persist the job to wp_options.
	 */
	public function save(): void {
		$this->updated_at = current_time( 'mysql' );
		update_option( 'cei_job_' . $this->id, $this->to_array(), false );
	}

	/**
	 * Delete the job from wp_options.
	 */
	public function delete(): void {
		delete_option( 'cei_job_' . $this->id );
	}

	/**
	 * Convert to array for storage.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'id'         => $this->id,
			'type'       => $this->type,
			'status'     => $this->status,
			'config'     => $this->config,
			'progress'   => $this->progress,
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
		);
	}

	/**
	 * Retrieve a job by ID.
	 *
	 * @param string $id Job UUID.
	 * @return self|null
	 */
	public static function get( string $id ): ?self {
		$data = get_option( 'cei_job_' . $id );
		if ( ! $data || ! is_array( $data ) ) {
			return null;
		}
		return self::from_array( $data );
	}

	/**
	 * Build a job instance from stored data.
	 *
	 * @param array $data Stored job data.
	 * @return self
	 */
	private static function from_array( array $data ): self {
		$job = new self( $data['type'], $data['config'] ?? array() );
		$job->id         = $data['id'];
		$job->status     = $data['status'];
		$job->progress   = $data['progress'] ?? $job->progress;
		$job->created_at = $data['created_at'];
		$job->updated_at = $data['updated_at'];
		return $job;
	}

	/**
	 * Get the most recent active job (queued or running).
	 *
	 * @param string|null $type Optional type filter ('export'|'import').
	 * @return self|null
	 */
	public static function get_active( string $type = null ): ?self {
		global $wpdb;
		$like = 'cei_job_%';
		$sql  = "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		foreach ( $rows as $row ) {
			$data = maybe_unserialize( $row['option_value'] );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( ! in_array( $data['status'] ?? '', array( self::STATUS_QUEUED, self::STATUS_RUNNING ), true ) ) {
				continue;
			}
			if ( null !== $type && ( $data['type'] ?? '' ) !== $type ) {
				continue;
			}
			return self::from_array( $data );
		}
		return null;
	}

	/**
	 * Get all jobs of a given type, ordered by most recent first.
	 *
	 * @param string      $type   Job type ('export'|'import').
	 * @param int         $limit  Max results.
	 * @param string|null $status Optional status filter.
	 * @return self[]
	 */
	public static function get_jobs( string $type, int $limit = 10, string $status = null ): array {
		global $wpdb;
		$like  = 'cei_job_%';
		$sql   = "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$jobs  = array();

		foreach ( $rows as $row ) {
			$data = maybe_unserialize( $row['option_value'] );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( ( $data['type'] ?? '' ) !== $type ) {
				continue;
			}
			if ( null !== $status && ( $data['status'] ?? '' ) !== $status ) {
				continue;
			}
			$jobs[] = self::from_array( $data );
		}

		usort( $jobs, function ( $a, $b ) {
			return strcmp( $b->created_at, $a->created_at );
		} );

		return array_slice( $jobs, 0, $limit );
	}
}
