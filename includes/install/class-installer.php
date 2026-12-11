<?php
/**
 * Activation, upgrades and DB migrations.
 *
 * @package Seatora
 */

namespace Seatora\Install;

use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	/**
	 * Bump whenever Schema, roles or default options change.
	 */
	const DB_VERSION = '13';

	const VERSION_OPTION = 'seatora_db_version';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Run install when the stored DB version differs (plugin updated via FTP etc.).
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create/upgrade tables, roles and default options. Safe to run repeatedly.
	 */
	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( Schema::get_sql() );

		Roles::install();
		self::split_names();
		self::link_booking_tables();
		self::drop_legacy_tables();
		self::move_menu_descriptions();

		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}

		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * DB 13: menu item descriptions moved from the excerpt to the classic editor (post_content).
	 * Only items without content; the excerpt is emptied so nothing is shown twice.
	 */
	public static function move_menu_descriptions() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = %s AND post_content = '' AND post_excerpt <> ''", $wpdb->posts, \Seatora\Menu\Menu_Item::POST_TYPE ) );
		if ( ! $ids ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET post_content = post_excerpt, post_excerpt = '' WHERE post_type = %s AND post_content = '' AND post_excerpt <> ''", $wpdb->posts, \Seatora\Menu\Menu_Item::POST_TYPE ) );
		foreach ( $ids as $id ) {
			clean_post_cache( (int) $id );
		}
	}

	/**
	 * DB 12: drop the tables of the old PIN sign-in (terminals, staff sessions).
	 */
	public static function drop_legacy_tables() {
		global $wpdb;
		foreach ( Schema::LEGACY_TABLES as $name ) {
			$table = Schema::table( $name );
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	/**
	 * Fill first_name / last_name from the full name where both are empty (DB 9):
	 * first word → first name, the rest → last name.
	 */
	private static function split_names() {
		global $wpdb;
		foreach ( array( 'reservations', 'customers' ) as $table ) {
			$t = Schema::table( $table );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i WHERE first_name = %s AND last_name = %s AND name <> %s', $t, '', '', '' ) );
			foreach ( $rows as $row ) {
				$parts = \Seatora\Names::split( $row->name );
				$wpdb->update(
					$t,
					array(
						'first_name' => $parts['first'],
						'last_name'  => $parts['last'],
					),
					array( 'id' => (int) $row->id )
				);
			}
			// phpcs:enable
		}
	}

	/**
	 * DB 10: bookings keep their tables in reservation_tables; copy the old single table_id.
	 */
	private static function link_booking_tables() {
		global $wpdb;
		$r = Schema::table( 'reservations' );
		$l = Schema::table( 'reservation_tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (reservation_id, table_id) SELECT id, table_id FROM %i WHERE table_id > %d', $l, $r, 0 ) );
	}
}
