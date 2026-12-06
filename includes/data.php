<?php
/**
 * The data that goes on the map.
 *
 * The list is read from the database once and cached: a few hundred places are
 * cheap for MySQL but pointless to rebuild on every page view. The cache is
 * dropped whenever a place is saved, trashed, restored, deleted or imported.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Transient holding the list served to the map. */
define( 'MAPPETTA_CACHE_KEY', 'mappetta_places' );

/**
 * All published places that have coordinates, ready for the map.
 *
 * Keys are kept short on purpose: the list is printed into the page.
 * n = name, u = link, d = address, c = city, r = region, s = country, a = lat, o = lng.
 *
 * @return array<int, array<string, mixed>>
 */
function mappetta_get_places() {
	$cached = get_transient( MAPPETTA_CACHE_KEY );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$query = new WP_Query(
		array(
			'post_type'              => MAPPETTA_POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => true,
		)
	);

	$places = array();

	foreach ( $query->posts as $post ) {
		$lat = mappetta_get_field( $post->ID, 'lat' );
		$lng = mappetta_get_field( $post->ID, 'lng' );

		// Without coordinates a place cannot be drawn: it stays in the admin,
		// flagged as missing, but off the map.
		if ( ! mappetta_valid_point( $lat, $lng ) ) {
			continue;
		}

		$places[] = array(
			'n' => wp_strip_all_tags( get_the_title( $post ) ),
			'u' => mappetta_get_field( $post->ID, 'url' ),
			'd' => mappetta_get_field( $post->ID, 'address' ),
			'c' => mappetta_get_field( $post->ID, 'city' ),
			'r' => mappetta_get_field( $post->ID, 'region' ),
			's' => mappetta_get_field( $post->ID, 'country' ),
			'a' => (float) $lat,
			'o' => (float) $lng,
		);
	}

	set_transient( MAPPETTA_CACHE_KEY, $places, DAY_IN_SECONDS );

	return $places;
}

/**
 * Distinct non-empty values of a field, with how many places have each,
 * most frequent first.
 *
 * @param array<int, array<string, mixed>> $places Places from mappetta_get_places().
 * @param string                           $key    Short key, e.g. 'r' for region.
 * @return array<string, int>
 */
function mappetta_count_by( $places, $key ) {
	$count = array();

	foreach ( $places as $place ) {
		$value = isset( $place[ $key ] ) ? trim( (string) $place[ $key ] ) : '';

		if ( '' === $value ) {
			continue;
		}

		$count[ $value ] = isset( $count[ $value ] ) ? $count[ $value ] + 1 : 1;
	}

	arsort( $count );

	return $count;
}

/**
 * Drops the cached list.
 */
function mappetta_flush_cache() {
	delete_transient( MAPPETTA_CACHE_KEY );
}

/**
 * Drops the cache when a place changes status or disappears.
 *
 * @param int $post_id Post ID.
 */
function mappetta_maybe_flush_cache( $post_id ) {
	if ( MAPPETTA_POST_TYPE === get_post_type( $post_id ) ) {
		mappetta_flush_cache();
	}
}
add_action( 'save_post_' . MAPPETTA_POST_TYPE, 'mappetta_flush_cache' );
add_action( 'trashed_post', 'mappetta_maybe_flush_cache' );
add_action( 'untrashed_post', 'mappetta_maybe_flush_cache' );
add_action( 'before_delete_post', 'mappetta_maybe_flush_cache' );
