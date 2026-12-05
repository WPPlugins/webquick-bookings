<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public REST endpoints (namespace webquick-bookings/v1) behind the booking steps.
 *
 *  GET  /config                          labels, custom fields, gateways
 *  GET  /calendar?from=&to=              fully booked nights (to is exclusive)
 *  POST /search                          step 2: what is available for these dates
 *  POST /book                            step 4: create the booking and start payment
 *  POST /gateway/<id>/callback           server-to-server payment notifications
 */
class Wqbk_REST {

	const NS = 'webquick-bookings/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/config',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'config' ),
			)
		);
		register_rest_route(
			self::NS,
			'/calendar',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'calendar' ),
				'args'                => array(
					'from' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'to'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/me',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'can_read_me' ),
				'callback'            => array( __CLASS__, 'me' ),
			)
		);
		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'search' ),
				'args'                => self::search_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/book',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'book' ),
				'args'                => self::book_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/gateway/(?P<id>[a-z0-9_]+)/callback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'gateway_callback' ),
			)
		);
	}

	/** Sanitise a map of answers (custom fields). */
	public static function sanitize_map( $value ) {
		return is_array( $value ) ? map_deep( $value, 'sanitize_textarea_field' ) : array();
	}

	private static function search_args() {
		return array(
			'check_in'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'check_out' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'guests'    => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
		);
	}

	private static function book_args() {
		return self::search_args() + array(
			'service_id'   => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'first_name'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'last_name'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'email'        => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
			'phone'        => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'notes'        => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'gateway'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'accept_terms' => array( 'sanitize_callback' => 'rest_sanitize_boolean' ),
			'website'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'return_url'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			'fields'       => array( 'sanitize_callback' => array( __CLASS__, 'sanitize_map' ) ),
			'create_account' => array( 'sanitize_callback' => 'rest_sanitize_boolean' ),
		);
	}

	private static function fail( $error, $status = 400 ) {
		return new WP_Error( $error->get_error_code(), $error->get_error_message(), array( 'status' => $status ) );
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/* --------------------------------------------------------------------- me */

	public static function can_read_me() {
		return is_user_logged_in() && (int) Wqbk_Settings::get( 'portal_enabled' ) === 1;
	}

	/** The signed-in customer's own details, used to pre-fill the booking form. */
	public static function me() {
		$user = wp_get_current_user();
		return rest_ensure_response(
			array(
				'first_name' => (string) $user->first_name,
				'last_name'  => (string) $user->last_name,
				'email'      => (string) $user->user_email,
				'phone'      => (string) get_user_meta( $user->ID, 'wqbk_phone', true ),
			)
		);
	}

	/* ----------------------------------------------------------------- config */

	public static function config() {
		$gateways = array();
		foreach ( Wqbk_Payments::available() as $gateway ) {
			$gateways[] = array(
				'id'          => $gateway->id,
				'title'       => $gateway->get_title(),
				'description' => $gateway->get_description(),
			);
		}

		$config = array(
			'labels'          => Wqbk_Settings::js_labels(),
			'mode'            => Wqbk_Settings::is_single() ? 'single' : 'range',
			'min_date'        => Wqbk_Availability::earliest_date(),
			'max_date'        => Wqbk_Availability::latest_date(),
			'steps'           => array(
				'dates'    => Wqbk_Settings::get( 'step_dates' ),
				'services' => Wqbk_Settings::step_services_label(),
				'details'  => Wqbk_Settings::get( 'step_details' ),
				'checkout' => Wqbk_Settings::get( 'step_checkout' ),
			),
			'currency_symbol' => Wqbk_Settings::get( 'currency_symbol' ),
			'today'           => Wqbk_Settings::today(),
			'max_guests'      => max( 1, (int) Wqbk_Settings::get( 'max_guests_selector' ) ),
			'terms_url'       => esc_url_raw( Wqbk_Settings::get( 'terms_url' ) ),
			'fields'          => Wqbk_Fields::public_config(),
			'gateways'        => $gateways,
			'account_mode'    => Wqbk_Portal::checkout_account_mode(),
		);

		/**
		 * Filter the configuration the booking widget loads.
		 *
		 * @param array $config Config sent to the front end.
		 */
		return rest_ensure_response( apply_filters( 'wqbk_rest_config', $config ) );
	}

	/* --------------------------------------------------------------- calendar */

	public static function calendar( WP_REST_Request $request ) {
		if ( self::rate_limited( 'calendar', 240 ) ) {
			return self::too_many();
		}
		$from = (string) $request->get_param( 'from' );
		$to   = (string) $request->get_param( 'to' );

		if ( ! Wqbk_Availability::is_ymd( $from ) || ! Wqbk_Availability::is_ymd( $to ) ) {
			return self::error( 'wqbk_dates', __( 'Invalid dates.', 'webquick-bookings' ) );
		}
		$span = Wqbk_Availability::diff_days( $from, $to );
		if ( $span < 1 || $span > 124 ) {
			return self::error( 'wqbk_range', __( 'Invalid date range.', 'webquick-bookings' ) );
		}

		return rest_ensure_response( array( 'unavailable' => Wqbk_Availability::unavailable_dates( $from, $to ) ) );
	}

	/* ----------------------------------------------------------------- search */

	public static function search( WP_REST_Request $request ) {
		if ( self::rate_limited( 'search', 120 ) ) {
			return self::too_many();
		}
		$dates = Wqbk_Availability::validate_dates( (string) $request->get_param( 'check_in' ), (string) $request->get_param( 'check_out' ) );
		if ( is_wp_error( $dates ) ) {
			return self::fail( $dates );
		}

		$guests = absint( $request->get_param( 'guests' ) );
		if ( $guests < 1 || $guests > max( 1, (int) Wqbk_Settings::get( 'max_guests_selector' ) ) ) {
			return self::error( 'wqbk_guests', sprintf( /* translators: %s: guest wording e.g. guests */ __( 'Please choose how many %s.', 'webquick-bookings' ), Wqbk_Settings::get( 'guest_plural' ) ) );
		}

		$result           = Wqbk_Availability::search( $dates['check_in'], $dates['check_out'], $guests );
		$result['nights'] = $dates['nights'];
		return rest_ensure_response( $result );
	}

	/* ------------------------------------------------------------------- book */

	/**
	 * Simple per-IP throttle. Limits are generous for read-only calls and tight for bookings.
	 * Sites behind a proxy that hides visitor IPs can raise them with the 'wqbk_rate_limit' filter.
	 *
	 * @param string $bucket Name of the endpoint group.
	 * @param int    $limit  Calls allowed per 10 minutes.
	 */
	private static function rate_limited( $bucket, $limit ) {
		$limit = (int) apply_filters( 'wqbk_rate_limit', $limit, $bucket );
		if ( $limit < 1 ) {
			return false;
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'wqbk_rl_' . sanitize_key( $bucket ) . '_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	private static function too_many() {
		return self::error( 'wqbk_rate', __( 'Too many requests. Please wait a few minutes and try again.', 'webquick-bookings' ), 429 );
	}

	/** Trim a string to a maximum number of characters. */
	private static function limit_text( $value, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $value, 0, $max ) : substr( (string) $value, 0, $max );
	}

	public static function book( WP_REST_Request $request ) {
		global $wpdb;

		// Honeypot: real visitors never fill this in.
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			return self::error( 'wqbk_spam', __( 'Something went wrong. Please try again.', 'webquick-bookings' ) );
		}
		if ( self::rate_limited( 'book', 15 ) ) {
			return self::too_many();
		}

		// Dates and guests.
		$dates = Wqbk_Availability::validate_dates( (string) $request->get_param( 'check_in' ), (string) $request->get_param( 'check_out' ) );
		if ( is_wp_error( $dates ) ) {
			return self::fail( $dates );
		}

		$service = Wqbk_Services::get( absint( $request->get_param( 'service_id' ) ) );
		if ( ! $service || 'active' !== $service->status ) {
			return self::error( 'wqbk_service', __( 'Please choose one of the available options.', 'webquick-bookings' ) );
		}

		$guests = absint( $request->get_param( 'guests' ) );
		if ( $guests < 1 || $guests > (int) $service->max_guests ) {
			return self::error( 'wqbk_guests', sprintf( /* translators: %s: guest wording e.g. guests */ __( 'That number of %s is not available for this option.', 'webquick-bookings' ), Wqbk_Settings::get( 'guest_plural' ) ) );
		}

		$rule = Wqbk_Availability::check_stay_rules( $service, $dates['nights'] );
		if ( is_wp_error( $rule ) ) {
			return self::error( $rule->get_error_code(), ucfirst( $service->name . ': ' . $rule->get_error_message() ) . '.' );
		}

		// Customer details.
		$first = self::limit_text( sanitize_text_field( (string) $request->get_param( 'first_name' ) ), 60 );
		$last  = self::limit_text( sanitize_text_field( (string) $request->get_param( 'last_name' ) ), 60 );
		$email = self::limit_text( sanitize_email( (string) $request->get_param( 'email' ) ), 190 );
		$phone = self::limit_text( sanitize_text_field( (string) $request->get_param( 'phone' ) ), 25 );

		if ( '' === $first || '' === $last ) {
			return self::error( 'wqbk_name', __( 'Please enter your first and last name.', 'webquick-bookings' ) );
		}
		if ( ! is_email( $email ) ) {
			return self::error( 'wqbk_email', __( 'Please enter a valid email address.', 'webquick-bookings' ) );
		}
		if ( '' !== $phone && ! preg_match( '/^[0-9+()\-\s.]{5,25}$/', $phone ) ) {
			return self::error( 'wqbk_phone', __( 'Please enter a valid phone number.', 'webquick-bookings' ) );
		}

		$custom = Wqbk_Fields::validate( $request->get_param( 'fields' ) );
		if ( $custom['errors'] ) {
			return self::error( 'wqbk_fields', implode( ' ', $custom['errors'] ) );
		}

		if ( '' !== trim( (string) Wqbk_Settings::get( 'terms_url' ) ) && ! rest_sanitize_boolean( $request->get_param( 'accept_terms' ) ) ) {
			return self::error( 'wqbk_terms', __( 'Please accept the terms and conditions.', 'webquick-bookings' ) );
		}

		/**
		 * Let add-ons validate extra fields they added to the booking steps (extras, coupons...).
		 * Return a WP_Error to refuse the booking.
		 *
		 * @param true|WP_Error   $valid   Validation state.
		 * @param WP_REST_Request $request Request.
		 * @param object          $service Selected item.
		 */
		$valid = apply_filters( 'wqbk_validate_booking_request', true, $request, $service );
		if ( is_wp_error( $valid ) ) {
			return self::fail( $valid );
		}

		// Payment method.
		$gateway = Wqbk_Payments::get( sanitize_key( (string) $request->get_param( 'gateway' ) ) );
		if ( ! $gateway || ! $gateway->is_available() ) {
			return self::error( 'wqbk_gateway', __( 'Please choose a payment method.', 'webquick-bookings' ) );
		}

		$return_url = wp_validate_redirect( esc_url_raw( (string) $request->get_param( 'return_url' ) ), home_url( '/' ) );
		$notes      = self::limit_text( sanitize_textarea_field( (string) $request->get_param( 'notes' ) ), 1000 );

		// Check availability and insert under a lock so two customers cannot take the last unit at once.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock, no table involved.
		$locked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', 'wqbk_booking_lock', 10 ) );
		if ( ! $locked ) {
			return self::error( 'wqbk_busy', __( 'We are busy right now. Please try again in a moment.', 'webquick-bookings' ), 503 );
		}

		try {
			if ( Wqbk_Availability::remaining_units( $service, $dates['check_in'], $dates['check_out'] ) < 1 ) {
				return self::error( 'wqbk_gone', __( 'Sorry, that option was just booked. Please choose other dates or another option.', 'webquick-bookings' ), 409 );
			}

			$total = Wqbk_Availability::calculate_price( $service, $dates['nights'], $guests, $dates['check_in'], $dates['check_out'] );

			$data = array(
				'service_id'     => $service->id,
				'check_in'       => $dates['check_in'],
				'check_out'      => $dates['check_out'],
				'nights'         => $dates['nights'],
				'guests'         => $guests,
				'customer_name'  => trim( $first . ' ' . $last ),
				'customer_email' => $email,
				'customer_phone' => $phone,
				'total'          => $total,
				'status'         => 'pending',
				'payment_method' => $gateway->id,
				'custom_data'    => $custom['rows'],
				'notes'          => '' !== $notes ? 'Customer note: ' . $notes : '',
				'defer_events'   => true,
			);

			/**
			 * Filter the booking data just before it is saved (for example to add extras to the total).
			 *
			 * @param array           $data    Booking data.
			 * @param WP_REST_Request $request Request.
			 * @param object          $service Selected item.
			 */
			$data = apply_filters( 'wqbk_booking_data', $data, $request, $service );

			$booking = Wqbk_Bookings::create( $data );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releases the named lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'wqbk_booking_lock' ) );
		}

		if ( is_wp_error( $booking ) ) {
			return self::fail( $booking, 500 );
		}

		do_action( 'wqbk_booking_created', $booking );

		// Optional account. Never lets a problem here stop the booking.
		$account_mode = Wqbk_Portal::checkout_account_mode();
		if ( 'auto' === $account_mode || ( 'ask' === $account_mode && rest_sanitize_boolean( $request->get_param( 'create_account' ) ) ) ) {
			Wqbk_Portal::create_checkout_account( $first, $last, $email, $phone );
		}

		$result = $gateway->process_payment( $booking, array( 'return_url' => $return_url ) );
		if ( is_wp_error( $result ) ) {
			Wqbk_Bookings::set_status( $booking->id, 'cancelled', 'Payment could not be started: ' . $result->get_error_message() );
			return self::fail( $result, 500 );
		}

		return rest_ensure_response(
			array(
				'reference' => $booking->reference,
				'result'    => $result,
			)
		);
	}

	/* --------------------------------------------------------------- callbacks */

	public static function gateway_callback( WP_REST_Request $request ) {
		$gateway = Wqbk_Payments::get( sanitize_key( (string) $request['id'] ) );
		if ( ! $gateway ) {
			return self::error( 'wqbk_unknown_gateway', __( 'Unknown gateway.', 'webquick-bookings' ), 404 );
		}
		return $gateway->handle_callback( $request );
	}
}
