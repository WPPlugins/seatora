<?php
/**
 * WordPress privacy tools (Tools → Export / Erase Personal Data) for
 * Seatora customers and bookings, looked up by email address.
 *
 * @package Seatora
 */

namespace Seatora\Customers;

use Seatora\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data exporter and eraser.
 */
final class Privacy {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['seatora'] = array(
			'exporter_friendly_name' => __( 'Seatora customers and bookings', 'seatora' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['seatora'] = array(
			'eraser_friendly_name' => __( 'Seatora customers and bookings', 'seatora' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Customers and bookings with this email.
	 *
	 * @param string $email Email.
	 * @return array{customers:object[],bookings:object[]}
	 */
	private static function find( $email ) {
		global $wpdb;
		$c = Schema::table( 'customers' );
		$r = Schema::table( 'reservations' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$customers = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $c, $email ) );
		// Bookings with this email, plus bookings linked to these customers (-1 = none; erased bookings have 0).
		$ids      = array_map( 'intval', wp_list_pluck( $customers, 'id' ) );
		$ids      = $ids ? $ids : array( -1 );
		$bookings = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE email = %s OR customer_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY starts_at',
				array_merge( array( $r, $email ), $ids )
			)
		);
		// phpcs:enable
		return array(
			'customers' => $customers,
			'bookings'  => $bookings,
		);
	}

	/**
	 * Export callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$found = self::find( $email );
		$items = array();
		foreach ( $found['customers'] as $c ) {
			$items[] = array(
				'group_id'    => 'seatora-customer',
				'group_label' => __( 'Restaurant customer', 'seatora' ),
				'item_id'     => 'seatora-customer-' . $c->id,
				'data'        => array(
					array(
						'name'  => __( 'Name', 'seatora' ),
						'value' => $c->name,
					),
					array(
						'name'  => __( 'Phone', 'seatora' ),
						'value' => $c->phone,
					),
					array(
						'name'  => __( 'Email', 'seatora' ),
						'value' => $c->email,
					),
					array(
						'name'  => __( 'Note', 'seatora' ),
						'value' => $c->note,
					),
				),
			);
		}//end foreach
		foreach ( $found['bookings'] as $b ) {
			$items[] = array(
				'group_id'    => 'seatora-bookings',
				'group_label' => __( 'Table bookings', 'seatora' ),
				'item_id'     => 'seatora-booking-' . $b->id,
				'data'        => array(
					array(
						'name'  => __( 'Date and time', 'seatora' ),
						'value' => $b->starts_at,
					),
					array(
						'name'  => __( 'People', 'seatora' ),
						'value' => $b->party_size,
					),
					array(
						'name'  => __( 'Name', 'seatora' ),
						'value' => $b->name,
					),
					array(
						'name'  => __( 'Phone', 'seatora' ),
						'value' => $b->phone,
					),
					array(
						'name'  => __( 'Note', 'seatora' ),
						'value' => $b->note,
					),
					array(
						'name'  => __( 'Status', 'seatora' ),
						'value' => $b->status,
					),
				),
			);
		}//end foreach
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		global $wpdb;
		$found   = self::find( $email );
		$removed = false;
		foreach ( $found['customers'] as $c ) {
			$removed = Customers::erase( (int) $c->id ) || $removed;
		}
		foreach ( $found['bookings'] as $b ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				Schema::table( 'reservations' ),
				array(
					'name'        => __( 'Deleted guest', 'seatora' ),
					'phone'       => '',
					'email'       => '',
					'note'        => '',
					'customer_id' => 0,
				),
				array( 'id' => (int) $b->id )
			);
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $removed ? array( __( 'Order totals are kept for the accounts, without the guest\'s name.', 'seatora' ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy-policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Seatora', 'seatora' ),
			'<p>' . esc_html__( 'When you book a table we store your name, phone number, optional email address and note to manage your booking and contact you about it. If you give an email address, we email you when your booking is confirmed or cancelled. When you order at the restaurant, staff may save your name and phone number to recognise you on your next visit. Guests can ask the restaurant to export or delete this data.', 'seatora' ) . '</p>'
		);
	}
}
