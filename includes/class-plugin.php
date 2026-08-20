<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Soleman_PRV_Plugin {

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
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );

		Soleman_PRV_Security::instance();
		Soleman_PRV_Taxonomy::instance();
		Soleman_PRV_Settings::instance();
		Soleman_PRV_Query_Filter::instance();
		Soleman_PRV_Frontend::instance();
	}

	public function load_textdomain() {
		load_plugin_textdomain(
			'soleman-post-role-view',
			false,
			dirname( plugin_basename( SOLEMAN_PRV_FILE ) ) . '/languages'
		);
	}
}
