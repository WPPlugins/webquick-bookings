<?php
/**
 * Customer portal: accounts, verification, access rules and profile photos.
 *
 * Customers are ordinary WordPress users with the limited "Booking customer" role. A customer
 * only sees bookings made with the email address on their account, and only after confirming
 * that address through a link emailed to it.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Portal {

	const ROLE       = 'wqbk_customer';
	const AVATAR_DIR = 'wqbk-avatars';

	/** Hooked to 'init' (priority 1) so it runs before WordPress decides whether to show the admin bar. */
	public static function init() {
		self::ensure_role();
		add_shortcode( 'webquick_portal', array( __CLASS__, 'render' ) );

		if ( ! self::enabled() ) {
			return;
		}

		add_action( 'template_redirect', array( __CLASS__, 'maybe_nocache' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_verify_email' ), 5 );
		add_action( 'wp_login_failed', array( __CLASS__, 'login_failed' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'show_admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'block_admin' ) );
		add_filter( 'pre_get_avatar_data', array( __CLASS__, 'avatar_data' ), 10, 2 );
		add_action( 'delete_user', array( __CLASS__, 'delete_photo' ) );
		add_action( 'after_password_reset', array( __CLASS__, 'verify_on_password_reset' ) );

		Wqbk_Portal_Actions::init();
	}

	public static function enabled() {
		return 1 === (int) Wqbk_Settings::get( 'portal_enabled' );
	}

	/** How accounts are created when a booking is made: off, ask or auto. Always off while the portal is off. */
	public static function checkout_account_mode() {
		if ( ! self::enabled() ) {
			return 'off';
		}
		$mode = (string) Wqbk_Settings::get( 'portal_checkout_account' );
		return in_array( $mode, array( 'ask', 'auto' ), true ) ? $mode : 'off';
	}

	/**
	 * Create a customer account for someone who just booked. Silent when the email already has an
	 * account (nothing is revealed or changed). The customer is not logged in; they get WordPress's
	 * "set your password" email instead. Returns the new user ID, or 0.
	 */
	public static function create_checkout_account( $first, $last, $email, $phone = '' ) {
		if ( ! is_email( $email ) || email_exists( $email ) ) {
			return 0;
		}

		$login = sanitize_user( $email, true );
		if ( '' === $login || username_exists( $login ) ) {
			$login = 'wqbk_' . strtolower( wp_generate_password( 10, false, false ) );
		}

		$user_id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_email'           => $email,
				'user_pass'            => wp_generate_password( 24, true, true ),
				'first_name'           => $first,
				'last_name'            => $last,
				'display_name'         => trim( $first . ' ' . $last ),
				'role'                 => self::ROLE,
				'show_admin_bar_front' => 'false',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}

		if ( '' !== $phone ) {
			update_user_meta( $user_id, 'wqbk_phone', $phone );
		}
		wp_new_user_notification( $user_id, null, 'user' );
		return (int) $user_id;
	}

	/** Setting a password through the emailed reset link proves the customer owns the address. */
	public static function verify_on_password_reset( $user ) {
		if ( self::is_customer( $user ) ) {
			update_user_meta( $user->ID, 'wqbk_email_verified', '1' );
		}
	}

	/** Make sure the limited customer role exists. */
	public static function ensure_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, __( 'Booking customer', 'webquick-bookings' ), array( 'read' => true ) );
		}
	}

	public static function is_customer( $user ) {
		return $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true );
	}

	/** Address of the portal page, with optional query arguments. */
	public static function url( array $args = array() ) {
		$page_id = (int) Wqbk_Settings::get( 'portal_page_id' );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		if ( ! $base ) {
			$base = home_url( '/' );
		}
		return add_query_arg( $args, $base );
	}

	/* ------------------------------------------------------------ page handling */

	/** The portal shows personal data, so it must never be served from a page cache. */
	public static function maybe_nocache() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && has_shortcode( (string) $post->post_content, 'webquick_portal' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	public static function render( $atts = array() ) {
		if ( ! self::enabled() ) {
			return '<p>' . esc_html__( 'The customer portal is not enabled.', 'webquick-bookings' ) . '</p>';
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		wp_enqueue_style( 'wqbk-frontend', WQBK_URL . 'assets/css/frontend.css', array(), WQBK_VERSION );
		wp_enqueue_style( 'wqbk-portal', WQBK_URL . 'assets/css/portal.css', array( 'wqbk-frontend' ), WQBK_VERSION );

		ob_start();
		echo '<div class="wqbk wqbk-portal" style="' . esc_attr( Wqbk_Shortcode::style_vars() ) . '">';
		Wqbk_Portal_Views::notice();
		if ( is_user_logged_in() ) {
			Wqbk_Portal_Views::account( wp_get_current_user() );
		} else {
			Wqbk_Portal_Views::guest();
		}
		echo '</div>';
		return ob_get_clean();
	}

	/* ------------------------------------------------------------- verification */

	public static function is_verified( $user ) {
		if ( ! $user instanceof WP_User || ! $user->ID ) {
			return false;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return true;
		}
		return '1' === (string) get_user_meta( $user->ID, 'wqbk_email_verified', true );
	}

	/** Email a fresh confirmation link (valid 48 hours). Only a hash of the key is stored. */
	public static function send_verification( $user ) {
		$key = wp_generate_password( 32, false, false );
		update_user_meta(
			$user->ID,
			'wqbk_verify',
			array(
				'hash'    => hash( 'sha256', $key ),
				'expires' => time() + ( 2 * DAY_IN_SECONDS ),
			)
		);
		$link = self::url(
			array(
				'wqbk_verify' => $user->ID,
				'wqbk_key'    => $key,
			)
		);
		Wqbk_Emails::send_verification( $user, $link );
	}

	/** Handles the link in the confirmation email. */
	public static function maybe_verify_email() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the emailed key is the credential here.
		if ( ! isset( $_GET['wqbk_verify'], $_GET['wqbk_key'] ) || ! is_scalar( $_GET['wqbk_verify'] ) || ! is_scalar( $_GET['wqbk_key'] ) ) {
			return;
		}
		$user_id = absint( wp_unslash( $_GET['wqbk_verify'] ) );
		$key     = sanitize_text_field( wp_unslash( $_GET['wqbk_key'] ) );
		// phpcs:enable

		$data = $user_id ? get_user_meta( $user_id, 'wqbk_verify', true ) : array();
		$ok   = false;
		if ( is_array( $data ) && isset( $data['hash'], $data['expires'] ) && (int) $data['expires'] >= time() && hash_equals( (string) $data['hash'], hash( 'sha256', $key ) ) ) {
			update_user_meta( $user_id, 'wqbk_email_verified', '1' );
			delete_user_meta( $user_id, 'wqbk_verify' );
			$ok = true;
		}

		wp_safe_redirect( self::url( array( 'wqbk_notice' => $ok ? 'verified' : 'verify_failed' ) ) );
		exit;
	}

	/* ----------------------------------------------------------------- bookings */

	/** Bookings for a verified customer: those made with their account email. */
	public static function bookings_for( $user ) {
		if ( ! self::is_verified( $user ) ) {
			return array();
		}
		return Wqbk_Bookings::query(
			array(
				'customer_email' => $user->user_email,
				'limit'          => 100,
			)
		);
	}

	public static function can_view( $booking, $user ) {
		return $booking && self::is_verified( $user ) && 0 === strcasecmp( (string) $booking->customer_email, (string) $user->user_email );
	}

	/* ---------------------------------------------------------- login and access */

	/** Send people back to the portal page when a login from the portal form fails. */
	public static function login_failed() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line.
		$nonce = isset( $_POST['wqbk_portal_nonce'] ) && is_scalar( $_POST['wqbk_portal_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wqbk_portal_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wqbk_portal_login' ) ) {
			return;
		}
		wp_safe_redirect( self::url( array( 'wqbk_notice' => 'login_failed' ) ) );
		exit;
	}

	/** Customers land on the portal after logging in. */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( self::is_customer( $user ) && (int) Wqbk_Settings::get( 'portal_page_id' ) ) {
			return self::url();
		}
		return $redirect_to;
	}

	public static function show_admin_bar( $show ) {
		return self::is_customer( wp_get_current_user() ) ? false : $show;
	}

	/** Keep customers out of wp-admin (they have no use for it). */
	public static function block_admin() {
		global $pagenow;
		if ( wp_doing_ajax() || 'admin-post.php' === $pagenow ) {
			return;
		}
		if ( self::is_customer( wp_get_current_user() ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/* ------------------------------------------------------------------- photos */

	private static function photo_rel( $user_id ) {
		$rel = get_user_meta( $user_id, 'wqbk_avatar', true );
		return ( is_string( $rel ) && preg_match( '#^wqbk-avatars/[a-z0-9-]+\.jpg$#', $rel ) ) ? $rel : '';
	}

	public static function photo_url( $user_id ) {
		$rel = self::photo_rel( $user_id );
		if ( '' === $rel ) {
			return '';
		}
		$uploads = wp_upload_dir();
		return trailingslashit( $uploads['baseurl'] ) . $rel;
	}

	public static function delete_photo( $user_id ) {
		$rel = self::photo_rel( $user_id );
		if ( '' !== $rel ) {
			$uploads = wp_upload_dir();
			$file    = trailingslashit( $uploads['basedir'] ) . $rel;
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		delete_user_meta( $user_id, 'wqbk_avatar' );
	}

	/**
	 * Store an uploaded profile photo. The image is checked, re-encoded as a 320px JPEG
	 * (which removes metadata and any hidden payload) and saved under a random name.
	 *
	 * @param int   $user_id User ID.
	 * @param array $file    Entry from $_FILES.
	 * @return true|WP_Error
	 */
	public static function save_photo( $user_id, array $file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$allowed = array( 'image/jpeg', 'image/png', 'image/webp' );
		$mimes   = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
		);
		$bad     = new WP_Error( 'wqbk_photo', __( 'That image could not be used.', 'webquick-bookings' ) );

		$to_folder = function ( $dirs ) {
			$dirs['subdir'] = '/' . self::AVATAR_DIR;
			$dirs['path']   = $dirs['basedir'] . '/' . self::AVATAR_DIR;
			$dirs['url']    = $dirs['baseurl'] . '/' . self::AVATAR_DIR;
			return $dirs;
		};

		add_filter( 'upload_dir', $to_folder );
		$uploaded = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);
		remove_filter( 'upload_dir', $to_folder );

		if ( ! is_array( $uploaded ) || isset( $uploaded['error'] ) || empty( $uploaded['file'] ) ) {
			return $bad;
		}
		$source = $uploaded['file'];

		$info = wp_getimagesize( $source );
		if ( ! is_array( $info ) || ! isset( $info['mime'] ) || ! in_array( $info['mime'], $allowed, true ) ) {
			wp_delete_file( $source );
			return $bad;
		}

		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			wp_delete_file( $source );
			return $bad;
		}
		$editor->resize( 320, 320, true ); // A failed resize still saves the original size.

		$uploads = wp_upload_dir();
		$name    = 'u' . (int) $user_id . '-' . strtolower( wp_generate_password( 12, false, false ) ) . '.jpg';
		$dir     = trailingslashit( $uploads['basedir'] ) . self::AVATAR_DIR;
		$saved   = $editor->save( $dir . '/' . $name, 'image/jpeg' );
		wp_delete_file( $source );
		if ( is_wp_error( $saved ) ) {
			return $bad;
		}

		self::delete_photo( $user_id );
		update_user_meta( $user_id, 'wqbk_avatar', self::AVATAR_DIR . '/' . $name );

		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny placeholder that stops directory listings.
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		return true;
	}

	/** Use the customer's own photo wherever WordPress shows their avatar. */
	public static function avatar_data( $args, $id_or_email ) {
		$user = self::resolve_user( $id_or_email );
		if ( ! $user ) {
			return $args;
		}
		$url = self::photo_url( $user->ID );
		if ( '' === $url ) {
			return $args;
		}
		$args['url']          = $url;
		$args['found_avatar'] = true;
		return $args;
	}

	private static function resolve_user( $value ) {
		$user = false;
		if ( $value instanceof WP_User ) {
			$user = $value;
		} elseif ( $value instanceof WP_Post ) {
			$user = get_user_by( 'id', (int) $value->post_author );
		} elseif ( $value instanceof WP_Comment ) {
			$user = $value->user_id ? get_user_by( 'id', (int) $value->user_id ) : false;
		} elseif ( is_numeric( $value ) ) {
			$user = get_user_by( 'id', (int) $value );
		} elseif ( is_string( $value ) && is_email( $value ) ) {
			$user = get_user_by( 'email', $value );
		}
		return $user instanceof WP_User ? $user : null;
	}
}
