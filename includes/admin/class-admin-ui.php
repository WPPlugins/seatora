<?php
/**
 * Admin: shared look for Seatora screens (header bar, tabs, toggles).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Menu\Menu_Item;

defined( 'ABSPATH' ) || exit;

/**
 * Shared admin UI.
 */
final class Admin_Ui {

	const HANDLE = 'seatora-admin';

	/**
	 * User meta: the user chose full screen for Seatora screens.
	 */
	const FULLSCREEN_META = 'seatora_fullscreen';

	/**
	 * Admin-post action that saves the full-screen choice.
	 */
	const FULLSCREEN_ACTION = 'seatora_fullscreen';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		// Right after the admin bar, before the page body: Seatora's own top bar and navigation.
		add_action( 'in_admin_header', array( __CLASS__, 'header' ), 20 );
		add_action( 'admin_post_' . self::FULLSCREEN_ACTION, array( __CLASS__, 'save_fullscreen' ) );
		add_filter( 'action_scheduler_check_pastdue_actions', array( __CLASS__, 'hide_scheduler_warning' ) );
	}

	/**
	 * Keep Action Scheduler's "past-due actions found" warning off Seatora screens. Another plugin's
	 * scheduler (WooCommerce, FluentCart, WPForms…) prints it on every admin page when WP-Cron has not
	 * run for a day; it says nothing about the restaurant and clutters our pages. It still shows on
	 * the rest of wp-admin.
	 *
	 * @param bool $check Whether Action Scheduler should check for past-due actions.
	 * @return bool
	 */
	public static function hide_scheduler_warning( $check ) {
		return self::is_plugin_screen() ? false : $check;
	}

	/**
	 * Whether the current user works full screen.
	 *
	 * @return bool
	 */
	public static function is_fullscreen() {
		return (bool) get_user_meta( get_current_user_id(), self::FULLSCREEN_META, true );
	}

	/**
	 * Save the full-screen choice (the script calls this in the background; without JS it redirects back).
	 */
	public static function save_fullscreen() {
		if ( ! \Seatora\Roles::is_staff( wp_get_current_user() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		check_admin_referer( self::FULLSCREEN_ACTION );
		$on = ! empty( $_GET['on'] );
		if ( $on ) {
			update_user_meta( get_current_user_id(), self::FULLSCREEN_META, 1 );
		} else {
			delete_user_meta( get_current_user_id(), self::FULLSCREEN_META );
		}
		if ( ! empty( $_GET['ajax'] ) ) {
			wp_send_json_success( array( 'fullscreen' => $on ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) );
		exit;
	}

	/**
	 * URL that switches full screen on or off.
	 *
	 * @param bool $on Turn on.
	 * @return string
	 */
	private static function fullscreen_url( $on ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::FULLSCREEN_ACTION . '&on=' . ( $on ? 1 : 0 ) ), self::FULLSCREEN_ACTION );
	}

	/**
	 * Pages shown directly in the top bar; the rest go under "More".
	 *
	 * @return string[] Menu slugs.
	 */
	private static function primary_slugs() {
		return array(
			Admin::MENU_SLUG,
			Orders_Page::SLUG,
			'edit.php?post_type=' . Menu_Item::POST_TYPE,
			Reservations_Page::SLUG,
			Customers_Page::SLUG,
			Reports_Page::SLUG,
			Floor_Page::SLUG,
		);
	}

	/**
	 * One navigation link.
	 *
	 * @param array{label:string,url:string,current:bool} $item Item.
	 */
	private static function nav_link( array $item ) {
		printf(
			'<a class="seatora-topnav__link%1$s" href="%2$s"%3$s>%4$s</a>',
			$item['current'] ? ' is-current' : '',
			esc_url( $item['url'] ),
			$item['current'] ? ' aria-current="page"' : '',
			esc_html( $item['label'] )
		);
	}

	/**
	 * Seatora's submenu entries the current user can open.
	 *
	 * @return array<int,array{label:string,url:string,slug:string}>
	 */
	private static function nav_items() {
		global $submenu;
		$items = array();
		foreach ( isset( $submenu[ Admin::MENU_SLUG ] ) ? $submenu[ Admin::MENU_SLUG ] : array() as $entry ) {
			if ( empty( $entry[2] ) || ! current_user_can( $entry[1] ) ) {
				continue;
			}
			$slug    = $entry[2];
			$url     = false !== strpos( $slug, '.php' ) ? admin_url( $slug ) : admin_url( 'admin.php?page=' . $slug );
			$items[] = array(
				'label' => wp_strip_all_tags( $entry[0] ),
				'url'   => $url,
				'slug'  => $slug,
			);
		}
		return $items;
	}

	/**
	 * Whether a menu slug is the current screen.
	 *
	 * @param string $slug Menu slug.
	 * @return bool
	 */
	private static function is_current( $slug ) {
		global $plugin_page;
		$screen = get_current_screen();
		if ( $plugin_page ) {
			return $plugin_page === $slug;
		}
		if ( $screen && $screen->taxonomy ) {
			return false !== strpos( $slug, 'taxonomy=' . $screen->taxonomy );
		}
		// Menu item list, add and edit screens.
		return $screen && Menu_Item::POST_TYPE === $screen->post_type && 'edit.php?post_type=' . Menu_Item::POST_TYPE === $slug;
	}

	/**
	 * Hide other plugins' admin notices on full-screen Seatora screens.
	 */
	private static function silence_notices() {
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	/**
	 * Whether the current admin screen belongs to Seatora.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( Menu_Item::POST_TYPE === $screen->post_type || Menu_Item::TAXONOMY === $screen->taxonomy ) {
			return true;
		}
		return in_array( $screen->id, self::screen_ids(), true );
	}

	/**
	 * Screen ids of the pages under our admin menu. Asked from WordPress, because a submenu's
	 * screen id starts with the (translated) menu title, not with the menu slug.
	 *
	 * @return string[]
	 */
	private static function screen_ids() {
		global $submenu;
		$ids = array( 'toplevel_page_' . Admin::MENU_SLUG );
		if ( isset( $submenu[ Admin::MENU_SLUG ] ) ) {
			foreach ( $submenu[ Admin::MENU_SLUG ] as $item ) {
				$ids[] = get_plugin_page_hookname( $item[2], Admin::MENU_SLUG );
			}
		}
		return $ids;
	}

	/**
	 * Enqueue the stylesheet and tab script.
	 */
	public static function enqueue() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, SEATORA_URL . 'assets/css/admin.css', array(), self::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( self::HANDLE, SEATORA_URL . 'assets/js/admin.js', array(), self::asset_version( 'assets/js/admin.js' ), true );
		// The floor designer (Tables page).
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, Floor_Page::SLUG ) ) {
			wp_enqueue_script( self::HANDLE . '-map', SEATORA_URL . 'assets/js/floor-map.js', array( self::HANDLE ), self::asset_version( 'assets/js/floor-map.js' ), true );
		}
	}

	/**
	 * Cache-busting version for an unbuilt asset: plugin version plus file time.
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		$time = filemtime( SEATORA_PATH . $path );
		return $time ? SEATORA_VERSION . '.' . $time : SEATORA_VERSION;
	}

	/**
	 * Body class for Seatora screens.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		if ( ! self::is_plugin_screen() ) {
			return $classes;
		}
		return $classes . ' seatora-ui' . ( self::is_fullscreen() ? ' seatora-full' : '' );
	}

	/**
	 * Print the top bar and the side navigation.
	 */
	public static function header() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		if ( self::is_fullscreen() ) {
			self::silence_notices();
		}
		$items   = self::nav_items();
		$primary = self::primary_slugs();
		$main    = array();
		$more    = array();
		foreach ( $items as $item ) {
			$item['current'] = self::is_current( $item['slug'] );
			if ( in_array( $item['slug'], $primary, true ) ) {
				$main[] = $item;
			} else {
				$more[] = $item;
			}
		}
		$more_current = (bool) array_filter( wp_list_pluck( $more, 'current' ) );
		?>
		<div class="seatora-header">
			<a class="seatora-header__brand" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) ); ?>">
				<span class="seatora-header__logo dashicons dashicons-food" aria-hidden="true"></span>
				<span class="seatora-header__name">Seatora</span>
			</a>
			<nav class="seatora-topnav" aria-label="<?php esc_attr_e( 'Seatora', 'seatora' ); ?>">
				<ul class="seatora-topnav__list">
					<?php foreach ( $main as $item ) : ?>
						<li><?php self::nav_link( $item ); ?></li>
					<?php endforeach; ?>
					<?php
					// Phones: the "More" pages sit in the scrolling strip instead of a dropdown.
					?>
					<?php foreach ( $more as $item ) : ?>
						<li class="seatora-topnav__extra"><?php self::nav_link( $item ); ?></li>
					<?php endforeach; ?>
					<?php if ( $more ) : ?>
						<li class="seatora-topnav__more">
							<details class="seatora-more">
								<summary class="seatora-topnav__link<?php echo $more_current ? ' is-current' : ''; ?>"><?php esc_html_e( 'More', 'seatora' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
								<ul class="seatora-more__menu">
									<?php foreach ( $more as $item ) : ?>
										<li><?php self::nav_link( $item ); ?></li>
									<?php endforeach; ?>
								</ul>
							</details>
						</li>
					<?php endif; ?>
				</ul>
			</nav>
			<div class="seatora-header__links">
				<a href="<?php echo esc_url( Staff_App_Page::pos_url() ); ?>"><span class="dashicons dashicons-cart" aria-hidden="true"></span><?php esc_html_e( 'Open POS', 'seatora' ); ?></a>
				<?php $full = self::is_fullscreen(); ?>
				<a class="seatora-mode" href="<?php echo esc_url( self::fullscreen_url( ! $full ) ); ?>" data-on="<?php echo esc_url( self::fullscreen_url( true ) ); ?>" data-off="<?php echo esc_url( self::fullscreen_url( false ) ); ?>">
					<span class="seatora-mode__enter"><span class="dashicons dashicons-editor-expand" aria-hidden="true"></span><?php esc_html_e( 'Full screen', 'seatora' ); ?></span>
					<span class="seatora-mode__exit"><span class="dashicons dashicons-editor-contract" aria-hidden="true"></span><?php esc_html_e( 'Exit full screen', 'seatora' ); ?></span>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Print a tab bar. Panels are switched in the browser (all panels stay in one form).
	 *
	 * @param array<string,string> $tabs Panel id => label.
	 */
	public static function tabs( array $tabs ) {
		?>
		<nav class="seatora-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Sections', 'seatora' ); ?>">
			<?php foreach ( $tabs as $id => $label ) : ?>
				<a class="seatora-tabs__tab" role="tab" href="#<?php echo esc_attr( $id ); ?>" data-panel="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Print a toggle switch (a real checkbox, styled).
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked Checked.
	 * @param string $text    Text next to the switch.
	 */
	public static function toggle( $name, $checked, $text ) {
		?>
		<label class="seatora-toggle">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> />
			<span class="seatora-toggle__track" aria-hidden="true"></span>
			<span class="seatora-toggle__text"><?php echo esc_html( $text ); ?></span>
		</label>
		<?php
	}

	/**
	 * Row of stat cards with a tinted icon.
	 *
	 * @param array[] $cards  Each: label, value, dashicon name (without "dashicons-"), tint (blue|pink|orange|purple),
	 *                        and optionally a short note shown under the number.
	 * @param string  $layout 'stack' (icon above the text) or 'row' (icon left, label with the number under it).
	 */
	public static function stat_cards( array $cards, $layout = 'stack' ) {
		echo '<div class="seatora-stats' . ( 'row' === $layout ? ' is-row' : '' ) . '">';
		foreach ( $cards as $card ) {
			printf(
				'<div class="seatora-stat"><span class="seatora-stat__icon is-%1$s"><span class="dashicons dashicons-%2$s" aria-hidden="true"></span></span><span class="seatora-stat__text"><span class="seatora-stat__label">%3$s</span><strong class="seatora-stat__value">%4$s</strong>%5$s</span></div>',
				esc_attr( $card[3] ),
				esc_attr( $card[2] ),
				esc_html( $card[0] ),
				esc_html( $card[1] ),
				empty( $card[4] ) ? '' : '<span class="seatora-stat__note">' . esc_html( $card[4] ) . '</span>'
			);
		}
		echo '</div>';
	}

	/**
	 * Screen Options for a page that shows a WP_List_Table: the column checkboxes and,
	 * optionally, "… per page".
	 *
	 * @param string   $hook        Page hook suffix from add_submenu_page().
	 * @param callable $columns     Returns the table's columns.
	 * @param string   $option      Per-page user option ('' = no per-page box).
	 * @param string   $label       Per-page label.
	 * @param string   $skip_param  Query arg that means "not the list" (e.g. a details view).
	 */
	public static function list_screen( $hook, $columns, $option = '', $label = '', $skip_param = '' ) {
		add_action(
			'load-' . $hook,
			function () use ( $hook, $columns, $option, $label, $skip_param ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
				if ( '' !== $skip_param && isset( $_GET[ $skip_param ] ) ) {
					return;
				}
				if ( '' !== $option ) {
					add_screen_option(
						'per_page',
						array(
							'label'   => $label,
							'default' => 20,
							'option'  => $option,
						)
					);
				}
				add_filter( 'manage_' . $hook . '_columns', $columns );
			}
		);
	}

	/**
	 * Save a "… per page" Screen Option (1–200).
	 *
	 * @param mixed  $keep   Value to keep.
	 * @param string $option Option name.
	 * @param int    $value  Submitted value.
	 * @return int
	 */
	public static function save_per_page( $keep, $option, $value ) {
		return max( 1, min( 200, (int) $value ) );
	}
}
