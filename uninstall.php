<?php
/**
 * Runs when the plugin is deleted. Data is only removed if "Delete all bookings and settings"
 * was ticked under Bookings > Settings.
 *
 * @package WebQuickBookings
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wqbk_settings = get_option( 'wqbk_settings', array() );
if ( empty( $wqbk_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'wqbk_services', 'wqbk_bookings', 'wqbk_blocks' ) as $wqbk_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $wqbk_table ) );
}
foreach ( array( 'wqbk_settings', 'wqbk_custom_fields', 'wqbk_db_version', 'wqbk_gateway_bank_transfer', 'wqbk_gateway_pay_later' ) as $wqbk_option ) {
	delete_option( $wqbk_option );
}

// Customer portal data. The customer accounts themselves (WordPress users) are never deleted.
$wqbk_uploads = wp_upload_dir();
foreach ( get_users(
	array(
		'meta_key' => 'wqbk_avatar',
		'fields'   => 'ID',
	)
) as $wqbk_user_id ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off cleanup.
	$wqbk_rel = get_user_meta( $wqbk_user_id, 'wqbk_avatar', true );
	if ( is_string( $wqbk_rel ) && preg_match( '#^wqbk-avatars/[a-z0-9-]+\.jpg$#', $wqbk_rel ) ) {
		wp_delete_file( trailingslashit( $wqbk_uploads['basedir'] ) . $wqbk_rel );
	}
}
foreach ( array( 'wqbk_phone', 'wqbk_avatar', 'wqbk_email_verified', 'wqbk_verify' ) as $wqbk_meta_key ) {
	delete_metadata( 'user', 0, $wqbk_meta_key, '', true );
}

wp_clear_scheduled_hook( 'wqbk_expire_holds' );

// Remove the "Booking customer" role. Anyone still holding it becomes a Subscriber so their account keeps working.
foreach ( get_users( array( 'role' => 'wqbk_customer' ) ) as $wqbk_user ) {
	$wqbk_user->set_role( 'subscriber' );
}
remove_role( 'wqbk_customer' );
