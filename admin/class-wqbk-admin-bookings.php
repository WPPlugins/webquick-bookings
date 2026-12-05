<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bookings: list, detail view, manual booking, status actions.
 */
class Wqbk_Admin_Bookings {

	public static function render() {
		$action = sanitize_key( Wqbk_Admin::query_text( 'action' ) );

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		Wqbk_Admin::notices();
		if ( 'view' === $action ) {
			self::render_view();
		} elseif ( 'new' === $action ) {
			self::render_new();
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------- list */

	/** Shared table used by the list and the dashboard. */
	public static function table( array $rows ) {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing to show.', 'webquick-bookings' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped wqbk-table"><thead><tr>';
		foreach ( array( __( 'Reference', 'webquick-bookings' ), __( 'Customer', 'webquick-bookings' ), __( 'Item', 'webquick-bookings' ), __( 'When', 'webquick-bookings' ), ucfirst( Wqbk_Settings::get( 'guest_plural' ) ), __( 'Total', 'webquick-bookings' ), __( 'Payment', 'webquick-bookings' ), __( 'Status', 'webquick-bookings' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $b ) {
			$link = Wqbk_Admin::url(
				'wqbk-bookings',
				array(
					'action' => 'view',
					'id'     => $b->id,
				)
			);
			echo '<tr>';
			echo '<td><a href="' . esc_url( $link ) . '"><strong>' . esc_html( $b->reference ) . '</strong></a></td>';
			echo '<td>' . esc_html( $b->customer_name ) . '<br><small>' . esc_html( $b->customer_email ) . '</small></td>';
			echo '<td>' . esc_html( Wqbk_Admin::service_name( $b->service_id ) ) . '</td>';
			echo '<td>' . esc_html( Wqbk_Settings::when( $b ) ) . '<br><small>' . esc_html( $b->nights . ' ' . Wqbk_Availability::unit_label( $b->nights ) ) . '</small></td>';
			echo '<td>' . esc_html( $b->guests ) . '</td>';
			echo '<td>' . esc_html( Wqbk_Settings::money( $b->total ) ) . '</td>';
			echo '<td>' . wp_kses_post( Wqbk_Admin::badge( $b->payment_status ) ) . '<br><small>' . esc_html( self::gateway_title( $b->payment_method ) ) . '</small></td>';
			echo '<td>' . wp_kses_post( Wqbk_Admin::badge( $b->status ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function gateway_title( $id ) {
		$gateway = Wqbk_Payments::get( $id );
		return $gateway ? $gateway->get_title() : (string) $id;
	}

	private static function render_list() {
		$status     = sanitize_key( Wqbk_Admin::query_text( 'status' ) );
		$service_id = Wqbk_Admin::query_int( 'service' );
		$search     = Wqbk_Admin::query_text( 's' );
		$paged      = max( 1, Wqbk_Admin::query_int( 'paged' ) );

		$per_page = 20;
		$args     = array(
			'status'     => isset( Wqbk_Bookings::statuses()[ $status ] ) ? $status : '',
			'service_id' => $service_id,
			'search'     => $search,
		);
		$total    = Wqbk_Bookings::count( $args );
		$rows     = Wqbk_Bookings::query(
			$args + array(
				'limit'  => $per_page,
				'offset' => ( $paged - 1 ) * $per_page,
			)
		);

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Bookings', 'webquick-bookings' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( Wqbk_Admin::url( 'wqbk-bookings', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add Booking', 'webquick-bookings' ) . '</a> ';
		echo '<a class="page-title-action" href="' . esc_url(
			Wqbk_Admin::action_url(
				'wqbk_export_bookings',
				array(
					'status'  => $status,
					'service' => $service_id,
					's'       => $search,
				)
			)
		) . '">' . esc_html__( 'Export CSV', 'webquick-bookings' ) . '</a><hr class="wp-header-end">';

		echo '<form method="get" class="wqbk-filters"><input type="hidden" name="page" value="wqbk-bookings">';
		echo '<select name="status"><option value="">' . esc_html__( 'All statuses', 'webquick-bookings' ) . '</option>';
		foreach ( Wqbk_Bookings::statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <select name="service"><option value="0">' . esc_html__( 'All items', 'webquick-bookings' ) . '</option>';
		foreach ( Wqbk_Services::get_all() as $service ) {
			echo '<option value="' . esc_attr( $service->id ) . '"' . selected( $service_id, (int) $service->id, false ) . '>' . esc_html( $service->name ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Reference, name or email', 'webquick-bookings' ) . '"> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'webquick-bookings' ) . '</button></form>';

		self::table( $rows );

		$pages = (int) ceil( $total / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'total'   => $pages,
						'current' => $paged,
					)
				)
			);
			echo '</div></div>';
		}
	}

	/* ----------------------------------------------------------------- detail */

	private static function render_view() {
		$booking = Wqbk_Bookings::get( Wqbk_Admin::query_int( 'id' ) );
		if ( ! $booking ) {
			echo '<p>' . esc_html__( 'Booking not found.', 'webquick-bookings' ) . '</p>';
			return;
		}

		echo '<h1>' . esc_html( sprintf( /* translators: %s: booking reference */ __( 'Booking %s', 'webquick-bookings' ), $booking->reference ) ) . '</h1>';
		echo '<p><a href="' . esc_url( Wqbk_Admin::url( 'wqbk-bookings' ) ) . '">&larr; ' . esc_html__( 'All Bookings', 'webquick-bookings' ) . '</a></p>';

		$rows = array(
			__( 'Item', 'webquick-bookings' )           => esc_html( Wqbk_Admin::service_name( $booking->service_id ) ),
			Wqbk_Settings::get( 'label_start' )         => esc_html( Wqbk_Settings::format_date( $booking->check_in ) ),
			Wqbk_Settings::get( 'label_end' )           => esc_html( Wqbk_Settings::format_date( $booking->check_out ) ),
			Wqbk_Settings::get( 'label_duration' )      => esc_html( $booking->nights . ' ' . Wqbk_Availability::unit_label( $booking->nights ) ),
			ucfirst( Wqbk_Settings::get( 'guest_plural' ) ) => esc_html( $booking->guests ),
			__( 'Name', 'webquick-bookings' )           => esc_html( $booking->customer_name ),
			__( 'Email', 'webquick-bookings' )          => '<a href="mailto:' . esc_attr( $booking->customer_email ) . '">' . esc_html( $booking->customer_email ) . '</a>',
			__( 'Phone', 'webquick-bookings' )          => esc_html( $booking->customer_phone ),
			__( 'Total', 'webquick-bookings' )          => esc_html( Wqbk_Settings::money( $booking->total ) ),
			__( 'Payment method', 'webquick-bookings' ) => esc_html( self::gateway_title( $booking->payment_method ) ),
			__( 'Payment', 'webquick-bookings' )        => Wqbk_Admin::badge( $booking->payment_status ) . ( $booking->transaction_id ? ' <small>' . esc_html( $booking->transaction_id ) . '</small>' : '' ),
			__( 'Status', 'webquick-bookings' )         => Wqbk_Admin::badge( $booking->status ),
			__( 'Created', 'webquick-bookings' )        => esc_html( get_date_from_gmt( $booking->created_at, 'Y-m-d H:i' ) ),
		);
		foreach ( Wqbk_Bookings::custom_rows( $booking ) as $row ) {
			if ( isset( $row['label'], $row['value'] ) ) {
				$rows[ $row['label'] ] = nl2br( esc_html( $row['value'] ) );
			}
		}

		echo '<table class="widefat striped wqbk-detail"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';

		/**
		 * Lets add-ons print extra sections on the booking screen.
		 *
		 * @param object $booking Booking row.
		 */
		do_action( 'wqbk_booking_detail', $booking );

		// Actions.
		echo '<h2>' . esc_html__( 'Actions', 'webquick-bookings' ) . '</h2><div class="wqbk-actions-row">';
		$ops = array();
		if ( 'paid' !== $booking->payment_status ) {
			$ops['mark_paid'] = array( __( 'Mark as paid and confirm', 'webquick-bookings' ), 'button button-primary', '' );
		}
		if ( 'confirmed' !== $booking->status ) {
			$ops['confirm'] = array( __( 'Confirm without payment', 'webquick-bookings' ), 'button', '' );
		}
		if ( in_array( $booking->status, array( 'confirmed', 'awaiting_payment' ), true ) ) {
			$ops['resend_email'] = array( __( 'Email the customer again', 'webquick-bookings' ), 'button', '' );
		}
		if ( 'cancelled' !== $booking->status ) {
			$ops['cancel'] = array( __( 'Cancel booking', 'webquick-bookings' ), 'button', __( 'Cancel this booking and release the dates?', 'webquick-bookings' ) );
		}
		$ops['delete'] = array( __( 'Delete', 'webquick-bookings' ), 'button button-link-delete', __( 'Delete this booking permanently?', 'webquick-bookings' ) );

		foreach ( $ops as $op => $def ) {
			Wqbk_Admin::form_start(
				'wqbk_booking_action',
				array(
					'id' => $booking->id,
					'op' => $op,
				),
				$def[2]
			);
			echo '<button class="' . esc_attr( $def[1] ) . '">' . esc_html( $def[0] ) . '</button></form>';
		}
		echo '</div>';

		// Notes.
		echo '<h2>' . esc_html__( 'Notes', 'webquick-bookings' ) . '</h2>';
		Wqbk_Admin::form_start( 'wqbk_save_notes', array( 'id' => $booking->id ) );
		echo '<textarea name="notes" rows="6" class="large-text">' . esc_textarea( $booking->notes ) . '</textarea>';
		echo '<p><button class="button">' . esc_html__( 'Save notes', 'webquick-bookings' ) . '</button></p></form>';
	}

	/* --------------------------------------------------------- manual booking */

	private static function render_new() {
		$services = Wqbk_Services::get_all( 'active' );
		echo '<h1>' . esc_html__( 'Add Booking', 'webquick-bookings' ) . '</h1>';
		echo '<p><a href="' . esc_url( Wqbk_Admin::url( 'wqbk-bookings' ) ) . '">&larr; ' . esc_html__( 'All Bookings', 'webquick-bookings' ) . '</a></p>';

		if ( ! $services ) {
			echo '<p>' . esc_html__( 'Add at least one active item first.', 'webquick-bookings' ) . '</p>';
			return;
		}

		Wqbk_Admin::form_start( 'wqbk_save_booking' );
		echo '<table class="form-table"><tbody>';

		echo '<tr><th>' . esc_html__( 'Item', 'webquick-bookings' ) . '</th><td><select name="b[service_id]">';
		foreach ( $services as $service ) {
			echo '<option value="' . esc_attr( $service->id ) . '">' . esc_html( $service->name ) . '</option>';
		}
		echo '</select></td></tr>';

		if ( Wqbk_Settings::is_single() ) {
			echo '<tr><th>' . esc_html( Wqbk_Settings::get( 'label_date' ) ) . '</th><td><input type="date" name="b[check_in]" required></td></tr>';
		} else {
			echo '<tr><th>' . esc_html( Wqbk_Settings::get( 'label_start' ) ) . '</th><td><input type="date" name="b[check_in]" required></td></tr>';
			echo '<tr><th>' . esc_html( Wqbk_Settings::get( 'label_end' ) ) . '</th><td><input type="date" name="b[check_out]" required></td></tr>';
		}
		echo '<tr><th>' . esc_html( ucfirst( Wqbk_Settings::get( 'guest_plural' ) ) ) . '</th><td><input type="number" name="b[guests]" value="1" min="1" class="small-text"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Name', 'webquick-bookings' ) . '</th><td><input type="text" name="b[name]" class="regular-text" required></td></tr>';
		echo '<tr><th>' . esc_html__( 'Email', 'webquick-bookings' ) . '</th><td><input type="email" name="b[email]" class="regular-text" required></td></tr>';
		echo '<tr><th>' . esc_html__( 'Phone', 'webquick-bookings' ) . '</th><td><input type="text" name="b[phone]" class="regular-text"></td></tr>';

		foreach ( Wqbk_Fields::get_all() as $field ) {
			$name = 'b[fields][' . $field['key'] . ']';
			echo '<tr><th>' . esc_html( $field['label'] ) . '</th><td>';
			if ( 'textarea' === $field['type'] ) {
				echo '<textarea name="' . esc_attr( $name ) . '" rows="3" class="large-text"></textarea>';
			} elseif ( 'select' === $field['type'] ) {
				echo '<select name="' . esc_attr( $name ) . '"><option value=""></option>';
				foreach ( Wqbk_Fields::option_list( $field ) as $option ) {
					echo '<option value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'checkbox' === $field['type'] ) {
				echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1">';
			} else {
				echo '<input type="' . esc_attr( $field['type'] ) . '" name="' . esc_attr( $name ) . '" class="regular-text">';
			}
			echo '</td></tr>';
		}

		echo '<tr><th>' . esc_html__( 'Total', 'webquick-bookings' ) . '</th><td><input type="number" step="0.01" min="0" name="b[total]" class="small-text"> <span class="description">' . esc_html__( 'Leave empty to use the calculated price.', 'webquick-bookings' ) . '</span></td></tr>';

		echo '<tr><th>' . esc_html__( 'Status', 'webquick-bookings' ) . '</th><td><select name="b[status]">';
		foreach ( array( 'confirmed', 'awaiting_payment' ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '">' . esc_html( Wqbk_Bookings::statuses()[ $s ] ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th>' . esc_html__( 'Payment', 'webquick-bookings' ) . '</th><td><select name="b[payment_status]">';
		foreach ( array( 'unpaid', 'paid' ) as $s ) {
			echo '<option value="' . esc_attr( $s ) . '">' . esc_html( Wqbk_Bookings::payment_statuses()[ $s ] ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th>' . esc_html__( 'Email the guest', 'webquick-bookings' ) . '</th><td><label><input type="checkbox" name="b[notify]" value="1" checked> ' . esc_html__( 'Send the confirmation (or payment instructions) to the guest', 'webquick-bookings' ) . '</label></td></tr>';

		echo '</tbody></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Create booking', 'webquick-bookings' ) . '</button></p></form>';
	}

	/* --------------------------------------------------------------- handlers */

	public static function handle_save() {
		Wqbk_Admin::check( 'wqbk_save_booking' );
		$b = Wqbk_Admin::posted_array( 'b' );

		$fail = function ( $message ) {
			Wqbk_Admin::redirect(
				'wqbk-bookings',
				array(
					'action'   => 'new',
					'wqbk_err' => $message,
				)
			);
		};

		$check_in  = isset( $b['check_in'] ) ? (string) $b['check_in'] : '';
		$check_out = isset( $b['check_out'] ) ? (string) $b['check_out'] : '';
		if ( Wqbk_Settings::is_single() && Wqbk_Availability::is_ymd( $check_in ) ) {
			$check_out = Wqbk_Availability::add_days( $check_in, 1 ); // One-date style: the form has no end date.
		}
		$dates = Wqbk_Availability::validate_dates( $check_in, $check_out, true );
		if ( is_wp_error( $dates ) ) {
			$fail( $dates->get_error_message() );
		}

		$service = Wqbk_Services::get( isset( $b['service_id'] ) ? absint( $b['service_id'] ) : 0 );
		if ( ! $service ) {
			$fail( __( 'Please choose an option.', 'webquick-bookings' ) );
		}

		$name   = sanitize_text_field( isset( $b['name'] ) ? $b['name'] : '' );
		$email  = sanitize_email( isset( $b['email'] ) ? $b['email'] : '' );
		$guests = max( 1, absint( isset( $b['guests'] ) ? $b['guests'] : 1 ) );
		if ( '' === $name || ! is_email( $email ) ) {
			$fail( __( 'Please enter a name and a valid email address.', 'webquick-bookings' ) );
		}

		if ( Wqbk_Availability::remaining_units( $service, $dates['check_in'], $dates['check_out'] ) < 1 ) {
			$fail( __( 'Those dates are not available for that option.', 'webquick-bookings' ) );
		}

		$custom = Wqbk_Fields::validate( isset( $b['fields'] ) ? $b['fields'] : array() );
		if ( $custom['errors'] ) {
			$fail( implode( ' ', $custom['errors'] ) );
		}

		$total = ( isset( $b['total'] ) && '' !== trim( (string) $b['total'] ) )
			? round( max( 0, (float) $b['total'] ), 2 )
			: Wqbk_Availability::calculate_price( $service, $dates['nights'], $guests, $dates['check_in'], $dates['check_out'] );

		$status         = isset( $b['status'] ) && 'awaiting_payment' === $b['status'] ? 'awaiting_payment' : 'confirmed';
		$payment_status = isset( $b['payment_status'] ) && 'paid' === $b['payment_status'] ? 'paid' : 'unpaid';

		$booking = Wqbk_Bookings::create(
			array(
				'service_id'     => $service->id,
				'check_in'       => $dates['check_in'],
				'check_out'      => $dates['check_out'],
				'nights'         => $dates['nights'],
				'guests'         => $guests,
				'customer_name'  => $name,
				'customer_email' => $email,
				'customer_phone' => isset( $b['phone'] ) ? $b['phone'] : '',
				'total'          => $total,
				'status'         => $status,
				'payment_method' => 'bank_transfer',
				'payment_status' => $payment_status,
				'custom_data'    => $custom['rows'],
				'notes'          => '',
			)
		);
		if ( is_wp_error( $booking ) ) {
			$fail( $booking->get_error_message() );
		}

		Wqbk_Bookings::add_note( $booking->id, 'Created manually by ' . wp_get_current_user()->display_name . '.' );

		if ( ! empty( $b['notify'] ) ) {
			$fresh = Wqbk_Bookings::get( $booking->id );
			if ( 'confirmed' === $status ) {
				do_action( 'wqbk_booking_confirmed', $fresh );
			} else {
				do_action( 'wqbk_booking_awaiting_payment', $fresh );
			}
		}

		Wqbk_Admin::redirect(
			'wqbk-bookings',
			array(
				'action'   => 'view',
				'id'       => $booking->id,
				'wqbk_msg' => __( 'Booking created.', 'webquick-bookings' ),
			)
		);
	}

	/** Download the bookings matching the list filters as a CSV file. */
	public static function handle_export() {
		Wqbk_Admin::check( 'wqbk_export_bookings' );

		$status = sanitize_key( Wqbk_Admin::query_text( 'status' ) );
		$rows   = Wqbk_Bookings::query(
			array(
				'status'     => isset( Wqbk_Bookings::statuses()[ $status ] ) ? $status : '',
				'service_id' => Wqbk_Admin::query_int( 'service' ),
				'search'     => Wqbk_Admin::query_text( 's' ),
				'limit'      => 5000,
				'orderby'    => 'checkin_asc',
			)
		);
		$fields = Wqbk_Fields::get_all();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bookings-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download, not touching the filesystem.
		$out = fopen( 'php://output', 'w' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- same stream; the byte order mark lets Excel read UTF-8.
		fwrite( $out, "\xEF\xBB\xBF" );

		$head = array( 'Reference', 'Status', 'Payment status', 'Payment method', 'Item', Wqbk_Settings::get( 'label_start' ), Wqbk_Settings::get( 'label_end' ), Wqbk_Settings::get( 'label_duration' ), ucfirst( Wqbk_Settings::get( 'guest_plural' ) ), 'Name', 'Email', 'Phone', 'Total', 'Currency', 'Created (UTC)' );
		foreach ( $fields as $field ) {
			$head[] = $field['label'];
		}
		fputcsv( $out, $head, ',', '"', '\\' );

		foreach ( $rows as $b ) {
			$answers = array();
			foreach ( Wqbk_Bookings::custom_rows( $b ) as $answer ) {
				if ( isset( $answer['key'], $answer['value'] ) ) {
					$answers[ $answer['key'] ] = $answer['value'];
				}
			}
			$line = array( $b->reference, $b->status, $b->payment_status, $b->payment_method, Wqbk_Admin::service_name( $b->service_id ), $b->check_in, $b->check_out, $b->nights, $b->guests, $b->customer_name, $b->customer_email, $b->customer_phone, $b->total, $b->currency, $b->created_at );
			foreach ( $fields as $field ) {
				$line[] = isset( $answers[ $field['key'] ] ) ? $answers[ $field['key'] ] : '';
			}
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $line ), ',', '"', '\\' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the download stream.
		fclose( $out );
		exit;
	}

	/** Stop spreadsheet programs running a cell as a formula (CSV injection). */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $value : $value;
	}

	public static function handle_action() {
		Wqbk_Admin::check( 'wqbk_booking_action' );
		$id      = Wqbk_Admin::posted_int( 'id' );
		$op      = sanitize_key( Wqbk_Admin::posted_text( 'op' ) );
		$booking = Wqbk_Bookings::get( $id );
		if ( ! $booking ) {
			Wqbk_Admin::redirect( 'wqbk-bookings', array( 'wqbk_err' => __( 'Booking not found.', 'webquick-bookings' ) ) );
		}

		$user    = wp_get_current_user()->display_name;
		$message = '';

		// Re-opening a cancelled booking must not double-book.
		if ( in_array( $op, array( 'confirm', 'mark_paid' ), true ) && 'cancelled' === $booking->status ) {
			$service = Wqbk_Services::get( $booking->service_id );
			if ( ! $service || Wqbk_Availability::remaining_units( $service, $booking->check_in, $booking->check_out ) < 1 ) {
				Wqbk_Admin::redirect(
					'wqbk-bookings',
					array(
						'action'   => 'view',
						'id'       => $id,
						'wqbk_err' => __( 'Those dates are no longer free, so this booking cannot be re-opened.', 'webquick-bookings' ),
					)
				);
			}
		}

		switch ( $op ) {
			case 'mark_paid':
				Wqbk_Bookings::add_note( $id, 'Marked as paid by ' . $user . '.' );
				Wqbk_Bookings::mark_paid( $id );
				$message = __( 'Marked as paid and confirmed.', 'webquick-bookings' );
				break;
			case 'confirm':
				Wqbk_Bookings::set_status( $id, 'confirmed', 'Confirmed by ' . $user . '.' );
				$message = __( 'Booking confirmed.', 'webquick-bookings' );
				break;
			case 'resend_email':
				$message = Wqbk_Emails::resend( $booking ) ? __( 'Email sent to the customer.', 'webquick-bookings' ) : __( 'Nothing to send for this status.', 'webquick-bookings' );
				break;
			case 'cancel':
				Wqbk_Bookings::set_status( $id, 'cancelled', 'Cancelled by ' . $user . '.' );
				$message = __( 'Booking cancelled.', 'webquick-bookings' );
				break;
			case 'delete':
				Wqbk_Bookings::delete( $id );
				Wqbk_Admin::redirect( 'wqbk-bookings', array( 'wqbk_msg' => __( 'Booking deleted.', 'webquick-bookings' ) ) );
				break;
		}

		Wqbk_Admin::redirect(
			'wqbk-bookings',
			array(
				'action'   => 'view',
				'id'       => $id,
				'wqbk_msg' => $message,
			)
		);
	}

	public static function handle_save_notes() {
		Wqbk_Admin::check( 'wqbk_save_notes' );
		$id = Wqbk_Admin::posted_int( 'id' );
		Wqbk_Bookings::save_notes( $id, Wqbk_Admin::posted_textarea( 'notes' ) );
		Wqbk_Admin::redirect(
			'wqbk-bookings',
			array(
				'action'   => 'view',
				'id'       => $id,
				'wqbk_msg' => __( 'Notes saved.', 'webquick-bookings' ),
			)
		);
	}
}
