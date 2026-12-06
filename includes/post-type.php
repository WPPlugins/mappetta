<?php
/**
 * The "Places" post type and its fields.
 *
 * Places are not public: they have no URL of their own and are never indexed.
 * They exist only to fill the map.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the post type.
 */
function mappetta_register_post_type() {
	register_post_type(
		MAPPETTA_POST_TYPE,
		array(
			'labels'              => array(
				'name'               => __( 'Places', 'mappetta' ),
				'singular_name'      => __( 'Place', 'mappetta' ),
				'add_new'            => __( 'Add place', 'mappetta' ),
				'add_new_item'       => __( 'Add a place', 'mappetta' ),
				'edit_item'          => __( 'Edit place', 'mappetta' ),
				'new_item'           => __( 'New place', 'mappetta' ),
				'view_item'          => __( 'View place', 'mappetta' ),
				'search_items'       => __( 'Search places', 'mappetta' ),
				'not_found'          => __( 'No places found.', 'mappetta' ),
				'not_found_in_trash' => __( 'No places in the trash.', 'mappetta' ),
				'all_items'          => __( 'All places', 'mappetta' ),
				'menu_name'          => __( 'Mappetta', 'mappetta' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'menu_icon'           => 'dashicons-location-alt',
			'menu_position'       => 21,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
		)
	);
}
add_action( 'init', 'mappetta_register_post_type' );

/**
 * The fields of a place. One list drives the edit box, saving, the admin
 * columns and the CSV import.
 *
 * @return array<string, array{label: string, type: string, help: string}>
 */
function mappetta_fields() {
	return array(
		'address' => array(
			'label' => __( 'Address', 'mappetta' ),
			'type'  => 'text',
			'help'  => __( 'Street and number. Optional: a town name alone is enough.', 'mappetta' ),
		),
		'city'    => array(
			'label' => __( 'City / town', 'mappetta' ),
			'type'  => 'text',
			'help'  => __( 'Leave empty if the place name already is the town.', 'mappetta' ),
		),
		'region'  => array(
			'label' => __( 'Region', 'mappetta' ),
			'type'  => 'text',
			'help'  => __( 'Region, state or province. The map can be filtered by this field.', 'mappetta' ),
		),
		'country' => array(
			'label' => __( 'Country', 'mappetta' ),
			'type'  => 'text',
			'help'  => '',
		),
		'url'     => array(
			'label' => __( 'Link', 'mappetta' ),
			'type'  => 'url',
			'help'  => __( 'Optional. The place name in the map popup links here.', 'mappetta' ),
		),
		'lat'     => array(
			'label' => __( 'Latitude', 'mappetta' ),
			'type'  => 'coord',
			'help'  => '',
		),
		'lng'     => array(
			'label' => __( 'Longitude', 'mappetta' ),
			'type'  => 'coord',
			'help'  => '',
		),
	);
}

/**
 * A field value of a place.
 *
 * @param int    $post_id Place ID.
 * @param string $field   Field key from mappetta_fields().
 * @return string
 */
function mappetta_get_field( $post_id, $field ) {
	return (string) get_post_meta( $post_id, '_mappetta_' . $field, true );
}

/**
 * Cleans a field value according to its type.
 *
 * @param string $type  Field type.
 * @param string $value Raw (unslashed) value.
 * @return string Clean value, or '' when invalid.
 */
function mappetta_sanitize_field( $type, $value ) {
	$value = trim( (string) $value );

	switch ( $type ) {
		case 'url':
			$value = esc_url_raw( $value, array( 'http', 'https' ) );
			return is_string( $value ) ? $value : '';

		case 'coord':
			$value = str_replace( ',', '.', sanitize_text_field( $value ) );
			return is_numeric( $value ) ? (string) round( (float) $value, 6 ) : '';

		default:
			return sanitize_text_field( $value );
	}
}

/**
 * Whether a latitude/longitude pair is a real point on Earth.
 *
 * @param string $lat Latitude.
 * @param string $lng Longitude.
 * @return bool
 */
function mappetta_valid_point( $lat, $lng ) {
	if ( '' === $lat || '' === $lng || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
		return false;
	}

	$lat = (float) $lat;
	$lng = (float) $lng;

	return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
}

/**
 * Saves the fields of a place from an array of raw values.
 * Used by the edit screen and by the CSV import.
 *
 * @param int                  $post_id Place ID.
 * @param array<string, mixed> $values  Raw values keyed by field name; missing keys are left untouched.
 */
function mappetta_save_fields( $post_id, $values ) {
	foreach ( mappetta_fields() as $name => $field ) {
		if ( ! array_key_exists( $name, $values ) || ! is_scalar( $values[ $name ] ) ) {
			continue;
		}

		$clean = mappetta_sanitize_field( $field['type'], (string) $values[ $name ] );

		if ( '' === $clean ) {
			delete_post_meta( $post_id, '_mappetta_' . $name );
		} else {
			update_post_meta( $post_id, '_mappetta_' . $name, $clean );
		}
	}

	// A half point (or one out of range) is no point at all.
	if ( ! mappetta_valid_point( mappetta_get_field( $post_id, 'lat' ), mappetta_get_field( $post_id, 'lng' ) ) ) {
		delete_post_meta( $post_id, '_mappetta_lat' );
		delete_post_meta( $post_id, '_mappetta_lng' );
	}

	mappetta_flush_cache();
}

/**
 * Admin list columns: it must be obvious which places have no coordinates.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function mappetta_admin_columns( $columns ) {
	$new = array();

	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;

		if ( 'title' === $key ) {
			$new['mappetta_city']    = __( 'City / town', 'mappetta' );
			$new['mappetta_region']  = __( 'Region', 'mappetta' );
			$new['mappetta_country'] = __( 'Country', 'mappetta' );
			$new['mappetta_point']   = __( 'Coordinates', 'mappetta' );
		}
	}

	return $new;
}
add_filter( 'manage_' . MAPPETTA_POST_TYPE . '_posts_columns', 'mappetta_admin_columns' );

/**
 * Prints an admin list column.
 *
 * @param string $column  Column key.
 * @param int    $post_id Place ID.
 */
function mappetta_admin_column( $column, $post_id ) {
	switch ( $column ) {
		case 'mappetta_city':
			echo esc_html( mappetta_get_field( $post_id, 'city' ) );
			break;

		case 'mappetta_region':
			echo esc_html( mappetta_get_field( $post_id, 'region' ) );
			break;

		case 'mappetta_country':
			echo esc_html( mappetta_get_field( $post_id, 'country' ) );
			break;

		case 'mappetta_point':
			$lat = mappetta_get_field( $post_id, 'lat' );
			$lng = mappetta_get_field( $post_id, 'lng' );

			if ( mappetta_valid_point( $lat, $lng ) ) {
				echo esc_html( $lat . ', ' . $lng );
			} else {
				echo '<strong class="mappetta-missing">' . esc_html__( 'Missing — not on the map', 'mappetta' ) . '</strong>';
			}
			break;
	}
}
add_action( 'manage_' . MAPPETTA_POST_TYPE . '_posts_custom_column', 'mappetta_admin_column', 10, 2 );
