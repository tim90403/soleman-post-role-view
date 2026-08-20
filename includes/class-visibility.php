<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Visibility {

	/**
	 * 目前使用者可匹配的角色 term slug。
	 *
	 * @return string[]
	 */
	public static function get_current_user_term_slugs() {
		if ( ! is_user_logged_in() ) {
			return array( SOLEMAN_PRV_GUEST_SLUG );
		}

		$user = wp_get_current_user();

		return array_values( array_filter( (array) $user->roles ) );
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

		$post_type = get_post_type( $post_id );

		if ( ! $post_type || ! in_array( $post_type, Soleman_PRV_Settings::get_enabled_post_types(), true ) ) {
			return true;
		}

		$terms = wp_get_object_terms( $post_id, SOLEMAN_PRV_TAXONOMY, array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return true;
		}

		$allowed = self::get_current_user_term_slugs();

		return (bool) array_intersect( $terms, $allowed );
	}

	/**
	 * 查詢用的 tax_query：未指定角色（沒有 term）= 所有人可見。
	 *
	 * @return array<string, mixed>
	 */
	public static function get_visibility_tax_query() {
		return array(
			'relation' => 'OR',
			array(
				'taxonomy' => SOLEMAN_PRV_TAXONOMY,
				'operator' => 'NOT EXISTS',
			),
			array(
				'taxonomy' => SOLEMAN_PRV_TAXONOMY,
				'field'    => 'slug',
				'terms'    => self::get_current_user_term_slugs(),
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
}
