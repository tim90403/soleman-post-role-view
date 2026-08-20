<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Query_Filter {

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
		add_action( 'pre_get_posts', array( $this, 'filter_query' ), 99 );
		add_filter( 'the_posts', array( $this, 'filter_the_posts' ), 99, 2 );
		add_filter( 'get_pages', array( $this, 'filter_get_pages' ), 99 );

		add_filter( 'elementor/query/query_args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'elementor/query/fallback_query_args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'elementor/query/get_query_args/current_query', array( $this, 'filter_query_args' ), 99 );

		add_filter( 'woocommerce_product_query_tax_query', array( $this, 'filter_wc_tax_query' ), 99 );
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'woocommerce_related_products_args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'woocommerce_output_related_products_args', array( $this, 'filter_query_args' ), 99 );

		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products/query-args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products/final-query-args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products-grid/query-args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products-grid/final-query-args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products-list/query-args', array( $this, 'filter_query_args' ), 99 );
		add_filter( 'jet-woo-builder/shortcodes/jet-woo-products-list/final-query-args', array( $this, 'filter_query_args' ), 99 );
	}

	/**
	 * @param WP_Query $query
	 */
	public function filter_query( $query ) {
		if ( ! $query instanceof WP_Query ) {
			return;
		}

		if ( $this->should_skip() ) {
			return;
		}

		if ( ! empty( $query->soleman_prv_applied ) ) {
			return;
		}

		if ( $query->get( 'soleman_prv_per_post' ) ) {
			$query->soleman_prv_per_post = true;
			$query->soleman_prv_applied  = true;
			return;
		}

		if ( $this->is_unfiltered_singular_main_query( $query ) ) {
			return;
		}

		if ( ! $this->query_targets_enabled_post_types( $query ) ) {
			return;
		}

		$merged = Soleman_PRV_Visibility::merge_tax_query_into_args( $query->query_vars );
		$query->set( 'tax_query', $merged['tax_query'] );
		$query->soleman_prv_applied = true;
	}

	/**
	 * 防止 suppress_filters 或其他外掛覆寫 tax_query 時漏網。
	 * 單一文章主查詢不在此移除，改由前台範本顯示訊息。
	 *
	 * @param WP_Post[] $posts
	 * @param WP_Query  $query
	 * @return WP_Post[]
	 */
	public function filter_the_posts( $posts, $query ) {
		if ( $this->should_skip() || ! is_array( $posts ) ) {
			return $posts;
		}

		if ( $query instanceof WP_Query && ( ! empty( $query->soleman_prv_per_post ) || $query->get( 'soleman_prv_per_post' ) ) ) {
			return $this->filter_posts_for_editor_or_view( $posts );
		}

		if ( $query instanceof WP_Query && ( ! empty( $query->soleman_prv_applied ) || $this->is_unfiltered_singular_main_query( $query ) ) ) {
			return $posts;
		}

		$filtered = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				$filtered[] = $post;
				continue;
			}

			if ( Soleman_PRV_Visibility::can_current_user_view_post( $post->ID ) ) {
				$filtered[] = $post;
			}
		}

		return $filtered;
	}

	/**
	 * @param WP_Post[] $pages
	 * @return WP_Post[]
	 */
	public function filter_get_pages( $pages ) {
		if ( $this->should_skip() || ! is_array( $pages ) ) {
			return $pages;
		}

		return array_values(
			array_filter(
				$pages,
				static function ( $page ) {
					return $page instanceof WP_Post && Soleman_PRV_Visibility::can_current_user_view_post( $page->ID );
				}
			)
		);
	}

	/**
	 * @param array<string, mixed> $query_args
	 * @return array<string, mixed>
	 */
	public function filter_query_args( $query_args ) {
		if ( $this->should_skip() || ! is_array( $query_args ) ) {
			return $query_args;
		}

		if ( ! empty( $query_args['sprv_filtered'] ) || ! empty( $query_args['soleman_prv_per_post'] ) ) {
			return $query_args;
		}

		if ( ! $this->args_target_enabled_post_types( $query_args ) ) {
			return $query_args;
		}

		return Soleman_PRV_Visibility::merge_tax_query_into_args( $query_args );
	}

	/**
	 * @param array<int|string, mixed> $tax_query
	 * @return array<int|string, mixed>
	 */
	public function filter_wc_tax_query( $tax_query ) {
		if ( $this->should_skip() ) {
			return $tax_query;
		}

		if ( ! in_array( 'product', Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return $tax_query;
		}

		$visibility = Soleman_PRV_Visibility::get_visibility_tax_query();

		if ( empty( $tax_query ) || ! is_array( $tax_query ) ) {
			return $visibility;
		}

		return array(
			'relation' => 'AND',
			$tax_query,
			$visibility,
		);
	}

	/**
	 * @return bool
	 */
	private function should_skip() {
		if ( Soleman_PRV_Visibility::current_user_bypasses() ) {
			return true;
		}

		if ( is_admin() && ! wp_doing_ajax() && ! $this->is_rest_request() ) {
			return true;
		}

		return false;
	}

	/**
	 * 直接開啟單篇文章時不要從主查詢拿掉，否則會變成 404。
	 *
	 * @param WP_Query $query
	 * @return bool
	 */
	private function is_unfiltered_singular_main_query( $query ) {
		return $query->is_main_query() && $query->is_singular();
	}

	/**
	 * @param WP_Query $query
	 * @return bool
	 */
	private function query_targets_enabled_post_types( $query ) {
		$post_type = $query->get( 'post_type' );

		if ( $query->is_attachment ) {
			return false;
		}

		return $this->post_types_need_filter( $post_type );
	}

	/**
	 * @param array<string, mixed> $query_args
	 * @return bool
	 */
	private function args_target_enabled_post_types( $query_args ) {
		$post_type = isset( $query_args['post_type'] ) ? $query_args['post_type'] : '';

		return $this->post_types_need_filter( $post_type );
	}

	/**
	 * @param string|string[] $post_type
	 * @return bool
	 */
	private function post_types_need_filter( $post_type ) {
		$enabled = Soleman_PRV_Settings::get_enabled_post_types();

		if ( empty( $enabled ) ) {
			return false;
		}

		if ( empty( $post_type ) ) {
			return in_array( 'post', $enabled, true );
		}

		if ( 'any' === $post_type || ( is_array( $post_type ) && in_array( 'any', $post_type, true ) ) ) {
			return true;
		}

		$post_type = (array) $post_type;

		return (bool) array_intersect( $post_type, $enabled );
	}

	/**
	 * @return bool
	 */
	private function is_rest_request() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Gutenberg 編輯清單：保留「前台可看」或「有編輯權限」的內容。
	 *
	 * @param WP_Post[] $posts
	 * @return WP_Post[]
	 */
	private function filter_posts_for_editor_or_view( $posts ) {
		$filtered = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				$filtered[] = $post;
				continue;
			}

			if ( Soleman_PRV_Visibility::can_current_user_view_post( $post->ID ) || current_user_can( 'edit_post', $post->ID ) ) {
				$filtered[] = $post;
			}
		}

		return $filtered;
	}
}
