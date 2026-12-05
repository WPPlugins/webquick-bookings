<?php
/**
 * Manually blocked dates.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manually blocked date ranges (maintenance, owner use, public holidays...).
 * end_date is inclusive: it is the last blocked night.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- these queries read and write the plugin's own custom table, which WordPress's caching APIs do not cover.
class Wqbk_Blocks {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wqbk_blocks';
	}

	public static function get_all() {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY start_date DESC, id DESC', $table ) );
	}

	/**
	 * Blocks that touch the nights from $from up to (not including) $to_exclusive.
	 */
	public static function overlapping( $service_id, $from, $to_exclusive ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE (service_id = 0 OR service_id = %d) AND start_date < %s AND end_date >= %s',
				$table,
				absint( $service_id ),
				$to_exclusive,
				$from
			)
		);
	}

	public static function add( $service_id, $start, $end, $reason ) {
		global $wpdb;
		if ( ! Wqbk_Availability::is_ymd( $start ) || ! Wqbk_Availability::is_ymd( $end ) || $end < $start ) {
			return new WP_Error( 'wqbk_block_dates', __( 'Please enter a valid date range.', 'webquick-bookings' ) );
		}
		$wpdb->insert(
			self::table(),
			array(
				'service_id' => absint( $service_id ),
				'start_date' => $start,
				'end_date'   => $end,
				'reason'     => sanitize_text_field( $reason ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
