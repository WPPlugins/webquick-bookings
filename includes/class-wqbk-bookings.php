<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- these classes are the data layer for the plugin's own tables.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- SQL fragments are assembled only from fixed strings and %s/%d placeholders.

/**
 * Booking records and their lifecycle.
 *
 * Statuses
 *  pending          Created, waiting for an online payment to finish (short hold).
 *  awaiting_payment Bank transfer chosen, waiting for the money (longer hold).
 *  confirmed        Paid or manually confirmed.
 *  cancelled        Released, no longer blocks dates.
 */
class Wqbk_Bookings {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wqbk_bookings';
	}

	public static function statuses() {
		return array(
			'pending'          => __( 'Pending', 'webquick-bookings' ),
			'awaiting_payment' => __( 'Awaiting payment', 'webquick-bookings' ),
			'confirmed'        => __( 'Confirmed', 'webquick-bookings' ),
			'cancelled'        => __( 'Cancelled', 'webquick-bookings' ),
		);
	}

	public static function payment_statuses() {
		return array(
			'unpaid'   => __( 'Unpaid', 'webquick-bookings' ),
			'paid'     => __( 'Paid', 'webquick-bookings' ),
			'failed'   => __( 'Failed', 'webquick-bookings' ),
			'refunded' => __( 'Refunded', 'webquick-bookings' ),
		);
	}

	public static function generate_reference() {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$ref = 'BK';
			for ( $i = 0; $i < 6; $i++ ) {
				$ref .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
			}
		} while ( self::get_by_reference( $ref ) );
		return $ref;
	}

	/**
	 * SQL fragment (with placeholders) for bookings that currently block availability.
	 *
	 * @return array { 0: string SQL, 1: array parameters }
	 */
	public static function active_clause() {
		$hold_min   = max( 1, (int) Wqbk_Settings::get( 'hold_minutes' ) );
		$bank_hours = max( 0, (int) Wqbk_Settings::get( 'bank_hold_hours' ) );

		$sql    = "(status = 'confirmed' OR (status = 'pending' AND created_at >= %s)";
		$params = array( gmdate( 'Y-m-d H:i:s', time() - ( $hold_min * 60 ) ) );

		if ( $bank_hours > 0 ) {
			$sql     .= " OR (status = 'awaiting_payment' AND created_at >= %s)";
			$params[] = gmdate( 'Y-m-d H:i:s', time() - ( $bank_hours * 3600 ) );
		} else {
			$sql .= " OR status = 'awaiting_payment'";
		}

		return array( $sql . ')', $params );
	}

	/**
	 * Insert a booking. Data must already be validated.
	 *
	 * @return object|WP_Error The new booking row.
	 */
	public static function create( array $d ) {
		global $wpdb;

		$now = current_time( 'mysql', true );
		$row = array(
			'reference'      => self::generate_reference(),
			'service_id'     => absint( $d['service_id'] ),
			'check_in'       => $d['check_in'],
			'check_out'      => $d['check_out'],
			'nights'         => absint( $d['nights'] ),
			'guests'         => max( 1, absint( $d['guests'] ) ),
			'units'          => 1,
			'customer_name'  => sanitize_text_field( $d['customer_name'] ),
			'customer_email' => sanitize_email( $d['customer_email'] ),
			'customer_phone' => sanitize_text_field( isset( $d['customer_phone'] ) ? $d['customer_phone'] : '' ),
			'total'          => round( (float) $d['total'], 2 ),
			'currency'       => Wqbk_Settings::get( 'currency_code' ),
			'status'         => isset( $d['status'] ) && isset( self::statuses()[ $d['status'] ] ) ? $d['status'] : 'pending',
			'payment_method' => isset( $d['payment_method'] ) ? sanitize_key( $d['payment_method'] ) : '',
			'payment_status' => isset( $d['payment_status'] ) && isset( self::payment_statuses()[ $d['payment_status'] ] ) ? $d['payment_status'] : 'unpaid',
			'transaction_id' => '',
			'custom_data'    => wp_json_encode( isset( $d['custom_data'] ) ? $d['custom_data'] : array() ),
			'notes'          => isset( $d['notes'] ) ? sanitize_textarea_field( $d['notes'] ) : '',
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		if ( false === $wpdb->insert( self::table(), $row ) ) {
			return new WP_Error( 'wqbk_db', __( 'The booking could not be saved. Please try again.', 'webquick-bookings' ) );
		}

		$booking = self::get( (int) $wpdb->insert_id );
		if ( empty( $d['defer_events'] ) ) {
			do_action( 'wqbk_booking_created', $booking );
		}
		return $booking;
	}

	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $id ) ) );
	}

	public static function get_by_reference( $ref ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE reference = %s', $table, $ref ) );
	}

	private static function build_where( array $args, array &$params ) {
		global $wpdb;
		$where = array( '1=1' );

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['statuses'] ) && is_array( $args['statuses'] ) ) {
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $args['statuses'] ), '%s' ) ) . ')';
			foreach ( $args['statuses'] as $s ) {
				$params[] = $s;
			}
		}
		if ( ! empty( $args['service_id'] ) ) {
			$where[]  = 'service_id = %d';
			$params[] = absint( $args['service_id'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(reference LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $args['customer_email'] ) ) {
			$where[]  = 'customer_email = %s';
			$params[] = $args['customer_email'];
		}
		if ( ! empty( $args['check_in_from'] ) ) {
			$where[]  = 'check_in >= %s';
			$params[] = $args['check_in_from'];
		}
		if ( ! empty( $args['check_in_to'] ) ) {
			$where[]  = 'check_in <= %s';
			$params[] = $args['check_in_to'];
		}
		if ( ! empty( $args['check_out_from'] ) ) {
			$where[]  = 'check_out >= %s';
			$params[] = $args['check_out_from'];
		}
		if ( ! empty( $args['check_out_to'] ) ) {
			$where[]  = 'check_out <= %s';
			$params[] = $args['check_out_to'];
		}
		if ( ! empty( $args['overlap_from'] ) && ! empty( $args['overlap_to'] ) ) {
			$where[]  = 'check_in < %s AND check_out > %s';
			$params[] = $args['overlap_to'];
			$params[] = $args['overlap_from'];
		}

		return implode( ' AND ', $where );
	}

	public static function query( array $args = array() ) {
		global $wpdb;
		$table  = self::table();
		$params = array();
		$where  = self::build_where( $args, $params );

		$orders  = array(
			'created_desc' => 'created_at DESC, id DESC',
			'checkin_asc'  => 'check_in ASC, id ASC',
		);
		$orderby = isset( $args['orderby'], $orders[ $args['orderby'] ] ) ? $orders[ $args['orderby'] ] : $orders['created_desc'];
		$limit   = isset( $args['limit'] ) ? max( 1, absint( $args['limit'] ) ) : 20;
		$offset  = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

		array_unshift( $params, $table );
		$params[] = $limit;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY {$orderby} LIMIT %d OFFSET %d", $params ) );
	}

	public static function count( array $args = array() ) {
		global $wpdb;
		$table  = self::table();
		$params = array();
		$where  = self::build_where( $args, $params );
		array_unshift( $params, $table );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $params ) );
	}

	/** Sum of paid bookings created since a GMT datetime. */
	public static function paid_total_since( $gmt_datetime ) {
		global $wpdb;
		$table = self::table();
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total), 0) FROM %i WHERE payment_status = 'paid' AND created_at >= %s", $table, $gmt_datetime ) );
	}

	public static function set_status( $id, $status, $note = '' ) {
		global $wpdb;
		$booking = self::get( $id );
		if ( ! $booking || ! isset( self::statuses()[ $status ] ) || $booking->status === $status ) {
			return false;
		}

		$wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $booking->id )
		);

		if ( '' !== $note ) {
			self::add_note( $booking->id, $note );
		}

		$updated = self::get( $booking->id );
		do_action( 'wqbk_booking_status_changed', $updated, $booking->status, $status );
		if ( 'confirmed' === $status ) {
			do_action( 'wqbk_booking_confirmed', $updated );
		} elseif ( 'cancelled' === $status ) {
			do_action( 'wqbk_booking_cancelled', $updated );
		}
		return true;
	}

	public static function set_payment_status( $id, $payment_status, $transaction_id = '' ) {
		global $wpdb;
		if ( ! isset( self::payment_statuses()[ $payment_status ] ) ) {
			return false;
		}
		$data = array(
			'payment_status' => $payment_status,
			'updated_at'     => current_time( 'mysql', true ),
		);
		if ( '' !== $transaction_id ) {
			$data['transaction_id'] = sanitize_text_field( $transaction_id );
		}
		$wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
		return true;
	}

	/**
	 * Record a payment and confirm the booking.
	 */
	public static function mark_paid( $id, $transaction_id = '' ) {
		$booking = self::get( $id );
		if ( ! $booking ) {
			return false;
		}
		self::set_payment_status( $booking->id, 'paid', $transaction_id );
		do_action( 'wqbk_booking_paid', self::get( $booking->id ) );
		self::set_status( $booking->id, 'confirmed' );
		return true;
	}

	public static function add_note( $id, $note ) {
		global $wpdb;
		$booking = self::get( $id );
		if ( ! $booking ) {
			return;
		}
		$line  = '[' . wp_date( 'Y-m-d H:i' ) . '] ' . sanitize_text_field( $note );
		$notes = '' === trim( (string) $booking->notes ) ? $line : $booking->notes . "\n" . $line;
		$wpdb->update( self::table(), array( 'notes' => $notes ), array( 'id' => $booking->id ) );
	}

	public static function save_notes( $id, $notes ) {
		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'notes'      => sanitize_textarea_field( $notes ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => absint( $id ) )
		);
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	/** Cancel bookings whose payment hold ran out. Runs hourly. */
	public static function expire_holds() {
		global $wpdb;
		$table = self::table();

		$hold_min = max( 1, (int) Wqbk_Settings::get( 'hold_minutes' ) );
		$cut      = gmdate( 'Y-m-d H:i:s', time() - ( $hold_min * 60 ) );
		$ids      = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'pending' AND created_at < %s", $table, $cut ) );
		foreach ( $ids as $id ) {
			self::set_status( (int) $id, 'cancelled', __( 'Released automatically: online payment was not completed in time.', 'webquick-bookings' ) );
		}

		$bank_hours = max( 0, (int) Wqbk_Settings::get( 'bank_hold_hours' ) );
		if ( $bank_hours > 0 ) {
			$cut = gmdate( 'Y-m-d H:i:s', time() - ( $bank_hours * 3600 ) );
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'awaiting_payment' AND created_at < %s", $table, $cut ) );
			foreach ( $ids as $id ) {
				self::set_status( (int) $id, 'cancelled', __( 'Released automatically: bank transfer was not received in time.', 'webquick-bookings' ) );
			}
		}
	}

	/** Bookings for a customer email (privacy export). */
	public static function by_email( $email, $limit = 25, $offset = 0 ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE customer_email = %s ORDER BY id ASC LIMIT %d OFFSET %d', $table, $email, absint( $limit ), absint( $offset ) )
		);
	}

	/**
	 * Privacy erase: strip personal data but keep dates and amounts for the books.
	 *
	 * @return int Number of bookings anonymised.
	 */
	public static function anonymise_by_email( $email ) {
		global $wpdb;
		$count = 0;
		foreach ( self::by_email( $email, 1000, 0 ) as $booking ) {
			$wpdb->update(
				self::table(),
				array(
					'customer_name'  => __( 'Anonymised', 'webquick-bookings' ),
					'customer_email' => '',
					'customer_phone' => '',
					'custom_data'    => '[]',
					'gateway_data'   => '',
					'notes'          => '',
					'updated_at'     => current_time( 'mysql', true ),
				),
				array( 'id' => $booking->id )
			);
			++$count;
		}
		return $count;
	}

	/**
	 * Data a payment add-on keeps about a booking (provider order IDs, expected amounts...).
	 *
	 * @return array
	 */
	public static function get_gateway_data( $id ) {
		$booking = self::get( $id );
		if ( ! $booking ) {
			return array();
		}
		$data = json_decode( (string) $booking->gateway_data, true );
		return is_array( $data ) ? $data : array();
	}

	/** Store (merge into) the gateway data of a booking. */
	public static function set_gateway_data( $id, array $data ) {
		global $wpdb;
		$merged = array_merge( self::get_gateway_data( $id ), $data );
		$wpdb->update( self::table(), array( 'gateway_data' => wp_json_encode( $merged ) ), array( 'id' => absint( $id ) ) );
	}

	/** Custom field answers as array of [label, value]. */
	public static function custom_rows( $booking ) {
		$data = json_decode( (string) $booking->custom_data, true );
		return is_array( $data ) ? $data : array();
	}
}
