<?php
/**
 * FreWA questionnaire definition.
 *
 * One place drives the form, server-side validation, the admin edit screen,
 * the records table and the CSV columns. To change a question, change it here.
 *
 * Field types: text, textarea, number, date, time, select, radio.
 * "classes" fields (nutrients, turbidity) carry lower and upper bounds so the
 * CSV can export bounds in separate columns and nobody reads a bound as a value.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the questionnaire as an ordered list of groups.
 *
 * @return array
 */
function frewa_schema() {
	// Cached per language, so a language switched mid-request gets its own labels.
	static $cache = array();
	$locale = frewa_current_lang();
	if ( isset( $cache[ $locale ] ) ) {
		return $cache[ $locale ];
	}

	$yes_no_unsure = array(
		'yes'    => __( 'Yes', 'csa-frewa' ),
		'no'     => __( 'No', 'csa-frewa' ),
		'unsure' => __( 'Not sure', 'csa-frewa' ),
	);

	$schema = array(
		array(
			'id'     => 'site',
			'title'  => __( 'Site', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'       => 'site_name',
					'type'      => 'text',
					'label'     => __( 'Site name', 'csa-frewa' ),
					'help'      => __( 'A short name others will recognise, for example "Ntahangwa at Gikungu".', 'csa-frewa' ),
					'required'  => true,
					'maxlength' => 120,
				),
				array(
					'key'      => 'water_body',
					'type'     => 'select',
					'label'    => __( 'Type of water body', 'csa-frewa' ),
					'required' => true,
					'options'  => array(
						'river'   => __( 'River', 'csa-frewa' ),
						'stream'  => __( 'Stream', 'csa-frewa' ),
						'lake'    => __( 'Lake', 'csa-frewa' ),
						'pond'    => __( 'Pond', 'csa-frewa' ),
						'canal'   => __( 'Canal or ditch', 'csa-frewa' ),
						'wetland' => __( 'Wetland', 'csa-frewa' ),
						'other'   => __( 'Other', 'csa-frewa' ),
					),
				),
			),
		),
		array(
			'id'     => 'location',
			'title'  => __( 'Location', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'      => 'lat',
					'type'     => 'number',
					'label'    => __( 'Latitude', 'csa-frewa' ),
					'required' => true,
					'step'     => 'any',
					'min'      => -90,
					'max'      => 90,
				),
				array(
					'key'      => 'lng',
					'type'     => 'number',
					'label'    => __( 'Longitude', 'csa-frewa' ),
					'required' => true,
					'step'     => 'any',
					'min'      => -180,
					'max'      => 180,
				),
				array(
					'key'   => 'gps_accuracy',
					'type'  => 'number',
					'label' => __( 'GPS accuracy (m)', 'csa-frewa' ),
					'step'  => 'any',
					'min'   => 0,
					'max'   => 100000,
				),
				array(
					'key'     => 'location_method',
					'type'    => 'select',
					'label'   => __( 'How was the location found?', 'csa-frewa' ),
					'options' => array(
						'gps' => __( 'Phone GPS', 'csa-frewa' ),
						'map' => __( 'Picked on the map', 'csa-frewa' ),
						'typed' => __( 'Typed in', 'csa-frewa' ),
					),
				),
			),
		),
		array(
			'id'     => 'when',
			'title'  => __( 'When and who', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'      => 'obs_date',
					'type'     => 'date',
					'label'    => __( 'Date', 'csa-frewa' ),
					'required' => true,
				),
				array(
					'key'   => 'obs_time',
					'type'  => 'time',
					'label' => __( 'Time', 'csa-frewa' ),
				),
				array(
					'key'   => 'participants',
					'type'  => 'number',
					'label' => __( 'Number of people taking part', 'csa-frewa' ),
					'step'  => 1,
					'min'   => 1,
					'max'   => 500,
				),
				array(
					'key'       => 'group_name',
					'type'      => 'text',
					'label'     => __( 'Group or campaign', 'csa-frewa' ),
					'help'      => __( 'Optional. A school, club or campaign name. Please do not enter personal names.', 'csa-frewa' ),
					'maxlength' => 120,
				),
			),
		),
		array(
			'id'     => 'ecology',
			'title'  => __( 'Ecology', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'     => 'algae',
					'type'    => 'radio',
					'label'   => __( 'Algae visible?', 'csa-frewa' ),
					'options' => array(
						'none'      => __( 'None', 'csa-frewa' ),
						'some'      => __( 'Some', 'csa-frewa' ),
						'abundant'  => __( 'Abundant', 'csa-frewa' ),
						'bloom'     => __( 'Bloom or scum on the surface', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'plants',
					'type'    => 'radio',
					'label'   => __( 'Floating or emergent plants (for example water hyacinth)?', 'csa-frewa' ),
					'options' => array(
						'none'     => __( 'None', 'csa-frewa' ),
						'some'     => __( 'Some', 'csa-frewa' ),
						'abundant' => __( 'Abundant', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'litter',
					'type'    => 'radio',
					'label'   => __( 'Litter in or beside the water?', 'csa-frewa' ),
					'options' => array(
						'none' => __( 'None', 'csa-frewa' ),
						'some' => __( 'Some', 'csa-frewa' ),
						'lots' => __( 'A lot', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'wildlife',
					'type'    => 'radio',
					'label'   => __( 'Fish, birds or other wildlife seen?', 'csa-frewa' ),
					'options' => $yes_no_unsure,
				),
				array(
					'key'     => 'odour',
					'type'    => 'radio',
					'label'   => __( 'Smell', 'csa-frewa' ),
					'options' => array(
						'none'    => __( 'None', 'csa-frewa' ),
						'earthy'  => __( 'Earthy', 'csa-frewa' ),
						'sewage'  => __( 'Sewage', 'csa-frewa' ),
						'chemical' => __( 'Chemical or oily', 'csa-frewa' ),
						'rotten'  => __( 'Rotten', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'colour',
					'type'    => 'radio',
					'label'   => __( 'Water colour', 'csa-frewa' ),
					'options' => array(
						'clear'  => __( 'Clear', 'csa-frewa' ),
						'green'  => __( 'Green', 'csa-frewa' ),
						'brown'  => __( 'Brown', 'csa-frewa' ),
						'grey'   => __( 'Grey', 'csa-frewa' ),
						'other'  => __( 'Other', 'csa-frewa' ),
					),
				),
			),
		),
		array(
			'id'     => 'hydrology',
			'title'  => __( 'Hydrology', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'     => 'flow',
					'type'    => 'radio',
					'label'   => __( 'Flow', 'csa-frewa' ),
					'options' => array(
						'still'    => __( 'Still', 'csa-frewa' ),
						'slow'     => __( 'Slow', 'csa-frewa' ),
						'moderate' => __( 'Moderate', 'csa-frewa' ),
						'fast'     => __( 'Fast', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'water_level',
					'type'    => 'radio',
					'label'   => __( 'Water level', 'csa-frewa' ),
					'options' => array(
						'low'      => __( 'Low', 'csa-frewa' ),
						'normal'   => __( 'Normal', 'csa-frewa' ),
						'high'     => __( 'High', 'csa-frewa' ),
						'flooding' => __( 'Flooding', 'csa-frewa' ),
					),
				),
				array(
					'key'     => 'rain_48h',
					'type'    => 'radio',
					'label'   => __( 'Rain in the past 48 hours?', 'csa-frewa' ),
					'options' => array(
						'none'  => __( 'None', 'csa-frewa' ),
						'light' => __( 'Light', 'csa-frewa' ),
						'heavy' => __( 'Heavy', 'csa-frewa' ),
						'unsure' => __( 'Not sure', 'csa-frewa' ),
					),
				),
			),
		),
		array(
			'id'     => 'nutrients',
			'title'  => __( 'Nutrients (test kit)', 'csa-frewa' ),
			'intro'  => __( 'Choose the colour class that matches the kit. Leave blank if not measured.', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'     => 'nitrate',
					'type'    => 'select',
					'label'   => __( 'Nitrate (NO3-N), mg/l', 'csa-frewa' ),
					'unit'    => 'mg/l',
					'classes' => array(
						'lt0.2'   => array( null, 0.2, __( 'below 0.2', 'csa-frewa' ) ),
						'0.2-0.5' => array( 0.2, 0.5, '0.2–0.5' ),
						'0.5-1'   => array( 0.5, 1, '0.5–1' ),
						'1-2'     => array( 1, 2, '1–2' ),
						'2-5'     => array( 2, 5, '2–5' ),
						'5-10'    => array( 5, 10, '5–10' ),
						'gt10'    => array( 10, null, __( 'above 10', 'csa-frewa' ) ),
					),
				),
				array(
					'key'     => 'phosphate',
					'type'    => 'select',
					'label'   => __( 'Phosphate (PO4-P), mg/l', 'csa-frewa' ),
					'unit'    => 'mg/l',
					'classes' => array(
						'lt0.02'    => array( null, 0.02, __( 'below 0.02', 'csa-frewa' ) ),
						'0.02-0.05' => array( 0.02, 0.05, '0.02–0.05' ),
						'0.05-0.1'  => array( 0.05, 0.1, '0.05–0.1' ),
						'0.1-0.2'   => array( 0.1, 0.2, '0.1–0.2' ),
						'0.2-0.5'   => array( 0.2, 0.5, '0.2–0.5' ),
						'0.5-1'     => array( 0.5, 1, '0.5–1' ),
						'gt1'       => array( 1, null, __( 'above 1', 'csa-frewa' ) ),
					),
				),
			),
		),
		array(
			'id'     => 'turbidity',
			'title'  => __( 'Turbidity', 'csa-frewa' ),
			'intro'  => __( 'Secchi tube, as in the FreshWater Watch app: choose below 14 or above 240, or enter the value you read on the tube.', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'     => 'turbidity',
					'type'    => 'radio',
					'label'   => __( 'Water quality: Secchi tube (turbidity), NTU', 'csa-frewa' ),
					'unit'    => 'NTU',
					// The FreshWater Watch Secchi tube reads below 14, above 240, or a value in between.
					'classes' => array(
						'lt14'     => array( null, 14, __( 'below 14', 'csa-frewa' ) ),
						'gt240'    => array( 240, null, __( 'above 240', 'csa-frewa' ) ),
						'measured' => array( null, null, __( 'Enter result', 'csa-frewa' ) ),
					),
				),
				array(
					'key'        => 'turbidity_ntu',
					'type'       => 'number',
					'label'      => __( 'Turbidity result, NTU', 'csa-frewa' ),
					'help'       => __( 'A value from 14 to 240, read on the tube.', 'csa-frewa' ),
					'step'       => 'any',
					'min'        => 14,
					'max'        => 240,
					'shown_when' => array( 'turbidity', 'measured' ),
				),
			),
		),
		array(
			'id'     => 'notes',
			'title'  => __( 'Photo and notes', 'csa-frewa' ),
			'fields' => array(
				array(
					'key'   => 'photo',
					'type'  => 'photo',
					'label' => __( 'Photo of the site', 'csa-frewa' ),
					'help'  => __( 'Photograph the water, not people. Location data are removed from the photo.', 'csa-frewa' ),
				),
				array(
					'key'       => 'notes',
					'type'      => 'textarea',
					'label'     => __( 'Notes', 'csa-frewa' ),
					'maxlength' => 1000,
				),
			),
		),
	);

	/**
	 * Filter the FreWA questionnaire. Changing keys after data exist needs a database migration.
	 */
	$cache[ $locale ] = apply_filters( 'frewa_schema', $schema );
	return $cache[ $locale ];
}

/**
 * Flat map of field key => field definition (excluding the photo).
 *
 * @return array
 */
function frewa_fields() {
	$out = array();
	foreach ( frewa_schema() as $group ) {
		foreach ( $group['fields'] as $field ) {
			if ( 'photo' === $field['type'] ) {
				continue;
			}
			if ( isset( $field['classes'] ) ) {
				$field['options'] = array();
				foreach ( $field['classes'] as $code => $c ) {
					$field['options'][ $code ] = $c[2];
				}
			}
			$out[ $field['key'] ] = $field;
		}
	}
	return $out;
}

/**
 * Human label for a stored option value.
 *
 * @param string $key   Field key.
 * @param mixed  $value Stored value.
 * @return string
 */
function frewa_option_label( $key, $value ) {
	$fields = frewa_fields();
	if ( null === $value || '' === $value ) {
		return '';
	}
	if ( isset( $fields[ $key ]['options'][ $value ] ) ) {
		return $fields[ $key ]['options'][ $value ];
	}
	return (string) $value;
}
