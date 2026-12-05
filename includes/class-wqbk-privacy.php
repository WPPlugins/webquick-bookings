<?php
/**
 * WordPress privacy tools: policy text, personal data export and erase.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Privacy {

	const PER_PAGE = 25;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Bookings', 'webquick-bookings' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'When you make a booking we store your name, email address, phone number, the dates and details of your booking and any answers you give to our booking questions. We use this to manage your booking and contact you about it. Booking records are kept for our accounting needs.', 'webquick-bookings' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If you create a customer account we also store your name, email address, phone number and, if you upload one, your profile photo. Your email address must be confirmed through a link we email you before bookings made with it are shown to you. If you tick the option when booking (or if we create accounts automatically), we create an account for you with these details and email you a link to choose your own password. You can change or delete your photo and details in your account, or ask us to erase them.', 'webquick-bookings' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If you pay online using a payment add-on, you are sent to that payment provider to complete payment, and we send them the details needed to take it (such as your name, email address, the booking amount and reference). We never see or store your card details.', 'webquick-bookings' ) . '</p>';
		wp_add_privacy_policy_content( 'WebQuick Bookings', wp_kses_post( $text ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['webquick-bookings'] = array(
			'exporter_friendly_name' => __( 'WebQuick Bookings bookings', 'webquick-bookings' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['webquick-bookings'] = array(
			'eraser_friendly_name' => __( 'WebQuick Bookings bookings', 'webquick-bookings' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	public static function export( $email, $page = 1 ) {
		$page     = max( 1, (int) $page );
		$bookings = Wqbk_Bookings::by_email( sanitize_email( $email ), self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$items    = array();

		foreach ( $bookings as $b ) {
			$data = array(
				array(
					'name'  => __( 'Reference', 'webquick-bookings' ),
					'value' => $b->reference,
				),
				array(
					'name'  => Wqbk_Settings::get( 'label_start' ),
					'value' => $b->check_in,
				),
				array(
					'name'  => Wqbk_Settings::get( 'label_end' ),
					'value' => $b->check_out,
				),
				array(
					'name'  => ucfirst( Wqbk_Settings::get( 'guest_plural' ) ),
					'value' => (string) $b->guests,
				),
				array(
					'name'  => __( 'Name', 'webquick-bookings' ),
					'value' => $b->customer_name,
				),
				array(
					'name'  => __( 'Email', 'webquick-bookings' ),
					'value' => $b->customer_email,
				),
				array(
					'name'  => __( 'Phone', 'webquick-bookings' ),
					'value' => $b->customer_phone,
				),
				array(
					'name'  => __( 'Total', 'webquick-bookings' ),
					'value' => Wqbk_Settings::money( $b->total ),
				),
			);
			foreach ( Wqbk_Bookings::custom_rows( $b ) as $row ) {
				if ( isset( $row['label'], $row['value'] ) ) {
					$data[] = array(
						'name'  => (string) $row['label'],
						'value' => (string) $row['value'],
					);
				}
			}
			$items[] = array(
				'group_id'    => 'wqbk-bookings',
				'group_label' => __( 'Bookings', 'webquick-bookings' ),
				'item_id'     => 'wqbk-booking-' . (int) $b->id,
				'data'        => $data,
			);
		}

		if ( 1 === $page ) {
			$user = get_user_by( 'email', sanitize_email( $email ) );
			if ( $user ) {
				$items[] = array(
					'group_id'    => 'wqbk-account',
					'group_label' => __( 'Customer account', 'webquick-bookings' ),
					'item_id'     => 'wqbk-account-' . (int) $user->ID,
					'data'        => array(
						array(
							'name'  => __( 'Phone', 'webquick-bookings' ),
							'value' => (string) get_user_meta( $user->ID, 'wqbk_phone', true ),
						),
						array(
							'name'  => __( 'Profile photo', 'webquick-bookings' ),
							'value' => Wqbk_Portal::photo_url( $user->ID ),
						),
						array(
							'name'  => __( 'Email confirmed', 'webquick-bookings' ),
							'value' => Wqbk_Portal::is_verified( $user ) ? __( 'Yes', 'webquick-bookings' ) : __( 'No', 'webquick-bookings' ),
						),
					),
				);
			}
		}

		return array(
			'data' => $items,
			'done' => count( $bookings ) < self::PER_PAGE,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$count = Wqbk_Bookings::anonymise_by_email( sanitize_email( $email ) );

		$user = get_user_by( 'email', sanitize_email( $email ) );
		if ( $user ) {
			Wqbk_Portal::delete_photo( $user->ID );
			delete_user_meta( $user->ID, 'wqbk_phone' );
			++$count;
		}
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false,
			'messages'       => $count > 0 ? array( __( 'Booking records were anonymised (dates and amounts are kept for accounting) and the customer photo and phone number were removed.', 'webquick-bookings' ) ) : array(),
			'done'           => true,
		);
	}
}
