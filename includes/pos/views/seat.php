<?php
/**
 * POS: how many guests sit down at a free table (opens the order).
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_table = Floor::get_table( absint( Pos::arg( 'table' ) ) );
if ( ! $seatora_table ) {
	Pos::view( 'floor' );
	return;
}
/* translators: %s: table name. */
Pos::head( sprintf( __( 'Table %s — how many guests?', 'seatora' ), $seatora_table->name ), Pos::url(), __( 'Floor', 'seatora' ) );
?>
<?php
Pos::form( 'seat_table', array( 'table_id' => $seatora_table->id ) );
$seatora_most = max( 8, (int) $seatora_table->seats );
?>
	<div class="seatora-numgrid">
		<?php for ( $seatora_n = 1; $seatora_n <= $seatora_most; $seatora_n++ ) : ?>
			<button type="submit" name="guests" value="<?php echo esc_attr( $seatora_n ); ?>" class="seatora-btn is-big"><?php echo esc_html( $seatora_n ); ?></button>
		<?php endfor; ?>
	</div>
	<p><button type="submit" name="guests" value="0" class="seatora-btn"><?php esc_html_e( 'Skip', 'seatora' ); ?></button></p>
</form>
