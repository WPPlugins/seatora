<?php
/**
 * Admin: one reservation's details (same layout as the order details page).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Audit_Log;
use Seatora\Clock;
use Seatora\Customers\Customers;
use Seatora\Floor\Floor;
use Seatora\Money;
use Seatora\Orders\Orders;
use Seatora\Reservations\Reservations;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Booking details page: header with badges, summary cards, guest & booking details,
 * activity; Progress, Actions, linked order on the right.
 */
final class Booking_Details {

	/**
	 * "Today, 7:30 pm" / "Yesterday, …" / "25 Nov 2026, …".
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function when( $ts ) {
		if ( ! $ts ) {
			return '—';
		}
		$day  = wp_date( 'Y-m-d', $ts );
		$time = wp_date( Settings::time_format(), $ts );
		if ( wp_date( 'Y-m-d' ) === $day ) {
			/* translators: %s: time. */
			return sprintf( __( 'Today, %s', 'seatora' ), $time );
		}
		if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
			/* translators: %s: time. */
			return sprintf( __( 'Yesterday, %s', 'seatora' ), $time );
		}
		return wp_date( get_option( 'date_format' ), $ts ) . ', ' . $time;
	}

	/**
	 * Staff name or a fallback.
	 *
	 * @param int    $user_id  User id.
	 * @param string $fallback Text when there is no user.
	 * @return string
	 */
	private static function who( $user_id, $fallback = '' ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : null;
		return $user ? $user->display_name : $fallback;
	}

	/**
	 * Progress steps from the booking and its log.
	 *
	 * @param object   $b    Booking row.
	 * @param object[] $logs Audit_Log::for_object( 'reservation', id ).
	 * @return array[] label, note, ts, state (done|current|waiting|skipped|stopped).
	 */
	private static function progress( $b, array $logs ) {
		$at        = function ( array $actions ) use ( $logs ) {
			foreach ( $logs as $log ) {
				if ( in_array( $log->action, $actions, true ) ) {
					return array( Clock::to_timestamp( $log->created_at ), (int) $log->user_id );
				}
			}
			return array( 0, 0 );
		};
		$created   = Clock::to_timestamp( $b->created_at );
		$confirmed = $at( array( 'reservation_confirm', 'reservation_confirmed' ) );
		if ( ! $confirmed[0] && 'online' !== $b->source && 'pending' !== $b->status ) {
			$confirmed = array( $created, (int) $b->created_by );
			// Staff bookings are confirmed at once.
		}
		$tabled = $at( array( 'reservation_table', 'reservation_confirm', 'reservation_confirmed' ) );
		$seated = $at( array( 'reservation_seated' ) );
		$info   = Reservations::tables_info( Reservations::table_ids( $b->id ) );
		$table  = $info['tables'] ? $info['tables'][0] : null;
		$order  = $b->order_id ? Orders::get( $b->order_id ) : null;

		$steps = array(
			array(
				__( 'Booked', 'seatora' ),
				'online' === $b->source ? __( 'Online booking', 'seatora' ) : sprintf( /* translators: %s: staff name. */ __( 'Added by %s', 'seatora' ), self::who( $b->created_by, __( 'staff', 'seatora' ) ) ),
				$created,
				true,
			),
			array(
				__( 'Confirmed', 'seatora' ),
				$confirmed[1] ? sprintf( /* translators: %s: staff name. */ __( 'By %s', 'seatora' ), self::who( $confirmed[1] ) ) : __( 'Booking accepted', 'seatora' ),
				$confirmed[0],
				(bool) $confirmed[0] || in_array( $b->status, array( 'confirmed', 'seated' ), true ),
			),
			array(
				__( 'Table set', 'seatora' ),
				/* translators: %s: table name. */
				$table ? sprintf( __( 'Table %s', 'seatora' ), $info['names'] ) : __( 'No table yet', 'seatora' ),
				$table ? $tabled[0] : 0,
				(bool) $table,
			),
			array(
				__( 'Seated', 'seatora' ),
				/* translators: %s: order number. */
				$order ? sprintf( __( 'Order #%s opened', 'seatora' ), number_format_i18n( $order->order_number ) ) : __( 'Guests at their table', 'seatora' ),
				$seated[0],
				'seated' === $b->status,
			),
			array(
				__( 'Order paid', 'seatora' ),
				$order ? Orders_Page::status_labels()[ $order->status ] ?? $order->status : __( 'Bill settled', 'seatora' ),
				$order && 'paid' === $order->status ? Clock::to_timestamp( $order->closed_at ) : 0,
				$order && 'paid' === $order->status,
			),
		);
		$end   = null;
		if ( 'cancelled' === $b->status ) {
			$c   = $at( array( 'reservation_cancel' ) );
			$end = array( __( 'Cancelled', 'seatora' ), $c[1] ? sprintf( /* translators: %s: staff name. */ __( 'By %s', 'seatora' ), self::who( $c[1] ) ) : '', $c[0] ? $c[0] : Clock::to_timestamp( $b->updated_at ) );
		} elseif ( 'no_show' === $b->status ) {
			$c   = $at( array( 'reservation_no_show' ) );
			$end = array( __( 'No-show', 'seatora' ), __( 'Guests did not come', 'seatora' ), $c[0] ? $c[0] : Clock::to_timestamp( $b->updated_at ) );
		}

		$closed  = null !== $end;
		$out     = array();
		$current = false;
		foreach ( $steps as $s ) {
			if ( $s[3] ) {
				$state = 'done';
			} elseif ( $closed ) {
				$state = 'skipped';
			} elseif ( ! $current ) {
				$state   = 'current';
				$current = true;
			} else {
				$state = 'waiting';
			}
			$out[] = array(
				'label' => $s[0],
				'note'  => $s[1],
				'ts'    => $s[3] ? (int) $s[2] : 0,
				'state' => $state,
			);
		}
		if ( $end ) {
			$out[] = array(
				'label' => $end[0],
				'note'  => $end[1],
				'ts'    => (int) $end[2],
				'state' => 'stopped',
			);
		}
		return $out;
	}

	/**
	 * Activity, newest first: booked + everything logged.
	 *
	 * @param object   $b    Booking row.
	 * @param object[] $logs Log rows.
	 * @return array[] ts, tag, text, who.
	 */
	private static function activity( $b, array $logs ) {
		$events = array(
			array(
				'ts'   => Clock::to_timestamp( $b->created_at ),
				'tag'  => __( 'Booking', 'seatora' ),
				'text' => 'online' === $b->source ? __( 'Booked online', 'seatora' ) : __( 'Booking added', 'seatora' ),
				'who'  => self::who( $b->created_by ),
			),
		);
		$texts  = array(
			'reservation_confirm'   => __( 'Booking confirmed', 'seatora' ),
			'reservation_confirmed' => __( 'Booking confirmed', 'seatora' ),
			'reservation_table'     => __( 'Table changed', 'seatora' ),
			'reservation_seated'    => __( 'Guests seated', 'seatora' ),
			'reservation_no_show'   => __( 'Marked as no-show', 'seatora' ),
			'reservation_cancel'    => __( 'Booking cancelled', 'seatora' ),
		);
		foreach ( $logs as $log ) {
			if ( 'reservation_created' === $log->action ) {
				continue;
				// Shown from the booking itself.
			}
			$events[] = array(
				'ts'   => Clock::to_timestamp( $log->created_at ),
				'tag'  => 'reservation_seated' === $log->action ? __( 'Table', 'seatora' ) : __( 'Booking', 'seatora' ),
				'text' => isset( $texts[ $log->action ] ) ? $texts[ $log->action ] : ucfirst( str_replace( array( 'reservation_', '_' ), array( '', ' ' ), $log->action ) ),
				'who'  => self::who( $log->user_id ),
			);
		}
		usort(
			$events,
			function ( $x, $y ) {
				return $y['ts'] <=> $x['ts'];
			}
		);
		return $events;
	}

	/**
	 * Render.
	 *
	 * @param int $id Booking id.
	 */
	public static function render( $id ) {
		$b    = Reservations::get( $id );
		$back = Reservations_Page::url( $b ? array( 'date' => substr( $b->starts_at, 0, 10 ) ) : array() );
		if ( ! $b ) {
			?>
			<div class="wrap seatora-page">
				<h1><?php esc_html_e( 'Booking not found', 'seatora' ); ?></h1>
				<p><a href="<?php echo esc_url( Reservations_Page::url() ); ?>"><?php esc_html_e( '← All reservations', 'seatora' ); ?></a></p>
			</div>
			<?php
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only notices.
		$notice = isset( $_GET['seatora_notice'] ) ? sanitize_key( $_GET['seatora_notice'] ) : '';
		$error  = isset( $_GET['seatora_error'] ) ? sanitize_text_field( wp_unslash( $_GET['seatora_error'] ) ) : '';
		// phpcs:enable
		$labels   = Reservations::status_labels();
		$logs     = Audit_Log::for_object( 'reservation', $id );
		$t_ids    = Reservations::table_ids( $b->id );
		$t_info   = Reservations::tables_info( $t_ids );
		$table    = $t_info['tables'] ? $t_info['tables'][0] : null;
		$order    = $b->order_id ? Orders::get( $b->order_id ) : null;
		$customer = $b->customer_id ? Customers::get( $b->customer_id ) : null;
		$cust     = $customer ? Customers::to_array( $customer ) : null;
		$start    = Reservations::local( substr( $b->starts_at, 0, 10 ), substr( $b->starts_at, 11, 5 ) );
		$time     = Reservations_Page::time_label( substr( $b->starts_at, 11, 5 ) ) . '–' . Reservations_Page::time_label( substr( $b->ends_at, 11, 5 ) );
		$day      = $start ? wp_date( 'l, ' . get_option( 'date_format' ), $start->getTimestamp() ) : substr( $b->starts_at, 0, 10 );
		$active   = in_array( $b->status, Reservations::ACTIVE, true );
		$party    = (int) $b->party_size;
		/* translators: %s: number of people. */
		$people = sprintf( _n( '%s person', '%s people', $party, 'seatora' ), number_format_i18n( $party ) );
		?>
		<div class="wrap seatora-page seatora-od">
			<div class="seatora-od__head">
				<a class="button seatora-od__back" href="<?php echo esc_url( $back ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'All reservations', 'seatora' ); ?></a>
				<h1>
					<?php
					/* translators: %s: booking number. */
					echo esc_html( sprintf( __( 'Booking #%s', 'seatora' ), number_format_i18n( $b->id ) ) );
					?>
				</h1>
				<span class="seatora-od__badges">
					<span class="seatora-badge"><?php echo 'online' === $b->source ? esc_html__( 'Online', 'seatora' ) : esc_html__( 'Staff', 'seatora' ); ?></span>
					<span class="seatora-badge is-<?php echo esc_attr( $b->status ); ?>"><?php echo esc_html( $labels[ $b->status ] ?? $b->status ); ?></span>
					<span class="seatora-od__ago"><span class="dashicons dashicons-clock" aria-hidden="true"></span>
						<?php
						/* translators: %s: time since, e.g. "3 hours". */
						echo esc_html( sprintf( __( 'Booked %s ago', 'seatora' ), human_time_diff( Clock::to_timestamp( $b->created_at ) ) ) );
						?>
					</span>
				</span>
				<span class="seatora-od__actions">
					<?php if ( $order ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( Orders_Page::order_url( $order->id ) ); ?>">
							<?php
							/* translators: %s: order number. */
							echo esc_html( sprintf( __( 'View order #%s', 'seatora' ), number_format_i18n( $order->order_number ) ) );
							?>
						</a>
					<?php endif; ?>
				</span>
			</div>
			<hr class="wp-header-end" />
			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible inline seatora-order-note"><p><?php esc_html_e( 'Booking updated.', 'seatora' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error inline seatora-order-note"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<div class="seatora-od__cards">
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-admin-users" aria-hidden="true"></span>
					<span><small><?php esc_html_e( 'Guest', 'seatora' ); ?></small><strong><?php echo esc_html( $b->name ); ?></strong><span><?php echo esc_html( $b->phone ); ?></span></span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>
					<span><small><?php esc_html_e( 'Date & time', 'seatora' ); ?></small><strong><?php echo esc_html( $time ); ?></strong><span><?php echo esc_html( $day ); ?></span></span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-groups" aria-hidden="true"></span>
					<span><small><?php esc_html_e( 'Party', 'seatora' ); ?></small><strong><?php echo esc_html( $people ); ?></strong><span><?php echo 'online' === $b->source ? esc_html__( 'Booked online', 'seatora' ) : esc_html__( 'Phone or walk-in', 'seatora' ); ?></span></span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-food" aria-hidden="true"></span>
					<span>
						<small><?php echo count( $t_info['tables'] ) > 1 ? esc_html__( 'Tables', 'seatora' ) : esc_html__( 'Table', 'seatora' ); ?></small>
						<strong><?php echo $table ? esc_html( $t_info['names'] ) : esc_html__( 'Not set yet', 'seatora' ); ?></strong>
						<?php if ( $table ) : ?>
							<?php $line = Reservations_Page::seats_line( $t_info['seats'], $party ); ?>
							<span class="seatora-tp__fit <?php echo esc_attr( $line['class'] ); ?>"><?php echo esc_html( $line['text'] ); ?></span>
						<?php else : ?>
							<span><?php esc_html_e( 'Choose tables on the right', 'seatora' ); ?></span>
						<?php endif; ?>
					</span>
				</div>
			</div>

			<div class="seatora-od__cols">
				<div class="seatora-od__main">
					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><span class="dashicons dashicons-id" aria-hidden="true"></span><?php esc_html_e( 'Guest & booking details', 'seatora' ); ?></h2>
						</header>
						<div class="seatora-od__pair">
							<div class="seatora-od__inner">
								<h3><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php esc_html_e( 'Guest details', 'seatora' ); ?></h3>
								<dl class="seatora-od__dl">
									<dt><?php esc_html_e( 'First name', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( '' !== $b->first_name ? $b->first_name : $b->name ); ?></dd>
									<dt><?php esc_html_e( 'Last name', 'seatora' ); ?></dt>
									<dd><?php echo '' !== $b->last_name ? esc_html( $b->last_name ) : '—'; ?></dd>
									<dt><?php esc_html_e( 'Phone', 'seatora' ); ?></dt>
									<dd><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $b->phone ) ); ?>"><?php echo esc_html( $b->phone ); ?></a></dd>
									<dt><?php esc_html_e( 'Email', 'seatora' ); ?></dt>
									<dd><?php echo '' !== $b->email ? '<a href="' . esc_url( 'mailto:' . $b->email ) . '">' . esc_html( $b->email ) . '</a>' : esc_html__( 'Not provided', 'seatora' ); ?></dd>
									<?php if ( $cust ) : ?>
										<dt><?php esc_html_e( 'Visits', 'seatora' ); ?></dt>
										<dd>
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: number of paid visits, 2: money spent. */
													__( '%1$s paid visits · %2$s spent', 'seatora' ),
													number_format_i18n( $cust['visits'] ),
													Money::format( $cust['spent'] )
												)
											);
											?>
										</dd>
									<?php endif; ?>
								</dl>
								<?php if ( $cust ) : ?>
									<a class="seatora-od__more" href="<?php echo esc_url( Customers_Page::url( array( 'edit' => $cust['id'] ) ) ); ?>"><?php esc_html_e( 'View customer profile', 'seatora' ); ?></a>
								<?php endif; ?>
							</div>
							<div class="seatora-od__inner">
								<h3><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e( 'Booking details', 'seatora' ); ?></h3>
								<dl class="seatora-od__dl">
									<dt><?php esc_html_e( 'Date', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( $day ); ?></dd>
									<dt><?php esc_html_e( 'Time', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( $time ); ?></dd>
									<dt><?php esc_html_e( 'People', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( $people ); ?></dd>
									<dt><?php echo count( $t_info['tables'] ) > 1 ? esc_html__( 'Tables', 'seatora' ) : esc_html__( 'Table', 'seatora' ); ?></dt>
									<dd><?php echo $table ? esc_html( $t_info['names'] ) : '—'; ?></dd>
									<dt><?php esc_html_e( 'Booked', 'seatora' ); ?></dt>
									<dd>
										<?php
										$booked = self::when( Clock::to_timestamp( $b->created_at ) );
										echo esc_html(
											'online' === $b->source
												/* translators: %s: date and time. */
												? sprintf( __( '%s · online booking', 'seatora' ), $booked )
												/* translators: 1: date and time, 2: staff name. */
												: sprintf( __( '%1$s by %2$s', 'seatora' ), $booked, self::who( $b->created_by, __( 'staff', 'seatora' ) ) )
										);
										?>
									</dd>
									<?php if ( '' !== $b->note ) : ?>
										<dt><?php esc_html_e( 'Note', 'seatora' ); ?></dt>
										<dd class="seatora-ol__note"><?php echo esc_html( $b->note ); ?></dd>
									<?php endif; ?>
								</dl>
							</div>
						</div>
					</section>

					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><span class="dashicons dashicons-backup" aria-hidden="true"></span><?php esc_html_e( 'Activity', 'seatora' ); ?></h2>
						</header>
						<ol class="seatora-od__activity">
							<?php foreach ( self::activity( $b, $logs ) as $event ) : ?>
								<li>
									<span class="seatora-od__dot" aria-hidden="true"></span>
									<div>
										<span class="seatora-od__meta">
											<span class="seatora-badge"><?php echo esc_html( $event['tag'] ); ?></span>
											<?php echo esc_html( self::when( $event['ts'] ) ); ?>
											<?php if ( '' !== $event['who'] ) : ?>
												· <strong><?php echo esc_html( $event['who'] ); ?></strong>
											<?php endif; ?>
										</span>
										<p><?php echo esc_html( $event['text'] ); ?></p>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					</section>
				</div>

				<aside class="seatora-od__side">
					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><span class="dashicons dashicons-flag" aria-hidden="true"></span><?php esc_html_e( 'Progress', 'seatora' ); ?></h2>
						</header>
						<ol class="seatora-steps">
							<?php foreach ( self::progress( $b, $logs ) as $step ) : ?>
								<li class="is-<?php echo esc_attr( $step['state'] ); ?>">
									<span class="seatora-steps__mark" aria-hidden="true">
										<?php if ( 'done' === $step['state'] ) : ?>
											<span class="dashicons dashicons-yes"></span>
										<?php elseif ( 'stopped' === $step['state'] ) : ?>
											<span class="dashicons dashicons-no-alt"></span>
										<?php endif; ?>
									</span>
									<span class="seatora-steps__text">
										<strong><?php echo esc_html( $step['label'] ); ?></strong>
										<?php if ( '' !== $step['note'] ) : ?>
											<span><?php echo esc_html( $step['note'] ); ?></span>
										<?php endif; ?>
									</span>
									<span class="seatora-steps__time">
										<?php
										if ( $step['ts'] ) {
											echo esc_html( wp_date( Settings::time_format(), $step['ts'] ) );
										} elseif ( 'current' === $step['state'] ) {
											esc_html_e( 'Next', 'seatora' );
										} elseif ( 'skipped' === $step['state'] ) {
											esc_html_e( 'Skipped', 'seatora' );
										}
										?>
									</span>
								</li>
							<?php endforeach; ?>
						</ol>
					</section>

					<?php if ( $active ) : ?>
						<section class="seatora-box">
							<header class="seatora-box__head">
								<h2 class="seatora-box__title"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Actions', 'seatora' ); ?></h2>
							</header>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seatora-bd__form">
								<input type="hidden" name="action" value="seatora_reservation_action" />
								<input type="hidden" name="reservation_id" value="<?php echo esc_attr( $b->id ); ?>" />
								<input type="hidden" name="date" value="<?php echo esc_attr( substr( $b->starts_at, 0, 10 ) ); ?>" />
								<input type="hidden" name="keep[booking_id]" value="<?php echo esc_attr( $b->id ); ?>" />
								<?php wp_nonce_field( 'seatora_reservation_' . $b->id ); ?>
								<label for="seatora-bd-tables"><?php esc_html_e( 'Tables', 'seatora' ); ?></label>
								<?php
								Reservations_Page::tables_picker(
									Floor::tables(),
									$t_ids,
									$party,
									array(
										'id'   => 'seatora-bd-tables',
										'busy' => Reservations::busy_tables( new \DateTimeImmutable( $b->starts_at, wp_timezone() ), new \DateTimeImmutable( $b->ends_at, wp_timezone() ), (int) $b->id ),
									)
								);
								?>
								<span class="seatora-bd__buttons">
									<?php if ( 'pending' === $b->status ) : ?>
										<button type="submit" name="do" value="confirm" class="button button-primary"><?php esc_html_e( 'Confirm booking', 'seatora' ); ?></button>
									<?php else : ?>
										<button type="submit" name="do" value="table" class="button button-primary"><?php esc_html_e( 'Save tables', 'seatora' ); ?></button>
										<button type="submit" name="do" value="no_show" class="button"><?php esc_html_e( 'Mark as no-show', 'seatora' ); ?></button>
									<?php endif; ?>
								</span>
								<button type="submit" name="do" value="cancel" class="button-link button-link-delete seatora-bd__cancel"><?php esc_html_e( 'Cancel booking', 'seatora' ); ?></button>
							</form>
							<p class="seatora-box__foot"><?php esc_html_e( 'Guests are seated from the POS (Bookings), which opens their order.', 'seatora' ); ?></p>
						</section>
					<?php endif; ?>

					<?php if ( $order ) : ?>
						<section class="seatora-box">
							<header class="seatora-box__head">
								<h2 class="seatora-box__title"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><?php esc_html_e( 'Order', 'seatora' ); ?></h2>
								<span class="seatora-badge is-<?php echo esc_attr( $order->status ); ?>"><?php echo esc_html( Orders_Page::status_labels()[ $order->status ] ?? $order->status ); ?></span>
							</header>
							<dl class="seatora-sums">
								<dt><?php esc_html_e( 'Order', 'seatora' ); ?></dt>
								<dd><a href="<?php echo esc_url( Orders_Page::order_url( $order->id ) ); ?>">#<?php echo esc_html( number_format_i18n( $order->order_number ) ); ?></a></dd>
								<dt class="is-total"><?php esc_html_e( 'Total', 'seatora' ); ?></dt>
								<dd class="is-total"><?php echo esc_html( Money::format( $order->total ) ); ?></dd>
							</dl>
						</section>
					<?php endif; ?>

					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><?php esc_html_e( 'More', 'seatora' ); ?></h2>
						</header>
						<p class="seatora-od__links">
							<a href="
							<?php
							echo esc_url(
								Reservations_Page::url(
									array(
										'period' => 'custom',
										'from'   => '2000-01-01',
										'to'     => wp_date( 'Y-m-d', time() + YEAR_IN_SECONDS ),
										's'      => $b->phone,
									)
								)
							);
							?>
										"><?php esc_html_e( 'All bookings by this guest', 'seatora' ); ?></a>
							<?php if ( $cust ) : ?>
								<br /><a href="
								<?php
								echo esc_url(
									Orders_Page::url(
										array(
											'period' => 'all',
											's'      => $cust['phone'],
										)
									)
								);
								?>
												"><?php esc_html_e( 'All orders by this guest', 'seatora' ); ?></a>
							<?php endif; ?>
						</p>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}
}
