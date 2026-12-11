<?php
/**
 * Order totals: subtotal → discount → service charge → tax.
 *
 * Service charge is a % of the discounted subtotal. Tax applies to
 * (discounted subtotal + service charge). With inclusive tax the tax is the
 * part of that amount that is tax; with exclusive tax it is added on top.
 *
 * @package Seatora
 */

namespace Seatora\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Pure totals calculator.
 */
final class Totals {

	/**
	 * Calculate totals.
	 *
	 * @param float[] $line_totals    Line totals of non-void items.
	 * @param string  $discount_type  '', 'percent' or 'amount'.
	 * @param float   $discount_value Discount value.
	 * @param array   $settings       decimals, tax_rate, tax_inclusive, service_charge_rate.
	 * @return array{subtotal:float,discount:float,service:float,tax:float,total:float}
	 */
	public static function calculate( array $line_totals, $discount_type, $discount_value, array $settings ) {
		$d        = (int) $settings['decimals'];
		$subtotal = round( array_sum( array_map( 'floatval', $line_totals ) ), $d );

		$discount = 0.0;
		$value    = max( 0.0, (float) $discount_value );
		if ( 'percent' === $discount_type ) {
			$discount = round( $subtotal * min( 100.0, $value ) / 100, $d );
		} elseif ( 'amount' === $discount_type ) {
			$discount = round( min( $subtotal, $value ), $d );
		}

		$after   = $subtotal - $discount;
		$service = round( $after * (float) $settings['service_charge_rate'] / 100, $d );
		$base    = $after + $service;
		$rate    = (float) $settings['tax_rate'];

		if ( $rate <= 0 ) {
			$tax   = 0.0;
			$total = $base;
		} elseif ( ! empty( $settings['tax_inclusive'] ) ) {
			$tax   = round( $base * $rate / ( 100 + $rate ), $d );
			$total = $base;
		} else {
			$tax   = round( $base * $rate / 100, $d );
			$total = $base + $tax;
		}

		return array(
			'subtotal' => $subtotal,
			'discount' => $discount,
			'service'  => $service,
			'tax'      => $tax,
			'total'    => round( $total, $d ),
		);
	}
}
