<?php
/**
 * POS: order discount (percent or amount). Managers only.
 *
 * @package Seatora
 */

use Seatora\Orders\Orders;
use Seatora\Pos\Pos;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::to_array( absint( Pos::arg( 'order' ) ) );
if ( ! $seatora_order ) {
	Pos::view( 'floor' );
	return;
}
Pos::head( __( 'Discount', 'seatora' ), Pos::order_url( $seatora_order['id'] ), __( 'Order', 'seatora' ) );
if ( ! current_user_can( Roles::VOID_ITEMS ) ) {
	echo '<p class="seatora-toast">' . esc_html__( 'Only a manager can do this. Ask a manager to do it from their login.', 'seatora' ) . '</p>';
	return;
}
$seatora_type  = $seatora_order['discount_type'] ? $seatora_order['discount_type'] : 'percent';
$seatora_value = (float) $seatora_order['discount_value'] > 0 ? (float) $seatora_order['discount_value'] : '';
?>
<section class="seatora-card">
	<?php Pos::form( 'discount', array( 'order_id' => $seatora_order['id'] ) ); ?>
		<fieldset class="seatora-choices">
			<legend><?php esc_html_e( 'Type', 'seatora' ); ?></legend>
			<label class="seatora-choice"><input type="radio" name="type" value="percent"<?php checked( 'percent', $seatora_type ); ?> /><span><?php esc_html_e( 'Percent off', 'seatora' ); ?></span><span>%</span></label>
			<label class="seatora-choice"><input type="radio" name="type" value="amount"<?php checked( 'amount', $seatora_type ); ?> /><span><?php esc_html_e( 'Amount off', 'seatora' ); ?></span><span><?php echo esc_html( Settings::get( 'currency_symbol' ) ); ?></span></label>
		</fieldset>
		<p class="seatora-field">
			<label for="seatora-discount-value"><?php esc_html_e( 'Value', 'seatora' ); ?></label>
			<input type="number" id="seatora-discount-value" name="value" min="0" step="any" inputmode="decimal" value="<?php echo esc_attr( $seatora_value ); ?>" />
		</p>
		<div class="seatora-actions">
			<?php if ( (float) $seatora_order['discount_total'] > 0 ) : ?>
				<button type="submit" class="seatora-btn" name="remove" value="1"><?php esc_html_e( 'Remove discount', 'seatora' ); ?></button>
			<?php endif; ?>
			<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Apply discount', 'seatora' ); ?></button>
		</div>
	</form>
</section>
