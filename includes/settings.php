<?php
/**
 * Settings: which map tiles to use.
 *
 * Every built-in choice is free and needs no API key. Anyone who outgrows the
 * fair-use limits of the community servers can paste the URL of another
 * provider (MapTiler, Stadia Maps, Thunderforest, their own tile server…).
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option name. */
define( 'MAPPETTA_OPTION', 'mappetta_settings' );

/**
 * Built-in tile layers. All free, no key, no account.
 *
 * @return array<string, array{label: string, url: string, attribution: string, max_zoom: int}>
 */
function mappetta_tile_providers() {
	$osm = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

	return array(
		'osm'         => array(
			'label'       => __( 'OpenStreetMap (standard)', 'mappetta' ),
			'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'attribution' => $osm,
			'max_zoom'    => 19,
		),
		'osm-hot'     => array(
			'label'       => __( 'OpenStreetMap Humanitarian (softer colours)', 'mappetta' ),
			'url'         => 'https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png',
			'attribution' => $osm . ', tiles by <a href="https://www.hotosm.org/">HOT</a> hosted by <a href="https://openstreetmap.fr/">OSM France</a>',
			'max_zoom'    => 19,
		),
		'opentopomap' => array(
			'label'       => __( 'OpenTopoMap (terrain and contour lines)', 'mappetta' ),
			'url'         => 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
			'attribution' => $osm . ', <a href="http://viewfinderpanoramas.org">SRTM</a> | style &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/">CC-BY-SA</a>)',
			'max_zoom'    => 17,
		),
	);
}

/**
 * Default settings.
 *
 * @return array<string, string>
 */
function mappetta_default_settings() {
	return array(
		'tiles'              => 'osm',
		'custom_url'         => '',
		'custom_attribution' => '',
	);
}

/**
 * Current settings merged with defaults.
 *
 * @return array<string, string>
 */
function mappetta_get_settings() {
	$saved = get_option( MAPPETTA_OPTION, array() );

	return wp_parse_args( is_array( $saved ) ? $saved : array(), mappetta_default_settings() );
}

/**
 * The tile layer the maps should use (front end and admin alike).
 *
 * @return array{url: string, attribution: string, max_zoom: int}
 */
function mappetta_current_tiles() {
	$settings  = mappetta_get_settings();
	$providers = mappetta_tile_providers();

	if ( 'custom' === $settings['tiles'] && '' !== $settings['custom_url'] ) {
		return array(
			'url'         => $settings['custom_url'],
			'attribution' => $settings['custom_attribution'],
			'max_zoom'    => 19,
		);
	}

	$key = isset( $providers[ $settings['tiles'] ] ) ? $settings['tiles'] : 'osm';

	return array(
		'url'         => $providers[ $key ]['url'],
		'attribution' => $providers[ $key ]['attribution'],
		'max_zoom'    => $providers[ $key ]['max_zoom'],
	);
}

/**
 * Allowed HTML in an attribution: links only.
 *
 * @return array<string, array<string, bool>>
 */
function mappetta_attribution_kses() {
	return array(
		'a' => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
	);
}

/**
 * Validates a tile URL template: https, with {z}, {x} and {y}.
 *
 * @param string $url Raw URL template.
 * @return string Clean template or ''.
 */
function mappetta_sanitize_tile_url( $url ) {
	$url = trim( (string) $url );

	if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
		return '';
	}

	foreach ( array( '{z}', '{x}', '{y}' ) as $placeholder ) {
		if ( false === strpos( $url, $placeholder ) ) {
			return '';
		}
	}

	// esc_url_raw() would encode the braces: check the characters by hand instead.
	if ( preg_match( '/[\s"\'<>`\\\\]/', $url ) ) {
		return '';
	}

	return $url;
}

/**
 * Sanitizes the settings array on save.
 *
 * @param mixed $input Raw input.
 * @return array<string, string>
 */
function mappetta_sanitize_settings( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$clean    = mappetta_default_settings();
	$allowed  = array_merge( array_keys( mappetta_tile_providers() ), array( 'custom' ) );
	$selected = isset( $input['tiles'] ) ? sanitize_key( $input['tiles'] ) : 'osm';

	$clean['tiles'] = in_array( $selected, $allowed, true ) ? $selected : 'osm';

	if ( isset( $input['custom_url'] ) && is_string( $input['custom_url'] ) ) {
		$clean['custom_url'] = mappetta_sanitize_tile_url( $input['custom_url'] );

		if ( '' !== trim( $input['custom_url'] ) && '' === $clean['custom_url'] ) {
			add_settings_error(
				MAPPETTA_OPTION,
				'mappetta_bad_url',
				__( 'The custom tile URL must start with https:// and contain {z}, {x} and {y}.', 'mappetta' )
			);
		}
	}

	if ( isset( $input['custom_attribution'] ) && is_string( $input['custom_attribution'] ) ) {
		$clean['custom_attribution'] = wp_kses( trim( $input['custom_attribution'] ), mappetta_attribution_kses() );
	}

	if ( 'custom' === $clean['tiles'] && '' === $clean['custom_url'] ) {
		$clean['tiles'] = 'osm';
	}

	return $clean;
}

/**
 * Registers the setting (also on the front end, so defaults are known).
 */
function mappetta_register_settings() {
	register_setting(
		'mappetta_settings_group',
		MAPPETTA_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mappetta_sanitize_settings',
			'default'           => mappetta_default_settings(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'init', 'mappetta_register_settings' );
