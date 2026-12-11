<?php
/**
 * Customers, keyed by phone number.
 *
 * Filled automatically from reservations and from the POS when staff add a
 * phone number to an order. Visits / spend are computed from paid orders.
 *
 * @package Seatora
 */

namespace Seatora\Customers;

use Seatora\Clock;
use Seatora\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Customer repository.
 */
final class Customers {

	/**
	 * Normalise a phone number to digits so "+880 1711-000000" and
	 * "01711000000" are the same customer. Bangladesh numbers (+880) become
	 * the local 0-prefixed form; filter `seatora_normalize_phone` for other rules.
	 *
	 * @param string $phone Raw phone.
	 * @return string Digits ('' if too short to be a phone number).
	 */
	public static function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D/', '', (string) $phone );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			// International 00 prefix.
		}
		if ( 0 === strpos( $digits, '880' ) && strlen( $digits ) >= 12 ) {
			$digits = '0' . substr( $digits, 3 );
		}
		$digits = (string) apply_filters( 'seatora_normalize_phone', $digits, $phone );
		return strlen( $digits ) >= 6 ? substr( $digits, 0, 30 ) : '';
	}

	/**
	 * Find or create a customer by phone; fill in a missing name/email.
	 *
	 * @param string       $phone Phone.
	 * @param string|array $name  Full name, or array( 'first' => …, 'last' => … ).
	 * @param string       $email Email.
	 * @return int Customer id (0 if the phone is not usable).
	 */
	public static function upsert( $phone, $name = '', $email = '' ) {
		global $wpdb;
		$phone = self::normalize_phone( $phone );
		if ( '' === $phone ) {
			return 0;
		}
		$names    = is_array( $name )
			? \Seatora\Names::from_input(
				array(
					'first_name' => isset( $name['first'] ) ? $name['first'] : '',
					'last_name'  => isset( $name['last'] ) ? $name['last'] : '',
				)
			)
			: \Seatora\Names::from_input( array( 'name' => (string) $name ) );
		$name     = $names['full'];
		$email    = sanitize_email( (string) $email );
		$email    = is_email( $email ) ? $email : '';
		$existing = self::find_by_phone( $phone );
		$now      = Clock::mysql();

		if ( $existing ) {
			$data = array();
			if ( '' !== $name && $name !== $existing->name ) {
				// Latest name wins (people correct spelling).
				$data['name']       = $name;
				$data['first_name'] = $names['first'];
				$data['last_name']  = $names['last'];
			}
			if ( '' !== $email && '' === $existing->email ) {
				$data['email'] = $email;
			}
			if ( $data ) {
				$data['updated_at'] = $now;
				$wpdb->update( Schema::table( 'customers' ), $data, array( 'id' => (int) $existing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
			return (int) $existing->id;
		}

		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::table( 'customers' ),
			array(
				'location_id' => Schema::DEFAULT_LOCATION,
				'phone'       => $phone,
				'name'        => $name,
				'first_name'  => $names['first'],
				'last_name'   => $names['last'],
				'email'       => $email,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( $ok ) {
			return (int) $wpdb->insert_id;
		}
		// Created at the same moment by another request (unique key): use that row.
		$existing = self::find_by_phone( $phone );
		return $existing ? (int) $existing->id : 0;
	}

	/**
	 * Customer by normalised phone.
	 *
	 * @param string $phone Phone (raw or normalised).
	 * @return object|null
	 */
	public static function find_by_phone( $phone ) {
		global $wpdb;
		$phone = self::normalize_phone( $phone );
		if ( '' === $phone ) {
			return null;
		}
		$t = Schema::table( 'customers' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE location_id = %d AND phone = %s', $t, Schema::DEFAULT_LOCATION, $phone ) );
		return $row ? $row : null;
	}

	/**
	 * One customer.
	 *
	 * @param int $id Customer id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t = Schema::table( 'customers' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) );
		return $row ? $row : null;
	}

	/**
	 * Update name / email / note.
	 *
	 * @param int   $id   Customer id.
	 * @param array $data name, email, note.
	 * @return true|\WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return new \WP_Error( 'seatora_customer_not_found', __( 'Customer not found.', 'seatora' ), array( 'status' => 404 ) );
		}
		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		if ( isset( $data['email'] ) && '' !== trim( (string) $data['email'] ) && ! is_email( $email ) ) {
			return new \WP_Error( 'seatora_customer_email', __( 'Enter a valid email address, or leave it empty.', 'seatora' ) );
		}
		$names = \Seatora\Names::from_input( $data );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'customers' ),
			array(
				'name'       => $names['full'],
				'first_name' => $names['first'],
				'last_name'  => $names['last'],
				'email'      => $email,
				'note'       => mb_substr( sanitize_textarea_field( isset( $data['note'] ) ? (string) $data['note'] : '' ), 0, 500 ),
				'updated_at' => Clock::mysql(),
			),
			array( 'id' => (int) $id )
		);
		return true;
	}

	/**
	 * Visit statistics from paid orders and bookings.
	 *
	 * @param int[] $ids Customer ids.
	 * @return array<int,array{visits:int,spent:float,last_visit:string,bookings:int}>
	 */
	public static function stats( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'visits'     => 0,
				'spent'      => 0.0,
				'last_visit' => '',
				'bookings'   => 0,
			);
		}
		if ( ! $ids ) {
			return $out;
		}
		$o = Schema::table( 'orders' );
		$r = Schema::table( 'reservations' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$visits = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT customer_id, COUNT(*) AS visits, SUM(total) AS spent, MAX(closed_at) AS last_visit FROM %i WHERE status = %s AND customer_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY customer_id',
				array_merge( array( $o, 'paid' ), $ids )
			)
		);
		foreach ( $visits as $row ) {
			$out[ (int) $row->customer_id ]['visits']     = (int) $row->visits;
			$out[ (int) $row->customer_id ]['spent']      = (float) $row->spent;
			$out[ (int) $row->customer_id ]['last_visit'] = (string) $row->last_visit;
		}
		$bookings = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT customer_id, COUNT(*) AS bookings FROM %i WHERE customer_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY customer_id',
				array_merge( array( $r ), $ids )
			)
		);
		foreach ( $bookings as $row ) {
			$out[ (int) $row->customer_id ]['bookings'] = (int) $row->bookings;
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Find customers by name, email or phone.
	 *
	 * @param string $search  Text.
	 * @param int    $page    1-based page.
	 * @param int    $per     Rows per page.
	 * @param string $orderby recent (default) | name | phone | visits | spent | last_visit.
	 * @param string $order   asc | desc.
	 * @return array{rows: object[], total: int}
	 */
	public static function search( $search = '', $page = 1, $per = 50, $orderby = 'recent', $order = 'desc' ) {
		global $wpdb;
		$t      = Schema::table( 'customers' );
		$o      = Schema::table( 'orders' );
		$search = trim( (string) $search );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$digits = self::normalize_phone( $search );
		$phone  = '%' . $wpdb->esc_like( '' !== $digits ? $digits : $search ) . '%';
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per );
		// Sort column: a fixed column or one of the computed columns below (never user text).
		$columns = array(
			'recent'     => 'updated_at',
			'name'       => 'name',
			'phone'      => 'phone',
			'visits'     => 'paid_visits',
			'spent'      => 'paid_spent',
			'last_visit' => 'paid_last_visit',
		);
		$column  = isset( $columns[ $orderby ] ) ? $columns[ $orderby ] : $columns['recent'];
		$per     = (int) $per;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE location_id = %d AND ( %s = '' OR name LIKE %s OR email LIKE %s OR phone LIKE %s )",
				$t,
				Schema::DEFAULT_LOCATION,
				$search,
				$like,
				$like,
				$phone
			)
		);
		if ( 'asc' === strtolower( (string) $order ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT c.*,
					(SELECT COUNT(*) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_visits,
					(SELECT COALESCE(SUM(po.total),0) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_spent,
					(SELECT MAX(po.closed_at) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_last_visit
					FROM %i c WHERE c.location_id = %d AND ( %s = '' OR c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s )
					ORDER BY %i ASC, c.id DESC LIMIT %d OFFSET %d",
					$o,
					$o,
					$o,
					$t,
					Schema::DEFAULT_LOCATION,
					$search,
					$like,
					$like,
					$phone,
					$column,
					$per,
					$offset
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT c.*,
					(SELECT COUNT(*) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_visits,
					(SELECT COALESCE(SUM(po.total),0) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_spent,
					(SELECT MAX(po.closed_at) FROM %i po WHERE po.status = 'paid' AND po.customer_id = c.id) AS paid_last_visit
					FROM %i c WHERE c.location_id = %d AND ( %s = '' OR c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s )
					ORDER BY %i DESC, c.id DESC LIMIT %d OFFSET %d",
					$o,
					$o,
					$o,
					$t,
					Schema::DEFAULT_LOCATION,
					$search,
					$like,
					$like,
					$phone,
					$column,
					$per,
					$offset
				)
			);
		}//end if
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Customer shape for the staff app.
	 *
	 * @param object $c Customer row.
	 * @return array
	 */
	public static function to_array( $c ) {
		$stats = self::stats( array( (int) $c->id ) )[ (int) $c->id ];
		return array(
			'id'         => (int) $c->id,
			'phone'      => $c->phone,
			'name'       => $c->name,
			'first_name' => isset( $c->first_name ) ? $c->first_name : '',
			'last_name'  => isset( $c->last_name ) ? $c->last_name : '',
			'email'      => $c->email,
			'note'       => $c->note,
			'visits'     => $stats['visits'],
			'spent'      => $stats['spent'],
			'last_visit' => Clock::to_timestamp( $stats['last_visit'] ),
			'bookings'   => $stats['bookings'],
		);
	}

	/**
	 * Remove a customer's personal data: delete the customer and anonymise
	 * their bookings and orders (sales totals are kept for the books).
	 *
	 * @param int $id Customer id.
	 * @return bool
	 */
	public static function erase( $id ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return false;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'reservations' ),
			array(
				'name'        => __( 'Deleted guest', 'seatora' ),
				'first_name'  => __( 'Deleted guest', 'seatora' ),
				'last_name'   => '',
				'phone'       => '',
				'email'       => '',
				'note'        => '',
				'customer_id' => 0,
			),
			array( 'customer_id' => (int) $id )
		);
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			Schema::table( 'orders' ),
			array(
				'customer_name' => '',
				'customer_id'   => 0,
			),
			array( 'customer_id' => (int) $id )
		);
		$wpdb->delete( Schema::table( 'customers' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return true;
	}
}
