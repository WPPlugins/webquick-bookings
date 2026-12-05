<?php
/**
 * Plugin Name:       WebQuick Bookings
 * Plugin URI:        https://webquick.co.za/
 * Description:       A date-first booking system for appointments, stays, rentals, classes and more. Customers pick a date, see what is free and book. Wording and colours are yours; bank transfer built in.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Rankify SA
 * Author URI:        https://rankify.co.za/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webquick-bookings
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WQBK_VERSION', '1.1.0' );
define( 'WQBK_DB_VERSION', '3' );

/** Add-ons check this to know which hooks and helpers exist. Bumped only on breaking changes. */
define( 'WQBK_API_VERSION', '2' );
define( 'WQBK_FILE', __FILE__ );
define( 'WQBK_DIR', plugin_dir_path( __FILE__ ) );
define( 'WQBK_URL', plugin_dir_url( __FILE__ ) );
define( 'WQBK_BASENAME', plugin_basename( __FILE__ ) );

require_once WQBK_DIR . 'includes/class-wqbk-settings.php';
require_once WQBK_DIR . 'includes/class-wqbk-install.php';
require_once WQBK_DIR . 'includes/class-wqbk-services.php';
require_once WQBK_DIR . 'includes/class-wqbk-bookings.php';
require_once WQBK_DIR . 'includes/class-wqbk-availability.php';
require_once WQBK_DIR . 'includes/class-wqbk-fields.php';
require_once WQBK_DIR . 'includes/class-wqbk-emails.php';
require_once WQBK_DIR . 'includes/class-wqbk-privacy.php';
require_once WQBK_DIR . 'includes/class-wqbk-blocks.php';
require_once WQBK_DIR . 'includes/class-wqbk-addons.php';
require_once WQBK_DIR . 'includes/payments/class-wqbk-gateway.php';
require_once WQBK_DIR . 'includes/payments/class-wqbk-gateway-bank.php';
require_once WQBK_DIR . 'includes/payments/class-wqbk-gateway-later.php';
require_once WQBK_DIR . 'includes/payments/class-wqbk-payments.php';
require_once WQBK_DIR . 'includes/class-wqbk-rest.php';
require_once WQBK_DIR . 'includes/class-wqbk-shortcode.php';
require_once WQBK_DIR . 'includes/portal/class-wqbk-portal.php';
require_once WQBK_DIR . 'includes/portal/class-wqbk-portal-actions.php';
require_once WQBK_DIR . 'includes/portal/class-wqbk-portal-views.php';

register_activation_hook( __FILE__, array( 'Wqbk_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Wqbk_Install', 'deactivate' ) );

/**
 * Boot the plugin.
 *
 * Add-ons (for example a Pro plugin) should hook into 'wqbk_loaded', which fires
 * once everything above is ready.
 */
function wqbk_init() {
	Wqbk_Install::maybe_upgrade();
	Wqbk_Emails::init();
	Wqbk_Privacy::init();
	Wqbk_REST::init();
	Wqbk_Shortcode::init();
	// Reads settings and translated text, so it waits for 'init' (WordPress 6.7+ warns about earlier translation loading).
	add_action( 'init', array( 'Wqbk_Portal', 'init' ), 1 );

	add_action( 'wqbk_expire_holds', array( 'Wqbk_Bookings', 'expire_holds' ) );

	if ( is_admin() ) {
		require_once WQBK_DIR . 'admin/class-wqbk-admin.php';
		require_once WQBK_DIR . 'admin/class-wqbk-admin-bookings.php';
		require_once WQBK_DIR . 'admin/class-wqbk-admin-calendar.php';
		require_once WQBK_DIR . 'admin/class-wqbk-admin-services.php';
		require_once WQBK_DIR . 'admin/class-wqbk-admin-settings.php';
		Wqbk_Admin::init();
		require_once WQBK_DIR . 'includes/class-wqbk-plugin-info.php';
		Wqbk_Plugin_Info::init();
	}

	/**
	 * Fires when WebQuick Bookings has finished loading.
	 */
	do_action( 'wqbk_loaded' );
}
add_action( 'plugins_loaded', 'wqbk_init' );
