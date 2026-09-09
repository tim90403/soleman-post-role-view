<?php
/**
 * Plugin Name: Soleman Post Role View
 * Description: 依使用者角色控制文章在前台的可見性，支援自訂文章類型、Elementor Loop，以及快速編輯／批次編輯。
 * Version:     1.1.2
 * Author:      Soleman
 * Text Domain: soleman-post-role-view
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SOLEMAN_PRV_VERSION', '1.1.2' );
define( 'SOLEMAN_PRV_FILE', __FILE__ );
define( 'SOLEMAN_PRV_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOLEMAN_PRV_URL', plugin_dir_url( __FILE__ ) );
define( 'SOLEMAN_PRV_TAXONOMY', 'sprv_visible_role' );
define( 'SOLEMAN_PRV_GUEST_SLUG', 'sprv-guest' );

require_once SOLEMAN_PRV_DIR . 'includes/class-visibility.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-settings.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-security.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-taxonomy.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-query-filter.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-frontend.php';
require_once SOLEMAN_PRV_DIR . 'includes/class-plugin.php';

Soleman_PRV_Plugin::instance();

register_activation_hook(
	SOLEMAN_PRV_FILE,
	static function () {
		delete_option( 'soleman_prv_roles_hash' );
	}
);
