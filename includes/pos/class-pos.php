<?php
/**
 * The POS / waiter screens, rendered by PHP.
 *
 * One page (admin.php?page=seatora-pos) with a `view` argument. Every action is a plain form
 * posted to admin-post.php (see Actions) and every screen change is a normal link, so the POS
 * works without JavaScript; assets/js/staff.js only makes it quicker.
 *
 * @package Seatora
 */

namespace Seatora\Pos;

use Seatora\Admin\Staff_App_Page;
use Seatora\Money;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Router and helpers shared by the POS views.
 */
final class Pos {

	const NONCE = 'seatora_pos';

	/** Screens (views/<name>.php). */
	const VIEWS = array(
		'floor',
		'seat',
		'reserved',
		'bookings',
		'booking',
		'booking-new',
		'booking-guest',
		'booking-tables',
		'order',
		'item',
		'pay',
		'paid',
		'receipt',
		'customer',
		'discount',
		'void',
		'cancel',
		'move',
		'merge',
	);

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_seatora_pos', array( Actions::class, 'handle' ) );
	}

	/**
	 * URL of a POS screen.
	 *
	 * @param array $args Query args (view, id, …).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . Staff_App_Page::POS ) );
	}

	/**
	 * URL of an order's screen.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function order_url( $order_id ) {
		return self::url(
			array(
				'view' => 'order',
				'id'   => (int) $order_id,
			)
		);
	}

	/**
	 * Only POS URLs are allowed as the place to go after a form post.
	 *
	 * @param string $url URL from a form.
	 * @return string The URL, or '' when it is not a POS screen.
	 */
	public static function safe_url( $url ) {
		$base = admin_url( 'admin.php?page=' . Staff_App_Page::POS );
		return 0 === strpos( (string) $url, $base ) ? (string) $url : '';
	}

	/**
	 * CSS for the floor tabs of the table chooser: show only the panel of the checked tab.
	 * Added to the staff stylesheet with wp_add_inline_style(), one rule per area.
	 *
	 * @return string
	 */
	public static function area_tabs_css() {
		$ids = array( 0 );
		foreach ( \Seatora\Floor\Floor::areas() as $area ) {
			$ids[] = (int) $area->id;
		}
		$css = '';
		foreach ( $ids as $id ) {
			$css .= sprintf( '.seatora-areas:not(:has(#seatora-area-%1$d:checked)) [data-panel="%1$d"]{display:none}', $id );
		}
		return $css;
	}

	/**
	 * The URL of the screen being shown (a form's "come back here").
	 *
	 * @return string
	 */
	public static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// The POS is always admin.php?page=seatora-pos: keep only the query, so a site in a subfolder gets the right URL.
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		return remove_query_arg( 'seatora_error', admin_url( 'admin.php' . ( '' !== $query ? '?' . $query : '' ) ) );
	}

	/**
	 * A query argument of the current screen.
	 *
	 * @param string $key      Argument.
	 * @param mixed  $fallback Value when it is missing.
	 * @return string
	 */
	public static function arg( $key, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only query args.
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * Start a form that runs one action.
	 *
	 * @param string $action Action (Actions::do_<name>).
	 * @param array  $fields Hidden fields (name => value; arrays become name[]).
	 * @param array  $args   live (send in the background and refresh the page regions), next (URL after
	 *                       success), back (URL after an error; default = this screen), class,
	 *                       attrs (more attributes: name => value).
	 */
	public static function form( $action, array $fields = array(), array $args = array() ) {
		$args = array_merge(
			array(
				'live'  => false,
				'next'  => '',
				'back'  => self::current_url(),
				'class' => '',
				'attrs' => array(),
			),
			$args
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		if ( $args['live'] ) {
			echo ' data-live';
		}
		if ( '' !== $args['class'] ) {
			echo ' class="' . esc_attr( $args['class'] ) . '"';
		}
		foreach ( $args['attrs'] as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		echo '>';
		$all = array_merge(
			array(
				'action'   => 'seatora_pos',
				'do'       => $action,
				'_wpnonce' => wp_create_nonce( self::NONCE ),
				'back'     => $args['back'],
			),
			$fields
		);
		if ( '' !== $args['next'] ) {
			$all['next'] = $args['next'];
		}
		foreach ( $all as $name => $value ) {
			foreach ( (array) $value as $one ) {
				printf(
					'<input type="hidden" name="%s%s" value="%s" />',
					esc_attr( $name ),
					is_array( $value ) ? '[]' : '',
					esc_attr( $one )
				);
			}
		}
	}

	/**
	 * Attributes of a form that chooses tables (read by assets/js/map.js).
	 *
	 * @param int $party People.
	 * @return array
	 */
	public static function select_attrs( $party ) {
		return array(
			'data-select' => '',
			'data-party'  => (int) $party,
			'data-none'   => __( 'No table chosen', 'seatora' ),
			/* translators: 1: seats, 2: people. */
			'data-fit'    => __( '%1$s seats for %2$s people', 'seatora' ),
			'data-short'  => __( 'add a table or chairs', 'seatora' ),
		);
	}

	/**
	 * The time a new booking starts at: the next quarter hour today, else 19:00.
	 *
	 * @param string $date Y-m-d.
	 * @return string H:i
	 */
	public static function default_time( $date ) {
		$now = \Seatora\Reservations\Reservations::now();
		if ( $now->format( 'Y-m-d' ) === $date ) {
			$minutes = (int) ceil( ( (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' ) + 1 ) / 15 ) * 15;
			if ( $minutes < DAY_IN_SECONDS / MINUTE_IN_SECONDS ) {
				return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
			}
		}
		return '19:00';
	}

	/**
	 * Money in the restaurant's currency format.
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return Money::format( $amount );
	}

	/**
	 * "19:30" in the site's time format.
	 *
	 * @param string $hm H:i.
	 * @return string
	 */
	public static function time( $hm ) {
		$parts = explode( ':', (string) $hm );
		return wp_date( Settings::time_format(), ( (int) $parts[0] * 60 + (int) ( isset( $parts[1] ) ? $parts[1] : 0 ) ) * MINUTE_IN_SECONDS, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A date (and time) field. Plain date/time inputs that assets/js/datetime.js turns into one
	 * "Thu, 26 Nov 2026 · 7:30 pm" field with a calendar, a list of times and a box to type a time.
	 * Without JavaScript the browser's own inputs are used.
	 *
	 * @param string      $id   Id of the date input (for the label).
	 * @param string      $date Y-m-d.
	 * @param string|null $time H:i, or null for a date-only field.
	 * @param array       $args min (Y-m-d, earlier days are disabled), required (bool).
	 */
	public static function date_field( $id, $date, $time = null, array $args = array() ) {
		$min      = isset( $args['min'] ) ? (string) $args['min'] : '';
		$required = ! empty( $args['required'] );
		?>
		<div class="seatora-dt" data-dt data-today="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
			<input type="date" id="<?php echo esc_attr( $id ); ?>" name="date" value="<?php echo esc_attr( $date ); ?>"<?php echo '' !== $min ? ' min="' . esc_attr( $min ) . '"' : ''; ?><?php echo $required ? ' required' : ''; ?> />
			<?php if ( null !== $time ) : ?>
				<input type="time" name="time" step="900" value="<?php echo esc_attr( $time ); ?>" aria-label="<?php esc_attr_e( 'Time', 'seatora' ); ?>"<?php echo $required ? ' required' : ''; ?> />
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * "Thu, 26 Nov 2026".
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	public static function day( $ymd ) {
		return wp_date( 'D, j M Y', strtotime( $ymd . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * "Table T1 · #12" or "Takeaway #3".
	 *
	 * @param array $order Order (Orders::to_array or summary).
	 * @return string
	 */
	public static function order_title( array $order ) {
		if ( 'takeaway' === $order['type'] || '' === (string) $order['table_name'] ) {
			/* translators: %d: order number. */
			return sprintf( __( 'Takeaway #%d', 'seatora' ), $order['number'] );
		}
		/* translators: 1: table name, 2: order number. */
		return sprintf( __( 'Table %1$s · #%2$d', 'seatora' ), $order['table_name'], $order['number'] );
	}

	/**
	 * The heading of a secondary screen: a back button and a title.
	 *
	 * @param string $title Title.
	 * @param string $back  URL of the screen to go back to.
	 * @param string $label Back button text.
	 */
	public static function head( $title, $back, $label ) {
		?>
		<header class="seatora-head">
			<a class="seatora-btn" href="<?php echo esc_url( $back ); ?>">← <?php echo esc_html( $label ); ?></a>
			<h1><?php echo esc_html( $title ); ?></h1>
		</header>
		<?php
	}

	/**
	 * Render a view file. The view reads its variables from $seatora_vars
	 * (the views prefix all their variables, as Plugin Check expects).
	 *
	 * @param string $name Screen (one of self::VIEWS or a partial: _chooser, _reason).
	 * @param array  $vars Variables for the template.
	 */
	public static function view( $name, array $vars = array() ) {
		if ( ! in_array( $name, array_merge( self::VIEWS, array( '_chooser', '_reason' ) ), true ) ) {
			return;
		}
		$seatora_vars = $vars;
		include SEATORA_PATH . 'includes/pos/views/' . $name . '.php';
	}

	/**
	 * Render the POS page (the menu callback).
	 */
	public static function render() {
		if ( ! current_user_can( Roles::USE_POS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		$view  = self::arg( 'view', 'floor' );
		$view  = in_array( $view, self::VIEWS, true ) ? $view : 'floor';
		$error = self::arg( 'seatora_error' );
		wp_enqueue_script( 'seatora-staff' );
		wp_enqueue_script( 'seatora-map' );
		wp_enqueue_script( 'seatora-datetime' );
		?>
		<div class="seatora-shell is-pos">
			<div class="seatora-offline" id="seatora-offline" role="alert" hidden>
				<?php esc_html_e( 'Cannot reach the server. Check the internet connection or log in again.', 'seatora' ); ?>
				<a class="seatora-relogin" href="<?php echo esc_url( wp_login_url( self::url() ) ); ?>"><?php esc_html_e( 'Log in', 'seatora' ); ?></a>
			</div>
			<?php Staff_App_Page::topbar( 'pos' ); ?>
			<main class="seatora-pos seatora-pos--<?php echo esc_attr( $view ); ?>">
				<div data-region="toast">
					<?php if ( '' !== $error ) : ?>
						<div class="seatora-toast" role="alert"><?php echo esc_html( $error ); ?></div>
					<?php endif; ?>
				</div>
				<?php self::view( $view ); ?>
			</main>
		</div>
		<?php
	}
}
