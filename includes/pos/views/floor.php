<?php
/**
 * POS floor: the map (live now, or the bookings at a chosen date & time), the bookings timeline.
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Map;
use Seatora\Pos\Pos;
use Seatora\Reservations\Reservations;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_now        = Reservations::now();
$seatora_today      = $seatora_now->format( 'Y-m-d' );
$seatora_local_time = $seatora_now->format( 'H:i' );

// No date or time in the address = live "now". Otherwise show the bookings at that time.
$seatora_date = Pos::arg( 'date' );
$seatora_time = Pos::arg( 'time' );
$seatora_live = '' === $seatora_date && '' === $seatora_time;
$seatora_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $seatora_date ) ? $seatora_date : $seatora_today;
$seatora_time = preg_match( '/^\d{2}:\d{2}$/', $seatora_time ) ? $seatora_time : $seatora_local_time;

$seatora_floor  = Floor::overview();
$seatora_areas  = $seatora_floor['areas'];
$seatora_canvas = $seatora_floor['canvas'];
$seatora_ids    = wp_list_pluck( $seatora_areas, 'id' );
$seatora_area   = (int) Pos::arg( 'area', $seatora_areas ? $seatora_areas[0]['id'] : 0 );
$seatora_area   = in_array( $seatora_area, $seatora_ids, true ) ? $seatora_area : ( $seatora_areas ? $seatora_areas[0]['id'] : 0 );

// Tables held by a booking at the chosen time (only used when not live).
$seatora_booked = array();
if ( ! $seatora_live ) {
	$seatora_start = Reservations::local( $seatora_date, $seatora_time );
	$seatora_end   = $seatora_start->modify( '+' . (int) Settings::get( 'reservation_duration' ) . ' minutes' );
	foreach ( Reservations::busy_tables( $seatora_start, $seatora_end ) as $seatora_table_id => $seatora_row ) {
		$seatora_booked[ (int) $seatora_table_id ] = Reservations::to_array( $seatora_row );
	}
}

$seatora_day      = $seatora_live ? $seatora_today : $seatora_date;
$seatora_bookings = array_map( array( Reservations::class, 'to_array' ), Reservations::for_date( $seatora_day ) );
$seatora_bookings = array_values(
	array_filter(
		$seatora_bookings,
		function ( $seatora_b ) {
			return in_array( $seatora_b['status'], array( 'pending', 'confirmed', 'seated' ), true );
		}
	)
);
usort(
	$seatora_bookings,
	function ( $seatora_a, $seatora_b ) {
		return strcmp( $seatora_a['time'], $seatora_b['time'] );
	}
);
$seatora_pending = 0;
foreach ( Reservations::for_date( $seatora_today ) as $seatora_row ) {
	if ( 'pending' === $seatora_row->status ) {
		++$seatora_pending;
	}
}

$seatora_in_use = 0;
foreach ( $seatora_floor['tables'] as $seatora_t ) {
	if ( 'free' !== $seatora_t['status'] ) {
		++$seatora_in_use;
	}
}
$seatora_shown   = array_values(
	array_filter(
		$seatora_floor['tables'],
		function ( $seatora_t ) use ( $seatora_area ) {
			return (int) $seatora_t['area_id'] === $seatora_area;
		}
	)
);
$seatora_keep    = $seatora_live ? array() : array(
	'date' => $seatora_date,
	'time' => $seatora_time,
);
$seatora_seats_n = function ( $seatora_t ) {
	/* translators: %d: seats. */
	return sprintf( _n( '%d seat', '%d seats', (int) $seatora_t['seats'], 'seatora' ), (int) $seatora_t['seats'] );
};
?>
<div class="seatora-bar">
	<nav class="seatora-tabs" aria-label="<?php esc_attr_e( 'Floors', 'seatora' ); ?>">
		<?php foreach ( $seatora_areas as $seatora_a ) : ?>
			<a class="seatora-tab<?php echo (int) $seatora_a['id'] === $seatora_area ? ' is-active' : ''; ?>" href="<?php echo esc_url( Pos::url( array_merge( $seatora_keep, array( 'area' => $seatora_a['id'] ) ) ) ); ?>"><?php echo esc_html( $seatora_a['name'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<a class="seatora-btn" href="<?php echo esc_url( Pos::url( array( 'view' => 'bookings' ) ) ); ?>">
		<?php esc_html_e( 'Bookings', 'seatora' ); ?>
		<?php if ( $seatora_pending ) : ?>
			<span class="seatora-count"><?php echo esc_html( $seatora_pending ); ?></span>
		<?php endif; ?>
	</a>
	<?php Pos::form( 'new_takeaway' ); ?>
		<button type="submit" class="seatora-btn is-primary"><?php esc_html_e( '+ New takeaway', 'seatora' ); ?></button>
	</form>
	<span class="seatora-bar__count">
		<?php
		if ( $seatora_live ) {
			/* translators: 1: busy tables, 2: all tables. */
			echo esc_html( sprintf( __( '%1$d of %2$d tables in use', 'seatora' ), $seatora_in_use, count( $seatora_floor['tables'] ) ) );
		} else {
			/* translators: 1: booked tables, 2: all tables. */
			echo esc_html( sprintf( __( '%1$d of %2$d tables booked', 'seatora' ), count( $seatora_booked ), count( $seatora_floor['tables'] ) ) );
		}
		?>
	</span>
</div>

<form method="get" class="seatora-when" data-autosubmit>
	<input type="hidden" name="page" value="<?php echo esc_attr( \Seatora\Admin\Staff_App_Page::POS ); ?>" />
	<input type="hidden" name="area" value="<?php echo esc_attr( $seatora_area ); ?>" />
	<label for="seatora-when-date"><?php esc_html_e( 'Date & time', 'seatora' ); ?></label>
	<?php Pos::date_field( 'seatora-when-date', $seatora_date, $seatora_time, array( 'min' => $seatora_today ) ); ?>
	<noscript><button type="submit" class="seatora-btn"><?php esc_html_e( 'Show', 'seatora' ); ?></button></noscript>
	<?php if ( $seatora_live ) : ?>
		<span class="seatora-muted"><?php esc_html_e( 'Live: what is happening now. Pick a date and time to see the bookings then.', 'seatora' ); ?></span>
	<?php else : ?>
		<a class="seatora-btn" href="<?php echo esc_url( Pos::url( array( 'area' => $seatora_area ) ) ); ?>"><?php esc_html_e( 'Back to now', 'seatora' ); ?></a>
		<span class="seatora-muted">
			<?php
			/* translators: 1: day, 2: time. */
			echo esc_html( sprintf( __( 'Showing bookings for %1$s at %2$s. Open orders are only shown for now.', 'seatora' ), Pos::day( $seatora_date ), Pos::time( $seatora_time ) ) );
			?>
		</span>
	<?php endif; ?>
</form>

<div data-region="floor" data-poll="5000">
	<?php if ( ! $seatora_floor['tables'] ) : ?>
		<p class="seatora-empty"><?php esc_html_e( 'No tables yet. A manager can add them in WordPress under Seatora → Tables.', 'seatora' ); ?></p>
	<?php else : ?>
		<?php Map::open( $seatora_canvas['w'], Map::height( $seatora_shown, $seatora_canvas['h'] ), Map::width( $seatora_shown, $seatora_canvas['w'] ) ); ?>
		<?php
		foreach ( $seatora_shown as $seatora_t ) {
			$seatora_class = 'is-' . $seatora_t['status'];
			$seatora_badge = null;
			$seatora_meta  = $seatora_seats_n( $seatora_t );
			$seatora_tag   = 'a';
			$seatora_href  = '';
			$seatora_title = $seatora_t['name'];

			if ( $seatora_live ) {
				if ( $seatora_t['order'] ) {
					$seatora_href = Pos::order_url( $seatora_t['order']['id'] );
					$seatora_meta = $seatora_t['joined_with'] ? __( 'Joined', 'seatora' ) : Pos::money( $seatora_t['order']['total'] );
					if ( ! $seatora_t['joined_with'] && $seatora_t['order']['ready_count'] > 0 ) {
						$seatora_badge = array(
							'class' => 'is-ready',
							/* translators: %d: number of items. */
							'text'  => sprintf( __( '%d ready', 'seatora' ), $seatora_t['order']['ready_count'] ),
						);
					} elseif ( ! $seatora_t['joined_with'] && $seatora_t['order']['unsent_count'] > 0 ) {
						$seatora_badge = array(
							'class' => 'is-new',
							'text'  => __( 'Not sent', 'seatora' ),
						);
					}
				} elseif ( $seatora_t['reservation'] ) {
					$seatora_class = 'is-reserved';
					$seatora_href  = Pos::url(
						array(
							'view'  => 'reserved',
							'table' => $seatora_t['id'],
						)
					);
					$seatora_meta  = Pos::time( $seatora_t['reservation']['time'] );
					/* translators: 1: time, 2: guest name. */
					$seatora_title = sprintf( __( '%1$s · %2$s', 'seatora' ), $seatora_t['name'] . ' ' . Pos::time( $seatora_t['reservation']['time'] ), $seatora_t['reservation']['name'] );
				} else {
					$seatora_href = Pos::url(
						array(
							'view'  => 'seat',
							'table' => $seatora_t['id'],
						)
					);
				}//end if
			} elseif ( isset( $seatora_booked[ $seatora_t['id'] ] ) ) {
				$seatora_b     = $seatora_booked[ $seatora_t['id'] ];
				$seatora_class = 'is-reserved';
				$seatora_href  = Pos::url(
					array(
						'view' => 'booking',
						'id'   => $seatora_b['id'],
					)
				);
				$seatora_meta  = Pos::time( $seatora_b['time'] );
				$seatora_title = $seatora_t['name'] . ' · ' . Pos::time( $seatora_b['time'] ) . ' · ' . $seatora_b['name'];
			} else {
				$seatora_class = 'is-free';
				$seatora_tag   = 'span';
			}//end if

			$seatora_attrs = array( 'title' => $seatora_title );
			if ( 'a' === $seatora_tag ) {
				$seatora_attrs['href'] = $seatora_href;
			}
			Map::table(
				$seatora_t,
				$seatora_tag,
				$seatora_meta,
				array(
					'class' => $seatora_class,
					'attrs' => $seatora_attrs,
					'badge' => $seatora_badge,
				)
			);
		}//end foreach
		Map::close( $seatora_canvas['w'], Map::height( $seatora_shown, $seatora_canvas['h'] ) );
		?>
	<?php endif; ?>

	<section class="seatora-timeline">
		<header class="seatora-timeline__head">
			<h2>
				<?php
				if ( $seatora_live ) {
					esc_html_e( 'Today’s bookings', 'seatora' );
				} else {
					/* translators: %s: day. */
					echo esc_html( sprintf( __( 'Bookings · %s', 'seatora' ), Pos::day( $seatora_day ) ) );
				}
				?>
			</h2>
			<span class="seatora-muted">
				<?php
				/* translators: %d: number of bookings. */
				echo esc_html( sprintf( _n( '%d booking', '%d bookings', count( $seatora_bookings ), 'seatora' ), count( $seatora_bookings ) ) );
				?>
			</span>
		</header>
		<?php if ( ! $seatora_bookings ) : ?>
			<p class="seatora-empty"><?php esc_html_e( 'No bookings on this day.', 'seatora' ); ?></p>
		<?php endif; ?>
		<?php
		$seatora_status_label = array(
			'pending'   => __( 'To confirm', 'seatora' ),
			'confirmed' => __( 'Confirmed', 'seatora' ),
			'seated'    => __( 'Seated', 'seatora' ),
		);
		$seatora_ref_time     = $seatora_live ? $seatora_local_time : $seatora_time;
		$seatora_now_shown    = $seatora_day !== $seatora_today;
		?>
		<ol class="seatora-timeline__list">
			<?php foreach ( $seatora_bookings as $seatora_b ) : ?>
				<?php if ( ! $seatora_now_shown && $seatora_b['time'] > $seatora_local_time ) : ?>
					<li class="seatora-timeline__now"><span class="seatora-timeline__time"><?php echo esc_html( Pos::time( $seatora_local_time ) ); ?></span><span class="seatora-timeline__nowline"><?php esc_html_e( 'Now', 'seatora' ); ?></span></li>
					<?php $seatora_now_shown = true; ?>
				<?php endif; ?>
				<?php
				$seatora_running = $seatora_b['time'] <= $seatora_ref_time && $seatora_ref_time < $seatora_b['end_time'];
				$seatora_past    = $seatora_day === $seatora_today && $seatora_b['end_time'] <= $seatora_local_time;
				?>
				<li>
					<a class="seatora-timeline__item<?php echo $seatora_running ? ' is-running' : ''; ?><?php echo $seatora_past ? ' is-past' : ''; ?>" data-tables="<?php echo esc_attr( implode( ',', $seatora_b['table_ids'] ) ); ?>" href="
					<?php
					echo esc_url(
						Pos::url(
							array(
								'view' => 'booking',
								'id'   => $seatora_b['id'],
							)
						)
					);
					?>
													">
						<span class="seatora-timeline__time"><?php echo esc_html( Pos::time( $seatora_b['time'] ) ); ?><small class="seatora-timeline__end"><?php echo esc_html( Pos::time( $seatora_b['end_time'] ) ); ?></small></span>
						<span class="seatora-timeline__dot is-<?php echo esc_attr( $seatora_b['status'] ); ?>" aria-hidden="true"></span>
						<span class="seatora-timeline__card">
							<strong><?php echo esc_html( $seatora_b['name'] ); ?></strong>
							<span class="seatora-timeline__meta">
								<?php
								/* translators: %d: number of people. */
								echo esc_html( sprintf( _n( '%d person', '%d people', $seatora_b['party_size'], 'seatora' ), $seatora_b['party_size'] ) );
								echo ' · ' . esc_html( '' !== $seatora_b['table_name'] ? $seatora_b['table_name'] : __( 'No table yet', 'seatora' ) );
								?>
							</span>
							<span class="seatora-status is-<?php echo esc_attr( 'pending' === $seatora_b['status'] ? 'new' : $seatora_b['status'] ); ?>"><?php echo esc_html( $seatora_status_label[ $seatora_b['status'] ] ); ?></span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
			<?php if ( ! $seatora_now_shown && $seatora_bookings ) : ?>
				<li class="seatora-timeline__now"><span class="seatora-timeline__time"><?php echo esc_html( Pos::time( $seatora_local_time ) ); ?></span><span class="seatora-timeline__nowline"><?php esc_html_e( 'Now', 'seatora' ); ?></span></li>
			<?php endif; ?>
		</ol>
	</section>
</div>
