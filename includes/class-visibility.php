<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Visibility {

	const CACHE_GROUP          = 'soleman_prv';
	const CACHE_VERSION_OPTION = 'soleman_prv_cache_version';
	const CACHE_TTL            = 43200;

	/**
	 * @var int[]|null
	 */
	private static $hidden_post_ids = null;

	/**
	 * 允許指派的角色 slug（網站角色 + 訪客）。
	 *
	 * @return string[]
	 */
	public static function get_allowed_role_slugs() {
		$slugs = array_map( 'sanitize_key', array_keys( wp_roles()->get_names() ) );
		$slugs[] = SOLEMAN_PRV_GUEST_SLUG;

		return array_values( array_unique( array_filter( $slugs ) ) );
	}

	/**
	 * 目前使用者可匹配的角色 term slug。
	 *
	 * @return string[]
	 */
	public static function get_current_user_term_slugs() {
		if ( ! is_user_logged_in() ) {
			return array( SOLEMAN_PRV_GUEST_SLUG );
		}

		$user  = wp_get_current_user();
		$slugs = array_map( 'sanitize_key', (array) $user->roles );

		return array_values( array_filter( $slugs ) );
	}

	/**
	 * 管理員在前台永遠可看。
	 *
	 * @return bool
	 */
	public static function current_user_bypasses() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( is_multisite() && is_super_admin() ) {
			return true;
		}

		$user = wp_get_current_user();

		return in_array( 'administrator', (array) $user->roles, true );
	}

	/**
	 * @param int $post_id
	 * @return bool
	 */
	public static function can_current_user_view_post( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return true;
		}

		if ( self::current_user_bypasses() ) {
			return true;
		}

		if ( self::is_authenticated_preview( $post_id ) ) {
			return true;
		}

		$post_type = get_post_type( $post_id );

		if ( 'attachment' === $post_type ) {
			$parent_id = (int) wp_get_post_parent_id( $post_id );

			return $parent_id > 0 ? self::can_current_user_view_post( $parent_id ) : true;
		}

		if ( ! $post_type || ! in_array( $post_type, Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return true;
		}

		$terms = wp_get_object_terms( $post_id, SOLEMAN_PRV_TAXONOMY, array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return true;
		}

		$terms   = array_map( 'sanitize_key', $terms );
		$allowed = self::get_current_user_term_slugs();

		return (bool) array_intersect( $terms, $allowed );
	}

	/**
	 * 目前使用者看不到的文章 ID（有指定角色、且未包含其角色）。
	 * 第一次查出後寫入記憶體、物件快取與 transient，之後同角色的查詢直接重用。
	 *
	 * @return int[]
	 */
	public static function get_hidden_post_ids() {
		if ( is_array( self::$hidden_post_ids ) ) {
			return self::$hidden_post_ids;
		}

		$slugs     = self::get_current_user_term_slugs();
		$cache_key = self::hidden_post_ids_cache_key( $slugs );

		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			self::$hidden_post_ids = $cached;
			return self::$hidden_post_ids;
		}

		$cached = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			self::$hidden_post_ids = $cached;
			wp_cache_set( $cache_key, $cached, self::CACHE_GROUP, self::CACHE_TTL );
			return self::$hidden_post_ids;
		}

		self::$hidden_post_ids = self::query_hidden_post_ids( $slugs );
		wp_cache_set( $cache_key, self::$hidden_post_ids, self::CACHE_GROUP, self::CACHE_TTL );
		set_transient( $cache_key, self::$hidden_post_ids, self::CACHE_TTL );

		return self::$hidden_post_ids;
	}

	public static function flush_hidden_post_ids_cache() {
		self::$hidden_post_ids = null;
		update_option( self::CACHE_VERSION_OPTION, (string) microtime( true ), true );
	}

	/**
	 * @param string[] $slugs
	 * @return string
	 */
	private static function hidden_post_ids_cache_key( $slugs ) {
		$version = (string) get_option( self::CACHE_VERSION_OPTION, '0' );

		return 'soleman_prv_h_' . md5( $version . '|' . implode( ',', $slugs ) );
	}

	/**
	 * @param string[] $slugs
	 * @return int[]
	 */
	private static function query_hidden_post_ids( $slugs ) {
		global $wpdb;

		$taxonomy = SOLEMAN_PRV_TAXONOMY;

		if ( empty( $slugs ) ) {
			$sql = $wpdb->prepare(
				"SELECT DISTINCT sprv_tr.object_id
				FROM {$wpdb->term_relationships} AS sprv_tr
				INNER JOIN {$wpdb->term_taxonomy} AS sprv_tt
					ON sprv_tr.term_taxonomy_id = sprv_tt.term_taxonomy_id
				WHERE sprv_tt.taxonomy = %s",
				$taxonomy
			);
		} else {
			$placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
			$params       = array_merge( array( $taxonomy ), array_values( $slugs ), array( $taxonomy ) );
			$sql          = $wpdb->prepare(
				"SELECT DISTINCT sprv_restricted.object_id
				FROM {$wpdb->term_relationships} AS sprv_restricted
				INNER JOIN {$wpdb->term_taxonomy} AS sprv_restricted_tt
					ON sprv_restricted.term_taxonomy_id = sprv_restricted_tt.term_taxonomy_id
				LEFT JOIN (
					SELECT DISTINCT sprv_allowed.object_id
					FROM {$wpdb->term_relationships} AS sprv_allowed
					INNER JOIN {$wpdb->term_taxonomy} AS sprv_allowed_tt
						ON sprv_allowed.term_taxonomy_id = sprv_allowed_tt.term_taxonomy_id
					INNER JOIN {$wpdb->terms} AS sprv_allowed_t
						ON sprv_allowed_tt.term_id = sprv_allowed_t.term_id
					WHERE sprv_allowed_tt.taxonomy = %s
						AND sprv_allowed_t.slug IN ({$placeholders})
				) AS sprv_ok
					ON sprv_ok.object_id = sprv_restricted.object_id
				WHERE sprv_restricted_tt.taxonomy = %s
					AND sprv_ok.object_id IS NULL",
				...$params
			);
		}

		$ids = $wpdb->get_col( $sql );

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	/**
	 * 帶有效預覽 nonce，或 WP 已判定為預覽且使用者可編輯該篇。
	 *
	 * @param int $post_id
	 * @return bool
	 */
	private static function is_authenticated_preview( $post_id ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		$preview_id = isset( $_GET['preview_id'] ) ? (int) $_GET['preview_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $preview_id === (int) $post_id && ! empty( $_GET['preview_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = sanitize_text_field( wp_unslash( $_GET['preview_nonce'] ) );

			if ( wp_verify_nonce( $nonce, 'post_preview_' . $post_id ) ) {
				return true;
			}
		}

		return function_exists( 'is_preview' ) && is_preview() && (int) get_queried_object_id() === (int) $post_id;
	}
}
