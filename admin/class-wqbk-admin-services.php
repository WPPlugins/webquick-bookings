<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Services (shown under whatever name you chose, e.g. "Accommodations") and blocked dates.
 */
class Wqbk_Admin_Services {

	/* --------------------------------------------------------------- services */

	public static function render_services() {
		$singular = Wqbk_Settings::get( 'service_singular' );
		$plural   = Wqbk_Settings::get( 'service_plural' );

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		Wqbk_Admin::notices();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: shows a form, changes nothing.
		if ( isset( $_GET['edit'] ) ) {
			$id      = Wqbk_Admin::query_int( 'edit' );
			$service = $id ? Wqbk_Services::get( $id ) : null;
			self::render_form( $service, $singular );
			echo '</div>';
			return;
		}

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Bookable Items', 'webquick-bookings' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( Wqbk_Admin::url( 'wqbk-services', array( 'edit' => 0 ) ) ) . '">' . esc_html__( 'Add Item', 'webquick-bookings' ) . '</a><hr class="wp-header-end">';
		Wqbk_Admin::hint(
			sprintf(
				/* translators: 1: wording customers see, 2: link to settings */
				esc_html__( 'Customers see these as "%1$s". Change that wording under %2$s.', 'webquick-bookings' ),
				esc_html( $plural ),
				'<a href="' . esc_url( Wqbk_Admin::url( 'wqbk-settings' ) ) . '">' . esc_html__( 'Bookings > Settings', 'webquick-bookings' ) . '</a>'
			)
		);

		$services = Wqbk_Services::get_all();
		if ( ! $services ) {
			echo '<p>' . esc_html__( 'No items yet. Add your first one so customers have something to book.', 'webquick-bookings' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped wqbk-table"><thead><tr>';
		foreach ( array( '', __( 'Name', 'webquick-bookings' ), __( 'Units', 'webquick-bookings' ), sprintf( /* translators: %s: guest wording, e.g. guests */ __( 'Max %s', 'webquick-bookings' ), Wqbk_Settings::get( 'guest_plural' ) ), __( 'Price', 'webquick-bookings' ), Wqbk_Settings::get( 'label_duration' ), __( 'Status', 'webquick-bookings' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $services as $s ) {
			$img   = Wqbk_Services::image_url( $s, 'thumbnail' );
			$edit  = Wqbk_Admin::url( 'wqbk-services', array( 'edit' => $s->id ) );
			$price = Wqbk_Settings::money( $s->price ) . ( 'flat' === $s->price_type ? ' ' . __( 'flat', 'webquick-bookings' ) : ' / ' . Wqbk_Settings::get( 'unit_singular' ) );
			$stay  = $s->min_stay . ( $s->max_stay ? ' - ' . $s->max_stay : '+' ) . ' ' . Wqbk_Settings::get( 'unit_plural' );

			echo '<tr>';
			echo '<td class="wqbk-thumb">';
			if ( $img ) {
				echo '<img src="' . esc_url( $img ) . '" alt="">';
			}
			echo '</td>';
			echo '<td><a href="' . esc_url( $edit ) . '"><strong>' . esc_html( $s->name ) . '</strong></a></td>';
			echo '<td>' . esc_html( $s->units ) . '</td>';
			echo '<td>' . esc_html( $s->max_guests ) . '</td>';
			echo '<td>' . esc_html( $price ) . '</td>';
			echo '<td>' . esc_html( $stay ) . '</td>';
			echo '<td>' . ( 'active' === $s->status ? esc_html__( 'Active', 'webquick-bookings' ) : esc_html__( 'Inactive', 'webquick-bookings' ) ) . '</td>';
			$actions = array(
				'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'webquick-bookings' ) . '</a>',
				'delete' => '<a class="submitdelete" href="' . esc_url( Wqbk_Admin::action_url( 'wqbk_delete_service', array( 'id' => $s->id ) ) ) . '" data-wqbk-confirm="' . esc_attr__( 'Delete this item?', 'webquick-bookings' ) . '">' . esc_html__( 'Delete', 'webquick-bookings' ) . '</a>',
			);
			/**
			 * Add links (such as Duplicate) to an item's row. Values must be ready-escaped HTML.
			 *
			 * @param array  $actions Links keyed by name.
			 * @param object $s       The item.
			 */
			$actions = apply_filters( 'wqbk_service_row_actions', $actions, $s );
			echo '<td>' . wp_kses_post( implode( ' | ', $actions ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_form( $service, $singular ) {
		$d = $service ? $service : (object) array(
			'id'          => 0,
			'name'        => '',
			'description' => '',
			'image_id'    => 0,
			'units'       => 1,
			'max_guests'  => 2,
			'price'       => '',
			'price_type'  => 'per_unit',
			'min_stay'    => 1,
			'max_stay'    => 0,
			'status'      => 'active',
			'sort_order'  => 0,
		);

		$unit_s = Wqbk_Settings::get( 'unit_singular' );
		$unit_p = Wqbk_Settings::get( 'unit_plural' );
		$img    = $d->image_id ? wp_get_attachment_image_url( (int) $d->image_id, 'medium' ) : '';

		/* translators: %s: singular service name */
		$heading = $service ? __( 'Edit Item', 'webquick-bookings' ) : __( 'Add Item', 'webquick-bookings' );
		echo '<h1>' . esc_html( $heading ) . '</h1>';
		echo '<p><a href="' . esc_url( Wqbk_Admin::url( 'wqbk-services' ) ) . '">&larr; ' . esc_html__( 'Bookable Items', 'webquick-bookings' ) . '</a></p>';

		Wqbk_Admin::form_start( 'wqbk_save_service', array( 'id' => $d->id ) );
		echo '<table class="form-table"><tbody>';

		echo '<tr><th><label for="wqbk-name">' . esc_html__( 'Name', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-name" type="text" class="regular-text" name="s[name]" value="' . esc_attr( $d->name ) . '" required></td></tr>';
		echo '<tr><th><label for="wqbk-desc">' . esc_html__( 'Description', 'webquick-bookings' ) . '</label></th><td><textarea id="wqbk-desc" name="s[description]" rows="5" class="large-text">' . esc_textarea( $d->description ) . '</textarea></td></tr>';

		echo '<tr><th>' . esc_html__( 'Image', 'webquick-bookings' ) . '</th><td>';
		echo '<div class="wqbk-media"><div class="wqbk-media-preview">';
		if ( $img ) {
			echo '<img src="' . esc_url( $img ) . '" alt="">';
		}
		echo '</div>';
		echo '<input type="hidden" name="s[image_id]" value="' . esc_attr( $d->image_id ) . '">';
		echo '<button type="button" class="button" data-wqbk-media-pick>' . esc_html__( 'Choose image', 'webquick-bookings' ) . '</button> ';
		echo '<button type="button" class="button-link" data-wqbk-media-clear>' . esc_html__( 'Remove', 'webquick-bookings' ) . '</button></div></td></tr>';

		echo '<tr><th><label for="wqbk-units">' . esc_html__( 'Identical units', 'webquick-bookings' ) . '</label></th><td><input id="wqbk-units" type="number" min="1" class="small-text" name="s[units]" value="' . esc_attr( $d->units ) . '"> <span class="description">' . esc_html__( 'How many identical ones you have (for example 5 identical bikes). Each booking uses one.', 'webquick-bookings' ) . '</span></td></tr>';
		echo '<tr><th><label for="wqbk-guests">' . esc_html( sprintf( /* translators: %s: guest wording, e.g. guests */ __( 'Maximum %s', 'webquick-bookings' ), Wqbk_Settings::get( 'guest_plural' ) ) ) . '</label></th><td><input id="wqbk-guests" type="number" min="1" class="small-text" name="s[max_guests]" value="' . esc_attr( $d->max_guests ) . '"></td></tr>';

		echo '<tr><th><label for="wqbk-price">' . esc_html__( 'Price', 'webquick-bookings' ) . '</label></th><td>' . esc_html( Wqbk_Settings::get( 'currency_symbol' ) ) . ' <input id="wqbk-price" type="number" step="0.01" min="0" class="small-text" name="s[price]" value="' . esc_attr( $d->price ) . '"> ';
		echo '<select name="s[price_type]"><option value="per_unit"' . selected( $d->price_type, 'per_unit', false ) . '>' . esc_html( sprintf( /* translators: %s: unit e.g. night */ __( 'per %s', 'webquick-bookings' ), $unit_s ) ) . '</option>';
		echo '<option value="flat"' . selected( $d->price_type, 'flat', false ) . '>' . esc_html__( 'flat rate per booking', 'webquick-bookings' ) . '</option></select></td></tr>';

		echo '<tr><th>' . esc_html( Wqbk_Settings::get( 'label_duration' ) ) . '</th><td>';
		echo esc_html__( 'Minimum', 'webquick-bookings' ) . ' <input type="number" min="1" class="small-text" name="s[min_stay]" value="' . esc_attr( $d->min_stay ) . '"> ';
		echo esc_html__( 'Maximum', 'webquick-bookings' ) . ' <input type="number" min="0" class="small-text" name="s[max_stay]" value="' . esc_attr( $d->max_stay ) . '"> ';
		echo '<span class="description">' . esc_html( sprintf( /* translators: %s: plural unit e.g. days */ __( 'in %s. Use 0 for no maximum.', 'webquick-bookings' ), $unit_p ) ) . ( Wqbk_Settings::is_single() ? ' ' . esc_html__( 'Not used in one-date style.', 'webquick-bookings' ) : '' ) . '</span></td></tr>';

		echo '<tr><th><label for="wqbk-status">' . esc_html__( 'Status', 'webquick-bookings' ) . '</label></th><td><select id="wqbk-status" name="s[status]"><option value="active"' . selected( $d->status, 'active', false ) . '>' . esc_html__( 'Active (can be booked)', 'webquick-bookings' ) . '</option><option value="inactive"' . selected( $d->status, 'inactive', false ) . '>' . esc_html__( 'Inactive (hidden)', 'webquick-bookings' ) . '</option></select></td></tr>';

		/**
		 * Lets add-ons add rows to the item form (table rows, already escaped).
		 *
		 * @param object $d Item being edited (or an empty template for a new one).
		 */
		do_action( 'wqbk_service_form_fields', $d );

		echo '</tbody></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'webquick-bookings' ) . '</button></p></form>';
	}

	public static function handle_save_service() {
		Wqbk_Admin::check( 'wqbk_save_service' );
		$id   = Wqbk_Admin::posted_int( 'id' );
		$data = Wqbk_Admin::posted_array( 's' );

		$result = Wqbk_Services::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			Wqbk_Admin::redirect(
				'wqbk-services',
				array(
					'edit'     => $id,
					'wqbk_err' => $result->get_error_message(),
				)
			);
		}

		/**
		 * Fires after an item is saved.
		 *
		 * @param int   $item_id Saved item id.
		 * @param array $data    Sanitised posted data (add-ons read their own keys from it).
		 */
		do_action( 'wqbk_service_saved', (int) $result, $data );

		Wqbk_Admin::redirect( 'wqbk-services', array( 'wqbk_msg' => __( 'Saved.', 'webquick-bookings' ) ) );
	}

	public static function handle_delete_service() {
		Wqbk_Admin::check( 'wqbk_delete_service' );
		$id = Wqbk_Admin::requested_int( 'id' );
		if ( Wqbk_Services::count_bookings( $id ) > 0 ) {
			Wqbk_Admin::redirect( 'wqbk-services', array( 'wqbk_err' => __( 'This item has bookings, so it cannot be deleted. Set it to inactive instead.', 'webquick-bookings' ) ) );
		}
		Wqbk_Services::delete( $id );
		Wqbk_Admin::redirect( 'wqbk-services', array( 'wqbk_msg' => __( 'Deleted.', 'webquick-bookings' ) ) );
	}

	/* ----------------------------------------------------------------- blocks */

	public static function render_blocks() {
		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Blocked Dates', 'webquick-bookings' ) . '</h1>';
		Wqbk_Admin::notices();
		echo '<p class="description">' . esc_html__( 'Block dates for maintenance, time off or public holidays. Customers cannot book blocked days. The last blocked day is included.', 'webquick-bookings' ) . '</p>';

		Wqbk_Admin::form_start( 'wqbk_save_block' );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Applies to', 'webquick-bookings' ) . '</th><td><select name="block[service_id]"><option value="0">' . esc_html__( 'Everything', 'webquick-bookings' ) . '</option>';
		foreach ( Wqbk_Services::get_all() as $service ) {
			echo '<option value="' . esc_attr( $service->id ) . '">' . esc_html( $service->name ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'First blocked day', 'webquick-bookings' ) . '</th><td><input type="date" name="block[start]" required></td></tr>';
		echo '<tr><th>' . esc_html__( 'Last blocked day', 'webquick-bookings' ) . '</th><td><input type="date" name="block[end]" required></td></tr>';
		echo '<tr><th>' . esc_html__( 'Reason', 'webquick-bookings' ) . '</th><td><input type="text" class="regular-text" name="block[reason]" placeholder="' . esc_attr__( 'Optional, only you see this', 'webquick-bookings' ) . '"></td></tr>';
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Block these dates', 'webquick-bookings' ) . '</button></p></form>';

		$blocks = Wqbk_Blocks::get_all();
		if ( $blocks ) {
			echo '<h2>' . esc_html__( 'Current Blocks', 'webquick-bookings' ) . '</h2>';
			echo '<table class="widefat striped wqbk-table"><thead><tr><th>' . esc_html__( 'Applies to', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'From', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'To', 'webquick-bookings' ) . '</th><th>' . esc_html__( 'Reason', 'webquick-bookings' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $blocks as $block ) {
				echo '<tr>';
				echo '<td>' . esc_html( $block->service_id ? Wqbk_Admin::service_name( $block->service_id ) : __( 'Everything', 'webquick-bookings' ) ) . '</td>';
				echo '<td>' . esc_html( Wqbk_Settings::format_date( $block->start_date ) ) . '</td>';
				echo '<td>' . esc_html( Wqbk_Settings::format_date( $block->end_date ) ) . '</td>';
				echo '<td>' . esc_html( $block->reason ) . '</td>';
				echo '<td><a class="submitdelete" href="' . esc_url( Wqbk_Admin::action_url( 'wqbk_delete_block', array( 'id' => $block->id ) ) ) . '" data-wqbk-confirm="' . esc_attr__( 'Remove this block?', 'webquick-bookings' ) . '">' . esc_html__( 'Remove', 'webquick-bookings' ) . '</a></td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public static function handle_save_block() {
		Wqbk_Admin::check( 'wqbk_save_block' );
		$b = Wqbk_Admin::posted_array( 'block' );

		$result = Wqbk_Blocks::add(
			isset( $b['service_id'] ) ? $b['service_id'] : 0,
			isset( $b['start'] ) ? (string) $b['start'] : '',
			isset( $b['end'] ) ? (string) $b['end'] : '',
			isset( $b['reason'] ) ? (string) $b['reason'] : ''
		);
		if ( is_wp_error( $result ) ) {
			Wqbk_Admin::redirect( 'wqbk-blocks', array( 'wqbk_err' => $result->get_error_message() ) );
		}
		Wqbk_Admin::redirect( 'wqbk-blocks', array( 'wqbk_msg' => __( 'Dates blocked.', 'webquick-bookings' ) ) );
	}

	public static function handle_delete_block() {
		Wqbk_Admin::check( 'wqbk_delete_block' );
		Wqbk_Blocks::delete( Wqbk_Admin::requested_int( 'id' ) );
		Wqbk_Admin::redirect( 'wqbk-blocks', array( 'wqbk_msg' => __( 'Block removed.', 'webquick-bookings' ) ) );
	}
}
