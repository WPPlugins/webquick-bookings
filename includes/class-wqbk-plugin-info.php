<?php
/**
 * "View details" on the Plugins screen.
 *
 * Once the plugin is listed on WordPress.org, WordPress shows the directory's own details
 * (built from readme.txt) and this class steps aside. Until then, and on sites that cannot
 * reach WordPress.org, it serves the same information from the bundled readme.txt, including
 * the full changelog, so "View details" always works.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wqbk_Plugin_Info {

	const SLUG = 'webquick-bookings';
	const NAME = 'WebQuick Bookings';

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_filter( 'plugins_api_result', array( __CLASS__, 'api_result' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue( $hook ) {
		if ( 'plugins.php' === $hook ) {
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
	}

	/** Add "View details" when WordPress has not already added its own link. */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( WQBK_FILE ) !== $file ) {
			return $meta;
		}
		$has_details = false;
		foreach ( (array) $meta as $item ) {
			if ( false !== strpos( (string) $item, 'plugin-information' ) ) {
				$has_details = true;
			}
		}

		if ( ! $has_details ) {
			$url = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::SLUG . '&TB_iframe=true&width=600&height=550' );

			$meta[] = sprintf(
				'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s" data-title="%3$s">%4$s</a>',
				esc_url( $url ),
				/* translators: %s: plugin name */
				esc_attr( sprintf( __( 'More information about %s', 'webquick-bookings' ), self::NAME ) ),
				esc_attr( self::NAME ),
				esc_html__( 'View details', 'webquick-bookings' )
			);
		}

		if ( ! ( function_exists( 'wqbk_pro_active' ) && wqbk_pro_active() ) ) {
			$meta[] = sprintf(
				'<a href="%1$s" class="wqbk-go-pro" target="_blank" rel="noopener" style="font-weight:600;color:#d4540f">%2$s</a>',
				esc_url( 'https://webquick.co.za/webquick-bookings/' ),
				esc_html__( 'Go Pro', 'webquick-bookings' )
			);
		}
		return $meta;
	}

	/**
	 * Supply details only when WordPress.org returned nothing for this plugin.
	 *
	 * @param object|WP_Error $result Result from the WordPress.org API.
	 * @param string          $action API action.
	 * @param object          $args   Request arguments.
	 */
	public static function api_result( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		return self::local_data();
	}

	private static function local_data() {
		$readme   = self::parse_readme();
		$headers  = $readme['headers'];
		$sections = array();

		$map = array(
			'description'  => 'description',
			'installation' => 'installation',
			'frequently asked questions' => 'faq',
			'external services' => 'external_services',
			'developer notes'   => 'developer_notes',
			'changelog'    => 'changelog',
		);
		foreach ( $map as $readme_key => $section_key ) {
			if ( ! empty( $readme['sections'][ $readme_key ] ) ) {
				$sections[ $section_key ] = wp_kses_post( self::markup( $readme['sections'][ $readme_key ] ) );
			}
		}

		return (object) array(
			'name'              => self::NAME,
			'slug'              => self::SLUG,
			'version'           => WQBK_VERSION,
			'author'            => '<a href="https://rankify.co.za/">Rankify SA</a>',
			'author_profile'    => 'https://rankify.co.za/',
			'homepage'          => 'https://webquick.co.za/',
			'requires'          => isset( $headers['requires at least'] ) ? $headers['requires at least'] : '6.2',
			'tested'            => isset( $headers['tested up to'] ) ? $headers['tested up to'] : '',
			'requires_php'      => isset( $headers['requires php'] ) ? $headers['requires php'] : '7.4',
			'last_updated'      => gmdate( 'Y-m-d H:i:s', (int) filemtime( WQBK_FILE ) ),
			'short_description' => $readme['short'],
			'sections'          => $sections,
			'banners'           => array(
				'low' => WQBK_URL . 'assets/img/banner-772x250.png',
			),
			'icons'             => array(
				'1x'  => WQBK_URL . 'assets/img/icon-128x128.png',
				'svg' => WQBK_URL . 'assets/img/icon.svg',
			),
		);
	}

	/**
	 * Read the bundled readme.txt into headers, short description and sections.
	 *
	 * @return array { headers: array, short: string, sections: array }
	 */
	private static function parse_readme() {
		$out  = array(
			'headers'  => array(),
			'short'    => '',
			'sections' => array(),
		);
		$file = WQBK_DIR . 'readme.txt';
		if ( ! is_readable( $file ) ) {
			return $out;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads this plugin's own bundled file.
		$raw = file_get_contents( $file );
		if ( false === $raw ) {
			return $out;
		}
		$raw   = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$parts = preg_split( '/^==\s*(.+?)\s*==\s*$/m', $raw, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $out;
		}

		$known = array( 'contributors', 'donate link', 'tags', 'requires at least', 'tested up to', 'requires php', 'stable tag', 'license', 'license uri' );
		$count = count( $parts );

		for ( $i = 1; $i < $count; $i += 2 ) {
			$name = trim( $parts[ $i ] );
			$body = isset( $parts[ $i + 1 ] ) ? trim( $parts[ $i + 1 ], "\n" ) : '';

			if ( 0 === strpos( $name, '=' ) ) { // The "=== Plugin Name ===" block: headers, then the short description.
				$short = array();
				foreach ( explode( "\n", $body ) as $line ) {
					if ( empty( $short ) && preg_match( '/^([A-Za-z ]+):\s*(.+)$/', $line, $m ) && in_array( strtolower( trim( $m[1] ) ), $known, true ) ) {
						$out['headers'][ strtolower( trim( $m[1] ) ) ] = trim( $m[2] );
					} elseif ( '' !== trim( $line ) ) {
						$short[] = trim( $line );
					}
				}
				$out['short'] = implode( ' ', $short );
				continue;
			}

			$out['sections'][ strtolower( $name ) ] = $body;
		}

		return $out;
	}

	/** Convert the small readme.txt syntax we use (headings, lists, bold, code, links) to HTML. */
	private static function markup( $text ) {
		$html = '';
		$para = array();
		$list = '';

		foreach ( explode( "\n", (string) $text ) as $line ) {
			$line = rtrim( $line );

			if ( '' === trim( $line ) ) {
				$html .= self::flush_paragraph( $para );
				$html .= self::close_list( $list );
				continue;
			}

			if ( preg_match( '/^=\s*(.+?)\s*=$/', $line, $m ) ) {
				$html .= self::flush_paragraph( $para ) . self::close_list( $list );
				$html .= '<h4>' . self::inline( $m[1] ) . '</h4>';
				continue;
			}

			if ( preg_match( '/^\*\s+(.*)$/', $line, $m ) || preg_match( '/^\d+\.\s+(.*)$/', $line, $m ) ) {
				$tag   = ( '*' === $line[0] ) ? 'ul' : 'ol';
				$html .= self::flush_paragraph( $para );
				if ( $list !== $tag ) {
					$html .= self::close_list( $list ) . '<' . $tag . '>';
					$list  = $tag;
				}
				$html .= '<li>' . self::inline( $m[1] ) . '</li>';
				continue;
			}

			$html   .= self::close_list( $list );
			$para[] = self::inline( $line );
		}

		return $html . self::flush_paragraph( $para ) . self::close_list( $list );
	}

	private static function flush_paragraph( array &$para ) {
		if ( ! $para ) {
			return '';
		}
		$html = '<p>' . implode( '<br>', $para ) . '</p>';
		$para = array();
		return $html;
	}

	private static function close_list( &$list ) {
		if ( '' === $list ) {
			return '';
		}
		$html = '</' . $list . '>';
		$list = '';
		return $html;
	}

	private static function inline( $text ) {
		$text = esc_html( $text );
		$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		return make_clickable( $text );
	}
}
