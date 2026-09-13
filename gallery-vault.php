<?php
/**
 * Plugin Name:  Gallery Vault
 * Plugin URI:   https://github.com/rexdevai/gallery-vault-public
 * Description:  Upload image galleries with masked shareable links, individual/bulk ZIP downloads, and full admin management.
 * Version:      2.7.1
 * Author:       Luis Cardenas
 * License:      GPL v2 or later
 * Text Domain:  gallery-vault
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GV_VERSION',       '2.7.1' );
define( 'GV_PLUGIN_DIR',    plugin_dir_path( __FILE__ ) );
define( 'GV_PLUGIN_URL',    plugin_dir_url( __FILE__ ) );
define( 'GV_UPLOAD_SUBDIR', 'gallery' ); // inside wp-content/uploads/

require_once GV_PLUGIN_DIR . 'includes/class-gv-settings.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-chunked-upload.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-database.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-uploader.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-admin.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-frontend.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-download.php';
require_once GV_PLUGIN_DIR . 'includes/class-gv-shortcode.php';

register_activation_hook( __FILE__,   array( 'GV_Database', 'install' ) );
register_deactivation_hook( __FILE__, array( 'GV_Database', 'deactivate' ) );

add_action( 'plugins_loaded', 'gallery_vault_init' );

function gallery_vault_init() {
	new GV_Admin();
	new GV_Frontend();
	new GV_Download();
	new GV_Uploader();
	new GV_Shortcode();
}
