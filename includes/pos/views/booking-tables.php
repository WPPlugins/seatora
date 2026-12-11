<?php
/**
 * POS: change the tables of a booking.
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Pos;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

$seatora_row = Reservations::get( absint( Pos::arg( 'id' ) ) );
if ( ! $seatora_row ) {
	Pos::view( 'floor' );
	return;
}
$seatora_b      = Reservations::to_array( $seatora_row );
$seatora_tables = Floor::tables_with_layout();
$seatora_busy   = array();
$seatora_start  = new DateTimeImmutable( $seatora_row->starts_at, wp_timezone() );
$seatora_end    = new DateTimeImmutable( $seatora_row->ends_at, wp_timezone() );
foreach ( Reservations::busy_tables( $seatora_start, $seatora_end, $seatora_b['id'] ) as $seatora_table_id => $seatora_other ) {
	/* translators: %s: start time. */
	$seatora_busy[ (int) $seatora_table_id ] = sprintf( __( 'Booked %s', 'seatora' ), Pos::time( substr( $seatora_other->starts_at, 11, 5 ) ) );
}
$seatora_back = Pos::url(
	array(
		'view' => 'booking',
		'id'   => $seatora_b['id'],
	)
);
/* translators: %s: guest name. */
Pos::head( sprintf( __( 'Tables for %s', 'seatora' ), $seatora_b['name'] ), $seatora_back, __( 'Booking', 'seatora' ) );
Pos::form( 'booking_tables', array( 'id' => $seatora_b['id'] ), array( 'attrs' => Pos::select_attrs( $seatora_b['party_size'] ) ) );
Pos::view(
	'_chooser',
	array(
		'tables'   => $seatora_tables,
		'areas'    => Floor::map_areas( $seatora_tables ),
		'canvas'   => array(
			'w' => Floor::CANVAS_W,
			'h' => Floor::CANVAS_H,
		),
		'busy'     => $seatora_busy,
		'selected' => $seatora_b['table_ids'],
	)
);
?>
	<div class="seatora-actions">
		<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Save tables', 'seatora' ); ?></button>
	</div>
</form>
