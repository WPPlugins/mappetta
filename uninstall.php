<?php
/**
 * Uninstall: removes the settings and the caches.
 *
 * The places themselves are NOT deleted: they are your content, and you may
 * want them back if you reinstall. Delete them from Mappetta → All places before
 * uninstalling if you want them gone.
 *
 * @package Mappetta
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mappetta_settings' );
delete_transient( 'mappetta_places' );
delete_transient( 'mappetta_geo_lock' );

global $wpdb;

// Cached geocoding results: mappetta_geo_<md5>. They expire by themselves in a month,
// but there is no reason to leave them behind.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_mappetta_geo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mappetta_geo_' ) . '%'
	)
);
