<?php
/**
 * WordPress admin: review queue, edit screen, settings, import and export, daily digest.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class FreWA_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_frewa_review', array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_post_frewa_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_frewa_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_frewa_settings', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_frewa_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_frewa_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'frewa_daily_digest', array( __CLASS__, 'digest' ) );
	}

	public static function menu() {
		$pending = FreWA_DB::counts()['pending'];
		$bubble  = $pending ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $pending . '</span></span>' : '';
		add_menu_page( __( 'FreWA observations', 'csa-frewa' ), 'FreWA' . $bubble, 'frewa_review', 'frewa', array( __CLASS__, 'page_list' ), 'dashicons-location-alt', 26 );
		add_submenu_page( 'frewa', __( 'Observations', 'csa-frewa' ), __( 'Observations', 'csa-frewa' ), 'frewa_review', 'frewa', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'frewa', __( 'Add observation', 'csa-frewa' ), __( 'Add observation', 'csa-frewa' ), 'frewa_review', 'frewa-edit', array( __CLASS__, 'page_edit' ) );
		add_submenu_page( 'frewa', __( 'Import and export', 'csa-frewa' ), __( 'Import and export', 'csa-frewa' ), 'frewa_review', 'frewa-tools', array( __CLASS__, 'page_tools' ) );
		add_submenu_page( 'frewa', __( 'FreWA settings', 'csa-frewa' ), __( 'Settings', 'csa-frewa' ), 'manage_options', 'frewa-settings', array( __CLASS__, 'page_settings' ) );
	}

	protected static function redirect( $page, array $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function notices() {
		if ( empty( $_GET['page'] ) || 0 !== strpos( sanitize_key( $_GET['page'] ), 'frewa' ) || empty( $_GET['frewa_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$msgs = array(
			'reviewed' => __( 'Review saved.', 'csa-frewa' ),
			'saved'    => __( 'Observation saved.', 'csa-frewa' ),
			'deleted'  => __( 'Observation deleted.', 'csa-frewa' ),
			'settings' => __( 'Settings saved.', 'csa-frewa' ),
			'imported' => __( 'Campaign records imported.', 'csa-frewa' ),
			'bulk'     => __( 'Bulk action applied.', 'csa-frewa' ),
		);
		$key = sanitize_key( $_GET['frewa_msg'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$n   = isset( $_GET['n'] ) ? (int) $_GET['n'] : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $msgs[ $key ] ) ) {
			$text = $msgs[ $key ] . ( null !== $n ? ' (' . $n . ')' : '' );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
		if ( 'error' === $key && ! empty( $_GET['err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	/* ------------------------------------------------------------------ */
	/* List                                                                */
	/* ------------------------------------------------------------------ */

	public static function page_list() {
		$table = new FreWA_List_Table();
		$table->process_bulk_action();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'FreWA observations', 'csa-frewa' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=frewa-edit' ) ) . '">' . esc_html__( 'Add observation', 'csa-frewa' ) . '</a><hr class="wp-header-end">';
		$s = frewa_settings();
		echo '<p>' . esc_html( 'moderated' === $s['moderation'] ? __( 'Only validated observations are public. Check each pending record against the photo, the location and the kit classes before validating.', 'csa-frewa' ) : __( 'Open mode: pending observations are public with an "Unverified" label.', 'csa-frewa' ) ) . '</p>';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="frewa">';
		if ( ! empty( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( $_GET['status'] ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$table->search_box( __( 'Search', 'csa-frewa' ), 'frewa' );
		$table->display();
		echo '</form></div>';
	}

	public static function handle_review() {
		if ( ! current_user_can( 'frewa_review' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		$id     = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( $_REQUEST['status'] ) : '';
		check_admin_referer( 'frewa_review_' . $id );
		if ( $id && in_array( $status, FreWA_DB::STATUSES, true ) ) {
			self::set_status( $id, $status );
		}
		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'frewa_msg', 'reviewed', $back ? $back : admin_url( 'admin.php?page=frewa' ) ) );
		exit;
	}

	public static function set_status( $id, $status, $note = null ) {
		$data = array(
			'status'      => $status,
			'reviewed_by' => get_current_user_id(),
			'reviewed_at' => current_time( 'mysql', true ),
		);
		if ( null !== $note ) {
			$data['review_note'] = $note;
		}
		FreWA_DB::update( $id, $data );
		do_action( 'frewa_observation_reviewed', $id, $status );
	}

	public static function handle_delete() {
		$id = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
		check_admin_referer( 'frewa_delete_' . $id );
		if ( ! current_user_can( 'frewa_review' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		FreWA_DB::delete( $id );
		self::redirect( 'frewa', array( 'frewa_msg' => 'deleted' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Edit                                                                */
	/* ------------------------------------------------------------------ */

	public static function page_edit() {
		$id  = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$row = $id ? FreWA_DB::get( $id ) : null;
		if ( $id && ! $row ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Observation not found.', 'csa-frewa' ) . '</p></div>';
			return;
		}
		$errors = get_transient( 'frewa_edit_errors_' . get_current_user_id() );
		$posted = get_transient( 'frewa_edit_posted_' . get_current_user_id() );
		delete_transient( 'frewa_edit_errors_' . get_current_user_id() );
		delete_transient( 'frewa_edit_posted_' . get_current_user_id() );
		$values = is_array( $posted ) ? $posted : ( $row ? $row : array( 'obs_date' => current_time( 'Y-m-d' ) ) );

		echo '<div class="wrap"><h1>' . esc_html( $row ? sprintf( /* translators: %d id */ __( 'Observation %d', 'csa-frewa' ), $id ) : __( 'Add observation', 'csa-frewa' ) ) . '</h1>';
		if ( $errors ) {
			echo '<div class="notice notice-error"><ul>';
			foreach ( $errors as $e ) {
				echo '<li>' . esc_html( $e ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'frewa_save_' . $id );
		echo '<input type="hidden" name="action" value="frewa_save"><input type="hidden" name="id" value="' . (int) $id . '">';

		if ( $row ) {
			echo '<table class="form-table"><tr><th>' . esc_html__( 'Review', 'csa-frewa' ) . '</th><td>';
			echo '<select name="status">';
			foreach ( FreWA_DB::STATUSES as $st ) {
				echo '<option value="' . esc_attr( $st ) . '"' . selected( $row['status'], $st, false ) . '>' . esc_html( self::status_label( $st ) ) . '</option>';
			}
			echo '</select> ';
			echo '<p><label>' . esc_html__( 'Review note (internal)', 'csa-frewa' ) . '<br><textarea name="review_note" rows="2" cols="60">' . esc_textarea( (string) $row['review_note'] ) . '</textarea></label></p>';
			echo '<p class="description">' . esc_html( sprintf( /* translators: 1 source 2 date */ __( 'Source: %1$s. Received: %2$s UTC.', 'csa-frewa' ), $row['source'], $row['created_at'] ) ) . '</p>';
			if ( ! empty( $row['photo_id'] ) ) {
				echo '<p>' . wp_get_attachment_image( (int) $row['photo_id'], 'medium' ) . '</p>';
			}
			$osm = sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=16/%1$s/%2$s', rawurlencode( $row['lat'] ), rawurlencode( $row['lng'] ) );
			echo '<p><a href="' . esc_url( $osm ) . '" target="_blank" rel="noopener">' . esc_html__( 'Check the location on OpenStreetMap', 'csa-frewa' ) . '</a></p>';
			echo '</td></tr></table>';
		}

		foreach ( frewa_schema() as $group ) {
			echo '<h2>' . esc_html( $group['title'] ) . '</h2><table class="form-table">';
			foreach ( $group['fields'] as $f ) {
				if ( 'photo' === $f['type'] ) {
					continue;
				}
				$k   = $f['key'];
				$val = isset( $values[ $k ] ) ? (string) $values[ $k ] : '';
				if ( 'obs_time' === $k && $val ) {
					$val = substr( $val, 0, 5 );
				}
				echo '<tr><th><label for="frewa-' . esc_attr( $k ) . '">' . esc_html( $f['label'] ) . ( ! empty( $f['required'] ) ? ' *' : '' ) . '</label></th><td>';
				$opts = $f['options'] ?? null;
				if ( isset( $f['classes'] ) ) {
					$opts = wp_list_pluck( $f['classes'], 2 );
				}
				if ( $opts ) {
					echo '<select id="frewa-' . esc_attr( $k ) . '" name="f[' . esc_attr( $k ) . ']"><option value="">—</option>';
					foreach ( $opts as $ov => $ol ) {
						echo '<option value="' . esc_attr( $ov ) . '"' . selected( $val, (string) $ov, false ) . '>' . esc_html( $ol ) . '</option>';
					}
					echo '</select>';
				} elseif ( 'textarea' === $f['type'] ) {
					echo '<textarea id="frewa-' . esc_attr( $k ) . '" name="f[' . esc_attr( $k ) . ']" rows="4" cols="60">' . esc_textarea( $val ) . '</textarea>';
				} else {
					$type = in_array( $f['type'], array( 'number', 'date', 'time' ), true ) ? $f['type'] : 'text';
					$step = isset( $f['step'] ) ? ' step="' . esc_attr( $f['step'] ) . '"' : '';
					echo '<input class="regular-text" type="' . esc_attr( $type ) . '" id="frewa-' . esc_attr( $k ) . '" name="f[' . esc_attr( $k ) . ']" value="' . esc_attr( $val ) . '"' . $step . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</td></tr>';
			}
			echo '</table>';
		}
		submit_button( $row ? __( 'Save observation', 'csa-frewa' ) : __( 'Add observation', 'csa-frewa' ) );
		echo '</form>';
		if ( $row ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=frewa_delete&id=' . $id ), 'frewa_delete_' . $id );
			echo '<p><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( $del ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this observation permanently?', 'csa-frewa' ) ) . '\');">' . esc_html__( 'Delete permanently', 'csa-frewa' ) . '</a></p>';
		}
		echo '</div>';
	}

	public static function handle_save() {
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		check_admin_referer( 'frewa_save_' . $id );
		if ( ! current_user_can( 'frewa_review' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		$input = isset( $_POST['f'] ) && is_array( $_POST['f'] ) ? wp_unslash( $_POST['f'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$clean = frewa_validate( $input );
		if ( is_wp_error( $clean ) ) {
			set_transient( 'frewa_edit_errors_' . get_current_user_id(), array_values( $clean->get_error_data()['fields'] ), 60 );
			set_transient( 'frewa_edit_posted_' . get_current_user_id(), $input, 60 );
			self::redirect( 'frewa-edit', $id ? array( 'id' => $id ) : array() );
		}
		if ( $id ) {
			FreWA_DB::update( $id, $clean );
			$status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : '';
			$note   = isset( $_POST['review_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['review_note'] ) ) : null;
			$row    = FreWA_DB::get( $id );
			if ( in_array( $status, FreWA_DB::STATUSES, true ) && ( $status !== $row['status'] || $note !== $row['review_note'] ) ) {
				self::set_status( $id, $status, $note );
			}
		} else {
			$clean['client_id']   = 'admin-' . wp_generate_uuid4();
			$clean['source']      = 'admin';
			$clean['status']      = 'validated';
			$clean['reviewed_by'] = get_current_user_id();
			$clean['reviewed_at'] = current_time( 'mysql', true );
			$id                   = FreWA_DB::insert( $clean );
		}
		self::redirect( 'frewa-edit', array( 'id' => $id, 'frewa_msg' => 'saved' ) );
	}

	public static function status_label( $s ) {
		$l = array(
			'pending'   => __( 'Pending', 'csa-frewa' ),
			'validated' => __( 'Validated', 'csa-frewa' ),
			'rejected'  => __( 'Rejected', 'csa-frewa' ),
		);
		return $l[ $s ] ?? $s;
	}

	/* ------------------------------------------------------------------ */
	/* Tools                                                               */
	/* ------------------------------------------------------------------ */

	public static function page_tools() {
		$imported = (int) get_option( 'frewa_campaigns_imported', 0 );
		echo '<div class="wrap"><h1>' . esc_html__( 'Import and export', 'csa-frewa' ) . '</h1>';

		echo '<h2>' . esc_html__( 'Export', 'csa-frewa' ) . '</h2>';
		echo '<p>' . esc_html__( 'All records, every status, with review columns. For the public file, use the Download CSV link on the records page.', 'csa-frewa' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=frewa_export' ), 'frewa_export' ) ) . '">' . esc_html__( 'Download full CSV', 'csa-frewa' ) . '</a></p>';

		echo '<h2>' . esc_html__( 'CSA campaigns, October and November 2026', 'csa-frewa' ) . '</h2>';
		echo '<p>' . esc_html__( 'Imports the five FreshWater Watch campaigns on the Ntahangwa, Lake Tanganyika at Gatumba and the Rusizi as validated records. Running it again skips records already present.', 'csa-frewa' ) . '</p>';
		if ( $imported ) {
			echo '<p><em>' . esc_html__( 'Already imported.', 'csa-frewa' ) . '</em></p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'frewa_import' );
		echo '<input type="hidden" name="action" value="frewa_import">';
		submit_button( __( 'Import CSA campaigns', 'csa-frewa' ), 'secondary' );
		echo '</form></div>';
	}

	public static function handle_import() {
		check_admin_referer( 'frewa_import' );
		if ( ! current_user_can( 'frewa_review' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		$n = frewa_import_campaigns();
		update_option( 'frewa_campaigns_imported', 1 );
		self::redirect( 'frewa-tools', array( 'frewa_msg' => 'imported', 'n' => $n ) );
	}

	public static function handle_export() {
		check_admin_referer( 'frewa_export' );
		if ( ! current_user_can( 'frewa_review' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		$res = FreWA_DB::query(
			array(
				'statuses' => FreWA_DB::STATUSES,
				'orderby'  => 'obs_date',
				'order'    => 'ASC',
				'limit'    => 100000,
			)
		);
		frewa_output_csv( $res['rows'], 'frewa-all-' . gmdate( 'Y-m-d' ) . '.csv', true );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public static function page_settings() {
		$s = frewa_settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'FreWA settings', 'csa-frewa' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'frewa_settings' );
		echo '<input type="hidden" name="action" value="frewa_settings"><table class="form-table">';

		echo '<tr><th>' . esc_html__( 'Publication', 'csa-frewa' ) . '</th><td>';
		echo '<label><input type="radio" name="moderation" value="moderated"' . checked( $s['moderation'], 'moderated', false ) . '> ' . esc_html__( 'Moderated: only validated records are public', 'csa-frewa' ) . '</label><br>';
		echo '<label><input type="radio" name="moderation" value="open"' . checked( $s['moderation'], 'open', false ) . '> ' . esc_html__( 'Open: new records are public at once, labelled "Unverified", until a reviewer validates them (default)', 'csa-frewa' ) . '</label></td></tr>';

		$b = $s['bbox'];
		echo '<tr><th>' . esc_html__( 'Accepted area', 'csa-frewa' ) . '</th><td>';
		foreach ( array( __( 'South', 'csa-frewa' ), __( 'West', 'csa-frewa' ), __( 'North', 'csa-frewa' ), __( 'East', 'csa-frewa' ) ) as $i => $lab ) {
			echo '<label>' . esc_html( $lab ) . ' <input type="number" step="any" name="bbox[' . (int) $i . ']" value="' . esc_attr( $b[ $i ] ) . '" style="width:7em"></label> ';
		}
		echo '<p class="description">' . esc_html__( 'Decimal degrees. Submissions outside this box are refused. The default is a box around Africa and its islands, from Cape Verde to Mauritius; as a box it also takes in southern Europe and Arabia.', 'csa-frewa' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Map start view', 'csa-frewa' ) . '</th><td>';
		echo '<label>' . esc_html__( 'Latitude', 'csa-frewa' ) . ' <input type="number" step="any" name="map_center[0]" value="' . esc_attr( $s['map_center'][0] ) . '" style="width:7em"></label> ';
		echo '<label>' . esc_html__( 'Longitude', 'csa-frewa' ) . ' <input type="number" step="any" name="map_center[1]" value="' . esc_attr( $s['map_center'][1] ) . '" style="width:7em"></label> ';
		echo '<label>' . esc_html__( 'Zoom', 'csa-frewa' ) . ' <input type="number" min="3" max="18" name="map_zoom" value="' . esc_attr( $s['map_zoom'] ) . '" style="width:5em"></label></td></tr>';

		echo '<tr><th><label for="frewa-rl">' . esc_html__( 'Submissions per hour per network', 'csa-frewa' ) . '</label></th><td><input id="frewa-rl" type="number" min="0" name="rate_limit" value="' . esc_attr( $s['rate_limit'] ) . '" style="width:6em"><p class="description">' . esc_html__( 'A school group on one connection may need more. 0 turns the limit off.', 'csa-frewa' ) . '</p></td></tr>';

		echo '<tr><th><label for="frewa-ne">' . esc_html__( 'Extra addresses for the daily pending digest', 'csa-frewa' ) . '</label></th><td><input id="frewa-ne" class="regular-text" type="text" name="notify_emails" value="' . esc_attr( $s['notify_emails'] ) . '"><p class="description">' . esc_html__( 'Comma-separated. Administrators and users with the FreWA reviewer role receive it already.', 'csa-frewa' ) . '</p></td></tr>';

		echo '<tr><th><label for="frewa-lic">' . esc_html__( 'Licence', 'csa-frewa' ) . '</label></th><td><input id="frewa-lic" class="regular-text" type="text" name="licence" value="' . esc_attr( $s['licence'] ) . '"></td></tr>';
		echo '<tr><th><label for="frewa-cit">' . esc_html__( 'Citation', 'csa-frewa' ) . '</label></th><td><input id="frewa-cit" class="large-text" type="text" name="citation" value="' . esc_attr( $s['citation'] ) . '"></td></tr>';

		echo '<tr><th>' . esc_html__( 'Uninstall', 'csa-frewa' ) . '</th><td><label><input type="checkbox" name="delete_on_uninstall" value="1"' . checked( $s['delete_on_uninstall'], 1, false ) . '> ' . esc_html__( 'Delete all observations and photos when the plugin is deleted', 'csa-frewa' ) . '</label></td></tr>';

		echo '</table>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Shortcodes', 'csa-frewa' ) . '</h2><ul style="list-style:disc;margin-left:2em">';
		echo '<li><code>[frewa_form]</code> ' . esc_html__( 'observation form with offline outbox', 'csa-frewa' ) . '</li>';
		echo '<li><code>[frewa_map height="520"]</code> ' . esc_html__( 'public map', 'csa-frewa' ) . '</li>';
		echo '<li><code>[frewa_records per_page="25"]</code> ' . esc_html__( 'records table and CSV download', 'csa-frewa' ) . '</li>';
		echo '<li><code>[frewa_stats]</code> ' . esc_html__( 'headline figures', 'csa-frewa' ) . '</li>';
		echo '<li><code>[frewa_latest count="3"]</code> ' . esc_html__( 'latest observations as cards', 'csa-frewa' ) . '</li>';
		echo '</ul></div>';
	}

	public static function handle_settings() {
		check_admin_referer( 'frewa_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'csa-frewa' ) );
		}
		$p   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$cur = frewa_settings();
		$new = array(
			'moderation'          => ( isset( $p['moderation'] ) && 'open' === $p['moderation'] ) ? 'open' : 'moderated',
			'bbox'                => $cur['bbox'],
			'map_center'          => $cur['map_center'],
			'map_zoom'            => isset( $p['map_zoom'] ) ? max( 3, min( 18, (int) $p['map_zoom'] ) ) : $cur['map_zoom'],
			'rate_limit'          => isset( $p['rate_limit'] ) ? max( 0, (int) $p['rate_limit'] ) : $cur['rate_limit'],
			'notify_emails'       => isset( $p['notify_emails'] ) ? implode( ', ', array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $p['notify_emails'] ) ) ) ) ) : '',
			'licence'             => isset( $p['licence'] ) ? sanitize_text_field( $p['licence'] ) : $cur['licence'],
			'citation'            => isset( $p['citation'] ) ? sanitize_text_field( $p['citation'] ) : $cur['citation'],
			'delete_on_uninstall' => empty( $p['delete_on_uninstall'] ) ? 0 : 1,
		);
		if ( isset( $p['bbox'] ) && is_array( $p['bbox'] ) && 4 === count( $p['bbox'] ) ) {
			$b = array_map( 'floatval', array_values( $p['bbox'] ) );
			if ( $b[0] < $b[2] && $b[1] < $b[3] && $b[0] >= -90 && $b[2] <= 90 && $b[1] >= -180 && $b[3] <= 180 ) {
				$new['bbox'] = $b;
			}
		}
		if ( isset( $p['map_center'] ) && is_array( $p['map_center'] ) && 2 === count( $p['map_center'] ) ) {
			$new['map_center'] = array_map( 'floatval', array_values( $p['map_center'] ) );
		}
		update_option( 'frewa_settings', $new );
		self::redirect( 'frewa-settings', array( 'frewa_msg' => 'settings' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Daily digest                                                        */
	/* ------------------------------------------------------------------ */

	public static function digest() {
		$pending = FreWA_DB::counts()['pending'];
		if ( ! $pending ) {
			return;
		}
		$to = array();
		// Everyone who can review: the FreWA reviewer role and administrators.
		foreach ( get_users( array( 'capability' => 'frewa_review', 'fields' => array( 'user_email' ) ) ) as $u ) {
			$to[] = $u->user_email;
		}
		$extra = frewa_settings()['notify_emails'];
		if ( $extra ) {
			$to = array_merge( $to, array_map( 'trim', explode( ',', $extra ) ) );
		}
		$to = array_unique( array_filter( $to, 'is_email' ) );
		if ( ! $to ) {
			$to = array( get_option( 'admin_email' ) );
		}
		/* translators: %d: number of observations */
		$subject = sprintf( _n( 'FreWA: %d observation awaiting review', 'FreWA: %d observations awaiting review', $pending, 'csa-frewa' ), $pending );
		$body    = $subject . "\n\n" . admin_url( 'admin.php?page=frewa&status=pending' ) . "\n";
		wp_mail( $to, $subject, $body );
	}
}

/**
 * Review table.
 */
class FreWA_List_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'observation',
				'plural'   => 'observations',
				'ajax'     => false,
			)
		);
	}

	protected function current_status() {
		$s = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $s, array_merge( FreWA_DB::STATUSES, array( 'all' ) ), true ) ? $s : 'pending';
	}

	protected function get_views() {
		$counts  = FreWA_DB::counts();
		$current = $this->current_status();
		$views   = array();
		$all     = array_sum( $counts );
		foreach ( array_merge( FreWA_DB::STATUSES, array( 'all' ) ) as $s ) {
			$n           = 'all' === $s ? $all : $counts[ $s ];
			$label       = 'all' === $s ? __( 'All', 'csa-frewa' ) : FreWA_Admin::status_label( $s );
			$url         = add_query_arg( array( 'page' => 'frewa', 'status' => $s ), admin_url( 'admin.php' ) );
			$views[ $s ] = sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>', esc_url( $url ), $current === $s ? ' class="current" aria-current="page"' : '', esc_html( $label ), (int) $n );
		}
		return $views;
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'site_name'  => __( 'Site', 'csa-frewa' ),
			'obs_date'   => __( 'Date', 'csa-frewa' ),
			'water_body' => __( 'Water body', 'csa-frewa' ),
			'nutrients'  => __( 'Nitrate / phosphate, mg/l', 'csa-frewa' ),
			'location'   => __( 'Location', 'csa-frewa' ),
			'photo'      => __( 'Photo', 'csa-frewa' ),
			'status'     => __( 'Status', 'csa-frewa' ),
			'created_at' => __( 'Received (UTC)', 'csa-frewa' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'site_name'  => array( 'site_name', false ),
			'obs_date'   => array( 'obs_date', true ),
			'created_at' => array( 'created_at', true ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'validate' => __( 'Validate', 'csa-frewa' ),
			'reject'   => __( 'Reject', 'csa-frewa' ),
			'pending'  => __( 'Return to pending', 'csa-frewa' ),
			'delete'   => __( 'Delete permanently', 'csa-frewa' ),
		);
	}

	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! $action || empty( $_REQUEST['ids'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'bulk-observations' );
		if ( ! current_user_can( 'frewa_review' ) ) {
			return;
		}
		$ids = array_map( 'intval', (array) $_REQUEST['ids'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$map = array(
			'validate' => 'validated',
			'reject'   => 'rejected',
			'pending'  => 'pending',
		);
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				FreWA_DB::delete( $id );
			} elseif ( isset( $map[ $action ] ) ) {
				FreWA_Admin::set_status( $id, $map[ $action ] );
			}
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( /* translators: %d count */ __( 'Bulk action applied to %d observations.', 'csa-frewa' ), count( $ids ) ) ) . '</p></div>';
	}

	public function prepare_items() {
		$per     = 30;
		$page    = $this->get_pagenum();
		$status  = $this->current_status();
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification
		$order   = isset( $_GET['order'] ) ? sanitize_key( $_GET['order'] ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification
		$res     = FreWA_DB::query(
			array(
				'statuses' => 'all' === $status ? FreWA_DB::STATUSES : array( $status ),
				'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
				'orderby'  => $orderby,
				'order'    => $order,
				'limit'    => $per,
				'offset'   => ( $page - 1 ) * $per,
			)
		);
		$this->items           = $res['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $res['total'],
				'per_page'    => $per,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No observations here.', 'csa-frewa' );
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . (int) $item['id'] . '">';
	}

	protected function column_site_name( $item ) {
		$edit    = admin_url( 'admin.php?page=frewa-edit&id=' . (int) $item['id'] );
		$actions = array( 'edit' => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Open', 'csa-frewa' ) . '</a>' );
		foreach ( array( 'validated' => __( 'Validate', 'csa-frewa' ), 'rejected' => __( 'Reject', 'csa-frewa' ) ) as $st => $lab ) {
			if ( $item['status'] !== $st ) {
				$url            = wp_nonce_url( admin_url( 'admin-post.php?action=frewa_review&status=' . $st . '&id=' . (int) $item['id'] ), 'frewa_review_' . (int) $item['id'] );
				$actions[ $st ] = '<a href="' . esc_url( $url ) . '">' . esc_html( $lab ) . '</a>';
			}
		}
		$sub = $item['group_name'] ? '<br><span class="description">' . esc_html( $item['group_name'] ) . '</span>' : '';
		return '<strong><a href="' . esc_url( $edit ) . '">' . esc_html( $item['site_name'] ) . '</a></strong>' . $sub . $this->row_actions( $actions );
	}

	protected function column_nutrients( $item ) {
		$n = frewa_option_label( 'nitrate', $item['nitrate'] );
		$p = frewa_option_label( 'phosphate', $item['phosphate'] );
		return esc_html( ( $n ? $n : '—' ) . ' / ' . ( $p ? $p : '—' ) );
	}

	protected function column_location( $item ) {
		$osm = sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=16/%1$s/%2$s', rawurlencode( $item['lat'] ), rawurlencode( $item['lng'] ) );
		$acc = $item['gps_accuracy'] ? ' ±' . round( (float) $item['gps_accuracy'] ) . ' m' : '';
		return '<a href="' . esc_url( $osm ) . '" target="_blank" rel="noopener">' . esc_html( round( (float) $item['lat'], 5 ) . ', ' . round( (float) $item['lng'], 5 ) ) . '</a>' . esc_html( $acc );
	}

	protected function column_photo( $item ) {
		return $item['photo_id'] ? wp_get_attachment_image( (int) $item['photo_id'], array( 60, 60 ) ) : '—';
	}

	protected function column_status( $item ) {
		return esc_html( FreWA_Admin::status_label( $item['status'] ) );
	}

	protected function column_water_body( $item ) {
		return esc_html( frewa_option_label( 'water_body', $item['water_body'] ) );
	}

	protected function column_default( $item, $col ) {
		return esc_html( (string) ( $item[ $col ] ?? '' ) );
	}
}
