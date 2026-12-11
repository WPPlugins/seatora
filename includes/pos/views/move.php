<?php
/**
 * POS: move an order to a free table.
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_oid  = absint( Pos::arg( 'order' ) );
$seatora_free = array_filter(
	Floor::overview()['tables'],
	function ( $seatora_t ) {
		return 'free' === $seatora_t['status'];
	}
);
Pos::head( __( 'Move to table', 'seatora' ), Pos::order_url( $seatora_oid ), __( 'Order', 'seatora' ) );
?>
<?php if ( ! $seatora_free ) : ?>
	<p class="seatora-muted"><?php esc_html_e( 'No free tables.', 'seatora' ); ?></p>
<?php else : ?>
	<?php Pos::form( 'move', array( 'order_id' => $seatora_oid ) ); ?>
		<div class="seatora-numgrid">
			<?php foreach ( $seatora_free as $seatora_t ) : ?>
				<button type="submit" class="seatora-btn is-big" name="table_id" value="<?php echo esc_attr( $seatora_t['id'] ); ?>"><?php echo esc_html( $seatora_t['name'] ); ?></button>
			<?php endforeach; ?>
		</div>
	</form>
<?php endif; ?>
