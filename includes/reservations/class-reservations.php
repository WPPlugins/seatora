<?php
/**
 * Table reservations: slots, availability and lifecycle.
 *
 * Times are stored in the restaurant's local time (WordPress timezone) because
 * bookings are made and read in local time; created/updated stamps are UTC.
 *
 * Status: pending → confirmed → seated, or cancelled / no_show.
 *
 * Availability (v1): staff assign tables by hand, so a time is bookable online
 * while the overlapping pending/confirmed bookings are fewer than the active
 * tables that can seat the party. Staff bookings are only checked per table.
 *
 * @package Seatora
 */

namespace Seatora\Reservations;

use Seatora\Clock;
use Seatora\Floor\Floor;
use Seatora\Install\Schema;
use Seatora\Orders\Orders;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reservation repository and rules.
 */
final class Reservations {

	const STATUSES = array( 'pending', 'confirmed', 'seated', 'cancelled', 'no_show' );

	/** Statuses that hold a table. */
	const ACTIVE = array( 'pending', 'confirmed' );

	/** A table shows as reserved this many minutes before the booking. */
	const HOLD_BEFORE = 30;

	/** And stays reserved this many minutes after the booking time (late guests). */
	const HOLD_AFTER = 30;

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			'pending'   => __( 'Waiting for confirmation', 'seatora' ),
			'confirmed' => __( 'Confirmed', 'seatora' ),
			'seated'    => __( 'Seated', 'seatora' ),
			'cancelled' => __( 'Cancelled', 'seatora' ),
			'no_show'   => __( 'No-show', 'seatora' ),
		);
	}

	/**
	 * Local "now" as a DateTimeImmutable in the site timezone.
	 *
	 * @return \DateTimeImmutable
	 */
	public static function now() {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Parse a local Y-m-d (+ H:i) string.
	 *
	 * @param string $date Date.
	 * @param string $time Time.
	 * @return \DateTimeImmutable|null
	 */
	public static function local( $date, $time = '00:00' ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time ) ) {
			return null;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
		return ( $dt && $dt->format( 'Y-m-d H:i' ) === $date . ' ' . $time ) ? $dt : null;
	}

	/**
	 * Bookable start times for a date (ignores availability).
	 *
	 * @param string $date Local Y-m-d.
	 * @return string[] H:i times.
	 */
	public static function slot_times( $date ) {
		$day = self::local( $date );
		if ( ! $day ) {
			return array();
		}
		$s     = Settings::all();
		$key   = strtolower( $day->format( 'D' ) );
		$hours = isset( $s['opening_hours'][ $key ] ) ? $s['opening_hours'][ $key ] : null;
		if ( ! $hours || ! empty( $hours['closed'] ) ) {
			return array();
		}

		$open  = self::local( $date, $hours['open'] );
		$close = self::local( $date, $hours['close'] );
		if ( $close <= $open ) {
			$close = $close->modify( '+1 day' );
			// Open past midnight.
		}
		// Last booking leaves a full sitting before closing.
		$last     = $close->modify( '-' . (int) $s['reservation_duration'] . ' minutes' );
		$interval = max( 5, (int) $s['reservation_interval'] );

		$times = array();
		$t     = $open;
		while ( $t <= $last && $t->format( 'Y-m-d' ) === $date ) {
			$times[] = $t->format( 'H:i' );
			$t       = $t->modify( '+' . $interval . ' minutes' );
		}
		return $times;
	}

	/**
	 * Slots with availability for a party.
	 *
	 * @param string $date  Local Y-m-d.
	 * @param int    $party Party size.
	 * @return array[] time, available.
	 */
	public static function slots( $date, $party ) {
		$out = array();
		foreach ( self::slot_times( $date ) as $time ) {
			$check = self::check_bookable( $date, $time, $party );
			$out[] = array(
				'time'      => $time,
				'available' => true === $check,
			);
		}
		return $out;
	}

	/**
	 * Whether a new booking may be made for this date, time and party.
	 *
	 * @param string $date       Local Y-m-d.
	 * @param string $time       H:i.
	 * @param int    $party      Party size.
	 * @param bool   $staff      Staff bookings skip notice/advance limits.
	 * @param int    $exclude_id Booking to ignore (when editing).
	 * @return true|\WP_Error
	 */
	public static function check_bookable( $date, $time, $party, $staff = false, $exclude_id = 0 ) {
		$s     = Settings::all();
		$start = self::local( $date, $time );
		$party = (int) $party;

		if ( ! $start ) {
			return self::error( 'seatora_booking_time', __( 'Choose a valid date and time.', 'seatora' ) );
		}
		$max_party = $staff ? 100 : (int) $s['reservation_max_party'];
		if ( $party < 1 || $party > $max_party ) {
			return self::error(
				'seatora_booking_party',
				/* translators: %d: maximum party size. */
				sprintf( __( 'We take online bookings for up to %d people. For larger groups, please call us.', 'seatora' ), $max_party )
			);
		}
		if ( ! $staff ) {
			if ( ! $s['reservations_enabled'] ) {
				return self::error( 'seatora_booking_disabled', __( 'Online booking is not available right now. Please call us.', 'seatora' ), 403 );
			}
			if ( ! in_array( $time, self::slot_times( $date ), true ) ) {
				return self::error( 'seatora_booking_closed', __( 'We are closed at that time. Please pick another time.', 'seatora' ) );
			}
			$now = self::now();
			if ( $start < $now->modify( '+' . (int) $s['reservation_min_notice'] . ' minutes' ) ) {
				return self::error( 'seatora_booking_too_soon', __( 'That time is too soon to book online. Please pick a later time or call us.', 'seatora' ) );
			}
			if ( $start > $now->setTime( 23, 59 )->modify( '+' . (int) $s['reservation_days_ahead'] . ' days' ) ) {
				return self::error( 'seatora_booking_too_far', __( 'That date is too far ahead to book online.', 'seatora' ) );
			}
		}

		if ( $staff ) {
			return true;
			// Staff know the floor; chosen tables are checked in check_tables().
		}

		$fitting = 0;
		foreach ( Floor::tables() as $table ) {
			if ( (int) $table->seats >= $party ) {
				++$fitting;
			}
		}
		if ( ! $fitting ) {
			return self::error( 'seatora_booking_no_table', __( 'We have no table for that many people. Please call us.', 'seatora' ) );
		}
		// Every overlapping booking takes one table (conservative; staff can still add bookings by phone).
		$end     = $start->modify( '+' . (int) $s['reservation_duration'] . ' minutes' );
		$overlap = 0;
		foreach ( self::overlapping( $start, $end ) as $booking ) {
			if ( (int) $booking->id !== (int) $exclude_id ) {
				++$overlap;
			}
		}
		if ( $overlap >= $fitting ) {
			return self::error( 'seatora_booking_full', __( 'Sorry, we are fully booked at that time. Please try another time.', 'seatora' ), 409 );
		}
		return true;
	}

	/**
	 * Pending/confirmed bookings overlapping a time window.
	 *
	 * @param \DateTimeImmutable $start Start.
	 * @param \DateTimeImmutable $end   End.
	 * @return object[]
	 */
	private static function overlapping( $start, $end ) {
		global $wpdb;
		$t = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE location_id = %d AND status IN ('pending','confirmed') AND starts_at < %s AND ends_at > %s", $t, Schema::DEFAULT_LOCATION, $end->format( 'Y-m-d H:i:s' ), $start->format( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Create a booking.
	 *
	 * @param array $data  date, time, party_size, first_name + last_name (or name), phone, email, note, table_ids / table_id (staff), source.
	 * @param int   $user  Staff user id (0 = online guest).
	 * @return int|\WP_Error Booking id.
	 */
	public static function create( array $data, $user = 0 ) {
		global $wpdb;
		$staff = $user > 0;
		$names = \Seatora\Names::from_input( $data );
		$name  = $names['full'];
		$phone = mb_substr( trim( preg_replace( '/[^0-9+\-\s()]/', '', isset( $data['phone'] ) ? (string) $data['phone'] : '' ) ), 0, 30 );
		$typed = isset( $data['email'] ) ? trim( (string) $data['email'] ) : '';
		$email = sanitize_email( $typed );
		$party = isset( $data['party_size'] ) ? (int) $data['party_size'] : 0;
		$date  = isset( $data['date'] ) ? (string) $data['date'] : '';
		$time  = isset( $data['time'] ) ? (string) $data['time'] : '';

		if ( '' === $names['first'] ) {
			return self::error( 'seatora_booking_name', __( 'Enter the first name.', 'seatora' ) );
		}
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			return self::error( 'seatora_booking_phone', __( 'Enter a phone number so we can reach you.', 'seatora' ) );
		}
		// Validate what was typed: sanitize_email() turns "nope" into "", which would drop it silently.
		if ( '' !== $typed && ! is_email( $email ) ) {
			return self::error( 'seatora_booking_email', __( 'Enter a valid email address, or leave it empty.', 'seatora' ) );
		}
		$check = self::check_bookable( $date, $time, $party, $staff );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$start     = self::local( $date, $time );
		$end       = $start->modify( '+' . (int) Settings::get( 'reservation_duration' ) . ' minutes' );
		$status    = ( $staff || Settings::get( 'reservation_auto_confirm' ) ) ? 'confirmed' : 'pending';
		$table_ids = $staff ? self::table_ids_from( $data ) : array();
		$ok        = self::check_tables( $table_ids, $start, $end, 0 );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$table_id = $table_ids ? $table_ids[0] : 0;

		$now = Clock::mysql();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::table( 'reservations' ),
			array(
				'location_id'  => Schema::DEFAULT_LOCATION,
				'starts_at'    => $start->format( 'Y-m-d H:i:s' ),
				'ends_at'      => $end->format( 'Y-m-d H:i:s' ),
				'party_size'   => $party,
				'name'         => $name,
				'first_name'   => $names['first'],
				'last_name'    => $names['last'],
				'phone'        => $phone,
				'email'        => $email,
				'note'         => mb_substr( sanitize_textarea_field( isset( $data['note'] ) ? (string) $data['note'] : '' ), 0, 500 ),
				'status'       => $status,
				'table_id'     => $table_id,
				'customer_id'  => \Seatora\Customers\Customers::upsert(
					$phone,
					array(
						'first' => $names['first'],
						'last'  => $names['last'],
					),
					$email
				),
				'source'       => $staff ? 'staff' : 'online',
				'manage_token' => bin2hex( random_bytes( 16 ) ),
				'created_by'   => (int) $user,
				'updated_by'   => (int) $user,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return self::error( 'seatora_db', __( 'Could not save the booking. Please try again.', 'seatora' ), 500 );
		}
		self::set_tables( $id, $table_ids );
		do_action( 'seatora_reservation_created', $id );
		return $id;
	}

	/**
	 * Table ids from input: table_ids (array or "1,2") or the old single table_id. Unique, in order.
	 *
	 * @param array $data Input.
	 * @return int[]
	 */
	public static function table_ids_from( array $data ) {
		$raw = isset( $data['table_ids'] ) ? $data['table_ids'] : ( isset( $data['table_id'] ) ? $data['table_id'] : array() );
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw ) ) ) );
		return $ids;
	}

	/**
	 * Tables can take a booking: each active and not held by another booking at that time.
	 * Seats are NOT checked: a party may be bigger than the tables (staff add chairs); the screens warn.
	 *
	 * @param int[]              $table_ids  Tables.
	 * @param \DateTimeImmutable $start      Start.
	 * @param \DateTimeImmutable $end        End.
	 * @param int                $exclude_id Booking being changed.
	 * @return true|\WP_Error
	 */
	private static function check_tables( array $table_ids, $start, $end, $exclude_id ) {
		if ( ! $table_ids ) {
			return true;
		}
		$others = array();
		foreach ( self::overlapping( $start, $end ) as $other ) {
			if ( (int) $other->id !== (int) $exclude_id ) {
				$others[ (int) $other->id ] = $other;
			}
		}
		$held  = self::tables_map( array_keys( $others ) );
		$areas = array();
		foreach ( $table_ids as $table_id ) {
			$table = Floor::get_table( $table_id );
			if ( ! $table || ! (int) $table->active ) {
				return self::error( 'seatora_table_not_found', __( 'Table not found.', 'seatora' ), 404 );
			}
			// Joined tables must stand together: one floor / area per booking.
			$areas[ (int) $table->area_id ] = true;
			if ( count( $areas ) > 1 ) {
				return self::error( 'seatora_booking_tables_area', __( 'Tables for one booking must be on the same floor.', 'seatora' ), 400 );
			}
			foreach ( $held as $booking_id => $ids ) {
				if ( in_array( (int) $table_id, $ids, true ) ) {
					$other = $others[ $booking_id ];
					/* translators: 1: table, 2: guest name, 3: time. */
					return self::error( 'seatora_booking_table_taken', sprintf( __( 'Table %1$s is already booked for %2$s at %3$s.', 'seatora' ), $table->name, $other->name, substr( $other->starts_at, 11, 5 ) ), 409 );
				}
			}
		}
		return true;
	}

	/**
	 * Tables of several bookings: booking id => table ids (main table first).
	 *
	 * @param int[] $booking_ids Booking ids.
	 * @return array<int,int[]>
	 */
	public static function tables_map( array $booking_ids ) {
		global $wpdb;
		$booking_ids = array_values( array_unique( array_filter( array_map( 'intval', $booking_ids ) ) ) );
		$out         = array_fill_keys( $booking_ids, array() );
		if ( ! $booking_ids ) {
			return $out;
		}
		$l = Schema::table( 'reservation_tables' );
		$r = Schema::table( 'reservations' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$main  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, table_id FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $booking_ids ), '%d' ) ) . ')',
				array_merge( array( $r ), $booking_ids )
			),
			OBJECT_K
		);
		$links = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT reservation_id, table_id FROM %i WHERE reservation_id IN (' . implode( ',', array_fill( 0, count( $booking_ids ), '%d' ) ) . ')',
				array_merge( array( $l ), $booking_ids )
			)
		);
		foreach ( $links as $row ) {
			$out[ (int) $row->reservation_id ][] = (int) $row->table_id;
		}
		// phpcs:enable
		foreach ( $out as $id => $ids ) {
			$first = isset( $main[ $id ] ) ? (int) $main[ $id ]->table_id : 0;
			if ( $first && ! in_array( $first, $ids, true ) ) {
				// Booking from before DB 10.
				$ids[] = $first;
			}
			// Main table first, then the rest in table order.
			usort(
				$ids,
				function ( $x, $y ) use ( $first ) {
					$main = ( $y === $first ) <=> ( $x === $first );
					return 0 !== $main ? $main : $x <=> $y;
				}
			);
			$out[ $id ] = $ids;
		}
		return $out;
	}

	/**
	 * Tables of one booking (main first).
	 *
	 * @param int $booking_id Booking id.
	 * @return int[]
	 */
	public static function table_ids( $booking_id ) {
		$map = self::tables_map( array( $booking_id ) );
		return isset( $map[ (int) $booking_id ] ) ? $map[ (int) $booking_id ] : array();
	}

	/**
	 * Replace a booking's tables; the first one becomes reservations.table_id.
	 *
	 * @param int   $booking_id Booking id.
	 * @param int[] $table_ids  Tables.
	 */
	private static function set_tables( $booking_id, array $table_ids ) {
		global $wpdb;
		$l = Schema::table( 'reservation_tables' );
		$wpdb->delete( $l, array( 'reservation_id' => (int) $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $table_ids as $table_id ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$l,
				array(
					'reservation_id' => (int) $booking_id,
					'table_id'       => (int) $table_id,
				)
			);
		}
		$wpdb->update( Schema::table( 'reservations' ), array( 'table_id' => $table_ids ? (int) $table_ids[0] : 0 ), array( 'id' => (int) $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Tables of a booking as objects + their seat total.
	 *
	 * @param int[] $table_ids Table ids.
	 * @return array{tables: object[], seats: int, names: string}
	 */
	public static function tables_info( array $table_ids ) {
		$tables = array();
		$seats  = 0;
		foreach ( $table_ids as $id ) {
			$table = Floor::get_table( $id );
			if ( $table ) {
				$tables[] = $table;
				$seats   += (int) $table->seats;
			}
		}
		return array(
			'tables' => $tables,
			'seats'  => $seats,
			'names'  => implode( ' + ', wp_list_pluck( $tables, 'name' ) ),
		);
	}

	/**
	 * Tables held by other active bookings overlapping a time: table id => booking row.
	 *
	 * @param \DateTimeImmutable $start      Start.
	 * @param \DateTimeImmutable $end        End.
	 * @param int                $exclude_id Booking to leave out.
	 * @return array<int,object>
	 */
	public static function busy_tables( $start, $end, $exclude_id = 0 ) {
		$others = array();
		foreach ( self::overlapping( $start, $end ) as $other ) {
			if ( (int) $other->id !== (int) $exclude_id ) {
				$others[ (int) $other->id ] = $other;
			}
		}
		$out = array();
		foreach ( self::tables_map( array_keys( $others ) ) as $booking_id => $ids ) {
			foreach ( $ids as $table_id ) {
				$out[ $table_id ] = $others[ $booking_id ];
			}
		}
		return $out;
	}

	/**
	 * One booking.
	 *
	 * @param int $id Booking id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) );
	}

	/**
	 * Booking by its guest management token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return null;
		}
		$t = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE manage_token = %s', $t, $token ) );
	}

	/**
	 * Bookings from one local day to another (inclusive), by start time.
	 *
	 * @param string $from Local Y-m-d.
	 * @param string $to   Local Y-m-d.
	 * @return object[]
	 */
	public static function between( $from, $to ) {
		global $wpdb;
		$start = self::local( $from );
		$end   = self::local( $to );
		if ( ! $start || ! $end ) {
			return array();
		}
		if ( $start > $end ) {
			list( $start, $end ) = array( $end, $start );
		}
		$t = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE location_id = %d AND starts_at >= %s AND starts_at < %s ORDER BY starts_at, id', $t, Schema::DEFAULT_LOCATION, $start->format( 'Y-m-d' ) . ' 00:00:00', $end->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00' ) );
	}

	/**
	 * Bookings on a local date (all statuses), by time.
	 *
	 * @param string $date Local Y-m-d.
	 * @return object[]
	 */
	public static function for_date( $date ) {
		global $wpdb;
		if ( ! self::local( $date ) ) {
			return array();
		}
		$t = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE location_id = %d AND starts_at >= %s AND starts_at < %s ORDER BY starts_at, id', $t, Schema::DEFAULT_LOCATION, $date . ' 00:00:00', self::local( $date )->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00' ) );
	}

	/**
	 * Confirmed bookings that hold a table right now (from HOLD_BEFORE minutes
	 * before until HOLD_AFTER minutes after the booking time), keyed by table id.
	 *
	 * @return object[]
	 */
	public static function holding_tables() {
		global $wpdb;
		$now = self::now();
		$t   = Schema::table( 'reservations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE location_id = %d AND status = 'confirmed' AND table_id > 0 AND starts_at <= %s AND starts_at >= %s ORDER BY starts_at", $t, Schema::DEFAULT_LOCATION, $now->modify( '+' . self::HOLD_BEFORE . ' minutes' )->format( 'Y-m-d H:i:s' ), $now->modify( '-' . self::HOLD_AFTER . ' minutes' )->format( 'Y-m-d H:i:s' ) ) );
		$out  = array();
		$map  = self::tables_map( wp_list_pluck( $rows, 'id' ) );
		foreach ( $rows as $row ) {
			foreach ( $map[ (int) $row->id ] as $table_id ) {
				if ( ! isset( $out[ $table_id ] ) ) {
					$out[ $table_id ] = $row;
				}
			}
		}
		return $out;
	}

	/**
	 * Confirm a pending booking (optionally assigning tables).
	 *
	 * @param int       $id        Booking id.
	 * @param int|int[] $table_ids Table(s) (empty = keep the current ones).
	 * @param int       $user      Staff user.
	 * @return true|\WP_Error
	 */
	public static function confirm( $id, $table_ids, $user ) {
		$booking = self::get( $id );
		if ( ! $booking || ! in_array( $booking->status, self::ACTIVE, true ) ) {
			return self::error( 'seatora_booking_state', __( 'This booking cannot be confirmed.', 'seatora' ), 409 );
		}
		$table_ids = self::table_ids_from( array( 'table_ids' => $table_ids ) );
		$result    = $table_ids ? self::assign_tables( $id, $table_ids, $user ) : true;
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$was = $booking->status;
		self::update( $id, array( 'status' => 'confirmed' ), $user );
		if ( 'pending' === $was ) {
			do_action( 'seatora_reservation_confirmed', $id );
		}
		return true;
	}

	/**
	 * Assign (or change) the table of an active booking.
	 *
	 * @param int $id       Booking id.
	 * @param int $table_id Table.
	 * @param int $user     Staff user.
	 * @return true|\WP_Error
	 */
	public static function assign_table( $id, $table_id, $user ) {
		return self::assign_tables( $id, self::table_ids_from( array( 'table_ids' => $table_id ) ), $user );
	}

	/**
	 * Set a booking's tables (empty = no table).
	 *
	 * @param int   $id        Booking id.
	 * @param int[] $table_ids Tables.
	 * @param int   $user      Staff user.
	 * @return true|\WP_Error
	 */
	public static function assign_tables( $id, array $table_ids, $user ) {
		$booking = self::get( $id );
		if ( ! $booking || ! in_array( $booking->status, self::ACTIVE, true ) ) {
			return self::error( 'seatora_booking_state', __( 'This booking cannot be changed.', 'seatora' ), 409 );
		}
		$table_ids = self::table_ids_from( array( 'table_ids' => $table_ids ) );
		$start     = new \DateTimeImmutable( $booking->starts_at, wp_timezone() );
		$end       = new \DateTimeImmutable( $booking->ends_at, wp_timezone() );
		$ok        = self::check_tables( $table_ids, $start, $end, $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		self::set_tables( $id, $table_ids );
		self::update( $id, array( 'table_id' => $table_ids ? (int) $table_ids[0] : 0 ), $user );
		return true;
	}

	/**
	 * Cancel (by staff or by the guest).
	 *
	 * @param int $id   Booking id.
	 * @param int $user Staff user (0 = guest).
	 * @return true|\WP_Error
	 */
	public static function cancel( $id, $user ) {
		$booking = self::get( $id );
		if ( ! $booking || ! in_array( $booking->status, self::ACTIVE, true ) ) {
			return self::error( 'seatora_booking_state', __( 'This booking cannot be cancelled any more.', 'seatora' ), 409 );
		}
		self::update( $id, array( 'status' => 'cancelled' ), $user );
		do_action( 'seatora_reservation_cancelled', $id, $user ? 'staff' : 'guest' );
		return true;
	}

	/**
	 * Guest did not come.
	 *
	 * @param int $id   Booking id.
	 * @param int $user Staff user.
	 * @return true|\WP_Error
	 */
	public static function no_show( $id, $user ) {
		$booking = self::get( $id );
		if ( ! $booking || 'confirmed' !== $booking->status ) {
			return self::error( 'seatora_booking_state', __( 'Only confirmed bookings can be marked as no-show.', 'seatora' ), 409 );
		}
		self::update( $id, array( 'status' => 'no_show' ), $user );
		return true;
	}

	/**
	 * Seat the guests: open ONE order on the main table and join the booking's other tables to it.
	 *
	 * @param int       $id        Booking id.
	 * @param int|int[] $table_ids Table(s) (empty = the booking's tables).
	 * @param int       $user      Staff user.
	 * @param int       $terminal  Terminal id.
	 * @return int|\WP_Error Order id.
	 */
	public static function seat( $id, $table_ids, $user, $terminal = 0 ) {
		$booking = self::get( $id );
		if ( ! $booking || ! in_array( $booking->status, self::ACTIVE, true ) ) {
			return self::error( 'seatora_booking_state', __( 'This booking cannot be seated.', 'seatora' ), 409 );
		}
		$table_ids = self::table_ids_from( array( 'table_ids' => $table_ids ) );
		if ( ! $table_ids ) {
			$table_ids = self::table_ids( $id );
		}
		if ( ! $table_ids ) {
			return self::error( 'seatora_booking_table_required', __( 'Choose a table first.', 'seatora' ) );
		}
		// Every table must be free on the floor before anything is opened.
		foreach ( $table_ids as $table_id ) {
			if ( Orders::open_order_for_table( $table_id ) ) {
				$table = Floor::get_table( $table_id );
				/* translators: %s: table name. */
				return self::error( 'seatora_table_busy', sprintf( __( 'Table %s already has an open order.', 'seatora' ), $table ? $table->name : $table_id ), 409 );
			}
		}
		$order_id = Orders::create(
			array(
				'type'          => 'dine_in',
				'table_id'      => $table_ids[0],
				'guests'        => (int) $booking->party_size,
				'customer_name' => $booking->name,
				'user_id'       => (int) $user,
				'terminal_id'   => (int) $terminal,
			)
		);
		if ( is_wp_error( $order_id ) ) {
			return $order_id;
		}
		Orders::join_tables( $order_id, array_slice( $table_ids, 1 ) );
		self::set_tables( $id, $table_ids );
		self::update(
			$id,
			array(
				'status'   => 'seated',
				'table_id' => $table_ids[0],
				'order_id' => $order_id,
			),
			$user
		);
		if ( (int) $booking->customer_id ) {
			Orders::link_customer( $order_id, (int) $booking->customer_id );
		}
		return $order_id;
	}

	/**
	 * Public shape.
	 *
	 * @param object $b Booking row.
	 * @return array
	 */
	public static function to_array( $b ) {
		$info = self::tables_info( self::table_ids( $b->id ) );
		return array(
			'id'         => (int) $b->id,
			'date'       => substr( $b->starts_at, 0, 10 ),
			'time'       => substr( $b->starts_at, 11, 5 ),
			'end_time'   => substr( $b->ends_at, 11, 5 ),
			'party_size' => (int) $b->party_size,
			'name'       => $b->name,
			'first_name' => isset( $b->first_name ) ? $b->first_name : '',
			'last_name'  => isset( $b->last_name ) ? $b->last_name : '',
			'phone'      => $b->phone,
			'email'      => $b->email,
			'note'       => $b->note,
			'status'     => $b->status,
			'table_id'   => (int) $b->table_id,
			'table_ids'  => array_map( 'intval', wp_list_pluck( $info['tables'], 'id' ) ),
			'table_name' => $info['names'],
			'seats'      => $info['seats'],
			'order_id'   => (int) $b->order_id,
			'source'     => $b->source,
		);
	}

	/**
	 * Update columns + audit stamps.
	 *
	 * @param int   $id   Booking id.
	 * @param array $data Columns.
	 * @param int   $user Staff user.
	 */
	private static function update( $id, array $data, $user ) {
		global $wpdb;
		$data['updated_by'] = (int) $user;
		$data['updated_at'] = Clock::mysql();
		$wpdb->update( Schema::table( 'reservations' ), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Error with status.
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
