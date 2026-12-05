<?php
/**
 * "Pay later": the customer books now and pays you directly (in person, by invoice...).
 * No money moves through the website, so there is nothing to configure.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Gateway_Later extends Wqbk_Gateway {

	public $id = 'pay_later';

	public function __construct() {
		$this->default_title       = __( 'Pay later', 'webquick-bookings' );
		$this->default_description = __( 'Book now and pay us directly.', 'webquick-bookings' );
	}

	public function specific_fields() {
		return array(
			'after' => array(
				'label'       => __( 'After checkout the booking is', 'webquick-bookings' ),
				'type'        => 'select',
				'default'     => 'confirmed',
				'options'     => array(
					'confirmed'        => __( 'Confirmed straight away', 'webquick-bookings' ),
					'awaiting_payment' => __( 'Held until I confirm it', 'webquick-bookings' ),
				),
				'description' => __( 'A held booking keeps its dates for the "bank transfer hold" time under Settings, then is released. Confirming it from the booking screen sends the customer a confirmation.', 'webquick-bookings' ),
			),
		);
	}

	public function admin_notes() {
		return '<p>' . esc_html__( 'Customers pay you directly, so nothing is charged on the website. The booking stays marked as unpaid until you mark it as paid.', 'webquick-bookings' ) . '</p>';
	}

	public function process_payment( $booking, $context = array() ) {
		$held = 'awaiting_payment' === $this->get_option( 'after' );
		Wqbk_Bookings::set_status( $booking->id, $held ? 'awaiting_payment' : 'confirmed' );

		return array(
			'type'    => 'complete',
			'message' => $held
				? __( 'Thank you! Your booking request is in and your dates are held. We will confirm it shortly.', 'webquick-bookings' )
				: __( 'Thank you! Your booking is confirmed. A confirmation email is on its way.', 'webquick-bookings' ),
		);
	}
}
