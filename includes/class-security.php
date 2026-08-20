<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Security {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var bool
	 */
	private $syncing_terms = false;

	/**
	 * @var bool
	 */
	private $sanitizing_terms = false;

	/**
	 * @var array<int, string[]>
	 */
	private $previous_role_slugs = array();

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
		add_action( 'rest_api_init', array( $this, 'register_rest_guards' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'guard_terms_rest' ), 10, 3 );
		add_filter( 'rest_prepare_comment', array( $this, 'filter_rest_comment' ), 10, 3 );
		add_filter( 'rest_pre_insert_comment', array( $this, 'block_restricted_comment_insert' ), 10, 2 );
		add_filter( 'the_comments', array( $this, 'filter_comment_results' ), 10, 2 );

		add_filter( 'the_content', array( $this, 'guard_the_content' ), 9999 );
		add_filter( 'the_excerpt', array( $this, 'guard_the_excerpt' ), 9999 );
		add_filter( 'get_the_excerpt', array( $this, 'guard_the_excerpt' ), 9999 );
		add_filter( 'the_content_feed', array( $this, 'guard_the_content' ), 9999 );
		add_filter( 'the_excerpt_rss', array( $this, 'guard_the_excerpt' ), 9999 );

		add_filter( 'oembed_request_post_id', array( $this, 'guard_oembed_post_id' ) );
		add_filter( 'oembed_response_data', array( $this, 'guard_oembed_response' ), 10, 2 );

		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_sitemap_query_args' ), 10, 2 );
		add_filter( 'wp_nav_menu_objects', array( $this, 'filter_nav_menu_objects' ), 10, 1 );
		add_filter( 'get_next_post', array( $this, 'filter_adjacent_post' ) );
		add_filter( 'get_previous_post', array( $this, 'filter_adjacent_post' ) );

		add_filter( 'xmlrpc_prepare_post', array( $this, 'filter_xmlrpc_post' ), 10, 1 );
		add_filter( 'xmlrpc_prepare_page', array( $this, 'filter_xmlrpc_post' ), 10, 1 );

		add_filter( 'woocommerce_product_is_visible', array( $this, 'filter_product_visible' ), 10, 2 );
		add_filter( 'woocommerce_rest_prepare_product_object', array( $this, 'filter_wc_rest_product' ), 10, 3 );
		add_filter( 'woocommerce_rest_prepare_product_variation_object', array( $this, 'filter_wc_rest_product' ), 10, 3 );
		add_filter( 'woocommerce_rest_product_object_query', array( $this, 'filter_wc_rest_product_query' ), 10, 1 );
		add_filter( 'woocommerce_rest_product_query', array( $this, 'filter_wc_rest_product_query' ), 10, 1 );

		add_filter( 'graphql_data_is_private', array( $this, 'filter_graphql_private' ), 10, 3 );

		add_filter( 'pre_insert_term', array( $this, 'block_unauthorized_term_insert' ), 10, 2 );
		add_action( 'pre_post_update', array( $this, 'store_previous_roles' ), 10, 1 );
		add_action( 'save_post', array( $this, 'whitelist_assigned_roles' ), 99, 1 );
		add_action( 'set_object_terms', array( $this, 'whitelist_assigned_roles_on_set' ), 99, 4 );
	}

	public function begin_term_sync() {
		$this->syncing_terms = true;
	}

	public function end_term_sync() {
		$this->syncing_terms = false;
	}

	public function register_rest_guards() {
		foreach ( Soleman_PRV_Settings::get_enabled_post_types() as $post_type ) {
			add_filter( "rest_prepare_{$post_type}", array( $this, 'filter_rest_prepare_post' ), 1, 3 );
			add_filter( "rest_{$post_type}_query", array( $this, 'filter_rest_post_query' ), 99, 2 );
		}

		add_filter( 'rest_prepare_revision', array( $this, 'filter_rest_prepare_revision' ), 1, 3 );
		add_filter( 'rest_post_search_query', array( $this, 'filter_rest_search_query' ), 99, 1 );
	}

	/**
	 * 未登入或無權限者不可列舉角色 term（避免探測站台角色結構）。
	 *
	 * @param mixed            $result
	 * @param WP_REST_Server   $server
	 * @param WP_REST_Request  $request
	 * @return mixed
	 */
	public function guard_terms_rest( $result, $server, $request ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route = (string) $request->get_route();

		if ( false === strpos( $route, '/sprv-visible-roles' ) ) {
			return $result;
		}

		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return $result;
		}

		return new WP_Error(
			'soleman_prv_rest_forbidden',
			__( '無權限閱覽', 'soleman-post-role-view' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * @param WP_REST_Response $response
	 * @param WP_Post          $post
	 * @param WP_REST_Request  $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function filter_rest_prepare_post( $response, $post, $request ) {
		if ( ! $post instanceof WP_Post ) {
			return $response;
		}

		if ( $this->can_expose_post( $post->ID, $request ) ) {
			return $response;
		}

		if ( $request instanceof WP_REST_Request && $request->get_param( 'id' ) ) {
			return new WP_Error(
				'soleman_prv_rest_forbidden',
				__( '無權限閱覽', 'soleman-post-role-view' ),
				array( 'status' => 403 )
			);
		}

		return $this->empty_rest_post_response( $response );
	}

	/**
	 * @param WP_REST_Response $response
	 * @param WP_Post          $post
	 * @param WP_REST_Request  $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function filter_rest_prepare_revision( $response, $post, $request ) {
		if ( ! $post instanceof WP_Post ) {
			return $response;
		}

		$parent_id = (int) $post->post_parent;

		if ( $parent_id && $this->can_expose_post( $parent_id, $request ) ) {
			return $response;
		}

		if ( ! $parent_id || Soleman_PRV_Visibility::can_current_user_view_post( $parent_id ) ) {
			return $response;
		}

		return new WP_Error(
			'soleman_prv_rest_forbidden',
			__( '無權限閱覽', 'soleman-post-role-view' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * @param array<string, mixed> $args
	 * @param WP_REST_Request      $request
	 * @return array<string, mixed>
	 */
	public function filter_rest_post_query( $args, $request ) {
		if ( Soleman_PRV_Visibility::current_user_bypasses() ) {
			return $args;
		}

		if ( $this->is_rest_edit_request( $request ) && $this->user_can_edit_others_for_args( $args ) ) {
			return $args;
		}

		if ( $this->is_rest_edit_request( $request ) ) {
			$args['soleman_prv_per_post'] = true;
			return $args;
		}

		return Soleman_PRV_Visibility::merge_tax_query_into_args( $args );
	}

	/**
	 * @param array<string, mixed> $query_args
	 * @return array<string, mixed>
	 */
	public function filter_rest_search_query( $query_args ) {
		if ( Soleman_PRV_Visibility::current_user_bypasses() ) {
			return $query_args;
		}

		return Soleman_PRV_Visibility::merge_tax_query_into_args( $query_args );
	}

	/**
	 * @param WP_REST_Response $response
	 * @param WP_Comment       $comment
	 * @param WP_REST_Request  $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function filter_rest_comment( $response, $comment, $request ) {
		if ( ! $comment instanceof WP_Comment ) {
			return $response;
		}

		$post_id = (int) $comment->comment_post_ID;

		if ( $this->can_expose_post( $post_id, $request ) ) {
			return $response;
		}

		return new WP_Error(
			'soleman_prv_rest_forbidden',
			__( '無權限閱覽', 'soleman-post-role-view' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * @param array<string, mixed>|WP_Error $prepared
	 * @param WP_REST_Request               $request
	 * @return array<string, mixed>|WP_Error
	 */
	public function block_restricted_comment_insert( $prepared, $request ) {
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$post_id = isset( $prepared['comment_post_ID'] ) ? (int) $prepared['comment_post_ID'] : 0;

		if ( $post_id && ! Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return new WP_Error(
				'soleman_prv_rest_forbidden',
				__( '無權限閱覽', 'soleman-post-role-view' ),
				array( 'status' => 403 )
			);
		}

		return $prepared;
	}

	/**
	 * @param WP_Comment[] $comments
	 * @param WP_Comment_Query $query
	 * @return WP_Comment[]
	 */
	public function filter_comment_results( $comments, $query ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $comments;
		}

		if ( Soleman_PRV_Visibility::current_user_bypasses() || ! is_array( $comments ) ) {
			return $comments;
		}

		return array_values(
			array_filter(
				$comments,
				static function ( $comment ) {
					return $comment instanceof WP_Comment
						&& Soleman_PRV_Visibility::can_current_user_view_post( (int) $comment->comment_post_ID );
				}
			)
		);
	}

	/**
	 * @param string $content
	 * @return string
	 */
	public function guard_the_content( $content ) {
		if ( $this->should_skip_output_guard() ) {
			return $content;
		}

		$post_id = (int) get_the_ID();

		if ( $post_id <= 0 || Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return $content;
		}

		if ( is_singular() && (int) get_queried_object_id() === $post_id ) {
			return '<div class="soleman-prv-restricted">' . esc_html__( '無權限閱覽', 'soleman-post-role-view' ) . '</div>';
		}

		return '';
	}

	/**
	 * @param string $excerpt
	 * @return string
	 */
	public function guard_the_excerpt( $excerpt ) {
		if ( $this->should_skip_output_guard() ) {
			return $excerpt;
		}

		$post_id = (int) get_the_ID();

		if ( $post_id <= 0 || Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return $excerpt;
		}

		return '';
	}

	/**
	 * @param int $post_id
	 * @return int
	 */
	public function guard_oembed_post_id( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id && ! Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * @param array<string, mixed> $data
	 * @param WP_Post              $post
	 * @return array<string, mixed>
	 */
	public function guard_oembed_response( $data, $post ) {
		if ( $post instanceof WP_Post && ! Soleman_PRV_Visibility::can_current_user_view_post( $post->ID ) ) {
			return array();
		}

		return $data;
	}

	/**
	 * @param array<string, mixed> $args
	 * @param string               $post_type
	 * @return array<string, mixed>
	 */
	public function filter_sitemap_query_args( $args, $post_type ) {
		if ( ! in_array( $post_type, Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return $args;
		}

		return Soleman_PRV_Visibility::merge_tax_query_into_args( $args );
	}

	/**
	 * @param WP_Post[] $items
	 * @return WP_Post[]
	 */
	public function filter_nav_menu_objects( $items ) {
		if ( Soleman_PRV_Visibility::current_user_bypasses() || ! is_array( $items ) ) {
			return $items;
		}

		$enabled = Soleman_PRV_Settings::get_enabled_post_types();

		return array_values(
			array_filter(
				$items,
				static function ( $item ) use ( $enabled ) {
					if ( ! isset( $item->object, $item->object_id ) ) {
						return true;
					}

					if ( ! in_array( $item->object, $enabled, true ) ) {
						return true;
					}

					return Soleman_PRV_Visibility::can_current_user_view_post( (int) $item->object_id );
				}
			)
		);
	}

	/**
	 * @param WP_Post|null $post
	 * @return WP_Post|null
	 */
	public function filter_adjacent_post( $post ) {
		if ( $post instanceof WP_Post && ! Soleman_PRV_Visibility::can_current_user_view_post( $post->ID ) ) {
			return null;
		}

		return $post;
	}

	/**
	 * @param array<string, mixed> $post
	 * @return array<string, mixed>
	 */
	public function filter_xmlrpc_post( $post ) {
		$post_id = 0;

		if ( isset( $post['post_id'] ) ) {
			$post_id = (int) $post['post_id'];
		} elseif ( isset( $post['page_id'] ) ) {
			$post_id = (int) $post['page_id'];
		}

		if ( $post_id && ! Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return array();
		}

		return $post;
	}

	/**
	 * @param bool $visible
	 * @param int  $product_id
	 * @return bool
	 */
	public function filter_product_visible( $visible, $product_id ) {
		if ( ! $visible ) {
			return false;
		}

		return Soleman_PRV_Visibility::can_current_user_view_post( (int) $product_id );
	}

	/**
	 * @param WP_REST_Response $response
	 * @param mixed            $object
	 * @param WP_REST_Request  $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function filter_wc_rest_product( $response, $object, $request ) {
		$product_id = 0;

		if ( is_object( $object ) && method_exists( $object, 'get_id' ) ) {
			$product_id = (int) $object->get_id();
		}

		if ( ! $product_id || $this->can_expose_post( $product_id, $request ) ) {
			return $response;
		}

		return new WP_Error(
			'soleman_prv_rest_forbidden',
			__( '無權限閱覽', 'soleman-post-role-view' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function filter_wc_rest_product_query( $args ) {
		if ( Soleman_PRV_Visibility::current_user_bypasses() ) {
			return $args;
		}

		if ( ! in_array( 'product', Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return $args;
		}

		return Soleman_PRV_Visibility::merge_tax_query_into_args( $args );
	}

	/**
	 * @param bool   $is_private
	 * @param string $model_name
	 * @param mixed  $data
	 * @return bool
	 */
	public function filter_graphql_private( $is_private, $model_name, $data ) {
		if ( $is_private ) {
			return true;
		}

		if ( $data instanceof WP_Post && ! Soleman_PRV_Visibility::can_current_user_view_post( $data->ID ) ) {
			return true;
		}

		return $is_private;
	}

	/**
	 * @param string|WP_Error $term
	 * @param string          $taxonomy
	 * @return string|WP_Error
	 */
	public function block_unauthorized_term_insert( $term, $taxonomy ) {
		if ( SOLEMAN_PRV_TAXONOMY !== $taxonomy || $this->syncing_terms ) {
			return $term;
		}

		return new WP_Error(
			'soleman_prv_cannot_create_term',
			__( '不可自行新增可見角色。', 'soleman-post-role-view' )
		);
	}

	/**
	 * @param int $post_id
	 */
	public function store_previous_roles( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 || ! in_array( get_post_type( $post_id ), Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return;
		}

		$terms = wp_get_object_terms( $post_id, SOLEMAN_PRV_TAXONOMY, array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		$this->previous_role_slugs[ $post_id ] = array_values( array_map( 'sanitize_key', $terms ) );
	}

	/**
	 * @param int $post_id
	 */
	public function whitelist_assigned_roles( $post_id ) {
		$this->sanitize_post_role_terms( (int) $post_id );
	}

	/**
	 * @param int    $object_id
	 * @param array  $terms
	 * @param array  $tt_ids
	 * @param string $taxonomy
	 */
	public function whitelist_assigned_roles_on_set( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( SOLEMAN_PRV_TAXONOMY !== $taxonomy ) {
			return;
		}

		$this->sanitize_post_role_terms( (int) $object_id );
	}

	/**
	 * @param int $post_id
	 */
	private function sanitize_post_role_terms( $post_id ) {
		if ( $this->sanitizing_terms ) {
			return;
		}

		if ( $post_id <= 0 || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! in_array( get_post_type( $post_id ), Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return;
		}

		$current = wp_get_object_terms( $post_id, SOLEMAN_PRV_TAXONOMY, array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $current ) ) {
			return;
		}

		$current     = array_map( 'sanitize_key', $current );
		$allowed     = Soleman_PRV_Visibility::get_allowed_role_slugs();
		$selectable  = Soleman_PRV_Settings::get_selectable_roles();
		$previous    = isset( $this->previous_role_slugs[ $post_id ] ) ? $this->previous_role_slugs[ $post_id ] : array();
		$locked      = array_values( array_intersect( $previous, array_diff( $allowed, $selectable ) ) );
		$submitted   = array_values( array_intersect( $current, $selectable, $allowed ) );
		$clean       = array_values( array_unique( array_merge( $locked, $submitted ) ) );

		$sorted_current = $current;
		sort( $sorted_current );
		$sorted_clean = $clean;
		sort( $sorted_clean );

		if ( $sorted_current === $sorted_clean ) {
			return;
		}

		$this->sanitizing_terms = true;
		wp_set_object_terms( $post_id, $clean, SOLEMAN_PRV_TAXONOMY );
		$this->sanitizing_terms = false;
	}

	/**
	 * @param int                  $post_id
	 * @param WP_REST_Request|null $request
	 * @return bool
	 */
	private function can_expose_post( $post_id, $request = null ) {
		if ( Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return true;
		}

		if ( ! $this->is_rest_edit_request( $request ) ) {
			return false;
		}

		return is_user_logged_in() && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * @param WP_REST_Request|null $request
	 * @return bool
	 */
	private function is_rest_edit_request( $request = null ) {
		$context = '';

		if ( $request instanceof WP_REST_Request ) {
			$context = (string) $request->get_param( 'context' );
		} elseif ( isset( $_REQUEST['context'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$context = sanitize_text_field( wp_unslash( $_REQUEST['context'] ) );
		}

		return 'edit' === $context;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return bool
	 */
	private function user_can_edit_others_for_args( $args ) {
		$post_type = isset( $args['post_type'] ) ? $args['post_type'] : 'post';

		if ( empty( $post_type ) || 'any' === $post_type || ( is_array( $post_type ) && count( $post_type ) !== 1 ) ) {
			return false;
		}

		if ( is_array( $post_type ) ) {
			$post_type = reset( $post_type );
		}

		$object = get_post_type_object( $post_type );

		return $object && ! empty( $object->cap->edit_others_posts ) && current_user_can( $object->cap->edit_others_posts );
	}

	/**
	 * @param WP_REST_Response $response
	 * @return WP_REST_Response
	 */
	private function empty_rest_post_response( $response ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) ) {
			return $response;
		}

		foreach ( array( 'content', 'excerpt', 'title', 'guid' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_array( $data[ $field ] ) ) {
				if ( isset( $data[ $field ]['rendered'] ) ) {
					$data[ $field ]['rendered'] = '';
				}
				if ( isset( $data[ $field ]['raw'] ) ) {
					$data[ $field ]['raw'] = '';
				}
			} elseif ( isset( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
				$data[ $field ] = '';
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * @return bool
	 */
	private function should_skip_output_guard() {
		if ( Soleman_PRV_Visibility::current_user_bypasses() ) {
			return true;
		}

		if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return true;
		}

		return false;
	}
}
