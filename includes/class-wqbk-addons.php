<?php
/**
 * The Add-ons information page.
 *
 * Everything in WebQuick Bookings works on its own. Extra payment methods are separate plugins that
 * register themselves through the hooks listed in readme.txt (developer notes). This page only
 * shows which of them are active; nothing here is locked, limited or time-trialled.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the available payment add-ons.
 */
class Wqbk_Addons {

	/**
	 * Add-ons that exist as separate plugins.
	 * An add-on shows as active when it adds its slug to the 'wqbk_installed_addons' filter.
	 *
	 * @return array[] Each row has slug, name and text.
	 */
	public static function catalog() {
		return apply_filters(
			'wqbk_addons_catalog',
			array(
				array(
					'slug' => 'payfast',
					'name' => __( 'PayFast', 'webquick-bookings' ),
					'text' => __( 'Card and instant EFT payments in South Africa.', 'webquick-bookings' ),
				),
				array(
					'slug' => 'paypal',
					'name' => __( 'PayPal', 'webquick-bookings' ),
					'text' => __( 'PayPal checkout, with currency conversion when your site currency is not supported by PayPal.', 'webquick-bookings' ),
				),
			)
		);
	}

	/**
	 * Slugs of the add-ons currently active.
	 *
	 * @return string[]
	 */
	public static function installed() {
		return array_map( 'sanitize_key', (array) apply_filters( 'wqbk_installed_addons', array() ) );
	}

	/** Render the Add-ons screen. */
	public static function render_page() {
		if ( ! current_user_can( Wqbk_Admin::cap() ) ) {
			return;
		}

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Add-Ons', 'webquick-bookings' ) . '</h1>';
		echo '<p class="wqbk-lead">' . esc_html__( 'Everything in WebQuick Bookings works on its own, with no limits and no trial period. Online payment methods are separate add-on plugins: install and activate one and it appears under Bookings > Settings > Payments.', 'webquick-bookings' ) . '</p>';

		echo '<table class="widefat wqbk-compare"><thead><tr><th>' . esc_html__( 'Add-on', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'Status', 'webquick-bookings' ) . '</th></tr></thead><tbody>';
		$installed = self::installed();
		foreach ( self::catalog() as $addon ) {
			if ( in_array( $addon['slug'], $installed, true ) ) {
				$badge = '<span class="wqbk-badge wqbk-badge-confirmed">' . esc_html__( 'Active', 'webquick-bookings' ) . '</span>';
			} else {
				$badge = '<span class="wqbk-badge wqbk-badge-awaiting_payment">' . esc_html__( 'Not installed', 'webquick-bookings' ) . '</span>';
			}
			echo '<tr><td><strong>' . esc_html( $addon['name'] ) . '</strong><br><span class="description">' . esc_html( $addon['text'] ) . '</span></td><td>' . wp_kses_post( $badge ) . '</td></tr>';
		}
		echo '</tbody></table>';

		Wqbk_Admin::hint(
			sprintf(
				/* translators: %s: link to the Payments page */
				esc_html__( 'Bank transfer and pay later are built in and need no add-on. Set them up under %s.', 'webquick-bookings' ),
				'<a href="' . esc_url( Wqbk_Admin::url( 'wqbk-payments' ) ) . '">' . esc_html__( 'Bookings > Settings > Payments', 'webquick-bookings' ) . '</a>'
			)
		);
		echo '<p><a class="button button-primary" href="' . esc_url( 'https://webquick.co.za/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get add-ons at webquick.co.za', 'webquick-bookings' ) . '</a></p>';
		echo '</div>';
	}
}
