<?php
/**
 * Admin: the customers list as a WordPress list table (sortable columns, Screen Options,
 * WordPress pagination).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Clock;
use Seatora\Customers\Customers;
use Seatora\Money;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Customers list table.
 */
final class Customers_List_Table extends \WP_List_Table {

	/** Screen Options "per page" user option. */
	const PER_PAGE_OPTION = 'seatora_customers_per_page';

	/**
	 * Search text.
	 *
	 * @var string
	 */
	private $search;

	/**
	 * Visits / spent / last visit / bookings per customer id.
	 *
	 * @var array
	 */
	private $stats = array();

	/**
	 * Constructor.
	 *
	 * @param string $search Search text.
	 */
	public function __construct( $search ) {
		$this->search = (string) $search;
		parent::__construct(
			array(
				'singular' => 'customer',
				'plural'   => 'customers',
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
			'name'       => __( 'Name', 'seatora' ),
			'phone'      => __( 'Phone', 'seatora' ),
			'email'      => __( 'Email', 'seatora' ),
			'visits'     => __( 'Visits', 'seatora' ),
			'spent'      => __( 'Spent', 'seatora' ),
			'last_visit' => __( 'Last visit', 'seatora' ),
			'bookings'   => __( 'Bookings', 'seatora' ),
			'actions'    => __( 'Actions', 'seatora' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'phone'      => array( 'phone', false ),
			'visits'     => array( 'visits', true ),
			'spent'      => array( 'spent', true ),
			'last_visit' => array( 'last_visit', true ),
		);
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'name';
	}

	/**
	 * No stripes.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return array( 'widefat', 'fixed', 'table-view-list', 'seatora-wptable', 'seatora-customers-table' );
	}

	/**
	 * Load the rows.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'recent';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable
		$per_page = $this->get_items_per_page( self::PER_PAGE_OPTION, 20 );
		$result   = Customers::search( $this->search, $this->get_pagenum(), $per_page, $orderby, $order );

		$this->items = $result['rows'];
		$this->stats = Customers::stats( wp_list_pluck( $result['rows'], 'id' ) );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Nothing found.
	 */
	public function no_items() {
		if ( '' !== $this->search ) {
			esc_html_e( 'No customers match your search.', 'seatora' );
		} else {
			esc_html_e( 'No customers yet. They are added from table bookings and when staff add a phone number to an order.', 'seatora' );
		}
	}

	/**
	 * Stats for one row.
	 *
	 * @param object $c Customer row.
	 * @return array
	 */
	private function stat( $c ) {
		return isset( $this->stats[ (int) $c->id ] ) ? $this->stats[ (int) $c->id ] : array(
			'visits'     => 0,
			'spent'      => 0,
			'last_visit' => '',
			'bookings'   => 0,
		);
	}

	/**
	 * Name (links to edit) + note.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_name( $c ) {
		$out = '<a class="row-title" href="' . esc_url( Customers_Page::url( array( 'edit' => $c->id ) ) ) . '">' . esc_html( '' !== $c->name ? $c->name : __( '(no name)', 'seatora' ) ) . '</a>';
		if ( '' !== (string) $c->note ) {
			$out .= '<br /><small class="seatora-muted">' . esc_html( $c->note ) . '</small>';
		}
		return $out;
	}

	/**
	 * Phone (tap to call).
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_phone( $c ) {
		return '<a href="' . esc_url( 'tel:' . $c->phone ) . '">' . esc_html( $c->phone ) . '</a>';
	}

	/**
	 * Email.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_email( $c ) {
		return '' !== (string) $c->email ? esc_html( $c->email ) : '—';
	}

	/**
	 * Paid visits.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_visits( $c ) {
		return esc_html( number_format_i18n( $this->stat( $c )['visits'] ) );
	}

	/**
	 * Money spent on paid orders.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_spent( $c ) {
		return esc_html( Money::format( $this->stat( $c )['spent'] ) );
	}

	/**
	 * Last paid visit.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_last_visit( $c ) {
		$last = $this->stat( $c )['last_visit'];
		return $last ? esc_html( wp_date( get_option( 'date_format' ), Clock::to_timestamp( $last ) ) ) : '—';
	}

	/**
	 * Bookings.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_bookings( $c ) {
		return esc_html( number_format_i18n( $this->stat( $c )['bookings'] ) );
	}

	/**
	 * Edit button.
	 *
	 * @param object $c Customer row.
	 * @return string
	 */
	protected function column_actions( $c ) {
		return '<a class="button button-small" href="' . esc_url( Customers_Page::url( array( 'edit' => $c->id ) ) ) . '">' . esc_html__( 'Edit', 'seatora' )
			. '<span class="screen-reader-text"> ' . esc_html( '' !== $c->name ? $c->name : $c->phone ) . '</span></a>';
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
