<?php
/**
 * Admin: the place edit box, geocoding, the settings page and the privacy note.
 *
 * Geocoding uses Nominatim, the OpenStreetMap geocoder: free and keyless.
 * Its usage policy is respected here:
 *   - at most one request per second, and never in bulk (only on a button click);
 *   - the application is identified with a User-Agent;
 *   - results are cached, so the same address is never asked twice.
 * The request is sent by the server, not by the editor's browser.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the "Location" box to the place screen.
 */
function mappetta_add_meta_box() {
	add_meta_box(
		'mappetta-location',
		__( 'Location', 'mappetta' ),
		'mappetta_render_meta_box',
		MAPPETTA_POST_TYPE,
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', 'mappetta_add_meta_box' );

/**
 * Prints the "Location" box.
 *
 * @param WP_Post $post The place.
 */
function mappetta_render_meta_box( $post ) {
	wp_nonce_field( 'mappetta_save_place', 'mappetta_nonce' );
	?>
	<p class="description">
		<?php esc_html_e( 'Type the place name in the title and the address below, then press “Find coordinates”. If the pin is not exactly right, drag it or click on the map.', 'mappetta' ); ?>
	</p>

	<table class="form-table" role="presentation"><tbody>
		<?php foreach ( mappetta_fields() as $name => $field ) : ?>
			<?php $input_id = 'mappetta_' . $name; ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
				<td>
					<input type="<?php echo 'url' === $field['type'] ? 'url' : 'text'; ?>"
						id="<?php echo esc_attr( $input_id ); ?>"
						name="mappetta[<?php echo esc_attr( $name ); ?>]"
						value="<?php echo esc_attr( mappetta_get_field( $post->ID, $name ) ); ?>"
						class="regular-text"
						<?php echo 'coord' === $field['type'] ? 'inputmode="decimal" data-mappetta-coord="' . esc_attr( $name ) . '"' : ''; ?>>
					<?php if ( '' !== $field['help'] ) : ?>
						<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody></table>

	<p>
		<button type="button" class="button button-secondary" id="mappetta-geocode"><?php esc_html_e( 'Find coordinates', 'mappetta' ); ?></button>
		<span id="mappetta-geocode-result" class="mappetta-geocode-result" role="status" aria-live="polite"></span>
	</p>

	<div id="mappetta-admin-map" class="mappetta-admin-map"
		data-lat="<?php echo esc_attr( mappetta_get_field( $post->ID, 'lat' ) ); ?>"
		data-lng="<?php echo esc_attr( mappetta_get_field( $post->ID, 'lng' ) ); ?>"></div>
	<p class="description"><?php esc_html_e( 'Drag the pin or click on the map to correct the point: the coordinates update by themselves.', 'mappetta' ); ?></p>
	<?php
}

/**
 * Saves the box.
 *
 * @param int $post_id Place ID.
 */
function mappetta_save_meta_box( $post_id ) {
	if ( ! isset( $_POST['mappetta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['mappetta_nonce'] ) ), 'mappetta_save_place' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( ! isset( $_POST['mappetta'] ) || ! is_array( $_POST['mappetta'] ) ) {
		return;
	}

	// Each value is sanitized by type inside mappetta_save_fields().
	$values = wp_unslash( $_POST['mappetta'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	mappetta_save_fields( $post_id, $values );
}
add_action( 'save_post_' . MAPPETTA_POST_TYPE, 'mappetta_save_meta_box' );

/**
 * AJAX: finds the coordinates of an address with Nominatim.
 */
function mappetta_ajax_geocode() {
	check_ajax_referer( 'mappetta_geocode', 'nonce' );

	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'mappetta' ) ), 403 );
	}

	$parts = array();

	foreach ( array( 'name', 'address', 'city', 'region', 'country' ) as $key ) {
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';

		if ( '' !== $value ) {
			$parts[ $key ] = $value;
		}
	}

	// The place name only helps when there is no address or town to go by.
	if ( isset( $parts['name'] ) && ( isset( $parts['address'] ) || isset( $parts['city'] ) ) ) {
		unset( $parts['name'] );
	}

	if ( ! $parts ) {
		wp_send_json_error( array( 'message' => __( 'Type at least the place name or a town.', 'mappetta' ) ) );
	}

	$result = mappetta_geocode( implode( ', ', $parts ) );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	/* translators: %s: full address returned by the geocoder. */
	$result['message'] = sprintf( __( 'Found: %s', 'mappetta' ), $result['label'] );

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_mappetta_geocode', 'mappetta_ajax_geocode' );

/**
 * Geocodes one address with Nominatim, with cache and a one-per-second limit.
 *
 * @param string $address Free-form address.
 * @return array{lat: float, lng: float, label: string}|WP_Error
 */
function mappetta_geocode( $address ) {
	$address = trim( $address );

	if ( function_exists( 'mb_substr' ) ) {
		$address = mb_substr( $address, 0, 300 );
	} else {
		$address = substr( $address, 0, 300 );
	}

	$key    = 'mappetta_geo_' . md5( strtolower( $address ) );
	$cached = get_transient( $key );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	// Nominatim allows one request per second, for the whole site.
	if ( get_transient( 'mappetta_geo_lock' ) ) {
		return new WP_Error( 'mappetta_busy', __( 'One search per second, please: try again in a moment.', 'mappetta' ) );
	}

	set_transient( 'mappetta_geo_lock', 1, 2 );

	$url = add_query_arg(
		array(
			'q'      => rawurlencode( $address ),
			'format' => 'jsonv2',
			'limit'  => 1,
		),
		'https://nominatim.openstreetmap.org/search'
	);

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 15,
			'headers' => array(
				// Nominatim's policy asks to identify the application. No personal data is sent.
				'User-Agent'      => 'Mappetta-WordPress-Plugin/' . MAPPETTA_VERSION . ' (+https://wordpress.org/plugins/mappetta/)',
				'Referer'         => home_url( '/' ),
				'Accept-Language' => str_replace( '_', '-', determine_locale() ),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		/* translators: %s: error message. */
		return new WP_Error( 'mappetta_http', sprintf( __( 'Could not reach the geocoding service: %s', 'mappetta' ), $response->get_error_message() ) );
	}

	$code = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $code ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'mappetta_status', sprintf( __( 'The geocoding service answered %d. Try again in a few seconds.', 'mappetta' ), $code ) );
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $data ) || empty( $data[0]['lat'] ) || empty( $data[0]['lon'] ) ) {
		return new WP_Error(
			'mappetta_not_found',
			/* translators: %s: the address that was searched. */
			sprintf( __( 'Nothing found for “%s”. Try writing it differently, or place the pin on the map.', 'mappetta' ), $address )
		);
	}

	$result = array(
		'lat'   => round( (float) $data[0]['lat'], 6 ),
		'lng'   => round( (float) $data[0]['lon'], 6 ),
		'label' => isset( $data[0]['display_name'] ) ? wp_strip_all_tags( (string) $data[0]['display_name'] ) : $address,
	);

	set_transient( $key, $result, MONTH_IN_SECONDS );

	return $result;
}

/**
 * Scripts and styles for the place screen and the places list.
 *
 * @param string $hook Current admin page.
 */
function mappetta_admin_assets( $hook ) {
	$screen = get_current_screen();

	if ( ! $screen || MAPPETTA_POST_TYPE !== $screen->post_type ) {
		return;
	}

	wp_enqueue_style( 'mappetta-admin', MAPPETTA_URL . 'assets/css/admin.css', array(), MAPPETTA_VERSION );

	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}

	$vendor = MAPPETTA_URL . 'assets/vendor/';
	$tiles  = mappetta_current_tiles();

	wp_enqueue_style( 'mappetta-leaflet', $vendor . 'leaflet/leaflet.css', array(), MAPPETTA_LEAFLET_VERSION );
	wp_enqueue_script( 'mappetta-leaflet', $vendor . 'leaflet/leaflet.js', array(), MAPPETTA_LEAFLET_VERSION, true );
	wp_enqueue_script( 'mappetta-admin', MAPPETTA_URL . 'assets/js/admin.js', array( 'mappetta-leaflet' ), MAPPETTA_VERSION, true );

	wp_localize_script(
		'mappetta-admin',
		'mappettaAdmin',
		array(
			'ajax'        => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'mappetta_geocode' ),
			'icon'        => $vendor . 'leaflet/images/marker-icon.png',
			'icon2x'      => $vendor . 'leaflet/images/marker-icon-2x.png',
			'shadow'      => $vendor . 'leaflet/images/marker-shadow.png',
			'tiles'       => $tiles['url'],
			'maxZoom'     => $tiles['max_zoom'],
			'attribution' => wp_kses( $tiles['attribution'], mappetta_attribution_kses() ),
			'i18n'        => array(
				'needName'  => __( 'Type the place name in the title, or an address, first.', 'mappetta' ),
				'searching' => __( 'Searching…', 'mappetta' ),
				'failed'    => __( 'It did not work: check the connection and try again.', 'mappetta' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'mappetta_admin_assets' );

/**
 * Settings and Import pages, under the Mappetta menu.
 */
function mappetta_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=' . MAPPETTA_POST_TYPE,
		__( 'Mappetta settings', 'mappetta' ),
		__( 'Settings', 'mappetta' ),
		'manage_options',
		'mappetta-settings',
		'mappetta_render_settings_page'
	);
}
add_action( 'admin_menu', 'mappetta_admin_menu', 20 );

/**
 * "Settings" link in the plugins list.
 *
 * @param array<int|string, string> $links Existing links.
 * @return array<int|string, string>
 */
function mappetta_plugin_action_links( $links ) {
	$url = admin_url( 'edit.php?post_type=' . MAPPETTA_POST_TYPE . '&page=mappetta-settings' );

	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'mappetta' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( MAPPETTA_FILE ), 'mappetta_plugin_action_links' );

/**
 * Prints the settings page.
 */
function mappetta_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings  = mappetta_get_settings();
	$providers = mappetta_tile_providers();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Mappetta settings', 'mappetta' ); ?></h1>

		<p><?php esc_html_e( 'Mappetta uses OpenStreetMap instead of Google Maps: no Google account, no API key and no billing account. The built-in map styles are free community servers with a fair-use policy.', 'mappetta' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'mappetta_settings_group' ); ?>

			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Map style', 'mappetta' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Map style', 'mappetta' ); ?></legend>
							<?php foreach ( $providers as $key => $provider ) : ?>
								<label style="display:block;margin-bottom:6px">
									<input type="radio" name="<?php echo esc_attr( MAPPETTA_OPTION ); ?>[tiles]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $settings['tiles'], $key ); ?>>
									<?php echo esc_html( $provider['label'] ); ?>
								</label>
							<?php endforeach; ?>
							<label style="display:block">
								<input type="radio" name="<?php echo esc_attr( MAPPETTA_OPTION ); ?>[tiles]" value="custom" <?php checked( $settings['tiles'], 'custom' ); ?>>
								<?php esc_html_e( 'Custom tile server (below)', 'mappetta' ); ?>
							</label>
						</fieldset>
						<p class="description">
							<?php esc_html_e( 'The built-in styles are free community servers with a fair-use policy, fine for most websites. For very busy sites, use a provider of your choice below.', 'mappetta' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mappetta-custom-url"><?php esc_html_e( 'Custom tile URL', 'mappetta' ); ?></label></th>
					<td>
						<input type="url" class="large-text code" id="mappetta-custom-url"
							name="<?php echo esc_attr( MAPPETTA_OPTION ); ?>[custom_url]"
							value="<?php echo esc_attr( $settings['custom_url'] ); ?>"
							placeholder="https://tiles.example.com/{z}/{x}/{y}.png">
						<p class="description"><?php esc_html_e( 'Must start with https:// and contain {z}, {x} and {y}. If your provider needs a key, it goes inside this URL.', 'mappetta' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mappetta-custom-attribution"><?php esc_html_e( 'Custom attribution', 'mappetta' ); ?></label></th>
					<td>
						<input type="text" class="large-text" id="mappetta-custom-attribution"
							name="<?php echo esc_attr( MAPPETTA_OPTION ); ?>[custom_attribution]"
							value="<?php echo esc_attr( $settings['custom_attribution'] ); ?>">
						<p class="description"><?php esc_html_e( 'The credit line your tile provider requires. Links are allowed.', 'mappetta' ); ?></p>
					</td>
				</tr>
			</tbody></table>

			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'How to show the map', 'mappetta' ); ?></h2>
		<p><?php esc_html_e( 'In the block editor, add the “Places Map (Mappetta)” block. Anywhere else, use the shortcode:', 'mappetta' ); ?></p>
		<p><code>[mappetta_map]</code></p>
		<p><code>[mappetta_map height="600" search="no" filters="yes" stats="yes" fit="main" region="Tuscany"]</code></p>
	</div>
	<?php
}

/**
 * Suggested text for the site's privacy policy.
 */
function mappetta_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$text = '<p>' . esc_html__( 'Pages with a map load map images (tiles) from the tile server chosen in the Mappetta settings — by default the OpenStreetMap servers. To deliver those images, your browser sends your IP address and the address of the page to that server. No cookies are set by the map and no data is sent to Google.', 'mappetta' ) . '</p>'
		. '<p>' . esc_html__( 'OpenStreetMap privacy policy:', 'mappetta' ) . ' <a href="https://osmfoundation.org/wiki/Privacy_Policy">https://osmfoundation.org/wiki/Privacy_Policy</a></p>';

	wp_add_privacy_policy_content( 'Mappetta', wp_kses_post( $text ) );
}
add_action( 'admin_init', 'mappetta_privacy_policy_content' );
