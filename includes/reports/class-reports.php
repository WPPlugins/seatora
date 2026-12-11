<?php
/**
 * Free reports: sales for a period, payment methods, daily totals,
 * cancellations and voids.
 *
 * Periods use the order's business date (the local date it was opened).
 * Sales count paid orders only.
 *
 * @package Seatora
 */

namespace Seatora\Reports;

use Seatora\Install\Schema;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

/**
 * Report queries.
 */
final class Reports {

	/**
	 * Named periods => [from, to] local dates.
	 *
	 * @param string $period today|yesterday|week|month|last_month.
	 * @return array{0:string,1:string}
	 */
	public static function period( $period ) {
		$now = Reservations::now();
		switch ( $period ) {
			case 'yesterday':
				$d = $now->modify( '-1 day' )->format( 'Y-m-d' );
				return array( $d, $d );
			case 'week':
				// Week starts on the site's "Week Starts On" setting.
				$start = (int) get_option( 'start_of_week', 6 );
				$back  = ( (int) $now->format( 'w' ) - $start + 7 ) % 7;
				return array( $now->modify( '-' . $back . ' days' )->format( 'Y-m-d' ), $now->format( 'Y-m-d' ) );
			case 'last7':
				return array( $now->modify( '-6 days' )->format( 'Y-m-d' ), $now->format( 'Y-m-d' ) );
			case 'month':
				return array( $now->format( 'Y-m-01' ), $now->format( 'Y-m-d' ) );
			case 'last_month':
				$first = $now->modify( 'first day of last month' );
				return array( $first->format( 'Y-m-01' ), $first->format( 'Y-m-t' ) );
			default:
				$d = $now->format( 'Y-m-d' );
				return array( $d, $d );
		}
	}

	/**
	 * Sales summary for a date range (inclusive).
	 *
	 * @param string $from Local Y-m-d.
	 * @param string $to   Local Y-m-d.
	 * @return array
	 */
	public static function summary( $from, $to ) {
		global $wpdb;
		$o = Schema::table( 'orders' );
		$p = Schema::table( 'payments' );
		$i = Schema::table( 'order_items' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sales = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS total, COALESCE(SUM(subtotal),0) AS subtotal,
				COALESCE(SUM(discount_total),0) AS discounts, COALESCE(SUM(service_total),0) AS service,
				COALESCE(SUM(tax_total),0) AS tax, COALESCE(SUM(guests),0) AS guests,
				SUM(type = 'dine_in') AS dine_in, SUM(type = 'takeaway') AS takeaway
				FROM %i WHERE location_id = %d AND status = 'paid' AND business_date BETWEEN %s AND %s",
				$o,
				Schema::DEFAULT_LOCATION,
				$from,
				$to
			)
		);

		$methods = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.method, COUNT(*) AS payments, SUM(p.amount) AS amount
				FROM %i p JOIN %i o ON o.id = p.order_id
				WHERE o.location_id = %d AND o.status = 'paid' AND o.business_date BETWEEN %s AND %s
				GROUP BY p.method ORDER BY amount DESC",
				$p,
				$o,
				Schema::DEFAULT_LOCATION,
				$from,
				$to
			)
		);

		$daily = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT business_date AS day, COUNT(*) AS orders, SUM(total) AS total
				FROM %i WHERE location_id = %d AND status = 'paid' AND business_date BETWEEN %s AND %s
				GROUP BY business_date ORDER BY business_date",
				$o,
				Schema::DEFAULT_LOCATION,
				$from,
				$to
			)
		);

		$cancelled = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE location_id = %d AND status = 'cancelled' AND business_date BETWEEN %s AND %s",
				$o,
				Schema::DEFAULT_LOCATION,
				$from,
				$to
			)
		);

		$voids = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS line_count, COALESCE(SUM(i.line_total),0) AS amount
				FROM %i i JOIN %i o ON o.id = i.order_id
				WHERE o.location_id = %d AND i.status = 'void' AND o.business_date BETWEEN %s AND %s",
				$i,
				$o,
				Schema::DEFAULT_LOCATION,
				$from,
				$to
			)
		);

		$open = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS total FROM %i WHERE location_id = %d AND status IN ('open','billed')",
				$o,
				Schema::DEFAULT_LOCATION
			)
		);
		// phpcs:enable

		$orders = (int) $sales->orders;
		return array(
			'from'      => $from,
			'to'        => $to,
			'orders'    => $orders,
			'total'     => (float) $sales->total,
			'subtotal'  => (float) $sales->subtotal,
			'discounts' => (float) $sales->discounts,
			'service'   => (float) $sales->service,
			'tax'       => (float) $sales->tax,
			'guests'    => (int) $sales->guests,
			'average'   => $orders ? round( (float) $sales->total / $orders, 2 ) : 0.0,
			'dine_in'   => (int) $sales->dine_in,
			'takeaway'  => (int) $sales->takeaway,
			'methods'   => array_map(
				function ( $m ) {
					return array(
						'method'   => $m->method,
						'payments' => (int) $m->payments,
						'amount'   => (float) $m->amount,
					);
				},
				$methods
			),
			'daily'     => array_map(
				function ( $d ) {
					return array(
						'day'    => $d->day,
						'orders' => (int) $d->orders,
						'total'  => (float) $d->total,
					);
				},
				$daily
			),
			'cancelled' => $cancelled,
			'voids'     => array(
				'lines'  => (int) $voids->line_count,
				'amount' => (float) $voids->amount,
			),
			'open'      => array(
				'orders' => (int) $open->orders,
				'total'  => (float) $open->total,
			),
		);
	}
}
