<?php
/**
 * POS: merge another open order into this one.
 *
 * @package Seatora
 */

use Seatora\Orders\Orders;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_oid    = absint( Pos::arg( 'order' ) );
$seatora_others = array();
foreach ( Orders::open_orders() as $seatora_o ) {
	if ( (int) $seatora_o->id !== $seatora_oid ) {
		$seatora_others[] = Orders::to_array( $seatora_o->id );
	}
}
Pos::head( __( 'Merge another order into this one', 'seatora' ), Pos::order_url( $seatora_oid ), __( 'Order', 'seatora' ) );
?>
<?php if ( ! $seatora_others ) : ?>
	<p class="seatora-muted"><?php esc_html_e( 'No other open orders.', 'seatora' ); ?></p>
<?php else : ?>
	<?php Pos::form( 'merge', array( 'order_id' => $seatora_oid ) ); ?>
		<div class="seatora-numgrid">
			<?php foreach ( $seatora_others as $seatora_o ) : ?>
				<button type="submit" class="seatora-btn is-big" name="source_order_id" value="<?php echo esc_attr( $seatora_o['id'] ); ?>">
					<?php echo esc_html( Pos::order_title( $seatora_o ) ); ?>
					<small><?php echo esc_html( Pos::money( $seatora_o['total'] ) ); ?></small>
				</button>
			<?php endforeach; ?>
		</div>
	</form>
<?php endif; ?>
