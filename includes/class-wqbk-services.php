<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- these classes are the data layer for the plugin's own tables.

/**
 * Bookable services (rooms, cottages, tours, anything you rename it to).
 */
class Wqbk_Services {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wqbk_services';
	}

	/**
	 * All items in alphabetical order (case-insensitive, and "Room 2" comes before "Room 10").
	 *
	 * @param string $status 'active', 'inactive' or '' for all.
	 */
	public static function get_all( $status = '' ) {
		global $wpdb;
		$table = self::table();
		if ( '' !== $status ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s', $table, $status ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ) );
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				$order = strnatcasecmp( $a->name, $b->name );
				return 0 !== $order ? $order : (int) $a->id - (int) $b->id;
			}
		);
		return $rows;
	}

	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, absint( $id ) ) );
	}

	public static function save( array $data, $id = 0 ) {
		global $wpdb;

		$row = array(
			'name'        => sanitize_text_field( isset( $data['name'] ) ? $data['name'] : '' ),
			'description' => sanitize_textarea_field( isset( $data['description'] ) ? $data['description'] : '' ),
			'image_id'    => absint( isset( $data['image_id'] ) ? $data['image_id'] : 0 ),
			'units'       => max( 1, absint( isset( $data['units'] ) ? $data['units'] : 1 ) ),
			'max_guests'  => max( 1, absint( isset( $data['max_guests'] ) ? $data['max_guests'] : 1 ) ),
			'price'       => round( max( 0, (float) ( isset( $data['price'] ) ? $data['price'] : 0 ) ), 2 ),
			'price_type'  => ( isset( $data['price_type'] ) && 'flat' === $data['price_type'] ) ? 'flat' : 'per_unit',
			'min_stay'    => max( 1, absint( isset( $data['min_stay'] ) ? $data['min_stay'] : 1 ) ),
			'max_stay'    => absint( isset( $data['max_stay'] ) ? $data['max_stay'] : 0 ),
			'status'      => ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active',
			'sort_order'  => (int) ( isset( $data['sort_order'] ) ? $data['sort_order'] : 0 ),
		);

		if ( '' === $row['name'] ) {
			return new WP_Error( 'wqbk_name', __( 'Please enter a name.', 'webquick-bookings' ) );
		}

		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => absint( $id ) ) );
			return absint( $id );
		}

		$row['created_at'] = current_time( 'mysql', true );
		$wpdb->insert( self::table(), $row );
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	public static function image_url( $service, $size = 'medium_large' ) {
		if ( $service && $service->image_id ) {
			$url = wp_get_attachment_image_url( (int) $service->image_id, $size );
			return $url ? $url : '';
		}
		return '';
	}

	public static function count_bookings( $id ) {
		global $wpdb;
		$table = Wqbk_Bookings::table();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', $table, absint( $id ) ) );
	}
}
