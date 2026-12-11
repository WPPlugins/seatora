<?php
/**
 * Admin menu (wp-admin).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Admin bootstrap.
 */
final class Admin {

	const MENU_SLUG = 'seatora';

	/**
	 * Hook in.
	 */
	public static function init() {
		// Top level + Dashboard before core adds the "Menu items" post type submenu (priority 10), the rest after.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'submenus' ), 11 );
		Floor_Page::init();
		Orders_Page::init();
		add_filter( 'set_screen_option_' . Customers_List_Table::PER_PAGE_OPTION, array( Admin_Ui::class, 'save_per_page' ), 10, 3 );
		Reservations_Page::init();
		Customers_Page::init();
		Settings_Page::init();
		Admin_Ui::init();
		Staff_App_Page::init();
		Kitchen_Page::init();
		\Seatora\Pos\Pos::init();
	}

	/**
	 * Register menu pages.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Seatora', 'seatora' ),
			__( 'Seatora', 'seatora' ),
			Roles::MANAGE,
			self::MENU_SLUG,
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-food',
			56
		);
		add_submenu_page( self::MENU_SLUG, __( 'Dashboard', 'seatora' ), __( 'Dashboard', 'seatora' ), Roles::MANAGE, self::MENU_SLUG, array( __CLASS__, 'render_dashboard' ) );
		Orders_Page::screen( (string) add_submenu_page( self::MENU_SLUG, __( 'Orders', 'seatora' ), __( 'Orders', 'seatora' ), Roles::VIEW_REPORTS, Orders_Page::SLUG, array( Orders_Page::class, 'render' ) ) );
	}

	/**
	 * Submenus after the post type's "Menu items".
	 */
	public static function submenus() {
		add_submenu_page( self::MENU_SLUG, __( 'Menu categories', 'seatora' ), __( 'Menu categories', 'seatora' ), Roles::MANAGE, 'edit-tags.php?taxonomy=' . \Seatora\Menu\Menu_Item::TAXONOMY . '&post_type=' . \Seatora\Menu\Menu_Item::POST_TYPE );
		Admin_Ui::list_screen( (string) add_submenu_page( self::MENU_SLUG, __( 'Reservations', 'seatora' ), __( 'Reservations', 'seatora' ), Roles::MANAGE, Reservations_Page::SLUG, array( Reservations_Page::class, 'render' ) ), array( Reservations_List_Table::class, 'columns' ), '', '', 'booking_id' );
		Admin_Ui::list_screen( (string) add_submenu_page( self::MENU_SLUG, __( 'Customers', 'seatora' ), __( 'Customers', 'seatora' ), Roles::MANAGE, Customers_Page::SLUG, array( Customers_Page::class, 'render' ) ), array( Customers_List_Table::class, 'columns' ), Customers_List_Table::PER_PAGE_OPTION, __( 'Customers per page', 'seatora' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Reports', 'seatora' ), __( 'Reports', 'seatora' ), Roles::VIEW_REPORTS, Reports_Page::SLUG, array( Reports_Page::class, 'render' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Tables', 'seatora' ), __( 'Tables', 'seatora' ), Roles::MANAGE, Floor_Page::SLUG, array( Floor_Page::class, 'render' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Staff', 'seatora' ), __( 'Staff', 'seatora' ), Roles::MANAGE, Staff_Profile::PAGE_SLUG, array( Staff_Profile::class, 'render_list' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Settings', 'seatora' ), __( 'Settings', 'seatora' ), Roles::MANAGE, Settings_Page::SLUG, array( Settings_Page::class, 'render' ) );
	}

	/**
	 * Dashboard page: greeting, today's stats, recent orders, getting-started checklist.
	 */
	public static function render_dashboard() {
		$user    = wp_get_current_user();
		$hour    = (int) wp_date( 'G' );
		$reports = current_user_can( Roles::VIEW_REPORTS );
		if ( $hour < 12 ) {
			/* translators: %s: user's display name. */
			$greeting = __( 'Good morning, %s', 'seatora' );
		} elseif ( $hour < 17 ) {
			/* translators: %s: user's display name. */
			$greeting = __( 'Good afternoon, %s', 'seatora' );
		} else {
			/* translators: %s: user's display name. */
			$greeting = __( 'Good evening, %s', 'seatora' );
		}
		$steps = self::setup_steps();
		$done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
		?>
		<div class="wrap seatora-dash">
			<div class="seatora-page-head seatora-dash__head">
				<div class="seatora-dash__hello">
					<?php echo get_avatar( $user->ID, 48, '', '', array( 'class' => 'seatora-dash__avatar' ) ); ?>
					<div>
						<h1><?php echo esc_html( sprintf( $greeting, $user->display_name ) ); ?></h1>
						<p class="seatora-dash__date"><?php echo esc_html( wp_date( get_option( 'date_format' ) ) ); ?></p>
					</div>
				</div>
				<div class="seatora-page-head__actions">
					<a class="button" href="<?php echo esc_url( Staff_App_Page::kitchen_url() ); ?>"><?php esc_html_e( 'Open kitchen screen', 'seatora' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( Staff_App_Page::pos_url() ); ?>"><?php esc_html_e( 'Open POS', 'seatora' ); ?></a>
				</div>
			</div>
			<hr class="wp-header-end" />

			<div class="seatora-dash__cols">
				<div class="seatora-dash__main">
					<?php if ( $reports ) : ?>
						<?php
						list( $seatora_from, $seatora_to ) = \Seatora\Reports\Reports::period( 'today' );
						self::render_stats( \Seatora\Reports\Reports::summary( $seatora_from, $seatora_to ) );
						self::render_recent_orders();
						?>
					<?php endif; ?>
				</div>

				<aside class="seatora-dash__side">
					<section class="seatora-box">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><?php esc_html_e( 'Getting started', 'seatora' ); ?></h2>
							<span class="seatora-box__meta">
								<?php
								/* translators: 1: steps done, 2: total steps. */
								echo esc_html( sprintf( __( '%1$d of %2$d done', 'seatora' ), $done, count( $steps ) ) );
								?>
							</span>
						</header>
						<ul class="seatora-checklist">
							<?php foreach ( $steps as $step ) : ?>
								<li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
									<span class="seatora-checklist__mark dashicons <?php echo $step['done'] ? 'dashicons-yes' : ''; ?>" aria-hidden="true"></span>
									<a href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
									<?php if ( $step['done'] ) : ?>
										<span class="screen-reader-text"><?php esc_html_e( '(done)', 'seatora' ); ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="seatora-box__foot"><?php esc_html_e( 'Each staff member logs into WordPress with their own account. Cashiers and waiters land on the POS, kitchen staff on the kitchen screen.', 'seatora' ); ?></p>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Today's stat cards.
	 *
	 * @param array $r Reports::summary() result.
	 */
	private static function render_stats( array $r ) {
		?>
		<div class="seatora-dash__label">
			<span><?php esc_html_e( 'Today', 'seatora' ); ?></span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Reports_Page::SLUG ) ); ?>"><?php esc_html_e( 'All reports', 'seatora' ); ?></a>
		</div>
		<?php
		Reports_Page::render_tiles( $r );
	}

	/**
	 * The last few orders, any status.
	 */
	private static function render_recent_orders() {
		global $wpdb;
		$o = \Seatora\Install\Schema::table( 'orders' );
		$t = \Seatora\Install\Schema::table( 'tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orders = $wpdb->get_results( $wpdb->prepare( "SELECT o.*, t.name AS table_name FROM %i o LEFT JOIN %i t ON t.id = o.table_id WHERE o.location_id = %d AND o.status <> 'merged' ORDER BY o.id DESC LIMIT 6", $o, $t, \Seatora\Install\Schema::DEFAULT_LOCATION ) );
		$labels = array(
			'open'      => __( 'Open', 'seatora' ),
			'billed'    => __( 'Billed', 'seatora' ),
			'paid'      => __( 'Paid', 'seatora' ),
			'cancelled' => __( 'Cancelled', 'seatora' ),
		);
		$today  = wp_date( 'Y-m-d' );
		?>
		<section class="seatora-box">
			<header class="seatora-box__head">
				<h2 class="seatora-box__title"><?php esc_html_e( 'Recent orders', 'seatora' ); ?></h2>
				<a class="seatora-box__link" href="<?php echo esc_url( Orders_Page::url() ); ?>"><?php esc_html_e( 'View all', 'seatora' ); ?></a>
			</header>
			<?php if ( ! $orders ) : ?>
				<div class="seatora-empty">
					<span class="seatora-empty__icon dashicons dashicons-clipboard" aria-hidden="true"></span>
					<p class="seatora-empty__title"><?php esc_html_e( 'No orders yet', 'seatora' ); ?></p>
					<p class="seatora-empty__text"><?php esc_html_e( 'Orders taken on the POS show up here.', 'seatora' ); ?></p>
				</div>
			<?php else : ?>
				<table class="seatora-table seatora-table--orders">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Order', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Table', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Time', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Status', 'seatora' ); ?></th>
							<th class="seatora-num"><?php esc_html_e( 'Total', 'seatora' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $orders as $order ) : ?>
							<?php
							$ts    = \Seatora\Clock::to_timestamp( $order->created_at );
							$when  = wp_date( \Seatora\Settings::time_format(), $ts );
							$where = 'takeaway' === $order->type ? __( 'Takeaway', 'seatora' ) : (string) $order->table_name;
							if ( wp_date( 'Y-m-d', $ts ) !== $today ) {
								$when = wp_date( get_option( 'date_format' ), $ts ) . ', ' . $when;
							}
							?>
							<tr>
								<td><a href="<?php echo esc_url( Orders_Page::order_url( $order->id ) ); ?>"><strong>#<?php echo esc_html( number_format_i18n( $order->order_number ) ); ?></strong></a><?php echo $order->customer_name ? ' <span class="seatora-muted">' . esc_html( $order->customer_name ) . '</span>' : ''; ?></td>
								<td><?php echo esc_html( $where ? $where : '—' ); ?></td>
								<td><?php echo esc_html( $when ); ?></td>
								<td><span class="seatora-badge is-<?php echo esc_attr( $order->status ); ?>"><?php echo esc_html( isset( $labels[ $order->status ] ) ? $labels[ $order->status ] : $order->status ); ?></span></td>
								<td class="seatora-num"><?php echo esc_html( \Seatora\Money::format( $order->total ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Setup checklist, each step ticked once it has been done.
	 *
	 * @return array[] label, url, done.
	 */
	private static function setup_steps() {
		global $wpdb;
		$t = \Seatora\Install\Schema::table( 'tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tables = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE location_id = %d AND active = 1', $t, \Seatora\Install\Schema::DEFAULT_LOCATION ) );
		$items  = wp_count_posts( \Seatora\Menu\Menu_Item::POST_TYPE );
		$staff  = get_users(
			array(
				'role__in' => array_keys( Roles::definitions() ),
				'number'   => 1,
				'fields'   => 'ID',
			)
		);
		return array(
			array(
				'label' => __( 'Check the settings (currency, tax, service charge)', 'seatora' ),
				'url'   => admin_url( 'admin.php?page=' . Settings_Page::SLUG ),
				// Saved once = differs from the defaults written on install.
				'done'  => get_option( \Seatora\Settings::OPTION ) != \Seatora\Settings::defaults(), // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- array comparison, key order may differ.
			),
			array(
				'label' => __( 'Add your menu items', 'seatora' ),
				'url'   => admin_url( 'edit.php?post_type=' . \Seatora\Menu\Menu_Item::POST_TYPE ),
				'done'  => ! empty( $items->publish ),
			),
			array(
				'label' => __( 'Add your tables', 'seatora' ),
				'url'   => Floor_Page::url(),
				'done'  => $tables > 0,
			),
			array(
				'label' => __( 'Add a WordPress account for each staff member with their Seatora role', 'seatora' ),
				'url'   => admin_url( 'admin.php?page=' . Staff_Profile::PAGE_SLUG ),
				'done'  => ! empty( $staff ),
			),
		);
	}
}
