<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Month view of who is staying when.
 */
class Wqbk_Admin_Calendar {

	public static function render() {
		$month = Wqbk_Admin::query_text( 'm' );
		if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}
		$service_id = Wqbk_Admin::query_int( 'service' );

		$first    = $month . '-01';
		$days     = (int) gmdate( 't', strtotime( $first . ' 00:00:00 UTC' ) );
		$end_excl = Wqbk_Availability::add_days( $first, $days );
		$prev     = gmdate( 'Y-m', strtotime( $first . ' 00:00:00 UTC -1 month' ) );
		$next     = gmdate( 'Y-m', strtotime( $first . ' 00:00:00 UTC +1 month' ) );
		$today    = Wqbk_Settings::today();
		$offset   = ( (int) gmdate( 'N', strtotime( $first . ' 00:00:00 UTC' ) ) ) - 1; // Monday first.
		$title    = wp_date( 'F Y', strtotime( $first . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );

		$bookings = Wqbk_Bookings::query(
			array(
				'statuses'     => array( 'confirmed', 'awaiting_payment', 'pending' ),
				'overlap_from' => $first,
				'overlap_to'   => $end_excl,
				'service_id'   => $service_id,
				'orderby'      => 'checkin_asc',
				'limit'        => 500,
			)
		);
		$blocks   = Wqbk_Blocks::overlapping( $service_id, $first, $end_excl );

		echo '<div class="wrap wqbk-admin">';
		Wqbk_Admin::brand_header();
		echo '<h1>' . esc_html__( 'Calendar', 'webquick-bookings' ) . '</h1>';

		echo '<div class="wqbk-cal-head">';
		echo '<a class="button" href="' . esc_url(
			Wqbk_Admin::url(
				'wqbk-calendar',
				array(
					'm'       => $prev,
					'service' => $service_id,
				)
			)
		) . '">&larr;</a> ';
		echo '<strong class="wqbk-cal-title">' . esc_html( $title ) . '</strong> ';
		echo '<a class="button" href="' . esc_url(
			Wqbk_Admin::url(
				'wqbk-calendar',
				array(
					'm'       => $next,
					'service' => $service_id,
				)
			)
		) . '">&rarr;</a> ';
		echo '<form method="get" style="display:inline"><input type="hidden" name="page" value="wqbk-calendar"><input type="hidden" name="m" value="' . esc_attr( $month ) . '">';
		echo '<select name="service" data-wqbk-autosubmit><option value="0">' . esc_html__( 'All, showing blocks that apply to everything', 'webquick-bookings' ) . '</option>';
		foreach ( Wqbk_Services::get_all() as $service ) {
			echo '<option value="' . esc_attr( $service->id ) . '"' . selected( $service_id, (int) $service->id, false ) . '>' . esc_html( $service->name ) . '</option>';
		}
		echo '</select> <noscript><button class="button">' . esc_html__( 'Show', 'webquick-bookings' ) . '</button></noscript></form></div>';

		echo '<div class="wqbk-cal">';
		foreach ( array( 1, 2, 3, 4, 5, 6, 7 ) as $n ) {
			echo '<div class="wqbk-cal-dow">' . esc_html( wp_date( 'D', strtotime( '2024-01-0' . $n . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ) . '</div>';
		}
		for ( $i = 0; $i < $offset; $i++ ) {
			echo '<div class="wqbk-cal-cell wqbk-cal-blank"></div>';
		}

		for ( $day = 1; $day <= $days; $day++ ) {
			$date = $month . '-' . sprintf( '%02d', $day );
			$cls  = 'wqbk-cal-cell' . ( $date === $today ? ' is-today' : '' );
			echo '<div class="' . esc_attr( $cls ) . '"><span class="wqbk-cal-day">' . esc_html( $day ) . '</span>';

			foreach ( $blocks as $block ) {
				if ( $block->start_date <= $date && $block->end_date >= $date ) {
					echo '<span class="wqbk-cal-item wqbk-cal-block">' . esc_html( '' !== $block->reason ? $block->reason : __( 'Blocked', 'webquick-bookings' ) ) . '</span>';
				}
			}

			$shown = 0;
			$more  = 0;
			foreach ( $bookings as $b ) {
				if ( $b->check_in <= $date && $b->check_out > $date ) {
					if ( $shown >= 4 ) {
						++$more;
						continue;
					}
					++$shown;
					$arrow = $b->check_in === $date ? "\u{2192} " : '';
					$link  = Wqbk_Admin::url(
						'wqbk-bookings',
						array(
							'action' => 'view',
							'id'     => $b->id,
						)
					);
					echo '<a class="wqbk-cal-item wqbk-cal-' . esc_attr( $b->status ) . '" href="' . esc_url( $link ) . '" title="' . esc_attr( $b->reference . ' / ' . Wqbk_Admin::service_name( $b->service_id ) ) . '">' . esc_html( $arrow . $b->customer_name ) . '</a>';
				}
			}
			if ( $more ) {
				/* translators: %d: number of extra bookings */
				echo '<span class="wqbk-cal-more">' . esc_html( sprintf( __( '+%d more', 'webquick-bookings' ), $more ) ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<p class="description">' . esc_html__( 'The arrow marks the first day of a booking. Green is confirmed, amber is awaiting payment, grey is pending an online payment.', 'webquick-bookings' ) . '</p>';
		echo '</div>';
	}
}
