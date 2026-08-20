<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Walker_Category_Checklist' ) ) {
	require_once ABSPATH . 'wp-admin/includes/template.php';
}

class Soleman_PRV_Checklist_Walker extends Walker_Category_Checklist {

	/**
	 * Quick Edit / Bulk Edit 只列出設定中允許勾選的角色。
	 *
	 * @param string   $output
	 * @param WP_Term  $data_object
	 * @param int      $depth
	 * @param array    $args
	 * @param int      $current_object_id
	 */
	public function start_el( &$output, $data_object, $depth = 0, $args = array(), $current_object_id = 0 ) {
		$selectable = Soleman_PRV_Settings::get_selectable_roles();

		if ( ! in_array( $data_object->slug, $selectable, true ) ) {
			return;
		}

		parent::start_el( $output, $data_object, $depth, $args, $current_object_id );
	}
}
