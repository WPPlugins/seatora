<?php
/**
 * Money helpers. Amounts are stored as decimal strings with a dot separator.
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Money formatting and normalisation.
 */
final class Money {

	/** Largest accepted price. */
	const MAX = 9999999;

	/**
	 * Decimal places from settings.
	 *
	 * @return int
	 */
	public static function decimals() {
		return (int) Settings::get( 'decimals' );
	}

	/**
	 * Normalise user input to a stored decimal string (never negative).
	 *
	 * @param mixed $value Raw value, e.g. "250", "12.5".
	 * @return string e.g. "250.00".
	 */
	public static function normalize( $value ) {
		$value = is_string( $value ) ? trim( $value ) : $value;
		$float = is_numeric( $value ) ? (float) $value : 0.0;
		$float = min( self::MAX, max( 0.0, $float ) );
		return number_format( $float, self::decimals(), '.', '' );
	}

	/**
	 * Format an amount for display using the currency settings.
	 *
	 * @param mixed $amount Amount.
	 * @return string Plain text (escape on output).
	 */
	public static function format( $amount ) {
		$s        = Settings::all();
		$amount   = (float) $amount;
		$number   = number_format( abs( $amount ), (int) $s['decimals'], $s['decimal_separator'], $s['thousand_separator'] );
		$symbol   = $s['currency_symbol'];
		$patterns = array(
			'left'        => '%1$s%2$s',
			'right'       => '%2$s%1$s',
			'left_space'  => '%1$s %2$s',
			'right_space' => '%2$s %1$s',
		);
		$pattern  = isset( $patterns[ $s['currency_position'] ] ) ? $patterns[ $s['currency_position'] ] : $patterns['left'];

		return ( $amount < 0 ? '-' : '' ) . sprintf( $pattern, $symbol, $number );
	}
}
