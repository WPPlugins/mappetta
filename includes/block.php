<?php
/**
 * The "Places Map" block.
 *
 * Rendered on the server by the same function as the shortcode, so the two
 * can never drift apart. The editor script is plain JavaScript (no build step)
 * and shows a summary card with the settings in the sidebar.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the editor script and the block.
 */
function mappetta_register_block() {
	wp_register_script(
		'mappetta-block-editor',
		MAPPETTA_URL . 'assets/js/block-editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
		MAPPETTA_VERSION,
		true
	);

	wp_set_script_translations( 'mappetta-block-editor', 'mappetta' );

	register_block_type(
		MAPPETTA_DIR . 'blocks/map',
		array(
			'render_callback' => 'mappetta_render_block',
		)
	);
}
add_action( 'init', 'mappetta_register_block' );

/**
 * Data the editor card needs: how many places, which regions, where to manage them.
 */
function mappetta_block_editor_data() {
	if ( ! wp_script_is( 'mappetta-block-editor', 'registered' ) ) {
		return;
	}

	$places = mappetta_get_places();

	wp_localize_script(
		'mappetta-block-editor',
		'mappettaBlock',
		array(
			'count'     => count( $places ),
			'regions'   => array_keys( mappetta_count_by( $places, 'r' ) ),
			'manageUrl' => current_user_can( 'edit_posts' ) ? admin_url( 'edit.php?post_type=' . MAPPETTA_POST_TYPE ) : '',
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'mappetta_block_editor_data' );

/**
 * Server-side render of the block.
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @return string
 */
function mappetta_render_block( $attributes ) {
	$html = mappetta_render_map( is_array( $attributes ) ? $attributes : array() );

	return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $html );
}
