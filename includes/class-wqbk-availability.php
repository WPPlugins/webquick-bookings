<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date maths, availability and pricing.
 *
 * A booking covers the days from check_in up to (not including) check_out,
 * so one booking can start on the day another one ends. In single-date style every
 * booking is one day.
 */
class Wqbk_Availability {

	const MAX_NIGHTS = 365;

	/* ------------------------------------------------------------------ dates */

	public static function is_ymd( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	public static function add_days( $ymd, $days ) {
		return gmdate( 'Y-m-d', strtotime( $ymd . ' 00:00:00 UTC' ) + ( (int) $days * DAY_IN_SECONDS ) );
	}

	public static function diff_days( $from, $to ) {
		return (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
	}

	/**
	 * @return array|WP_Error array( check_in, check_out, nights )
	 */
	public static function validate_dates( $check_in, $check_out, $allow_past = false ) {
		if ( ! self::is_ymd( $check_in ) || ! self::is_ymd( $check_out ) ) {
			return new WP_Error( 'wqbk_dates', __( 'Please choose valid dates.', 'webquick-bookings' ) );
		}
		if ( ! $allow_past ) {
			$earliest = self::earliest_date();
			if ( $check_in < $earliest ) {
				$notice = (int) Wqbk_Settings::get( 'min_notice_days' );
				return new WP_Error(
					'wqbk_past',
					$notice > 0
						/* translators: %d: number of days */
						? sprintf( _n( 'Bookings need at least %d day of notice.', 'Bookings need at least %d days of notice.', $notice, 'webquick-bookings' ), $notice )
						: __( 'The date cannot be in the past.', 'webquick-bookings' )
				);
			}
			$latest = self::latest_date();
			if ( '' !== $latest && $check_in > $latest ) {
				return new WP_Error( 'wqbk_far', __( 'That date is too far ahead to book online yet.', 'webquick-bookings' ) );
			}
		}
		$nights = self::diff_days( $check_in, $check_out );
		if ( $nights < 1 ) {
			return new WP_Error( 'wqbk_order', __( 'The end date must be after the start date.', 'webquick-bookings' ) );
		}
		if ( $nights > self::MAX_NIGHTS ) {
			return new WP_Error( 'wqbk_long', __( 'That booking is too long to make online.', 'webquick-bookings' ) );
		}
		return array(
			'check_in'  => $check_in,
			'check_out' => $check_out,
			'nights'    => $nights,
		);
	}

	/** First date that can be booked online (today plus the minimum notice). */
	public static function earliest_date() {
		return self::add_days( Wqbk_Settings::today(), max( 0, (int) Wqbk_Settings::get( 'min_notice_days' ) ) );
	}

	/** Last date that can be booked online, or '' when there is no limit. */
	public static function latest_date() {
		$days = (int) Wqbk_Settings::get( 'max_advance_days' );
		return $days > 0 ? self::add_days( Wqbk_Settings::today(), $days ) : '';
	}

	public static function unit_label( $count ) {
		return 1 === (int) $count ? Wqbk_Settings::get( 'unit_singular' ) : Wqbk_Settings::get( 'unit_plural' );
	}

	/* ----------------------------------------------------------- availability */

	/**
	 * Free units of one service for every night in [from, to_exclusive).
	 *
	 * @return array date => remaining units
	 */
	public static function night_map( $service, $from, $to_exclusive ) {
		global $wpdb;
		$table = Wqbk_Bookings::table();

		list( $active_sql, $active_params ) = Wqbk_Bookings::active_clause();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table; the clause comes from Wqbk_Bookings::active_clause(), fixed strings plus placeholders.
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT check_in, check_out, units FROM %i WHERE service_id = %d AND check_in < %s AND check_out > %s AND ' . $active_sql,
				array_merge( array( $table, (int) $service->id, $to_exclusive, $from ), $active_params )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$blocks = Wqbk_Blocks::overlapping( $service->id, $from, $to_exclusive );

		$map    = array();
		$cursor = $from;
		$total  = (int) $service->units;
		$closed = Wqbk_Settings::closed_weekdays();

		while ( $cursor < $to_exclusive ) {
			if ( $closed && in_array( (int) gmdate( 'w', strtotime( $cursor . ' 00:00:00 UTC' ) ), $closed, true ) ) {
				$map[ $cursor ] = 0; // A day the business is closed.
				$cursor         = self::add_days( $cursor, 1 );
				continue;
			}
			$used = 0;
			foreach ( $rows as $r ) {
				if ( $r->check_in <= $cursor && $r->check_out > $cursor ) {
					$used += (int) $r->units;
				}
			}
			$blocked = false;
			foreach ( $blocks as $b ) {
				if ( $b->start_date <= $cursor && $b->end_date >= $cursor ) {
					$blocked = true;
					break;
				}
			}
			$map[ $cursor ] = $blocked ? 0 : max( 0, $total - $used );
			$cursor         = self::add_days( $cursor, 1 );
		}

		return $map;
	}

	/** How many units of the service are free for the whole booking. */
	public static function remaining_units( $service, $check_in, $check_out ) {
		$map = self::night_map( $service, $check_in, $check_out );
		return $map ? min( $map ) : 0;
	}

	/**
	 * Nights on which no active service has a free unit (used to grey out the calendar).
	 */
	public static function unavailable_dates( $from, $to_exclusive ) {
		$services = Wqbk_Services::get_all( 'active' );
		if ( ! $services ) {
			return array();
		}
		$has_free = array();
		foreach ( $services as $service ) {
			foreach ( self::night_map( $service, $from, $to_exclusive ) as $date => $remaining ) {
				if ( $remaining > 0 ) {
					$has_free[ $date ] = true;
				} elseif ( ! isset( $has_free[ $date ] ) ) {
					$has_free[ $date ] = false;
				}
			}
		}
		$out = array();
		foreach ( $has_free as $date => $free ) {
			if ( ! $free ) {
				$out[] = $date;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------- pricing */

	/**
	 * Single place where a price is worked out. Add-ons can adjust it with the
	 * 'wqbk_calculate_price' filter (seasonal rates, extra guests, discounts...).
	 */
	public static function calculate_price( $service, $nights, $guests, $check_in, $check_out ) {
		$total = 'flat' === $service->price_type ? (float) $service->price : (float) $service->price * (int) $nights;
		$total = round( $total, 2 );
		return (float) apply_filters( 'wqbk_calculate_price', $total, $service, (int) $nights, (int) $guests, $check_in, $check_out );
	}

	/** @return true|WP_Error */
	public static function check_stay_rules( $service, $nights ) {
		if ( Wqbk_Settings::is_single() ) {
			return true; // Minimum and maximum length only apply to date ranges.
		}
		if ( $nights < (int) $service->min_stay ) {
			return new WP_Error(
				'wqbk_min_stay',
				sprintf(
					/* translators: 1: number, 2: unit e.g. nights */
					__( 'minimum is %1$d %2$s', 'webquick-bookings' ),
					(int) $service->min_stay,
					self::unit_label( (int) $service->min_stay )
				)
			);
		}
		if ( (int) $service->max_stay > 0 && $nights > (int) $service->max_stay ) {
			return new WP_Error(
				'wqbk_max_stay',
				sprintf(
					/* translators: 1: number, 2: unit e.g. nights */
					__( 'maximum is %1$d %2$s', 'webquick-bookings' ),
					(int) $service->max_stay,
					self::unit_label( (int) $service->max_stay )
				)
			);
		}
		return true;
	}

	/* ----------------------------------------------------------------- search */

	/**
	 * Step 2 of the booking flow: what is available for these dates?
	 *
	 * @return array { services: array, hints: string[] }
	 */
	public static function search( $check_in, $check_out, $guests ) {
		$nights = self::diff_days( $check_in, $check_out );
		$result = array(
			'services' => array(),
			'hints'    => array(),
		);

		foreach ( Wqbk_Services::get_all( 'active' ) as $service ) {
			if ( $guests > (int) $service->max_guests ) {
				$result['hints'][] = sprintf(
					/* translators: 1: item name, 2: number, 3: guest wording e.g. guests */
					__( '%1$s: up to %2$d %3$s', 'webquick-bookings' ),
					$service->name,
					(int) $service->max_guests,
					Wqbk_Settings::guest_label( (int) $service->max_guests )
				);
				continue;
			}

			$rule = self::check_stay_rules( $service, $nights );
			if ( is_wp_error( $rule ) ) {
				$result['hints'][] = $service->name . ': ' . $rule->get_error_message();
				continue;
			}

			$remaining = self::remaining_units( $service, $check_in, $check_out );
			if ( $remaining < 1 ) {
				continue;
			}

			$total = self::calculate_price( $service, $nights, $guests, $check_in, $check_out );

			if ( 'flat' === $service->price_type ) {
				$rate_label = __( 'Flat rate', 'webquick-bookings' );
			} else {
				$rate_label = Wqbk_Settings::money( $service->price ) . ' × ' . $nights . ' ' . self::unit_label( $nights );
			}

			$card = array(
				'id'              => (int) $service->id,
				'name'            => $service->name,
				'description'     => $service->description,
				'image'           => Wqbk_Services::image_url( $service ),
				'max_guests'      => (int) $service->max_guests,
				'remaining'       => $remaining,
				'total'           => $total,
				'total_formatted' => Wqbk_Settings::money( $total ),
				'rate_label'      => $rate_label,
			);

			/**
			 * Filter one item's card in the search results (for example to change the rate label when prices vary by season).
			 *
			 * @param array  $card     Card data sent to the booking widget.
			 * @param object $service  The item.
			 * @param int    $nights   Length of stay.
			 * @param int    $guests   Number of guests.
			 * @param string $check_in  Start date (Y-m-d).
			 * @param string $check_out End date (Y-m-d).
			 */
			$result['services'][] = apply_filters( 'wqbk_search_service', $card, $service, $nights, $guests, $check_in, $check_out );
		}

		return $result;
	}
}
