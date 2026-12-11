<?php
/**
 * Database schema (applied with dbDelta).
 *
 * Note dbDelta rules: two spaces after PRIMARY KEY, one column per line, KEY not INDEX.
 *
 * @package Seatora
 */

namespace Seatora\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Custom table definitions.
 */
final class Schema {

	/**
	 * Default location id. Every location-scoped row carries location_id so
	 * multi-branch support can be added later without a data migration.
	 */
	const DEFAULT_LOCATION = 1;

	/**
	 * Full table name for a Seatora table.
	 *
	 * @param string $name Short name, e.g. 'orders'.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'seatora_' . $name;
	}

	/**
	 * Tables of the PIN sign-in that was replaced by WordPress logins (dropped in DB 12).
	 */
	const LEGACY_TABLES = array( 'terminals', 'staff_sessions' );

	/**
	 * Short names of all tables, used by uninstall and tests.
	 *
	 * @return string[]
	 */
	public static function table_names() {
		return array( 'audit_log', 'areas', 'tables', 'orders', 'order_items', 'payments', 'reservations', 'customers', 'reservation_tables', 'order_tables' );
	}

	/**
	 * CREATE TABLE statements.
	 *
	 * @return string[]
	 */
	public static function get_sql() {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();

		$audit     = self::table( 'audit_log' );
		$areas     = self::table( 'areas' );
		$tables    = self::table( 'tables' );
		$orders    = self::table( 'orders' );
		$items     = self::table( 'order_items' );
		$payments  = self::table( 'payments' );
		$bookings  = self::table( 'reservations' );
		$customers = self::table( 'customers' );
		$res_tbls  = self::table( 'reservation_tables' );
		$ord_tbls  = self::table( 'order_tables' );

		return array(
			"CREATE TABLE {$audit} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  terminal_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL,
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details longtext,
  ip varchar(45) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY action (action),
  KEY object (object_type,object_id),
  KEY created_at (created_at)
) {$collate};",
			"CREATE TABLE {$areas} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  name varchar(100) NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY location_id (location_id)
) {$collate};",
			"CREATE TABLE {$tables} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  area_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(50) NOT NULL,
  seats smallint(5) unsigned NOT NULL DEFAULT 4,
  sort_order int(11) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  shape varchar(10) NOT NULL DEFAULT 'square',
  pos_x int(11) DEFAULT NULL,
  pos_y int(11) DEFAULT NULL,
  width smallint(5) unsigned NOT NULL DEFAULT 0,
  height smallint(5) unsigned NOT NULL DEFAULT 0,
  qr_token char(32) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY location_id (location_id),
  KEY area_id (area_id),
  UNIQUE KEY qr_token (qr_token)
) {$collate};",
			"CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  business_date date NOT NULL,
  order_number int(10) unsigned NOT NULL,
  type varchar(20) NOT NULL,
  source varchar(20) NOT NULL DEFAULT 'pos',
  table_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL,
  guests smallint(5) unsigned NOT NULL DEFAULT 0,
  customer_name varchar(100) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  discount_type varchar(10) NOT NULL DEFAULT '',
  discount_value decimal(14,4) NOT NULL DEFAULT 0,
  subtotal decimal(14,4) NOT NULL DEFAULT 0,
  discount_total decimal(14,4) NOT NULL DEFAULT 0,
  service_total decimal(14,4) NOT NULL DEFAULT 0,
  tax_total decimal(14,4) NOT NULL DEFAULT 0,
  total decimal(14,4) NOT NULL DEFAULT 0,
  paid_total decimal(14,4) NOT NULL DEFAULT 0,
  change_total decimal(14,4) NOT NULL DEFAULT 0,
  opened_by bigint(20) unsigned NOT NULL DEFAULT 0,
  terminal_id bigint(20) unsigned NOT NULL DEFAULT 0,
  billed_at datetime DEFAULT NULL,
  closed_at datetime DEFAULT NULL,
  cancelled_by bigint(20) unsigned NOT NULL DEFAULT 0,
  cancel_reason varchar(255) NOT NULL DEFAULT '',
  merged_into bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_number (location_id,business_date,order_number),
  KEY status (status),
  KEY table_id (table_id),
  KEY business_date (business_date),
  KEY customer_id (customer_id)
) {$collate};",
			"CREATE TABLE {$items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  menu_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(150) NOT NULL,
  variation_id varchar(20) NOT NULL DEFAULT '',
  variation_name varchar(100) NOT NULL DEFAULT '',
  addons longtext,
  unit_price decimal(14,4) NOT NULL DEFAULT 0,
  quantity int(10) unsigned NOT NULL DEFAULT 1,
  line_total decimal(14,4) NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL,
  source varchar(10) NOT NULL DEFAULT 'pos',
  guest_batch varchar(16) NOT NULL DEFAULT '',
  round smallint(5) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  sent_at datetime DEFAULT NULL,
  status_changed_at datetime DEFAULT NULL,
  voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
  void_reason varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY order_id (order_id),
  KEY status (status)
) {$collate};",
			"CREATE TABLE {$payments} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  method varchar(50) NOT NULL,
  amount decimal(14,4) NOT NULL DEFAULT 0,
  tendered decimal(14,4) NOT NULL DEFAULT 0,
  change_amount decimal(14,4) NOT NULL DEFAULT 0,
  reference varchar(100) NOT NULL DEFAULT '',
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  terminal_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY order_id (order_id)
) {$collate};",
			"CREATE TABLE {$bookings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  starts_at datetime NOT NULL,
  ends_at datetime NOT NULL,
  party_size smallint(5) unsigned NOT NULL DEFAULT 2,
  name varchar(100) NOT NULL,
  first_name varchar(60) NOT NULL DEFAULT '',
  last_name varchar(60) NOT NULL DEFAULT '',
  phone varchar(30) NOT NULL DEFAULT '',
  email varchar(100) NOT NULL DEFAULT '',
  note varchar(500) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL,
  table_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(10) NOT NULL DEFAULT 'online',
  manage_token char(32) NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY manage_token (manage_token),
  KEY starts_at (starts_at),
  KEY status (status),
  KEY table_id (table_id),
  KEY customer_id (customer_id)
) {$collate};",
			"CREATE TABLE {$customers} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL DEFAULT 1,
  phone varchar(30) NOT NULL,
  name varchar(100) NOT NULL DEFAULT '',
  first_name varchar(60) NOT NULL DEFAULT '',
  last_name varchar(60) NOT NULL DEFAULT '',
  email varchar(100) NOT NULL DEFAULT '',
  note varchar(500) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY phone (location_id,phone),
  KEY email (email)
) {$collate};",
			// A booking can hold several tables (big parties); reservations.table_id stays the main one.
			"CREATE TABLE {$res_tbls} (
  reservation_id bigint(20) unsigned NOT NULL,
  table_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (reservation_id,table_id),
  KEY table_id (table_id)
) {$collate};",
			// Extra tables joined to an order (orders.table_id is the main one); they are busy while it is open.
			"CREATE TABLE {$ord_tbls} (
  order_id bigint(20) unsigned NOT NULL,
  table_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (order_id,table_id),
  KEY table_id (table_id)
) {$collate};",
		);
	}
}
