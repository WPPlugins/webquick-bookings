<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer and admin emails. Templates are plain text with {placeholders}
 * and can be edited under Settings > Emails.
 */
class Wqbk_Emails {

	public static function init() {
		add_action( 'wqbk_booking_created', array( __CLASS__, 'on_created' ) );
		add_action( 'wqbk_booking_awaiting_payment', array( __CLASS__, 'on_awaiting_payment' ) );
		add_action( 'wqbk_booking_paid', array( __CLASS__, 'on_paid' ) );
		add_action( 'wqbk_booking_confirmed', array( __CLASS__, 'on_confirmed' ) );
	}

	public static function placeholders() {
		return array(
			'{reference}',
			'{name}',
			'{email}',
			'{phone}',
			'{service}',
			'{when}',
			'{label_item}',
			'{label_guests}',
			'{label_start}',
			'{label_end}',
			'{label_duration}',
			'{check_in}',
			'{check_out}',
			'{nights}',
			'{guests}',
			'{total}',
			'{status}',
			'{payment_method}',
			'{bank_details}',
			'{details}',
			'{site_name}',
			'{admin_link}',
			'{event}',
		);
	}

	/** Email a customer the link that confirms their address. */
	public static function send_verification( $user, $link ) {
		$replace = array(
			'{name}'        => $user->display_name,
			'{verify_link}' => $link,
			'{site_name}'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		self::send(
			$user->user_email,
			strtr( (string) Wqbk_Settings::get( 'email_verify_subject' ), $replace ),
			strtr( (string) Wqbk_Settings::get( 'email_verify_body' ), $replace )
		);
	}

	/** Tell the owner a customer asked to cancel. */
	public static function send_cancel_request( $booking ) {
		$headers = array();
		if ( is_email( $booking->customer_email ) ) {
			$headers[] = 'Reply-To: ' . sanitize_text_field( $booking->customer_name ) . ' <' . $booking->customer_email . '>';
		}
		self::send(
			Wqbk_Settings::notification_email(),
			self::render( Wqbk_Settings::get( 'email_cancel_request_subject' ), $booking ),
			self::render( Wqbk_Settings::get( 'email_cancel_request_body' ), $booking ),
			$headers
		);
	}

	public static function on_created( $booking ) {
		self::send_admin( $booking, __( 'New booking', 'webquick-bookings' ) );
	}

	public static function on_paid( $booking ) {
		self::send_admin( $booking, __( 'Payment received', 'webquick-bookings' ) );
	}

	public static function on_awaiting_payment( $booking ) {
		self::send_customer( $booking, 'awaiting' );
	}

	public static function on_confirmed( $booking ) {
		self::send_customer( $booking, 'confirmed' );
	}

	/** Send the guest's confirmation or payment-instructions email again (from the booking screen). */
	public static function resend( $booking ) {
		if ( 'confirmed' === $booking->status ) {
			self::send_customer( $booking, 'confirmed' );
			return true;
		}
		if ( 'awaiting_payment' === $booking->status ) {
			self::send_customer( $booking, 'awaiting' );
			return true;
		}
		return false;
	}

	private static function send_customer( $booking, $template ) {
		if ( ! is_email( $booking->customer_email ) ) {
			return;
		}
		$subject = self::render( Wqbk_Settings::get( 'email_' . $template . '_subject' ), $booking );
		$body    = self::render( Wqbk_Settings::get( 'email_' . $template . '_body' ), $booking );
		self::send( $booking->customer_email, $subject, $body );
	}

	private static function send_admin( $booking, $event ) {
		$subject = self::render( Wqbk_Settings::get( 'email_admin_subject' ), $booking, $event );
		$body    = self::render( Wqbk_Settings::get( 'email_admin_body' ), $booking, $event );
		$headers = array();
		if ( is_email( $booking->customer_email ) ) {
			$headers[] = 'Reply-To: ' . sanitize_text_field( $booking->customer_name ) . ' <' . $booking->customer_email . '>';
		}
		self::send( Wqbk_Settings::notification_email(), $subject, $body, $headers );
	}

	/** Send a plain-text template as an HTML email. Public so the portal can reuse it. */
	public static function send( $to, $subject, $body, array $headers = array() ) {
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		$html      = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#222;">'
			. nl2br( esc_html( $body ) )
			. '</div>';
		wp_mail( $to, wp_strip_all_tags( $subject ), $html, $headers );
	}

	/**
	 * Replace placeholders. Output is plain text; it is escaped when the email is sent.
	 */
	public static function render( $template, $booking, $event = '' ) {
		$service  = Wqbk_Services::get( $booking->service_id );
		$gateway  = Wqbk_Payments::get( $booking->payment_method );
		$bank     = Wqbk_Payments::get( 'bank_transfer' );
		$statuses = Wqbk_Bookings::statuses();

		$replace = array(
			'{reference}'      => $booking->reference,
			'{name}'           => $booking->customer_name,
			'{email}'          => $booking->customer_email,
			'{phone}'          => $booking->customer_phone,
			'{service}'        => $service ? $service->name : '',
			'{when}'           => Wqbk_Settings::when( $booking ),
			'{label_item}'     => Wqbk_Settings::get( 'service_singular' ),
			'{label_guests}'   => ucfirst( Wqbk_Settings::get( 'guest_plural' ) ),
			'{label_start}'    => Wqbk_Settings::get( 'label_start' ),
			'{label_end}'      => Wqbk_Settings::get( 'label_end' ),
			'{label_duration}' => Wqbk_Settings::get( 'label_duration' ),
			'{check_in}'       => Wqbk_Settings::format_date( $booking->check_in ),
			'{check_out}'      => Wqbk_Settings::format_date( $booking->check_out ),
			'{nights}'         => $booking->nights . ' ' . Wqbk_Availability::unit_label( $booking->nights ),
			'{guests}'         => (string) $booking->guests,
			'{total}'          => Wqbk_Settings::money( $booking->total ),
			'{status}'         => isset( $statuses[ $booking->status ] ) ? $statuses[ $booking->status ] : $booking->status,
			'{payment_method}' => $gateway ? $gateway->get_title() : $booking->payment_method,
			'{bank_details}'   => $bank ? (string) $bank->get_option( 'bank_details' ) : '',
			'{details}'        => Wqbk_Fields::rows_to_text( Wqbk_Bookings::custom_rows( $booking ) ),
			'{site_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{admin_link}'     => admin_url( 'admin.php?page=wqbk-bookings&action=view&id=' . (int) $booking->id ),
			'{event}'          => $event,
		);

		/**
		 * Filter the placeholder values used in emails (add-ons can add their own).
		 *
		 * @param array  $replace  Placeholder => value.
		 * @param object $booking  Booking row.
		 * @param string $event    Event label for admin emails.
		 */
		$replace = apply_filters( 'wqbk_email_replacements', $replace, $booking, $event );

		return strtr( (string) $template, $replace );
	}
}
