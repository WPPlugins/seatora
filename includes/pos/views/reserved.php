<?php
/**
 * POS: a table with a booking about to arrive: seat the booked guests or a walk-in.
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_table_id = absint( Pos::arg( 'table' ) );
$seatora_booking  = null;
$seatora_name     = '';
foreach ( Floor::overview()['tables'] as $seatora_t ) {
	if ( (int) $seatora_t['id'] === $seatora_table_id ) {
		$seatora_booking = $seatora_t['reservation'];
		$seatora_name    = $seatora_t['name'];
	}
}
if ( ! $seatora_booking ) {
	Pos::view( 'floor' );
	return;
}
/* translators: %s: table name. */
Pos::head( sprintf( __( 'Table %s is reserved', 'seatora' ), $seatora_name ), Pos::url(), __( 'Floor', 'seatora' ) );
?>
<section class="seatora-card">
	<p>
		<strong><?php echo esc_html( Pos::time( $seatora_booking['time'] ) ); ?></strong> · <?php echo esc_html( $seatora_booking['name'] ); ?> ·
		<?php
		/* translators: %d: number of people. */
		echo esc_html( sprintf( _n( '%d person', '%d people', $seatora_booking['party_size'], 'seatora' ), $seatora_booking['party_size'] ) );
		?>
	</p>
	<?php if ( $seatora_booking['phone'] ) : ?>
		<p class="seatora-muted"><?php echo esc_html( $seatora_booking['phone'] ); ?></p>
	<?php endif; ?>
	<?php if ( $seatora_booking['note'] ) : ?>
		<p class="seatora-muted"><?php echo esc_html( $seatora_booking['note'] ); ?></p>
	<?php endif; ?>
	<div class="seatora-actions">
		<a class="seatora-btn" href="
		<?php
		echo esc_url(
			Pos::url(
				array(
					'view'  => 'seat',
					'table' => $seatora_table_id,
				)
			)
		);
		?>
		"><?php esc_html_e( 'Seat a walk-in instead', 'seatora' ); ?></a>
		<?php Pos::form( 'booking_seat', array( 'id' => $seatora_booking['id'] ) ); ?>
			<button type="submit" class="seatora-btn is-primary is-big">
				<?php
				/* translators: %s: guest name. */
				echo esc_html( sprintf( __( 'Seat %s now', 'seatora' ), $seatora_booking['name'] ) );
				?>
			</button>
		</form>
	</div>
</section>
