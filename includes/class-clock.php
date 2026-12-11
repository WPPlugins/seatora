<?php
/**
 * UTC time helpers. All Seatora datetimes are stored in UTC.
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Time helpers.
 */
final class Clock {

	/**
	 * Current UTC time as a MySQL datetime.
	 *
	 * @param int $offset Seconds to add (negative for the past).
	 * @return string
	 */
	public static function mysql( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + (int) $offset );
	}

	/**
	 * Convert a stored UTC MySQL datetime to a Unix timestamp.
	 *
	 * @param string|null $datetime Datetime string.
	 * @return int 0 when empty.
	 */
	public static function to_timestamp( $datetime ) {
		if ( empty( $datetime ) ) {
			return 0;
		}
		$ts = strtotime( $datetime . ' UTC' );
		return false === $ts ? 0 : $ts;
	}
}
