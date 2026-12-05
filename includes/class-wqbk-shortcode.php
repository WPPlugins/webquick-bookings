<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [webquick_bookings] renders the date-first booking steps.
 */
class Wqbk_Shortcode {

	public static function init() {
		add_shortcode( 'webquick_bookings', array( __CLASS__, 'render' ) );
	}

	/** Inline CSS variables for the colours chosen in Settings. */
	public static function style_vars() {
		$accent    = sanitize_hex_color( Wqbk_Settings::get( 'accent_color' ) );
		$accent    = $accent ? $accent : '#4338ca';
		$highlight = sanitize_hex_color( Wqbk_Settings::get( 'highlight_color' ) );
		$highlight = $highlight ? $highlight : '#e8590c';
		return '--wqbk-accent: ' . $accent . '; --wqbk-highlight: ' . $highlight . ';';
	}

	public static function render( $atts = array() ) {
		wp_enqueue_style( 'wqbk-frontend', WQBK_URL . 'assets/css/frontend.css', array(), WQBK_VERSION );
		wp_enqueue_script( 'wqbk-frontend', WQBK_URL . 'assets/js/frontend.js', array(), WQBK_VERSION, true );

		/**
		 * Extra CSS for the booking widget (the Pro style customiser uses this). Must be plain CSS.
		 *
		 * @param string $css CSS to add after the plugin's own.
		 */
		$extra_css = apply_filters( 'wqbk_frontend_css', '' );
		if ( is_string( $extra_css ) && '' !== trim( $extra_css ) ) {
			wp_add_inline_style( 'wqbk-frontend', wp_strip_all_tags( $extra_css ) );
		}

		$boot = array( 'rest' => esc_url_raw( rest_url( 'webquick-bookings/v1/' ) ) );
		if ( is_user_logged_in() && Wqbk_Settings::get( 'portal_enabled' ) ) {
			// Lets the booking steps fetch the signed-in customer's details to pre-fill the form.
			$boot['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		wp_add_inline_script( 'wqbk-frontend', 'window.WQBK_BOOT = ' . wp_json_encode( $boot ) . ';', 'before' );

		$notice   = '';
		$show_app = true;

		// Customer returning from an external payment page (e.g. PayFast).
		// Read-only: only decides which message to show. It changes nothing and reveals no personal data.
		$status = isset( $_GET['wqbk_status'] ) && is_scalar( $_GET['wqbk_status'] ) ? sanitize_key( wp_unslash( $_GET['wqbk_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ref    = isset( $_GET['wqbk_ref'] ) && is_scalar( $_GET['wqbk_ref'] ) ? sanitize_text_field( wp_unslash( $_GET['wqbk_ref'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $status && '' !== $ref ) {
			$booking = Wqbk_Bookings::get_by_reference( $ref );

			if ( $booking && 'success' === $status ) {
				$show_app = false;
				if ( 'paid' === $booking->payment_status || 'confirmed' === $booking->status ) {
					$text = sprintf(
						/* translators: %s: booking reference */
						__( 'Payment received, thank you! Your booking %s is confirmed and a confirmation email is on its way.', 'webquick-bookings' ),
						$booking->reference
					);
				} else {
					$text = sprintf(
						/* translators: %s: booking reference */
						__( 'Thank you! Booking %s is saved and we are waiting for the payment provider to confirm your payment. You will receive an email shortly.', 'webquick-bookings' ),
						$booking->reference
					);
				}
				$notice = '<div class="wqbk-notice wqbk-notice-success" role="status">' . esc_html( $text ) . '</div>';
			} elseif ( $booking && 'cancelled' === $status ) {
				$text = sprintf(
					/* translators: %s: booking reference */
					__( 'Payment was cancelled, so booking %s is not confirmed. You can start again below.', 'webquick-bookings' ),
					$booking->reference
				);
				$notice = '<div class="wqbk-notice wqbk-notice-warning" role="status">' . esc_html( $text ) . '</div>';
			}
		}

		ob_start();
		?>
		<div class="wqbk" style="<?php echo esc_attr( self::style_vars() ); ?>">
			<?php echo wp_kses_post( $notice ); ?>
			<?php if ( $show_app ) : ?>
				<div class="wqbk-app" data-wqbk-app>
					<noscript><?php esc_html_e( 'Please enable JavaScript to make a booking.', 'webquick-bookings' ); ?></noscript>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
