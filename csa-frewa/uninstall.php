<?php
/**
 * Uninstall: removes data only if the setting asks for it.
 *
 * @package CSA_FreWA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$frewa_settings = get_option( 'frewa_settings', array() );

remove_role( 'frewa_reviewer' );
$frewa_admin = get_role( 'administrator' );
if ( $frewa_admin ) {
	$frewa_admin->remove_cap( 'frewa_review' );
}
wp_clear_scheduled_hook( 'frewa_daily_digest' );

if ( ! empty( $frewa_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	$frewa_ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_frewa_observation'" );
	foreach ( $frewa_ids as $frewa_id ) {
		wp_delete_attachment( (int) $frewa_id, true );
	}
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}frewa_observations" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'frewa_settings' );
	delete_option( 'frewa_db_version' );
	delete_option( 'frewa_campaigns_imported' );
}
