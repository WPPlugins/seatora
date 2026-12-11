<?php
/**
 * Orders: lifecycle, lines, kitchen rounds, payments.
 *
 * Order status: open → billed → paid, or cancelled / merged.
 * Line status: new (not sent) → pending → cooking → ready → served, or void.
 *
 * @package Seatora
 */

namespace Seatora\Orders;

use Seatora\Clock;
use Seatora\Floor\Floor;
use Seatora\Install\Schema;
use Seatora\Money;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Order repository and rules.
 */
final class Orders {

	const OPEN_STATUSES = array( 'open', 'billed' );
	const TYPES         = array( 'dine_in', 'takeaway' );
	const SENT_STATUSES = array( 'pending', 'cooking', 'ready', 'served' );

	/** Allowed line status changes after a line is sent. */
	const ITEM_TRANSITIONS = array(
		'pending' => array( 'cooking', 'ready', 'served' ),
		'cooking' => array( 'pending', 'ready', 'served' ),
		'ready'   => array( 'cooking', 'served' ),
		'served'  => array(),
	);

	/**
	 * Small amount used to compare money floats.
	 */
	const EPSILON = 0.004;

	// ------------------------------------------------------------------
	// Reading.
	// ------------------------------------------------------------------

	/**
	 * One order row.
	 *
	 * @param int $id Order id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t = Schema::table( 'orders' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) );
	}

	/**
	 * Open and billed orders, oldest first.
	 *
	 * @return object[]
	 */
	public static function open_orders() {
		global $wpdb;
		$t = Schema::table( 'orders' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE location_id = %d AND status IN ('open','billed') ORDER BY id", $t, Schema::DEFAULT_LOCATION ) );
	}

	/**
	 * Open/billed order on a table.
	 *
	 * @param int $table_id Table id.
	 * @return object|null
	 */
	public static function open_order_for_table( $table_id ) {
		global $wpdb;
		$t = Schema::table( 'orders' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE table_id = %d AND status IN ('open','billed') ORDER BY id DESC LIMIT 1", $t, $table_id ) );
		if ( $order ) {
			return $order;
		}
		// A table joined to another table's open order (big party) is busy too.
		$j = Schema::table( 'order_tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT o.* FROM %i o JOIN %i j ON j.order_id = o.id WHERE j.table_id = %d AND o.status IN ('open','billed') ORDER BY o.id DESC LIMIT 1", $t, $j, $table_id ) );
	}

	/**
	 * Join extra tables to an order (one bill for a big party). They are busy while it is open.
	 *
	 * @param int   $order_id  Order id.
	 * @param int[] $table_ids Tables.
	 */
	public static function join_tables( $order_id, array $table_ids ) {
		global $wpdb;
		$j = Schema::table( 'order_tables' );
		foreach ( array_unique( array_filter( array_map( 'intval', $table_ids ) ) ) as $table_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (order_id, table_id) VALUES (%d, %d)', $j, $order_id, $table_id ) );
		}
	}

	/**
	 * Table label of an order: main table + joined ones ("T1 + T3"), '' for takeaway.
	 *
	 * @param object $order Order row.
	 * @return string
	 */
	public static function table_label( $order ) {
		$names = array();
		foreach ( array_merge( array( (int) $order->table_id ), self::joined_tables( $order->id ) ) as $id ) {
			$table = $id ? Floor::get_table( $id ) : null;
			if ( $table ) {
				$names[] = $table->name;
			}
		}
		return implode( ' + ', $names );
	}

	/**
	 * Extra tables joined to an order.
	 *
	 * @param int $order_id Order id.
	 * @return int[]
	 */
	public static function joined_tables( $order_id ) {
		global $wpdb;
		$j = Schema::table( 'order_tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT table_id FROM %i WHERE order_id = %d ORDER BY table_id', $j, $order_id ) ) );
	}

	/**
	 * Lines of an order.
	 *
	 * @param int $order_id Order id.
	 * @return object[]
	 */
	public static function items( $order_id ) {
		global $wpdb;
		$t = Schema::table( 'order_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id', $t, $order_id ) );
	}

	/**
	 * One line of an order.
	 *
	 * @param int $order_id Order id.
	 * @param int $item_id  Line id.
	 * @return object|null
	 */
	public static function item( $order_id, $item_id ) {
		global $wpdb;
		$t = Schema::table( 'order_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d AND id = %d', $t, $order_id, $item_id ) );
	}

	/**
	 * Payments of an order.
	 *
	 * @param int $order_id Order id.
	 * @return object[]
	 */
	public static function payments( $order_id ) {
		global $wpdb;
		$t = Schema::table( 'payments' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id', $t, $order_id ) );
	}

	// ------------------------------------------------------------------
	// Lifecycle.
	// ------------------------------------------------------------------

	/**
	 * Open an order.
	 *
	 * @param array $args type, table_id, guests, customer_name, user_id, terminal_id.
	 * @return int|\WP_Error Order id.
	 */
	public static function create( array $args ) {
		global $wpdb;
		$type     = isset( $args['type'] ) ? (string) $args['type'] : '';
		$table_id = isset( $args['table_id'] ) ? (int) $args['table_id'] : 0;

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return self::error( 'seatora_order_type', __( 'Unknown order type.', 'seatora' ) );
		}
		if ( 'dine_in' === $type ) {
			$table = Floor::get_table( $table_id );
			if ( ! $table || ! (int) $table->active ) {
				return self::error( 'seatora_table_not_found', __( 'Table not found.', 'seatora' ), 404 );
			}
			$existing = self::open_order_for_table( $table_id );
			if ( $existing ) {
				return new \WP_Error(
					'seatora_table_busy',
					__( 'This table already has an open order.', 'seatora' ),
					array(
						'status'   => 409,
						'order_id' => (int) $existing->id,
					)
				);
			}
		} else {
			$table_id = 0;
		}

		$now  = Clock::mysql();
		$date = wp_date( 'Y-m-d' );
		$row  = array(
			'location_id'   => Schema::DEFAULT_LOCATION,
			'business_date' => $date,
			'type'          => $type,
			'source'        => isset( $args['source'] ) ? sanitize_key( $args['source'] ) : 'pos',
			'table_id'      => $table_id,
			'status'        => 'open',
			'guests'        => min( 999, absint( isset( $args['guests'] ) ? $args['guests'] : 0 ) ),
			'customer_name' => mb_substr( sanitize_text_field( isset( $args['customer_name'] ) ? $args['customer_name'] : '' ), 0, 100 ),
			'opened_by'     => (int) ( isset( $args['user_id'] ) ? $args['user_id'] : 0 ),
			'terminal_id'   => (int) ( isset( $args['terminal_id'] ) ? $args['terminal_id'] : 0 ),
			'created_at'    => $now,
			'updated_at'    => $now,
		);

		// Daily order number; the unique key makes a concurrent duplicate fail, so retry.
		$t = Schema::table( 'orders' );
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$max                 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(order_number) FROM %i WHERE location_id = %d AND business_date = %s', $t, Schema::DEFAULT_LOCATION, $date ) );
			$row['order_number'] = $max + 1;
			$suppress            = $wpdb->suppress_errors( true );
			$ok                  = $wpdb->insert( $t, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->suppress_errors( $suppress );
			if ( $ok ) {
				return (int) $wpdb->insert_id;
			}
		}
		return self::error( 'seatora_db', __( 'Could not create the order. Try again.', 'seatora' ), 500 );
	}

	/**
	 * Add a line (built by Line_Builder). Identical unsent lines are combined.
	 *
	 * @param int   $order_id Order id.
	 * @param array $line     Line data.
	 * @param int   $user_id  Staff user id.
	 * @return int|\WP_Error Line id.
	 */
	public static function add_line( $order_id, array $line, $user_id ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$addons = wp_json_encode( $line['addons'] );
		foreach ( self::items( $order_id ) as $existing ) {
			if ( 'new' === $existing->status
				&& 'pos' === $existing->source
				&& (int) $existing->menu_item_id === (int) $line['menu_item_id']
				&& $existing->variation_id === $line['variation_id']
				&& (string) $existing->addons === (string) $addons
				&& $existing->note === $line['note']
				&& Money::normalize( $existing->unit_price ) === $line['unit_price'] ) {
				$quantity = min( Line_Builder::MAX_QUANTITY, (int) $existing->quantity + (int) $line['quantity'] );
				self::update_line( $order_id, $existing->id, $quantity, null );
				return (int) $existing->id;
			}
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::table( 'order_items' ),
			array(
				'order_id'       => (int) $order_id,
				'menu_item_id'   => (int) $line['menu_item_id'],
				'name'           => $line['name'],
				'variation_id'   => $line['variation_id'],
				'variation_name' => $line['variation_name'],
				'addons'         => $addons,
				'unit_price'     => $line['unit_price'],
				'quantity'       => (int) $line['quantity'],
				'line_total'     => $line['line_total'],
				'note'           => $line['note'],
				'status'         => 'new',
				'source'         => 'pos',
				'created_by'     => (int) $user_id,
				'created_at'     => Clock::mysql(),
			)
		);
		$id = (int) $wpdb->insert_id;
		self::reopen_if_billed( $order );
		self::recalc( $order_id );
		return $id;
	}

	/**
	 * Change quantity and/or note of a line that is not sent yet.
	 *
	 * @param int         $order_id Order id.
	 * @param int         $item_id  Line id.
	 * @param int|null    $quantity New quantity (null = keep).
	 * @param string|null $note     New note (null = keep).
	 * @return true|\WP_Error
	 */
	public static function update_line( $order_id, $item_id, $quantity, $note ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$item = self::item( $order_id, $item_id );
		if ( ! $item ) {
			return self::error( 'seatora_item_not_found', __( 'Order line not found.', 'seatora' ), 404 );
		}
		if ( 'new' !== $item->status ) {
			return self::error( 'seatora_item_sent', __( 'This item was already sent to the kitchen. Void it instead.', 'seatora' ), 409 );
		}
		$data = array();
		if ( null !== $quantity ) {
			$quantity           = min( Line_Builder::MAX_QUANTITY, max( 1, (int) $quantity ) );
			$data['quantity']   = $quantity;
			$data['line_total'] = Money::normalize( (float) $item->unit_price * $quantity );
		}
		if ( null !== $note ) {
			$data['note'] = mb_substr( sanitize_text_field( $note ), 0, 255 );
		}
		if ( $data ) {
			$wpdb->update( Schema::table( 'order_items' ), $data, array( 'id' => (int) $item_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::recalc( $order_id );
		}
		return true;
	}

	/**
	 * Delete a line that is not sent yet.
	 *
	 * @param int $order_id Order id.
	 * @param int $item_id  Line id.
	 * @return true|\WP_Error
	 */
	public static function remove_line( $order_id, $item_id ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$item = self::item( $order_id, $item_id );
		if ( ! $item ) {
			return self::error( 'seatora_item_not_found', __( 'Order line not found.', 'seatora' ), 404 );
		}
		if ( 'new' !== $item->status ) {
			return self::error( 'seatora_item_sent', __( 'This item was already sent to the kitchen. Void it instead.', 'seatora' ), 409 );
		}
		$wpdb->delete( Schema::table( 'order_items' ), array( 'id' => (int) $item_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		self::recalc( $order_id );
		return true;
	}

	/**
	 * Void a sent line (needs an approver with the void capability).
	 *
	 * @param int    $order_id    Order id.
	 * @param int    $item_id     Line id.
	 * @param int    $approver_id Approving manager.
	 * @param string $reason      Reason (required).
	 * @return true|\WP_Error
	 */
	public static function void_line( $order_id, $item_id, $approver_id, $reason ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$item = self::item( $order_id, $item_id );
		if ( ! $item || 'void' === $item->status ) {
			return self::error( 'seatora_item_not_found', __( 'Order line not found.', 'seatora' ), 404 );
		}
		if ( 'new' === $item->status ) {
			return self::error( 'seatora_item_not_sent', __( 'This item was not sent yet. Remove it instead.', 'seatora' ), 409 );
		}
		$reason = self::reason( $reason );
		if ( is_wp_error( $reason ) ) {
			return $reason;
		}
		if ( (float) $order->paid_total > self::EPSILON ) {
			return self::error( 'seatora_order_has_payments', __( 'Payments were already taken on this order.', 'seatora' ), 409 );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'order_items' ),
			array(
				'status'            => 'void',
				'voided_by'         => (int) $approver_id,
				'void_reason'       => $reason,
				'status_changed_at' => Clock::mysql(),
			),
			array( 'id' => (int) $item_id )
		);
		self::recalc( $order_id );
		return true;
	}

	/**
	 * Send all new lines to the kitchen as the next round.
	 *
	 * @param int $order_id Order id.
	 * @return array|\WP_Error round (int) and items (sent lines).
	 */
	public static function send( $order_id ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$items = self::items( $order_id );
		$new   = array_values(
			array_filter(
				$items,
				function ( $i ) {
					return 'new' === $i->status;
				}
			)
		);
		if ( ! $new ) {
			return self::error( 'seatora_nothing_to_send', __( 'There are no new items to send.', 'seatora' ), 409 );
		}
		$round = 1 + (int) max( array_map( 'intval', wp_list_pluck( $items, 'round' ) ) );
		$now   = Clock::mysql();
		$t     = Schema::table( 'order_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'pending', round = %d, sent_at = %s, status_changed_at = %s WHERE order_id = %d AND status = 'new'", $t, $round, $now, $now, $order_id ) );
		self::touch( $order_id );

		$sent = array();
		foreach ( self::items( $order_id ) as $item ) {
			if ( (int) $item->round === $round ) {
				$sent[] = self::item_to_array( $item );
			}
		}
		return array(
			'round' => $round,
			'items' => $sent,
		);
	}

	/**
	 * Change a sent line's status (kitchen progress / served).
	 *
	 * @param int    $order_id Order id.
	 * @param int    $item_id  Line id.
	 * @param string $status   New status.
	 * @return true|\WP_Error
	 */
	public static function set_item_status( $order_id, $item_id, $status ) {
		global $wpdb;
		$order = self::in_progress( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$item = self::item( $order_id, $item_id );
		if ( ! $item ) {
			return self::error( 'seatora_item_not_found', __( 'Order line not found.', 'seatora' ), 404 );
		}
		$allowed = isset( self::ITEM_TRANSITIONS[ $item->status ] ) ? self::ITEM_TRANSITIONS[ $item->status ] : array();
		if ( ! in_array( $status, $allowed, true ) ) {
			return self::error( 'seatora_item_status', __( 'This status change is not allowed.', 'seatora' ), 409 );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'order_items' ),
			array(
				'status'            => $status,
				'status_changed_at' => Clock::mysql(),
			),
			array( 'id' => (int) $item_id )
		);
		self::touch( $order_id );
		return true;
	}

	/**
	 * Set or clear the order discount.
	 *
	 * @param int    $order_id Order id.
	 * @param string $type     '', 'percent' or 'amount'.
	 * @param mixed  $value    Value.
	 * @return true|\WP_Error
	 */
	public static function set_discount( $order_id, $type, $value ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( (float) $order->paid_total > self::EPSILON ) {
			return self::error( 'seatora_order_has_payments', __( 'Payments were already taken on this order.', 'seatora' ), 409 );
		}
		if ( ! in_array( $type, array( '', 'percent', 'amount' ), true ) ) {
			return self::error( 'seatora_discount_type', __( 'Unknown discount type.', 'seatora' ) );
		}
		$value = max( 0.0, (float) $value );
		if ( 'percent' === $type ) {
			$value = min( 100.0, $value );
		}
		if ( '' === $type || $value <= 0 ) {
			$type  = '';
			$value = 0;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'discount_type'  => $type,
				'discount_value' => $value,
			),
			array( 'id' => (int) $order_id )
		);
		self::recalc( $order_id );
		return true;
	}

	/**
	 * Mark the bill as printed/presented.
	 *
	 * @param int $order_id Order id.
	 * @return true|\WP_Error
	 */
	public static function bill( $order_id ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$check = self::check_ready_to_pay( $order_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'status'     => 'billed',
				'billed_at'  => Clock::mysql(),
				'updated_at' => Clock::mysql(),
			),
			array( 'id' => (int) $order_id )
		);
		return true;
	}

	/**
	 * Take a payment. Closes the order when fully paid.
	 *
	 * @param int   $order_id Order id.
	 * @param array $args     method, amount, tendered (cash), reference, user_id, terminal_id.
	 * @return array|\WP_Error payment_id, change, paid (bool).
	 */
	public static function add_payment( $order_id, array $args ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$check = self::check_ready_to_pay( $order_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$methods = (array) Settings::get( 'payment_methods' );
		$method  = isset( $args['method'] ) ? (string) $args['method'] : '';
		if ( ! in_array( $method, $methods, true ) ) {
			return self::error( 'seatora_payment_method', __( 'Unknown payment method.', 'seatora' ) );
		}

		$d         = Money::decimals();
		$remaining = round( (float) $order->total - (float) $order->paid_total, $d );
		$amount    = round( max( 0.0, (float) ( isset( $args['amount'] ) ? $args['amount'] : 0 ) ), $d );
		$is_cash   = 'cash' === strtolower( $method );
		$tendered  = $amount;
		$change    = 0.0;

		if ( $amount <= 0 ) {
			return self::error( 'seatora_payment_amount', __( 'Enter an amount.', 'seatora' ) );
		}
		if ( $amount > $remaining + self::EPSILON ) {
			if ( ! $is_cash ) {
				return self::error( 'seatora_payment_too_much', __( 'The amount is more than what is left to pay.', 'seatora' ) );
			}
			// Cash: the guest hands over more; the rest is change.
			$tendered = $amount;
			$amount   = $remaining;
			$change   = round( $tendered - $amount, $d );
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::table( 'payments' ),
			array(
				'order_id'      => (int) $order_id,
				'method'        => $method,
				'amount'        => Money::normalize( $amount ),
				'tendered'      => Money::normalize( $tendered ),
				'change_amount' => Money::normalize( $change ),
				'reference'     => mb_substr( sanitize_text_field( isset( $args['reference'] ) ? $args['reference'] : '' ), 0, 100 ),
				'staff_id'      => (int) ( isset( $args['user_id'] ) ? $args['user_id'] : 0 ),
				'terminal_id'   => (int) ( isset( $args['terminal_id'] ) ? $args['terminal_id'] : 0 ),
				'created_at'    => Clock::mysql(),
			)
		);
		$payment_id = (int) $wpdb->insert_id;

		$paid_total = round( (float) $order->paid_total + $amount, $d );
		$fully_paid = $paid_total >= (float) $order->total - self::EPSILON;
		$data       = array(
			'paid_total'   => Money::normalize( $paid_total ),
			'change_total' => Money::normalize( (float) $order->change_total + $change ),
			'updated_at'   => Clock::mysql(),
		);
		if ( $fully_paid ) {
			$data['status']    = 'paid';
			$data['closed_at'] = Clock::mysql();
		}
		$wpdb->update( Schema::table( 'orders' ), $data, array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'payment_id' => $payment_id,
			'change'     => Money::normalize( $change ),
			'paid'       => $fully_paid,
		);
	}

	/**
	 * Cancel an order without payments.
	 *
	 * @param int    $order_id    Order id.
	 * @param int    $approver_id Approving manager.
	 * @param string $reason      Reason.
	 * @return true|\WP_Error
	 */
	public static function cancel( $order_id, $approver_id, $reason ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( (float) $order->paid_total > self::EPSILON ) {
			return self::error( 'seatora_order_has_payments', __( 'Payments were already taken on this order.', 'seatora' ), 409 );
		}
		$reason = self::reason( $reason );
		if ( is_wp_error( $reason ) ) {
			return $reason;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'status'        => 'cancelled',
				'cancelled_by'  => (int) $approver_id,
				'cancel_reason' => $reason,
				'closed_at'     => Clock::mysql(),
				'updated_at'    => Clock::mysql(),
			),
			array( 'id' => (int) $order_id )
		);
		return true;
	}

	/**
	 * Move a dine-in order to a free table.
	 *
	 * @param int $order_id Order id.
	 * @param int $table_id Target table.
	 * @return true|\WP_Error
	 */
	public static function move( $order_id, $table_id ) {
		global $wpdb;
		$order = self::editable( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$table = Floor::get_table( $table_id );
		if ( ! $table || ! (int) $table->active ) {
			return self::error( 'seatora_table_not_found', __( 'Table not found.', 'seatora' ), 404 );
		}
		if ( self::open_order_for_table( $table_id ) ) {
			return self::error( 'seatora_table_busy', __( 'That table is not free. Merge the orders instead.', 'seatora' ), 409 );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'table_id'   => (int) $table_id,
				'type'       => 'dine_in',
				'updated_at' => Clock::mysql(),
			),
			array( 'id' => (int) $order_id )
		);
		return true;
	}

	/**
	 * Merge another open order into this one (its lines move here).
	 *
	 * @param int $target_id Order that stays.
	 * @param int $source_id Order that is merged away.
	 * @return true|\WP_Error
	 */
	public static function merge( $target_id, $source_id ) {
		global $wpdb;
		if ( (int) $target_id === (int) $source_id ) {
			return self::error( 'seatora_merge_same', __( 'Pick a different order to merge.', 'seatora' ) );
		}
		$target = self::editable( $target_id );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$source = self::editable( $source_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( (float) $source->paid_total > self::EPSILON || (float) $target->paid_total > self::EPSILON ) {
			return self::error( 'seatora_order_has_payments', __( 'Payments were already taken on this order.', 'seatora' ), 409 );
		}
		$wpdb->update( Schema::table( 'order_items' ), array( 'order_id' => (int) $target_id ), array( 'order_id' => (int) $source_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'status'      => 'merged',
				'merged_into' => (int) $target_id,
				'closed_at'   => Clock::mysql(),
				'updated_at'  => Clock::mysql(),
			),
			array( 'id' => (int) $source_id )
		);
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array( 'guests' => (int) $target->guests + (int) $source->guests ),
			array( 'id' => (int) $target_id )
		);
		self::reopen_if_billed( $target );
		self::recalc( $source_id );
		self::recalc( $target_id );
		return true;
	}

	/**
	 * Attach a customer (found or created by phone) to an order.
	 *
	 * @param int          $order_id Order id.
	 * @param string       $phone    Phone.
	 * @param string|array $name     Full name, or array( 'first' => …, 'last' => … ).
	 * @return int|\WP_Error Customer id.
	 */
	public static function set_customer( $order_id, $phone, $name ) {
		$order = self::in_progress( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$customer = \Seatora\Customers\Customers::upsert( $phone, $name );
		if ( ! $customer ) {
			return self::error( 'seatora_customer_phone', __( 'Enter a phone number.', 'seatora' ) );
		}
		self::link_customer( $order_id, $customer );
		return $customer;
	}

	/**
	 * Store the customer id (and their name) on an order.
	 *
	 * @param int $order_id    Order id.
	 * @param int $customer_id Customer id.
	 */
	public static function link_customer( $order_id, $customer_id ) {
		global $wpdb;
		$customer = \Seatora\Customers\Customers::get( $customer_id );
		if ( ! $customer ) {
			return;
		}
		$data = array( 'customer_id' => (int) $customer_id );
		if ( '' !== $customer->name ) {
			$data['customer_name'] = $customer->name;
		}
		$wpdb->update( Schema::table( 'orders' ), $data, array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	// ------------------------------------------------------------------
	// Kitchen.
	// ------------------------------------------------------------------

	/** Paid orders stay on the kitchen display / pickup list this long. */
	const PAID_WINDOW = 12 * HOUR_IN_SECONDS;

	/**
	 * Sent, unserved lines grouped into kitchen tickets (one per order round),
	 * oldest first. Includes paid orders (takeaway paid before cooking).
	 *
	 * @return array[]
	 */
	public static function kitchen_tickets() {
		global $wpdb;
		$i = Schema::table( 'order_items' );
		$o = Schema::table( 'orders' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.*, o.order_number, o.type, o.table_id, o.status AS order_status, o.guests, o.customer_name
				FROM %i i JOIN %i o ON o.id = i.order_id
				WHERE o.location_id = %d AND i.status IN ('pending','cooking','ready')
				AND ( o.status IN ('open','billed') OR ( o.status = 'paid' AND o.closed_at >= %s ) )
				ORDER BY i.sent_at, i.order_id, i.round, i.id",
				$i,
				$o,
				Schema::DEFAULT_LOCATION,
				Clock::mysql( -self::PAID_WINDOW )
			)
		);
		// phpcs:enable

		$tables = array();
		foreach ( Floor::tables() as $table ) {
			$tables[ (int) $table->id ] = $table->name;
		}

		$tickets = array();
		foreach ( $rows as $row ) {
			$key = $row->order_id . '-' . $row->round;
			if ( ! isset( $tickets[ $key ] ) ) {
				$tickets[ $key ] = array(
					'key'           => $key,
					'order_id'      => (int) $row->order_id,
					'number'        => (int) $row->order_number,
					'type'          => $row->type,
					'table_name'    => implode(
						' + ',
						array_filter(
							array_map(
								function ( $id ) use ( $tables ) {
									return isset( $tables[ $id ] ) ? $tables[ $id ] : ''; },
								array_merge( array( (int) $row->table_id ), self::joined_tables( $row->order_id ) )
							)
						)
					),
					'order_status'  => $row->order_status,
					'customer_name' => $row->customer_name,
					'guests'        => (int) $row->guests,
					'round'         => (int) $row->round,
					'sent_at'       => Clock::to_timestamp( $row->sent_at ),
					'items'         => array(),
				);
			}//end if
			$tickets[ $key ]['items'][] = self::item_to_array( $row );
		}//end foreach
		return array_values( $tickets );
	}

	/**
	 * Mark every pending/cooking line of a round as ready ("bump" a ticket).
	 *
	 * @param int $order_id Order id.
	 * @param int $round    Round.
	 * @return int|\WP_Error Number of lines changed.
	 */
	public static function bump_round( $order_id, $round ) {
		global $wpdb;
		$order = self::in_progress( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$t = Schema::table( 'order_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$changed = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'ready', status_changed_at = %s WHERE order_id = %d AND round = %d AND status IN ('pending','cooking')", $t, Clock::mysql(), $order_id, $round ) );
		self::touch( $order_id );
		return $changed;
	}

	/**
	 * Paid orders that still have food to hand over (pickup list on the floor).
	 *
	 * @return object[]
	 */
	public static function awaiting_pickup() {
		global $wpdb;
		$i = Schema::table( 'order_items' );
		$o = Schema::table( 'orders' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.* FROM %i o WHERE o.location_id = %d AND o.status = 'paid' AND o.closed_at >= %s
				AND EXISTS ( SELECT 1 FROM %i i WHERE i.order_id = o.id AND i.status IN ('pending','cooking','ready') )
				ORDER BY o.id",
				$o,
				Schema::DEFAULT_LOCATION,
				Clock::mysql( -self::PAID_WINDOW ),
				$i
			)
		);
		// phpcs:enable
	}

	// ------------------------------------------------------------------
	// Totals and shapes.
	// ------------------------------------------------------------------

	/**
	 * Recalculate and store totals.
	 *
	 * @param int $order_id Order id.
	 */
	public static function recalc( $order_id ) {
		global $wpdb;
		$order = self::get( $order_id );
		if ( ! $order ) {
			return;
		}
		$lines = array();
		foreach ( self::items( $order_id ) as $item ) {
			if ( 'void' !== $item->status ) {
				$lines[] = (float) $item->line_total;
			}
		}
		$totals = Totals::calculate( $lines, $order->discount_type, $order->discount_value, Settings::all() );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'subtotal'       => Money::normalize( $totals['subtotal'] ),
				'discount_total' => Money::normalize( $totals['discount'] ),
				'service_total'  => Money::normalize( $totals['service'] ),
				'tax_total'      => Money::normalize( $totals['tax'] ),
				'total'          => Money::normalize( $totals['total'] ),
				'updated_at'     => Clock::mysql(),
			),
			array( 'id' => (int) $order_id )
		);
	}

	/**
	 * Short shape for floor cards and order lists.
	 *
	 * @param object $order Order row.
	 * @return array
	 */
	public static function summary( $order ) {
		$counts = array(
			'new'   => 0,
			'ready' => 0,
			'items' => 0,
		);
		foreach ( self::items( $order->id ) as $item ) {
			if ( 'void' === $item->status ) {
				continue;
			}
			$counts['items'] += (int) $item->quantity;
			if ( 'new' === $item->status ) {
				$counts['new'] += (int) $item->quantity;
			} elseif ( 'ready' === $item->status ) {
				$counts['ready'] += (int) $item->quantity;
			}
		}
		return array(
			'id'            => (int) $order->id,
			'number'        => (int) $order->order_number,
			'type'          => $order->type,
			'status'        => $order->status,
			'table_id'      => (int) $order->table_id,
			'guests'        => (int) $order->guests,
			'customer_name' => $order->customer_name,
			'total'         => Money::normalize( $order->total ),
			'opened_at'     => Clock::to_timestamp( $order->created_at ),
			'item_count'    => $counts['items'],
			'unsent_count'  => $counts['new'],
			'ready_count'   => $counts['ready'],
		);
	}

	/**
	 * Orders list for wp-admin. Merged orders are left out (their lines live on in the
	 * order they joined).
	 *
	 * Args: from / to (local Y-m-d business dates, inclusive; '' = no limit; `date` sets
	 * both), type (dine_in|takeaway, '' = all), search (order number, customer name/phone,
	 * table name or item name), status (open|billed|paid|cancelled, '' = all),
	 * page (1-based), per_page, orderby (opened|number|items|total, default opened)
	 * and order (asc|desc, default desc).
	 *
	 * @param array $args Filters, see above.
	 * @return array{rows: object[], total: int, counts: array<string,int>, sums: array<string,float>}
	 *         Counts and sums per status ignore the status filter (for the tabs and cards).
	 */
	public static function find( array $args ) {
		global $wpdb;
		$args = array_merge(
			array(
				'date'     => '',
				'from'     => '',
				'to'       => '',
				'type'     => '',
				'search'   => '',
				'status'   => '',
				'page'     => 1,
				'per_page' => 50,
				'orderby'  => 'opened',
				'order'    => 'desc',
			),
			$args
		);
		// Sort columns are aliases from the row query below (fixed list, never user text).
		$sorts = array(
			'opened' => array( 'sort_day', 'sort_id' ),
			'number' => array( 'sort_day', 'sort_number' ),
			'items'  => array( 'item_count', 'item_count' ),
			'total'  => array( 'sort_total', 'sort_total' ),
		);
		$sort  = isset( $sorts[ $args['orderby'] ] ) ? $sorts[ $args['orderby'] ] : $sorts['opened'];
		if ( '' !== $args['date'] ) {
			$args['from'] = $args['date'];
			$args['to']   = $args['date'];
		}
		$type   = in_array( $args['type'], self::TYPES, true ) ? $args['type'] : '';
		$search = trim( (string) $args['search'] );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$number = ltrim( $search, '#' );
		$number = ctype_digit( $number ) ? (int) $number : -1;

		// No limit = the widest DATE range MySQL has ('' is not a valid DATE in strict mode).
		$from = '' !== (string) $args['from'] ? (string) $args['from'] : '1000-01-01';
		$to   = '' !== (string) $args['to'] ? (string) $args['to'] : '9999-12-31';
		$o    = Schema::table( 'orders' );
		$t    = Schema::table( 'tables' );
		$c    = Schema::table( 'customers' );
		$i    = Schema::table( 'order_items' );
		$ot   = Schema::table( 'order_tables' );
		$loc  = Schema::DEFAULT_LOCATION;

		// Every filter is always in the query; an empty value ('' = …) switches it off.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts = array_fill_keys( array( 'open', 'billed', 'paid', 'cancelled' ), 0 );
		$sums   = array_fill_keys( array_keys( $counts ), 0.0 );
		$groups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.status, COUNT(*) AS n, COALESCE(SUM(o.total),0) AS amount
				FROM %i o LEFT JOIN %i t ON t.id = o.table_id LEFT JOIN %i c ON c.id = o.customer_id
				WHERE o.location_id = %d AND o.status <> 'merged'
				AND o.business_date BETWEEN %s AND %s AND ( %s = '' OR o.type = %s )
				AND ( %s = '' OR o.customer_name LIKE %s OR t.name LIKE %s OR c.name LIKE %s OR c.phone LIKE %s
					OR EXISTS ( SELECT 1 FROM %i si WHERE si.order_id = o.id AND si.name LIKE %s ) OR o.order_number = %d )
				GROUP BY o.status",
				$o,
				$t,
				$c,
				$loc,
				$from,
				$to,
				$type,
				$type,
				$search,
				$like,
				$like,
				$like,
				$like,
				$i,
				$like,
				$number
			)
		);
		foreach ( $groups as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->n;
				$sums[ $row->status ]   = (float) $row->amount;
			}
		}

		$status   = in_array( $args['status'], array_keys( $counts ), true ) ? $args['status'] : '';
		$total    = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				FROM %i o LEFT JOIN %i t ON t.id = o.table_id LEFT JOIN %i c ON c.id = o.customer_id
				WHERE o.location_id = %d AND o.status <> 'merged'
				AND o.business_date BETWEEN %s AND %s AND ( %s = '' OR o.type = %s )
				AND ( %s = '' OR o.customer_name LIKE %s OR t.name LIKE %s OR c.name LIKE %s OR c.phone LIKE %s
					OR EXISTS ( SELECT 1 FROM %i si WHERE si.order_id = o.id AND si.name LIKE %s ) OR o.order_number = %d )
				AND ( %s = '' OR o.status = %s )",
				$o,
				$t,
				$c,
				$loc,
				$from,
				$to,
				$type,
				$type,
				$search,
				$like,
				$like,
				$like,
				$like,
				$i,
				$like,
				$number,
				$status,
				$status
			)
		);
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;
		if ( 'asc' === strtolower( (string) $args['order'] ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*, o.business_date AS sort_day, o.id AS sort_id, o.order_number AS sort_number, o.total AS sort_total,
					CONCAT_WS(' + ', t.name, (SELECT GROUP_CONCAT(jt.name ORDER BY jt.name SEPARATOR ' + ') FROM %i j JOIN %i jt ON jt.id = j.table_id WHERE j.order_id = o.id)) AS table_name,
					(SELECT COALESCE(SUM(i.quantity),0) FROM %i i WHERE i.order_id = o.id AND i.status <> 'void') AS item_count
					FROM %i o LEFT JOIN %i t ON t.id = o.table_id LEFT JOIN %i c ON c.id = o.customer_id
					WHERE o.location_id = %d AND o.status <> 'merged'
					AND o.business_date BETWEEN %s AND %s AND ( %s = '' OR o.type = %s )
					AND ( %s = '' OR o.customer_name LIKE %s OR t.name LIKE %s OR c.name LIKE %s OR c.phone LIKE %s
						OR EXISTS ( SELECT 1 FROM %i si WHERE si.order_id = o.id AND si.name LIKE %s ) OR o.order_number = %d )
					AND ( %s = '' OR o.status = %s )
					ORDER BY %i ASC, %i ASC, o.id DESC LIMIT %d OFFSET %d",
					$ot,
					$t,
					$i,
					$o,
					$t,
					$c,
					$loc,
					$from,
					$to,
					$type,
					$type,
					$search,
					$like,
					$like,
					$like,
					$like,
					$i,
					$like,
					$number,
					$status,
					$status,
					$sort[0],
					$sort[1],
					$per_page,
					$offset
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*, o.business_date AS sort_day, o.id AS sort_id, o.order_number AS sort_number, o.total AS sort_total,
					CONCAT_WS(' + ', t.name, (SELECT GROUP_CONCAT(jt.name ORDER BY jt.name SEPARATOR ' + ') FROM %i j JOIN %i jt ON jt.id = j.table_id WHERE j.order_id = o.id)) AS table_name,
					(SELECT COALESCE(SUM(i.quantity),0) FROM %i i WHERE i.order_id = o.id AND i.status <> 'void') AS item_count
					FROM %i o LEFT JOIN %i t ON t.id = o.table_id LEFT JOIN %i c ON c.id = o.customer_id
					WHERE o.location_id = %d AND o.status <> 'merged'
					AND o.business_date BETWEEN %s AND %s AND ( %s = '' OR o.type = %s )
					AND ( %s = '' OR o.customer_name LIKE %s OR t.name LIKE %s OR c.name LIKE %s OR c.phone LIKE %s
						OR EXISTS ( SELECT 1 FROM %i si WHERE si.order_id = o.id AND si.name LIKE %s ) OR o.order_number = %d )
					AND ( %s = '' OR o.status = %s )
					ORDER BY %i DESC, %i DESC LIMIT %d OFFSET %d",
					$ot,
					$t,
					$i,
					$o,
					$t,
					$c,
					$loc,
					$from,
					$to,
					$type,
					$type,
					$search,
					$like,
					$like,
					$like,
					$like,
					$i,
					$like,
					$number,
					$status,
					$status,
					$sort[0],
					$sort[1],
					$per_page,
					$offset
				)
			);
		}//end if
		// phpcs:enable

		return array(
			'rows'   => $rows,
			'total'  => $total,
			'counts' => $counts,
			'sums'   => $sums,
		);
	}

	/**
	 * Extra facts for a page of order rows (two queries for all of them): item names,
	 * kitchen progress and payment methods.
	 *
	 * Kitchen: '' (no items) | not_sent | in_kitchen | cooking | ready | served.
	 *
	 * @param int[] $ids Order ids.
	 * @return array<int,array{items: array[], kitchen: string, methods: string[]}>
	 */
	public static function list_extras( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'items'   => array(),
				'kitchen' => '',
				'methods' => array(),
			);
		}
		if ( ! $ids ) {
			return $out;
		}
		$i = Schema::table( 'order_items' );
		$p = Schema::table( 'payments' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lines = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT order_id, name, quantity, status FROM %i WHERE order_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND status <> %s ORDER BY id',
				array_merge( array( $i ), $ids, array( 'void' ) )
			)
		);
		$pays  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT order_id, method FROM %i WHERE order_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id',
				array_merge( array( $p ), $ids )
			)
		);
		// phpcs:enable
		$statuses = array();
		foreach ( $lines as $l ) {
			$out[ (int) $l->order_id ]['items'][] = array(
				'name'     => $l->name,
				'quantity' => (int) $l->quantity,
			);
			$statuses[ (int) $l->order_id ][]     = $l->status;
		}
		foreach ( $statuses as $id => $list ) {
			$all = function ( array $ok ) use ( $list ) {
				return ! array_diff( $list, $ok );
			};
			if ( $all( array( 'new' ) ) ) {
				$state = 'not_sent';
			} elseif ( $all( array( 'served' ) ) ) {
				$state = 'served';
			} elseif ( $all( array( 'ready', 'served' ) ) ) {
				$state = 'ready';
			} elseif ( in_array( 'cooking', $list, true ) ) {
				$state = 'cooking';
			} else {
				$state = 'in_kitchen';
			}
			$out[ $id ]['kitchen'] = $state;
		}
		foreach ( $pays as $pay ) {
			$out[ (int) $pay->order_id ]['methods'][] = $pay->method;
		}
		return $out;
	}

	/**
	 * Full shape for the order screen and receipts.
	 *
	 * @param int $order_id Order id.
	 * @return array|null
	 */
	public static function to_array( $order_id ) {
		$order = self::get( $order_id );
		if ( ! $order ) {
			return null;
		}
		$data = self::summary( $order );

		$staff = get_userdata( (int) $order->opened_by );

		return array_merge(
			$data,
			array(
				'table_name'     => self::table_label( $order ),
				'note'           => $order->note,
				'discount_type'  => $order->discount_type,
				'discount_value' => Money::normalize( $order->discount_value ),
				'subtotal'       => Money::normalize( $order->subtotal ),
				'discount_total' => Money::normalize( $order->discount_total ),
				'service_total'  => Money::normalize( $order->service_total ),
				'tax_total'      => Money::normalize( $order->tax_total ),
				'paid_total'     => Money::normalize( $order->paid_total ),
				'change_total'   => Money::normalize( $order->change_total ),
				'due'            => Money::normalize( max( 0, (float) $order->total - (float) $order->paid_total ) ),
				'opened_by'      => $staff ? $staff->display_name : '',
				'billed_at'      => Clock::to_timestamp( $order->billed_at ),
				'closed_at'      => Clock::to_timestamp( $order->closed_at ),
				'merged_into'    => (int) $order->merged_into,
				'customer'       => ( (int) $order->customer_id && \Seatora\Customers\Customers::get( $order->customer_id ) )
					? \Seatora\Customers\Customers::to_array( \Seatora\Customers\Customers::get( $order->customer_id ) )
					: null,
				'items'          => array_map( array( __CLASS__, 'item_to_array' ), self::items( $order_id ) ),
				'payments'       => array_map(
					function ( $p ) {
						return array(
							'id'         => (int) $p->id,
							'method'     => $p->method,
							'amount'     => Money::normalize( $p->amount ),
							'tendered'   => Money::normalize( $p->tendered ),
							'change'     => Money::normalize( $p->change_amount ),
							'created_at' => Clock::to_timestamp( $p->created_at ),
						);
					},
					self::payments( $order_id )
				),
			)
		);
	}

	/**
	 * Line shape.
	 *
	 * @param object $item Line row.
	 * @return array
	 */
	public static function item_to_array( $item ) {
		$addons = json_decode( (string) $item->addons, true );
		return array(
			'id'             => (int) $item->id,
			'menu_item_id'   => (int) $item->menu_item_id,
			'name'           => $item->name,
			'variation_name' => $item->variation_name,
			'addons'         => is_array( $addons ) ? $addons : array(),
			'unit_price'     => Money::normalize( $item->unit_price ),
			'quantity'       => (int) $item->quantity,
			'line_total'     => Money::normalize( $item->line_total ),
			'note'           => $item->note,
			'status'         => $item->status,
			'round'          => (int) $item->round,
			'sent_at'        => Clock::to_timestamp( $item->sent_at ),
			'void_reason'    => $item->void_reason,
			'source'         => isset( $item->source ) ? $item->source : 'pos',
		);
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/**
	 * Order that can still be changed (open or billed).
	 *
	 * @param int $order_id Order id.
	 * @return object|\WP_Error
	 */
	private static function editable( $order_id ) {
		$order = self::get( $order_id );
		if ( ! $order ) {
			return self::error( 'seatora_order_not_found', __( 'Order not found.', 'seatora' ), 404 );
		}
		if ( ! in_array( $order->status, self::OPEN_STATUSES, true ) ) {
			return self::error( 'seatora_order_closed', __( 'This order is already closed.', 'seatora' ), 409 );
		}
		return $order;
	}

	/**
	 * Order whose food can still move through the kitchen (open, billed or paid).
	 *
	 * @param int $order_id Order id.
	 * @return object|\WP_Error
	 */
	private static function in_progress( $order_id ) {
		$order = self::get( $order_id );
		if ( ! $order ) {
			return self::error( 'seatora_order_not_found', __( 'Order not found.', 'seatora' ), 404 );
		}
		if ( ! in_array( $order->status, array( 'open', 'billed', 'paid' ), true ) ) {
			return self::error( 'seatora_order_closed', __( 'This order is already closed.', 'seatora' ), 409 );
		}
		return $order;
	}

	/**
	 * Billing/payment needs at least one item and nothing unsent.
	 *
	 * @param int $order_id Order id.
	 * @return true|\WP_Error
	 */
	private static function check_ready_to_pay( $order_id ) {
		$live = 0;
		foreach ( self::items( $order_id ) as $item ) {
			if ( 'new' === $item->status ) {
				return self::error( 'seatora_unsent_items', __( 'Send or remove the new items before billing.', 'seatora' ), 409 );
			}
			if ( 'void' !== $item->status ) {
				++$live;
			}
		}
		if ( ! $live ) {
			return self::error( 'seatora_order_empty', __( 'The order has no items. Cancel it instead.', 'seatora' ), 409 );
		}
		return true;
	}

	/**
	 * A billed order goes back to open when it changes.
	 *
	 * @param object $order Order row.
	 */
	private static function reopen_if_billed( $order ) {
		global $wpdb;
		if ( 'billed' === $order->status ) {
			$wpdb->update( Schema::table( 'orders' ), array( 'status' => 'open' ), array( 'id' => (int) $order->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}

	/**
	 * Update updated_at.
	 *
	 * @param int $order_id Order id.
	 */
	private static function touch( $order_id ) {
		global $wpdb;
		$wpdb->update( Schema::table( 'orders' ), array( 'updated_at' => Clock::mysql() ), array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Validate a required reason.
	 *
	 * @param string $reason Reason.
	 * @return string|\WP_Error
	 */
	private static function reason( $reason ) {
		$reason = mb_substr( trim( sanitize_text_field( (string) $reason ) ), 0, 255 );
		if ( '' === $reason ) {
			return self::error( 'seatora_reason_required', __( 'Enter a reason.', 'seatora' ) );
		}
		return $reason;
	}

	/**
	 * Error with HTTP status.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	private static function error( $code, $message, $status = 400 ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
