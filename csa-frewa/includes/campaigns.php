<?php
/**
 * The five CSA FreshWater Watch campaigns of October and November 2026.
 *
 * Nutrients are protocol classes. Ecological, hydrological and optical
 * readings stay in the FreshWater Watch forms and are not repeated here.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return array[]
 */
function frewa_campaign_records() {
	return array(
		array(
			'client_id'    => 'csa-campaign-2026-1',
			'site_name'    => 'Ntahangwa at Gikungu',
			'water_body'   => 'river',
			'lat'          => -3.37714,
			'lng'          => 29.39606,
			'obs_date'     => '2026-10-25',
			'participants' => 8,
			'group_name'   => 'CSA campaign 1 (training day)',
			'nitrate'      => 'lt0.2',
			'phosphate'    => 'lt0.02',
		),
		array(
			'client_id'    => 'csa-campaign-2026-2',
			'site_name'    => 'Ntahangwa at the Pont de la République',
			'water_body'   => 'river',
			'lat'          => -3.374,
			'lng'          => 29.388,
			'obs_date'     => '2026-11-01',
			'participants' => 5,
			'group_name'   => 'CSA campaign 2',
			'nitrate'      => '0.2-0.5',
			'phosphate'    => 'lt0.02',
		),
		array(
			'client_id'    => 'csa-campaign-2026-3',
			'site_name'    => 'Ntahangwa near the mouth',
			'water_body'   => 'river',
			'lat'          => -3.370611,
			'lng'          => 29.350528,
			'obs_date'     => '2026-11-08',
			'participants' => 6,
			'group_name'   => 'CSA campaign 3',
			'nitrate'      => '0.2-0.5',
			'phosphate'    => '0.02-0.05',
			'notes'        => 'About 1 km short of the mouth, which is on private land.',
		),
		array(
			'client_id'    => 'csa-campaign-2026-4',
			'site_name'    => 'Lake Tanganyika at Smart, Gatumba',
			'water_body'   => 'lake',
			'lat'          => -3.337086,
			'lng'          => 29.252943,
			'obs_date'     => '2026-11-15',
			'participants' => 5,
			'group_name'   => 'CSA campaign 4',
			'nitrate'      => '0.2-0.5',
			'phosphate'    => '0.05-0.1',
			'notes'        => 'Water level on this date is the baseline for later measurements of change.',
		),
		array(
			'client_id'    => 'csa-campaign-2026-5',
			'site_name'    => 'Rusizi upstream of the Pont de Kinyinya',
			'water_body'   => 'river',
			'lat'          => -3.338212,
			'lng'          => 29.273783,
			'obs_date'     => '2026-11-20',
			'participants' => 2,
			'group_name'   => 'CSA campaign 5',
			'nitrate'      => '0.2-0.5',
			'phosphate'    => '0.02-0.05',
		),
	);
}

/**
 * Insert campaign records that are not yet present.
 *
 * @return int Number inserted.
 */
function frewa_import_campaigns() {
	$n = 0;
	foreach ( frewa_campaign_records() as $rec ) {
		if ( FreWA_DB::get_by_client_id( $rec['client_id'] ) ) {
			continue;
		}
		$client_id = $rec['client_id'];
		unset( $rec['client_id'] );
		$clean = frewa_validate( $rec );
		if ( is_wp_error( $clean ) ) {
			continue;
		}
		$clean['client_id']   = $client_id;
		$clean['status']      = 'validated';
		$clean['source']      = 'import';
		$clean['reviewed_by'] = get_current_user_id();
		$clean['reviewed_at'] = current_time( 'mysql', true );
		if ( FreWA_DB::insert( $clean ) ) {
			++$n;
		}
	}
	return $n;
}
