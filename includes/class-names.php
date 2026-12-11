<?php
/**
 * Guest names: first + last, kept next to the full name.
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Name helpers.
 */
final class Names {

	/**
	 * Clean one part (max 60 characters).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean( $value ) {
		return mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $value ) ) ), 0, 60 );
	}

	/**
	 * "First Last" (either part may be empty).
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return string Max 100 characters.
	 */
	public static function full( $first, $last ) {
		return mb_substr( trim( self::clean( $first ) . ' ' . self::clean( $last ) ), 0, 100 );
	}

	/**
	 * Split a full name: first word → first name, the rest → last name.
	 *
	 * @param string $name Full name.
	 * @return array{first: string, last: string}
	 */
	public static function split( $name ) {
		$name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
		$parts = '' === $name ? array( '' ) : explode( ' ', $name, 2 );
		return array(
			'first' => self::clean( $parts[0] ),
			'last'  => self::clean( isset( $parts[1] ) ? $parts[1] : '' ),
		);
	}

	/**
	 * First / last / full from input that has first_name + last_name, or only a name.
	 *
	 * @param array $data Input with first_name, last_name and/or name.
	 * @return array{first: string, last: string, full: string}
	 */
	public static function from_input( array $data ) {
		$first = isset( $data['first_name'] ) ? self::clean( $data['first_name'] ) : '';
		$last  = isset( $data['last_name'] ) ? self::clean( $data['last_name'] ) : '';
		if ( '' === $first && '' === $last && ! empty( $data['name'] ) ) {
			$split = self::split( $data['name'] );
			$first = $split['first'];
			$last  = $split['last'];
		}
		return array(
			'first' => $first,
			'last'  => $last,
			'full'  => self::full( $first, $last ),
		);
	}
}
