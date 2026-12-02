<?php
/**
 * Shared helpers: settings, validation, formatting.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings with defaults.
 *
 * @return array
 */
function frewa_settings() {
	$defaults = array(
		'moderation'        => 'open', // open | moderated.
		'bbox'              => array( -35.5, -26.0, 38.0, 64.0 ), // south, west, north, east: Africa and its islands.
		'map_center'        => array( -3.36, 29.33 ),
		'map_zoom'          => 11,
		'rate_limit'        => 20, // Submissions per hour per network address.
		'notify_emails'     => '',
		'licence'           => 'CC0 1.0',
		'citation'          => 'Citizen Science Africa (CSA), FreWA freshwater observations, citizenscienceafrica.org',
		'delete_on_uninstall' => 0,
	);
	$saved = get_option( 'frewa_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Statuses shown to the public.
 *
 * @return string[]
 */
function frewa_public_statuses() {
	$s = frewa_settings();
	return 'open' === $s['moderation'] ? array( 'validated', 'pending' ) : array( 'validated' );
}

/**
 * GMT MySQL datetime to ISO 8601 with Z.
 *
 * @param string|null $mysql_gmt Datetime string.
 * @return string|null
 */
function frewa_gmt_iso( $mysql_gmt ) {
	if ( empty( $mysql_gmt ) ) {
		return null;
	}
	$ts = strtotime( $mysql_gmt . ' UTC' );
	return $ts ? gmdate( 'Y-m-d\TH:i:s\Z', $ts ) : null;
}

/**
 * Validate and sanitise questionnaire input.
 *
 * @param array $input   Raw input.
 * @param bool  $partial True for updates: only supplied keys are checked; required keys may be absent.
 * @return array|WP_Error Clean column => value array.
 */
function frewa_validate( array $input, $partial = false ) {
	$fields   = frewa_fields();
	$clean    = array();
	$errors   = array();
	$settings = frewa_settings();

	foreach ( $fields as $key => $f ) {
		$present = array_key_exists( $key, $input );
		if ( $partial && ! $present ) {
			continue;
		}
		$raw = $present ? $input[ $key ] : null;
		if ( is_string( $raw ) ) {
			$raw = trim( $raw );
		}
		$empty = ( null === $raw || '' === $raw );

		if ( $empty ) {
			if ( ! empty( $f['required'] ) ) {
				/* translators: %s: field label */
				$errors[ $key ] = sprintf( __( '%s is required.', 'csa-frewa' ), $f['label'] );
			} else {
				$clean[ $key ] = null;
			}
			continue;
		}

		switch ( $f['type'] ) {
			case 'text':
			case 'textarea':
				$val = 'textarea' === $f['type'] ? sanitize_textarea_field( (string) $raw ) : sanitize_text_field( (string) $raw );
				$max = isset( $f['maxlength'] ) ? (int) $f['maxlength'] : 255;
				if ( mb_strlen( $val ) > $max ) {
					/* translators: 1: field label, 2: max characters */
					$errors[ $key ] = sprintf( __( '%1$s must be %2$d characters or fewer.', 'csa-frewa' ), $f['label'], $max );
					break;
				}
				$clean[ $key ] = $val;
				break;

			case 'number':
				if ( ! is_numeric( $raw ) ) {
					/* translators: %s: field label */
					$errors[ $key ] = sprintf( __( '%s must be a number.', 'csa-frewa' ), $f['label'] );
					break;
				}
				$num = ( 1 === ( $f['step'] ?? null ) ) ? (int) $raw : (float) $raw;
				if ( ( isset( $f['min'] ) && $num < $f['min'] ) || ( isset( $f['max'] ) && $num > $f['max'] ) ) {
					/* translators: %s: field label */
					$errors[ $key ] = sprintf( __( '%s is out of range.', 'csa-frewa' ), $f['label'] );
					break;
				}
				$clean[ $key ] = $num;
				break;

			case 'date':
				$d = DateTime::createFromFormat( '!Y-m-d', (string) $raw );
				if ( ! $d || $d->format( 'Y-m-d' ) !== $raw ) {
					$errors[ $key ] = __( 'Date must be in the form YYYY-MM-DD.', 'csa-frewa' );
					break;
				}
				// Allow one day of slack for time zones.
				if ( $d->getTimestamp() > time() + DAY_IN_SECONDS ) {
					$errors[ $key ] = __( 'Date cannot be in the future.', 'csa-frewa' );
					break;
				}
				if ( $d->format( 'Y' ) < 1990 ) {
					$errors[ $key ] = __( 'Date is too far in the past.', 'csa-frewa' );
					break;
				}
				$clean[ $key ] = $raw;
				break;

			case 'time':
				if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $raw ) ) {
					$errors[ $key ] = __( 'Time must be in the form HH:MM.', 'csa-frewa' );
					break;
				}
				$clean[ $key ] = strlen( $raw ) === 5 ? $raw . ':00' : $raw;
				break;

			case 'select':
			case 'radio':
				if ( ! isset( $f['options'][ (string) $raw ] ) ) {
					/* translators: %s: field label */
					$errors[ $key ] = sprintf( __( '%s has a value that is not allowed.', 'csa-frewa' ), $f['label'] );
					break;
				}
				$clean[ $key ] = (string) $raw;
				break;
		}
	}

	// Turbidity: a value is required when "Enter result" is chosen, and kept only then.
	if ( array_key_exists( 'turbidity', $clean ) || array_key_exists( 'turbidity_ntu', $clean ) ) {
		$choice = $clean['turbidity'] ?? ( $input['turbidity'] ?? null );
		if ( 'measured' === $choice ) {
			if ( ! isset( $clean['turbidity_ntu'] ) && ! isset( $errors['turbidity_ntu'] ) && ! $partial ) {
				/* translators: %s: field label */
				$errors['turbidity_ntu'] = sprintf( __( '%s is required.', 'csa-frewa' ), $fields['turbidity_ntu']['label'] );
			}
		} elseif ( array_key_exists( 'turbidity', $clean ) ) {
			$clean['turbidity_ntu'] = null;
		}
	}

	// Geographic check on the final coordinates.
	if ( isset( $clean['lat'], $clean['lng'] ) && ! isset( $errors['lat'] ) && ! isset( $errors['lng'] ) ) {
		list( $s, $w, $n, $e ) = array_map( 'floatval', $settings['bbox'] );
		if ( $clean['lat'] < $s || $clean['lat'] > $n || $clean['lng'] < $w || $clean['lng'] > $e ) {
			$errors['lat'] = __( 'The location is outside the area this platform covers. Check the coordinates (latitude is negative south of the equator).', 'csa-frewa' );
		}
		$clean['lat'] = round( $clean['lat'], 6 );
		$clean['lng'] = round( $clean['lng'], 6 );
	}

	if ( $errors ) {
		return new WP_Error( 'frewa_invalid', __( 'Some answers need correcting.', 'csa-frewa' ), array( 'status' => 400, 'fields' => $errors ) );
	}
	return $clean;
}

/**
 * Bounds of a class value.
 *
 * @param string $key  Field key.
 * @param string $code Stored class code.
 * @return array{0:float|null,1:float|null}|null
 */
function frewa_class_bounds( $key, $code ) {
	foreach ( frewa_schema() as $group ) {
		foreach ( $group['fields'] as $f ) {
			if ( $f['key'] === $key && isset( $f['classes'][ $code ] ) ) {
				return array( $f['classes'][ $code ][0], $f['classes'][ $code ][1] );
			}
		}
	}
	return null;
}

/**
 * Row as returned to the public: no tokens, review data or network data.
 *
 * @param array $row      Database row.
 * @param bool  $reviewer Include review fields.
 * @return array
 */
function frewa_format_row( array $row, $reviewer = false ) {
	$out = array(
		'id'       => (int) $row['id'],
		'status'   => $row['status'],
		'source'   => $row['source'],
		'created'  => frewa_gmt_iso( $row['created_at'] ),
		'modified' => frewa_gmt_iso( $row['updated_at'] ),
	);
	foreach ( frewa_fields() as $key => $f ) {
		$v = $row[ $key ] ?? null;
		if ( null !== $v && in_array( $f['type'], array( 'number' ), true ) ) {
			$v = ( 1 === ( $f['step'] ?? null ) ) ? (int) $v : (float) $v;
		}
		if ( 'obs_time' === $key && $v ) {
			$v = substr( $v, 0, 5 );
		}
		$out[ $key ] = $v;
	}
	$out['labels'] = array();
	foreach ( frewa_fields() as $key => $f ) {
		if ( isset( $f['options'] ) && null !== $out[ $key ] ) {
			$out['labels'][ $key ] = frewa_option_label( $key, $out[ $key ] );
		}
	}
	if ( 'measured' === $out['turbidity'] ) {
		$out['labels']['turbidity'] = null !== $out['turbidity_ntu'] ? number_format_i18n( $out['turbidity_ntu'], floor( $out['turbidity_ntu'] ) == $out['turbidity_ntu'] ? 0 : 1 ) : '';
	}
	$out['photo'] = null;
	if ( ! empty( $row['photo_id'] ) ) {
		$src = wp_get_attachment_image_src( (int) $row['photo_id'], 'large' );
		$thm = wp_get_attachment_image_src( (int) $row['photo_id'], 'medium' );
		if ( $src ) {
			$out['photo'] = array(
				'url'   => $src[0],
				'thumb' => $thm ? $thm[0] : $src[0],
			);
		}
	}
	if ( $reviewer ) {
		$out['client_id']   = $row['client_id'];
		$out['review_note'] = $row['review_note'];
		$out['reviewed_at'] = frewa_gmt_iso( $row['reviewed_at'] );
	}
	return $out;
}

/**
 * Stream rows as CSV.
 *
 * @param array  $rows     Database rows.
 * @param string $filename Download name.
 * @param bool   $reviewer Include status and review columns.
 */
function frewa_output_csv( array $rows, $filename, $reviewer = false ) {
	$settings = frewa_settings();
	$fields   = frewa_fields();

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel reads accents.

	$header = array( 'id', 'status' );
	foreach ( $fields as $key => $f ) {
		if ( isset( $f['classes'] ) ) {
			$unit     = $f['unit'] ?? '';
			$header[] = $key . '_class';
			$header[] = $key . '_lower_' . strtolower( str_replace( '/', '_per_', $unit ) );
			$header[] = $key . '_upper_' . strtolower( str_replace( '/', '_per_', $unit ) );
		} else {
			$header[] = $key;
		}
	}
	$header[] = 'photo_url';
	$header[] = 'source';
	$header[] = 'created_utc';
	$header[] = 'modified_utc';
	if ( $reviewer ) {
		$header[] = 'client_id';
		$header[] = 'review_note';
		$header[] = 'reviewed_utc';
	}
	$header[] = 'licence';
	$header[] = 'citation';
	fputcsv( $out, $header );

	foreach ( $rows as $row ) {
		$line = array( $row['id'], $row['status'] );
		foreach ( $fields as $key => $f ) {
			$v = $row[ $key ] ?? '';
			if ( 'turbidity' === $key && 'measured' === $v ) {
				// A reading, not a class: the value fills the class and both bounds.
				$n      = null !== $row['turbidity_ntu'] ? (float) $row['turbidity_ntu'] : '';
				$line[] = $n;
				$line[] = $n;
				$line[] = $n;
			} elseif ( isset( $f['classes'] ) ) {
				$b      = $v ? frewa_class_bounds( $key, $v ) : null;
				$line[] = $v ? frewa_option_label( $key, $v ) : '';
				$line[] = $b && null !== $b[0] ? $b[0] : '';
				$line[] = $b && null !== $b[1] ? $b[1] : '';
			} elseif ( isset( $f['options'] ) ) {
				$line[] = $v; // Codes are stable and language-neutral.
			} else {
				$line[] = frewa_csv_safe( $v );
			}
		}
		$line[] = ! empty( $row['photo_id'] ) ? wp_get_attachment_url( (int) $row['photo_id'] ) : '';
		$line[] = $row['source'];
		$line[] = frewa_gmt_iso( $row['created_at'] );
		$line[] = frewa_gmt_iso( $row['updated_at'] );
		if ( $reviewer ) {
			$line[] = $row['client_id'];
			$line[] = frewa_csv_safe( $row['review_note'] );
			$line[] = frewa_gmt_iso( $row['reviewed_at'] );
		}
		$line[] = $settings['licence'];
		$line[] = $settings['citation'];
		fputcsv( $out, $line );
	}
	fclose( $out );
	exit;
}

/**
 * Neutralise spreadsheet formula injection in free text.
 *
 * @param mixed $v Value.
 * @return mixed
 */
function frewa_csv_safe( $v ) {
	if ( is_string( $v ) && '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		// Negative numbers such as latitudes are numeric and left alone.
		if ( ! is_numeric( $v ) ) {
			return "'" . $v;
		}
	}
	return $v;
}
