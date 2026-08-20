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
	 * @return array{post_types: string[], selectable_roles?: string[]|null}
	 */
	public static function get_settings() {
		$defaults = array(
			'post_types'        => array( 'post', 'page' ),
			'selectable_roles'  => null,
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

		if ( array_key_exists( 'selectable_roles', $stored ) && is_array( $stored['selectable_roles'] ) ) {
			$settings['selectable_roles'] = array_values( array_filter( array_map( 'sanitize_key', $stored['selectable_roles'] ) ) );
		} else {
			$settings['selectable_roles'] = null;
		}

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

	/**
	 * 設定頁可列出的角色（含訪客）。
	 *
	 * @return array<string, string>
	 */
	public static function get_available_role_choices() {
		$choices = array(
			SOLEMAN_PRV_GUEST_SLUG => __( '訪客', 'soleman-post-role-view' ),
		);

		foreach ( wp_roles()->get_names() as $slug => $label ) {
			$slug = sanitize_key( $slug );

			if ( '' === $slug ) {
				continue;
			}

			$choices[ $slug ] = wp_strip_all_tags( translate_user_role( $label ) );
		}

		return $choices;
	}

	/**
	 * 文章勾選清單中允許出現的角色 slug。未設定時預設全部。
	 *
	 * @return string[]
	 */
	public static function get_selectable_roles() {
		$available = array_keys( self::get_available_role_choices() );
		$stored    = self::get_settings()['selectable_roles'];

		if ( null === $stored ) {
			return $available;
		}

		return array_values( array_intersect( $stored, $available ) );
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
				'capability'        => 'manage_options',
				'show_in_rest'      => false,
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'post_types'       => array( 'post', 'page' ),
					'selectable_roles' => null,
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

		add_settings_field(
			'soleman_prv_selectable_roles',
			__( '可勾選的使用者角色', 'soleman-post-role-view' ),
			array( $this, 'render_selectable_roles_field' ),
			'soleman-post-role-view',
			'soleman_prv_main'
		);
	}

	/**
	 * @param mixed $input
	 * @return array{post_types: string[], selectable_roles: string[]}
	 */
	public function sanitize_settings( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::get_settings();
		}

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

		$selectable_roles = array();
		$role_choices     = array_keys( self::get_available_role_choices() );

		if ( is_array( $input ) && ! empty( $input['selectable_roles'] ) && is_array( $input['selectable_roles'] ) ) {
			foreach ( $input['selectable_roles'] as $role ) {
				$role = sanitize_key( $role );

				if ( in_array( $role, $role_choices, true ) ) {
					$selectable_roles[] = $role;
				}
			}
		}

		return array(
			'post_types'       => array_values( array_unique( $post_types ) ),
			'selectable_roles' => array_values( array_unique( $selectable_roles ) ),
		);
	}

	public function render_section_intro() {
		echo '<p>' . esc_html__( '選擇要啟用「可見角色」的文章類型，以及編輯畫面中可以勾選哪些角色。未勾選任何角色的內容，前台所有人皆可閱覽。', 'soleman-post-role-view' ) . '</p>';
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

	public function render_selectable_roles_field() {
		$selected = self::get_selectable_roles();
		$choices  = self::get_available_role_choices();
		?>
		<fieldset>
			<p class="description" style="margin-top:0;">
				<?php esc_html_e( '只有這裡勾選的角色，才會出現在文章的「可見角色」清單（含快速編輯／批次編輯）。已套用到文章、但後來取消的角色仍會繼續生效，直到該篇被改掉。', 'soleman-post-role-view' ); ?>
			</p>
			<?php foreach ( $choices as $slug => $label ) : ?>
				<label style="display:block;margin:0 0 6px;">
					<input
						type="checkbox"
						name="<?php echo esc_attr( self::OPTION_KEY ); ?>[selectable_roles][]"
						value="<?php echo esc_attr( $slug ); ?>"
						<?php checked( in_array( $slug, $selected, true ) ); ?>
					/>
					<?php echo esc_html( $label ); ?>
					<code><?php echo esc_html( $slug ); ?></code>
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
