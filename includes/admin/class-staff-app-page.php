<?php
/**
 * Admin: the staff app (POS / waiter and kitchen display) inside wp-admin.
 *
 * Staff log into WordPress with their own account; these pages fill the screen
 * (no admin bar or sidebar) because they run on tablets at the counter and in the kitchen.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Staff app pages.
 */
final class Staff_App_Page {

	const POS     = 'seatora-pos';
	const KITCHEN = 'seatora-kitchen';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'silence_notices' ), 0 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/**
	 * URL of the POS page, optionally opening one order.
	 *
	 * @param int $order_id Order to open (0 = the floor).
	 * @return string
	 */
	public static function pos_url( $order_id = 0 ) {
		$url = admin_url( 'admin.php?page=' . self::POS );
		return $order_id ? \Seatora\Pos\Pos::order_url( $order_id ) : $url;
	}

	/**
	 * URL of the POS bookings screen with the new-booking map already open (wp-admin → Reservations).
	 *
	 * @return string
	 */
	public static function new_booking_url() {
		return add_query_arg( 'view', 'booking-new', admin_url( 'admin.php?page=' . self::POS ) );
	}

	/**
	 * URL of the kitchen page.
	 *
	 * @return string
	 */
	public static function kitchen_url() {
		return admin_url( 'admin.php?page=' . self::KITCHEN );
	}

	/**
	 * Register the two top-level menu items (staff without Seatora management rights see only these).
	 */
	public static function menu() {
		add_menu_page( __( 'POS', 'seatora' ), __( 'POS', 'seatora' ), Roles::USE_POS, self::POS, array( \Seatora\Pos\Pos::class, 'render' ), 'dashicons-cart', 55 );
		add_menu_page( __( 'Kitchen', 'seatora' ), __( 'Kitchen', 'seatora' ), Roles::USE_KITCHEN, self::KITCHEN, array( Kitchen_Page::class, 'render' ), 'dashicons-carrot', 55.1 );
	}

	/**
	 * Which staff screen is open ('pos', 'kitchen' or '').
	 *
	 * @return string
	 */
	private static function mode() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return '';
		}
		if ( 'toplevel_page_' . self::POS === $screen->id ) {
			return 'pos';
		}
		if ( 'toplevel_page_' . self::KITCHEN === $screen->id ) {
			return 'kitchen';
		}
		return '';
	}

	/**
	 * Inline CSS that makes a staff screen fill the browser: no admin bar, sidebar, footer or notices.
	 *
	 * @return string
	 */
	private static function fullscreen_css() {
		return 'html.wp-toolbar{padding-top:0}#wpadminbar,#adminmenumain,#wpfooter,#screen-meta-links{display:none}' .
			'#wpcontent{margin-left:0;padding-left:0}#wpbody-content{padding-bottom:0}' .
			'@media (max-width:782px){#wpbody{padding-top:0}}';
	}

	/**
	 * Load the assets of the open staff screen: one stylesheet and small scripts (no build step).
	 */
	public static function enqueue() {
		if ( ! self::mode() ) {
			return;
		}
		wp_enqueue_style( 'seatora-staff', SEATORA_URL . 'assets/css/staff.css', array( 'dashicons' ), self::asset_version( 'assets/css/staff.css' ) );
		wp_add_inline_style( 'seatora-staff', self::fullscreen_css() );
		if ( 'pos' === self::mode() ) {
			wp_add_inline_style( 'seatora-staff', \Seatora\Pos\Pos::area_tabs_css() );
		}
		wp_register_script( 'seatora-kitchen', SEATORA_URL . 'assets/js/kitchen.js', array(), self::asset_version( 'assets/js/kitchen.js' ), true );
		wp_register_script( 'seatora-staff', SEATORA_URL . 'assets/js/staff.js', array(), self::asset_version( 'assets/js/staff.js' ), true );
		wp_register_script( 'seatora-map', SEATORA_URL . 'assets/js/map.js', array(), self::asset_version( 'assets/js/map.js' ), true );
		wp_register_script( 'seatora-datetime', SEATORA_URL . 'assets/js/datetime.js', array(), self::asset_version( 'assets/js/datetime.js' ), true );
		wp_localize_script(
			'seatora-datetime',
			'seatoraDateTime',
			array(
				'timeFormat' => \Seatora\Settings::time_format(),
				'weekStart'  => (int) get_option( 'start_of_week', 0 ),
				'i18n'       => array(
					'choose'    => __( 'Choose date and time', 'seatora' ),
					'chooseDay' => __( 'Choose a day', 'seatora' ),
					'type'      => __( 'Type a time', 'seatora' ),
					'hint'      => __( 'Use a time like 19:30 or 7:30 pm.', 'seatora' ),
					'time'      => __( 'Time', 'seatora' ),
					'prev'      => __( 'Previous month', 'seatora' ),
					'next'      => __( 'Next month', 'seatora' ),
					'today'     => __( 'Today', 'seatora' ),
					'tomorrow'  => __( 'Tomorrow', 'seatora' ),
					'ok'        => __( 'OK', 'seatora' ),
				),
			)
		);
	}

	/**
	 * Cache-busting version for an unbuilt asset: plugin version plus file time.
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		$time = filemtime( SEATORA_PATH . $path );
		return SEATORA_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * The top bar of a staff screen: restaurant, which screen, who is logged in, Exit and Log out.
	 *
	 * @param string $mode 'pos' or 'kitchen'.
	 */
	public static function topbar( $mode ) {
		$user  = wp_get_current_user();
		$names = wp_roles()->get_names();
		$roles = array();
		foreach ( (array) $user->roles as $role ) {
			if ( isset( $names[ $role ] ) ) {
				$roles[] = translate_user_role( $names[ $role ] );
			}
		}
		$exit = current_user_can( Roles::MANAGE ) ? admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) : admin_url( 'profile.php' );
		?>
		<header class="seatora-topbar">
			<div class="seatora-topbar__brand">
				<span class="seatora-topbar__logo" aria-hidden="true"><span class="dashicons <?php echo 'kitchen' === $mode ? 'dashicons-carrot' : 'dashicons-food'; ?>"></span></span>
				<div class="seatora-topbar__title">
					<strong><?php echo esc_html( \Seatora\Settings::get( 'restaurant_name' ) ); ?></strong>
					<span><?php echo 'kitchen' === $mode ? esc_html__( 'Kitchen', 'seatora' ) : esc_html__( 'POS', 'seatora' ); ?></span>
				</div>
			</div>
			<div class="seatora-topbar__user">
				<span>
					<?php echo esc_html( $user->display_name ); ?>
					<?php if ( $roles ) : ?>
						<small> · <?php echo esc_html( implode( ', ', $roles ) ); ?></small>
					<?php endif; ?>
				</span>
				<a class="seatora-btn is-small" href="<?php echo esc_url( $exit ); ?>"><?php esc_html_e( 'Exit', 'seatora' ); ?></a>
				<a class="seatora-btn is-small" href="<?php echo esc_url( wp_logout_url() ); ?>"><?php esc_html_e( 'Log out', 'seatora' ); ?></a>
			</div>
		</header>
		<?php
	}

	/**
	 * Body class on staff screens.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$mode = self::mode();
		return $mode ? $classes . ' seatora-app-body seatora-app-' . $mode : $classes;
	}

	/**
	 * No admin notices on the staff screens.
	 */
	public static function silence_notices() {
		if ( ! self::mode() ) {
			return;
		}
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	/**
	 * After login, staff who only use the POS or kitchen go straight there.
	 *
	 * @param string             $redirect_to Requested redirect.
	 * @param string             $requested   Requested redirect (raw).
	 * @param \WP_User|\WP_Error $user       User.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof \WP_User || user_can( $user, Roles::MANAGE ) ) {
			return $redirect_to;
		}
		// Respect a specific page someone was sent to; only replace the default dashboard.
		if ( $requested && untrailingslashit( $requested ) !== untrailingslashit( admin_url() ) ) {
			return $redirect_to;
		}
		if ( user_can( $user, Roles::USE_POS ) ) {
			return self::pos_url();
		}
		if ( user_can( $user, Roles::USE_KITCHEN ) ) {
			return self::kitchen_url();
		}
		return $redirect_to;
	}
}
