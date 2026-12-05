<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom fields builder, payment gateway settings and general settings.
 */
class Wqbk_Admin_Settings {

	/* ----------------------------------------------------------- custom fields */

	public static function render_fields() {
		$fields = Wqbk_Fields::get_all();

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Custom Fields', 'webquick-bookings' ) . '</h1>';
		Wqbk_Admin::settings_tabs( 'wqbk-fields' );
		Wqbk_Admin::notices();
		echo '<p class="description">' . esc_html__( 'These fields appear on the "details" step, below name, email and phone. Answers are saved with each booking and included in emails.', 'webquick-bookings' ) . '</p>';

		Wqbk_Admin::form_start( 'wqbk_save_fields' );
		echo '<div id="wqbk-fields-list" data-next="' . esc_attr( count( $fields ) ) . '">';
		foreach ( $fields as $i => $field ) {
			self::field_row( $i, $field );
		}
		echo '</div>';
		echo '<p><button type="button" class="button" id="wqbk-add-field">' . esc_html__( 'Add field', 'webquick-bookings' ) . '</button></p>';

		echo '<script type="text/template" id="wqbk-field-template">';
		self::field_row(
			'__INDEX__',
			array(
				'key'         => '',
				'label'       => '',
				'type'        => 'text',
				'required'    => 0,
				'placeholder' => '',
				'options'     => '',
			)
		);
		echo '</script>';

		echo '<p><button class="button button-primary">' . esc_html__( 'Save fields', 'webquick-bookings' ) . '</button></p></form></div>';
	}

	private static function field_row( $i, array $f ) {
		$name = 'fields[' . $i . ']';
		echo '<div class="wqbk-field-row">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[key]" value="' . esc_attr( $f['key'] ) . '">';

		echo '<label class="wqbk-fr-label">' . esc_html__( 'Label', 'webquick-bookings' ) . '<input type="text" name="' . esc_attr( $name ) . '[label]" value="' . esc_attr( $f['label'] ) . '" placeholder="' . esc_attr__( 'e.g. Arrival time', 'webquick-bookings' ) . '"></label>';

		echo '<label>' . esc_html__( 'Type', 'webquick-bookings' ) . '<select name="' . esc_attr( $name ) . '[type]">';
		foreach ( Wqbk_Fields::types() as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $f['type'], $type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';

		echo '<label>' . esc_html__( 'Placeholder', 'webquick-bookings' ) . '<input type="text" name="' . esc_attr( $name ) . '[placeholder]" value="' . esc_attr( $f['placeholder'] ) . '"></label>';

		echo '<label class="wqbk-fr-options">' . esc_html__( 'Dropdown options (one per line)', 'webquick-bookings' ) . '<textarea rows="3" name="' . esc_attr( $name ) . '[options]">' . esc_textarea( $f['options'] ) . '</textarea></label>';

		echo '<label class="wqbk-fr-required"><input type="checkbox" name="' . esc_attr( $name ) . '[required]" value="1"' . checked( ! empty( $f['required'] ), true, false ) . '> ' . esc_html__( 'Required', 'webquick-bookings' ) . '</label>';

		echo '<span class="wqbk-fr-tools">';
		echo '<button type="button" class="button-link" data-wqbk-up title="' . esc_attr__( 'Move up', 'webquick-bookings' ) . '">&uarr;</button> ';
		echo '<button type="button" class="button-link" data-wqbk-down title="' . esc_attr__( 'Move down', 'webquick-bookings' ) . '">&darr;</button> ';
		echo '<button type="button" class="button-link button-link-delete" data-wqbk-remove>' . esc_html__( 'Remove', 'webquick-bookings' ) . '</button>';
		echo '</span></div>';
	}

	public static function handle_save_fields() {
		Wqbk_Admin::check( 'wqbk_save_fields' );
		Wqbk_Fields::save( Wqbk_Admin::posted_array( 'fields' ) );
		Wqbk_Admin::redirect( 'wqbk-fields', array( 'wqbk_msg' => __( 'Fields saved.', 'webquick-bookings' ) ) );
	}

	/* ---------------------------------------------------------------- payments */

	public static function render_payments() {
		$gateways = Wqbk_Payments::all();
		$current  = sanitize_key( Wqbk_Admin::query_text( 'gateway' ) );
		if ( ! isset( $gateways[ $current ] ) ) {
			$keys    = array_keys( $gateways );
			$current = $keys ? $keys[0] : '';
		}

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Payments', 'webquick-bookings' ) . '</h1>';
		Wqbk_Admin::settings_tabs( 'wqbk-payments' );
		Wqbk_Admin::notices();

		if ( ! $gateways ) {
			echo '<p>' . esc_html__( 'No payment gateways are registered.', 'webquick-bookings' ) . '</p></div>';
			return;
		}

		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $gateways as $id => $gateway ) {
			$state = $gateway->is_available() ? ' ' . "\u{2713}" : '';
			echo '<a class="nav-tab' . ( $id === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Wqbk_Admin::url( 'wqbk-payments', array( 'gateway' => $id ) ) ) . '">' . esc_html( $gateway->get_title() . $state ) . '</a>';
		}
		echo '</h2>';

		$gateway  = $gateways[ $current ];
		$settings = $gateway->get_settings();

		echo wp_kses_post( $gateway->admin_notes() );

		Wqbk_Admin::form_start( 'wqbk_save_gateway', array( 'gateway_id' => $current ) );
		echo '<table class="form-table"><tbody>';
		foreach ( $gateway->settings_fields() as $key => $field ) {
			$value = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
			$name  = 'gateway[' . $key . ']';

			echo '<tr><th><label for="wqbk-g-' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
			switch ( $field['type'] ) {
				case 'checkbox':
					echo '<label><input id="wqbk-g-' . esc_attr( $key ) . '" type="checkbox" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $value, false ) . '> ' . esc_html( isset( $field['description'] ) ? $field['description'] : '' ) . '</label>';
					$field['description'] = '';
					break;
				case 'textarea':
					echo '<textarea id="wqbk-g-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" rows="6" class="large-text">' . esc_textarea( $value ) . '</textarea>';
					break;
				case 'select':
					echo '<select id="wqbk-g-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">';
					foreach ( $field['options'] as $opt_value => $opt_label ) {
						echo '<option value="' . esc_attr( $opt_value ) . '"' . selected( $value, $opt_value, false ) . '>' . esc_html( $opt_label ) . '</option>';
					}
					echo '</select>';
					break;
				case 'password':
					echo '<input id="wqbk-g-' . esc_attr( $key ) . '" type="password" class="regular-text" autocomplete="new-password" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
					break;
				default:
					echo '<input id="wqbk-g-' . esc_attr( $key ) . '" type="text" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
			if ( ! empty( $field['description'] ) ) {
				echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-bookings' ) . '</button></p></form></div>';
	}

	public static function handle_save_gateway() {
		Wqbk_Admin::check( 'wqbk_save_gateway' );
		$id      = sanitize_key( Wqbk_Admin::posted_text( 'gateway_id' ) );
		$gateway = Wqbk_Payments::get( $id );
		if ( ! $gateway ) {
			Wqbk_Admin::redirect( 'wqbk-payments', array( 'wqbk_err' => __( 'Unknown gateway.', 'webquick-bookings' ) ) );
		}
		$posted = Wqbk_Admin::posted_array( 'gateway' );
		$gateway->save_settings( $posted );
		Wqbk_Admin::redirect(
			'wqbk-payments',
			array(
				'gateway'  => $id,
				'wqbk_msg' => __( 'Payment settings saved.', 'webquick-bookings' ),
			)
		);
	}

	/* ---------------------------------------------------------------- settings */

	private static function text_row( $key, $label, $description = '', $class = 'regular-text' ) {
		echo '<tr><th><label for="wqbk-s-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input id="wqbk-s-' . esc_attr( $key ) . '" type="text" class="' . esc_attr( $class ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( Wqbk_Settings::get( $key ) ) . '">';
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function number_row( $key, $label, $description = '' ) {
		echo '<tr><th><label for="wqbk-s-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input id="wqbk-s-' . esc_attr( $key ) . '" type="number" min="0" class="small-text" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( Wqbk_Settings::get( $key ) ) . '">';
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	/* --------------------------------------------------------------- shortcodes */

	/** Pages and posts that contain a shortcode, as linked titles. */
	private static function pages_using( $shortcode ) {
		$posts = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				's'              => '[' . $shortcode,
				'posts_per_page' => 20,
			)
		);
		$links = array();
		foreach ( $posts as $post ) {
			if ( has_shortcode( (string) $post->post_content, $shortcode ) ) {
				$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
			}
		}
		return $links;
	}

	public static function render_shortcodes() {
		$items = array(
			array(
				'tag'   => 'webquick_bookings',
				'what'  => __( 'The booking steps: choose dates, see what is available, enter details and check out.', 'webquick-bookings' ),
				'where' => __( 'The page where customers make a booking.', 'webquick-bookings' ),
			),
			array(
				'tag'   => 'webquick_portal',
				'what'  => __( 'The customer portal: log in or register, see bookings, change photo, details and password.', 'webquick-bookings' ),
				'where' => __( 'A page such as "My account". Turn it on under Settings > Customer portal.', 'webquick-bookings' ),
			),
		);

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Shortcodes', 'webquick-bookings' ) . '</h1>';
		Wqbk_Admin::settings_tabs( 'wqbk-shortcodes' );
		Wqbk_Admin::notices();
		Wqbk_Admin::hint( esc_html__( 'Paste a shortcode into any page, post or text block of your page builder. It shows the feature in that spot.', 'webquick-bookings' ) );

		echo '<table class="widefat striped wqbk-table"><thead><tr><th>' . esc_html__( 'Shortcode', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'What it shows', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'Used on', 'webquick-bookings' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$code = '[' . $item['tag'] . ']';
			$used = self::pages_using( $item['tag'] );
			echo '<tr><td><span class="wqbk-shortcode"><code>' . esc_html( $code ) . '</code> <button type="button" class="button button-small" data-wqbk-copy="' . esc_attr( $code ) . '">' . esc_html__( 'Copy', 'webquick-bookings' ) . '</button></span></td>';
			echo '<td>' . esc_html( $item['what'] ) . '<br><span class="description">' . esc_html( $item['where'] ) . '</span></td>';
			echo '<td>' . ( $used ? wp_kses_post( implode( ', ', $used ) ) : '<span class="description">' . esc_html__( 'Not used on any page yet.', 'webquick-bookings' ) . '</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		if ( ! Wqbk_Portal::enabled() ) {
			Wqbk_Admin::hint(
				sprintf(
					/* translators: %s: link to settings */
					esc_html__( 'The portal is switched off. Turn it on under %s first.', 'webquick-bookings' ),
					'<a href="' . esc_url( Wqbk_Admin::url( 'wqbk-settings' ) ) . '">' . esc_html__( 'Bookings > Settings', 'webquick-bookings' ) . '</a>'
				)
			);
		}
		Wqbk_Admin::hint( esc_html__( 'Colours and wording of what these shortcodes show are set under Bookings > Settings, so they match your site.', 'webquick-bookings' ) );
		echo '</div>';
	}

	private static function checkbox_row( $key, $label, $text ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="s[' . esc_attr( $key ) . ']" value="1"' . checked( (int) Wqbk_Settings::get( $key ), 1, false ) . '> ' . esc_html( $text ) . '</label></td></tr>';
	}

	public static function render_settings() {
		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Settings', 'webquick-bookings' ) . '</h1>';
		Wqbk_Admin::settings_tabs( 'wqbk-settings' );
		Wqbk_Admin::notices();

		Wqbk_Admin::form_start( 'wqbk_save_settings' );

		echo '<h2>' . esc_html__( 'Wording', 'webquick-bookings' ) . '</h2>';
		Wqbk_Admin::hint( esc_html__( 'Rename these words to suit your business. They appear in the booking steps, the customer portal and emails, so the plugin can describe appointments, stays, rentals, classes or anything else.', 'webquick-bookings' ) );
		echo '<table class="form-table"><tbody>';
		self::text_row( 'service_singular', __( 'What is booked (singular)', 'webquick-bookings' ), __( 'For example: Booking, Appointment, Room, Treatment, Class.', 'webquick-bookings' ) );
		self::text_row( 'service_plural', __( 'What is booked (plural)', 'webquick-bookings' ) );
		self::text_row( 'guest_singular', __( 'Person (singular)', 'webquick-bookings' ), __( 'For example: guest, person, client, attendee.', 'webquick-bookings' ) );
		self::text_row( 'guest_plural', __( 'Person (plural)', 'webquick-bookings' ) );
		self::text_row( 'unit_singular', __( 'Unit of time (singular)', 'webquick-bookings' ), __( 'For example: day, night, week.', 'webquick-bookings' ) );
		self::text_row( 'unit_plural', __( 'Unit of time (plural)', 'webquick-bookings' ) );
		self::text_row( 'label_start', __( 'Start date label', 'webquick-bookings' ), __( 'For example: Start date, Check-in, Arrival, Pick-up.', 'webquick-bookings' ) );
		self::text_row( 'label_end', __( 'End date label', 'webquick-bookings' ), __( 'For example: End date, Check-out, Departure, Return.', 'webquick-bookings' ) );
		self::text_row( 'label_date', __( 'Single date label', 'webquick-bookings' ), __( 'Used in one-date style.', 'webquick-bookings' ) );
		self::text_row( 'label_duration', __( 'Duration label', 'webquick-bookings' ), __( 'For example: Duration, Length of stay.', 'webquick-bookings' ) );
		self::text_row( 'step_dates', __( 'Step 1 title', 'webquick-bookings' ) );
		self::text_row( 'step_services', __( 'Step 2 title', 'webquick-bookings' ), __( 'Leave empty to use "Choose your" followed by the word above.', 'webquick-bookings' ) );
		self::text_row( 'step_details', __( 'Step 3 title', 'webquick-bookings' ) );
		self::text_row( 'step_checkout', __( 'Step 4 title', 'webquick-bookings' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Booking Rules', 'webquick-bookings' ) . '</h2><table class="form-table"><tbody>';
		echo '<tr><th><label for="wqbk-s-booking_style">' . esc_html__( 'Date style', 'webquick-bookings' ) . '</label></th><td><select id="wqbk-s-booking_style" name="s[booking_style]">';
		echo '<option value="range"' . selected( Wqbk_Settings::get( 'booking_style' ), 'range', false ) . '>' . esc_html__( 'Date range (start and end date)', 'webquick-bookings' ) . '</option>';
		echo '<option value="single"' . selected( Wqbk_Settings::get( 'booking_style' ), 'single', false ) . '>' . esc_html__( 'One date', 'webquick-bookings' ) . '</option></select>';
		echo '<p class="description">' . esc_html__( 'Range suits stays and rentals. One date suits day bookings such as classes, tours, venue hire or appointments by the day. Time-of-day slots are not part of this version.', 'webquick-bookings' ) . '</p></td></tr>';
		self::number_row( 'min_notice_days', __( 'Minimum notice (days)', 'webquick-bookings' ), __( 'How many days ahead a customer must book. 0 allows booking for today.', 'webquick-bookings' ) );
		self::number_row( 'max_advance_days', __( 'Booking window (days)', 'webquick-bookings' ), __( 'How far ahead customers can book. 0 means no limit.', 'webquick-bookings' ) );

		global $wp_locale;
		echo '<tr><th>' . esc_html__( 'Closed on', 'webquick-bookings' ) . '</th><td>';
		$closed = Wqbk_Settings::closed_weekdays();
		for ( $day = 0; $day <= 6; $day++ ) {
			echo '<label style="margin-right:14px;display:inline-block"><input type="checkbox" name="s[closed_weekdays][]" value="' . esc_attr( $day ) . '"' . checked( in_array( $day, $closed, true ), true, false ) . '> ' . esc_html( $wp_locale->get_weekday( $day ) ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'These weekdays can never be booked. Use Blocked dates for one-off closures.', 'webquick-bookings' ) . '</p></td></tr>';

		self::number_row( 'max_guests_selector', sprintf( /* translators: %s: guest wording, e.g. guests */ __( 'Most %s selectable', 'webquick-bookings' ), Wqbk_Settings::get( 'guest_plural' ) ) );
		self::number_row( 'hold_minutes', __( 'Online payment hold (minutes)', 'webquick-bookings' ), __( 'How long dates stay reserved while a customer is paying online.', 'webquick-bookings' ) );
		self::number_row( 'bank_hold_hours', __( 'Bank transfer hold (hours)', 'webquick-bookings' ), __( 'How long dates stay reserved while waiting for a transfer. Use 0 to hold until you cancel manually.', 'webquick-bookings' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'General', 'webquick-bookings' ) . '</h2><table class="form-table"><tbody>';
		self::text_row( 'currency_code', __( 'Currency code', 'webquick-bookings' ), __( 'Used for every price. Payment add-ons may only accept some currencies.', 'webquick-bookings' ), 'small-text' );
		self::text_row( 'currency_symbol', __( 'Currency symbol', 'webquick-bookings' ), '', 'small-text' );
		echo '<tr><th><label for="wqbk-s-accent_color">' . esc_html__( 'Main colour', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-s-accent_color" type="color" name="s[accent_color]" value="' . esc_attr( Wqbk_Settings::get( 'accent_color' ) ) . '"></td></tr>';
		echo '<tr><th><label for="wqbk-s-highlight_color">' . esc_html__( 'Highlight colour', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-s-highlight_color" type="color" name="s[highlight_color]" value="' . esc_attr( Wqbk_Settings::get( 'highlight_color' ) ) . '"></td></tr>';
		echo '<tr><th><label for="wqbk-s-terms_url">' . esc_html__( 'Terms page URL', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-s-terms_url" type="url" class="regular-text" name="s[terms_url]" value="' . esc_attr( Wqbk_Settings::get( 'terms_url' ) ) . '"><p class="description">' . esc_html__( 'If set, guests must tick a box to accept your terms at checkout.', 'webquick-bookings' ) . '</p></td></tr>';
		echo '<tr><th><label for="wqbk-s-notification_email">' . esc_html__( 'Notification email', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-s-notification_email" type="email" class="regular-text" name="s[notification_email]" value="' . esc_attr( Wqbk_Settings::get( 'notification_email' ) ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"><p class="description">' . esc_html__( 'Where new booking and payment emails go. Defaults to the site admin email.', 'webquick-bookings' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Uninstall', 'webquick-bookings' ) . '</th><td><label><input type="checkbox" name="s[delete_data]" value="1"' . checked( (int) Wqbk_Settings::get( 'delete_data' ), 1, false ) . '> ' . esc_html__( 'Delete all bookings and settings when the plugin is deleted', 'webquick-bookings' ) . '</label></td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Customer Portal', 'webquick-bookings' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Lets customers log in to see their bookings and keep their details, photo and password. A customer must confirm their email address before any bookings are shown to them.', 'webquick-bookings' ) . '</p><table class="form-table"><tbody>';
		self::checkbox_row( 'portal_enabled', __( 'Enable the portal', 'webquick-bookings' ), __( 'Turn on customer accounts and the portal shortcode.', 'webquick-bookings' ) );
		echo '<tr><th><label for="wqbk-s-portal_page_id">' . esc_html__( 'Portal page', 'webquick-bookings' ) . '</label></th><td>';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its own output; the label is a plain translated string.
		wp_dropdown_pages(
			array(
				'name'              => 's[portal_page_id]',
				'id'                => 'wqbk-s-portal_page_id',
				'selected'          => (int) Wqbk_Settings::get( 'portal_page_id' ),
				'show_option_none'  => __( 'Select a page', 'webquick-bookings' ),
				'option_none_value' => '0',
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ' <a class="button" href="' . esc_url( Wqbk_Admin::action_url( 'wqbk_create_portal_page' ) ) . '">' . esc_html__( 'Create a portal page', 'webquick-bookings' ) . '</a>';
		echo '</td></tr>';
		echo '<tr><td colspan="2" style="padding-left:0">';
		Wqbk_Admin::hint(
			sprintf(
				/* translators: %s: portal shortcode */
				esc_html__( 'The portal page must contain shortcode %s. "Create a portal page" adds it for you.', 'webquick-bookings' ),
				Wqbk_Admin::code( '[webquick_portal]' )
			)
		);
		echo '</td></tr>';
		self::checkbox_row( 'portal_allow_register', __( 'Registration', 'webquick-bookings' ), __( 'Let customers create their own account on the portal page', 'webquick-bookings' ) );
		self::checkbox_row( 'portal_allow_photo', __( 'Profile photos', 'webquick-bookings' ), __( 'Let customers upload a profile photo', 'webquick-bookings' ) );
		self::checkbox_row( 'portal_allow_cancel_request', __( 'Cancellation requests', 'webquick-bookings' ), __( 'Show a "Request cancellation" button on upcoming bookings (it emails you; nothing is cancelled automatically)', 'webquick-bookings' ) );
		$mode = Wqbk_Settings::get( 'portal_checkout_account' );
		echo '<tr><th><label for="wqbk-checkout-account">' . esc_html__( 'Accounts at Checkout', 'webquick-bookings' ) . '</label></th><td><select id="wqbk-checkout-account" name="s[portal_checkout_account]">';
		foreach ( array(
			'off'  => __( 'Off (guest bookings only)', 'webquick-bookings' ),
			'ask'  => __( 'Ask the customer (tick box)', 'webquick-bookings' ),
			'auto' => __( 'Create automatically', 'webquick-bookings' ),
		) as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $mode, $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Creates a customer account when a booking is made. The customer is emailed a link to set their own password, and is never logged in automatically. If the email already has an account, nothing changes.', 'webquick-bookings' ) . '</p></td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Emails', 'webquick-bookings' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Available placeholders:', 'webquick-bookings' ) . ' <code>' . esc_html( implode( ' ', Wqbk_Emails::placeholders() ) ) . '</code></p><table class="form-table"><tbody>';
		$templates = array(
			'awaiting'       => __( 'Bank transfer instructions (to guest)', 'webquick-bookings' ),
			'confirmed'      => __( 'Booking confirmed (to guest)', 'webquick-bookings' ),
			'admin'          => __( 'New booking / payment received (to you)', 'webquick-bookings' ),
			'verify'         => __( 'Confirm email address (to customer). Placeholders: {name}, {verify_link}, {site_name}', 'webquick-bookings' ),
			'cancel_request' => __( 'Cancellation request (to you)', 'webquick-bookings' ),
		);
		foreach ( $templates as $key => $label ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>';
			echo '<input type="text" class="large-text" name="s[email_' . esc_attr( $key ) . '_subject]" value="' . esc_attr( Wqbk_Settings::get( 'email_' . $key . '_subject' ) ) . '"><br>';
			echo '<textarea class="large-text" rows="9" name="s[email_' . esc_attr( $key ) . '_body]">' . esc_textarea( Wqbk_Settings::get( 'email_' . $key . '_body' ) ) . '</textarea>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		/**
		 * Lets add-ons print their own settings sections (use inputs named s[your_key]).
		 */
		do_action( 'wqbk_settings_form' );

		echo '<p><button class="button button-primary">' . esc_html__( 'Save settings', 'webquick-bookings' ) . '</button></p></form></div>';
	}

	/** One-click creation of the portal page. */
	public static function handle_create_portal_page() {
		Wqbk_Admin::check( 'wqbk_create_portal_page' );

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'My account', 'webquick-bookings' ),
				'post_content' => '[webquick_portal]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			Wqbk_Admin::redirect( 'wqbk-settings', array( 'wqbk_err' => __( 'The page could not be created.', 'webquick-bookings' ) ) );
		}

		Wqbk_Settings::update(
			array(
				'portal_page_id' => (int) $page_id,
				'portal_enabled' => 1,
			)
		);
		Wqbk_Admin::redirect( 'wqbk-settings', array( 'wqbk_msg' => __( 'Portal page created and the portal is enabled.', 'webquick-bookings' ) ) );
	}

	public static function handle_save_settings() {
		Wqbk_Admin::check( 'wqbk_save_settings' );
		$p        = Wqbk_Admin::posted_array( 's' );
		$defaults = Wqbk_Settings::defaults();
		$values   = array();

		$required_text = array( 'service_singular', 'service_plural', 'guest_singular', 'guest_plural', 'unit_singular', 'unit_plural', 'label_start', 'label_end', 'label_date', 'label_duration', 'step_dates', 'step_details', 'step_checkout', 'currency_symbol' );
		foreach ( $required_text as $key ) {
			$v              = sanitize_text_field( isset( $p[ $key ] ) ? $p[ $key ] : '' );
			$values[ $key ] = '' !== $v ? $v : $defaults[ $key ];
		}
		$values['booking_style']    = isset( $p['booking_style'] ) && 'single' === $p['booking_style'] ? 'single' : 'range';
		$values['min_notice_days']  = min( 365, absint( isset( $p['min_notice_days'] ) ? $p['min_notice_days'] : 0 ) );
		$values['max_advance_days'] = min( 1095, absint( isset( $p['max_advance_days'] ) ? $p['max_advance_days'] : 0 ) );
		$closed                     = array();
		$posted_days                = isset( $p['closed_weekdays'] ) && is_array( $p['closed_weekdays'] ) ? $p['closed_weekdays'] : array();
		foreach ( $posted_days as $day ) {
			if ( is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 ) {
				$closed[] = (int) $day;
			}
		}
		$values['closed_weekdays'] = array_values( array_unique( $closed ) );

		$values['step_services'] = sanitize_text_field( isset( $p['step_services'] ) ? $p['step_services'] : '' );

		$code                    = strtoupper( preg_replace( '/[^A-Za-z]/', '', isset( $p['currency_code'] ) ? $p['currency_code'] : '' ) );
		$values['currency_code'] = '' !== $code ? substr( $code, 0, 3 ) : 'ZAR';

		$accent                 = sanitize_hex_color( isset( $p['accent_color'] ) ? $p['accent_color'] : '' );
		$values['accent_color'] = $accent ? $accent : $defaults['accent_color'];

		$highlight                 = sanitize_hex_color( isset( $p['highlight_color'] ) ? $p['highlight_color'] : '' );
		$values['highlight_color'] = $highlight ? $highlight : $defaults['highlight_color'];

		$values['max_guests_selector'] = min( 50, max( 1, absint( isset( $p['max_guests_selector'] ) ? $p['max_guests_selector'] : 10 ) ) );
		$values['hold_minutes']        = max( 5, absint( isset( $p['hold_minutes'] ) ? $p['hold_minutes'] : 30 ) );
		$values['bank_hold_hours']     = absint( isset( $p['bank_hold_hours'] ) ? $p['bank_hold_hours'] : 48 );
		$values['terms_url']           = esc_url_raw( isset( $p['terms_url'] ) ? $p['terms_url'] : '' );
		$values['notification_email']  = sanitize_email( isset( $p['notification_email'] ) ? $p['notification_email'] : '' );
		$values['delete_data']         = ! empty( $p['delete_data'] ) ? 1 : 0;

		foreach ( array( 'portal_enabled', 'portal_allow_register', 'portal_allow_photo', 'portal_allow_cancel_request' ) as $flag ) {
			$values[ $flag ] = ! empty( $p[ $flag ] ) ? 1 : 0;
		}
		$account_mode                      = isset( $p['portal_checkout_account'] ) ? sanitize_key( $p['portal_checkout_account'] ) : 'ask';
		$values['portal_checkout_account'] = in_array( $account_mode, array( 'off', 'ask', 'auto' ), true ) ? $account_mode : 'ask';
		$page_id                  = isset( $p['portal_page_id'] ) ? absint( $p['portal_page_id'] ) : 0;
		$values['portal_page_id'] = ( $page_id && 'page' === get_post_type( $page_id ) ) ? $page_id : 0;

		foreach ( array( 'awaiting', 'confirmed', 'admin', 'verify', 'cancel_request' ) as $key ) {
			$subject                                = sanitize_text_field( isset( $p[ 'email_' . $key . '_subject' ] ) ? $p[ 'email_' . $key . '_subject' ] : '' );
			$body                                   = sanitize_textarea_field( isset( $p[ 'email_' . $key . '_body' ] ) ? $p[ 'email_' . $key . '_body' ] : '' );
			$values[ 'email_' . $key . '_subject' ] = '' !== $subject ? $subject : $defaults[ 'email_' . $key . '_subject' ];
			$values[ 'email_' . $key . '_body' ]    = '' !== $body ? $body : $defaults[ 'email_' . $key . '_body' ];
		}

		/**
		 * Lets add-ons validate and add their own settings. $posted holds the sanitised 's' array.
		 *
		 * @param array $values Settings about to be saved.
		 * @param array $posted Sanitised posted values.
		 */
		$values = apply_filters( 'wqbk_sanitize_settings', $values, $p );

		Wqbk_Settings::update( $values );
		Wqbk_Admin::redirect( 'wqbk-settings', array( 'wqbk_msg' => __( 'Settings saved.', 'webquick-bookings' ) ) );
	}
}
