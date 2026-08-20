<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Frontend {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var bool
	 */
	private $is_restricted = false;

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
		add_action( 'template_redirect', array( $this, 'maybe_restrict_singular' ) );
		add_filter( 'template_include', array( $this, 'maybe_use_restricted_template' ), 999 );
		add_filter( 'comments_open', array( $this, 'maybe_close_comments' ), 99, 2 );
		add_filter( 'pings_open', array( $this, 'maybe_close_comments' ), 99, 2 );
		add_filter( 'comments_array', array( $this, 'maybe_hide_comments' ), 99, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	public function maybe_restrict_singular() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post = get_queried_object();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( Soleman_PRV_Visibility::can_current_user_view_post( $post->ID ) ) {
			return;
		}

		$this->is_restricted = true;

		add_filter( 'elementor/frontend/the_content', array( $this, 'replace_content' ), 1 );
		add_filter( 'the_content', array( $this, 'replace_content' ), 1 );
		add_filter(
			'elementor/frontend/builder_content_data',
			static function () {
				return array();
			},
			1
		);
	}

	/**
	 * @param string $template
	 * @return string
	 */
	public function maybe_use_restricted_template( $template ) {
		if ( ! $this->is_restricted ) {
			return $template;
		}

		$restricted = SOLEMAN_PRV_DIR . 'templates/restricted.php';

		if ( file_exists( $restricted ) ) {
			return $restricted;
		}

		return $template;
	}

	/**
	 * @param string $content
	 * @return string
	 */
	public function replace_content( $content ) {
		if ( ! $this->is_restricted ) {
			return $content;
		}

		return '<div class="soleman-prv-restricted">' . esc_html__( '無權限閱覽', 'soleman-post-role-view' ) . '</div>';
	}

	/**
	 * @param bool $open
	 * @param int  $post_id
	 * @return bool
	 */
	public function maybe_close_comments( $open, $post_id ) {
		if ( ! Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return false;
		}

		return $open;
	}

	/**
	 * @param WP_Comment[] $comments
	 * @param int          $post_id
	 * @return WP_Comment[]
	 */
	public function maybe_hide_comments( $comments, $post_id ) {
		if ( ! Soleman_PRV_Visibility::can_current_user_view_post( $post_id ) ) {
			return array();
		}

		return $comments;
	}

	public function enqueue_frontend_assets() {
		if ( ! $this->is_restricted ) {
			return;
		}

		wp_enqueue_style(
			'soleman-prv-frontend',
			SOLEMAN_PRV_URL . 'assets/css/frontend.css',
			array(),
			SOLEMAN_PRV_VERSION
		);
	}
}
