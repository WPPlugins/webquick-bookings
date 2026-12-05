<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for payment gateways.
 *
 * To add a gateway from another plugin:
 *   1. Extend Wqbk_Gateway.
 *   2. add_filter( 'wqbk_payment_gateways', function ( $classes ) { $classes[] = 'My_Gateway'; return $classes; } );
 *
 * process_payment() must return either
 *   array( 'type' => 'form', 'action' => $url, 'fields' => array(...) )   customer is POSTed to an external page
 *   array( 'type' => 'redirect', 'url' => $url )                           customer is sent to an external page
 *   array( 'type' => 'complete', 'message' => '...', 'bank_details' => '' ) nothing more to do online
 * or a WP_Error.
 *
 * Gateways that receive server-to-server notifications implement handle_callback();
 * it is reachable at rest_url( 'webquick-bookings/v1/gateway/<id>/callback' ).
 */
abstract class Wqbk_Gateway {

	/** Unique id, lowercase letters, numbers and underscores. */
	public $id = '';

	protected $default_title       = '';
	protected $default_description = '';

	/** Gateway specific settings fields (see settings_fields() for the format). */
	abstract public function specific_fields();

	/**
	 * @param object $booking Booking row (status 'pending').
	 * @param array  $context { return_url: page the customer booked on }
	 * @return array|WP_Error
	 */
	abstract public function process_payment( $booking, $context = array() );

	/**
	 * Settings fields: key => array( label, type [text|password|textarea|checkbox|select], default, description, options ).
	 */
	public function settings_fields() {
		return array_merge(
			array(
				'enabled'     => array(
					'label'       => __( 'Enable', 'webquick-bookings' ),
					'type'        => 'checkbox',
					'default'     => 'no',
					'description' => __( 'Offer this payment method at checkout.', 'webquick-bookings' ),
				),
				'title'       => array(
					'label'   => __( 'Title at checkout', 'webquick-bookings' ),
					'type'    => 'text',
					'default' => $this->default_title,
				),
				'description' => array(
					'label'   => __( 'Description at checkout', 'webquick-bookings' ),
					'type'    => 'textarea',
					'default' => $this->default_description,
				),
			),
			$this->specific_fields()
		);
	}

	public function get_settings() {
		$saved = get_option( 'wqbk_gateway_' . $this->id, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( $this->settings_fields() as $key => $field ) {
			if ( array_key_exists( $key, $saved ) ) {
				$out[ $key ] = $saved[ $key ];
			} else {
				$out[ $key ] = isset( $field['default'] ) ? $field['default'] : '';
			}
		}
		return $out;
	}

	public function get_option( $key ) {
		$settings = $this->get_settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/** Sanitise and store posted (already unslashed) settings. */
	public function save_settings( array $posted ) {
		$clean = array();
		foreach ( $this->settings_fields() as $key => $field ) {
			$raw = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			$raw = is_scalar( $raw ) ? (string) $raw : '';

			switch ( $field['type'] ) {
				case 'checkbox':
					$clean[ $key ] = isset( $posted[ $key ] ) ? 'yes' : 'no';
					break;
				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( $raw );
					break;
				case 'select':
					$clean[ $key ] = isset( $field['options'][ $raw ] ) ? $raw : ( isset( $field['default'] ) ? $field['default'] : '' );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( $raw );
			}
		}
		update_option( 'wqbk_gateway_' . $this->id, $clean, false ); // Not autoloaded: holds credentials.
	}

	public function get_title() {
		$title = trim( (string) $this->get_option( 'title' ) );
		return '' !== $title ? $title : $this->default_title;
	}

	public function get_description() {
		return (string) $this->get_option( 'description' );
	}

	public function is_enabled() {
		return 'yes' === $this->get_option( 'enabled' );
	}

	/** Override to require credentials etc. before the gateway is offered. */
	public function is_configured() {
		return true;
	}

	public function is_available() {
		return $this->is_enabled() && $this->is_configured();
	}

	/** URL to give a provider for server-to-server notifications (webhook / ITN). */
	public function callback_url() {
		return rest_url( 'webquick-bookings/v1/gateway/' . $this->id . '/callback' );
	}

	/**
	 * Page the customer returns to after paying elsewhere.
	 *
	 * @param object $booking Booking row.
	 * @param array  $context Context passed to process_payment().
	 * @param string $status  'success' or 'cancelled'.
	 */
	public function return_url( $booking, $context, $status ) {
		$base = ! empty( $context['return_url'] ) ? $context['return_url'] : home_url( '/' );
		return add_query_arg(
			array(
				'wqbk_status' => 'cancelled' === $status ? 'cancelled' : 'success',
				'wqbk_ref'    => $booking->reference,
			),
			$base
		);
	}

	/**
	 * Record a payment the provider has confirmed. Safe to call twice (webhook and browser return).
	 *
	 * If the hold expired and the dates were taken meanwhile, the booking stays cancelled but is
	 * marked paid with a note so you can refund or rebook.
	 *
	 * @param object $booking        Booking row.
	 * @param string $transaction_id Provider's payment ID.
	 * @return bool Whether the booking is now confirmed.
	 */
	public function finalise_payment( $booking, $transaction_id ) {
		$booking = Wqbk_Bookings::get( $booking->id );
		if ( ! $booking ) {
			return false;
		}
		if ( 'paid' === $booking->payment_status ) {
			return 'confirmed' === $booking->status;
		}

		if ( 'cancelled' === $booking->status ) {
			$service = Wqbk_Services::get( $booking->service_id );
			$free    = $service ? Wqbk_Availability::remaining_units( $service, $booking->check_in, $booking->check_out ) : 0;
			if ( $free < 1 ) {
				Wqbk_Bookings::set_payment_status( $booking->id, 'paid', $transaction_id );
				Wqbk_Bookings::add_note( $booking->id, 'Payment received after the hold expired and the dates are no longer free. Refund or rebook manually.' );
				do_action( 'wqbk_booking_paid', Wqbk_Bookings::get( $booking->id ) );
				return false;
			}
		}

		Wqbk_Bookings::add_note( $booking->id, sprintf( 'Payment confirmed by %s (ID %s).', $this->get_title(), $transaction_id ) );
		return Wqbk_Bookings::mark_paid( $booking->id, $transaction_id );
	}

	/** Optional HTML (already escaped) shown above the settings form. */
	public function admin_notes() {
		return '';
	}

	/**
	 * Server-to-server callback (webhook / ITN).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_callback( $request ) {
		return new WP_Error( 'wqbk_no_callback', __( 'This gateway does not use callbacks.', 'webquick-bookings' ), array( 'status' => 404 ) );
	}
}
