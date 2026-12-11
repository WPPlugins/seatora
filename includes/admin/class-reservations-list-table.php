<?php
/**
 * Admin: one day's bookings as a WordPress list table (sortable columns, Screen Options
 * columns). The day and status filters live in Reservations_Page; new bookings are added in the POS.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Floor\Floor;
use Seatora\Reservations\Reservations;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Reservations list table (one day, no paging).
 */
final class Reservations_List_Table extends \WP_List_Table {

	/**
	 * Bookings to show, the day, the status filter, tables and whether a filter hides some.
	 *
	 * @var array
	 */
	private $args;

	/**
	 * Constructor.
	 *
	 * @param array $args bookings (rows), date (Y-m-d), view (status filter), tables, filtered (bool).
	 */
	public function __construct( array $args ) {
		$this->args = $args;
		parent::__construct(
			array(
				'singular' => 'booking',
				'plural'   => 'bookings',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return self::columns();
	}

	/**
	 * Column list, shared with the Screen Options filter.
	 *
	 * @return array<string,string>
	 */
	public static function columns() {
		return array(
			'time'    => __( 'Booking', 'seatora' ),
			'guest'   => __( 'Guest', 'seatora' ),
			'table'   => __( 'Table', 'seatora' ),
			'status'  => __( 'Status', 'seatora' ),
			'actions' => __( 'Actions', 'seatora' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'time'   => array( 'time', false, '', '', 'asc' ),
			'guest'  => array( 'guest', false ),
			'status' => array( 'status', false ),
		);
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'time';
	}

	/**
	 * No stripes.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return array( 'widefat', 'fixed', 'table-view-list', 'striped', 'seatora-wptable', 'seatora-rowstyle', 'seatora-bookings-table' );
	}

	/**
	 * Sort the day's bookings (a day is small: no paging).
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'time';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'asc';
		// phpcs:enable
		$keys  = array(
			'time'   => 'starts_at',
			'guest'  => 'name',
			'people' => 'party_size',
			'status' => 'status',
		);
		$key   = isset( $keys[ $orderby ] ) ? $keys[ $orderby ] : 'starts_at';
		$dir   = 'desc' === $order ? -1 : 1;
		$items = $this->args['bookings'];
		usort(
			$items,
			function ( $a, $b ) use ( $key, $dir ) {
				$cmp = 'party_size' === $key ? (int) $a->$key <=> (int) $b->$key : strnatcasecmp( (string) $a->$key, (string) $b->$key );
				return 0 !== $cmp ? $dir * $cmp : strcmp( $a->starts_at, $b->starts_at );
			}
		);
		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => count( $items ),
				'per_page'    => max( 1, count( $items ) ),
			)
		);
	}

	/**
	 * Nothing on this day (or with this status).
	 */
	public function no_items() {
		if ( ! empty( $this->args['filtered'] ) ) {
			esc_html_e( 'No bookings match these filters.', 'seatora' );
			return;
		}
		esc_html_e( 'No bookings in this period yet. Phone and walk-in bookings you add show up here.', 'seatora' );
		echo ' <a class="button button-small" href="' . esc_url( Staff_App_Page::new_booking_url() ) . '">' . esc_html__( 'New Booking', 'seatora' ) . '</a>';
	}

	/**
	 * Id of a booking's row form (the table picker sits in another cell and joins it by id).
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	private static function form_id( $b ) {
		return 'seatora-booking-' . (int) $b->id;
	}

	/**
	 * Status dot + start–end time; where the booking came from.
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	protected function column_time( $b ) {
		$out  = '<span class="seatora-ol__line"><span class="seatora-ol__dot is-' . esc_attr( $b->status ) . '" aria-hidden="true"></span>';
		$out .= '<a class="row-title" href="' . esc_url( Reservations_Page::booking_url( $b->id ) ) . '">' . esc_html( Reservations_Page::time_label( substr( $b->starts_at, 11, 5 ) ) ) . '–' . esc_html( Reservations_Page::time_label( substr( $b->ends_at, 11, 5 ) ) ) . '</a>';
		$out .= '<a class="seatora-ol__peek" href="' . esc_url( Reservations_Page::booking_url( $b->id ) ) . '" aria-label="' . esc_attr__( 'View booking', 'seatora' ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></a></span>';
		$when = '';
		if ( ! empty( $this->args['many_days'] ) ) {
			$day  = Reservations::local( substr( $b->starts_at, 0, 10 ) );
			$when = $day ? wp_date( 'D, ' . get_option( 'date_format' ), $day->getTimestamp() ) . ' · ' : '';
		}
		$out .= '<span class="seatora-ol__sub">' . esc_html( $when ) . ( 'online' === $b->source ? esc_html__( 'Online booking', 'seatora' ) : esc_html__( 'Added by staff', 'seatora' ) ) . '</span>';
		return $out;
	}

	/**
	 * Name with a party-size badge; phone · email; note.
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	protected function column_guest( $b ) {
		$party = (int) $b->party_size;
		$out   = '<span class="seatora-ol__line"><strong class="seatora-ol__who">' . esc_html( $b->name ) . '</strong>';
		/* translators: %s: number of people. */
		$out .= '<span class="seatora-type is-dine_in"><span class="dashicons dashicons-groups" aria-hidden="true"></span>' . esc_html( sprintf( _n( '%s person', '%s people', $party, 'seatora' ), number_format_i18n( $party ) ) ) . '</span></span>';
		$out .= '<span class="seatora-ol__sub"><a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $b->phone ) ) . '">' . esc_html( $b->phone ) . '</a>';
		if ( $b->email ) {
			$out .= ' · <a href="' . esc_url( 'mailto:' . $b->email ) . '">' . esc_html( $b->email ) . '</a>';
		}
		$out .= '</span>';
		if ( $b->note ) {
			$out .= '<span class="seatora-ol__sub seatora-ol__note">' . esc_html( $b->note ) . '</span>';
		}
		return $out;
	}

	/**
	 * Active bookings: the several-tables picker (joins the row form), with taken tables greyed out.
	 * Others: the table names, and a warning when the seats were short.
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	protected function column_table( $b ) {
		$ids = Reservations::table_ids( $b->id );
		if ( ! in_array( $b->status, Reservations::ACTIVE, true ) ) {
			$info = Reservations::tables_info( $ids );
			if ( ! $info['tables'] ) {
				return '<span class="seatora-muted">—</span>';
			}
			$line = Reservations_Page::seats_line( $info['seats'], (int) $b->party_size );
			return '<strong>' . esc_html( $info['names'] ) . '</strong><span class="seatora-tp__fit ' . esc_attr( $line['class'] ) . '">' . esc_html( $line['text'] ) . '</span>';
		}
		$start = new \DateTimeImmutable( $b->starts_at, wp_timezone() );
		$end   = new \DateTimeImmutable( $b->ends_at, wp_timezone() );
		ob_start();
		Reservations_Page::tables_picker(
			$this->args['tables'],
			$ids,
			(int) $b->party_size,
			array(
				'form' => self::form_id( $b ),
				'busy' => Reservations::busy_tables( $start, $end, (int) $b->id ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Status badge.
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	protected function column_status( $b ) {
		$labels = Reservations::status_labels();
		return '<span class="seatora-badge seatora-ol__status is-' . esc_attr( $b->status ) . '">' . esc_html( $labels[ $b->status ] ?? $b->status ) . '</span>';
	}

	/**
	 * Main action (Confirm / Save tables) + "⋯" menu (No-show, Cancel booking). Closed bookings: nothing.
	 *
	 * @param object $b Booking row.
	 * @return string
	 */
	protected function column_actions( $b ) {
		$view = '<a class="button button-small seatora-ol__view" href="' . esc_url( Reservations_Page::booking_url( $b->id ) ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span>' . esc_html__( 'View', 'seatora' )
			/* translators: %s: guest name. */
			. '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'booking for %s', 'seatora' ), $b->name ) ) . '</span></a>';
		if ( ! in_array( $b->status, Reservations::ACTIVE, true ) ) {
			return '<span class="seatora-ol__actions">' . $view . '</span>';
		}
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="<?php echo esc_attr( self::form_id( $b ) ); ?>" class="seatora-ol__actions">
			<input type="hidden" name="action" value="seatora_reservation_action" />
			<input type="hidden" name="reservation_id" value="<?php echo esc_attr( $b->id ); ?>" />
			<input type="hidden" name="date" value="<?php echo esc_attr( $this->args['date'] ); ?>" />
			<input type="hidden" name="view" value="<?php echo esc_attr( $this->args['view'] ); ?>" />
			<?php foreach ( (array) ( $this->args['keep'] ?? array() ) as $k => $v ) : ?>
				<input type="hidden" name="keep[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $v ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( 'seatora_reservation_' . $b->id, '_wpnonce', false ); ?>
			<?php if ( 'pending' === $b->status ) : ?>
				<button type="submit" name="do" value="confirm" class="button button-primary button-small"><?php esc_html_e( 'Confirm', 'seatora' ); ?></button>
			<?php else : ?>
				<button type="submit" name="do" value="table" class="button button-small"><?php esc_html_e( 'Save tables', 'seatora' ); ?></button>
			<?php endif; ?>
			<details class="seatora-kebab">
				<summary class="button button-small" aria-label="<?php esc_attr_e( 'More actions', 'seatora' ); ?>"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span></summary>
				<span class="seatora-kebab__menu">
					<a href="<?php echo esc_url( Reservations_Page::booking_url( $b->id ) ); ?>"><?php esc_html_e( 'Booking details', 'seatora' ); ?></a>
					<?php if ( 'confirmed' === $b->status ) : ?>
						<button type="submit" name="do" value="no_show"><?php esc_html_e( 'Mark as no-show', 'seatora' ); ?></button>
					<?php endif; ?>
					<button type="submit" name="do" value="cancel" class="is-danger"><?php esc_html_e( 'Cancel booking', 'seatora' ); ?></button>
				</span>
			</details>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Fallback.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}
}
