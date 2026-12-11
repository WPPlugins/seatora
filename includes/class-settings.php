<?php
/**
 * Plugin settings (single option array).
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Settings store.
 */
final class Settings {

	const OPTION = 'seatora_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$bengali = 0 === strpos( get_locale(), 'bn' );
		// Settings can be read before init (e.g. while WordPress identifies the user for
		// ?_locale=user); translating then triggers "loaded too early", so wait for init.
		$i18n = did_action( 'init' ) > 0;

		return array(
			'restaurant_name'          => get_bloginfo( 'name' ),
			'currency_code'            => $bengali ? 'BDT' : 'USD',
			'currency_symbol'          => $bengali ? "\u{09F3}" : '$',
			'currency_position'        => 'left',
			'time_format'              => 'wp',
			'decimals'                 => 2,
			'thousand_separator'       => ',',
			'decimal_separator'        => '.',
			'tax_label'                => $i18n ? __( 'VAT', 'seatora' ) : 'VAT',
			'tax_rate'                 => 0.0,
			'tax_inclusive'            => false,
			'service_charge_rate'      => 0.0,
			'restaurant_address'       => '',
			'restaurant_phone'         => '',
			'tax_number'               => '',
			'receipt_footer'           => $i18n ? __( 'Thank you! Please come again.', 'seatora' ) : 'Thank you! Please come again.',
			'payment_methods'          => $bengali ? array( 'Cash', 'Card', 'bKash', 'Nagad' ) : array( 'Cash', 'Card' ),
			// Off by default (user 2026-11-29): only for restaurants with a kitchen printer.
			'print_kot_on_send'        => false,
			'reservations_enabled'     => true,
			'reservation_auto_confirm' => false,
			'reservation_duration'     => 90,
			'reservation_interval'     => 30,
			'reservation_max_party'    => 10,
			'reservation_min_notice'   => 60,
			'reservation_days_ahead'   => 30,
			'reservation_email'        => get_option( 'admin_email' ),
			'opening_hours'            => self::default_hours(),
			'remove_data_on_uninstall' => false,
		);
	}

	/**
	 * Weekday keys in display order (Saturday first, as the working week in Bangladesh starts on Saturday).
	 *
	 * @return array<string,string> key => label.
	 */
	public static function weekdays() {
		return array(
			'sat' => __( 'Saturday', 'seatora' ),
			'sun' => __( 'Sunday', 'seatora' ),
			'mon' => __( 'Monday', 'seatora' ),
			'tue' => __( 'Tuesday', 'seatora' ),
			'wed' => __( 'Wednesday', 'seatora' ),
			'thu' => __( 'Thursday', 'seatora' ),
			'fri' => __( 'Friday', 'seatora' ),
		);
	}

	/**
	 * Default opening hours: every day 12:00–22:00.
	 *
	 * @return array
	 */
	public static function default_hours() {
		$hours = array();
		foreach ( array( 'sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri' ) as $day ) {
			$hours[ $day ] = array(
				'open'   => '12:00',
				'close'  => '22:00',
				'closed' => false,
			);
		}
		return $hours;
	}

	/**
	 * Allowed currency symbol positions.
	 *
	 * @return array<string,string>
	 */
	public static function currency_positions() {
		$stored = get_option( self::OPTION, array() );
		$s      = ! empty( $stored['currency_symbol'] ) ? $stored['currency_symbol'] : '$';

		return array(
			/* translators: %s: currency symbol. */
			'left'        => sprintf( __( 'Left (%s99.00)', 'seatora' ), $s ),
			/* translators: %s: currency symbol. */
			'right'       => sprintf( __( 'Right (99.00%s)', 'seatora' ), $s ),
			/* translators: %s: currency symbol. */
			'left_space'  => sprintf( __( 'Left with space (%s 99.00)', 'seatora' ), $s ),
			/* translators: %s: currency symbol. */
			'right_space' => sprintf( __( 'Right with space (99.00 %s)', 'seatora' ), $s ),
		);
	}

	/**
	 * Time format choices: follow WordPress, or force 12-hour / 24-hour.
	 *
	 * @return array<string,string> key => label (with an example).
	 */
	public static function time_formats() {
		$wp = get_option( 'time_format' ) ? get_option( 'time_format' ) : 'H:i';
		$at = 19 * HOUR_IN_SECONDS + 30 * MINUTE_IN_SECONDS;
		$tz = new \DateTimeZone( 'UTC' );
		return array(
			/* translators: %s: example time, e.g. 7:30 pm. */
			'wp' => sprintf( __( 'Same as WordPress (now %s)', 'seatora' ), wp_date( $wp, $at, $tz ) ),
			/* translators: %s: example time. */
			'12' => sprintf( __( '12-hour (%s)', 'seatora' ), wp_date( 'g:i a', $at, $tz ) ),
			/* translators: %s: example time. */
			'24' => sprintf( __( '24-hour (%s)', 'seatora' ), wp_date( 'H:i', $at, $tz ) ),
		);
	}

	/**
	 * PHP time format Seatora shows times in.
	 *
	 * @return string
	 */
	public static function time_format() {
		switch ( self::get( 'time_format' ) ) {
			case '12':
				return 'g:i a';
			case '24':
				return 'H:i';
			default:
				$wp = get_option( 'time_format' );
				return $wp ? $wp : 'H:i';
		}
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Settings the staff app needs (no secrets).
	 *
	 * @return array
	 */
	public static function for_app() {
		$s = self::all();
		return array(
			'restaurant_name'     => $s['restaurant_name'],
			'currency_code'       => $s['currency_code'],
			'currency_symbol'     => $s['currency_symbol'],
			'currency_position'   => $s['currency_position'],
			'decimals'            => (int) $s['decimals'],
			'thousand_separator'  => $s['thousand_separator'],
			'decimal_separator'   => $s['decimal_separator'],
			'tax_label'           => $s['tax_label'],
			'tax_rate'            => (float) $s['tax_rate'],
			'tax_inclusive'       => (bool) $s['tax_inclusive'],
			'service_charge_rate' => (float) $s['service_charge_rate'],
			'restaurant_address'  => $s['restaurant_address'],
			'restaurant_phone'    => $s['restaurant_phone'],
			'tax_number'          => $s['tax_number'],
			'receipt_footer'      => $s['receipt_footer'],
			'payment_methods'     => array_values( (array) $s['payment_methods'] ),
			'print_kot_on_send'   => (bool) $s['print_kot_on_send'],
			// For the booking date & time picker: PHP time format letters and the first day of the week.
			'time_format'         => self::time_format(),
			'week_start'          => (int) get_option( 'start_of_week', 0 ),
		);
	}

	/**
	 * Sanitize the whole settings array (register_setting callback).
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$text = array( 'restaurant_name', 'currency_code', 'currency_symbol', 'tax_label', 'restaurant_phone', 'tax_number' );
		foreach ( $text as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( wp_unslash( $input[ $key ] ) ) : $defaults[ $key ];
		}
		$out['currency_code'] = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $out['currency_code'] ), 0, 3 ) );

		$position                 = isset( $input['currency_position'] ) ? (string) $input['currency_position'] : '';
		$out['currency_position'] = array_key_exists( $position, self::currency_positions() ) ? $position : $defaults['currency_position'];

		$time_format        = isset( $input['time_format'] ) ? (string) $input['time_format'] : '';
		$out['time_format'] = in_array( $time_format, array( 'wp', '12', '24' ), true ) ? $time_format : $defaults['time_format'];

		$out['decimals'] = isset( $input['decimals'] ) ? min( 4, max( 0, absint( $input['decimals'] ) ) ) : $defaults['decimals'];

		foreach ( array( 'thousand_separator', 'decimal_separator' ) as $key ) {
			// Not sanitize_text_field()/wp_strip_all_tags(): both trim, which drops a space separator.
			$value       = isset( $input[ $key ] ) ? preg_replace( '/[<>"\'\\\\\r\n\t]/', '', wp_unslash( (string) $input[ $key ] ) ) : $defaults[ $key ];
			$out[ $key ] = mb_substr( $value, 0, 2 );
		}

		foreach ( array( 'tax_rate', 'service_charge_rate' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? (float) $input[ $key ] : 0.0;
			$out[ $key ] = round( min( 100, max( 0, $value ) ), 4 );
		}

		foreach ( array( 'restaurant_address', 'receipt_footer' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $input[ $key ] ) ), 0, 300 ) : $defaults[ $key ];
		}

		// Payment methods: one per line (or an array), unique, max 10, "Cash" always first.
		$methods = isset( $input['payment_methods'] ) ? $input['payment_methods'] : $defaults['payment_methods'];
		if ( is_string( $methods ) ) {
			$methods = preg_split( '/[\r\n,]+/', wp_unslash( $methods ) );
		}
		$clean = array( 'Cash' );
		foreach ( (array) $methods as $method ) {
			$method = mb_substr( sanitize_text_field( (string) $method ), 0, 40 );
			if ( '' !== $method && ! in_array( strtolower( $method ), array_map( 'strtolower', $clean ), true ) ) {
				$clean[] = $method;
			}
		}
		$out['payment_methods'] = array_slice( $clean, 0, 10 );

		// Online-booking settings have no screen while the front end is off: keep what is stored.
		$current = self::all();
		foreach ( array( 'reservations_enabled', 'reservation_auto_confirm' ) as $key ) {
			$out[ $key ] = array_key_exists( $key, $input ) ? ! empty( $input[ $key ] ) : (bool) $current[ $key ];
		}

		$ranges = array(
			'reservation_duration'   => array( 15, 480 ),
			'reservation_interval'   => array( 5, 120 ),
			'reservation_max_party'  => array( 1, 100 ),
			'reservation_min_notice' => array( 0, 2880 ),
			'reservation_days_ahead' => array( 1, 365 ),
		);
		foreach ( $ranges as $key => $range ) {
			$out[ $key ] = isset( $input[ $key ] ) ? min( $range[1], max( $range[0], absint( $input[ $key ] ) ) ) : (int) $current[ $key ];
		}
		$email                    = isset( $input['reservation_email'] ) ? sanitize_email( wp_unslash( $input['reservation_email'] ) ) : '';
		$out['reservation_email'] = is_email( $email ) ? $email : '';

		$hours = array();
		$raw   = isset( $input['opening_hours'] ) && is_array( $input['opening_hours'] ) ? $input['opening_hours'] : array();
		foreach ( self::default_hours() as $day => $default ) {
			$row           = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();
			$time          = '/^([01]\d|2[0-3]):[0-5]\d$/';
			$hours[ $day ] = array(
				'open'   => isset( $row['open'] ) && preg_match( $time, (string) $row['open'] ) ? $row['open'] : $default['open'],
				'close'  => isset( $row['close'] ) && preg_match( $time, (string) $row['close'] ) ? $row['close'] : $default['close'],
				'closed' => ! empty( $row['closed'] ),
			);
		}
		$out['opening_hours'] = $hours;

		$out['print_kot_on_send']        = ! empty( $input['print_kot_on_send'] );
		$out['tax_inclusive']            = ! empty( $input['tax_inclusive'] );
		$out['remove_data_on_uninstall'] = ! empty( $input['remove_data_on_uninstall'] );

		return $out;
	}
}
