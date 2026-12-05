<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bank transfer (EFT): the booking is held, bank details are emailed, and an
 * admin marks it as paid once the money arrives.
 */
class Wqbk_Gateway_Bank extends Wqbk_Gateway {

	public $id = 'bank_transfer';

	public function __construct() {
		$this->default_title       = __( 'Bank transfer (EFT)', 'webquick-bookings' );
		$this->default_description = __( 'We will email you our bank details. Your dates are held until payment is received.', 'webquick-bookings' );
	}

	public function settings_fields() {
		$fields                       = parent::settings_fields();
		$fields['enabled']['default'] = 'yes';
		return $fields;
	}

	public function specific_fields() {
		return array(
			'bank_details' => array(
				'label'       => __( 'Bank details', 'webquick-bookings' ),
				'type'        => 'textarea',
				'default'     => "Account name: \nBank: \nAccount number: \nBranch code: \nAccount type: ",
				'description' => __( 'Sent to the customer by email and shown after checkout. Tell them to use their booking reference as the payment reference.', 'webquick-bookings' ),
			),
		);
	}

	public function is_configured() {
		$squash  = function ( $text ) {
			return preg_replace( '/\s+/', '', (string) $text );
		};
		$details = $squash( $this->get_option( 'bank_details' ) );
		$fields  = $this->settings_fields();
		return '' !== $details && $details !== $squash( $fields['bank_details']['default'] );
	}

	public function admin_notes() {
		return '<p>' . esc_html__( 'The booking holds the dates while it is awaiting payment. Change how long under Settings > General. When the money arrives, open the booking and click "Mark as paid".', 'webquick-bookings' ) . '</p>';
	}

	public function process_payment( $booking, $context = array() ) {
		Wqbk_Bookings::set_status( $booking->id, 'awaiting_payment' );
		do_action( 'wqbk_booking_awaiting_payment', Wqbk_Bookings::get( $booking->id ) );

		return array(
			'type'         => 'complete',
			'message'      => __( 'Thank you! Your booking is in and your dates are held. We have emailed you our bank details; please pay using your booking reference.', 'webquick-bookings' ),
			'bank_details' => (string) $this->get_option( 'bank_details' ),
		);
	}
}
