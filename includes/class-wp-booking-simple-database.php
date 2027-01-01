<?php
/**
 * Database class for handling booking data
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Database Class
 */
class WP_Booking_Simple_Database {

	/**
	 * Table name for bookings.
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Table name for the per-booking change history.
	 *
	 * @var string
	 */
	private $history_table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->table_name    = $wpdb->prefix . 'wpbsl_bookings';
		$this->history_table = $wpdb->prefix . 'wpbsl_booking_history';
	}

	/**
	 * Create database tables.
	 */
	public function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// dbDelta parses the table name with `|CREATE TABLE ([^ ]*)|`, so an
		// `IF NOT EXISTS` here would make it read the table as "IF" and skip
		// the column diff entirely, silently breaking every schema upgrade.
		// dbDelta is already idempotent, and needs two spaces after
		// `PRIMARY KEY` to recognise the primary key definition.
		$sql = "CREATE TABLE {$this->table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			booking_token varchar(64) NOT NULL,
			first_name varchar(100) NOT NULL,
			last_name varchar(100) NOT NULL,
			email varchar(255) NOT NULL,
			phone varchar(50) DEFAULT NULL,
			check_in date NOT NULL,
			check_out date NOT NULL,
			adults int(11) NOT NULL DEFAULT 1,
			kids int(11) NOT NULL DEFAULT 0,
			child_groups text DEFAULT NULL,
			owner varchar(100) DEFAULT NULL,
			visitors_welcome tinyint(1) NOT NULL DEFAULT 0,
			total_price decimal(10,2) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			payment_status varchar(20) NOT NULL DEFAULT 'unpaid',
			payment_method varchar(20) DEFAULT NULL,
			amount_paid decimal(10,2) NOT NULL DEFAULT 0,
			paid_on date DEFAULT NULL,
			notes text DEFAULT NULL,
			nightly_guests text DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY booking_token (booking_token),
			KEY check_in (check_in),
			KEY check_out (check_out),
			KEY status (status)
		) $charset_collate;";

		$history_sql = "CREATE TABLE {$this->history_table} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			booking_id bigint(20) NOT NULL,
			changed_at datetime DEFAULT CURRENT_TIMESTAMP,
			changed_by varchar(150) DEFAULT NULL,
			changes longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY booking_id (booking_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		dbDelta( $history_sql );

		$this->ensure_columns();
	}

	/**
	 * Add columns introduced after the initial schema if they are missing.
	 *
	 * dbDelta does not reliably alter existing tables on every database
	 * backend (notably SQLite), so we add the newer columns explicitly.
	 */
	private function ensure_columns() {
		global $wpdb;

		$existing = $wpdb->get_col( "DESCRIBE {$this->table_name}", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( empty( $existing ) ) {
			return;
		}

		$columns = array(
			'owner'            => 'varchar(100) DEFAULT NULL',
			'visitors_welcome' => 'tinyint(1) NOT NULL DEFAULT 0',
			'payment_status'   => "varchar(20) NOT NULL DEFAULT 'unpaid'",
			'payment_method'   => 'varchar(20) DEFAULT NULL',
			'amount_paid'      => 'decimal(10,2) NOT NULL DEFAULT 0',
			'paid_on'          => 'date DEFAULT NULL',
			'nightly_guests'   => 'text DEFAULT NULL',
			'child_groups'     => 'text DEFAULT NULL',
		);

		foreach ( $columns as $name => $definition ) {
			if ( ! in_array( $name, $existing, true ) ) {
				$wpdb->query( "ALTER TABLE {$this->table_name} ADD COLUMN {$name} {$definition}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * Get table name.
	 *
	 * @return string
	 */
	public function get_table_name() {
		return $this->table_name;
	}

	/**
	 * Insert a new booking.
	 *
	 * @param array $data Booking data.
	 * @return int|false Booking ID on success, false on failure.
	 */
	public function insert_booking( $data ) {
		global $wpdb;

		$defaults = array(
			'booking_token' => $this->generate_token(),
			'first_name'     => '',
			'last_name'      => '',
			'email'          => '',
			'phone'          => '',
			'check_in'       => '',
			'check_out'      => '',
			'adults'         => 1,
			'kids'           => 0,
			'owner'          => '',
			'visitors_welcome' => 0,
			'total_price'    => 0,
			'status'         => 'pending',
			'payment_status' => 'unpaid',
			'payment_method' => '',
			'amount_paid'    => 0,
			'paid_on'        => null,
			'notes'          => '',
			'child_groups'   => '',
			'nightly_guests' => '',
		);

		$data = wp_parse_args( $data, $defaults );

		// Keep the value order aligned with the format specifiers below.
		$data = array(
			'booking_token'    => $data['booking_token'],
			'first_name'       => $data['first_name'],
			'last_name'        => $data['last_name'],
			'email'            => $data['email'],
			'phone'            => $data['phone'],
			'check_in'         => $data['check_in'],
			'check_out'        => $data['check_out'],
			'adults'           => $data['adults'],
			'kids'             => $data['kids'],
			'owner'            => $data['owner'],
			'visitors_welcome' => $data['visitors_welcome'],
			'total_price'      => $data['total_price'],
			'status'           => $data['status'],
			'payment_status'   => $data['payment_status'],
			'payment_method'   => $data['payment_method'],
			'amount_paid'      => $data['amount_paid'],
			'paid_on'          => $data['paid_on'] ? $data['paid_on'] : null,
			'notes'            => $data['notes'],
			'child_groups'     => $data['child_groups'],
			'nightly_guests'   => $data['nightly_guests'],
		);

		$result = $wpdb->insert(
			$this->table_name,
			$data,
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%f', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s' )
		);

		if ( $result ) {
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Get booking by ID.
	 *
	 * @param int $id Booking ID.
	 * @return object|null
	 */
	public function get_booking( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table_name} WHERE id = %d", $id ) );
	}

	/**
	 * Get booking by token.
	 *
	 * @param string $token Booking token.
	 * @return object|null
	 */
	public function get_booking_by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table_name} WHERE booking_token = %s", $token ) );
	}

	/**
	 * Update booking.
	 *
	 * @param int   $id Booking ID.
	 * @param array $data Booking data.
	 * @return bool
	 */
	public function update_booking( $id, $data ) {
		global $wpdb;

		// Define format for each field.
		$formats = array();
		foreach ( $data as $key => $value ) {
			if ( in_array( $key, array( 'adults', 'kids', 'visitors_welcome' ), true ) ) {
				$formats[ $key ] = '%d';
			} elseif ( in_array( $key, array( 'total_price', 'amount_paid' ), true ) ) {
				$formats[ $key ] = '%f';
			} else {
				$formats[ $key ] = '%s';
			}
		}

		$result = $wpdb->update(
			$this->table_name,
			$data,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Delete booking.
	 *
	 * @param int $id Booking ID.
	 * @return bool
	 */
	public function delete_booking( $id ) {
		global $wpdb;
		$wpdb->delete( $this->history_table, array( 'booking_id' => $id ), array( '%d' ) );
		return $wpdb->delete( $this->table_name, array( 'id' => $id ), array( '%d' ) ) !== false;
	}

	/**
	 * Record a set of field changes for a booking.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param array  $changes    Map of field => array( 'from' => ..., 'to' => ... ).
	 * @param string $changed_by Who made the change (display name or label).
	 * @return int|false
	 */
	public function insert_history( $booking_id, $changes, $changed_by = '' ) {
		global $wpdb;

		if ( empty( $changes ) ) {
			return false;
		}

		$result = $wpdb->insert(
			$this->history_table,
			array(
				'booking_id' => $booking_id,
				'changed_at' => current_time( 'mysql' ),
				'changed_by' => $changed_by,
				'changes'    => wp_json_encode( $changes ),
			),
			array( '%d', '%s', '%s', '%s' )
		);

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Get the change history for a booking, newest first.
	 *
	 * @param int $booking_id Booking ID.
	 * @return array
	 */
	public function get_history( $booking_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->history_table} WHERE booking_id = %d ORDER BY id DESC", $booking_id ) );
	}

	/**
	 * Get all bookings.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public function get_bookings( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'   => '',
			'date_from' => '',
			'date_to'   => '',
			'orderby'   => 'created_at',
			'order'     => 'DESC',
			'limit'     => -1,
		);

		$args = wp_parse_args( $args, $defaults );

		$where = array( '1=1' );

		if ( ! empty( $args['status'] ) ) {
			$where[] = $wpdb->prepare( "status = %s", $args['status'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[] = $wpdb->prepare( "check_in >= %s", $args['date_from'] );
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[] = $wpdb->prepare( "check_out <= %s", $args['date_to'] );
		}

		$where_clause = implode( ' AND ', $where );
		$orderby      = sanitize_sql_orderby( $args['orderby'] . ' ' . $args['order'] );
		$limit        = $args['limit'] > 0 ? $wpdb->prepare( "LIMIT %d", $args['limit'] ) : '';

		$sql = "SELECT * FROM {$this->table_name} WHERE {$where_clause} ORDER BY {$orderby} {$limit}";

		return $wpdb->get_results( $sql );
	}

	/**
	 * Bookings that are not over: requests, and those added after a given one.
	 *
	 * @param int    $seen  Booking id.
	 * @param string $today Today (Y-m-d).
	 * @return array
	 */
	public function get_open_since( $seen, $today ) {
		global $wpdb;

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT id, first_name, last_name, check_in, check_out, status FROM {$this->table_name} WHERE status != 'cancelled' AND check_out >= %s AND ( status = 'pending' OR id > %d ) ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$today,
				$seen
			)
		);
	}

	/**
	 * Get bookings for calendar view.
	 *
	 * @param string $start_date Start date (Y-m-d).
	 * @param string $end_date End date (Y-m-d).
	 * @return array
	 */
	public function get_bookings_for_calendar( $start_date, $end_date ) {
		global $wpdb;

		$sql = $wpdb->prepare(
			"SELECT * FROM {$this->table_name} 
			WHERE status != 'cancelled' 
			AND (
				(check_in <= %s AND check_out >= %s) OR
				(check_in BETWEEN %s AND %s) OR
				(check_out BETWEEN %s AND %s)
			)
			ORDER BY check_in ASC",
			$end_date,
			$start_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date
		);

		return $wpdb->get_results( $sql );
	}

	/**
	 * Check if dates are available.
	 *
	 * @param string $check_in Check-in date (Y-m-d).
	 * @param string $check_out Check-out date (Y-m-d).
	 * @param int    $exclude_id Booking ID to exclude.
	 * @return bool
	 */
	public function is_available( $check_in, $check_out, $exclude_id = 0 ) {
		global $wpdb;

		$exclude = $exclude_id > 0 ? $wpdb->prepare( "AND id != %d", $exclude_id ) : '';

		$sql = $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table_name} 
			WHERE status != 'cancelled' 
			AND (
				(check_in < %s AND check_out > %s) OR
				(check_in < %s AND check_out > %s) OR
				(check_in >= %s AND check_out <= %s)
			)
			{$exclude}",
			$check_out,
			$check_in,
			$check_in,
			$check_out,
			$check_in,
			$check_out
		);

		$count = $wpdb->get_var( $sql );

		// Events of imported calendars block dates like a booking does.
		if ( 0 == $count && class_exists( 'WP_Booking_Simple_Ical' ) && WP_Booking_Simple_Ical::overlaps( $check_in, $check_out ) ) {
			return false;
		}

		return $count == 0;
	}

	/**
	 * Take the booking lock (MySQL named lock, waits up to 5 seconds).
	 *
	 * @return bool Whether the lock was taken.
	 */
	public function lock() {
		global $wpdb;

		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $this->lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Release the booking lock.
	 */
	public function unlock() {
		global $wpdb;

		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Lock name, unique per site table.
	 *
	 * @return string
	 */
	private function lock_name() {
		return substr( 'wpbsl_' . $this->table_name, 0, 60 );
	}

	/**
	 * Generate unique booking token.
	 *
	 * @return string
	 */
	private function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}
}

