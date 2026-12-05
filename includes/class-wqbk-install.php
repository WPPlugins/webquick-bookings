<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates database tables and schedules background jobs.
 */
class Wqbk_Install {

	public static function activate() {
		self::create_tables();
		Wqbk_Portal::ensure_role();
		if ( ! wp_next_scheduled( 'wqbk_expire_holds' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'wqbk_expire_holds' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wqbk_expire_holds' );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'wqbk_db_version' ) !== WQBK_DB_VERSION ) {
			self::create_tables();
		}
		if ( ! wp_next_scheduled( 'wqbk_expire_holds' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'wqbk_expire_holds' );
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		$sql = array();

		$sql[] = "CREATE TABLE {$p}wqbk_services (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  description text NULL,
  image_id bigint(20) unsigned NOT NULL DEFAULT 0,
  units int(11) NOT NULL DEFAULT 1,
  max_guests int(11) NOT NULL DEFAULT 2,
  price decimal(12,2) NOT NULL DEFAULT 0.00,
  price_type varchar(20) NOT NULL DEFAULT 'per_unit',
  min_stay int(11) NOT NULL DEFAULT 1,
  max_stay int(11) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqbk_bookings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reference varchar(20) NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  check_in date NOT NULL,
  check_out date NOT NULL,
  nights int(11) NOT NULL DEFAULT 1,
  guests int(11) NOT NULL DEFAULT 1,
  units int(11) NOT NULL DEFAULT 1,
  customer_name varchar(190) NOT NULL DEFAULT '',
  customer_email varchar(190) NOT NULL DEFAULT '',
  customer_phone varchar(60) NOT NULL DEFAULT '',
  total decimal(12,2) NOT NULL DEFAULT 0.00,
  currency varchar(10) NOT NULL DEFAULT 'ZAR',
  status varchar(20) NOT NULL DEFAULT 'pending',
  payment_method varchar(40) NOT NULL DEFAULT '',
  payment_status varchar(20) NOT NULL DEFAULT 'unpaid',
  transaction_id varchar(190) NOT NULL DEFAULT '',
  custom_data longtext NULL,
  gateway_data longtext NULL,
  notes text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reference (reference),
  KEY service_dates (service_id,check_in,check_out),
  KEY status (status)
) $charset;";

		$sql[] = "CREATE TABLE {$p}wqbk_blocks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  service_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start_date date NOT NULL,
  end_date date NOT NULL,
  reason varchar(190) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY service_id (service_id)
) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'wqbk_db_version', WQBK_DB_VERSION );
	}
}
