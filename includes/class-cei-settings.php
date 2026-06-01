<?php
/**
 * CEI_Settings — Settings page for Custom Export/Import plugin.
 *
 * @package Custom_Export_Import
 * @since 2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings screen using WordPress Settings API.
 */
class CEI_Settings {

	const PAGE_SLUG    = 'cei-settings';
	const OPTION_KEY   = 'cei_enabled_post_types';
	const STRATEGY_KEY = 'cei_default_strategy';

	/** Hook into admin_menu / admin_init. */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_settings_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
	}

	/** Register the Settings submenu page. */
	public static function add_settings_page(): void {
		add_options_page(
			__( 'CPT Export & Import', 'custom-export-import' ),
			__( 'CPT Export & Import', 'custom-export-import' ),
			'manage_options',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/** Register settings, sections, and fields. */
	public static function register_settings(): void {
		register_setting(
			'cei_settings_group',
			self::OPTION_KEY,
			array(
				'sanitize_callback' => array( self::class, 'sanitize_post_types' ),
			)
		);
		register_setting(
			'cei_settings_group',
			self::STRATEGY_KEY,
			array(
				'default' => 'skip',
			)
		);
		register_setting(
			'cei_settings_group',
			'cei_batch_size',
			array(
				'default'           => 50,
				'sanitize_callback' => 'absint',
			)
		);

		add_settings_section(
			'cei_main_section',
			__( 'Export/Import Settings', 'custom-export-import' ),
			'__return_empty_string',
			self::PAGE_SLUG
		);

		add_settings_field(
			'cei_post_types',
			__( 'Enabled Post Types', 'custom-export-import' ),
			array( self::class, 'render_post_types_field' ),
			self::PAGE_SLUG,
			'cei_main_section'
		);

		add_settings_field(
			'cei_strategy',
			__( 'Default Import Strategy', 'custom-export-import' ),
			array( self::class, 'render_strategy_field' ),
			self::PAGE_SLUG,
			'cei_main_section'
		);

		add_settings_field(
			'cei_batch_size',
			__( 'Batch Size', 'custom-export-import' ),
			array( self::class, 'render_batch_size_field' ),
			self::PAGE_SLUG,
			'cei_main_section'
		);

		/**
		 * Fires so other plugins can add fields to settings page.
		 */
		do_action( 'cei_settings_page' );
	}

	/** Render the settings page. */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'custom-export-import' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CPT Export & Import Settings', 'custom-export-import' ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'cei_settings_group' );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Quick Links', 'custom-export-import' ); ?></h2>
			<p class="cei-quick-links">
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=cei-export' ) ); ?>" class="button">
					<?php esc_html_e( 'Go to Export Page', 'custom-export-import' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=cei-import' ) ); ?>" class="button">
					<?php esc_html_e( 'Go to Import Page', 'custom-export-import' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/** Render the post types checkboxes. */
	public static function render_post_types_field(): void {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		/**
		 * Filter the list of available post types.
		 *
		 * @param array $post_types
		 */
		$post_types = apply_filters( 'cei_enabled_post_types', get_post_types( array( 'public' => true ), 'objects' ) );

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Enabled Post Types', 'custom-export-import' ) . '</legend>';
		foreach ( $post_types as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			$count = wp_count_posts( $pt->name );
			$total = ( $count->publish ?? 0 ) + ( $count->draft ?? 0 );
			printf(
				'<p><label><input type="checkbox" name="%s[]" value="%s" %s> %s (%s &mdash; %d %s)</label></p>',
				esc_attr( self::OPTION_KEY ),
				esc_attr( $pt->name ),
				checked( in_array( $pt->name, $saved, true ), true, false ),
				esc_html( $pt->label ),
				esc_html( $pt->name ),
				intval( $total ),
				esc_html__( 'posts', 'custom-export-import' )
			);
		}
		echo '</fieldset>';
	}

	public static function render_strategy_field(): void {
		$saved      = get_option( self::STRATEGY_KEY, 'skip' );
		$strategies = array(
			'skip'      => __( 'Skip existing posts (recommended)', 'custom-export-import' ),
			'update'    => __( 'Overwrite existing post data', 'custom-export-import' ),
			'duplicate' => __( 'Create duplicates with modified slugs', 'custom-export-import' ),
		);
		echo '<select name="' . esc_attr( self::STRATEGY_KEY ) . '">';
		foreach ( $strategies as $val => $label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $val ),
				selected( $saved, $val, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Default behavior when importing a post that already exists on the site.', 'custom-export-import' ) . '</p>';
	}

	public static function render_batch_size_field(): void {
		$saved = get_option( 'cei_batch_size', 50 );
		printf(
			'<input type="number" name="cei_batch_size" id="cei_batch_size" value="%d" min="10" max="500" step="10">',
			intval( $saved )
		);
		echo '<p class="description">' . esc_html__( 'Number of posts processed per batch during large imports/exports.', 'custom-export-import' ) . '</p>';
	}

	public static function sanitize_post_types( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}
		$valid = array_keys( get_post_types( array( 'public' => true ) ) );
		return array_intersect( $input, $valid );
	}

	public static function get_enabled_post_types(): array {
		$types = get_option( self::OPTION_KEY, array() );
		if ( empty( $types ) ) {
			// Default: show all public post types except attachment.
			$types = array_diff(
				array_keys( get_post_types( array( 'public' => true ) ) ),
				array( 'attachment' )
			);
		}
		return apply_filters( 'cei_enabled_post_types', $types );
	}
}
