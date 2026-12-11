<?php
/**
 * POS: the bookings of one day.
 *
 * @package Seatora
 */

use Seatora\Admin\Staff_App_Page;
use Seatora\Pos\Pos;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

$seatora_today  = Reservations::now()->format( 'Y-m-d' );
$seatora_date   = Pos::arg( 'date' );
$seatora_date   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $seatora_date ) ? $seatora_date : $seatora_today;
$seatora_rows   = array_map( array( Reservations::class, 'to_array' ), Reservations::for_date( $seatora_date ) );
$seatora_prev   = gmdate( 'Y-m-d', strtotime( $seatora_date . ' -1 day UTC' ) );
$seatora_next   = gmdate( 'Y-m-d', strtotime( $seatora_date . ' +1 day UTC' ) );
$seatora_label  = array(
	'pending'   => __( 'To confirm', 'seatora' ),
	'confirmed' => __( 'Confirmed', 'seatora' ),
	'seated'    => __( 'Seated', 'seatora' ),
	'cancelled' => __( 'Cancelled', 'seatora' ),
	'no_show'   => __( 'No-show', 'seatora' ),
);
$seatora_active = 0;
$seatora_people = 0;
foreach ( $seatora_rows as $seatora_r ) {
	if ( in_array( $seatora_r['status'], array( 'pending', 'confirmed', 'seated' ), true ) ) {
		++$seatora_active;
		$seatora_people += $seatora_r['party_size'];
	}
}
?>
<div class="seatora-bar">
	<a class="seatora-btn" href="<?php echo esc_url( Pos::url() ); ?>">← <?php esc_html_e( 'Floor', 'seatora' ); ?></a>
	<nav class="seatora-daynav" aria-label="<?php esc_attr_e( 'Day', 'seatora' ); ?>">
		<a class="seatora-btn" href="
		<?php
		echo esc_url(
			Pos::url(
				array(
					'view' => 'bookings',
					'date' => $seatora_prev,
				)
			)
		);
		?>
		" aria-label="<?php esc_attr_e( 'Previous day', 'seatora' ); ?>">‹</a>
		<form method="get" data-autosubmit>
			<input type="hidden" name="page" value="<?php echo esc_attr( Staff_App_Page::POS ); ?>" />
			<input type="hidden" name="view" value="bookings" />
			<label class="screen-reader-text" for="seatora-day-date"><?php esc_html_e( 'Day', 'seatora' ); ?></label>
			<?php Pos::date_field( 'seatora-day-date', $seatora_date ); ?>
		</form>
		<a class="seatora-btn" href="
		<?php
		echo esc_url(
			Pos::url(
				array(
					'view' => 'bookings',
					'date' => $seatora_next,
				)
			)
		);
		?>
		" aria-label="<?php esc_attr_e( 'Next day', 'seatora' ); ?>">›</a>
	</nav>
	<a class="seatora-btn is-primary" href="
	<?php
	echo esc_url(
		Pos::url(
			array(
				'view' => 'booking-new',
				'date' => $seatora_date >= $seatora_today ? $seatora_date : $seatora_today,
			)
		)
	);
	?>
	"><?php esc_html_e( '+ New booking', 'seatora' ); ?></a>
</div>
<p class="seatora-muted">
	<?php
	/* translators: 1: number of bookings, 2: number of people. */
	echo esc_html( sprintf( __( '%1$d active bookings · %2$d people', 'seatora' ), $seatora_active, $seatora_people ) );
	?>
</p>

<?php if ( ! $seatora_rows ) : ?>
	<p class="seatora-empty"><?php esc_html_e( 'No bookings on this day.', 'seatora' ); ?></p>
<?php endif; ?>

<ul class="seatora-bookings">
	<?php foreach ( $seatora_rows as $seatora_r ) : ?>
		<?php
		$seatora_is_active = in_array( $seatora_r['status'], array( 'pending', 'confirmed' ), true );
		$seatora_can_sit   = 'confirmed' === $seatora_r['status'] && $seatora_r['date'] === $seatora_today && $seatora_r['table_ids'];
		?>
		<li class="is-<?php echo esc_attr( $seatora_r['status'] ); ?>">
			<div class="seatora-bookings__time"><?php echo esc_html( Pos::time( $seatora_r['time'] ) ); ?></div>
			<div class="seatora-bookings__who">
				<a href="
				<?php
				echo esc_url(
					Pos::url(
						array(
							'view' => 'booking',
							'id'   => $seatora_r['id'],
						)
					)
				);
				?>
							"><strong><?php echo esc_html( $seatora_r['name'] ); ?></strong></a>
				<span class="seatora-muted">
					<?php
					/* translators: %d: number of people. */
					echo esc_html( sprintf( _n( '%d person', '%d people', $seatora_r['party_size'], 'seatora' ), $seatora_r['party_size'] ) );
					?>
					· <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $seatora_r['phone'] ) ); ?>"><?php echo esc_html( $seatora_r['phone'] ); ?></a>
					· <?php echo '' !== $seatora_r['table_name'] ? esc_html( $seatora_r['table_name'] ) : esc_html__( 'No table yet', 'seatora' ); ?>
				</span>
				<?php if ( $seatora_r['note'] ) : ?>
					<em class="seatora-muted"><?php echo esc_html( $seatora_r['note'] ); ?></em>
				<?php endif; ?>
			</div>
			<span class="seatora-status is-<?php echo esc_attr( 'pending' === $seatora_r['status'] ? 'new' : $seatora_r['status'] ); ?>"><?php echo esc_html( $seatora_label[ $seatora_r['status'] ] ); ?></span>
			<div class="seatora-bookings__actions">
				<?php if ( $seatora_can_sit ) : ?>
					<?php Pos::form( 'booking_seat', array( 'id' => $seatora_r['id'] ) ); ?>
						<button type="submit" class="seatora-btn is-primary is-small"><?php esc_html_e( 'Seat now', 'seatora' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( 'pending' === $seatora_r['status'] ) : ?>
					<?php Pos::form( 'booking_confirm', array( 'id' => $seatora_r['id'] ) ); ?>
						<button type="submit" class="seatora-btn is-primary is-small"><?php esc_html_e( 'Confirm', 'seatora' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( $seatora_is_active ) : ?>
					<a class="seatora-btn is-small" href="
					<?php
					echo esc_url(
						Pos::url(
							array(
								'view' => 'booking-tables',
								'id'   => $seatora_r['id'],
							)
						)
					);
					?>
														"><?php esc_html_e( 'Tables', 'seatora' ); ?></a>
					<?php Pos::form( 'booking_no_show', array( 'id' => $seatora_r['id'] ) ); ?>
						<button type="submit" class="seatora-btn is-small"><?php esc_html_e( 'No-show', 'seatora' ); ?></button>
					</form>
					<?php Pos::form( 'booking_cancel', array( 'id' => $seatora_r['id'] ) ); ?>
						<button type="submit" class="seatora-btn is-small is-link"><?php esc_html_e( 'Cancel', 'seatora' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
