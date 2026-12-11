<?php
/**
 * Audit log of security- and money-relevant actions.
 *
 * @package Seatora
 */

namespace Seatora;

use Seatora\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Audit log writer.
 */
final class Audit_Log {

	/**
	 * Record an action.
	 *
	 * @param string $action Action key, e.g. 'staff_login'.
	 * @param array  $args   Optional: user_id, terminal_id, object_type, object_id, details (array).
	 * @return int Inserted row id (0 on failure).
	 */
	public static function add( $action, array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'user_id'     => get_current_user_id(),
				'terminal_id' => 0,
				'object_type' => '',
				'object_id'   => 0,
				'details'     => array(),
			)
		);

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = '';
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::table( 'audit_log' ),
			array(
				'location_id' => Schema::DEFAULT_LOCATION,
				'user_id'     => (int) $args['user_id'],
				'terminal_id' => (int) $args['terminal_id'],
				'action'      => substr( sanitize_key( $action ), 0, 64 ),
				'object_type' => substr( sanitize_key( $args['object_type'] ), 0, 32 ),
				'object_id'   => (int) $args['object_id'],
				'details'     => $args['details'] ? wp_json_encode( $args['details'] ) : null,
				'ip'          => $ip,
				'created_at'  => Clock::mysql(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Entries about one object, oldest first (details decoded).
	 *
	 * @param string $object_type e.g. "order".
	 * @param int    $object_id   Id.
	 * @param int    $limit       Max rows.
	 * @return object[] Rows with action, user_id, details (array), created_at.
	 */
	public static function for_object( $object_type, $object_id, $limit = 100 ) {
		global $wpdb;
		$t = Schema::table( 'audit_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT action, user_id, details, created_at FROM %i WHERE object_type = %s AND object_id = %d ORDER BY id ASC LIMIT %d', $t, sanitize_key( $object_type ), (int) $object_id, (int) $limit ) );
		foreach ( $rows as $row ) {
			$decoded      = json_decode( (string) $row->details, true );
			$row->details = is_array( $decoded ) ? $decoded : array();
		}
		return $rows;
	}
}
