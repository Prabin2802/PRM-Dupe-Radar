<?php
/**
 * Plugin Name:       PRM Dupe Radar
 * Description:       PRM Dupe Radar finds and reviews duplicate posts across all custom post types with a detailed admin interface.
 * Version:           1.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            PRABIN M
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       prm-dupe-radar
 *
 * @package prabinm\prmduperadar
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PRMDURA_VERSION', '1.1' );
define( 'PRMDURA_PLUGIN_FILE', __FILE__ );
define( 'PRMDURA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRMDURA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PRMDURA_PLUGIN_DIR . 'includes/class-dupe-radar.php';
require_once PRMDURA_PLUGIN_DIR . 'includes/class-admin.php';
require_once PRMDURA_PLUGIN_DIR . 'includes/class-ajax.php';

/**
 * Bootstrap the plugin.
 */
function prmdura_bootstrap(): void {
	$finder = new \prabinm\prmduperadar\PRMDURA_Dupe_Radar();
	new \prabinm\prmduperadar\PRMDURA_Admin( $finder );
	new \prabinm\prmduperadar\PRMDURA_Ajax( $finder );
}
add_action( 'plugins_loaded', 'prmdura_bootstrap' );
