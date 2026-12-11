<?php
/**
 * Uninstall: removes data only when the "Remove all data on uninstall" setting is on.
 *
 * @package Seatora
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$seatora_settings = get_option( 'seatora_settings', array() );
if ( empty( $seatora_settings['remove_data_on_uninstall'] ) ) {
	return;
}

defined( 'SEATORA_PATH' ) || define( 'SEATORA_PATH', plugin_dir_path( __FILE__ ) );
require_once SEATORA_PATH . 'includes/class-autoloader.php';
\Seatora\Autoloader::register();

global $wpdb;
foreach ( array_merge( \Seatora\Install\Schema::table_names(), \Seatora\Install\Schema::LEGACY_TABLES ) as $seatora_table ) {
	$seatora_table = \Seatora\Install\Schema::table( $seatora_table );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $seatora_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

// Menu items (with their meta and photos' links) and menu categories.
\Seatora\Menu\Menu_Post_Type::register();
$seatora_items = get_posts(
	array(
		'post_type'   => \Seatora\Menu\Menu_Item::POST_TYPE,
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $seatora_items as $seatora_item ) {
	wp_delete_post( $seatora_item, true );
}
$seatora_terms = get_terms(
	array(
		'taxonomy'   => \Seatora\Menu\Menu_Item::TAXONOMY,
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);
if ( ! is_wp_error( $seatora_terms ) ) {
	foreach ( $seatora_terms as $seatora_term ) {
		wp_delete_term( $seatora_term, \Seatora\Menu\Menu_Item::TAXONOMY );
	}
}

\Seatora\Roles::uninstall();
// PIN hashes from Seatora versions before staff used their WordPress login.
delete_metadata( 'user', 0, 'seatora_pin_hash', '', true );
delete_metadata( 'user', 0, 'seatora_fullscreen', '', true );
delete_metadata( 'user', 0, 'seatora_orders_per_page', '', true );
delete_metadata( 'user', 0, 'seatora_customers_per_page', '', true );
// WordPress's cache of the menu category tree.
delete_option( \Seatora\Menu\Menu_Item::TAXONOMY . '_children' );
delete_option( 'seatora_settings' );
delete_option( \Seatora\Install\Installer::VERSION_OPTION );
