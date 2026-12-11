<?php
/**
 * POS actions: every form of the POS posts to admin-post.php?action=seatora_pos with a `do` field.
 *
 * Each do_<name>() takes the posted fields and returns true (go to the form's `next` or back
 * to the screen), a URL (go there) or a WP_Error (back to the screen with the message). The
 * rules themselves live in the services (Orders, Reservations); this class only reads the form,
 * checks who may do it and writes the audit log.
 *
 * @package Seatora
 */

namespace Seatora\Pos;

use Seatora\Audit_Log;
use Seatora\Auth\Approval;
use Seatora\Orders\Line_Builder;
use Seatora\Orders\Orders;
use Seatora\Reservations\Reservations;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Form handlers.
 */
final class Actions {

	/**
	 * The fields POS forms post (only these are read from $_POST; back/next are read as URLs).
	 */
	const FIELDS = array(
		'do',
		'id',
		'order_id',
		'source_order_id',
		'item_id',
		'menu_item_id',
		'variation_id',
		'option_ids',
		'quantity',
		'table_id',
		'table_ids',
		'type',
		'guests',
		'party',
		'date',
		'time',
		'first_name',
		'last_name',
		'customer_name',
		'phone',
		'email',
		'note',
		'method',
		'amount',
		'reference',
		'reason',
		'value',
		'remove',
	);

	/**
	 * Entry point (admin-post.php).
	 */
	public static function handle() {
		if ( ! current_user_can( Roles::USE_POS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		check_admin_referer( Pos::NONCE );
		// Return URLs are sanitized as URLs, every other field as plain text (POS forms have no multi-line fields).
		$back_url = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		$next_url = isset( $_POST['next'] ) ? esc_url_raw( wp_unslash( $_POST['next'] ) ) : '';
		$in       = array();
		foreach ( self::FIELDS as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$in[ $key ] = map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' );
			}
		}
		$do = isset( $in['do'] ) ? sanitize_key( $in['do'] ) : '';
		if ( ! method_exists( __CLASS__, 'do_' . $do ) ) {
			wp_die( esc_html__( 'Unknown action.', 'seatora' ), 400 );
		}
		$back   = Pos::safe_url( $back_url );
		$back   = '' !== $back ? remove_query_arg( 'seatora_error', $back ) : Pos::url();
		$result = call_user_func( array( __CLASS__, 'do_' . $do ), $in );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'seatora_error', rawurlencode( $result->get_error_message() ), $back ) );
			exit;
		}
		if ( is_string( $result ) ) {
			wp_safe_redirect( $result );
			exit;
		}
		$next = Pos::safe_url( $next_url );
		wp_safe_redirect( '' !== $next ? $next : $back );
		exit;
	}

	// Helpers.

	/**
	 * A whole number field.
	 *
	 * @param array  $in  Form.
	 * @param string $key Field.
	 * @return int
	 */
	private static function int( array $in, $key ) {
		return isset( $in[ $key ] ) ? absint( $in[ $key ] ) : 0;
	}

	/**
	 * A text field.
	 *
	 * @param array  $in  Form.
	 * @param string $key Field.
	 * @return string
	 */
	private static function str( array $in, $key ) {
		return isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
	}

	/**
	 * A list of ids (checkboxes).
	 *
	 * @param array  $in  Form.
	 * @param string $key Field.
	 * @return int[]
	 */
	private static function ids( array $in, $key ) {
		return isset( $in[ $key ] ) ? array_values( array_filter( array_map( 'absint', (array) $in[ $key ] ) ) ) : array();
	}

	/**
	 * The manager doing an approval-only action, or an error.
	 *
	 * @return int|\WP_Error
	 */
	private static function manager() {
		return Approval::approver( get_current_user_id() );
	}

	/**
	 * Write an audit entry.
	 *
	 * @param string $action      Action.
	 * @param string $object_type order | reservation.
	 * @param int    $id          Object id.
	 * @param array  $details     Details.
	 */
	private static function audit( $action, $object_type, $id, array $details = array() ) {
		Audit_Log::add(
			$action,
			array(
				'user_id'     => get_current_user_id(),
				'object_type' => $object_type,
				'object_id'   => $id,
				'details'     => $details,
			)
		);
	}

	/**
	 * Turn a service result into "back to the order" or its error.
	 *
	 * @param mixed $result Service result.
	 * @param int   $order  Order id.
	 * @return string|\WP_Error
	 */
	private static function to_order( $result, $order ) {
		return is_wp_error( $result ) ? $result : Pos::order_url( $order );
	}

	// Orders.

	/**
	 * Start a takeaway order.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_new_takeaway( array $in ) {
		$id = Orders::create(
			array(
				'type'          => 'takeaway',
				'customer_name' => self::str( $in, 'customer_name' ),
				'user_id'       => get_current_user_id(),
			)
		);
		return is_wp_error( $id ) ? $id : Pos::order_url( $id );
	}

	/**
	 * Seat guests at a free table (opens the order). A table that already has one opens it.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_seat_table( array $in ) {
		$id = Orders::create(
			array(
				'type'     => 'dine_in',
				'table_id' => self::int( $in, 'table_id' ),
				'guests'   => self::int( $in, 'guests' ),
				'user_id'  => get_current_user_id(),
			)
		);
		if ( is_wp_error( $id ) ) {
			$data = $id->get_error_data();
			if ( 'seatora_table_busy' === $id->get_error_code() && is_array( $data ) && ! empty( $data['order_id'] ) ) {
				return Pos::order_url( $data['order_id'] );
			}
			return $id;
		}
		return Pos::order_url( $id );
	}

	/**
	 * Add a menu item to an order.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_add_item( array $in ) {
		$order = self::int( $in, 'order_id' );
		$line  = Line_Builder::build(
			self::int( $in, 'menu_item_id' ),
			self::str( $in, 'variation_id' ),
			isset( $in['option_ids'] ) ? array_map( 'sanitize_text_field', (array) $in['option_ids'] ) : array(),
			isset( $in['quantity'] ) ? max( 1, self::int( $in, 'quantity' ) ) : 1,
			self::str( $in, 'note' )
		);
		if ( is_wp_error( $line ) ) {
			return $line;
		}
		return self::to_order( Orders::add_line( $order, $line, get_current_user_id() ), $order );
	}

	/**
	 * Change the quantity of an unsent line.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_set_quantity( array $in ) {
		$order = self::int( $in, 'order_id' );
		return self::to_order( Orders::update_line( $order, self::int( $in, 'item_id' ), self::int( $in, 'quantity' ), null ), $order );
	}

	/**
	 * Remove an unsent line.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_remove_item( array $in ) {
		$order = self::int( $in, 'order_id' );
		return self::to_order( Orders::remove_line( $order, self::int( $in, 'item_id' ) ), $order );
	}

	/**
	 * Mark a line served.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_served( array $in ) {
		$order = self::int( $in, 'order_id' );
		return self::to_order( Orders::set_item_status( $order, self::int( $in, 'item_id' ), 'served' ), $order );
	}

	/**
	 * Void a sent line (managers only).
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_void( array $in ) {
		$approver = self::manager();
		if ( is_wp_error( $approver ) ) {
			return $approver;
		}
		$order  = self::int( $in, 'order_id' );
		$item   = Orders::item( $order, self::int( $in, 'item_id' ) );
		$reason = self::str( $in, 'reason' );
		$result = Orders::void_line( $order, self::int( $in, 'item_id' ), $approver, $reason );
		if ( true === $result ) {
			self::audit(
				'item_void',
				'order',
				$order,
				array(
					'item'     => $item ? $item->name : '',
					'quantity' => $item ? (int) $item->quantity : 0,
					'amount'   => $item ? $item->line_total : 0,
					'reason'   => $reason,
					'approver' => $approver,
				)
			);
		}
		return self::to_order( $result, $order );
	}

	/**
	 * Send the new lines to the kitchen (and print the kitchen ticket when the setting is on).
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_send( array $in ) {
		$order  = self::int( $in, 'order_id' );
		$result = Orders::send( $order );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( Settings::get( 'print_kot_on_send' ) ) {
			return Pos::url(
				array(
					'view'  => 'receipt',
					'id'    => $order,
					'type'  => 'kitchen',
					'round' => (int) $result['round'],
				)
			);
		}
		return Pos::order_url( $order );
	}

	/**
	 * Print the bill (an open order becomes "billed").
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_bill( array $in ) {
		$order  = self::int( $in, 'order_id' );
		$result = Orders::bill( $order );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return Pos::url(
			array(
				'view' => 'receipt',
				'id'   => $order,
				'type' => 'bill',
			)
		);
	}

	/**
	 * Take a payment (split bills allowed). The next screen is "Paid" once nothing is due.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_pay( array $in ) {
		if ( ! current_user_can( Roles::TAKE_PAYMENT ) ) {
			return new \WP_Error( 'seatora_forbidden', __( 'You are not allowed to do this.', 'seatora' ) );
		}
		$order  = self::int( $in, 'order_id' );
		$result = Orders::add_payment(
			$order,
			array(
				'method'    => self::str( $in, 'method' ),
				'amount'    => self::str( $in, 'amount' ),
				'reference' => self::str( $in, 'reference' ),
				'user_id'   => get_current_user_id(),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$payment = null;
		foreach ( Orders::payments( $order ) as $p ) {
			if ( (int) $p->id === (int) $result['payment_id'] ) {
				$payment = $p;
			}
		}
		self::audit(
			'payment',
			'order',
			$order,
			array(
				'payment_id' => (int) $result['payment_id'],
				'method'     => $payment ? $payment->method : '',
				'amount'     => $payment ? $payment->amount : '',
				'tendered'   => $payment ? $payment->tendered : '',
				'change'     => $result['change'],
			)
		);
		if ( ! empty( $result['paid'] ) ) {
			return Pos::url(
				array(
					'view'   => 'paid',
					'id'     => $order,
					'change' => $result['change'],
				)
			);
		}
		return Pos::url(
			array(
				'view' => 'pay',
				'id'   => $order,
			)
		);
	}

	/**
	 * Order discount (managers only). An empty type removes it.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_discount( array $in ) {
		$approver = self::manager();
		if ( is_wp_error( $approver ) ) {
			return $approver;
		}
		$order  = self::int( $in, 'order_id' );
		$remove = ! empty( $in['remove'] );
		$type   = $remove ? '' : self::str( $in, 'type' );
		$value  = $remove ? 0 : (float) self::str( $in, 'value' );
		$result = Orders::set_discount( $order, $type, $value );
		if ( true === $result ) {
			self::audit(
				'order_discount',
				'order',
				$order,
				array(
					'type'     => $type,
					'value'    => $value,
					'approver' => $approver,
				)
			);
		}
		return self::to_order( $result, $order );
	}

	/**
	 * Cancel a whole order (managers only).
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_cancel( array $in ) {
		$approver = self::manager();
		if ( is_wp_error( $approver ) ) {
			return $approver;
		}
		$order  = self::int( $in, 'order_id' );
		$reason = self::str( $in, 'reason' );
		$result = Orders::cancel( $order, $approver, $reason );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::audit(
			'order_cancel',
			'order',
			$order,
			array(
				'reason'   => $reason,
				'approver' => $approver,
			)
		);
		return Pos::url();
	}

	/**
	 * Move an order to a free table.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_move( array $in ) {
		$order  = self::int( $in, 'order_id' );
		$table  = self::int( $in, 'table_id' );
		$result = Orders::move( $order, $table );
		if ( true === $result ) {
			self::audit( 'order_move', 'order', $order, array( 'table_id' => $table ) );
		}
		return self::to_order( $result, $order );
	}

	/**
	 * Merge another order into this one.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_merge( array $in ) {
		$order  = self::int( $in, 'order_id' );
		$source = self::int( $in, 'source_order_id' );
		$result = Orders::merge( $order, $source );
		if ( true === $result ) {
			self::audit( 'order_merge', 'order', $order, array( 'source_order_id' => $source ) );
		}
		return self::to_order( $result, $order );
	}

	/**
	 * Attach a customer (by phone) to the order.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_customer( array $in ) {
		$order  = self::int( $in, 'order_id' );
		$result = Orders::set_customer(
			$order,
			self::str( $in, 'phone' ),
			array(
				'first' => self::str( $in, 'first_name' ),
				'last'  => self::str( $in, 'last_name' ),
			)
		);
		return self::to_order( $result, $order );
	}

	// Bookings.

	/**
	 * Audit a booking action and return to the booking list.
	 *
	 * @param mixed  $result Service result.
	 * @param string $action Audit action.
	 * @param int    $id     Booking.
	 * @param mixed  $next   Where to go after success (a URL), or true for the form's own next/back.
	 * @return string|true|\WP_Error
	 */
	private static function booking_done( $result, $action, $id, $next = true ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::audit( $action, 'reservation', $id );
		return $next;
	}

	/**
	 * Add a phone / walk-in booking (confirmed at once).
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_create( array $in ) {
		$id = Reservations::create(
			array(
				'date'       => self::str( $in, 'date' ),
				'time'       => self::str( $in, 'time' ),
				'party_size' => self::int( $in, 'party' ),
				'first_name' => self::str( $in, 'first_name' ),
				'last_name'  => self::str( $in, 'last_name' ),
				'phone'      => self::str( $in, 'phone' ),
				'email'      => self::str( $in, 'email' ),
				'note'       => self::str( $in, 'note' ),
				'table_ids'  => self::ids( $in, 'table_ids' ),
			),
			get_current_user_id()
		);
		return self::booking_done(
			$id,
			'reservation_created',
			is_wp_error( $id ) ? 0 : $id,
			Pos::url(
				array(
					'view' => 'bookings',
					'date' => self::str( $in, 'date' ),
				)
			)
		);
	}

	/**
	 * Confirm a booking.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_confirm( array $in ) {
		$id = self::int( $in, 'id' );
		return self::booking_done( Reservations::confirm( $id, self::ids( $in, 'table_ids' ), get_current_user_id() ), 'reservation_confirmed', $id );
	}

	/**
	 * Change the tables of a booking.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_tables( array $in ) {
		$id = self::int( $in, 'id' );
		return self::booking_done(
			Reservations::assign_tables( $id, self::ids( $in, 'table_ids' ), get_current_user_id() ),
			'reservation_table',
			$id,
			Pos::url(
				array(
					'view' => 'booking',
					'id'   => $id,
				)
			)
		);
	}

	/**
	 * Cancel a booking.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_cancel( array $in ) {
		$id = self::int( $in, 'id' );
		return self::booking_done( Reservations::cancel( $id, get_current_user_id() ), 'reservation_cancelled', $id );
	}

	/**
	 * Mark a booking no-show.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_no_show( array $in ) {
		$id = self::int( $in, 'id' );
		return self::booking_done( Reservations::no_show( $id, get_current_user_id() ), 'reservation_no_show', $id );
	}

	/**
	 * Seat a booking: opens an order on its tables.
	 *
	 * @param array $in Form.
	 * @return string|\WP_Error
	 */
	public static function do_booking_seat( array $in ) {
		$id    = self::int( $in, 'id' );
		$order = Reservations::seat( $id, self::ids( $in, 'table_ids' ), get_current_user_id(), 0 );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		self::audit( 'reservation_seated', 'reservation', $id );
		return Pos::order_url( $order );
	}
}
