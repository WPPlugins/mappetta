<?php
/**
 * Plugin Name:       Mappetta – Places Map for OpenStreetMap
 * Plugin URI:        https://wordpress.org/plugins/mappetta/
 * Description:       A map of your places on OpenStreetMap with Leaflet: no API key and no Google billing account. Find coordinates from an address, drag the pin to fix them, import from CSV, and show everything with clustering, search and region filters — as a block or a shortcode.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Andres Hunger
 * Author URI:        https://www.andreshunger.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mappetta
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAPPETTA_VERSION', '1.0.0' );
define( 'MAPPETTA_FILE', __FILE__ );
define( 'MAPPETTA_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAPPETTA_URL', plugin_dir_url( __FILE__ ) );

/** The post type that stores the places. */
define( 'MAPPETTA_POST_TYPE', 'mappetta_place' );

/** Bundled library versions, used as asset versions. */
define( 'MAPPETTA_LEAFLET_VERSION', '1.9.4' );
define( 'MAPPETTA_CLUSTER_VERSION', '1.5.3' );

require_once MAPPETTA_DIR . 'includes/post-type.php';
require_once MAPPETTA_DIR . 'includes/data.php';
require_once MAPPETTA_DIR . 'includes/settings.php';
require_once MAPPETTA_DIR . 'includes/map.php';
require_once MAPPETTA_DIR . 'includes/block.php';

if ( is_admin() ) {
	require_once MAPPETTA_DIR . 'includes/admin.php';
	require_once MAPPETTA_DIR . 'includes/import.php';
}

/**
 * Activation: the post type has no public URLs, but flushing keeps things
 * tidy if another plugin changed the rules while we were inactive.
 */
function mappetta_activate() {
	mappetta_register_post_type();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'mappetta_activate' );

/**
 * Deactivation: drop the cached list so a later reactivation rebuilds it.
 */
function mappetta_deactivate() {
	mappetta_flush_cache();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'mappetta_deactivate' );
