<?php
/**
 * POS: new booking, step 1: date, time, people, then the tables on the floor map.
 *
 * @package Seatora
 */

use Seatora\Admin\Staff_App_Page;
use Seatora\Floor\Floor;
use Seatora\Pos\Pos;
use Seatora\Reservations\Reservations;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_today = Reservations::now()->format( 'Y-m-d' );
$seatora_date  = Pos::arg( 'date' );
$seatora_date  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $seatora_date ) && $seatora_date >= $seatora_today ? $seatora_date : $seatora_today;
$seatora_time  = Pos::arg( 'time' );
$seatora_time  = preg_match( '/^\d{2}:\d{2}$/', $seatora_time ) ? $seatora_time : Pos::default_time( $seatora_date );
$seatora_party = max( 1, min( 100, absint( Pos::arg( 'party', 2 ) ) ) );

$seatora_tables = Floor::tables_with_layout();
$seatora_start  = Reservations::local( $seatora_date, $seatora_time );
$seatora_end    = $seatora_start->modify( '+' . (int) Settings::get( 'reservation_duration' ) . ' minutes' );
$seatora_busy   = array();
foreach ( Reservations::busy_tables( $seatora_start, $seatora_end ) as $seatora_table_id => $seatora_row ) {
	/* translators: %s: start time. */
	$seatora_busy[ (int) $seatora_table_id ] = sprintf( __( 'Booked %s', 'seatora' ), Pos::time( substr( $seatora_row->starts_at, 11, 5 ) ) );
}

Pos::head( __( 'New booking: choose tables', 'seatora' ), Pos::url( array( 'view' => 'bookings' ) ), __( 'Bookings', 'seatora' ) );
?>
<form method="get" class="seatora-when" data-autosubmit>
	<input type="hidden" name="page" value="<?php echo esc_attr( Staff_App_Page::POS ); ?>" />
	<input type="hidden" name="view" value="booking-new" />
	<label for="seatora-nb-date"><?php esc_html_e( 'Date & time', 'seatora' ); ?></label>
	<?php
	Pos::date_field(
		'seatora-nb-date',
		$seatora_date,
		$seatora_time,
		array(
			'min'      => $seatora_today,
			'required' => true,
		)
	);
	?>
	<label for="seatora-nb-party"><?php esc_html_e( 'People', 'seatora' ); ?></label>
	<input type="number" id="seatora-nb-party" name="party" min="1" max="100" value="<?php echo esc_attr( $seatora_party ); ?>" required />
	<noscript><button type="submit" class="seatora-btn"><?php esc_html_e( 'Show tables', 'seatora' ); ?></button></noscript>
</form>

<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"
	<?php
	foreach ( Pos::select_attrs( $seatora_party ) as $seatora_name => $seatora_value ) {
		echo ' ' . esc_attr( $seatora_name ) . '="' . esc_attr( $seatora_value ) . '"';
	}
	?>
>
	<input type="hidden" name="page" value="<?php echo esc_attr( Staff_App_Page::POS ); ?>" />
	<input type="hidden" name="view" value="booking-guest" />
	<input type="hidden" name="date" value="<?php echo esc_attr( $seatora_date ); ?>" />
	<input type="hidden" name="time" value="<?php echo esc_attr( $seatora_time ); ?>" />
	<input type="hidden" name="party" value="<?php echo esc_attr( $seatora_party ); ?>" />
	<?php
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
			'selected' => array(),
		)
	);
	?>
	<div class="seatora-actions">
		<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Continue', 'seatora' ); ?></button>
	</div>
</form>
