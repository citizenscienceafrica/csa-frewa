<?php
/**
 * Storage for FreWA observations: one custom table.
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

class FreWA_DB {

	const DB_VERSION = '1.1.0';

	/** Statuses an observation can hold. */
	const STATUSES = array( 'pending', 'validated', 'rejected' );

	/**
	 * Table name with prefix.
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'frewa_observations';
	}

	/**
	 * Create or upgrade the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id varchar(64) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  site_name varchar(120) NOT NULL,
  water_body varchar(20) NOT NULL,
  lat decimal(9,6) NOT NULL,
  lng decimal(9,6) NOT NULL,
  gps_accuracy float NULL,
  location_method varchar(10) NULL,
  obs_date date NOT NULL,
  obs_time time NULL,
  participants smallint(5) unsigned NULL,
  group_name varchar(120) NULL,
  algae varchar(20) NULL,
  plants varchar(20) NULL,
  litter varchar(20) NULL,
  wildlife varchar(20) NULL,
  odour varchar(20) NULL,
  colour varchar(20) NULL,
  flow varchar(20) NULL,
  water_level varchar(20) NULL,
  rain_48h varchar(20) NULL,
  nitrate varchar(20) NULL,
  phosphate varchar(20) NULL,
  turbidity varchar(20) NULL,
  turbidity_ntu float NULL,
  notes text NULL,
  photo_id bigint(20) unsigned NULL,
  source varchar(20) NOT NULL DEFAULT 'form',
  edit_token_hash varchar(255) NULL,
  review_note text NULL,
  reviewed_by bigint(20) unsigned NULL,
  reviewed_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY client_id (client_id),
  KEY status (status),
  KEY obs_date (obs_date)
) {$charset};";

		dbDelta( $sql );
		update_option( 'frewa_db_version', self::DB_VERSION );
	}

	/**
	 * Data columns that come from the questionnaire.
	 *
	 * @return string[]
	 */
	public static function data_columns() {
		return array_keys( frewa_fields() );
	}

	/**
	 * Get one row by id.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $row ?: null;
	}

	/**
	 * Get one row by client id.
	 *
	 * @param string $client_id Client-generated id.
	 * @return array|null
	 */
	public static function get_by_client_id( $client_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE client_id = %s', $client_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $row ?: null;
	}

	/**
	 * Insert a row. $data must already be validated.
	 *
	 * @param array $data Column => value.
	 * @return int|false New id.
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$now                = current_time( 'mysql', true );
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$ok                 = $wpdb->insert( self::table(), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Row id.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Delete a row and its photo.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		if ( ! empty( $row['photo_id'] ) ) {
			wp_delete_attachment( (int) $row['photo_id'], true );
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/**
	 * Query rows.
	 *
	 * @param array $args statuses, search, water_body, from, to, orderby, order, limit, offset.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'statuses'   => array( 'validated' ),
				'search'     => '',
				'water_body' => '',
				'from'       => '',
				'to'         => '',
				'orderby'    => 'obs_date',
				'order'      => 'DESC',
				'limit'      => 1000,
				'offset'     => 0,
			)
		);

		$where  = array( '1=1' );
		$params = array();

		$statuses = array_values( array_intersect( (array) $args['statuses'], self::STATUSES ) );
		if ( empty( $statuses ) ) {
			$statuses = array( 'validated' );
		}
		$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
		$params  = array_merge( $params, $statuses );

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(site_name LIKE %s OR group_name LIKE %s OR notes LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $args['water_body'] ) {
			$where[]  = 'water_body = %s';
			$params[] = $args['water_body'];
		}
		if ( '' !== $args['from'] ) {
			$where[]  = 'obs_date >= %s';
			$params[] = $args['from'];
		}
		if ( '' !== $args['to'] ) {
			$where[]  = 'obs_date <= %s';
			$params[] = $args['to'];
		}

		$allowed_orderby = array( 'obs_date', 'site_name', 'created_at', 'id', 'status', 'water_body' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'obs_date';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$table     = self::table();
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params ) );
		$sql   = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( (int) $args['limit'], (int) $args['offset'] ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Count by status.
	 *
	 * @return array status => count
	 */
	public static function counts() {
		global $wpdb;
		$out = array_fill_keys( self::STATUSES, 0 );
		$res = $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . self::table() . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $res as $r ) {
			$out[ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Summary figures for the public stats block.
	 *
	 * @param string[] $statuses Statuses counted as public.
	 * @return array
	 */
	public static function stats( array $statuses ) {
		global $wpdb;
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS observations, COUNT(DISTINCT site_name) AS sites, COALESCE(SUM(participants),0) AS participants, MAX(obs_date) AS last_date, MIN(obs_date) AS first_date FROM {$table} WHERE status IN ({$in})",
				$statuses
			),
			ARRAY_A
		);
		$last_received = $wpdb->get_var( "SELECT MAX(created_at) FROM {$table} WHERE source = 'form'" );
		// phpcs:enable
		return array(
			'observations'  => (int) $row['observations'],
			'sites'         => (int) $row['sites'],
			'participants'  => (int) $row['participants'],
			'first_date'    => $row['first_date'],
			'last_date'     => $row['last_date'],
			'last_received' => frewa_gmt_iso( $last_received ),
		);
	}
}
