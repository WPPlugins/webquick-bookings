<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of payment gateways. Add-ons register theirs with the
 * 'wqbk_payment_gateways' filter (an array of class names).
 */
class Wqbk_Payments {

	private static $gateways = null;

	/** @return Wqbk_Gateway[] keyed by gateway id. */
	public static function all() {
		if ( null === self::$gateways ) {
			$classes = apply_filters( 'wqbk_payment_gateways', array( 'Wqbk_Gateway_Bank', 'Wqbk_Gateway_Later' ) );
			$list    = array();
			foreach ( (array) $classes as $class ) {
				if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, 'Wqbk_Gateway' ) ) {
					$gateway = new $class();
					if ( '' !== $gateway->id ) {
						$list[ $gateway->id ] = $gateway;
					}
				}
			}
			self::$gateways = $list;
		}
		return self::$gateways;
	}

	/** @return Wqbk_Gateway|null */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Gateways the customer can currently choose from. */
	public static function available() {
		return array_filter(
			self::all(),
			function ( $gateway ) {
				return $gateway->is_available();
			}
		);
	}
}
