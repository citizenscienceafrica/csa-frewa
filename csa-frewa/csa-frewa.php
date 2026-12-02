<?php
/**
 * Plugin Name:       FreWA: Freshwater Observations
 * Plugin URI:        https://citizenscienceafrica.org/
 * Description:       Community freshwater monitoring for Citizen Science Africa: an offline-first observation form, a public map, a records table with CSV export, and a review queue.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Citizen Science Africa
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       csa-frewa
 * Domain Path:       /languages
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

define( 'FREWA_VERSION', '1.3.0' );
define( 'FREWA_FILE', __FILE__ );
define( 'FREWA_DIR', plugin_dir_path( __FILE__ ) );
define( 'FREWA_URL', plugin_dir_url( __FILE__ ) );

require_once FREWA_DIR . 'includes/schema.php';
require_once FREWA_DIR . 'includes/functions.php';
require_once FREWA_DIR . 'includes/class-frewa-db.php';
require_once FREWA_DIR . 'includes/class-frewa-rest.php';
require_once FREWA_DIR . 'includes/class-frewa-shortcodes.php';
require_once FREWA_DIR . 'includes/campaigns.php';

/**
 * Activation: table, reviewer role, daily digest.
 */
function frewa_activate() {
	FreWA_DB::install();

	add_role(
		'frewa_reviewer',
		__( 'FreWA reviewer', 'csa-frewa' ),
		array(
			'read'         => true,
			'frewa_review' => true,
			'upload_files' => true,
		)
	);
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'frewa_review' );
	}
	// The five CSA campaigns of October and November 2026 are published with the plugin. Skips any already present.
	if ( ! get_option( 'frewa_campaigns_imported' ) ) {
		frewa_import_campaigns();
		update_option( 'frewa_campaigns_imported', 1 );
	}
	if ( ! wp_next_scheduled( 'frewa_daily_digest' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 06:00' ), 'daily', 'frewa_daily_digest' );
	}
}
register_activation_hook( __FILE__, 'frewa_activate' );

function frewa_deactivate() {
	wp_clear_scheduled_hook( 'frewa_daily_digest' );
}
register_deactivation_hook( __FILE__, 'frewa_deactivate' );

/**
 * FreWA's own language: en, fr or rn.
 *
 * A visitor's choice from the FreWA language switcher travels in the URL (?frewa_lang=fr), so
 * page caches such as Flywheel's store one copy per language. Without a choice, FreWA follows
 * the site or page locale: any French locale gives fr; rn, rn_BI or run gives Kirundi.
 *
 * @return string
 */
function frewa_current_lang() {
	if ( ! is_admin() && isset( $_GET['frewa_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$l = sanitize_key( wp_unslash( $_GET['frewa_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $l, array( 'en', 'fr', 'rn' ), true ) ) {
			return $l;
		}
	}
	$locale = determine_locale();
	if ( 0 === strpos( $locale, 'fr' ) ) {
		return 'fr';
	}
	if ( in_array( strtok( $locale, '_' ), array( 'rn', 'run' ), true ) ) {
		return 'rn';
	}
	return 'en';
}

/**
 * Load the bundled French or Kirundi translation for FreWA's own text.
 * A translation installed in wp-content/languages/plugins/ for the site locale still takes precedence
 * when the visitor has not picked a language.
 */
function frewa_load_translations() {
	$lang  = frewa_current_lang();
	$files = array(
		'fr' => 'fr_FR',
		'rn' => 'rn_BI',
	);
	$picked = ! is_admin() && isset( $_GET['frewa_lang'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$global = WP_LANG_DIR . '/plugins/csa-frewa-' . determine_locale() . '.mo';
	if ( ! $picked && file_exists( $global ) ) {
		load_textdomain( 'csa-frewa', $global );
	} elseif ( isset( $files[ $lang ] ) ) {
		load_textdomain( 'csa-frewa', FREWA_DIR . 'languages/csa-frewa-' . $files[ $lang ] . '.mo', $files[ $lang ] );
	}
}

add_action( 'init', 'frewa_load_translations', 1 );
// Reload when a language plugin (Polylang, WPML) settles the language late, or the locale is switched.
foreach ( array( 'pll_language_defined', 'wpml_language_has_switched', 'change_locale' ) as $frewa_hook ) {
	add_action(
		$frewa_hook,
		function () {
			unload_textdomain( 'csa-frewa' );
			frewa_load_translations();
		}
	);
}

add_action(
	'plugins_loaded',
	function () {
		// Upgrade the table after a plugin update uploaded over the old one.
		if ( get_option( 'frewa_db_version' ) !== FreWA_DB::DB_VERSION ) {
			FreWA_DB::install();
		}
		FreWA_REST::init();
		FreWA_Shortcodes::init();
		if ( is_admin() ) {
			require_once FREWA_DIR . 'includes/class-frewa-admin.php';
			FreWA_Admin::init();
		}
	}
);

// The digest runs from cron, outside admin.
add_action(
	'frewa_daily_digest',
	function () {
		if ( ! class_exists( 'FreWA_Admin' ) ) {
			require_once FREWA_DIR . 'includes/class-frewa-admin.php';
			FreWA_Admin::digest();
		}
	},
	5
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=frewa-settings' ) ) . '">' . esc_html__( 'Settings', 'csa-frewa' ) . '</a>' );
		return $links;
	}
);
