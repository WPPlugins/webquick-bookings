<?php
/**
 * Portal form handlers (register, profile, password, photo, resend, cancellation request).
 *
 * Every handler checks the portal is enabled, verifies a nonce, and (except registration)
 * that the visitor is signed in. They only ever act on the signed-in user's own account.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Portal_Actions {

	public static function init() {
		add_action( 'admin_post_nopriv_wqbk_portal_register', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_wqbk_portal_register', array( __CLASS__, 'register' ) );

		foreach ( array( 'profile', 'password', 'photo', 'photo_remove', 'resend', 'cancel_request' ) as $action ) {
			add_action( 'admin_post_wqbk_portal_' . $action, array( __CLASS__, $action ) );
		}
	}

	/* ------------------------------------------------------------------ helpers */

	/** Redirect back to the portal with a notice code (never free text) and stop. */
	private static function back( $notice, array $args = array() ) {
		wp_safe_redirect( Wqbk_Portal::url( array_merge( array( 'wqbk_notice' => $notice ), $args ) ) );
		exit;
	}

	/** Portal enabled, nonce valid and (optionally) signed in. Ends the request otherwise. */
	private static function guard( $action, $must_be_signed_in = true ) {
		if ( ! Wqbk_Portal::enabled() ) {
			wp_die( esc_html__( 'The customer portal is not enabled.', 'webquick-bookings' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce itself is read here and verified next.
		$nonce = isset( $_POST['_wpnonce'] ) && is_scalar( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			self::back( 'bad_nonce' );
		}
		if ( $must_be_signed_in && ! is_user_logged_in() ) {
			self::back( 'login_needed' );
		}
	}

	private static function field( $key, $max = 190 ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() verified the nonce.
		$value = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/** Passwords are deliberately not sanitised: altering them would change what the customer typed. */
	private static function password_field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() verified the nonce; passwords must be kept exactly as typed.
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	}

	/** Allow $limit calls per $window seconds for this visitor. */
	private static function throttle( $bucket, $limit, $window ) {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'wqbk_pl_' . sanitize_key( $bucket ) . '_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	private static function strong_enough( $password, $email ) {
		return strlen( $password ) >= 10 && 0 !== strcasecmp( $password, (string) $email );
	}

	private static function valid_phone( $phone ) {
		return '' === $phone || (bool) preg_match( '/^[0-9+()\-\s.]{5,25}$/', $phone );
	}

	/* ------------------------------------------------------------- registration */

	public static function register() {
		self::guard( 'wqbk_portal_register', false );

		if ( is_user_logged_in() ) {
			self::back( 'registered' );
		}
		if ( ! Wqbk_Settings::get( 'portal_allow_register' ) || '' !== self::field( 'website' ) ) {
			self::back( 'register_failed' ); // Registration is off, or the hidden spam trap was filled in.
		}
		if ( ! self::throttle( 'register', 5, HOUR_IN_SECONDS ) ) {
			self::back( 'rate_limited' );
		}

		$first = self::field( 'first_name', 60 );
		$last  = self::field( 'last_name', 60 );
		$email = sanitize_email( self::field( 'email' ) );
		$phone = self::field( 'phone', 25 );
		$pass  = self::password_field( 'password' );

		if ( '' === $first || '' === $last || ! is_email( $email ) || ! self::valid_phone( $phone ) ) {
			self::back( 'register_invalid' );
		}
		if ( self::password_field( 'password2' ) !== $pass ) {
			self::back( 'password_mismatch' );
		}
		if ( ! self::strong_enough( $pass, $email ) ) {
			self::back( 'password_weak' );
		}
		if ( email_exists( $email ) ) {
			self::back( 'register_failed' ); // Same message as other failures: does not reveal who has an account.
		}

		$login = sanitize_user( $email, true );
		if ( '' === $login || username_exists( $login ) ) {
			$login = 'wqbk_' . strtolower( wp_generate_password( 10, false, false ) );
		}

		$user_id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_email'           => $email,
				'user_pass'            => $pass,
				'first_name'           => $first,
				'last_name'            => $last,
				'display_name'         => trim( $first . ' ' . $last ),
				'role'                 => Wqbk_Portal::ROLE,
				'show_admin_bar_front' => 'false',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			self::back( 'register_failed' );
		}

		if ( '' !== $phone ) {
			update_user_meta( $user_id, 'wqbk_phone', $phone );
		}

		$user = get_user_by( 'id', $user_id );
		Wqbk_Portal::send_verification( $user );

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		do_action( 'wp_login', $user->user_login, $user );

		self::back( 'registered' );
	}

	public static function resend() {
		self::guard( 'wqbk_portal_resend' );
		$user = wp_get_current_user();

		if ( Wqbk_Portal::is_verified( $user ) ) {
			self::back( 'verified' );
		}
		$key = 'wqbk_resend_' . (int) $user->ID;
		if ( get_transient( $key ) ) {
			self::back( 'rate_limited' );
		}
		set_transient( $key, 1, 2 * MINUTE_IN_SECONDS );

		Wqbk_Portal::send_verification( $user );
		self::back( 'verify_sent' );
	}

	/* ------------------------------------------------------------------ profile */

	public static function profile() {
		self::guard( 'wqbk_portal_profile' );
		$user  = wp_get_current_user();
		$first = self::field( 'first_name', 60 );
		$last  = self::field( 'last_name', 60 );
		$phone = self::field( 'phone', 25 );

		if ( '' === $first || '' === $last || ! self::valid_phone( $phone ) ) {
			self::back( 'profile_invalid', array( 'wqbk_tab' => 'profile' ) );
		}

		wp_update_user(
			array(
				'ID'           => $user->ID,
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ),
			)
		);
		update_user_meta( $user->ID, 'wqbk_phone', $phone );

		self::back( 'profile_saved', array( 'wqbk_tab' => 'profile' ) );
	}

	public static function password() {
		self::guard( 'wqbk_portal_password' );
		$user = wp_get_current_user();
		$tab  = array( 'wqbk_tab' => 'password' );

		if ( ! self::throttle( 'pw_' . (int) $user->ID, 10, HOUR_IN_SECONDS ) ) {
			self::back( 'rate_limited', $tab );
		}

		$current = self::password_field( 'current_password' );
		$new     = self::password_field( 'new_password' );

		if ( ! wp_check_password( $current, $user->user_pass, $user->ID ) ) {
			self::back( 'password_wrong', $tab );
		}
		if ( self::password_field( 'confirm_password' ) !== $new ) {
			self::back( 'password_mismatch', $tab );
		}
		if ( ! self::strong_enough( $new, $user->user_email ) ) {
			self::back( 'password_weak', $tab );
		}

		wp_update_user(
			array(
				'ID'        => $user->ID,
				'user_pass' => $new,
			)
		);
		wp_destroy_other_sessions(); // Sign the account out everywhere else.

		self::back( 'password_changed', $tab );
	}

	/* ------------------------------------------------------------------- photo */

	public static function photo() {
		self::guard( 'wqbk_portal_photo' );
		$tab = array( 'wqbk_tab' => 'profile' );

		if ( ! Wqbk_Settings::get( 'portal_allow_photo' ) ) {
			self::back( 'photo_bad', $tab );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() verified the nonce; the file is validated and re-encoded in Wqbk_Portal::save_photo().
		$file = isset( $_FILES['wqbk_photo'] ) && is_array( $_FILES['wqbk_photo'] ) ? $_FILES['wqbk_photo'] : array();

		if ( ! isset( $file['error'], $file['size'], $file['tmp_name'], $file['name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			self::back( 'photo_bad', $tab );
		}
		if ( (int) $file['size'] > 3 * MB_IN_BYTES ) {
			self::back( 'photo_big', $tab );
		}
		if ( ! self::throttle( 'photo_' . get_current_user_id(), 20, HOUR_IN_SECONDS ) ) {
			self::back( 'rate_limited', $tab );
		}

		$result = Wqbk_Portal::save_photo( get_current_user_id(), $file );
		self::back( is_wp_error( $result ) ? 'photo_bad' : 'photo_saved', $tab );
	}

	public static function photo_remove() {
		self::guard( 'wqbk_portal_photo_remove' );
		Wqbk_Portal::delete_photo( get_current_user_id() );
		self::back( 'photo_removed', array( 'wqbk_tab' => 'profile' ) );
	}

	/* ------------------------------------------------------------ cancel request */

	public static function cancel_request() {
		self::guard( 'wqbk_portal_cancel' );
		$user    = wp_get_current_user();
		$booking = Wqbk_Bookings::get_by_reference( self::field( 'booking', 20 ) );

		if ( ! Wqbk_Settings::get( 'portal_allow_cancel_request' ) || ! Wqbk_Portal::can_view( $booking, $user ) ) {
			self::back( 'cancel_failed' );
		}

		$args = array( 'wqbk_booking' => $booking->reference );
		if ( ! in_array( $booking->status, array( 'pending', 'awaiting_payment', 'confirmed' ), true ) || $booking->check_in < Wqbk_Settings::today() ) {
			self::back( 'cancel_failed', $args );
		}

		$data = Wqbk_Bookings::get_gateway_data( $booking->id );
		if ( empty( $data['portal_cancel_requested'] ) ) {
			Wqbk_Bookings::set_gateway_data( $booking->id, array( 'portal_cancel_requested' => time() ) );
			Wqbk_Bookings::add_note( $booking->id, 'Customer requested cancellation from the portal.' );
			Wqbk_Emails::send_cancel_request( $booking );
		}

		self::back( 'cancel_requested', $args );
	}
}
