<?php
/**
 * Admin: sales reports (free).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Money;
use Seatora\Reports\Reports;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

/**
 * Reports page and the dashboard summary.
 */
final class Reports_Page {

	const SLUG = 'seatora-reports';

	/**
	 * Period choices.
	 *
	 * @return array<string,string>
	 */
	private static function periods() {
		return array(
			'today'      => __( 'Today', 'seatora' ),
			'yesterday'  => __( 'Yesterday', 'seatora' ),
			'week'       => __( 'This week', 'seatora' ),
			'month'      => __( 'This month', 'seatora' ),
			'last_month' => __( 'Last month', 'seatora' ),
		);
	}

	/**
	 * KPI cards (also used on the dashboard).
	 *
	 * @param array $r Summary.
	 */
	public static function render_tiles( array $r ) {
		$cards = array(
			array( __( 'Sales', 'seatora' ), Money::format( $r['total'] ), 'money-alt', 'blue' ),
			array( __( 'Paid orders', 'seatora' ), number_format_i18n( $r['orders'] ), 'yes-alt', 'pink' ),
			array( __( 'Average bill', 'seatora' ), Money::format( $r['average'] ), 'chart-bar', 'orange' ),
			array( __( 'Guests', 'seatora' ), number_format_i18n( $r['guests'] ), 'groups', 'purple' ),
		);
		Admin_Ui::stat_cards( $cards );
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$period = isset( $_GET['period'] ) ? sanitize_key( $_GET['period'] ) : 'today';
		$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable
		if ( 'custom' === $period && Reservations::local( $from ) && Reservations::local( $to ) ) {
			if ( $from > $to ) {
				list( $from, $to ) = array( $to, $from );
			}
		} else {
			$period            = array_key_exists( $period, self::periods() ) ? $period : 'today';
			list( $from, $to ) = Reports::period( $period );
		}
		$r   = Reports::summary( $from, $to );
		$fmt = get_option( 'date_format' );
		?>
		<div class="wrap seatora-wide seatora-reports">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Reports', 'seatora' ); ?></h1>
					<p class="seatora-dash__date">
						<?php
						echo esc_html(
							$from === $to
								? wp_date( 'l, ' . $fmt, Reservations::local( $from )->getTimestamp() )
								: wp_date( $fmt, Reservations::local( $from )->getTimestamp() ) . ' – ' . wp_date( $fmt, Reservations::local( $to )->getTimestamp() )
						);
						?>
						· <?php esc_html_e( 'Paid orders, by the day they were opened.', 'seatora' ); ?>
					</p>
				</div>
			</div>
			<hr class="wp-header-end" />

			<form method="get" class="seatora-periodbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<nav class="seatora-seg" aria-label="<?php esc_attr_e( 'Period', 'seatora' ); ?>">
					<?php foreach ( self::periods() as $key => $label ) : ?>
						<?php
						$url = add_query_arg(
							array(
								'page'   => self::SLUG,
								'period' => $key,
							),
							admin_url( 'admin.php' )
						);
						?>
						<a class="seatora-seg__item<?php echo $period === $key ? ' is-current' : ''; ?>" href="<?php echo esc_url( $url ); ?>"<?php echo $period === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<div class="seatora-periodbar__range<?php echo 'custom' === $period ? ' is-current' : ''; ?>">
					<input type="hidden" name="period" value="custom" />
					<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" aria-label="<?php esc_attr_e( 'From', 'seatora' ); ?>" />
					<span><?php esc_html_e( 'to', 'seatora' ); ?></span>
					<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" aria-label="<?php esc_attr_e( 'To', 'seatora' ); ?>" />
					<button class="button"><?php esc_html_e( 'Show', 'seatora' ); ?></button>
				</div>
			</form>

			<?php self::render_tiles( $r ); ?>

			<div class="seatora-report-cols">
				<section class="seatora-box">
					<header class="seatora-box__head">
						<h2 class="seatora-box__title"><?php esc_html_e( 'Sales breakdown', 'seatora' ); ?></h2>
						<span class="seatora-box__meta">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: dine-in orders, 2: takeaway orders. */
									__( 'Dine-in %1$d · Takeaway %2$d', 'seatora' ),
									$r['dine_in'],
									$r['takeaway']
								)
							);
							?>
						</span>
					</header>
					<table class="seatora-table">
						<tbody>
							<tr><td><?php esc_html_e( 'Items (before discounts)', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( $r['subtotal'] ) ); ?></td></tr>
							<tr><td><?php esc_html_e( 'Discounts', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( -$r['discounts'] ) ); ?></td></tr>
							<tr><td><?php esc_html_e( 'Service charge', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( $r['service'] ) ); ?></td></tr>
							<tr><td><?php echo esc_html( \Seatora\Settings::get( 'tax_label' ) ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( $r['tax'] ) ); ?></td></tr>
							<tr class="is-total"><td><?php esc_html_e( 'Total sales', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( $r['total'] ) ); ?></td></tr>
						</tbody>
					</table>
				</section>

				<section class="seatora-box">
					<header class="seatora-box__head">
						<h2 class="seatora-box__title"><?php esc_html_e( 'Payment methods', 'seatora' ); ?></h2>
					</header>
					<table class="seatora-table">
						<thead><tr><th><?php esc_html_e( 'Method', 'seatora' ); ?></th><th class="seatora-num"><?php esc_html_e( 'Payments', 'seatora' ); ?></th><th class="seatora-num"><?php esc_html_e( 'Amount', 'seatora' ); ?></th></tr></thead>
						<tbody>
						<?php if ( ! $r['methods'] ) : ?>
							<tr><td colspan="3" class="seatora-muted"><?php esc_html_e( 'No payments in this period.', 'seatora' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $r['methods'] as $m ) : ?>
							<tr><td><?php echo esc_html( $m['method'] ); ?></td><td class="seatora-num"><?php echo esc_html( number_format_i18n( $m['payments'] ) ); ?></td><td class="seatora-num"><?php echo esc_html( Money::format( $m['amount'] ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p class="seatora-box__foot"><?php esc_html_e( 'Cash shows what was kept (change already given back).', 'seatora' ); ?></p>
				</section>

				<section class="seatora-box">
					<header class="seatora-box__head">
						<h2 class="seatora-box__title"><?php esc_html_e( 'Cancellations', 'seatora' ); ?></h2>
					</header>
					<table class="seatora-table">
						<tbody>
							<tr><td><?php esc_html_e( 'Cancelled orders', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( number_format_i18n( $r['cancelled'] ) ); ?></td></tr>
							<tr><td><?php esc_html_e( 'Voided items', 'seatora' ); ?></td><td class="seatora-num"><?php echo esc_html( number_format_i18n( $r['voids']['lines'] ) . ' · ' . Money::format( $r['voids']['amount'] ) ); ?></td></tr>
						</tbody>
					</table>
				</section>
			</div>

			<?php if ( count( $r['daily'] ) > 1 ) : ?>
				<?php $max = max( wp_list_pluck( $r['daily'], 'total' ) ); ?>
				<section class="seatora-box seatora-reports__daily">
					<header class="seatora-box__head">
						<h2 class="seatora-box__title"><?php esc_html_e( 'Sales by day', 'seatora' ); ?></h2>
					</header>
					<table class="seatora-table seatora-bars">
						<thead><tr><th><?php esc_html_e( 'Day', 'seatora' ); ?></th><th class="seatora-num"><?php esc_html_e( 'Orders', 'seatora' ); ?></th><th class="seatora-num"><?php esc_html_e( 'Sales', 'seatora' ); ?></th><th class="seatora-bars__col"><span class="screen-reader-text"><?php esc_html_e( 'Bar', 'seatora' ); ?></span></th></tr></thead>
						<tbody>
						<?php foreach ( $r['daily'] as $d ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'D, ' . $fmt, Reservations::local( $d['day'] )->getTimestamp() ) ); ?></td>
								<td class="seatora-num"><?php echo esc_html( number_format_i18n( $d['orders'] ) ); ?></td>
								<td class="seatora-num"><?php echo esc_html( Money::format( $d['total'] ) ); ?></td>
								<td><div class="seatora-bar" style="width:<?php echo esc_attr( $max > 0 ? round( 100 * $d['total'] / $max, 1 ) : 0 ); ?>%"></div></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</section>
			<?php endif; ?>

			<?php if ( $r['open']['orders'] ) : ?>
				<p class="description seatora-reports__note">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of orders, 2: amount. */
							_n( 'Not included: %1$d order is still open (%2$s).', 'Not included: %1$d orders are still open (%2$s).', $r['open']['orders'], 'seatora' ),
							$r['open']['orders'],
							Money::format( $r['open']['total'] )
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
