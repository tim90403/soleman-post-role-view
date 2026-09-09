<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Visibility {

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
	 * 查詢用 SQL：未指定角色 = 所有人可見；有指定則需符合目前使用者角色。
	 * 不使用 tax_query。WP 將 NOT EXISTS 與 IN 用 OR 組合時會 INNER JOIN
	 * term_relationships，Elementor Loop 等查詢常因此得到空結果。
	 *
	 * @return string
	 */
	public static function get_visibility_where_sql() {
		global $wpdb;

		$taxonomy = SOLEMAN_PRV_TAXONOMY;
		$posts_id = $wpdb->posts . '.ID';

		$unrestricted = $wpdb->prepare(
			"NOT EXISTS (
				SELECT 1
				FROM {$wpdb->term_relationships} AS sprv_tr
				INNER JOIN {$wpdb->term_taxonomy} AS sprv_tt
					ON sprv_tr.term_taxonomy_id = sprv_tt.term_taxonomy_id
				WHERE sprv_tr.object_id = {$posts_id}
					AND sprv_tt.taxonomy = %s
			)",
			$taxonomy
		);

		$slugs = self::get_current_user_term_slugs();

		if ( empty( $slugs ) ) {
			return " AND ( {$unrestricted} ) ";
		}

		$placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
		$params       = array_merge( array( $taxonomy ), array_values( $slugs ) );

		$role_match = $wpdb->prepare(
			"EXISTS (
				SELECT 1
				FROM {$wpdb->term_relationships} AS sprv_tr
				INNER JOIN {$wpdb->term_taxonomy} AS sprv_tt
					ON sprv_tr.term_taxonomy_id = sprv_tt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} AS sprv_t
					ON sprv_tt.term_id = sprv_t.term_id
				WHERE sprv_tr.object_id = {$posts_id}
					AND sprv_tt.taxonomy = %s
					AND sprv_t.slug IN ({$placeholders})
			)",
			...$params
		);

		return " AND ( {$unrestricted} OR {$role_match} ) ";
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
