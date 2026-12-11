<?php
/**
 * Admin: orders (read-only list + order details). Changing orders stays in the POS.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Audit_Log;
use Seatora\Clock;
use Seatora\Money;
use Seatora\Orders\Orders;
use Seatora\Reservations\Reservations;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Orders page.
 */
final class Orders_Page {

	const SLUG = 'seatora-orders';

	/**
	 * Hook in (before the page loads, so Screen Options can be saved).
	 */
	public static function init() {
		add_filter( 'set_screen_option_' . Orders_List_Table::PER_PAGE_OPTION, array( Admin_Ui::class, 'save_per_page' ), 10, 3 );
	}

	/**
	 * Screen Options (columns + orders per page) once the page hook is known.
	 *
	 * @param string $hook Page hook suffix.
	 */
	public static function screen( $hook ) {
		Admin_Ui::list_screen( $hook, array( Orders_List_Table::class, 'columns' ), Orders_List_Table::PER_PAGE_OPTION, __( 'Orders per page', 'seatora' ), 'order_id' );
	}

	/**
	 * URL of the page.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of one order's details. Uses `order_id`: `order` is WordPress's sort direction (asc/desc).
	 *
	 * @param int $id Order id.
	 * @return string
	 */
	public static function order_url( $id ) {
		return self::url( array( 'order_id' => (int) $id ) );
	}

	/**
	 * Order status labels.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			'open'      => __( 'Open', 'seatora' ),
			'billed'    => __( 'Billed', 'seatora' ),
			'paid'      => __( 'Paid', 'seatora' ),
			'cancelled' => __( 'Cancelled', 'seatora' ),
			'merged'    => __( 'Merged', 'seatora' ),
		);
	}

	/**
	 * Line status labels (same words as the POS).
	 *
	 * @return array<string,string>
	 */
	private static function line_labels() {
		return array(
			'new'     => __( 'Not sent', 'seatora' ),
			'pending' => __( 'In kitchen', 'seatora' ),
			'cooking' => __( 'Cooking', 'seatora' ),
			'ready'   => __( 'Ready', 'seatora' ),
			'served'  => __( 'Served', 'seatora' ),
			'void'    => __( 'Void', 'seatora' ),
		);
	}

	/**
	 * Time label in the Seatora time format.
	 *
	 * @param int  $ts       Unix time.
	 * @param bool $with_day Add the date.
	 * @return string
	 */
	private static function when( $ts, $with_day = false ) {
		if ( ! $ts ) {
			return '—';
		}
		$time = wp_date( Settings::time_format(), $ts );
		return $with_day ? wp_date( get_option( 'date_format' ), $ts ) . ', ' . $time : $time;
	}

	/**
	 * Day filter typed as day/month/year, with a calendar button (assets/js/admin.js, .seatora-day).
	 * Without JS it is a plain text field; the server reads d/m/Y and Y-m-d.
	 *
	 * @param \DateTimeImmutable $day         Shown day.
	 * @param string             $name        Field name.
	 * @param bool               $auto_submit Load the day as soon as it is picked.
	 */
	public static function day_field( \DateTimeImmutable $day, $name = 'date', $auto_submit = true ) {
		$labels = array(
			'open'    => __( 'Choose a day', 'seatora' ),
			'prev'    => __( 'Previous month', 'seatora' ),
			'next'    => __( 'Next month', 'seatora' ),
			'today'   => __( 'Today', 'seatora' ),
			'invalid' => __( 'Use day/month/year, e.g. 25/11/2026.', 'seatora' ),
		);
		?>
		<span class="seatora-day"<?php echo $auto_submit ? ' data-submit' : ''; ?> data-today="<?php echo esc_attr( Reservations::now()->format( 'Y-m-d' ) ); ?>" data-week-start="<?php echo esc_attr( (int) get_option( 'start_of_week', 1 ) ); ?>" data-labels="<?php echo esc_attr( wp_json_encode( $labels ) ); ?>">
			<input type="text" name="<?php echo esc_attr( $name ); ?>" class="seatora-day__input" value="<?php echo esc_attr( $day->format( 'd/m/Y' ) ); ?>" placeholder="<?php esc_attr_e( 'dd/mm/yyyy', 'seatora' ); ?>" inputmode="numeric" autocomplete="off" aria-label="<?php esc_attr_e( 'Day (day/month/year)', 'seatora' ); ?>" />
			<button type="button" class="seatora-day__toggle" aria-label="<?php echo esc_attr( $labels['open'] ); ?>" aria-haspopup="dialog" aria-expanded="false" hidden><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span></button>
		</span>
		<?php
	}

	/**
	 * Render the page: one order when ?order_id= is set, else the list.
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		if ( $id ) {
			self::render_order( $id );
			return;
		}
		self::render_list();
	}

	/**
	 * Date presets (same keys as Reports::period(), plus all time and custom).
	 *
	 * @return array<string,string>
	 */
	private static function periods() {
		return array(
			'today'     => __( 'Today', 'seatora' ),
			'yesterday' => __( 'Yesterday', 'seatora' ),
			'last7'     => __( 'Last 7 days', 'seatora' ),
			'month'     => __( 'This month', 'seatora' ),
			'all'       => __( 'All time', 'seatora' ),
			'custom'    => __( 'Custom', 'seatora' ),
		);
	}

	/**
	 * Orders list: date presets, stat cards, status tabs, type + search filter bar.
	 */
	private static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '';
		$from   = isset( $_GET['from'] ) ? Reservations_Page::parse_dmy( sanitize_text_field( wp_unslash( $_GET['from'] ) ) ) : '';
		$to     = isset( $_GET['to'] ) ? Reservations_Page::parse_dmy( sanitize_text_field( wp_unslash( $_GET['to'] ) ) ) : '';
		$date   = isset( $_GET['date'] ) ? Reservations_Page::parse_dmy( sanitize_text_field( wp_unslash( $_GET['date'] ) ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		// phpcs:enable

		// One day (from the Dashboard / an order's "All orders" link) is a custom range of one day.
		if ( Reservations::local( $date ) ) {
			$period = 'custom';
			$from   = $date;
			$to     = $date;
		}
		$periods = self::periods();
		$period  = isset( $periods[ $period ] ) ? $period : 'today';
		if ( 'custom' === $period ) {
			$from = Reservations::local( $from ) ? $from : Reservations::now()->format( 'Y-m-d' );
			$to   = Reservations::local( $to ) ? $to : $from;
			if ( $from > $to ) {
				list( $from, $to ) = array( $to, $from );
			}
		} elseif ( 'all' === $period ) {
			$from = '';
			$to   = '';
		} else {
			list( $from, $to ) = \Seatora\Reports\Reports::period( $period );
		}

		$labels = self::status_labels();
		$status = isset( $labels[ $status ] ) && 'merged' !== $status ? $status : '';
		$type   = in_array( $type, Orders::TYPES, true ) ? $type : '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '';
		// phpcs:enable

		// Query args that keep the current view (filters + sorting) when one filter changes.
		$keep = array_filter(
			array(
				'period'  => $period,
				'from'    => 'custom' === $period ? $from : '',
				'to'      => 'custom' === $period ? $to : '',
				'type'    => $type,
				's'       => $search,
				'status'  => $status,
				'orderby' => $orderby,
				'order'   => $order,
			)
		);
		$link = function ( array $change ) use ( $keep ) {
			return self::url( array_filter( array_merge( $keep, $change ) ) );
		};

		$table = new Orders_List_Table(
			array(
				'from'         => $from,
				'to'           => $to,
				'type'         => $type,
				'search'       => $search,
				'status'       => $status,
				'many_days'    => '' === $from || $from !== $to,
				'all_time_url' => 'all' !== $period && ( '' !== $search || $status || $type )
					? $link(
						array(
							'period' => 'all',
							'from'   => '',
							'to'     => '',
						)
					)
					: '',
			)
		);
		$table->prepare_items();
		$result = $table->result;

		$fmt   = get_option( 'date_format' );
		$range = '';
		if ( '' !== $from ) {
			$range = $from === $to
				? wp_date( 'l, ' . $fmt, Reservations::local( $from )->getTimestamp() )
				: wp_date( $fmt, Reservations::local( $from )->getTimestamp() ) . ' – ' . wp_date( $fmt, Reservations::local( $to )->getTimestamp() );
		}
		?>
		<div class="wrap seatora-page">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Orders', 'seatora' ); ?></h1>
					<p class="seatora-dash__date"><?php echo esc_html( '' !== $range ? $range : __( 'All time', 'seatora' ) ); ?> · <?php esc_html_e( 'Orders are changed and paid on the POS.', 'seatora' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end" />

			<p class="seatora-newrow">
				<a class="button button-primary seatora-newrow__btn" href="<?php echo esc_url( Staff_App_Page::pos_url() ); ?>"><?php esc_html_e( 'Open POS', 'seatora' ); ?></a>
			</p>

			<div class="seatora-datebar">
				<nav class="seatora-seg" aria-label="<?php esc_attr_e( 'Period', 'seatora' ); ?>">
					<span class="seatora-seg__label"><?php esc_html_e( 'Date', 'seatora' ); ?></span>
					<?php foreach ( $periods as $key => $label ) : ?>
						<?php
						$url = 'custom' === $key
							? $link(
								array(
									'period' => 'custom',
									'from'   => '' !== $from ? $from : Reservations::now()->format( 'Y-m-d' ),
									'to'     => '' !== $to ? $to : Reservations::now()->format( 'Y-m-d' ),
									'paged'  => '',
								)
							)
							: $link(
								array(
									'period' => $key,
									'from'   => '',
									'to'     => '',
									'paged'  => '',
								)
							);
						?>
						<a class="seatora-seg__item<?php echo $period === $key ? ' is-current' : ''; ?>" href="<?php echo esc_url( $url ); ?>"<?php echo $period === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<?php if ( 'custom' === $period ) : ?>
					<form method="get" class="seatora-range">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<input type="hidden" name="period" value="custom" />
						<?php foreach ( array_intersect_key( $keep, array_flip( array( 'type', 's', 'status' ) ) ) as $k => $v ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
						<?php endforeach; ?>
						<label><span><?php esc_html_e( 'From', 'seatora' ); ?></span> <?php self::day_field( Reservations::local( $from ), 'from', false ); ?></label>
						<label><span><?php esc_html_e( 'To', 'seatora' ); ?></span> <?php self::day_field( Reservations::local( $to ), 'to', false ); ?></label>
						<button class="button button-primary"><?php esc_html_e( 'Apply', 'seatora' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<?php
			Admin_Ui::stat_cards(
				array(
					array(
						__( 'Orders', 'seatora' ),
						number_format_i18n( array_sum( $result['counts'] ) ),
						'clipboard',
						'blue',
						'takeaway' === $type ? __( 'Takeaway only', 'seatora' ) : ( 'dine_in' === $type ? __( 'Dine-in only', 'seatora' ) : __( 'All order types', 'seatora' ) ),
					),
					array( __( 'Open now', 'seatora' ), number_format_i18n( $result['counts']['open'] + $result['counts']['billed'] ), 'clock', 'orange', __( 'Not paid yet', 'seatora' ) ),
					array( __( 'Paid', 'seatora' ), number_format_i18n( $result['counts']['paid'] ), 'yes-alt', 'pink', __( 'Closed and paid', 'seatora' ) ),
					array( __( 'Sales', 'seatora' ), Money::format( $result['sums']['paid'] ), 'money-alt', 'purple', __( 'Paid orders only', 'seatora' ) ),
				),
				'row'
			);
			?>

			<div class="seatora-listcard">
				<nav class="seatora-filters" aria-label="<?php esc_attr_e( 'Filter by status', 'seatora' ); ?>">
					<?php
					$filters = array_merge( array( '' => __( 'All', 'seatora' ) ), array_diff_key( $labels, array( 'merged' => 1 ) ) );
					foreach ( $filters as $key => $label ) :
						$count   = '' === $key ? array_sum( $result['counts'] ) : $result['counts'][ $key ];
						$current = $key === $status;
						?>
						<a class="seatora-filters__item<?php echo $current ? ' is-current' : ''; ?>" href="
						<?php
						echo esc_url(
							$link(
								array(
									'status' => $key,
									'paged'  => '',
								)
							)
						);
						?>
													"<?php echo $current ? ' aria-current="true"' : ''; ?>>
							<?php echo esc_html( $label ); ?> <span class="seatora-filters__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="seatora-filterbar">
					<div class="seatora-seg is-boxed" role="group" aria-label="<?php esc_attr_e( 'Order type', 'seatora' ); ?>">
						<span class="seatora-seg__label"><?php esc_html_e( 'Type', 'seatora' ); ?></span>
						<?php
						$types = array(
							''         => __( 'All', 'seatora' ),
							'dine_in'  => __( 'Dine-in', 'seatora' ),
							'takeaway' => __( 'Takeaway', 'seatora' ),
						);
						foreach ( $types as $key => $label ) :
							?>
							<a class="seatora-seg__item<?php echo $type === $key ? ' is-current' : ''; ?>" href="
							<?php
							echo esc_url(
								$link(
									array(
										'type'  => $key,
										'paged' => '',
									)
								)
							);
							?>
													"<?php echo $type === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</div>
					<form method="get" class="seatora-searchbox" role="search">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<?php foreach ( array_diff_key( $keep, array( 's' => 1 ) ) as $k => $v ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
						<?php endforeach; ?>
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<label class="screen-reader-text" for="seatora-o-search"><?php esc_html_e( 'Search orders', 'seatora' ); ?></label>
						<input id="seatora-o-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search order #, customer, phone, table or item…', 'seatora' ); ?>" />
					</form>
				</div>

				<?php $table->display(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Fulfilment steps from what the order records (times are Unix timestamps, 0 = not yet).
	 *
	 * @param array    $order Orders::to_array().
	 * @param object   $row   Order row.
	 * @param object[] $lines Raw order item rows.
	 * @return array[] key, label, note, ts, state (done|current|waiting|skipped|stopped).
	 */
	private static function fulfilment( array $order, $row, array $lines ) {
		$live   = array_filter(
			$lines,
			function ( $l ) {
				return 'void' !== $l->status;
			}
		);
		$sent   = array_filter(
			$live,
			function ( $l ) {
				return ! empty( $l->sent_at );
			}
		);
		$first  = $sent ? min( array_map( array( Clock::class, 'to_timestamp' ), wp_list_pluck( $sent, 'sent_at' ) ) ) : 0;
		$rounds = $sent ? count( array_unique( wp_list_pluck( $sent, 'round' ) ) ) : 0;
		$when   = function ( array $statuses ) use ( $live ) {
			if ( ! $live ) {
				return 0;
			}
			foreach ( $live as $l ) {
				if ( ! in_array( $l->status, $statuses, true ) ) {
					return 0;
				}
			}
			return max( array_map( array( Clock::class, 'to_timestamp' ), wp_list_pluck( $live, 'status_changed_at' ) ) );
		};
		$ready  = $when( array( 'ready', 'served' ) );
		$served = $when( array( 'served' ) );
		$staff  = get_userdata( (int) $row->opened_by );

		$steps = array(
			array( 'opened', __( 'Opened', 'seatora' ), $staff ? sprintf( /* translators: %s: staff name. */ __( 'Order taken by %s', 'seatora' ), $staff->display_name ) : __( 'Order taken', 'seatora' ), $order['opened_at'] ),
			array( 'sent', __( 'Sent to kitchen', 'seatora' ), $rounds > 1 ? sprintf( /* translators: %d: number of rounds. */ _n( '%d round', '%d rounds', $rounds, 'seatora' ), $rounds ) : __( 'Kitchen has the ticket', 'seatora' ), $first ),
			array( 'ready', __( 'Ready', 'seatora' ), __( 'Food is ready', 'seatora' ), $ready ),
			array( 'served', __( 'Served', 'seatora' ), 'takeaway' === $order['type'] ? __( 'Handed to the customer', 'seatora' ) : __( 'Food at the table', 'seatora' ), $served ),
			array( 'billed', __( 'Bill printed', 'seatora' ), __( 'Bill given to the guest', 'seatora' ), $order['billed_at'] ),
			array( 'paid', __( 'Paid', 'seatora' ), __( 'Payment taken', 'seatora' ), 'paid' === $order['status'] ? $order['closed_at'] : 0 ),
		);
		if ( 'cancelled' === $order['status'] ) {
			$by      = get_userdata( (int) $row->cancelled_by );
			$steps[] = array(
				'cancelled',
				__( 'Cancelled', 'seatora' ),
				trim( ( $by ? $by->display_name . ': ' : '' ) . $row->cancel_reason, ': ' ),
				$order['closed_at'],
			);
		}

		// On a closed order, a step that never happened was skipped (e.g. pay-first takeaway: no bill).
		$closed  = ! in_array( $order['status'], Orders::OPEN_STATUSES, true );
		$out     = array();
		$current = false;
		foreach ( $steps as $s ) {
			$state = $s[3] ? 'done' : 'waiting';
			if ( 'cancelled' === $s[0] ) {
				$state = 'stopped';
			} elseif ( ! $s[3] && $closed ) {
				$state = 'skipped';
			} elseif ( ! $s[3] && ! $current && in_array( $order['status'], Orders::OPEN_STATUSES, true ) ) {
				$state   = 'current';
				$current = true;
			}
			$out[] = array(
				'key'   => $s[0],
				'label' => $s[1],
				'note'  => $s[2],
				'ts'    => (int) $s[3],
				'state' => $state,
			);
		}
		return $out;
	}

	/**
	 * Activity list (newest first): opened, kitchen rounds, payments, voids, cancel.
	 *
	 * @param array    $order Orders::to_array().
	 * @param object[] $lines Raw order item rows.
	 * @return array[] ts, tag, text, who.
	 */
	private static function activity( array $order, array $lines ) {
		$events = array(
			array(
				'ts'   => $order['opened_at'],
				'tag'  => __( 'Order', 'seatora' ),
				'text' => __( 'Order opened', 'seatora' ),
				'who'  => $order['opened_by'],
			),
		);
		$rounds = array();
		foreach ( $lines as $l ) {
			if ( $l->sent_at && 'void' !== $l->status ) {
				$rounds[ (int) $l->round ][] = (int) $l->quantity . '× ' . $l->name;
			}
		}
		foreach ( $rounds as $round => $names ) {
			$sent     = array_filter(
				$lines,
				function ( $l ) use ( $round ) {
					return (int) $l->round === $round && $l->sent_at;
				}
			);
			$events[] = array(
				'ts'   => min( array_map( array( Clock::class, 'to_timestamp' ), wp_list_pluck( $sent, 'sent_at' ) ) ),
				'tag'  => __( 'Kitchen', 'seatora' ),
				/* translators: 1: round number, 2: items. */
				'text' => sprintf( __( 'Round %1$d sent: %2$s', 'seatora' ), $round, implode( ', ', $names ) ),
				'who'  => '',
			);
		}
		foreach ( Audit_Log::for_object( 'order', $order['id'] ) as $log ) {
			$who  = get_userdata( (int) $log->user_id );
			$d    = $log->details;
			$text = '';
			$tag  = __( 'Order', 'seatora' );
			switch ( $log->action ) {
				case 'payment':
					$tag  = __( 'Payment', 'seatora' );
					$text = sprintf(
						/* translators: 1: amount, 2: payment method. */
						__( '%1$s paid by %2$s', 'seatora' ),
						Money::format( isset( $d['amount'] ) ? $d['amount'] : 0 ),
						isset( $d['method'] ) ? $d['method'] : '—'
					);
					if ( ! empty( $d['change'] ) && (float) $d['change'] > 0 ) {
						/* translators: %s: change amount. */
						$text .= ' · ' . sprintf( __( 'change %s', 'seatora' ), Money::format( $d['change'] ) );
					}
					break;
				case 'item_void':
					$tag  = __( 'Kitchen', 'seatora' );
					$text = __( 'Item voided', 'seatora' ) . ( ! empty( $d['reason'] ) ? ': ' . $d['reason'] : '' );
					break;
				case 'order_cancel':
					$text = __( 'Order cancelled', 'seatora' ) . ( ! empty( $d['reason'] ) ? ': ' . $d['reason'] : '' );
					break;
				default:
					$text = ucfirst( str_replace( '_', ' ', $log->action ) );
			}//end switch
			$events[] = array(
				'ts'   => Clock::to_timestamp( $log->created_at ),
				'tag'  => $tag,
				'text' => $text,
				'who'  => $who ? $who->display_name : '',
			);
		}//end foreach
		usort(
			$events,
			function ( $a, $b ) {
				return $b['ts'] <=> $a['ts'];
			}
		);
		return $events;
	}

	/**
	 * One order (RestroPress-style layout, read-only): header with badges, summary cards,
	 * items, customer & service details, activity; Fulfilment and Payment on the right.
	 *
	 * @param int $id Order id.
	 */
	private static function render_order( $id ) {
		$order = Orders::to_array( $id );
		$row   = Orders::get( $id );
		$back  = self::url( $row ? array( 'date' => $row->business_date ) : array() );
		if ( ! $order ) {
			?>
			<div class="wrap seatora-page">
				<h1><?php esc_html_e( 'Order not found', 'seatora' ); ?></h1>
				<p><a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( '← All orders', 'seatora' ); ?></a></p>
			</div>
			<?php
			return;
		}
		$labels   = self::status_labels();
		$lines_lb = self::line_labels();
		$lines    = Orders::items( $id );
		$day      = Reservations::local( $row->business_date );
		$takeaway = 'takeaway' === $order['type'];
		$where    = $takeaway ? __( 'Takeaway', 'seatora' ) : ( $order['table_name'] ? $order['table_name'] : '—' );
		$live     = array_filter(
			$order['items'],
			function ( $i ) {
				return 'void' !== $i['status'];
			}
		);
		$qty      = array_sum( wp_list_pluck( $live, 'quantity' ) );
		$merged   = $order['merged_into'] ? Orders::get( $order['merged_into'] ) : null;
		$methods  = array_unique( wp_list_pluck( $order['payments'], 'method' ) );
		$paid     = (float) $order['paid_total'];
		$due      = (float) $order['due'];
		if ( 'paid' === $order['status'] ) {
			$pay_state = array( 'paid', __( 'Paid', 'seatora' ) );
			$pay_badge = $methods ? implode( ', ', $methods ) : __( 'Paid', 'seatora' );
		} elseif ( 'cancelled' === $order['status'] ) {
			$pay_state = array( 'cancelled', $paid > 0 ? __( 'Cancelled after payment', 'seatora' ) : __( 'Not paid', 'seatora' ) );
			$pay_badge = $pay_state[1];
		} elseif ( $paid > 0 ) {
			$pay_state = array( 'billed', __( 'Part paid', 'seatora' ) );
			$pay_badge = $pay_state[1] . ' · ' . implode( ', ', $methods );
		} else {
			$pay_state = array( 'open', __( 'Unpaid', 'seatora' ) );
			$pay_badge = $pay_state[1];
		}
		$customer = $order['customer'];
		$cust_nm  = $customer && '' !== $customer['name'] ? $customer['name'] : ( '' !== $order['customer_name'] ? $order['customer_name'] : '' );
		$fmt      = get_option( 'date_format' );
		?>
		<div class="wrap seatora-page seatora-od">
			<div class="seatora-od__head">
				<a class="button seatora-od__back" href="<?php echo esc_url( $back ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'All orders', 'seatora' ); ?></a>
				<h1>
					<?php
					/* translators: %s: order number. */
					echo esc_html( sprintf( __( 'Order #%s', 'seatora' ), number_format_i18n( $order['number'] ) ) );
					?>
				</h1>
				<span class="seatora-od__badges">
					<span class="seatora-badge"><?php echo $takeaway ? esc_html__( 'Takeaway', 'seatora' ) : esc_html__( 'Dine-in', 'seatora' ); ?></span>
					<span class="seatora-badge is-<?php echo esc_attr( $order['status'] ); ?>"><?php echo esc_html( $labels[ $order['status'] ] ?? $order['status'] ); ?></span>
					<span class="seatora-badge is-<?php echo esc_attr( $pay_state[0] ); ?>"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span><?php echo esc_html( $pay_badge ); ?></span>
					<span class="seatora-od__ago"><span class="dashicons dashicons-clock" aria-hidden="true"></span>
						<?php
						/* translators: %s: time since, e.g. "3 hours". */
						echo esc_html( sprintf( __( 'Placed %s ago', 'seatora' ), human_time_diff( $order['opened_at'] ) ) );
						?>
					</span>
				</span>
				<span class="seatora-od__actions">
					<?php if ( in_array( $order['status'], array( 'open', 'billed', 'paid' ), true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( Staff_App_Page::pos_url( $order['id'] ) ); ?>"><?php echo 'paid' === $order['status'] ? esc_html__( 'Print receipt in POS', 'seatora' ) : esc_html__( 'Open in POS', 'seatora' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
			<hr class="wp-header-end" />

			<?php if ( $merged ) : ?>
				<div class="notice notice-info inline seatora-order-note">
					<p>
						<?php esc_html_e( 'This order was merged into another order:', 'seatora' ); ?>
						<a href="<?php echo esc_url( self::order_url( $merged->id ) ); ?>">#<?php echo esc_html( number_format_i18n( $merged->order_number ) ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<div class="seatora-od__cards">
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-admin-users" aria-hidden="true"></span>
					<span>
						<small><?php esc_html_e( 'Customer', 'seatora' ); ?></small>
						<strong><?php echo esc_html( '' !== $cust_nm ? $cust_nm : __( 'Walk-in guest', 'seatora' ) ); ?></strong>
						<?php if ( $customer ) : ?>
							<span><?php echo esc_html( $customer['phone'] ); ?></span>
						<?php endif; ?>
					</span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-food" aria-hidden="true"></span>
					<span>
						<small><?php esc_html_e( 'Service', 'seatora' ); ?></small>
						<strong>
							<?php
							echo esc_html(
								$takeaway
									? __( 'Takeaway', 'seatora' )
									/* translators: %s: table name. */
									: sprintf( __( 'Dine-in · Table %s', 'seatora' ), $where )
							);
							?>
						</strong>
						<span><?php echo esc_html( ( $day ? wp_date( $fmt, $day->getTimestamp() ) : $row->business_date ) . ' · ' . self::when( $order['opened_at'] ) ); ?></span>
					</span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-money-alt" aria-hidden="true"></span>
					<span>
						<small><?php esc_html_e( 'Payment', 'seatora' ); ?></small>
						<strong><?php echo esc_html( $methods ? implode( ', ', $methods ) : __( 'Not paid yet', 'seatora' ) ); ?></strong>
						<span><?php echo esc_html( $pay_state[1] ); ?></span>
					</span>
				</div>
				<div class="seatora-od__card">
					<span class="seatora-od__icon dashicons dashicons-media-text" aria-hidden="true"></span>
					<span>
						<small><?php esc_html_e( 'Total', 'seatora' ); ?></small>
						<strong><?php echo esc_html( Money::format( $order['total'] ) ); ?></strong>
						<span>
							<?php
							/* translators: %s: number of items. */
							echo esc_html( sprintf( _n( '%s item', '%s items', $qty, 'seatora' ), number_format_i18n( $qty ) ) );
							?>
						</span>
					</span>
				</div>
			</div>

			<div class="seatora-od__cols">
				<div class="seatora-od__main">
					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title">
								<span class="dashicons dashicons-list-view" aria-hidden="true"></span>
								<?php esc_html_e( 'Order items', 'seatora' ); ?>
								<span class="seatora-filters__count"><?php echo esc_html( number_format_i18n( count( $order['items'] ) ) ); ?></span>
							</h2>
							<span class="seatora-box__meta"><?php esc_html_e( 'Items are changed on the POS.', 'seatora' ); ?></span>
						</header>
						<?php if ( ! $order['items'] ) : ?>
							<p class="seatora-box__empty seatora-muted"><?php esc_html_e( 'No items on this order.', 'seatora' ); ?></p>
						<?php else : ?>
						<div class="seatora-od__tablewrap">
						<table class="seatora-od__items">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Item', 'seatora' ); ?></th>
									<th class="seatora-num"><?php esc_html_e( 'Qty', 'seatora' ); ?></th>
									<th><?php esc_html_e( 'Add-ons', 'seatora' ); ?></th>
									<th class="seatora-num"><?php esc_html_e( 'Unit price', 'seatora' ); ?></th>
									<th class="seatora-num"><?php esc_html_e( 'Subtotal', 'seatora' ); ?></th>
									<th class="seatora-num"><?php esc_html_e( 'Status', 'seatora' ); ?></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $order['items'] as $item ) : ?>
								<?php $thumb = $item['menu_item_id'] ? get_the_post_thumbnail_url( $item['menu_item_id'], 'thumbnail' ) : ''; ?>
								<tr class="<?php echo 'void' === $item['status'] ? 'is-void' : ''; ?>">
									<td>
										<span class="seatora-od__item">
											<span class="seatora-od__thumb">
												<?php if ( $thumb ) : ?>
													<img src="<?php echo esc_url( $thumb ); ?>" alt="" />
												<?php else : ?>
													<span class="dashicons dashicons-carrot" aria-hidden="true"></span>
												<?php endif; ?>
											</span>
											<span>
												<strong class="seatora-od__name"><?php echo esc_html( $item['name'] . ( '' !== $item['variation_name'] ? ' (' . $item['variation_name'] . ')' : '' ) ); ?></strong>
												<?php if ( '' !== $item['note'] ) : ?>
													<span class="seatora-order-lines__sub">
														<?php
														/* translators: %s: kitchen note. */
														echo esc_html( sprintf( __( 'Note: %s', 'seatora' ), $item['note'] ) );
														?>
													</span>
												<?php endif; ?>
												<?php if ( 'void' === $item['status'] && '' !== $item['void_reason'] ) : ?>
													<span class="seatora-order-lines__sub">
														<?php
														/* translators: %s: reason. */
														echo esc_html( sprintf( __( 'Voided: %s', 'seatora' ), $item['void_reason'] ) );
														?>
													</span>
												<?php endif; ?>
											</span>
										</span>
									</td>
									<td class="seatora-num"><?php echo esc_html( number_format_i18n( $item['quantity'] ) ); ?></td>
									<td class="seatora-muted"><?php echo $item['addons'] ? esc_html( implode( ', ', wp_list_pluck( $item['addons'], 'name' ) ) ) : esc_html__( 'None', 'seatora' ); ?></td>
									<td class="seatora-num"><?php echo esc_html( Money::format( $item['unit_price'] ) ); ?></td>
									<td class="seatora-num seatora-od__sub"><?php echo esc_html( Money::format( $item['line_total'] ) ); ?></td>
									<td class="seatora-num"><span class="seatora-badge is-line-<?php echo esc_attr( $item['status'] ); ?>"><?php echo esc_html( $lines_lb[ $item['status'] ] ?? $item['status'] ); ?></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						</div>
						<?php endif; ?>
						<dl class="seatora-sums seatora-od__sums">
							<dt><?php esc_html_e( 'Subtotal', 'seatora' ); ?></dt>
							<dd><?php echo esc_html( Money::format( $order['subtotal'] ) ); ?></dd>
							<?php if ( (float) $order['discount_total'] > 0 ) : ?>
								<dt>
									<?php
									echo esc_html(
										'percent' === $order['discount_type']
											/* translators: %s: discount percent. */
											? sprintf( __( 'Discount (%s%%)', 'seatora' ), number_format_i18n( (float) $order['discount_value'], 2 ) )
											: __( 'Discount', 'seatora' )
									);
									?>
								</dt>
								<dd><?php echo esc_html( Money::format( -$order['discount_total'] ) ); ?></dd>
							<?php endif; ?>
							<dt><?php esc_html_e( 'Service charge', 'seatora' ); ?></dt>
							<dd><?php echo esc_html( Money::format( $order['service_total'] ) ); ?></dd>
							<dt><?php echo esc_html( Settings::get( 'tax_label' ) ); ?></dt>
							<dd><?php echo esc_html( Money::format( $order['tax_total'] ) ); ?></dd>
							<dt class="is-total"><?php esc_html_e( 'Total', 'seatora' ); ?></dt>
							<dd class="is-total"><?php echo esc_html( Money::format( $order['total'] ) ); ?></dd>
						</dl>
					</section>

					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><span class="dashicons dashicons-id" aria-hidden="true"></span><?php esc_html_e( 'Customer & service details', 'seatora' ); ?></h2>
						</header>
						<div class="seatora-od__pair">
							<div class="seatora-od__inner">
								<h3><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php esc_html_e( 'Customer details', 'seatora' ); ?></h3>
								<dl class="seatora-od__dl">
									<?php if ( $customer && '' !== $customer['first_name'] ) : ?>
										<dt><?php esc_html_e( 'First name', 'seatora' ); ?></dt>
										<dd><?php echo esc_html( $customer['first_name'] ); ?></dd>
										<dt><?php esc_html_e( 'Last name', 'seatora' ); ?></dt>
										<dd><?php echo '' !== $customer['last_name'] ? esc_html( $customer['last_name'] ) : '—'; ?></dd>
									<?php else : ?>
										<dt><?php esc_html_e( 'Name', 'seatora' ); ?></dt>
										<dd><?php echo esc_html( '' !== $cust_nm ? $cust_nm : __( 'Walk-in guest', 'seatora' ) ); ?></dd>
									<?php endif; ?>
									<dt><?php esc_html_e( 'Phone', 'seatora' ); ?></dt>
									<dd><?php echo $customer ? '<a href="' . esc_url( 'tel:' . $customer['phone'] ) . '">' . esc_html( $customer['phone'] ) . '</a>' : esc_html__( 'Not provided', 'seatora' ); ?></dd>
									<dt><?php esc_html_e( 'Email', 'seatora' ); ?></dt>
									<dd><?php echo $customer && '' !== $customer['email'] ? '<a href="' . esc_url( 'mailto:' . $customer['email'] ) . '">' . esc_html( $customer['email'] ) . '</a>' : esc_html__( 'Not provided', 'seatora' ); ?></dd>
								</dl>
								<?php if ( $customer ) : ?>
									<a class="seatora-od__more" href="<?php echo esc_url( Customers_Page::url( array( 'edit' => $customer['id'] ) ) ); ?>"><?php esc_html_e( 'View customer profile', 'seatora' ); ?></a>
								<?php endif; ?>
							</div>
							<div class="seatora-od__inner">
								<h3><span class="dashicons dashicons-food" aria-hidden="true"></span><?php esc_html_e( 'Service details', 'seatora' ); ?></h3>
								<dl class="seatora-od__dl">
									<dt><?php esc_html_e( 'Service type', 'seatora' ); ?></dt>
									<dd><?php echo $takeaway ? esc_html__( 'Takeaway', 'seatora' ) : esc_html__( 'Dine-in', 'seatora' ); ?></dd>
									<?php if ( ! $takeaway ) : ?>
										<dt><?php esc_html_e( 'Table', 'seatora' ); ?></dt>
										<dd><?php echo esc_html( $where ); ?></dd>
										<dt><?php esc_html_e( 'Guests', 'seatora' ); ?></dt>
										<dd><?php echo esc_html( $order['guests'] ? number_format_i18n( $order['guests'] ) : '—' ); ?></dd>
									<?php endif; ?>
									<dt><?php esc_html_e( 'Date', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( $day ? wp_date( $fmt, $day->getTimestamp() ) : $row->business_date ); ?></dd>
									<dt><?php esc_html_e( 'Opened by', 'seatora' ); ?></dt>
									<dd><?php echo esc_html( '' !== $order['opened_by'] ? $order['opened_by'] : '—' ); ?></dd>
									<?php if ( '' !== $order['note'] ) : ?>
										<dt><?php esc_html_e( 'Note', 'seatora' ); ?></dt>
										<dd><?php echo esc_html( $order['note'] ); ?></dd>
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
							<?php foreach ( self::activity( $order, $lines ) as $event ) : ?>
								<li>
									<span class="seatora-od__dot" aria-hidden="true"></span>
									<div>
										<span class="seatora-od__meta">
											<span class="seatora-badge"><?php echo esc_html( $event['tag'] ); ?></span>
											<?php echo esc_html( self::when( $event['ts'], true ) ); ?>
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
							<h2 class="seatora-box__title"><span class="dashicons dashicons-flag" aria-hidden="true"></span><?php esc_html_e( 'Fulfilment', 'seatora' ); ?></h2>
						</header>
						<ol class="seatora-steps">
							<?php foreach ( self::fulfilment( $order, $row, $lines ) as $step ) : ?>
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
											echo esc_html( self::when( $step['ts'] ) );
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
						<p class="seatora-box__foot">
							<?php if ( in_array( $order['status'], Orders::OPEN_STATUSES, true ) ) : ?>
								<?php esc_html_e( 'Steps move on as staff send, serve and take payment on the POS and kitchen screens.', 'seatora' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'This order is closed.', 'seatora' ); ?>
							<?php endif; ?>
						</p>
					</section>

					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span><?php esc_html_e( 'Payment', 'seatora' ); ?></h2>
							<span class="seatora-badge is-<?php echo esc_attr( $pay_state[0] ); ?>"><?php echo esc_html( $pay_state[1] ); ?></span>
						</header>
						<?php if ( ! $order['payments'] ) : ?>
							<p class="seatora-box__empty seatora-muted"><?php esc_html_e( 'No payments yet.', 'seatora' ); ?></p>
						<?php else : ?>
							<ul class="seatora-paylines">
								<?php foreach ( $order['payments'] as $p ) : ?>
									<li>
										<span>
											<strong><?php echo esc_html( $p['method'] ); ?></strong>
											<span class="seatora-muted"><?php echo esc_html( self::when( $p['created_at'] ) ); ?></span>
											<?php if ( (float) $p['change'] > 0 ) : ?>
												<span class="seatora-muted">
													<?php
													echo esc_html(
														sprintf(
															/* translators: 1: amount given, 2: change. */
															__( 'Given %1$s, change %2$s', 'seatora' ),
															Money::format( $p['tendered'] ),
															Money::format( $p['change'] )
														)
													);
													?>
												</span>
											<?php endif; ?>
										</span>
										<strong><?php echo esc_html( Money::format( $p['amount'] ) ); ?></strong>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<dl class="seatora-sums">
							<dt><?php esc_html_e( 'Paid', 'seatora' ); ?></dt>
							<dd><?php echo esc_html( Money::format( $paid ) ); ?></dd>
							<?php if ( in_array( $order['status'], Orders::OPEN_STATUSES, true ) ) : ?>
								<dt class="is-total"><?php esc_html_e( 'Still to pay', 'seatora' ); ?></dt>
								<dd class="is-total"><?php echo esc_html( Money::format( $due ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</section>

					<?php if ( $customer ) : ?>
						<section class="seatora-box">
							<header class="seatora-box__head">
								<h2 class="seatora-box__title"><?php esc_html_e( 'More', 'seatora' ); ?></h2>
							</header>
							<p class="seatora-od__links">
								<a href="
								<?php
								echo esc_url(
									self::url(
										array(
											'period' => 'all',
											's'      => $customer['phone'],
										)
									)
								);
								?>
											"><?php esc_html_e( 'View all orders for this customer', 'seatora' ); ?></a>
							</p>
						</section>
					<?php endif; ?>
				</aside>
			</div>
		</div>
		<?php
	}
}
