<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu, shared helpers and the dashboard page.
 */
class Wqbk_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'highlight_parent' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_css' ) );
		add_filter( 'plugin_action_links_' . WQBK_BASENAME, array( __CLASS__, 'action_links' ) );

		$handlers = array(
			'wqbk_save_service'       => array( 'Wqbk_Admin_Services', 'handle_save_service' ),
			'wqbk_delete_service'     => array( 'Wqbk_Admin_Services', 'handle_delete_service' ),
			'wqbk_save_block'         => array( 'Wqbk_Admin_Services', 'handle_save_block' ),
			'wqbk_delete_block'       => array( 'Wqbk_Admin_Services', 'handle_delete_block' ),
			'wqbk_save_booking'       => array( 'Wqbk_Admin_Bookings', 'handle_save' ),
			'wqbk_booking_action'     => array( 'Wqbk_Admin_Bookings', 'handle_action' ),
			'wqbk_save_notes'         => array( 'Wqbk_Admin_Bookings', 'handle_save_notes' ),
			'wqbk_export_bookings'    => array( 'Wqbk_Admin_Bookings', 'handle_export' ),
			'wqbk_save_fields'        => array( 'Wqbk_Admin_Settings', 'handle_save_fields' ),
			'wqbk_save_gateway'       => array( 'Wqbk_Admin_Settings', 'handle_save_gateway' ),
			'wqbk_save_settings'      => array( 'Wqbk_Admin_Settings', 'handle_save_settings' ),
			'wqbk_create_portal_page' => array( 'Wqbk_Admin_Settings', 'handle_create_portal_page' ),
		);
		foreach ( $handlers as $action => $callback ) {
			add_action( 'admin_post_' . $action, $callback );
		}
	}

	/** Capability needed to manage bookings. Filterable for custom roles. */
	public static function cap() {
		return apply_filters( 'wqbk_capability', 'manage_options' );
	}

	/* ------------------------------------------------------------------- menu */

	public static function menu() {
		$cap = self::cap();

		add_menu_page( __( 'Bookings', 'webquick-bookings' ), __( 'Bookings', 'webquick-bookings' ), $cap, 'wqbk', array( __CLASS__, 'page_dashboard' ), 'none', 26 ); // The icon is drawn by menu_icon_css() so it is always white.
		add_submenu_page( 'wqbk', __( 'Dashboard', 'webquick-bookings' ), __( 'Dashboard', 'webquick-bookings' ), $cap, 'wqbk', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'wqbk', __( 'Bookings', 'webquick-bookings' ), __( 'All Bookings', 'webquick-bookings' ), $cap, 'wqbk-bookings', array( 'Wqbk_Admin_Bookings', 'render' ) );
		add_submenu_page( 'wqbk', __( 'Calendar', 'webquick-bookings' ), __( 'Calendar', 'webquick-bookings' ), $cap, 'wqbk-calendar', array( 'Wqbk_Admin_Calendar', 'render' ) );
		add_submenu_page( 'wqbk', __( 'Bookable Items', 'webquick-bookings' ), __( 'Bookable Items', 'webquick-bookings' ), $cap, 'wqbk-services', array( 'Wqbk_Admin_Services', 'render_services' ) );
		add_submenu_page( 'wqbk', __( 'Blocked Dates', 'webquick-bookings' ), __( 'Blocked Dates', 'webquick-bookings' ), $cap, 'wqbk-blocks', array( 'Wqbk_Admin_Services', 'render_blocks' ) );
		add_submenu_page( 'wqbk', __( 'Custom Fields', 'webquick-bookings' ), __( 'Custom Fields', 'webquick-bookings' ), $cap, 'wqbk-fields', array( 'Wqbk_Admin_Settings', 'render_fields' ) );
		add_submenu_page( 'wqbk', __( 'Payments', 'webquick-bookings' ), __( 'Payments', 'webquick-bookings' ), $cap, 'wqbk-payments', array( 'Wqbk_Admin_Settings', 'render_payments' ) );
		add_submenu_page( 'wqbk', __( 'Shortcodes', 'webquick-bookings' ), __( 'Shortcodes', 'webquick-bookings' ), $cap, 'wqbk-shortcodes', array( 'Wqbk_Admin_Settings', 'render_shortcodes' ) );
		add_submenu_page( 'wqbk', __( 'Settings', 'webquick-bookings' ), __( 'Settings', 'webquick-bookings' ), $cap, 'wqbk-settings', array( 'Wqbk_Admin_Settings', 'render_settings' ) );
		add_submenu_page( 'wqbk', __( 'Add-Ons', 'webquick-bookings' ), __( 'Add-Ons', 'webquick-bookings' ), $cap, 'wqbk-addons', array( 'Wqbk_Addons', 'render_page' ) );

		/**
		 * Lets add-ons add their own pages under the Bookings menu.
		 *
		 * @param string $parent_slug Parent menu slug.
		 * @param string $capability  Capability required to manage bookings.
		 */
		do_action( 'wqbk_admin_menu', 'wqbk', $cap );
	}

	/**
	 * Pages that stay reachable (by tab or link) but are left out of the sidebar, as child slug => the
	 * sidebar item to highlight instead. Keeps the menu short. Add-ons can add their own pages.
	 *
	 * @return array
	 */
	public static function hidden_pages() {
		$map = array(
			'wqbk-payments'   => 'wqbk-settings',
			'wqbk-fields'     => 'wqbk-settings',
			'wqbk-shortcodes' => 'wqbk-settings',
		);
		return (array) apply_filters( 'wqbk_hidden_menu_pages', $map );
	}

	/**
	 * CSS that hides the grouped pages from the sidebar. They stay registered (hiding them in PHP would make
	 * WordPress refuse access to them), so their URLs and tabs still work.
	 */
	private static function hidden_menu_css() {
		$css = '';
		foreach ( array_keys( self::hidden_pages() ) as $slug ) {
			$css .= '#adminmenu .wp-submenu a[href$="page=' . sanitize_key( $slug ) . '"]{display:none}';
		}
		return $css;
	}

	/** Keep the parent item lit while one of its grouped pages is open. */
	public static function highlight_parent( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, only picks which menu item is highlighted.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$hidden = self::hidden_pages();
		return isset( $hidden[ $page ] ) ? $hidden[ $page ] : $submenu_file;
	}

	/**
	 * A row of tabs at the top of a screen.
	 *
	 * @param string $current Slug of the open page.
	 * @param array  $tabs    Page slug => label.
	 */
	public static function tabs( $current, array $tabs ) {
		echo '<h2 class="nav-tab-wrapper wqbk-tabs">';
		foreach ( $tabs as $slug => $label ) {
			echo '<a class="nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
	}

	/** Tabs shared by Settings, Payments, Custom Fields and Shortcodes. */
	public static function settings_tabs( $current ) {
		self::tabs(
			$current,
			array(
				'wqbk-settings'   => __( 'Settings', 'webquick-bookings' ),
				'wqbk-payments'   => __( 'Payments', 'webquick-bookings' ),
				'wqbk-fields'     => __( 'Custom Fields', 'webquick-bookings' ),
				'wqbk-shortcodes' => __( 'Shortcodes', 'webquick-bookings' ),
			)
		);
	}

	public static function action_links( $links ) {
		$extra = array(
			'<a href="' . esc_url( self::url( 'wqbk-settings' ) ) . '">' . esc_html__( 'Settings', 'webquick-bookings' ) . '</a>',
		);
		return array_merge( $extra, $links );
	}

	/**
	 * White sidebar icon, 20px, centred like WordPress's own menu icons.
	 * Printed on every admin screen (the menu is), so it is a tiny inline style rather than the plugin stylesheet.
	 */
	public static function menu_icon_css() {
		$url = esc_url( WQBK_URL . 'assets/img/menu-icon.svg' );
		wp_register_style( 'wqbk-menu-icon', false, array(), WQBK_VERSION );
		wp_enqueue_style( 'wqbk-menu-icon' );
		wp_add_inline_style(
			'wqbk-menu-icon',
			'#adminmenu .toplevel_page_wqbk .wp-menu-image{background:url("' . $url . '") no-repeat center / 18px 18px;}#adminmenu .toplevel_page_wqbk .wp-menu-image:before{content:"";}' . self::hidden_menu_css()
		);
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'wqbk' ) ) {
			return;
		}
		wp_enqueue_style( 'wqbk-admin', WQBK_URL . 'assets/css/admin.css', array(), WQBK_VERSION );
		if ( false !== strpos( (string) $hook, 'wqbk-services' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'wqbk-admin', WQBK_URL . 'assets/js/admin.js', array( 'jquery' ), WQBK_VERSION, true );
		wp_localize_script(
			'wqbk-admin',
			'WQBK_ADMIN',
			array(
				'copy'        => __( 'Copy', 'webquick-bookings' ),
				'copied'      => __( 'Copied', 'webquick-bookings' ),
				'chooseImage' => __( 'Choose image', 'webquick-bookings' ),
				'useImage'    => __( 'Use this image', 'webquick-bookings' ),
			)
		);
	}

	/* --------------------------------------------------------------- helpers */

	public static function url( $page, array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	/** Nonce-protected link to an admin-post action (for GET links such as delete). */
	public static function action_url( $action, array $args = array() ) {
		$args['action'] = $action;
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $action );
	}

	/** Verify capability and nonce for an admin-post handler. Call first in every handler. */
	public static function check( $action ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'webquick-bookings' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Posted array (or scalar) with every value sanitised and unslashed.
	 * Handlers must call check() first, which verifies the nonce.
	 */
	public static function posted_array( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqbk_Admin::check().
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in check(); map_deep sanitises every value.
		return map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_textarea_field' );
	}

	public static function posted_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqbk_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function posted_textarea( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqbk_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function posted_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in Wqbk_Admin::check().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
	}

	/** Integer from the query string for GET actions that passed check(). */
	public static function requested_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce is verified in Wqbk_Admin::check().
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
	}

	/** Read-only query-string filter (list screens). No state is changed by these. */
	public static function query_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	public static function query_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
	}

	public static function redirect( $page, array $args = array() ) {
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/**
	 * Open a POST form for an admin-post handler (adds action field and nonce).
	 *
	 * @param string $action  Handler action name.
	 * @param array  $hidden  Extra hidden fields.
	 * @param string $confirm Optional confirmation question shown before submitting.
	 */
	public static function form_start( $action, array $hidden = array(), $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $confirm ? ' data-wqbk-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	/** Branded header at the top of every plugin screen: icon, name, version and a link to the WebQuick site. */
	public static function brand_header() {
		echo '<div class="wqbk-brand">';
		echo '<img class="wqbk-brand-icon" src="' . esc_url( WQBK_URL . 'assets/img/icon.svg' ) . '" alt="" width="46" height="46">';
		echo '<div class="wqbk-brand-text"><span class="wqbk-brand-line"><span class="wqbk-brand-name">' . esc_html__( 'WebQuick Bookings', 'webquick-bookings' ) . '</span>';
		echo '<span class="wqbk-brand-version">' . esc_html( 'v' . WQBK_VERSION ) . '</span></span>';
		echo '<span class="wqbk-brand-tag">' . esc_html__( 'Date-first booking system', 'webquick-bookings' ) . '</span></div>';
		echo '<span class="wqbk-brand-actions">';
		echo '<a class="wqbk-brand-site" href="' . esc_url( 'https://webquick.co.za/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'webquick.co.za', 'webquick-bookings' ) . '</a>';
		echo '</span></div>';
	}

	/**
	 * A tip line starting with the word "Hint:". $html may contain <code>, <strong>, <em> and links;
	 * escape any variable text before passing it in.
	 */
	public static function hint( $html ) {
		$allowed = array(
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
		echo '<p class="description wqbk-hint-line"><strong>' . esc_html__( 'Hint:', 'webquick-bookings' ) . '</strong> ' . wp_kses( $html, $allowed ) . '</p>';
	}

	/** A shortcode wrapped for use inside a hint. */
	public static function code( $shortcode ) {
		return '<code>' . esc_html( $shortcode ) . '</code>';
	}

	public static function notices() {
		$msg = self::query_text( 'wqbk_msg' );
		$err = self::query_text( 'wqbk_err' );
		if ( '' !== $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		if ( '' !== $err ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $err ) . '</p></div>';
		}
	}

	/** Status badge. Returns markup that is already escaped. */
	public static function badge( $status ) {
		$labels = Wqbk_Bookings::statuses() + Wqbk_Bookings::payment_statuses();
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="wqbk-badge wqbk-badge-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	public static function service_name( $service_id ) {
		static $cache = array();
		if ( ! isset( $cache[ $service_id ] ) ) {
			$service              = Wqbk_Services::get( $service_id );
			$cache[ $service_id ] = $service ? $service->name : __( '(deleted)', 'webquick-bookings' );
		}
		return $cache[ $service_id ];
	}

	/* ------------------------------------------------------------- dashboard */

	public static function page_dashboard() {
		$today    = Wqbk_Settings::today();
		$tomorrow = Wqbk_Availability::add_days( $today, 1 );
		$week     = Wqbk_Availability::add_days( $today, 7 );
		$live     = array( 'confirmed', 'awaiting_payment' );

		$stats = array(
			array(
				__( 'Starting Today', 'webquick-bookings' ),
				Wqbk_Bookings::count(
					array(
						'statuses'      => $live,
						'check_in_from' => $today,
						'check_in_to'   => $today,
					)
				),
			),
			array(
				__( 'Ending Today', 'webquick-bookings' ),
				Wqbk_Bookings::count(
					array(
						'statuses'       => $live,
						'check_out_from' => $today,
						'check_out_to'   => $today,
					)
				),
			),
			array(
				__( 'In Progress Now', 'webquick-bookings' ),
				Wqbk_Bookings::count(
					array(
						'status'       => 'confirmed',
						'overlap_from' => $today,
						'overlap_to'   => $tomorrow,
					)
				),
			),
			array( __( 'Awaiting Payment', 'webquick-bookings' ), Wqbk_Bookings::count( array( 'status' => 'awaiting_payment' ) ) ),
			array(
				__( 'Paid This Month', 'webquick-bookings' ),
				Wqbk_Settings::money( Wqbk_Bookings::paid_total_since( get_gmt_from_date( wp_date( 'Y-m-01 00:00:00' ) ) ) ),
			),
		);

		$arrivals = Wqbk_Bookings::query(
			array(
				'statuses'      => $live,
				'check_in_from' => $today,
				'check_in_to'   => $week,
				'orderby'       => 'checkin_asc',
				'limit'         => 10,
			)
		);
		$awaiting = Wqbk_Bookings::query(
			array(
				'status' => 'awaiting_payment',
				'limit'  => 10,
			)
		);

		echo '<div class="wrap wqbk-admin">';
		self::brand_header();
		echo '<h1>' . esc_html__( 'Bookings Dashboard', 'webquick-bookings' ) . '</h1>';
		self::notices();

		echo '<div class="wqbk-stats">';
		foreach ( $stats as $stat ) {
			echo '<div class="wqbk-stat"><span class="wqbk-stat-num">' . esc_html( $stat[1] ) . '</span><span class="wqbk-stat-label">' . esc_html( $stat[0] ) . '</span></div>';
		}
		echo '</div>';

		self::getting_started();

		echo '<h2>' . esc_html__( 'Starting in the Next 7 Days', 'webquick-bookings' ) . '</h2>';
		Wqbk_Admin_Bookings::table( $arrivals );

		echo '<h2>' . esc_html__( 'Waiting for Payment', 'webquick-bookings' ) . '</h2>';
		Wqbk_Admin_Bookings::table( $awaiting );

		self::hint(
			sprintf(
				/* translators: 1: booking shortcode, 2: portal shortcode, 3: link to the Shortcodes page */
				esc_html__( 'Use shortcode %1$s on a page to show the booking steps and %2$s for the customer portal. All shortcodes are listed under %3$s.', 'webquick-bookings' ),
				self::code( '[webquick_bookings]' ),
				self::code( '[webquick_portal]' ),
				'<a href="' . esc_url( self::url( 'wqbk-shortcodes' ) ) . '">' . esc_html__( 'Bookings > Shortcodes', 'webquick-bookings' ) . '</a>'
			)
		);
		echo '</div>';
	}

	/** Short checklist shown until the basics are in place. */
	private static function getting_started() {
		$has_items    = (bool) Wqbk_Services::get_all( 'active' );
		$has_payments = (bool) Wqbk_Payments::available();
		if ( $has_items && $has_payments ) {
			return;
		}

		$steps = array(
			array( $has_items, __( 'Add your first bookable item', 'webquick-bookings' ), self::url( 'wqbk-services', array( 'edit' => 0 ) ) ),
			array( $has_payments, __( 'Set up a payment method', 'webquick-bookings' ), self::url( 'wqbk-payments' ) ),
			array( false, __( 'Put the booking steps on a page', 'webquick-bookings' ), self::url( 'wqbk-shortcodes' ) ),
		);

		echo '<div class="wqbk-start"><h2>' . esc_html__( 'Getting Started', 'webquick-bookings' ) . '</h2><ol>';
		foreach ( $steps as $step ) {
			echo '<li' . ( $step[0] ? ' class="is-done"' : '' ) . '>';
			if ( '' !== $step[2] && ! $step[0] ) {
				echo '<a href="' . esc_url( $step[2] ) . '">' . esc_html( $step[1] ) . '</a>';
			} else {
				echo esc_html( $step[1] );
			}
			echo '</li>';
		}
		echo '</ol>';
		self::hint(
			sprintf(
				/* translators: %s: shortcode */
				esc_html__( 'Use shortcode %s on the page where customers should book.', 'webquick-bookings' ),
				self::code( '[webquick_bookings]' )
			)
		);
		echo '</div>';
	}
}
