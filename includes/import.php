<?php
/**
 * CSV import: many places at once.
 *
 * Columns are matched by the header row, in any order:
 *   name (required), address, city, region, country, lat, lng, url
 * A place that already exists (same name and same city) is updated, not
 * duplicated, so the same file can be imported again after a correction.
 *
 * Rows without coordinates are imported and flagged: they are NOT geocoded in
 * bulk, because the Nominatim usage policy forbids bulk geocoding. Open each
 * one and press "Find coordinates", or add lat/lng to the file.
 *
 * @package Mappetta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Largest accepted file, in bytes. */
define( 'MAPPETTA_IMPORT_MAX_BYTES', 2 * MB_IN_BYTES );

/** Most rows read from one file. */
define( 'MAPPETTA_IMPORT_MAX_ROWS', 5000 );

/**
 * Who may import: someone who can publish and edit other people's posts.
 *
 * @return bool
 */
function mappetta_user_can_import() {
	return current_user_can( 'publish_posts' ) && current_user_can( 'edit_others_posts' );
}

/**
 * Adds the Import page under the Mappetta menu.
 */
function mappetta_import_menu() {
	add_submenu_page(
		'edit.php?post_type=' . MAPPETTA_POST_TYPE,
		__( 'Import places', 'mappetta' ),
		__( 'Import CSV', 'mappetta' ),
		'edit_others_posts',
		'mappetta-import',
		'mappetta_render_import_page'
	);
}
add_action( 'admin_menu', 'mappetta_import_menu', 15 );

/**
 * Header aliases → field names.
 *
 * @return array<string, string>
 */
function mappetta_import_aliases() {
	return array(
		'name'      => 'name',
		'title'     => 'name',
		'place'     => 'name',
		'address'   => 'address',
		'street'    => 'address',
		'city'      => 'city',
		'town'      => 'city',
		'region'    => 'region',
		'state'     => 'region',
		'province'  => 'region',
		'country'   => 'country',
		'lat'       => 'lat',
		'latitude'  => 'lat',
		'lng'       => 'lng',
		'lon'       => 'lng',
		'long'      => 'lng',
		'longitude' => 'lng',
		'url'       => 'url',
		'link'      => 'url',
		'website'   => 'url',
	);
}

/**
 * Makes a value valid UTF-8 (spreadsheets on Windows often save in Windows-1252).
 *
 * @param string $value Raw value.
 * @return string
 */
function mappetta_import_utf8( $value ) {
	$value = (string) $value;

	if ( '' === $value || wp_check_invalid_utf8( $value ) === $value ) {
		return $value;
	}

	if ( function_exists( 'mb_convert_encoding' ) ) {
		return (string) mb_convert_encoding( $value, 'UTF-8', 'Windows-1252' );
	}

	return wp_check_invalid_utf8( $value, true );
}

/**
 * Guesses the delimiter from the header line: comma, semicolon or tab.
 *
 * @param string $line First line of the file.
 * @return string
 */
function mappetta_import_delimiter( $line ) {
	$best  = ',';
	$score = -1;

	foreach ( array( ',', ';', "\t" ) as $candidate ) {
		$count = substr_count( $line, $candidate );

		if ( $count > $score ) {
			$best  = $candidate;
			$score = $count;
		}
	}

	return $best;
}

/**
 * Key used to recognise an existing place.
 *
 * @param string $name Place name.
 * @param string $city City.
 * @return string
 */
function mappetta_import_key( $name, $city ) {
	$lower = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';

	return $lower( trim( $name ) ) . '|' . $lower( trim( $city ) );
}

/**
 * Existing places indexed by name|city.
 *
 * @return array<string, int>
 */
function mappetta_import_existing() {
	$ids = get_posts(
		array(
			'post_type'              => MAPPETTA_POST_TYPE,
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);

	$index = array();

	foreach ( $ids as $id ) {
		$index[ mappetta_import_key( get_the_title( $id ), mappetta_get_field( $id, 'city' ) ) ] = (int) $id;
	}

	return $index;
}

/**
 * Imports a CSV file.
 *
 * @param string $path   Path of the uploaded file.
 * @param bool   $update Whether to update places that already exist.
 * @return array{created: int, updated: int, skipped: int, no_coords: int, errors: string[]}|WP_Error
 */
function mappetta_import_file( $path, $update ) {
	$report = array(
		'created'   => 0,
		'updated'   => 0,
		'skipped'   => 0,
		'no_coords' => 0,
		'errors'    => array(),
	);

	// Reading a just-uploaded temporary file line by line: WP_Filesystem has no
	// streaming CSV reader, and loading the whole file is not needed.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	$handle = fopen( $path, 'rb' );

	if ( false === $handle ) {
		return new WP_Error( 'mappetta_open', __( 'The file could not be read.', 'mappetta' ) );
	}

	$first     = (string) fgets( $handle );
	$first     = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $first ); // UTF-8 BOM.
	$delimiter = mappetta_import_delimiter( $first );

	rewind( $handle );

	$aliases = mappetta_import_aliases();
	$columns = null;
	$line    = 0;
	$index   = mappetta_import_existing();

	wp_defer_term_counting( true );

	// Escape character disabled (''): standard RFC 4180 quoting only. Passing it
	// explicitly also avoids the PHP 8.4+ deprecation of the default value.
	while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		++$line;

		if ( ! is_array( $row ) || array( null ) === $row ) {
			continue;
		}

		// Header row: map each column to a field.
		if ( null === $columns ) {
			$columns = array();

			foreach ( $row as $position => $heading ) {
				$heading = strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $heading ) ) );

				if ( isset( $aliases[ $heading ] ) ) {
					$columns[ $position ] = $aliases[ $heading ];
				}
			}

			if ( ! in_array( 'name', $columns, true ) ) {
				wp_defer_term_counting( false );
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return new WP_Error( 'mappetta_header', __( 'The first row must contain the column names, and one of them must be “name”.', 'mappetta' ) );
			}

			continue;
		}

		if ( $line > MAPPETTA_IMPORT_MAX_ROWS + 1 ) {
			/* translators: %s: maximum number of rows. */
			$report['errors'][] = sprintf( __( 'Stopped after %s rows: split the file and import the rest.', 'mappetta' ), number_format_i18n( MAPPETTA_IMPORT_MAX_ROWS ) );
			break;
		}

		$values = array();

		foreach ( $columns as $position => $field ) {
			$values[ $field ] = isset( $row[ $position ] ) ? mappetta_import_utf8( (string) $row[ $position ] ) : '';
		}

		$name = isset( $values['name'] ) ? sanitize_text_field( $values['name'] ) : '';

		if ( '' === $name ) {
			++$report['skipped'];
			/* translators: %d: line number in the file. */
			$report['errors'][] = sprintf( __( 'Line %d: no name, skipped.', 'mappetta' ), $line );
			continue;
		}

		unset( $values['name'] );

		$city = isset( $values['city'] ) ? sanitize_text_field( $values['city'] ) : '';
		$key  = mappetta_import_key( $name, $city );

		if ( isset( $index[ $key ] ) ) {
			if ( ! $update ) {
				++$report['skipped'];
				continue;
			}

			$post_id = $index[ $key ];
			++$report['updated'];
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'   => MAPPETTA_POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $name,
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				++$report['skipped'];
				/* translators: 1: line number, 2: error message. */
				$report['errors'][] = sprintf( __( 'Line %1$d: %2$s', 'mappetta' ), $line, $post_id->get_error_message() );
				continue;
			}

			$index[ $key ] = (int) $post_id;
			++$report['created'];
		}

		mappetta_save_fields( $post_id, $values );

		if ( ! mappetta_valid_point( mappetta_get_field( $post_id, 'lat' ), mappetta_get_field( $post_id, 'lng' ) ) ) {
			++$report['no_coords'];
		}
	}

	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	wp_defer_term_counting( false );
	mappetta_flush_cache();

	if ( null === $columns ) {
		return new WP_Error( 'mappetta_empty', __( 'The file is empty.', 'mappetta' ) );
	}

	return $report;
}

/**
 * Handles the upload. Runs before any output so it can redirect.
 */
function mappetta_handle_import() {
	if ( ! isset( $_POST['mappetta_import_nonce'] ) ) {
		return;
	}

	check_admin_referer( 'mappetta_import', 'mappetta_import_nonce' );

	if ( ! mappetta_user_can_import() ) {
		wp_die( esc_html__( 'You are not allowed to import places.', 'mappetta' ), 403 );
	}

	$back = admin_url( 'edit.php?post_type=' . MAPPETTA_POST_TYPE . '&page=mappetta-import' );

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field below.
	$upload = isset( $_FILES['mappetta_csv'] ) && is_array( $_FILES['mappetta_csv'] ) ? $_FILES['mappetta_csv'] : null;

	$error = '';

	if ( ! $upload || ! isset( $upload['error'], $upload['tmp_name'], $upload['name'], $upload['size'] ) || UPLOAD_ERR_OK !== (int) $upload['error'] ) {
		$error = __( 'Choose a CSV file to import.', 'mappetta' );
	} elseif ( ! is_uploaded_file( (string) $upload['tmp_name'] ) ) {
		$error = __( 'The upload is not valid.', 'mappetta' );
	} elseif ( (int) $upload['size'] > MAPPETTA_IMPORT_MAX_BYTES ) {
		/* translators: %s: maximum file size, e.g. "2 MB". */
		$error = sprintf( __( 'The file is too large: the limit is %s.', 'mappetta' ), size_format( MAPPETTA_IMPORT_MAX_BYTES ) );
	} else {
		$ext = strtolower( pathinfo( sanitize_file_name( (string) $upload['name'] ), PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			$error = __( 'Only .csv files can be imported.', 'mappetta' );
		}
	}

	if ( '' !== $error ) {
		set_transient( 'mappetta_import_report_' . get_current_user_id(), array( 'error' => $error ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back );
		exit;
	}

	$update = ! empty( $_POST['mappetta_update'] );
	$result = mappetta_import_file( (string) $upload['tmp_name'], $update );

	$report = is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result;

	set_transient( 'mappetta_import_report_' . get_current_user_id(), $report, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_init', 'mappetta_handle_import' );

/**
 * Prints the Import page.
 */
function mappetta_render_import_page() {
	if ( ! mappetta_user_can_import() ) {
		wp_die( esc_html__( 'You are not allowed to import places.', 'mappetta' ) );
	}

	$report_key = 'mappetta_import_report_' . get_current_user_id();
	$report     = get_transient( $report_key );

	if ( false !== $report ) {
		delete_transient( $report_key );
	}

	$sample = MAPPETTA_URL . 'sample/mappetta-sample.csv';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Import places from CSV', 'mappetta' ); ?></h1>

		<?php if ( is_array( $report ) && isset( $report['error'] ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $report['error'] ); ?></p></div>
		<?php elseif ( is_array( $report ) ) : ?>
			<div class="notice notice-success">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: created, 2: updated, 3: skipped. */
							__( 'Import finished: %1$s created, %2$s updated, %3$s skipped.', 'mappetta' ),
							number_format_i18n( $report['created'] ),
							number_format_i18n( $report['updated'] ),
							number_format_i18n( $report['skipped'] )
						)
					);
					?>
				</p>
				<?php if ( $report['no_coords'] > 0 ) : ?>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of places without coordinates. */
								_n(
									'%s place has no coordinates and is not on the map yet. Open it and press “Find coordinates”.',
									'%s places have no coordinates and are not on the map yet. Open each one and press “Find coordinates”.',
									$report['no_coords'],
									'mappetta'
								),
								number_format_i18n( $report['no_coords'] )
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $report['errors'] ) ) : ?>
					<ul class="mappetta-import-report">
						<?php foreach ( array_slice( $report['errors'], 0, 200 ) as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<p><?php esc_html_e( 'The first row must hold the column names. Only “name” is required; the others are optional and can be in any order:', 'mappetta' ); ?></p>
		<p><code>name, address, city, region, country, lat, lng, url</code></p>
		<p>
			<?php esc_html_e( 'Comma, semicolon or tab separated. Coordinates use a dot or a comma as decimal separator.', 'mappetta' ); ?>
			<a href="<?php echo esc_url( $sample ); ?>" download><?php esc_html_e( 'Download a sample file', 'mappetta' ); ?></a>
		</p>
		<p class="description">
			<?php esc_html_e( 'Places without coordinates are imported but stay off the map until you add them: they are not geocoded in bulk, because the free OpenStreetMap geocoder does not allow it.', 'mappetta' ); ?>
		</p>

		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'mappetta_import', 'mappetta_import_nonce' ); ?>

			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><label for="mappetta-csv"><?php esc_html_e( 'CSV file', 'mappetta' ); ?></label></th>
					<td>
						<input type="file" id="mappetta-csv" name="mappetta_csv" accept=".csv,text/csv" required>
						<p class="description">
							<?php
							/* translators: 1: maximum size, 2: maximum rows. */
							echo esc_html( sprintf( __( 'Up to %1$s and %2$s rows.', 'mappetta' ), size_format( MAPPETTA_IMPORT_MAX_BYTES ), number_format_i18n( MAPPETTA_IMPORT_MAX_ROWS ) ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Existing places', 'mappetta' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="mappetta_update" value="1" checked>
							<?php esc_html_e( 'Update places that already exist (same name and city) instead of skipping them', 'mappetta' ); ?>
						</label>
					</td>
				</tr>
			</tbody></table>

			<?php submit_button( __( 'Import', 'mappetta' ) ); ?>
		</form>
	</div>
	<?php
}
