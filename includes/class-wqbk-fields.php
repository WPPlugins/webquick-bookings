<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-defined custom fields shown on the "details" step.
 *
 * Each field: key, label, type, required, placeholder, options (one per line, for dropdowns).
 * Answers are stored on the booking as [ key, label, value ] so renaming or deleting a
 * field later never changes what was collected.
 */
class Wqbk_Fields {

	const OPTION = 'wqbk_custom_fields';

	public static function types() {
		return array(
			'text'     => __( 'Single line text', 'webquick-bookings' ),
			'textarea' => __( 'Multi-line text', 'webquick-bookings' ),
			'email'    => __( 'Email', 'webquick-bookings' ),
			'tel'      => __( 'Phone', 'webquick-bookings' ),
			'number'   => __( 'Number', 'webquick-bookings' ),
			'date'     => __( 'Date', 'webquick-bookings' ),
			'select'   => __( 'Dropdown', 'webquick-bookings' ),
			'checkbox' => __( 'Checkbox', 'webquick-bookings' ),
		);
	}

	public static function get_all() {
		$fields = get_option( self::OPTION, array() );
		return is_array( $fields ) ? array_values( $fields ) : array();
	}

	public static function save( $raw ) {
		update_option( self::OPTION, self::sanitize_list( $raw ) );
	}

	public static function sanitize_list( $raw ) {
		$out  = array();
		$used = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}

		foreach ( $raw as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$label = sanitize_text_field( isset( $field['label'] ) ? $field['label'] : '' );
			if ( '' === $label ) {
				continue;
			}

			$type = isset( $field['type'], self::types()[ $field['type'] ] ) ? $field['type'] : 'text';

			$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			if ( '' === $key ) {
				$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
			}
			if ( '' === $key ) {
				$key = 'field';
			}
			$base = $key;
			$i    = 2;
			while ( isset( $used[ $key ] ) ) {
				$key = $base . '_' . $i;
				++$i;
			}
			$used[ $key ] = true;

			$out[] = array(
				'key'         => $key,
				'label'       => $label,
				'type'        => $type,
				'required'    => ! empty( $field['required'] ) ? 1 : 0,
				'placeholder' => sanitize_text_field( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ),
				'options'     => sanitize_textarea_field( isset( $field['options'] ) ? $field['options'] : '' ),
			);
		}

		return $out;
	}

	public static function option_list( $field ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $field['options'] );
		$lines = array_map( 'trim', $lines );
		return array_values( array_filter( $lines, 'strlen' ) );
	}

	/** Field definitions for the front-end app. */
	public static function public_config() {
		$out = array();
		foreach ( self::get_all() as $field ) {
			$out[] = array(
				'key'         => $field['key'],
				'label'       => $field['label'],
				'type'        => $field['type'],
				'required'    => (bool) $field['required'],
				'placeholder' => $field['placeholder'],
				'options'     => 'select' === $field['type'] ? self::option_list( $field ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Validate posted answers.
	 *
	 * @param mixed $posted key => value map.
	 * @return array { rows: array, errors: string[] }
	 */
	public static function validate( $posted ) {
		$rows   = array();
		$errors = array();
		$posted = is_array( $posted ) ? $posted : array();

		foreach ( self::get_all() as $field ) {
			$raw   = isset( $posted[ $field['key'] ] ) ? $posted[ $field['key'] ] : '';
			$raw   = is_scalar( $raw ) ? (string) $raw : '';
			$label = $field['label'];

			if ( 'checkbox' === $field['type'] ) {
				$checked = in_array( strtolower( $raw ), array( '1', 'yes', 'true', 'on' ), true );
				if ( $field['required'] && ! $checked ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s must be ticked.', 'webquick-bookings' ), $label );
				}
				$rows[] = array(
					'key'   => $field['key'],
					'label' => $label,
					'value' => $checked ? __( 'Yes', 'webquick-bookings' ) : __( 'No', 'webquick-bookings' ),
				);
				continue;
			}

			$value = 'textarea' === $field['type'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
			$max   = 'textarea' === $field['type'] ? 2000 : 500;
			$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );

			if ( '' === trim( $value ) ) {
				if ( $field['required'] ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s is required.', 'webquick-bookings' ), $label );
				}
			} else {
				$valid = true;
				switch ( $field['type'] ) {
					case 'email':
						$valid = (bool) is_email( $value );
						break;
					case 'number':
						$valid = is_numeric( $value );
						break;
					case 'date':
						$valid = Wqbk_Availability::is_ymd( $value );
						break;
					case 'tel':
						$valid = (bool) preg_match( '/^[0-9+()\-\s.]{5,25}$/', $value );
						break;
					case 'select':
						$valid = in_array( $value, self::option_list( $field ), true );
						break;
				}
				if ( ! $valid ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s is not valid.', 'webquick-bookings' ), $label );
				}
			}

			$rows[] = array(
				'key'   => $field['key'],
				'label' => $label,
				'value' => $value,
			);
		}

		return array(
			'rows'   => $rows,
			'errors' => $errors,
		);
	}

	/** Plain-text block for emails. */
	public static function rows_to_text( array $rows ) {
		$lines = array();
		foreach ( $rows as $row ) {
			if ( '' !== trim( (string) $row['value'] ) ) {
				$lines[] = $row['label'] . ': ' . $row['value'];
			}
		}
		return $lines ? implode( "\n", $lines ) . "\n" : '';
	}
}
