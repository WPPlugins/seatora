<?php
/**
 * POS: one booking (from the timeline, the map or the booking list).
 *
 * @package Seatora
 */

use Seatora\Pos\Pos;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

$seatora_row = Reservations::get( absint( Pos::arg( 'id' ) ) );
if ( ! $seatora_row ) {
	Pos::view( 'floor' );
	return;
}
$seatora_b       = Reservations::to_array( $seatora_row );
$seatora_today   = Reservations::now()->format( 'Y-m-d' );
$seatora_active  = in_array( $seatora_b['status'], array( 'pending', 'confirmed' ), true );
$seatora_can_sit = 'confirmed' === $seatora_b['status'] && $seatora_b['date'] === $seatora_today && $seatora_b['table_ids'];
$seatora_labels  = array(
	'pending'   => __( 'To confirm', 'seatora' ),
	'confirmed' => __( 'Confirmed', 'seatora' ),
	'seated'    => __( 'Seated', 'seatora' ),
	'cancelled' => __( 'Cancelled', 'seatora' ),
	'no_show'   => __( 'No-show', 'seatora' ),
);
$seatora_list    = Pos::url(
	array(
		'view' => 'bookings',
		'date' => $seatora_b['date'],
	)
);
Pos::head( $seatora_b['name'], $seatora_list, __( 'Bookings', 'seatora' ) );
?>
<section class="seatora-card">
	<p>
		<strong><?php echo esc_html( Pos::time( $seatora_b['time'] ) . ' – ' . Pos::time( $seatora_b['end_time'] ) ); ?></strong> · <?php echo esc_html( Pos::day( $seatora_b['date'] ) ); ?> ·
		<?php
		/* translators: %d: number of people. */
		echo esc_html( sprintf( _n( '%d person', '%d people', $seatora_b['party_size'], 'seatora' ), $seatora_b['party_size'] ) );
		?>
		<span class="seatora-status is-<?php echo esc_attr( 'pending' === $seatora_b['status'] ? 'new' : $seatora_b['status'] ); ?>"><?php echo esc_html( $seatora_labels[ $seatora_b['status'] ] ); ?></span>
	</p>
	<?php if ( '' !== $seatora_b['table_name'] ) : ?>
		<p><?php echo esc_html( $seatora_b['table_name'] ); ?></p>
	<?php else : ?>
		<p><span class="seatora-muted"><?php esc_html_e( 'No table yet', 'seatora' ); ?></span></p>
	<?php endif; ?>
	<?php if ( $seatora_b['phone'] ) : ?>
		<p><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $seatora_b['phone'] ) ); ?>"><?php echo esc_html( $seatora_b['phone'] ); ?></a></p>
	<?php endif; ?>
	<?php if ( $seatora_b['note'] ) : ?>
		<p class="seatora-muted"><?php echo esc_html( $seatora_b['note'] ); ?></p>
	<?php endif; ?>

	<div class="seatora-actions">
		<?php if ( $seatora_can_sit ) : ?>
			<?php Pos::form( 'booking_seat', array( 'id' => $seatora_b['id'] ) ); ?>
				<button type="submit" class="seatora-btn is-primary is-big">
					<?php
					/* translators: %s: guest name. */
					echo esc_html( sprintf( __( 'Seat %s now', 'seatora' ), $seatora_b['name'] ) );
					?>
				</button>
			</form>
		<?php endif; ?>
		<?php if ( 'pending' === $seatora_b['status'] ) : ?>
			<?php Pos::form( 'booking_confirm', array( 'id' => $seatora_b['id'] ) ); ?>
				<button type="submit" class="seatora-btn is-primary"><?php esc_html_e( 'Confirm', 'seatora' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( $seatora_active ) : ?>
			<a class="seatora-btn" href="
			<?php
			echo esc_url(
				Pos::url(
					array(
						'view' => 'booking-tables',
						'id'   => $seatora_b['id'],
					)
				)
			);
			?>
										"><?php esc_html_e( 'Change tables', 'seatora' ); ?></a>
			<?php Pos::form( 'booking_no_show', array( 'id' => $seatora_b['id'] ), array( 'next' => $seatora_list ) ); ?>
				<button type="submit" class="seatora-btn"><?php esc_html_e( 'No-show', 'seatora' ); ?></button>
			</form>
			<?php Pos::form( 'booking_cancel', array( 'id' => $seatora_b['id'] ), array( 'next' => $seatora_list ) ); ?>
				<button type="submit" class="seatora-btn is-danger"><?php esc_html_e( 'Cancel booking', 'seatora' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( $seatora_b['order_id'] ) : ?>
			<a class="seatora-btn" href="<?php echo esc_url( Pos::order_url( $seatora_b['order_id'] ) ); ?>"><?php esc_html_e( 'Open order', 'seatora' ); ?></a>
		<?php endif; ?>
	</div>
</section>
