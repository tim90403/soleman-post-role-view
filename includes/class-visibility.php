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
	 * 查詢用的 tax_query：未指定角色（沒有 term）= 所有人可見。
	 *
	 * @return array<string, mixed>
	 */
	public static function get_visibility_tax_query() {
		$terms = self::get_current_user_term_slugs();

		if ( empty( $terms ) ) {
			$terms = array( 'sprv-no-matching-role' );
		}

		return array(
			'relation' => 'OR',
			array(
				'taxonomy' => SOLEMAN_PRV_TAXONOMY,
				'operator' => 'NOT EXISTS',
			),
			array(
				'taxonomy' => SOLEMAN_PRV_TAXONOMY,
				'field'    => 'slug',
				'terms'    => $terms,
			),
		);
	}

	/**
	 * 把可見性條件併入既有 tax_query。
	 *
	 * @param array<string, mixed> $query_args
	 * @return array<string, mixed>
	 */
	public static function merge_tax_query_into_args( $query_args ) {
		$visibility = self::get_visibility_tax_query();

		if ( empty( $query_args['tax_query'] ) || ! is_array( $query_args['tax_query'] ) ) {
			$query_args['tax_query'] = $visibility;
		} else {
			$query_args['tax_query'] = array(
				'relation' => 'AND',
				$query_args['tax_query'],
				$visibility,
			);
		}

		$query_args['sprv_filtered'] = true;

		return $query_args;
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
