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
		add_filter( 'wp_robots', array( $this, 'maybe_noindex' ) );
		add_filter( 'pre_get_document_title', array( $this, 'maybe_restrict_document_title' ), 999 );
		add_filter( 'wpseo_title', array( $this, 'maybe_restrict_document_title' ), 999 );
		add_filter( 'wpseo_metadesc', array( $this, 'maybe_empty_seo_field' ), 999 );
		add_filter( 'wpseo_json_ld_output', array( $this, 'maybe_disable_schema' ), 999 );
		add_filter( 'wpseo_opengraph_url', array( $this, 'maybe_empty_seo_field' ), 999 );
		add_filter( 'rank_math/frontend/title', array( $this, 'maybe_restrict_document_title' ), 999 );
		add_filter( 'rank_math/frontend/description', array( $this, 'maybe_empty_seo_field' ), 999 );
		add_filter( 'rank_math/json_ld', array( $this, 'maybe_disable_rankmath_schema' ), 999 );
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
		$this->send_restricted_headers();

		add_filter( 'elementor/frontend/the_content', array( $this, 'replace_content' ), 9999 );
		add_filter( 'the_content', array( $this, 'replace_content' ), 9999 );
		add_filter(
			'elementor/frontend/builder_content_data',
			static function () {
				return array();
			},
			9999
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

	/**
	 * @param array<string, bool|string> $robots
	 * @return array<string, bool|string>
	 */
	public function maybe_noindex( $robots ) {
		if ( ! $this->is_restricted ) {
			return $robots;
		}

		$robots['noindex']   = true;
		$robots['nofollow']  = true;
		$robots['noarchive'] = true;

		return $robots;
	}

	/**
	 * @param string $title
	 * @return string
	 */
	public function maybe_restrict_document_title( $title ) {
		if ( ! $this->is_restricted ) {
			return $title;
		}

		return __( '無權限閱覽', 'soleman-post-role-view' );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	public function maybe_empty_seo_field( $value ) {
		if ( ! $this->is_restricted ) {
			return $value;
		}

		return '';
	}

	/**
	 * @param mixed $output
	 * @return mixed
	 */
	public function maybe_disable_schema( $output ) {
		if ( ! $this->is_restricted ) {
			return $output;
		}

		return false;
	}

	/**
	 * @param mixed $data
	 * @return mixed
	 */
	public function maybe_disable_rankmath_schema( $data ) {
		if ( ! $this->is_restricted ) {
			return $data;
		}

		return array();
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

	private function send_restricted_headers() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true );
		}

		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true );
		}

		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
			header( 'Pragma: no-cache', true );
		}
	}
}
