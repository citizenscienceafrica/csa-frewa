<?php
/**
 * REST API: /wp-json/frewa/v1/...
 *
 * Anonymous visitors can read public records and submit new ones. A device
 * that created a record holds a secret edit token and can correct or delete
 * that record while it is still pending. Reviewers (capability frewa_review)
 * can do anything.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

class FreWA_REST {

	const NS = 'frewa/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/observations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_items' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'per_page'   => array( 'type' => 'integer', 'default' => 500, 'minimum' => 1, 'maximum' => 2000 ),
						'page'       => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'orderby'    => array( 'type' => 'string', 'default' => 'obs_date', 'enum' => array( 'obs_date', 'created_at', 'site_name' ) ),
						'order'      => array( 'type' => 'string', 'default' => 'desc', 'enum' => array( 'asc', 'desc' ) ),
						'search'     => array( 'type' => 'string', 'default' => '' ),
						'water_body' => array( 'type' => 'string', 'default' => '' ),
						'from'       => array( 'type' => 'string', 'default' => '', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$' ),
						'to'         => array( 'type' => 'string', 'default' => '', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_item' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			self::NS,
			'/observations/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_item' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'PATCH, PUT',
					'callback'            => array( __CLASS__, 'update_item' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_item' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/observations/(?P<id>\d+)/photo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_photo' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);

		register_rest_route(
			self::NS,
			'/device-status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'device_status' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'export' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Tell page caches (Flywheel's included) not to store API answers.
	 */
	public static function no_cache( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::NS ) && $response instanceof WP_REST_Response ) {
			$response->header( 'Cache-Control', 'no-cache, must-revalidate, max-age=0' );
		}
		return $response;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_reviewer() {
		return current_user_can( 'frewa_review' );
	}

	public static function hash_token( $token ) {
		return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) );
	}

	/**
	 * Does the request carry the edit token for this row?
	 */
	public static function token_matches( array $row, WP_REST_Request $request ) {
		$token = (string) $request->get_header( 'x_frewa_token' );
		if ( '' === $token || empty( $row['edit_token_hash'] ) ) {
			return false;
		}
		return hash_equals( $row['edit_token_hash'], self::hash_token( $token ) );
	}

	/**
	 * Permission: reviewer, or device token while the record is pending.
	 */
	public static function can_edit( WP_REST_Request $request ) {
		if ( self::is_reviewer() ) {
			return true;
		}
		$row = FreWA_DB::get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'frewa_not_found', __( 'Observation not found.', 'csa-frewa' ), array( 'status' => 404 ) );
		}
		if ( ! self::token_matches( $row, $request ) ) {
			return new WP_Error( 'frewa_forbidden', __( 'Only the device that submitted this observation, or a reviewer, can change it.', 'csa-frewa' ), array( 'status' => 403 ) );
		}
		if ( 'pending' !== $row['status'] ) {
			return new WP_Error( 'frewa_locked', __( 'This observation has been reviewed and can no longer be changed from the device. Please contact CSA.', 'csa-frewa' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Simple per-address hourly limit. Addresses are hashed and never stored with records.
	 */
	protected static function rate_limited() {
		if ( self::is_reviewer() ) {
			return false;
		}
		$limit = (int) frewa_settings()['rate_limit'];
		if ( $limit <= 0 ) {
			return false;
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'frewa_rl_' . substr( hash_hmac( 'sha256', $ip . gmdate( 'YmdH' ), wp_salt( 'nonce' ) ), 0, 32 );
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return true;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Endpoints                                                           */
	/* ------------------------------------------------------------------ */

	public static function list_items( WP_REST_Request $request ) {
		$per  = (int) $request['per_page'];
		$page = (int) $request['page'];
		$res  = FreWA_DB::query(
			array(
				'statuses'   => frewa_public_statuses(),
				'search'     => (string) $request['search'],
				'water_body' => (string) $request['water_body'],
				'from'       => (string) $request['from'],
				'to'         => (string) $request['to'],
				'orderby'    => (string) $request['orderby'],
				'order'      => (string) $request['order'],
				'limit'      => $per,
				'offset'     => ( $page - 1 ) * $per,
			)
		);
		$items = array_map( 'frewa_format_row', $res['rows'] );
		$resp  = rest_ensure_response( $items );
		$resp->header( 'X-WP-Total', (string) $res['total'] );
		$resp->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $res['total'] / $per ) ) );
		return $resp;
	}

	public static function get_item( WP_REST_Request $request ) {
		$row = FreWA_DB::get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'frewa_not_found', __( 'Observation not found.', 'csa-frewa' ), array( 'status' => 404 ) );
		}
		$visible = in_array( $row['status'], frewa_public_statuses(), true ) || self::is_reviewer() || self::token_matches( $row, $request );
		if ( ! $visible ) {
			return new WP_Error( 'frewa_not_found', __( 'Observation not found.', 'csa-frewa' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( frewa_format_row( $row, self::is_reviewer() ) );
	}

	public static function create_item( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'frewa_bad_request', __( 'Expected a JSON body.', 'csa-frewa' ), array( 'status' => 400 ) );
		}

		// Honeypot: real people never see or fill this field.
		if ( ! empty( $body['website'] ) ) {
			return new WP_Error( 'frewa_rejected', __( 'Submission rejected.', 'csa-frewa' ), array( 'status' => 400 ) );
		}

		$client_id = isset( $body['client_id'] ) ? (string) $body['client_id'] : '';
		$token     = (string) $request->get_header( 'x_frewa_token' );
		if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $client_id ) ) {
			return new WP_Error( 'frewa_bad_request', __( 'Missing or invalid client_id.', 'csa-frewa' ), array( 'status' => 400 ) );
		}
		if ( strlen( $token ) < 20 || strlen( $token ) > 200 ) {
			return new WP_Error( 'frewa_bad_request', __( 'Missing or invalid edit token.', 'csa-frewa' ), array( 'status' => 400 ) );
		}

		// Idempotency: a retry of an upload that already succeeded returns the same record.
		$existing = FreWA_DB::get_by_client_id( $client_id );
		if ( $existing ) {
			if ( self::token_matches( $existing, $request ) ) {
				$resp = rest_ensure_response( frewa_format_row( $existing ) );
				$resp->set_status( 200 );
				return $resp;
			}
			return new WP_Error( 'frewa_conflict', __( 'This client_id is already in use.', 'csa-frewa' ), array( 'status' => 409 ) );
		}

		if ( self::rate_limited() ) {
			return new WP_Error( 'frewa_rate_limited', __( 'Too many submissions from this network in the past hour. Your observation is kept on this device and will be sent later.', 'csa-frewa' ), array( 'status' => 429 ) );
		}

		$clean = frewa_validate( $body );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$clean['client_id']       = $client_id;
		$clean['edit_token_hash'] = self::hash_token( $token );
		$clean['status']          = 'pending';
		$clean['source']          = 'form';

		$id = FreWA_DB::insert( $clean );
		if ( ! $id ) {
			// A parallel retry may have inserted it a moment ago.
			$existing = FreWA_DB::get_by_client_id( $client_id );
			if ( $existing && self::token_matches( $existing, $request ) ) {
				return rest_ensure_response( frewa_format_row( $existing ) );
			}
			return new WP_Error( 'frewa_db', __( 'The observation could not be saved. Please try again later.', 'csa-frewa' ), array( 'status' => 500 ) );
		}

		do_action( 'frewa_observation_created', $id );

		$resp = rest_ensure_response( frewa_format_row( FreWA_DB::get( $id ) ) );
		$resp->set_status( 201 );
		return $resp;
	}

	public static function update_item( WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'frewa_bad_request', __( 'Expected a JSON body.', 'csa-frewa' ), array( 'status' => 400 ) );
		}
		$clean = frewa_validate( $body, true );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( self::is_reviewer() && isset( $body['status'] ) && in_array( $body['status'], FreWA_DB::STATUSES, true ) ) {
			$clean['status']      = $body['status'];
			$clean['reviewed_by'] = get_current_user_id();
			$clean['reviewed_at'] = current_time( 'mysql', true );
			if ( isset( $body['review_note'] ) ) {
				$clean['review_note'] = sanitize_textarea_field( (string) $body['review_note'] );
			}
		}
		if ( $clean ) {
			FreWA_DB::update( $id, $clean );
		}
		return rest_ensure_response( frewa_format_row( FreWA_DB::get( $id ), self::is_reviewer() ) );
	}

	public static function delete_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		FreWA_DB::delete( $id );
		return rest_ensure_response( array( 'deleted' => true, 'id' => $id ) );
	}

	/**
	 * Photo upload: multipart field "photo". Re-encoded as JPEG, at most 1600 px,
	 * which drops all embedded metadata including GPS.
	 */
	public static function upload_photo( WP_REST_Request $request ) {
		$id  = (int) $request['id'];
		$row = FreWA_DB::get( $id );

		if ( self::rate_limited() ) {
			return new WP_Error( 'frewa_rate_limited', __( 'Too many uploads from this network in the past hour.', 'csa-frewa' ), array( 'status' => 429 ) );
		}

		$files = $request->get_file_params();
		if ( empty( $files['photo'] ) || ! empty( $files['photo']['error'] ) ) {
			return new WP_Error( 'frewa_no_file', __( 'No photo received.', 'csa-frewa' ), array( 'status' => 400 ) );
		}
		$file = $files['photo'];
		if ( $file['size'] > 8 * MB_IN_BYTES ) {
			return new WP_Error( 'frewa_too_big', __( 'The photo is larger than 8 MB.', 'csa-frewa' ), array( 'status' => 413 ) );
		}
		$info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return new WP_Error( 'frewa_not_image', __( 'The file is not a JPEG, PNG or WebP image.', 'csa-frewa' ), array( 'status' => 415 ) );
		}

		$jpeg = self::reencode( $file['tmp_name'], $info['mime'] );
		if ( is_wp_error( $jpeg ) ) {
			return $jpeg;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$dir_filter = function ( $dirs ) {
			$dirs['subdir'] = '/frewa';
			$dirs['path']   = $dirs['basedir'] . '/frewa';
			$dirs['url']    = $dirs['baseurl'] . '/frewa';
			return $dirs;
		};
		add_filter( 'upload_dir', $dir_filter );
		$name   = 'frewa-' . $id . '-' . wp_generate_password( 8, false ) . '.jpg';
		$upload = wp_upload_bits( $name, null, $jpeg );
		remove_filter( 'upload_dir', $dir_filter );

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'frewa_upload', $upload['error'], array( 'status' => 500 ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				/* translators: %d: observation id */
				'post_title'     => sprintf( __( 'FreWA observation %d', 'csa-frewa' ), $id ),
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return new WP_Error( 'frewa_upload', __( 'The photo could not be stored.', 'csa-frewa' ), array( 'status' => 500 ) );
		}
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		update_post_meta( $attachment_id, '_frewa_observation', $id );

		if ( ! empty( $row['photo_id'] ) ) {
			wp_delete_attachment( (int) $row['photo_id'], true );
		}
		FreWA_DB::update( $id, array( 'photo_id' => $attachment_id ) );

		return rest_ensure_response( frewa_format_row( FreWA_DB::get( $id ), self::is_reviewer() ) );
	}

	/**
	 * Re-encode an image as JPEG (max 1600 px), applying EXIF orientation and dropping metadata.
	 *
	 * @return string|WP_Error JPEG bytes.
	 */
	protected static function reencode( $path, $mime ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return new WP_Error( 'frewa_no_gd', __( 'The server cannot process images (GD missing).', 'csa-frewa' ), array( 'status' => 500 ) );
		}
		$img = @imagecreatefromstring( file_get_contents( $path ) ); // phpcs:ignore
		if ( ! $img ) {
			return new WP_Error( 'frewa_not_image', __( 'The image could not be read.', 'csa-frewa' ), array( 'status' => 415 ) );
		}
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $path ); // phpcs:ignore
			$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
			if ( 3 === $o ) {
				$img = imagerotate( $img, 180, 0 );
			} elseif ( 6 === $o ) {
				$img = imagerotate( $img, -90, 0 );
			} elseif ( 8 === $o ) {
				$img = imagerotate( $img, 90, 0 );
			}
		}
		$w   = imagesx( $img );
		$h   = imagesy( $img );
		$max = 1600;
		if ( $w > $max || $h > $max ) {
			$scale = $max / max( $w, $h );
			$nw    = (int) round( $w * $scale );
			$nh    = (int) round( $h * $scale );
			$dst   = imagecreatetruecolor( $nw, $nh );
			imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
			imagecopyresampled( $dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h );
			imagedestroy( $img );
			$img = $dst;
		} elseif ( 'image/jpeg' !== $mime ) {
			// Flatten transparency onto white.
			$dst = imagecreatetruecolor( $w, $h );
			imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
			imagecopy( $dst, $img, 0, 0, 0, 0, $w, $h );
			imagedestroy( $img );
			$img = $dst;
		}
		ob_start();
		imagejpeg( $img, null, 82 );
		$bytes = ob_get_clean();
		imagedestroy( $img );
		return $bytes;
	}

	/**
	 * Status of records held by a device: body {items: [{client_id, token}]}.
	 */
	public static function device_status( WP_REST_Request $request ) {
		$items = $request->get_json_params()['items'] ?? array();
		$out   = array();
		foreach ( array_slice( (array) $items, 0, 200 ) as $it ) {
			$cid = isset( $it['client_id'] ) ? (string) $it['client_id'] : '';
			$tok = isset( $it['token'] ) ? (string) $it['token'] : '';
			if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $cid ) ) {
				continue;
			}
			$row = FreWA_DB::get_by_client_id( $cid );
			if ( ! $row || empty( $row['edit_token_hash'] ) || ! hash_equals( $row['edit_token_hash'], self::hash_token( $tok ) ) ) {
				$out[ $cid ] = array( 'status' => 'unknown' );
				continue;
			}
			$out[ $cid ] = array(
				'id'     => (int) $row['id'],
				'status' => $row['status'],
				'photo'  => ! empty( $row['photo_id'] ),
			);
		}
		return rest_ensure_response( $out );
	}

	public static function stats() {
		$stats            = FreWA_DB::stats( frewa_public_statuses() );
		$stats['pending'] = FreWA_DB::counts()['pending'];
		$stats['moderation'] = frewa_settings()['moderation'];
		return rest_ensure_response( $stats );
	}

	/**
	 * CSV of public records. Reviewers can add ?status=all.
	 */
	public static function export( WP_REST_Request $request ) {
		$statuses = frewa_public_statuses();
		$reviewer = false;
		if ( 'all' === $request['status'] && self::is_reviewer() ) {
			$statuses = FreWA_DB::STATUSES;
			$reviewer = true;
		}
		$res = FreWA_DB::query(
			array(
				'statuses' => $statuses,
				'orderby'  => 'obs_date',
				'order'    => 'ASC',
				'limit'    => 100000,
			)
		);
		frewa_output_csv( $res['rows'], 'frewa-observations-' . gmdate( 'Y-m-d' ) . '.csv', $reviewer );
	}
}
