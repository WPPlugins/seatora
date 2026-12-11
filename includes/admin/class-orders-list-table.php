<?php
/**
 * Admin: the orders list as a WordPress list table (sortable columns, Screen Options,
 * WordPress pagination). The filters above it live in Orders_Page.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Clock;
use Seatora\Money;
use Seatora\Orders\Orders;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Orders list table.
 */
final class Orders_List_Table extends \WP_List_Table {

	/** Screen Options "per page" user option. */
	const PER_PAGE_OPTION = 'seatora_orders_per_page';

	/**
	 * Filters from the page (from, to, type, search, status, many_days).
	 *
	 * @var array
	 */
	private $filters;

	/**
	 * Orders::find() result: rows, total, counts, sums.
	 *
	 * @var array
	 */
	public $result = array(
		'rows'   => array(),
		'total'  => 0,
		'counts' => array(),
		'sums'   => array(),
	);

	/**
	 * Item names, kitchen progress and payment methods per order id.
	 *
	 * @var array
	 */
	private $extras = array();

	/**
	 * Constructor.
	 *
	 * @param array $filters Filters (see Orders_Page::render_list()).
	 */
	public function __construct( array $filters ) {
		$this->filters = $filters;
		parent::__construct(
			array(
				'singular' => 'order',
				'plural'   => 'orders',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns (also listed in Screen Options so they can be hidden).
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
			'order'   => __( 'Order', 'seatora' ),
			'items'   => __( 'Items', 'seatora' ),
			'opened'  => __( 'Opened', 'seatora' ),
			'payment' => __( 'Payment', 'seatora' ),
			'status'  => __( 'Status', 'seatora' ),
			'total'   => __( 'Total', 'seatora' ),
			'actions' => __( 'Actions', 'seatora' ),
		);
	}

	/**
	 * Sortable columns: column => [orderby, first click descending].
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'order'  => array( 'number', true ),
			// Default order: newest first (5th item marks it as the initial sort, WP 6.3+).
			'opened' => array( 'opened', true, '', '', 'desc' ),
			'items'  => array( 'items', true ),
			'total'  => array( 'total', true ),
		);
	}

	/**
	 * Primary column (holds the mobile "show more details" toggle).
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'order';
	}

	/**
	 * No stripes: rows are separated by light lines, like the other Seatora lists.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return array( 'widefat', 'fixed', 'table-view-list', 'striped', 'seatora-wptable', 'seatora-orders-table' );
	}

	/**
	 * Load the rows.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'opened';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable
		$per_page = $this->get_items_per_page( self::PER_PAGE_OPTION, 20 );

		$this->result = Orders::find(
			array(
				'from'     => $this->filters['from'],
				'to'       => $this->filters['to'],
				'type'     => $this->filters['type'],
				'search'   => $this->filters['search'],
				'status'   => $this->filters['status'],
				'page'     => $this->get_pagenum(),
				'per_page' => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);
		$this->items  = $this->result['rows'];
		$this->extras = Orders::list_extras( wp_list_pluck( $this->items, 'id' ) );
		$this->set_pagination_args(
			array(
				'total_items' => $this->result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Nothing found.
	 */
	public function no_items() {
		esc_html_e( 'No orders found for the selected filters.', 'seatora' );
		if ( ! empty( $this->filters['all_time_url'] ) ) {
			echo ' <a href="' . esc_url( $this->filters['all_time_url'] ) . '">' . esc_html__( 'Look in all time', 'seatora' ) . '</a>';
		}
	}

	/**
	 * Extras for one row.
	 *
	 * @param object $o Order row.
	 * @return array
	 */
	private function extra( $o ) {
		return isset( $this->extras[ (int) $o->id ] ) ? $this->extras[ (int) $o->id ] : array(
			'items'   => array(),
			'kitchen' => '',
			'methods' => array(),
		);
	}

	/**
	 * "Today, 3:44 pm", "Yesterday, …" or "25 Nov 2026, …" (site formats).
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function day_time( $ts ) {
		$day   = wp_date( 'Y-m-d', $ts );
		$today = wp_date( 'Y-m-d' );
		$time  = wp_date( \Seatora\Settings::time_format(), $ts );
		if ( $day === $today ) {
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
	 * Status dot, number, view icon; customer with a Dine-in / Takeaway badge; "… ago · by staff".
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_order( $o ) {
		$url      = Orders_Page::order_url( $o->id );
		$takeaway = 'takeaway' === $o->type;
		$staff    = get_userdata( (int) $o->opened_by );
		$ts       = Clock::to_timestamp( $o->created_at );
		$name     = '' !== $o->customer_name ? $o->customer_name : __( 'Walk-in guest', 'seatora' );
		$badge    = $takeaway
			? '<span class="seatora-type is-takeaway"><span class="dashicons dashicons-cart" aria-hidden="true"></span>' . esc_html__( 'Takeaway', 'seatora' ) . '</span>'
			: '<span class="seatora-type is-dine_in"><span class="dashicons dashicons-food" aria-hidden="true"></span>' . esc_html(
				'' !== (string) $o->table_name
					/* translators: %s: table name. */
					? sprintf( __( 'Dine-in · %s', 'seatora' ), $o->table_name )
					: __( 'Dine-in', 'seatora' )
			) . '</span>';

		$out  = '<span class="seatora-ol__line">';
		$out .= '<span class="seatora-ol__dot is-' . esc_attr( $o->status ) . '" aria-hidden="true"></span>';
		$out .= '<a class="row-title" href="' . esc_url( $url ) . '">#' . esc_html( number_format_i18n( $o->order_number ) ) . '</a>';
		$out .= '<a class="seatora-ol__peek" href="' . esc_url( $url ) . '" aria-label="' . esc_attr__( 'View order', 'seatora' ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></a>';
		$out .= '</span>';
		$out .= '<span class="seatora-ol__line"><strong class="seatora-ol__who">' . esc_html( $name ) . '</strong>' . $badge . '</span>';
		$out .= '<span class="seatora-ol__sub">';
		/* translators: %s: time since, e.g. "3 hours". */
		$out .= $ts ? esc_html( sprintf( __( '%s ago', 'seatora' ), human_time_diff( $ts ) ) ) : '';
		/* translators: %s: staff name. */
		$out .= $staff ? ' · ' . esc_html( sprintf( __( 'by %s', 'seatora' ), $staff->display_name ) ) : '';
		$out .= '</span>';
		return $out;
	}

	/**
	 * "3 items" + the item names.
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_items( $o ) {
		$items = $this->extra( $o )['items'];
		$qty   = (int) $o->item_count;
		/* translators: %s: number of items. */
		$out = '<strong>' . esc_html( sprintf( _n( '%s item', '%s items', $qty, 'seatora' ), number_format_i18n( $qty ) ) ) . '</strong>';
		if ( $items ) {
			$names = array_unique( wp_list_pluck( $items, 'name' ) );
			$out  .= '<span class="seatora-ol__sub seatora-ol__names">' . esc_html( implode( ', ', $names ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * When it was opened + kitchen progress.
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_opened( $o ) {
		$ts  = Clock::to_timestamp( $o->created_at );
		$out = $ts ? esc_html( self::day_time( $ts ) ) : '—';
		if ( 'cancelled' === $o->status ) {
			return $out;
		}
		$labels = array(
			'not_sent'   => __( 'Not sent to kitchen', 'seatora' ),
			'in_kitchen' => __( 'In kitchen', 'seatora' ),
			'cooking'    => __( 'Cooking', 'seatora' ),
			'ready'      => 'takeaway' === $o->type ? __( 'Ready for pickup', 'seatora' ) : __( 'Ready to serve', 'seatora' ),
			'served'     => __( 'Served', 'seatora' ),
		);
		$state  = $this->extra( $o )['kitchen'];
		if ( isset( $labels[ $state ] ) ) {
			$out .= '<span class="seatora-ol__state is-' . esc_attr( $state ) . '">' . esc_html( $labels[ $state ] ) . '</span>';
		}
		return $out;
	}

	/**
	 * Paid / Unpaid / Part paid badge + methods.
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_payment( $o ) {
		$methods = $this->extra( $o )['methods'];
		$paid    = (float) $o->paid_total;
		if ( 'paid' === $o->status ) {
			$badge = array( 'paid', 'yes-alt', __( 'Paid', 'seatora' ) );
		} elseif ( 'cancelled' === $o->status ) {
			$badge = array( 'cancelled', 'dismiss', $paid > 0 ? __( 'Refund due', 'seatora' ) : __( 'Not paid', 'seatora' ) );
		} elseif ( $paid > 0 ) {
			$badge = array( 'billed', 'clock', __( 'Part paid', 'seatora' ) );
		} else {
			$badge = array( 'unpaid', 'warning', __( 'Unpaid', 'seatora' ) );
		}
		$out = '<span class="seatora-pay is-' . esc_attr( $badge[0] ) . '"><span class="dashicons dashicons-' . esc_attr( $badge[1] ) . '" aria-hidden="true"></span>' . esc_html( $badge[2] ) . '</span>';
		if ( $methods ) {
			$out .= '<span class="seatora-ol__sub">' . esc_html( implode( ', ', array_unique( $methods ) ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * Order status badge.
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_status( $o ) {
		$labels = Orders_Page::status_labels();
		return '<span class="seatora-badge seatora-ol__status is-' . esc_attr( $o->status ) . '">' . esc_html( $labels[ $o->status ] ?? $o->status ) . '</span>';
	}

	/**
	 * Total.
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_total( $o ) {
		return '<strong class="seatora-ol__total' . ( 'cancelled' === $o->status ? ' is-cancelled' : '' ) . '">' . esc_html( Money::format( $o->total ) ) . '</strong>';
	}

	/**
	 * View button + POS button (open the order in the POS; not for cancelled orders).
	 *
	 * @param object $o Order row.
	 * @return string
	 */
	protected function column_actions( $o ) {
		$url  = Orders_Page::order_url( $o->id );
		$out  = '<span class="seatora-ol__actions seatora-ol__actions--pair">';
		$out .= '<a class="button button-small seatora-ol__view" href="' . esc_url( $url ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span>' . esc_html__( 'View', 'seatora' )
			/* translators: %s: order number. */
			. '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'order #%s', 'seatora' ), number_format_i18n( $o->order_number ) ) ) . '</span></a>';
		if ( 'cancelled' !== $o->status ) {
			$label = 'paid' === $o->status ? __( 'Print receipt in POS', 'seatora' ) : __( 'Open in POS', 'seatora' );
			$out  .= '<a class="button button-small seatora-ol__view" href="' . esc_url( Staff_App_Page::pos_url( (int) $o->id ) ) . '" title="' . esc_attr( $label ) . '"><span class="dashicons dashicons-cart" aria-hidden="true"></span>' . esc_html__( 'POS', 'seatora' )
				. '<span class="screen-reader-text"> ' . esc_html( $label ) . '</span></a>';
		}
		$out .= '</span>';
		return $out;
	}

	/**
	 * Fallback for unknown columns.
	 *
	 * @param object $item        Order row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}
}
