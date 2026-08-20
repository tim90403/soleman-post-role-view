<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Settings {

	const OPTION_KEY = 'soleman_prv_settings';

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SOLEMAN_PRV_FILE ), array( $this, 'add_action_links' ) );
	}

	/**
	 * @return array{post_types: string[]}
	 */
	public static function get_settings() {
		$defaults = array(
			'post_types' => array( 'post', 'page' ),
		);

		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = wp_parse_args( $stored, $defaults );

		if ( ! isset( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
			$settings['post_types'] = $defaults['post_types'];
		}

		$settings['post_types'] = array_values( array_filter( array_map( 'sanitize_key', $settings['post_types'] ) ) );

		return $settings;
	}

	/**
	 * @return string[]
	 */
	public static function get_enabled_post_types() {
		$enabled = self::get_settings()['post_types'];
		$valid   = array();

		foreach ( $enabled as $post_type ) {
			if ( post_type_exists( $post_type ) ) {
				$valid[] = $post_type;
			}
		}

		return $valid;
	}

	public function add_settings_page() {
		add_options_page(
			__( '文章角色可見性', 'soleman-post-role-view' ),
			__( '文章角色可見性', 'soleman-post-role-view' ),
			'manage_options',
			'soleman-post-role-view',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'soleman_prv_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'post_types' => array( 'post', 'page' ),
				),
			)
		);

		add_settings_section(
			'soleman_prv_main',
			'',
			array( $this, 'render_section_intro' ),
			'soleman-post-role-view'
		);

		add_settings_field(
			'soleman_prv_post_types',
			__( '套用的文章類型', 'soleman-post-role-view' ),
			array( $this, 'render_post_types_field' ),
			'soleman-post-role-view',
			'soleman_prv_main'
		);
	}

	/**
	 * @param mixed $input
	 * @return array{post_types: string[]}
	 */
	public function sanitize_settings( $input ) {
		$post_types = array();

		if ( is_array( $input ) && ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$available = array_keys( $this->get_available_post_types() );

			foreach ( $input['post_types'] as $post_type ) {
				$post_type = sanitize_key( $post_type );

				if ( in_array( $post_type, $available, true ) ) {
					$post_types[] = $post_type;
				}
			}
		}

		return array(
			'post_types' => array_values( array_unique( $post_types ) ),
		);
	}

	public function render_section_intro() {
		echo '<p>' . esc_html__( '選擇要啟用「可見角色」勾選的文章類型。未勾選任何角色的內容，前台所有人皆可閱覽。', 'soleman-post-role-view' ) . '</p>';
	}

	public function render_post_types_field() {
		$enabled   = self::get_settings()['post_types'];
		$available = $this->get_available_post_types();
		?>
		<fieldset>
			<?php foreach ( $available as $name => $label ) : ?>
				<label style="display:block;margin:0 0 6px;">
					<input
						type="checkbox"
						name="<?php echo esc_attr( self::OPTION_KEY ); ?>[post_types][]"
						value="<?php echo esc_attr( $name ); ?>"
						<?php checked( in_array( $name, $enabled, true ) ); ?>
					/>
					<?php echo esc_html( $label ); ?>
					<code><?php echo esc_html( $name ); ?></code>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( '文章角色可見性', 'soleman-post-role-view' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'soleman_prv_settings_group' );
				do_settings_sections( 'soleman-post-role-view' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param string[] $links
	 * @return string[]
	 */
	public function add_action_links( $links ) {
		$url = admin_url( 'options-general.php?page=soleman-post-role-view' );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( '設定', 'soleman-post-role-view' ) . '</a>'
		);

		return $links;
	}

	/**
	 * 列出後台有介面的文章類型，排除 WordPress 內部類型。
	 *
	 * @return array<string, string>
	 */
	private function get_available_post_types() {
		$objects = get_post_types( array( 'show_ui' => true ), 'objects' );
		$list    = array();

		foreach ( $objects as $name => $object ) {
			if ( 'attachment' === $name ) {
				continue;
			}

			if ( 0 === strpos( $name, 'wp_' ) ) {
				continue;
			}

			$list[ $name ] = $object->labels->singular_name ? $object->labels->singular_name : $name;
		}

		return $list;
	}
}
