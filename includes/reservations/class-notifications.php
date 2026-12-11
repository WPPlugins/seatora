<?php
/**
 * Booking emails (plain text through wp_mail).
 *
 * Guest: received (pending), confirmed, cancelled. Restaurant: every new
 * online booking and guest cancellations.
 *
 * @package Seatora
 */

namespace Seatora\Reservations;

use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reservation notifications.
 */
final class Notifications {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'seatora_reservation_created', array( __CLASS__, 'created' ) );
		add_action( 'seatora_reservation_confirmed', array( __CLASS__, 'confirmed' ) );
		add_action( 'seatora_reservation_cancelled', array( __CLASS__, 'cancelled' ), 10, 2 );
	}

	/**
	 * New booking.
	 *
	 * @param int $id Booking id.
	 */
	public static function created( $id ) {
		$b = Reservations::get( $id );
		if ( ! $b ) {
			return;
		}
		if ( 'confirmed' === $b->status ) {
			self::confirmed( $id );
		} else {
			self::to_guest(
				$b,
				__( 'We received your booking request', 'seatora' ),
				__( 'Thank you! We received your booking request. We will confirm it shortly by email or phone.', 'seatora' )
			);
		}
		if ( 'online' === $b->source ) {
			self::to_restaurant(
				$b,
				/* translators: 1: guest name, 2: party size, 3: date and time. */
				sprintf( __( 'New booking: %1$s, %2$d people, %3$s', 'seatora' ), $b->name, (int) $b->party_size, self::when( $b ) ),
				'pending' === $b->status
					? __( 'A new online booking is waiting for confirmation.', 'seatora' )
					: __( 'A new online booking was confirmed automatically.', 'seatora' )
			);
		}
	}

	/**
	 * Booking confirmed.
	 *
	 * @param int $id Booking id.
	 */
	public static function confirmed( $id ) {
		$b = Reservations::get( $id );
		if ( $b ) {
			self::to_guest( $b, __( 'Your booking is confirmed', 'seatora' ), __( 'Your table is booked. We look forward to seeing you!', 'seatora' ) );
		}
	}

	/**
	 * Booking cancelled.
	 *
	 * @param int    $id Booking id.
	 * @param string $by 'guest' or 'staff'.
	 */
	public static function cancelled( $id, $by = 'staff' ) {
		$b = Reservations::get( $id );
		if ( ! $b ) {
			return;
		}
		self::to_guest(
			$b,
			__( 'Your booking is cancelled', 'seatora' ),
			'guest' === $by
				? __( 'Your booking has been cancelled as you asked.', 'seatora' )
				: __( 'Sorry, we had to cancel your booking. Please call us to find another time.', 'seatora' ),
			false
		);
		if ( 'guest' === $by ) {
			/* translators: 1: guest name, 2: date and time. */
			self::to_restaurant( $b, sprintf( __( 'Booking cancelled by guest: %1$s, %2$s', 'seatora' ), $b->name, self::when( $b ) ), __( 'The guest cancelled this booking online.', 'seatora' ) );
		}
	}

	/**
	 * "Saturday, 30 November 2026 at 19:30" in the site's formats.
	 *
	 * @param object $b Booking.
	 * @return string
	 */
	public static function when( $b ) {
		$ts = ( new \DateTimeImmutable( $b->starts_at, wp_timezone() ) )->getTimestamp();
		/* translators: 1: date, 2: time. */
		return sprintf( __( '%1$s at %2$s', 'seatora' ), wp_date( 'l, ' . get_option( 'date_format' ), $ts ), wp_date( Settings::time_format(), $ts ) );
	}

	/**
	 * Email the guest (if they gave an email).
	 *
	 * @param object $b           Booking.
	 * @param string $subject     Subject.
	 * @param string $intro       First paragraph.
	 * @param bool   $manage_link Include the cancel link.
	 */
	private static function to_guest( $b, $subject, $intro, $manage_link = true ) {
		if ( ! is_email( $b->email ) ) {
			return;
		}
		$name = Settings::get( 'restaurant_name' );
		$body = $intro . "\n\n" . self::details( $b );
		if ( $manage_link ) {
			$phone = Settings::get( 'restaurant_phone' );
			$body .= "\n\n" . ( $phone
				/* translators: %s: restaurant phone number. */
				? sprintf( __( 'To change or cancel, call us at %s.', 'seatora' ), $phone )
				: __( 'To change or cancel, please contact us.', 'seatora' ) );
		}
		$phone = Settings::get( 'restaurant_phone' );
		$body .= "\n\n" . $name . ( $phone ? "\n" . $phone : '' );
		wp_mail( $b->email, $name . ': ' . $subject, $body, self::headers() );
	}

	/**
	 * Email the restaurant.
	 *
	 * @param object $b       Booking.
	 * @param string $subject Subject.
	 * @param string $intro   First paragraph.
	 */
	private static function to_restaurant( $b, $subject, $intro ) {
		$to = Settings::get( 'reservation_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$body = $intro . "\n\n" . self::details( $b, true ) . "\n\n" . admin_url( 'admin.php?page=seatora-reservations&date=' . substr( $b->starts_at, 0, 10 ) );
		wp_mail( $to, $subject, $body, is_email( $b->email ) ? array( 'Reply-To: ' . $b->email ) : array() );
	}

	/**
	 * Booking details block.
	 *
	 * @param object $b       Booking.
	 * @param bool   $contact Include phone/email.
	 * @return string
	 */
	private static function details( $b, $contact = false ) {
		/* translators: %s: date and time. */
		$lines = array( sprintf( __( 'When: %s', 'seatora' ), self::when( $b ) ) );
		/* translators: %d: number of people. */
		$lines[] = sprintf( _n( 'Guests: %d person', 'Guests: %d people', (int) $b->party_size, 'seatora' ), (int) $b->party_size );
		/* translators: %s: name. */
		$lines[] = sprintf( __( 'Name: %s', 'seatora' ), $b->name );
		if ( $contact ) {
			/* translators: %s: phone. */
			$lines[] = sprintf( __( 'Phone: %s', 'seatora' ), $b->phone );
			if ( $b->email ) {
				/* translators: %s: email. */
				$lines[] = sprintf( __( 'Email: %s', 'seatora' ), $b->email );
			}
		}
		if ( $b->note ) {
			/* translators: %s: note. */
			$lines[] = sprintf( __( 'Note: %s', 'seatora' ), $b->note );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Headers: Reply-To the restaurant.
	 *
	 * @return string[]
	 */
	private static function headers() {
		$reply = Settings::get( 'reservation_email' );
		return is_email( $reply ) ? array( 'Reply-To: ' . $reply ) : array();
	}
}
