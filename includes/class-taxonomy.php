<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Taxonomy {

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
		add_action( 'init', array( $this, 'register' ), 5 );
		add_action( 'init', array( $this, 'sync_role_terms' ), 6 );
		add_action( 'add_meta_boxes', array( $this, 'maybe_remove_classic_metabox' ), 99, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'rest_' . SOLEMAN_PRV_TAXONOMY . '_query', array( $this, 'filter_rest_terms_query' ) );
		add_filter( 'wp_terms_checklist_args', array( $this, 'filter_checklist_args' ), 10, 2 );
	}

	public function register() {
		$post_types = Soleman_PRV_Settings::get_enabled_post_types();

		register_taxonomy(
			SOLEMAN_PRV_TAXONOMY,
			$post_types,
			array(
				'labels'            => array(
					'name'          => __( '可見角色', 'soleman-post-role-view' ),
					'singular_name' => __( '可見角色', 'soleman-post-role-view' ),
					'search_items'  => __( '搜尋角色', 'soleman-post-role-view' ),
					'all_items'     => __( '所有角色', 'soleman-post-role-view' ),
					'edit_item'     => __( '編輯角色', 'soleman-post-role-view' ),
					'update_item'   => __( '更新角色', 'soleman-post-role-view' ),
					'add_new_item'  => __( '新增角色', 'soleman-post-role-view' ),
					'menu_name'     => __( '可見角色', 'soleman-post-role-view' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_nav_menus' => false,
				'show_tagcloud'     => false,
				'show_admin_column' => true,
				'show_in_quick_edit'=> true,
				'show_in_rest'      => true,
				'rest_base'         => 'sprv-visible-roles',
				'hierarchical'      => true,
				'query_var'         => false,
				'rewrite'           => false,
				'meta_box_cb'       => array( $this, 'render_metabox' ),
				'description'       => __( '勾選可在前台看到此內容的角色。皆未勾選時，所有人皆可閱覽（含訪客）。', 'soleman-post-role-view' ),
				'capabilities'      => array(
					'manage_terms' => 'do_not_allow',
					'edit_terms'   => 'do_not_allow',
					'delete_terms' => 'do_not_allow',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	}

	public function sync_role_terms() {
		if ( ! taxonomy_exists( SOLEMAN_PRV_TAXONOMY ) ) {
			return;
		}

		$roles = wp_roles()->get_names();
		$roles[ SOLEMAN_PRV_GUEST_SLUG ] = __( '訪客', 'soleman-post-role-view' );

		$hash = md5( wp_json_encode( $roles ) );

		if ( get_option( 'soleman_prv_roles_hash' ) === $hash && ! is_admin() ) {
			return;
		}

		$security = Soleman_PRV_Security::instance();
		$security->begin_term_sync();

		try {
			foreach ( $roles as $slug => $label ) {
				$slug  = sanitize_key( $slug );
				$label = wp_strip_all_tags( (string) $label );

				if ( '' === $slug ) {
					continue;
				}

				$existing = get_term_by( 'slug', $slug, SOLEMAN_PRV_TAXONOMY );

				if ( ! $existing ) {
					wp_insert_term(
						$label,
						SOLEMAN_PRV_TAXONOMY,
						array( 'slug' => $slug )
					);
					continue;
				}

				if ( $existing->name !== $label ) {
					wp_update_term(
						$existing->term_id,
						SOLEMAN_PRV_TAXONOMY,
						array( 'name' => $label )
					);
				}
			}
		} finally {
			$security->end_term_sync();
		}
		update_option( 'soleman_prv_roles_hash', $hash, false );
	}

	/**
	 * 分類式勾選清單，但不提供「新增項目」。
	 *
	 * @param WP_Post $post
	 */
	public function render_metabox( $post ) {
		$terms = get_terms(
			array(
				'taxonomy'   => SOLEMAN_PRV_TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		$assigned = wp_get_object_terms( $post->ID, SOLEMAN_PRV_TAXONOMY, array( 'fields' => 'ids' ) );

		if ( is_wp_error( $assigned ) ) {
			$assigned = array();
		}

		$assigned = array_map( 'intval', $assigned );
		$selectable_slugs = Soleman_PRV_Settings::get_selectable_roles();
		$selectable_terms = array();
		$locked_terms     = array();

		foreach ( $this->sort_terms_for_display( $terms ) as $term ) {
			$is_assigned   = in_array( (int) $term->term_id, $assigned, true );
			$is_selectable = in_array( $term->slug, $selectable_slugs, true );

			if ( $is_selectable ) {
				$selectable_terms[] = $term;
			} elseif ( $is_assigned ) {
				$locked_terms[] = $term;
			}
		}
		?>
		<div id="taxonomy-<?php echo esc_attr( SOLEMAN_PRV_TAXONOMY ); ?>" class="categorydiv soleman-prv-metabox">
			<p class="soleman-prv-help">
				<?php esc_html_e( '勾選可在前台看到此內容的角色。皆未勾選時，所有人皆可閱覽（含訪客）。', 'soleman-post-role-view' ); ?>
			</p>
			<input type="hidden" name="tax_input[<?php echo esc_attr( SOLEMAN_PRV_TAXONOMY ); ?>][]" value="0" />
			<ul class="categorychecklist form-no-clear">
				<?php foreach ( $selectable_terms as $term ) : ?>
					<li>
						<label class="selectit">
							<input
								type="checkbox"
								name="tax_input[<?php echo esc_attr( SOLEMAN_PRV_TAXONOMY ); ?>][]"
								value="<?php echo esc_attr( (string) $term->term_id ); ?>"
								<?php checked( in_array( (int) $term->term_id, $assigned, true ) ); ?>
							/>
							<?php echo esc_html( $term->name ); ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $locked_terms ) ) : ?>
				<p class="soleman-prv-help">
					<?php esc_html_e( '以下角色已套用，但目前不在可勾選清單中，仍會繼續生效：', 'soleman-post-role-view' ); ?>
				</p>
				<ul class="categorychecklist form-no-clear soleman-prv-locked-roles">
					<?php foreach ( $locked_terms as $term ) : ?>
						<li>
							<label class="selectit">
								<input
									type="hidden"
									name="tax_input[<?php echo esc_attr( SOLEMAN_PRV_TAXONOMY ); ?>][]"
									value="<?php echo esc_attr( (string) $term->term_id ); ?>"
								/>
								<input type="checkbox" checked="checked" disabled="disabled" />
								<?php echo esc_html( $term->name ); ?>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 訪客置頂，其餘維持網站角色順序。
	 *
	 * @param WP_Term[] $terms
	 * @return WP_Term[]
	 */
	private function sort_terms_for_display( $terms ) {
		$guest = array();
		$rest  = array();

		foreach ( $terms as $term ) {
			if ( SOLEMAN_PRV_GUEST_SLUG === $term->slug ) {
				$guest[] = $term;
			} else {
				$rest[] = $term;
			}
		}

		return array_merge( $guest, $rest );
	}

	/**
	 * 區塊編輯器改用側邊「可見角色」面板，避免與經典 metabox 重複。
	 *
	 * @param string       $post_type
	 * @param WP_Post|null $post
	 */
	public function maybe_remove_classic_metabox( $post_type, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( ! function_exists( 'use_block_editor_for_post' ) || ! use_block_editor_for_post( $post ) ) {
			return;
		}

		remove_meta_box( SOLEMAN_PRV_TAXONOMY . 'div', $post_type, 'side' );
	}

	/**
	 * 區塊編輯器必須能列出尚未使用過的角色。
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function filter_rest_terms_query( $args ) {
		$args['hide_empty'] = false;

		$selectable = Soleman_PRV_Settings::get_selectable_roles();

		if ( empty( $selectable ) ) {
			$args['include'] = array( 0 );
		} else {
			$args['slug'] = $selectable;
		}

		return $args;
	}

	/**
	 * @param array<string, mixed> $args
	 * @param int                  $post_id
	 * @return array<string, mixed>
	 */
	public function filter_checklist_args( $args, $post_id ) {
		if ( empty( $args['taxonomy'] ) || SOLEMAN_PRV_TAXONOMY !== $args['taxonomy'] ) {
			return $args;
		}

		if ( ! class_exists( 'Soleman_PRV_Checklist_Walker' ) ) {
			require_once SOLEMAN_PRV_DIR . 'includes/class-checklist-walker.php';
		}

		$args['walker'] = new Soleman_PRV_Checklist_Walker();

		return $args;
	}

	public function enqueue_admin_assets( $hook_suffix ) {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$enabled = Soleman_PRV_Settings::get_enabled_post_types();

		if ( ! in_array( $hook_suffix, array( 'edit.php', 'post.php', 'post-new.php', 'settings_page_soleman-post-role-view' ), true ) ) {
			return;
		}

		if ( 'settings_page_soleman-post-role-view' !== $hook_suffix && ! in_array( $screen->post_type, $enabled, true ) ) {
			return;
		}

		wp_enqueue_style(
			'soleman-prv-admin',
			SOLEMAN_PRV_URL . 'assets/css/admin.css',
			array(),
			SOLEMAN_PRV_VERSION
		);
	}
}
