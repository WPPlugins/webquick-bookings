<?php
/**
 * Portal screens. Everything printed here is escaped at the point of output.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Portal_Views {

	/** Notice codes used in the redirect URLs: type and text. The URL never carries free text. */
	private static function messages() {
		return array(
			'registered'        => array( 'success', __( 'Your account is ready. We emailed you a link to confirm your email address.', 'webquick-bookings' ) ),
			'verify_sent'       => array( 'success', __( 'We sent you a new confirmation email.', 'webquick-bookings' ) ),
			'verified'          => array( 'success', __( 'Your email address is confirmed.', 'webquick-bookings' ) ),
			'verify_failed'     => array( 'error', __( 'That confirmation link is not valid or has expired. Log in and ask for a new one.', 'webquick-bookings' ) ),
			'login_failed'      => array( 'error', __( 'The email address or password was not right. Try again, or reset your password.', 'webquick-bookings' ) ),
			'login_needed'      => array( 'error', __( 'Please log in first.', 'webquick-bookings' ) ),
			'bad_nonce'         => array( 'error', __( 'That form has expired. Please try again.', 'webquick-bookings' ) ),
			'register_failed'   => array( 'error', __( 'We could not create an account with those details. If you already have an account, log in or reset your password.', 'webquick-bookings' ) ),
			'register_invalid'  => array( 'error', __( 'Please fill in every field with valid details.', 'webquick-bookings' ) ),
			'rate_limited'      => array( 'error', __( 'Too many attempts. Please wait a few minutes and try again.', 'webquick-bookings' ) ),
			'password_mismatch' => array( 'error', __( 'The two passwords do not match.', 'webquick-bookings' ) ),
			'password_weak'     => array( 'error', __( 'Use at least 10 characters, and not your email address.', 'webquick-bookings' ) ),
			'password_wrong'    => array( 'error', __( 'Your current password is not correct.', 'webquick-bookings' ) ),
			'password_changed'  => array( 'success', __( 'Your password was changed. Other devices have been logged out.', 'webquick-bookings' ) ),
			'profile_saved'     => array( 'success', __( 'Your details were saved.', 'webquick-bookings' ) ),
			'profile_invalid'   => array( 'error', __( 'Please enter your first and last name and a valid phone number.', 'webquick-bookings' ) ),
			'photo_saved'       => array( 'success', __( 'Your photo was updated.', 'webquick-bookings' ) ),
			'photo_removed'     => array( 'success', __( 'Your photo was removed.', 'webquick-bookings' ) ),
			'photo_bad'         => array( 'error', __( 'That image could not be used. Please upload a JPG, PNG or WebP photo.', 'webquick-bookings' ) ),
			'photo_big'         => array( 'error', __( 'That image is too large. The limit is 3 MB.', 'webquick-bookings' ) ),
			'cancel_requested'  => array( 'success', __( 'We have sent your cancellation request and will be in touch.', 'webquick-bookings' ) ),
			'cancel_failed'     => array( 'error', __( 'We could not send that cancellation request.', 'webquick-bookings' ) ),
		);
	}

	/** Read-only query argument for display. */
	private static function query_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, changes nothing.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	public static function notice() {
		$code     = sanitize_key( self::query_text( 'wqbk_notice' ) );
		$messages = self::messages();
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		list( $type, $text ) = $messages[ $code ];
		if ( 'error' === $type ) {
			echo '<div class="wqbk-error" role="alert">' . esc_html( $text ) . '</div>';
		} else {
			echo '<div class="wqbk-notice wqbk-notice-success" role="status">' . esc_html( $text ) . '</div>';
		}
	}

	/* ------------------------------------------------------------------ helpers */

	private static function form_start( $action, $multipart = false ) {
		echo '<form method="post" class="wqbk-portal-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	/**
	 * One labelled input.
	 *
	 * @param string $name  Field name.
	 * @param string $label Visible label.
	 * @param string $type  Input type.
	 * @param string $value Current value.
	 * @param array  $attrs Extra attributes (autocomplete, required, minlength, maxlength).
	 */
	private static function input( $name, $label, $type, $value = '', array $attrs = array() ) {
		$id      = 'wqbk-p-' . $name;
		$allowed = array( 'autocomplete', 'required', 'minlength', 'maxlength' );

		echo '<div class="wqbk-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"';
		foreach ( $attrs as $key => $val ) {
			if ( in_array( $key, $allowed, true ) ) {
				echo ' ' . esc_attr( $key ) . '="' . esc_attr( $val ) . '"';
			}
		}
		echo '></div>';
	}

	/** The customer's photo, or their initials. Never calls an external avatar service. */
	private static function avatar( $user, $large = false ) {
		$size = $large ? 96 : 64;
		$url  = Wqbk_Portal::photo_url( $user->ID );
		if ( '' !== $url ) {
			echo '<img class="wqbk-avatar" src="' . esc_url( $url ) . '" alt="" width="' . (int) $size . '" height="' . (int) $size . '">';
			return;
		}
		$first    = trim( (string) $user->first_name );
		$last     = trim( (string) $user->last_name );
		$initials = function_exists( 'mb_substr' )
			? mb_strtoupper( mb_substr( $first, 0, 1 ) . mb_substr( $last, 0, 1 ) )
			: strtoupper( substr( $first, 0, 1 ) . substr( $last, 0, 1 ) );
		if ( '' === $initials ) {
			$initials = strtoupper( substr( (string) $user->user_email, 0, 1 ) );
		}
		echo '<span class="wqbk-avatar wqbk-avatar-initials" aria-hidden="true" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px;line-height:' . (int) $size . 'px;">' . esc_html( $initials ) . '</span>';
	}

	private static function badge( $status ) {
		$labels = Wqbk_Bookings::statuses() + Wqbk_Bookings::payment_statuses();
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		echo '<span class="wqbk-badge wqbk-badge-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/* ----------------------------------------------------------- signed-out view */

	/** Adds the portal marker and nonce to the core login form. */
	public static function login_extras( $content ) {
		return $content . '<input type="hidden" name="wqbk_portal" value="1">' . wp_nonce_field( 'wqbk_portal_login', 'wqbk_portal_nonce', false, false );
	}

	public static function guest() {
		echo '<div class="wqbk-portal-guest">';

		echo '<section class="wqbk-panel"><h2 class="wqbk-title">' . esc_html__( 'Log in', 'webquick-bookings' ) . '</h2>';
		add_filter( 'login_form_bottom', array( __CLASS__, 'login_extras' ) );
		// The form markup is generated and escaped by WordPress.
		echo wp_login_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'echo'           => false,
				'redirect'       => Wqbk_Portal::url(),
				'form_id'        => 'wqbk-loginform',
				'label_username' => __( 'Email address', 'webquick-bookings' ),
				'label_password' => __( 'Password', 'webquick-bookings' ),
				'label_remember' => __( 'Remember me', 'webquick-bookings' ),
				'label_log_in'   => __( 'Log in', 'webquick-bookings' ),
				'id_username'    => 'wqbk-user-login',
				'id_password'    => 'wqbk-user-pass',
				'id_remember'    => 'wqbk-rememberme',
				'id_submit'      => 'wqbk-submit',
				'remember'       => true,
			)
		);
		remove_filter( 'login_form_bottom', array( __CLASS__, 'login_extras' ) );
		echo '<p class="wqbk-hint"><a href="' . esc_url( wp_lostpassword_url( Wqbk_Portal::url() ) ) . '">' . esc_html__( 'Forgot your password?', 'webquick-bookings' ) . '</a></p></section>';

		if ( Wqbk_Settings::get( 'portal_allow_register' ) ) {
			echo '<section class="wqbk-panel"><h2 class="wqbk-title">' . esc_html__( 'Create an account', 'webquick-bookings' ) . '</h2>';
			echo '<p class="wqbk-hint">' . esc_html__( 'Use the email address you booked with. We will email you a link to confirm it before showing your bookings.', 'webquick-bookings' ) . '</p>';
			self::form_start( 'wqbk_portal_register' );
			echo '<div class="wqbk-row">';
			self::input(
				'first_name',
				__( 'First name', 'webquick-bookings' ),
				'text',
				'',
				array(
					'required'     => 'required',
					'autocomplete' => 'given-name',
					'maxlength'    => '60',
				)
			);
			self::input(
				'last_name',
				__( 'Last name', 'webquick-bookings' ),
				'text',
				'',
				array(
					'required'     => 'required',
					'autocomplete' => 'family-name',
					'maxlength'    => '60',
				)
			);
			echo '</div>';
			self::input(
				'email',
				__( 'Email address', 'webquick-bookings' ),
				'email',
				'',
				array(
					'required'     => 'required',
					'autocomplete' => 'email',
				)
			);
			self::input(
				'phone',
				__( 'Phone (optional)', 'webquick-bookings' ),
				'tel',
				'',
				array(
					'autocomplete' => 'tel',
					'maxlength'    => '25',
				)
			);
			self::input(
				'password',
				__( 'Password (at least 10 characters)', 'webquick-bookings' ),
				'password',
				'',
				array(
					'required'     => 'required',
					'autocomplete' => 'new-password',
					'minlength'    => '10',
				)
			);
			self::input(
				'password2',
				__( 'Repeat password', 'webquick-bookings' ),
				'password',
				'',
				array(
					'required'     => 'required',
					'autocomplete' => 'new-password',
					'minlength'    => '10',
				)
			);
			echo '<div class="wqbk-hp" aria-hidden="true"><label for="wqbk-p-website">' . esc_html__( 'Leave this field empty', 'webquick-bookings' ) . '</label><input id="wqbk-p-website" type="text" name="website" tabindex="-1" autocomplete="off" value=""></div>';
			echo '<div class="wqbk-actions"><button type="submit" class="wqbk-btn">' . esc_html__( 'Create account', 'webquick-bookings' ) . '</button></div></form></section>';
		}

		echo '</div>';
	}

	/* ------------------------------------------------------------ signed-in view */

	public static function account( $user ) {
		$verified = Wqbk_Portal::is_verified( $user );

		$tabs = apply_filters(
			'wqbk_portal_tabs',
			array(
				'bookings' => __( 'My bookings', 'webquick-bookings' ),
				'profile'  => __( 'Profile', 'webquick-bookings' ),
				'password' => __( 'Password', 'webquick-bookings' ),
			)
		);
		$tab  = sanitize_key( self::query_text( 'wqbk_tab' ) );
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'bookings';
		}

		echo '<header class="wqbk-portal-head">';
		self::avatar( $user );
		echo '<div class="wqbk-portal-who"><strong>' . esc_html( $user->display_name ) . '</strong><span>' . esc_html( $user->user_email ) . '</span></div>';
		echo '<a class="wqbk-btn wqbk-btn-ghost" href="' . esc_url( wp_logout_url( Wqbk_Portal::url() ) ) . '">' . esc_html__( 'Log out', 'webquick-bookings' ) . '</a>';
		echo '</header>';

		if ( ! $verified ) {
			echo '<div class="wqbk-notice wqbk-notice-warning"><p>';
			/* translators: %s: customer's email address */
			echo esc_html( sprintf( __( 'Please confirm %s to see your bookings. We sent a confirmation link to that address.', 'webquick-bookings' ), $user->user_email ) );
			echo '</p>';
			self::form_start( 'wqbk_portal_resend' );
			echo '<button type="submit" class="wqbk-btn wqbk-btn-ghost">' . esc_html__( 'Send the link again', 'webquick-bookings' ) . '</button></form></div>';
		}

		echo '<nav class="wqbk-tabs" aria-label="' . esc_attr__( 'Account sections', 'webquick-bookings' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			echo '<a class="wqbk-tab' . ( $slug === $tab ? ' is-active' : '' ) . '"' . ( $slug === $tab ? ' aria-current="page"' : '' ) . ' href="' . esc_url( Wqbk_Portal::url( array( 'wqbk_tab' => $slug ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><section class="wqbk-panel">';

		switch ( $tab ) {
			case 'bookings':
				self::bookings_tab( $user, $verified );
				break;
			case 'profile':
				self::profile_tab( $user );
				break;
			case 'password':
				self::password_tab();
				break;
			default:
				/**
				 * Print the content of a tab added with the 'wqbk_portal_tabs' filter.
				 *
				 * @param string  $tab  Tab slug.
				 * @param WP_User $user Signed-in customer.
				 */
				do_action( 'wqbk_portal_tab_content', $tab, $user );
		}

		echo '</section>';
	}

	/* ----------------------------------------------------------------- bookings */

	private static function bookings_tab( $user, $verified ) {
		if ( ! $verified ) {
			echo '<h2 class="wqbk-title">' . esc_html__( 'My bookings', 'webquick-bookings' ) . '</h2>';
			echo '<p class="wqbk-hint">' . esc_html__( 'Your bookings will appear here once your email address is confirmed.', 'webquick-bookings' ) . '</p>';
			return;
		}

		$reference = self::query_text( 'wqbk_booking' );
		if ( '' !== $reference ) {
			self::booking_detail( $user, $reference );
			return;
		}

		echo '<h2 class="wqbk-title">' . esc_html__( 'My bookings', 'webquick-bookings' ) . '</h2>';
		$all = Wqbk_Portal::bookings_for( $user );
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'You have no bookings yet.', 'webquick-bookings' ) . '</p>';
			return;
		}

		$today    = Wqbk_Settings::today();
		$upcoming = array();
		$past     = array();
		foreach ( $all as $booking ) {
			if ( 'cancelled' !== $booking->status && $booking->check_out >= $today ) {
				$upcoming[] = $booking;
			} else {
				$past[] = $booking;
			}
		}
		usort(
			$upcoming,
			function ( $a, $b ) {
				return strcmp( $a->check_in, $b->check_in );
			}
		);

		foreach ( array(
			__( 'Upcoming', 'webquick-bookings' ) => $upcoming,
			__( 'Past and cancelled', 'webquick-bookings' ) => $past,
		) as $heading => $rows ) {
			if ( ! $rows ) {
				continue;
			}
			echo '<h3 class="wqbk-subtitle">' . esc_html( $heading ) . '</h3><div class="wqbk-bookings">';
			foreach ( $rows as $booking ) {
				self::booking_card( $booking );
			}
			echo '</div>';
		}
	}

	private static function booking_card( $booking ) {
		$service = Wqbk_Services::get( $booking->service_id );
		$link    = Wqbk_Portal::url(
			array(
				'wqbk_tab'     => 'bookings',
				'wqbk_booking' => $booking->reference,
			)
		);

		echo '<article class="wqbk-booking"><div class="wqbk-booking-main">';
		echo '<a class="wqbk-booking-ref" href="' . esc_url( $link ) . '">' . esc_html( $booking->reference ) . '</a>';
		echo '<span class="wqbk-booking-name">' . esc_html( $service ? $service->name : __( '(removed)', 'webquick-bookings' ) ) . '</span>';
		echo '<span class="wqbk-booking-dates">' . esc_html( Wqbk_Settings::when( $booking ) . ', ' . $booking->nights . ' ' . Wqbk_Availability::unit_label( $booking->nights ) ) . '</span>';
		echo '</div><div class="wqbk-booking-side"><strong>' . esc_html( Wqbk_Settings::money( $booking->total ) ) . '</strong>';
		self::badge( $booking->status );
		echo '</div></article>';
	}

	private static function booking_detail( $user, $reference ) {
		$booking = Wqbk_Bookings::get_by_reference( $reference );
		$back    = Wqbk_Portal::url( array( 'wqbk_tab' => 'bookings' ) );

		echo '<p><a class="wqbk-link" href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'All my bookings', 'webquick-bookings' ) . '</a></p>';

		if ( ! Wqbk_Portal::can_view( $booking, $user ) ) {
			echo '<p>' . esc_html__( 'We could not find that booking.', 'webquick-bookings' ) . '</p>';
			return;
		}

		$service = Wqbk_Services::get( $booking->service_id );
		$gateway = Wqbk_Payments::get( $booking->payment_method );

		echo '<h2 class="wqbk-title">' . esc_html( sprintf( /* translators: %s: booking reference */ __( 'Booking %s', 'webquick-bookings' ), $booking->reference ) ) . '</h2>';

		$rows = array(
			ucfirst( Wqbk_Settings::get( 'service_singular' ) ) => $service ? $service->name : __( '(removed)', 'webquick-bookings' ),
			Wqbk_Settings::get( 'label_start' )         => Wqbk_Settings::format_date( $booking->check_in ),
			Wqbk_Settings::get( 'label_end' )           => Wqbk_Settings::format_date( $booking->check_out ),
			Wqbk_Settings::get( 'label_duration' )      => $booking->nights . ' ' . Wqbk_Availability::unit_label( $booking->nights ),
			ucfirst( Wqbk_Settings::get( 'guest_plural' ) ) => (string) $booking->guests,
			__( 'Total', 'webquick-bookings' )          => Wqbk_Settings::money( $booking->total ),
			__( 'Payment method', 'webquick-bookings' ) => $gateway ? $gateway->get_title() : (string) $booking->payment_method,
		);
		foreach ( Wqbk_Bookings::custom_rows( $booking ) as $row ) {
			if ( isset( $row['label'], $row['value'] ) && '' !== trim( (string) $row['value'] ) ) {
				$rows[ (string) $row['label'] ] = (string) $row['value'];
			}
		}

		echo '<dl class="wqbk-summary">';
		echo '<div class="wqbk-sum-row"><dt>' . esc_html__( 'Status', 'webquick-bookings' ) . '</dt><dd>';
		self::badge( $booking->status );
		echo ' ';
		self::badge( $booking->payment_status );
		echo '</dd></div>';
		foreach ( $rows as $label => $value ) {
			echo '<div class="wqbk-sum-row"><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
		echo '</dl>';

		if ( 'awaiting_payment' === $booking->status && 'bank_transfer' === $booking->payment_method ) {
			$bank = Wqbk_Payments::get( 'bank_transfer' );
			if ( $bank && $bank->is_available() ) {
				echo '<h3 class="wqbk-subtitle">' . esc_html__( 'How to pay', 'webquick-bookings' ) . '</h3>';
				echo '<pre class="wqbk-bank">' . esc_html( (string) $bank->get_option( 'bank_details' ) ) . '</pre>';
				echo '<p class="wqbk-hint">' . esc_html__( 'Please use your booking reference as the payment reference.', 'webquick-bookings' ) . '</p>';
			}
		}

		if ( Wqbk_Settings::get( 'portal_allow_cancel_request' ) && in_array( $booking->status, array( 'pending', 'awaiting_payment', 'confirmed' ), true ) && $booking->check_in >= Wqbk_Settings::today() ) {
			$data = Wqbk_Bookings::get_gateway_data( $booking->id );
			if ( ! empty( $data['portal_cancel_requested'] ) ) {
				echo '<p class="wqbk-hint">' . esc_html__( 'You have asked to cancel this booking. We will be in touch.', 'webquick-bookings' ) . '</p>';
			} else {
				self::form_start( 'wqbk_portal_cancel' );
				echo '<input type="hidden" name="booking" value="' . esc_attr( $booking->reference ) . '">';
				echo '<div class="wqbk-actions"><button type="submit" class="wqbk-btn wqbk-btn-ghost">' . esc_html__( 'Request cancellation', 'webquick-bookings' ) . '</button></div></form>';
			}
		}

		/**
		 * Lets add-ons print more on the customer's booking page (invoices, rebooking...).
		 *
		 * @param object  $booking Booking row.
		 * @param WP_User $user    Signed-in customer.
		 */
		do_action( 'wqbk_portal_booking_detail', $booking, $user );
	}

	/* ---------------------------------------------------------- profile + password */

	private static function profile_tab( $user ) {
		echo '<h2 class="wqbk-title">' . esc_html__( 'Profile', 'webquick-bookings' ) . '</h2>';

		echo '<div class="wqbk-photo">';
		self::avatar( $user, true );
		if ( Wqbk_Settings::get( 'portal_allow_photo' ) ) {
			echo '<div class="wqbk-photo-forms">';
			self::form_start( 'wqbk_portal_photo', true );
			echo '<div class="wqbk-field"><label for="wqbk-p-photo">' . esc_html__( 'Profile photo (JPG, PNG or WebP, up to 3 MB)', 'webquick-bookings' ) . '</label>';
			echo '<input id="wqbk-p-photo" type="file" name="wqbk_photo" accept="image/jpeg,image/png,image/webp" required></div>';
			echo '<button type="submit" class="wqbk-btn">' . esc_html__( 'Upload photo', 'webquick-bookings' ) . '</button></form>';
			if ( '' !== Wqbk_Portal::photo_url( $user->ID ) ) {
				self::form_start( 'wqbk_portal_photo_remove' );
				echo '<button type="submit" class="wqbk-link">' . esc_html__( 'Remove photo', 'webquick-bookings' ) . '</button></form>';
			}
			echo '</div>';
		}
		echo '</div>';

		self::form_start( 'wqbk_portal_profile' );
		echo '<div class="wqbk-row">';
		self::input(
			'first_name',
			__( 'First name', 'webquick-bookings' ),
			'text',
			(string) $user->first_name,
			array(
				'required'     => 'required',
				'autocomplete' => 'given-name',
				'maxlength'    => '60',
			)
		);
		self::input(
			'last_name',
			__( 'Last name', 'webquick-bookings' ),
			'text',
			(string) $user->last_name,
			array(
				'required'     => 'required',
				'autocomplete' => 'family-name',
				'maxlength'    => '60',
			)
		);
		echo '</div>';
		self::input(
			'phone',
			__( 'Phone', 'webquick-bookings' ),
			'tel',
			(string) get_user_meta( $user->ID, 'wqbk_phone', true ),
			array(
				'autocomplete' => 'tel',
				'maxlength'    => '25',
			)
		);
		echo '<p class="wqbk-hint">' . esc_html__( 'Email address:', 'webquick-bookings' ) . ' <strong>' . esc_html( $user->user_email ) . '</strong>. ' . esc_html__( 'To use a different address, please contact us.', 'webquick-bookings' ) . '</p>';
		echo '<div class="wqbk-actions"><button type="submit" class="wqbk-btn">' . esc_html__( 'Save details', 'webquick-bookings' ) . '</button></div></form>';
	}

	private static function password_tab() {
		echo '<h2 class="wqbk-title">' . esc_html__( 'Change password', 'webquick-bookings' ) . '</h2>';
		self::form_start( 'wqbk_portal_password' );
		self::input(
			'current_password',
			__( 'Current password', 'webquick-bookings' ),
			'password',
			'',
			array(
				'required'     => 'required',
				'autocomplete' => 'current-password',
			)
		);
		self::input(
			'new_password',
			__( 'New password (at least 10 characters)', 'webquick-bookings' ),
			'password',
			'',
			array(
				'required'     => 'required',
				'autocomplete' => 'new-password',
				'minlength'    => '10',
			)
		);
		self::input(
			'confirm_password',
			__( 'Repeat new password', 'webquick-bookings' ),
			'password',
			'',
			array(
				'required'     => 'required',
				'autocomplete' => 'new-password',
				'minlength'    => '10',
			)
		);
		echo '<div class="wqbk-actions"><button type="submit" class="wqbk-btn">' . esc_html__( 'Change password', 'webquick-bookings' ) . '</button></div></form>';
	}
}
