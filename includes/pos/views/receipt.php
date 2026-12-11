<?php
/**
 * POS: 80 mm print: the bill, the receipt or a kitchen ticket. Opens the print dialog.
 *
 * @package Seatora
 */

use Seatora\Orders\Orders;
use Seatora\Pos\Pos;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::to_array( absint( Pos::arg( 'id' ) ) );
if ( ! $seatora_order ) {
	Pos::view( 'floor' );
	return;
}
$seatora_type  = Pos::arg( 'type', 'bill' );
$seatora_round = absint( Pos::arg( 'round' ) );
$seatora_when  = function ( $seatora_ts ) {
	return wp_date( get_option( 'date_format' ) . ' ' . Settings::time_format(), $seatora_ts ? $seatora_ts : time() );
};
$seatora_extra = function ( $seatora_item, $seatora_with_note ) {
	if ( $seatora_item['variation_name'] ) {
		echo '<div class="sub">' . esc_html( $seatora_item['variation_name'] ) . '</div>';
	}
	foreach ( $seatora_item['addons'] as $seatora_a ) {
		echo '<div class="sub">+ ' . esc_html( $seatora_a['name'] ) . '</div>';
	}
	if ( $seatora_with_note && $seatora_item['note'] ) {
		echo '<div class="sub">» ' . esc_html( $seatora_item['note'] ) . '</div>';
	}
};
$seatora_row   = function ( $seatora_label, $seatora_amount, $seatora_extra_class = '' ) {
	echo '<div class="row ' . esc_attr( $seatora_extra_class ) . '"><span>' . esc_html( $seatora_label ) . '</span><span>' . esc_html( Pos::money( $seatora_amount ) ) . '</span></div>';
};
?>
<div class="seatora-noprint seatora-head">
	<a class="seatora-btn" href="<?php echo esc_url( Pos::order_url( $seatora_order['id'] ) ); ?>">← <?php esc_html_e( 'Order', 'seatora' ); ?></a>
	<button type="button" class="seatora-btn is-primary" data-print><?php esc_html_e( 'Print again', 'seatora' ); ?></button>
</div>
<div class="seatora-receipt<?php echo 'kitchen' === $seatora_type ? ' is-kitchen' : ''; ?>" data-autoprint>
	<?php if ( 'kitchen' === $seatora_type ) : ?>
		<div class="c big"><?php echo esc_html( Pos::order_title( $seatora_order ) ); ?></div>
		<div class="c muted">
			<?php
			/* translators: %d: round number. */
			echo esc_html( sprintf( __( 'Kitchen ticket · round %d', 'seatora' ), $seatora_round ) );
			?>
		</div>
		<div class="c muted"><?php echo esc_html( $seatora_when( 0 ) ); ?></div>
		<hr />
		<?php foreach ( $seatora_order['items'] as $seatora_item ) : ?>
			<?php
			if ( (int) $seatora_item['round'] !== $seatora_round || 'void' === $seatora_item['status'] ) {
				continue;
			}
			?>
			<div class="item"><?php echo esc_html( $seatora_item['quantity'] . ' × ' . $seatora_item['name'] ); ?></div>
			<?php $seatora_extra( $seatora_item, true ); ?>
		<?php endforeach; ?>
		<?php if ( $seatora_order['guests'] ) : ?>
			<hr />
			<div class="muted">
				<?php
				/* translators: %d: number of guests. */
				echo esc_html( sprintf( __( 'Guests: %d', 'seatora' ), $seatora_order['guests'] ) );
				?>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<?php $seatora_paid = 'paid' === $seatora_order['status']; ?>
		<h1><?php echo esc_html( Settings::get( 'restaurant_name' ) ); ?></h1>
		<?php if ( Settings::get( 'restaurant_address' ) ) : ?>
			<div class="c muted"><?php echo nl2br( esc_html( Settings::get( 'restaurant_address' ) ) ); ?></div>
		<?php endif; ?>
		<?php if ( Settings::get( 'restaurant_phone' ) ) : ?>
			<div class="c muted"><?php echo esc_html( Settings::get( 'restaurant_phone' ) ); ?></div>
		<?php endif; ?>
		<?php if ( Settings::get( 'tax_number' ) ) : ?>
			<div class="c muted">
				<?php
				/* translators: %s: tax registration number. */
				echo esc_html( sprintf( __( 'Tax reg. no: %s', 'seatora' ), Settings::get( 'tax_number' ) ) );
				?>
			</div>
		<?php endif; ?>
		<hr />
		<div class="c"><strong><?php echo $seatora_paid ? esc_html__( 'RECEIPT', 'seatora' ) : esc_html__( 'BILL', 'seatora' ); ?></strong></div>
		<div class="row"><span><?php echo esc_html( Pos::order_title( $seatora_order ) ); ?></span><span><?php echo esc_html( $seatora_when( $seatora_paid ? $seatora_order['closed_at'] : $seatora_order['billed_at'] ) ); ?></span></div>
		<?php if ( $seatora_order['opened_by'] ) : ?>
			<div class="muted">
				<?php
				/* translators: %s: staff name. */
				echo esc_html( sprintf( __( 'Served by: %s', 'seatora' ), $seatora_order['opened_by'] ) );
				?>
			</div>
		<?php endif; ?>
		<hr />
		<?php foreach ( $seatora_order['items'] as $seatora_item ) : ?>
			<?php
			if ( 'void' === $seatora_item['status'] ) {
				continue;
			}
			?>
			<div class="item row"><span><?php echo esc_html( $seatora_item['quantity'] . ' × ' . $seatora_item['name'] ); ?></span><span><?php echo esc_html( Pos::money( $seatora_item['line_total'] ) ); ?></span></div>
			<?php $seatora_extra( $seatora_item, false ); ?>
		<?php endforeach; ?>
		<hr />
		<?php
		$seatora_row( __( 'Subtotal', 'seatora' ), $seatora_order['subtotal'] );
		if ( (float) $seatora_order['discount_total'] > 0 ) {
			$seatora_row( __( 'Discount', 'seatora' ), - (float) $seatora_order['discount_total'] );
		}
		if ( (float) $seatora_order['service_total'] > 0 ) {
			$seatora_row( __( 'Service charge', 'seatora' ), $seatora_order['service_total'] );
		}
		if ( (float) $seatora_order['tax_total'] > 0 ) {
			/* translators: %s: tax label, e.g. VAT. */
			$seatora_row( Settings::get( 'tax_inclusive' ) ? sprintf( __( '%s (included)', 'seatora' ), Settings::get( 'tax_label' ) ) : Settings::get( 'tax_label' ), $seatora_order['tax_total'] );
		}
		$seatora_row( __( 'TOTAL', 'seatora' ), $seatora_order['total'], 'total' );
		if ( $seatora_order['payments'] ) {
			echo '<hr />';
			foreach ( $seatora_order['payments'] as $seatora_p ) {
				$seatora_row( $seatora_p['method'], (float) $seatora_p['tendered'] > (float) $seatora_p['amount'] ? $seatora_p['tendered'] : $seatora_p['amount'] );
			}
			if ( (float) $seatora_order['change_total'] > 0 ) {
				$seatora_row( __( 'Change', 'seatora' ), $seatora_order['change_total'] );
			}
			if ( (float) $seatora_order['due'] > 0 ) {
				$seatora_row( __( 'Due', 'seatora' ), $seatora_order['due'], 'total' );
			}
		}
		?>
		<?php if ( Settings::get( 'receipt_footer' ) ) : ?>
			<hr />
			<div class="c"><?php echo nl2br( esc_html( Settings::get( 'receipt_footer' ) ) ); ?></div>
		<?php endif; ?>
	<?php endif; ?>
</div>
