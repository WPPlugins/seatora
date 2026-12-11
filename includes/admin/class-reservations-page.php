<?php
/**
 * Admin: reservations for a day.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Audit_Log;
use Seatora\Floor\Floor;
use Seatora\Reservations\Reservations;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reservations page.
 */
final class Reservations_Page {

	const SLUG = 'seatora-reservations';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_seatora_reservation_action', array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of one booking's details page.
	 *
	 * @param int $id Booking id.
	 * @return string
	 */
	public static function booking_url( $id ) {
		return self::url( array( 'booking_id' => (int) $id ) );
	}

	/**
	 * Back to the page with a notice or error.
	 *
	 * @param string $date   Date shown.
	 * @param mixed  $result Result.
	 * @param string $notice Notice.
	 * @param string $view   Status filter to return to.
	 * @param array  $keep   The list's period, filters, search and sort, posted by the row forms (`keep[...]`).
	 */
	private static function back( $date, $result, $notice, $view = '', array $keep = array() ) {
		$args = array( 'date' => $date );
		if ( $view && in_array( $view, Reservations::STATUSES, true ) ) {
			$args['status'] = $view;
		}
		foreach ( array( 'period', 'from', 'to', 'source', 's', 'status', 'orderby', 'order' ) as $key ) {
			if ( isset( $keep[ $key ] ) && '' !== $keep[ $key ] ) {
				$args[ $key ] = sanitize_text_field( $keep[ $key ] );
			}
		}
		if ( isset( $args['period'] ) ) {
			unset( $args['date'] );
		}
		// Came from a booking's details page: go back there.
		if ( ! empty( $keep['booking_id'] ) ) {
			$args = array_intersect_key( $args, array_flip( array( 'seatora_error', 'seatora_notice' ) ) );
			if ( is_wp_error( $result ) ) {
				$args['seatora_error'] = rawurlencode( $result->get_error_message() );
			} else {
				$args['seatora_notice'] = $notice;
			}
			$args['booking_id'] = absint( $keep['booking_id'] );
		}
		if ( is_wp_error( $result ) ) {
			$args['seatora_error'] = rawurlencode( $result->get_error_message() );
		} else {
			$args['seatora_notice'] = $notice;
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Confirm / assign / cancel / no-show.
	 */
	public static function handle_action() {
		if ( ! current_user_can( Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		$id = isset( $_POST['reservation_id'] ) ? absint( $_POST['reservation_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id is part of the nonce action, checked on the next line.
		check_admin_referer( 'seatora_reservation_' . $id );
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$tids = Reservations::table_ids_from(
			array(
				'table_ids' => isset( $_POST['table_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['table_ids'] ) ) : array(),
				'table_id'  => isset( $_POST['table_id'] ) ? absint( $_POST['table_id'] ) : 0,
			)
		);
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$view = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '';
		$keep = isset( $_POST['keep'] ) && is_array( $_POST['keep'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['keep'] ) ) : array();

		$user = get_current_user_id();
		switch ( $do ) {
			case 'confirm':
				$result = Reservations::confirm( $id, $tids, $user );
				break;
			case 'table':
				$result = Reservations::assign_tables( $id, $tids, $user );
				break;
			case 'cancel':
				$result = Reservations::cancel( $id, $user );
				break;
			case 'no_show':
				$result = Reservations::no_show( $id, $user );
				break;
			default:
				$result = new \WP_Error( 'seatora_unknown', __( 'Unknown action.', 'seatora' ) );
		}
		if ( ! is_wp_error( $result ) ) {
			Audit_Log::add(
				'reservation_' . $do,
				array(
					'object_type' => 'reservation',
					'object_id'   => $id,
				)
			);
		}
		self::back( $date, $result, 'saved', $view, $keep );
	}

	/**
	 * "19:30" in the site's time format ("7:30 pm" or "19:30").
	 *
	 * @param string $hm H:i.
	 * @return string
	 */
	public static function time_label( $hm ) {
		$parts = explode( ':', $hm );
		return wp_date( Settings::time_format(), ( (int) $parts[0] * 60 + (int) ( isset( $parts[1] ) ? $parts[1] : 0 ) ) * MINUTE_IN_SECONDS, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Day/month/year (as typed in the booking form) to Y-m-d. Anything else is returned as is.
	 *
	 * @param string $value Date.
	 * @return string
	 */
	public static function parse_dmy( $value ) {
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim( $value ), $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		return $value;
	}

	/**
	 * Seat-count line under the table picker: "14 seats for 10 people" (enough) or a warning.
	 *
	 * @param int $seats Seats of the chosen tables.
	 * @param int $party People.
	 * @return array{class: string, text: string}
	 */
	public static function seats_line( $seats, $party ) {
		if ( ! $seats ) {
			return array(
				'class' => 'is-empty',
				'text'  => __( 'No table yet', 'seatora' ),
			);
		}
		/* translators: 1: seats, 2: people. */
		$text = sprintf( __( '%1$s seats for %2$s people', 'seatora' ), number_format_i18n( $seats ), number_format_i18n( $party ) );
		if ( $seats < $party ) {
			return array(
				'class' => 'is-short',
				'text'  => $text . ' – ' . __( 'add a table or chairs', 'seatora' ),
			);
		}
		return array(
			'class' => 'is-ok',
			'text'  => $text,
		);
	}

	/**
	 * Several-tables picker: a field opening a checkbox list (seats, busy tables disabled) and a
	 * live seat-count line. Posts table_ids[]. Works without JS (native <details>).
	 *
	 * @param object[] $tables   All tables.
	 * @param int[]    $selected Chosen table ids.
	 * @param int      $party    People.
	 * @param array    $args     form (id of the form it belongs to), id, busy (table id => booking row),
	 *                           party_input (CSS selector of a People input to follow).
	 */
	public static function tables_picker( array $tables, array $selected, $party, array $args = array() ) {
		$args     = array_merge(
			array(
				'form'        => '',
				'id'          => '',
				'busy'        => array(),
				'party_input' => '',
			),
			$args
		);
		$selected = array_map( 'intval', $selected );
		$seats    = 0;
		$names    = array();
		foreach ( $tables as $t ) {
			if ( in_array( (int) $t->id, $selected, true ) ) {
				$seats  += (int) $t->seats;
				$names[] = $t->name;
			}
		}
		$line   = self::seats_line( $seats, (int) $party );
		$labels = array(
			'none'  => __( '— Tables —', 'seatora' ),
			'empty' => __( 'No table yet', 'seatora' ),
			/* translators: 1: seats, 2: people. */
			'fit'   => __( '%1$s seats for %2$s people', 'seatora' ),
			'short' => __( 'add a table or chairs', 'seatora' ),
		);
		$areas  = array();
		foreach ( Floor::areas() as $area ) {
			$areas[ (int) $area->id ] = $area->name;
		}
		$labels['other'] = __( 'Another floor: one booking can only use tables from the same floor.', 'seatora' );
		$group           = null;
		?>
		<div class="seatora-tp" data-party="<?php echo esc_attr( (int) $party ); ?>"<?php echo '' !== $args['party_input'] ? ' data-party-input="' . esc_attr( $args['party_input'] ) . '"' : ''; ?> data-labels="<?php echo esc_attr( wp_json_encode( $labels ) ); ?>">
			<details class="seatora-tp__drop">
				<summary class="seatora-tp__field"<?php echo '' !== $args['id'] ? ' id="' . esc_attr( $args['id'] ) . '"' : ''; ?> aria-label="<?php esc_attr_e( 'Tables', 'seatora' ); ?>">
					<span class="seatora-tp__value"><?php echo esc_html( $names ? implode( ', ', $names ) : $labels['none'] ); ?></span>
					<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
				</summary>
				<div class="seatora-tp__panel" role="group" aria-label="<?php esc_attr_e( 'Choose one or more tables', 'seatora' ); ?>">
					<?php if ( ! $tables ) : ?>
						<p class="seatora-muted"><?php esc_html_e( 'No tables yet. Add them under Tables.', 'seatora' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $tables as $t ) : ?>
						<?php
						$on   = in_array( (int) $t->id, $selected, true );
						$busy = ! $on && isset( $args['busy'][ (int) $t->id ] ) ? $args['busy'][ (int) $t->id ] : null;
						if ( count( $areas ) > 0 && $group !== (int) $t->area_id ) {
							$group = (int) $t->area_id;
							echo '<p class="seatora-tp__area">' . esc_html( isset( $areas[ $group ] ) ? $areas[ $group ] : __( 'No area', 'seatora' ) ) . '</p>';
						}
						?>
						<label class="seatora-tp__opt<?php echo $busy ? ' is-busy' : ''; ?>">
							<input type="checkbox" name="table_ids[]" data-area="<?php echo esc_attr( (int) $t->area_id ); ?>"<?php echo $busy ? ' data-busy="1"' : ''; ?> value="<?php echo esc_attr( $t->id ); ?>" data-seats="<?php echo esc_attr( (int) $t->seats ); ?>" data-name="<?php echo esc_attr( $t->name ); ?>"<?php echo '' !== $args['form'] ? ' form="' . esc_attr( $args['form'] ) . '"' : ''; ?><?php checked( $on ); ?><?php disabled( (bool) $busy ); ?> />
							<strong><?php echo esc_html( $t->name ); ?></strong>
							<span>
								<?php
								/* translators: %d: seats. */
								echo esc_html( sprintf( _n( '%d seat', '%d seats', (int) $t->seats, 'seatora' ), (int) $t->seats ) );
								?>
							</span>
							<?php if ( $busy ) : ?>
								<em>
									<?php
									/* translators: 1: time, 2: guest name. */
									echo esc_html( sprintf( __( 'booked %1$s · %2$s', 'seatora' ), self::time_label( substr( $busy->starts_at, 11, 5 ) ), $busy->name ) );
									?>
								</em>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</div>
			</details>
			<span class="seatora-tp__fit <?php echo esc_attr( $line['class'] ); ?>" aria-live="polite"><?php echo esc_html( $line['text'] ); ?></span>
		</div>
		<?php
	}


	/**
	 * Render.
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$booking = isset( $_GET['booking_id'] ) ? absint( $_GET['booking_id'] ) : 0;
		if ( $booking ) {
			Booking_Details::render( $booking );
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only query args.
		$q      = function ( $key ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		$period = sanitize_key( $q( 'period' ) );
		$from   = self::parse_dmy( $q( 'from' ) );
		$to     = self::parse_dmy( $q( 'to' ) );
		$legacy = self::parse_dmy( $q( 'date' ) );
		$search = $q( 's' );
		$source = sanitize_key( $q( 'source' ) );
		$view   = sanitize_key( $q( 'status' ) );
		$sort   = array(
			'orderby' => sanitize_key( $q( 'orderby' ) ),
			'order'   => sanitize_key( $q( 'order' ) ),
		);
		$notice = sanitize_key( $q( 'seatora_notice' ) );
		$error  = $q( 'seatora_error' );
		// phpcs:enable

		// Period: presets like the Orders page; ?date= (old links, redirects) is a one-day custom range.
		$periods = array(
			'yesterday' => __( 'Yesterday', 'seatora' ),
			'today'     => __( 'Today', 'seatora' ),
			'tomorrow'  => __( 'Tomorrow', 'seatora' ),
			'next7'     => __( 'Next 7 days', 'seatora' ),
			'month'     => __( 'This month', 'seatora' ),
			'custom'    => __( 'Custom', 'seatora' ),
		);
		$now     = Reservations::now()->setTime( 0, 0 );
		if ( Reservations::local( $legacy ) && '' === $period ) {
			$period = 'custom';
			$from   = $legacy;
			$to     = $legacy;
		}
		$period = isset( $periods[ $period ] ) ? $period : 'today';
		switch ( $period ) {
			case 'yesterday':
				$from = $now->modify( '-1 day' )->format( 'Y-m-d' );
				$to   = $from;
				break;
			case 'tomorrow':
				$from = $now->modify( '+1 day' )->format( 'Y-m-d' );
				$to   = $from;
				break;
			case 'next7':
				$from = $now->format( 'Y-m-d' );
				$to   = $now->modify( '+6 days' )->format( 'Y-m-d' );
				break;
			case 'month':
				$from = $now->format( 'Y-m-01' );
				$to   = $now->format( 'Y-m-t' );
				break;
			case 'custom':
				$from = Reservations::local( $from ) ? $from : $now->format( 'Y-m-d' );
				$to   = Reservations::local( $to ) ? $to : $from;
				if ( $from > $to ) {
					list( $from, $to ) = array( $to, $from );
				}
				break;
			default:
				$from = $now->format( 'Y-m-d' );
				$to   = $from;
		}//end switch
		$date      = $from;
		$day       = Reservations::local( $from );
		$many_days = $from !== $to;

		// Bookings in the period, then source + search (the status tabs count after these).
		$bookings = array_values(
			array_filter(
				Reservations::between( $from, $to ),
				function ( $b ) use ( $source, $search ) {
					if ( 'online' === $source && 'online' !== $b->source ) {
						return false;
					}
					if ( 'staff' === $source && 'online' === $b->source ) {
						return false;
					}
					if ( '' !== $search ) {
						$hay = strtolower( $b->name . ' ' . $b->phone . ' ' . $b->email );
						return false !== strpos( $hay, strtolower( $search ) ) || ( '' !== preg_replace( '/\D/', '', $search ) && false !== strpos( preg_replace( '/\D/', '', $b->phone ), preg_replace( '/\D/', '', $search ) ) );
					}
					return true;
				}
			)
		);
		$tables   = Floor::tables();
		$view     = in_array( $view, Reservations::STATUSES, true ) ? $view : '';
		$source   = in_array( $source, array( 'staff', 'online' ), true ) ? $source : '';
		$counts   = array_fill_keys( Reservations::STATUSES, 0 );
		foreach ( $bookings as $b ) {
			if ( isset( $counts[ $b->status ] ) ) {
				++$counts[ $b->status ];
			}
		}
		$shown   = $view ? array_values(
			array_filter(
				$bookings,
				function ( $b ) use ( $view ) {
					return $b->status === $view;
				}
			)
		) : $bookings;
		$filters = array(
			''          => __( 'All', 'seatora' ),
			'pending'   => __( 'To confirm', 'seatora' ),
			'confirmed' => __( 'Confirmed', 'seatora' ),
			'seated'    => __( 'Seated', 'seatora' ),
			'cancelled' => __( 'Cancelled', 'seatora' ),
			'no_show'   => __( 'No-show', 'seatora' ),
		);

		// Query args that keep this view (also posted by the row forms so the redirect comes back here).
		$keep = array_filter(
			array(
				'period'  => $period,
				'from'    => 'custom' === $period ? $from : '',
				'to'      => 'custom' === $period ? $to : '',
				'source'  => $source,
				's'       => $search,
				'status'  => $view,
				'orderby' => $sort['orderby'],
				'order'   => $sort['order'],
			)
		);
		$link = function ( array $change ) use ( $keep ) {
			return self::url( array_filter( array_merge( $keep, $change ) ) );
		};

		$fmt    = get_option( 'date_format' );
		$range  = $many_days
			? wp_date( $fmt, Reservations::local( $from )->getTimestamp() ) . ' – ' . wp_date( $fmt, Reservations::local( $to )->getTimestamp() )
			: wp_date( 'l, ' . $fmt, $day->getTimestamp() );
		$people = 0;
		foreach ( $bookings as $b ) {
			if ( in_array( $b->status, array( 'pending', 'confirmed', 'seated' ), true ) ) {
				$people += (int) $b->party_size;
			}
		}
		?>
		<div class="wrap seatora-page seatora-wide">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Reservations', 'seatora' ); ?></h1>
					<p class="seatora-dash__date"><?php echo esc_html( $range ); ?> · <?php esc_html_e( 'Phone and walk-in bookings are confirmed at once.', 'seatora' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end" />
			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Booking updated.', 'seatora' ); ?></p></div>
			<?php elseif ( 'added' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Booking added and confirmed.', 'seatora' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<p class="seatora-newrow">
				<a class="button button-primary seatora-newrow__btn" href="<?php echo esc_url( Staff_App_Page::new_booking_url() ); ?>"><?php esc_html_e( 'New Booking', 'seatora' ); ?></a>
			</p>

			<div class="seatora-datebar">
				<nav class="seatora-seg" aria-label="<?php esc_attr_e( 'Period', 'seatora' ); ?>">
					<span class="seatora-seg__label"><?php esc_html_e( 'Date', 'seatora' ); ?></span>
					<?php foreach ( $periods as $key => $label ) : ?>
						<?php
						$url = $link(
							array(
								'period' => $key,
								'from'   => 'custom' === $key ? $from : '',
								'to'     => 'custom' === $key ? $to : '',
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
						<?php foreach ( array_intersect_key( $keep, array_flip( array( 'source', 's', 'status', 'orderby', 'order' ) ) ) as $k => $v ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
						<?php endforeach; ?>
						<label><span><?php esc_html_e( 'From', 'seatora' ); ?></span> <?php Orders_Page::day_field( Reservations::local( $from ), 'from', false ); ?></label>
						<label><span><?php esc_html_e( 'To', 'seatora' ); ?></span> <?php Orders_Page::day_field( Reservations::local( $to ), 'to', false ); ?></label>
						<button class="button button-primary"><?php esc_html_e( 'Apply', 'seatora' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<?php
			Admin_Ui::stat_cards(
				array(
					array( __( 'Bookings', 'seatora' ), number_format_i18n( count( $bookings ) - $counts['cancelled'] - $counts['no_show'] ), 'calendar-alt', 'blue', __( 'Not cancelled or no-show', 'seatora' ) ),
					array( __( 'People expected', 'seatora' ), number_format_i18n( $people ), 'groups', 'purple', __( 'Waiting, confirmed and seated', 'seatora' ) ),
					array( __( 'To confirm', 'seatora' ), number_format_i18n( $counts['pending'] ), 'clock', 'orange', __( 'Waiting for you', 'seatora' ) ),
					array( __( 'Seated', 'seatora' ), number_format_i18n( $counts['seated'] ), 'yes-alt', 'pink', __( 'At their table', 'seatora' ) ),
				),
				'row'
			);
			?>

			<div class="seatora-listcard">
				<nav class="seatora-filters" aria-label="<?php esc_attr_e( 'Filter by status', 'seatora' ); ?>">
					<?php foreach ( $filters as $key => $label ) : ?>
						<?php
						$count   = '' === $key ? count( $bookings ) : $counts[ $key ];
						$current = $key === $view;
						$classes = 'seatora-filters__item' . ( $current ? ' is-current' : '' ) . ( 'pending' === $key && $count ? ' is-alert' : '' );
						?>
						<a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( $link( array( 'status' => $key ) ) ); ?>"<?php echo $current ? ' aria-current="true"' : ''; ?>>
							<?php echo esc_html( $label ); ?> <span class="seatora-filters__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="seatora-filterbar">
					<div class="seatora-seg is-boxed" role="group" aria-label="<?php esc_attr_e( 'Booking source', 'seatora' ); ?>">
						<span class="seatora-seg__label"><?php esc_html_e( 'Source', 'seatora' ); ?></span>
						<?php
						$sources = array(
							''       => __( 'All', 'seatora' ),
							'staff'  => __( 'Staff', 'seatora' ),
							'online' => __( 'Online', 'seatora' ),
						);
						foreach ( $sources as $key => $label ) :
							?>
							<a class="seatora-seg__item<?php echo $source === $key ? ' is-current' : ''; ?>" href="<?php echo esc_url( $link( array( 'source' => $key ) ) ); ?>"<?php echo $source === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</div>
					<form method="get" class="seatora-searchbox" role="search">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<?php foreach ( array_diff_key( $keep, array( 's' => 1 ) ) as $k => $v ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
						<?php endforeach; ?>
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<label class="screen-reader-text" for="seatora-r-search"><?php esc_html_e( 'Search bookings', 'seatora' ); ?></label>
						<input id="seatora-r-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search guest name, phone or email…', 'seatora' ); ?>" />
					</form>
				</div>

			<?php
			$table = new Reservations_List_Table(
				array(
					'bookings'  => $shown,
					'date'      => $date,
					'view'      => $view,
					'tables'    => $tables,
					'filtered'  => '' !== $view || '' !== $search || '' !== $source,
					'many_days' => $many_days,
					'keep'      => $keep,
				)
			);
			$table->prepare_items();
			$table->display();
			?>
			</div>

		</div>
		<?php
	}
}
