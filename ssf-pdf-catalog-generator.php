<?php
/**
 * Plugin Name: SSF PDF Catalog Generator
 * Description: Branded product PDF datasheets, reviewed manual language editions and optional approved downloads. Works with standalone records and WooCommerce.
 * Version: 1.0.4
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: Smart Solutions Framework
 * Author URI: https://ssfllc.com/
 * Plugin URI: https://ssfllc.com/ssf-pdf-catalog-generator/
 * License: GPL-2.0-or-later
 * Text Domain: ssf-pdf-catalog-generator
 */
defined( 'ABSPATH' ) || exit;
register_activation_hook(
	__FILE__,
	static function () {
		if ( ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'gd' ) ) {
			wp_die( esc_html__( 'SSF PDF Catalog requires the PHP mbstring and GD extensions. Ask your host to enable them, then activate again.', 'ssf-pdf-catalog-generator' ) );
		}
	}
);
define( 'SSFPC_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSFPC_URL', plugin_dir_url( __FILE__ ) );
define( 'SSFPC_VERSION', '1.0.4' );
require_once SSFPC_DIR . 'includes/Core.php';
require_once SSFPC_DIR . 'includes/Pdf.php';
require_once SSFPC_DIR . 'includes/Admin.php';
add_action( 'plugins_loaded', array( 'SSFPC\\Core', 'boot' ) );

// Optional administrator information; no front-end output or remote requests.
if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-ssf-upgrade-info.php';
	\SSFPCUP_Upgrade_Info::boot( __FILE__ );
}
