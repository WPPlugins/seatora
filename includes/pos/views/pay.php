<?php
/**
 * POS: take payments (split bills allowed). Cash gives change.
 *
 * @package Seatora
 */

use Seatora\Orders\Orders;
use Seatora\Pos\Pos;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::to_array( absint( Pos::arg( 'order', Pos::arg( 'id' ) ) ) );
if ( ! $seatora_order || ! current_user_can( Roles::TAKE_PAYMENT ) ) {
	Pos::view( 'floor' );
	return;
}
$seatora_due     = (float) $seatora_order['due'];
$seatora_methods = array_values( (array) Settings::get( 'payment_methods' ) );
$seatora_quick   = array_values(
	array_unique(
		array_filter(
			array( $seatora_due, ceil( $seatora_due / 100 ) * 100, ceil( $seatora_due / 500 ) * 500, ceil( $seatora_due / 1000 ) * 1000 ),
			function ( $seatora_v ) {
				return $seatora_v > 0;
			}
		)
	)
);
/* translators: %s: amount due. */
Pos::head( sprintf( __( 'Pay · %s due', 'seatora' ), Pos::money( $seatora_due ) ), Pos::order_url( $seatora_order['id'] ), __( 'Order', 'seatora' ) );
?>
<section class="seatora-card seatora-pay">
	<?php if ( $seatora_order['payments'] ) : ?>
		<ul class="seatora-paylist">
			<?php foreach ( $seatora_order['payments'] as $seatora_p ) : ?>
				<li><span><?php echo esc_html( $seatora_p['method'] ); ?></span><span><?php echo esc_html( Pos::money( $seatora_p['amount'] ) ); ?></span></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php Pos::form( 'pay', array( 'order_id' => $seatora_order['id'] ) ); ?>
		<fieldset class="seatora-choices">
			<legend><?php esc_html_e( 'Payment method', 'seatora' ); ?></legend>
			<?php foreach ( $seatora_methods as $seatora_i => $seatora_m ) : ?>
				<label class="seatora-choice">
					<input type="radio" name="method" value="<?php echo esc_attr( $seatora_m ); ?>"<?php checked( 0, $seatora_i ); ?> />
					<span><?php echo esc_html( $seatora_m ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<p class="seatora-field">
			<label for="seatora-pay-amount"><?php esc_html_e( 'Amount (cash: what the guest hands over)', 'seatora' ); ?></label>
			<input type="number" id="seatora-pay-amount" class="is-big" name="amount" min="0" step="any" inputmode="decimal" value="<?php echo esc_attr( $seatora_due ); ?>" required />
		</p>
		<div class="seatora-actions">
			<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Take payment', 'seatora' ); ?></button>
		</div>
		<p class="seatora-muted"><?php esc_html_e( 'Quick cash amounts (take the payment at once):', 'seatora' ); ?></p>
		<div class="seatora-chips">
			<?php foreach ( $seatora_quick as $seatora_v ) : ?>
				<button type="submit" class="seatora-chip" name="amount" value="<?php echo esc_attr( $seatora_v ); ?>"><?php echo esc_html( Pos::money( $seatora_v ) ); ?></button>
			<?php endforeach; ?>
		</div>
		<p class="seatora-muted"><?php esc_html_e( 'Less than the amount due takes a part payment (split bill); the rest stays due. Cash above the amount due gives change.', 'seatora' ); ?></p>
	</form>
</section>
