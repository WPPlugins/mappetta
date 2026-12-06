<?php
/**
 * The public map: shortcode [mappetta_map] and the renderer shared with the block.
 *
 * OpenStreetMap tiles drawn by Leaflet, bundled with the plugin: no request to
 * Google, no API key, no billing account. Nearby pins are clustered, and above
 * the map there are a search box and region filters.
 *
 * The libraries are registered on every page but enqueued only where a map is
 * actually printed.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the front-end assets.
 */
function mappetta_register_assets() {
	// Runs on several hooks (and on demand from the renderer): register once.
	if ( wp_script_is( 'mappetta-map', 'registered' ) ) {
		return;
	}

	$vendor = MAPPETTA_URL . 'assets/vendor/';

	wp_register_style( 'mappetta-leaflet', $vendor . 'leaflet/leaflet.css', array(), MAPPETTA_LEAFLET_VERSION );
	wp_register_style( 'mappetta-markercluster', $vendor . 'markercluster/markercluster.css', array( 'mappetta-leaflet' ), MAPPETTA_CLUSTER_VERSION );
	wp_register_style( 'mappetta-map', MAPPETTA_URL . 'assets/css/map.css', array( 'mappetta-markercluster' ), MAPPETTA_VERSION );

	wp_register_script( 'mappetta-leaflet', $vendor . 'leaflet/leaflet.js', array(), MAPPETTA_LEAFLET_VERSION, true );
	wp_register_script( 'mappetta-markercluster', $vendor . 'markercluster/markercluster.js', array( 'mappetta-leaflet' ), MAPPETTA_CLUSTER_VERSION, true );
	wp_register_script( 'mappetta-map', MAPPETTA_URL . 'assets/js/map.js', array( 'mappetta-markercluster' ), MAPPETTA_VERSION, true );

	$tiles = mappetta_current_tiles();

	wp_localize_script(
		'mappetta-map',
		'mappettaMap',
		array(
			'icon'        => $vendor . 'leaflet/images/marker-icon.png',
			'icon2x'      => $vendor . 'leaflet/images/marker-icon-2x.png',
			'shadow'      => $vendor . 'leaflet/images/marker-shadow.png',
			'tiles'       => $tiles['url'],
			'maxZoom'     => $tiles['max_zoom'],
			// The attribution is not decoration: the OpenStreetMap licence requires it.
			'attribution' => wp_kses( $tiles['attribution'], mappetta_attribution_kses() ),
			'i18n'        => array(
				'showLess' => __( 'Show less', 'mappetta' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'mappetta_register_assets' );
add_action( 'enqueue_block_assets', 'mappetta_register_assets' );

/**
 * Normalises map options coming from the shortcode or the block.
 *
 * @param array<string, mixed> $args Raw options.
 * @return array{height: int, search: bool, filters: bool, stats: bool, fit: string, region: string}
 */
function mappetta_map_options( $args ) {
	$bool = static function ( $value, $fallback ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( null === $value || '' === $value ) {
			return $fallback;
		}

		return ! in_array( strtolower( (string) $value ), array( '0', 'no', 'false', 'off' ), true );
	};

	$height = isset( $args['height'] ) ? absint( $args['height'] ) : 560;
	$fit    = isset( $args['fit'] ) ? strtolower( (string) $args['fit'] ) : 'all';

	return array(
		'height'  => min( 1200, max( 240, $height ? $height : 560 ) ),
		'search'  => $bool( isset( $args['search'] ) ? $args['search'] : null, true ),
		'filters' => $bool( isset( $args['filters'] ) ? $args['filters'] : null, true ),
		'stats'   => $bool( isset( $args['stats'] ) ? $args['stats'] : null, true ),
		'fit'     => in_array( $fit, array( 'all', 'main' ), true ) ? $fit : 'all',
		'region'  => isset( $args['region'] ) ? sanitize_text_field( (string) $args['region'] ) : '',
	);
}

/**
 * Prints the place data into the page once, however many maps there are.
 *
 * @param array<int, array<string, mixed>> $places Places.
 */
function mappetta_print_data_once( $places ) {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_add_inline_script(
		'mappetta-map',
		'window.mappettaData = ' . wp_json_encode( $places, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';',
		'before'
	);
}

/**
 * Renders a map.
 *
 * @param array<string, mixed> $args Options: height, search, filters, stats, fit (all|main), region.
 * @return string HTML.
 */
function mappetta_render_map( $args = array() ) {
	$opt    = mappetta_map_options( $args );
	$places = mappetta_get_places();

	// A fixed region narrows the whole map, filters included.
	if ( '' !== $opt['region'] ) {
		$places = array_values(
			array_filter(
				$places,
				static function ( $place ) use ( $opt ) {
					return 0 === strcasecmp( (string) $place['r'], $opt['region'] );
				}
			)
		);
	}

	if ( ! $places ) {
		$empty = current_user_can( 'edit_posts' )
			? __( 'No places with coordinates yet. Add some under Mappetta → Add place, or import a CSV file.', 'mappetta' )
			: __( 'The map has no places yet.', 'mappetta' );

		return '<p class="mappetta-empty">' . esc_html( $empty ) . '</p>';
	}

	// Block themes render the page before wp_enqueue_scripts runs: register now
	// if needed, or the inline data would be attached to nothing and lost.
	if ( ! wp_script_is( 'mappetta-map', 'registered' ) ) {
		mappetta_register_assets();
	}

	wp_enqueue_style( 'mappetta-map' );
	wp_enqueue_script( 'mappetta-map' );
	mappetta_print_data_once( mappetta_get_places() );

	$regions   = mappetta_count_by( $places, 'r' );
	$countries = mappetta_count_by( $places, 's' );
	$uid       = wp_unique_id( 'mappetta-' );

	// The most represented regions stay in view; the long tail opens on demand.
	$in_view = 8;
	$hidden  = max( 0, count( $regions ) - $in_view );
	$index   = 0;

	ob_start();
	?>
	<div class="mappetta"
		data-mappetta
		data-fit="<?php echo esc_attr( $opt['fit'] ); ?>"
		data-region="<?php echo esc_attr( $opt['region'] ); ?>">

		<?php if ( $opt['stats'] || $opt['search'] ) : ?>
			<div class="mappetta__bar">
				<?php if ( $opt['stats'] ) : ?>
					<dl class="mappetta__stats">
						<div>
							<dt><?php echo esc_html( number_format_i18n( count( $places ) ) ); ?></dt>
							<dd><?php echo esc_html( _n( 'place', 'places', count( $places ), 'mappetta' ) ); ?></dd>
						</div>
						<?php if ( count( $countries ) > 1 ) : ?>
							<div>
								<dt><?php echo esc_html( number_format_i18n( count( $countries ) ) ); ?></dt>
								<dd><?php echo esc_html( _n( 'country', 'countries', count( $countries ), 'mappetta' ) ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $regions && '' === $opt['region'] ) : ?>
							<div>
								<dt><?php echo esc_html( number_format_i18n( count( $regions ) ) ); ?></dt>
								<dd><?php echo esc_html( _n( 'region', 'regions', count( $regions ), 'mappetta' ) ); ?></dd>
							</div>
						<?php endif; ?>
					</dl>
				<?php endif; ?>

				<?php if ( $opt['search'] ) : ?>
					<p class="mappetta__search">
						<label for="<?php echo esc_attr( $uid . '-search' ); ?>" class="screen-reader-text"><?php esc_html_e( 'Search a place', 'mappetta' ); ?></label>
						<input type="search"
							id="<?php echo esc_attr( $uid . '-search' ); ?>"
							placeholder="<?php esc_attr_e( 'Search a place', 'mappetta' ); ?>"
							data-mappetta-search
							autocomplete="off">
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $opt['filters'] && count( $regions ) > 1 ) : ?>
			<div class="mappetta__filters">
				<div class="mappetta__regions" role="group" aria-label="<?php esc_attr_e( 'Filter by region', 'mappetta' ); ?>">
					<button type="button" class="mappetta__region is-selected" data-mappetta-region="" aria-pressed="true"><?php esc_html_e( 'All', 'mappetta' ); ?></button>

					<?php foreach ( $regions as $name => $count ) : ?>
						<?php ++$index; ?>
						<button type="button"
							class="mappetta__region<?php echo $index > $in_view ? ' is-tail' : ''; ?>"
							data-mappetta-region="<?php echo esc_attr( $name ); ?>"
							aria-pressed="false"
							<?php echo $index > $in_view ? 'hidden' : ''; ?>>
							<?php echo esc_html( $name ); ?> <span><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
						</button>
					<?php endforeach; ?>

					<?php if ( $hidden > 0 ) : ?>
						<button type="button" class="mappetta__more" data-mappetta-more aria-expanded="false">
							<?php
							/* translators: %s: number of hidden regions. */
							echo esc_html( sprintf( _n( '%s more region', '%s more regions', $hidden, 'mappetta' ), number_format_i18n( $hidden ) ) );
							?>
						</button>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>

		<p class="mappetta__status" data-mappetta-status aria-live="polite" hidden>
			<?php
			printf(
				/* translators: %s: number of places currently shown. */
				esc_html__( '%s shown on the map', 'mappetta' ),
				'<strong data-mappetta-count>' . esc_html( number_format_i18n( count( $places ) ) ) . '</strong>'
			);
			?>
			<button type="button" class="mappetta__reset" data-mappetta-reset><?php esc_html_e( 'Clear filters', 'mappetta' ); ?></button>
		</p>

		<div class="mappetta__map"
			data-mappetta-map
			role="region"
			aria-label="<?php esc_attr_e( 'Map of places', 'mappetta' ); ?>"
			style="height:<?php echo (int) $opt['height']; ?>px"></div>

		<p class="mappetta__none" data-mappetta-none hidden><?php esc_html_e( 'No place matches your search.', 'mappetta' ); ?></p>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Shortcode [mappetta_map height="560" search="yes" filters="yes" stats="yes" fit="all|main" region=""].
 *
 * @param array<string, string>|string $atts Shortcode attributes.
 * @return string
 */
function mappetta_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'height'  => '560',
			'search'  => 'yes',
			'filters' => 'yes',
			'stats'   => 'yes',
			'fit'     => 'all',
			'region'  => '',
		),
		$atts,
		'mappetta_map'
	);

	return mappetta_render_map( $atts );
}
add_shortcode( 'mappetta_map', 'mappetta_shortcode' );
