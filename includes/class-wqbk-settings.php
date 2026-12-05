<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central place for plugin settings, labels and formatting.
 *
 * Every customer-facing word that depends on the kind of business (the thing being booked,
 * guests, start and end, the unit of time) is a setting, so the plugin stays neutral.
 */
class Wqbk_Settings {

	const OPTION = 'wqbk_settings';

	public static function defaults() {
		return array(
			// Wording (all editable under Bookings > Settings > Wording).
			'service_singular'             => __( 'Booking', 'webquick-bookings' ),
			'service_plural'               => __( 'Bookings', 'webquick-bookings' ),
			'unit_singular'                => __( 'day', 'webquick-bookings' ),
			'unit_plural'                  => __( 'days', 'webquick-bookings' ),
			'guest_singular'               => __( 'guest', 'webquick-bookings' ),
			'guest_plural'                 => __( 'guests', 'webquick-bookings' ),
			'label_start'                  => __( 'Start date', 'webquick-bookings' ),
			'label_end'                    => __( 'End date', 'webquick-bookings' ),
			'label_date'                   => __( 'Date', 'webquick-bookings' ),
			'label_duration'               => __( 'Duration', 'webquick-bookings' ),
			'step_dates'                   => __( 'Choose dates', 'webquick-bookings' ),
			'step_services'                => '',
			'step_details'                 => __( 'Your details', 'webquick-bookings' ),
			'step_checkout'                => __( 'Checkout', 'webquick-bookings' ),

			// Booking rules.
			'booking_style'                => 'range', // 'range' (start and end date) or 'single' (one date).
			'min_notice_days'              => 0,
			'max_advance_days'             => 0,
			'closed_weekdays'              => array(), // 0 (Sunday) to 6 (Saturday).
			'max_guests_selector'          => 10,
			'hold_minutes'                 => 30,
			'bank_hold_hours'              => 48,

			// General.
			'currency_code'                => 'ZAR',
			'currency_symbol'              => 'R',
			'accent_color'                 => '#4338ca',
			'highlight_color'              => '#e8590c',
			'terms_url'                    => '',
			'notification_email'           => '',
			'delete_data'                  => 0,

			// Customer portal.
			'portal_enabled'               => 0,
			'portal_page_id'               => 0,
			'portal_allow_register'        => 1,
			'portal_allow_photo'           => 1,
			'portal_allow_cancel_request'  => 1,
			'portal_checkout_account'      => 'ask',

			// Emails.
			'email_awaiting_subject'       => __( 'Booking {reference}: how to pay', 'webquick-bookings' ),
			'email_awaiting_body'          => __( "Hi {name},\n\nThanks for your booking request at {site_name}.\n\nReference: {reference}\n{label_item}: {service}\n{when}\n{label_guests}: {guests}\nTotal: {total}\n\nPlease pay by bank transfer using these details and quote your reference:\n\n{bank_details}\n\nYour booking is held for you while we wait for payment and is confirmed once we receive it.", 'webquick-bookings' ),
			'email_confirmed_subject'      => __( 'Booking {reference} confirmed', 'webquick-bookings' ),
			'email_confirmed_body'         => __( "Hi {name},\n\nYour booking at {site_name} is confirmed.\n\nReference: {reference}\n{label_item}: {service}\n{when}\n{label_guests}: {guests}\nTotal: {total}\n\n{details}\nWe look forward to seeing you.", 'webquick-bookings' ),
			'email_admin_subject'          => __( '[{site_name}] {event}: {reference}', 'webquick-bookings' ),
			'email_admin_body'             => __( "{event}\n\nReference: {reference}\nStatus: {status}\nPayment method: {payment_method}\n\nName: {name}\nEmail: {email}\nPhone: {phone}\n\n{label_item}: {service}\n{when}\n{label_guests}: {guests}\nTotal: {total}\n\n{details}\nManage: {admin_link}", 'webquick-bookings' ),
			'email_verify_subject'         => __( 'Confirm your email for {site_name}', 'webquick-bookings' ),
			'email_verify_body'            => __( "Hi {name},\n\nPlease confirm your email address to see your bookings:\n\n{verify_link}\n\nThe link works for 48 hours. If you did not create an account, you can ignore this email.", 'webquick-bookings' ),
			'email_cancel_request_subject' => __( '[{site_name}] Cancellation request: {reference}', 'webquick-bookings' ),
			'email_cancel_request_body'    => __( "A customer asked to cancel a booking.\n\nReference: {reference}\nStatus: {status}\nName: {name}\nEmail: {email}\n\n{label_item}: {service}\n{when}\nTotal: {total}\n\nManage: {admin_link}", 'webquick-bookings' ),
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	public static function update( array $values ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option( self::OPTION, array_merge( $saved, $values ) );
	}

	/* ----------------------------------------------------------------- wording */

	/** Singular or plural guest wording for a number, e.g. "1 guest", "3 guests". */
	public static function guest_label( $count ) {
		return 1 === (int) $count ? self::get( 'guest_singular' ) : self::get( 'guest_plural' );
	}

	/** Wording used by the front-end booking steps. */
	public static function js_labels() {
		return array(
			'service_singular' => self::get( 'service_singular' ),
			'service_plural'   => self::get( 'service_plural' ),
			'unit_singular'    => self::get( 'unit_singular' ),
			'unit_plural'      => self::get( 'unit_plural' ),
			'guest_singular'   => self::get( 'guest_singular' ),
			'guest_plural'     => self::get( 'guest_plural' ),
			'start'            => self::get( 'label_start' ),
			'end'              => self::get( 'label_end' ),
			'date'             => self::get( 'label_date' ),
			'duration'         => self::get( 'label_duration' ),
		);
	}

	/** Label for the services step, falls back to "Choose your <item>". */
	public static function step_services_label() {
		$label = trim( (string) self::get( 'step_services' ) );
		if ( '' !== $label ) {
			return $label;
		}
		/* translators: %s: name of the thing being booked, e.g. booking */
		return sprintf( __( 'Choose your %s', 'webquick-bookings' ), strtolower( self::get( 'service_singular' ) ) );
	}

	/* ------------------------------------------------------------ booking rules */

	/** True when customers pick one date instead of a start and end date. */
	public static function is_single() {
		return 'single' === self::get( 'booking_style' );
	}

	/** Weekdays (0 Sunday to 6 Saturday) that cannot be booked. */
	public static function closed_weekdays() {
		$days = array();
		foreach ( (array) self::get( 'closed_weekdays' ) as $day ) {
			if ( is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 ) {
				$days[] = (int) $day;
			}
		}
		return array_values( array_unique( $days ) );
	}

	/* -------------------------------------------------------------- formatting */

	public static function money( $amount ) {
		return self::get( 'currency_symbol' ) . number_format( (float) $amount, 2, '.', ' ' );
	}

	public static function format_date( $ymd ) {
		$ts = strtotime( $ymd . ' 00:00:00 UTC' );
		return $ts ? wp_date( get_option( 'date_format' ), $ts, new DateTimeZone( 'UTC' ) ) : $ymd;
	}

	/** "14 Dec 2026" for one-day bookings in single-date style, otherwise "14 Dec 2026 to 18 Dec 2026". */
	public static function when( $booking ) {
		$start = self::format_date( $booking->check_in );
		if ( self::is_single() && 1 === (int) $booking->nights ) {
			return $start;
		}
		return $start . ' ' . __( 'to', 'webquick-bookings' ) . ' ' . self::format_date( $booking->check_out );
	}

	/** Today's date (Y-m-d) in the site's timezone. */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	public static function notification_email() {
		$email = self::get( 'notification_email' );
		return is_email( $email ) ? $email : get_option( 'admin_email' );
	}
}
