<?php
/**
 * Admin: the kitchen display, rendered by PHP.
 *
 * Open tickets, item progress, "all ready", a sold-out list. Every action is a plain form post
 * (it works without JavaScript); assets/js/kitchen.js only keeps the page fresh, runs the timers
 * and plays the new-ticket sound.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Audit_Log;
use Seatora\Menu\Menu_Item;
use Seatora\Orders\Orders;
use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Kitchen screen.
 */
final class Kitchen_Page {

	const NONCE = 'seatora_kitchen';

	/** Item status the kitchen moves to when a line is tapped. */
	const NEXT = array(
		'pending' => 'cooking',
		'cooking' => 'ready',
		'ready'   => 'cooking',
	);

	/** Minutes before a ticket timer turns yellow / red. */
	const WARN_MINUTES = 10;
	const LATE_MINUTES = 20;

	/** Refresh interval of the live page. */
	const POLL_MS = 4000;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_seatora_kitchen_item', array( __CLASS__, 'handle_item' ) );
		add_action( 'admin_post_seatora_kitchen_bump', array( __CLASS__, 'handle_bump' ) );
		add_action( 'admin_post_seatora_kitchen_soldout', array( __CLASS__, 'handle_soldout' ) );
		add_action( 'wp_ajax_seatora_kitchen_tickets', array( __CLASS__, 'ajax_tickets' ) );
	}

	/**
	 * Kitchen page URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Staff_App_Page::KITCHEN ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Labels of the three item statuses.
	 *
	 * @return array<string,string>
	 */
	private static function status_labels() {
		return array(
			'pending' => __( 'New', 'seatora' ),
			'cooking' => __( 'Cooking', 'seatora' ),
			'ready'   => __( 'Ready', 'seatora' ),
		);
	}

	// Actions.

	/**
	 * Move one line to the next status.
	 *
	 * @param int    $order_id Order.
	 * @param int    $item_id  Line.
	 * @param string $status   New status (pending, cooking or ready).
	 * @return true|\WP_Error
	 */
	public static function do_item( $order_id, $item_id, $status ) {
		if ( ! current_user_can( Roles::USE_KITCHEN ) ) {
			return new \WP_Error( 'seatora_forbidden', __( 'You are not allowed to do this.', 'seatora' ) );
		}
		if ( ! in_array( $status, array_keys( self::NEXT ), true ) ) {
			return new \WP_Error( 'seatora_bad_status', __( 'Unknown status.', 'seatora' ) );
		}
		return Orders::set_item_status( (int) $order_id, (int) $item_id, $status );
	}

	/**
	 * Mark a whole ticket (one order round) ready.
	 *
	 * @param int $order_id Order.
	 * @param int $round    Round.
	 * @return int|\WP_Error Lines changed.
	 */
	public static function do_bump( $order_id, $round ) {
		if ( ! current_user_can( Roles::USE_KITCHEN ) ) {
			return new \WP_Error( 'seatora_forbidden', __( 'You are not allowed to do this.', 'seatora' ) );
		}
		return Orders::bump_round( (int) $order_id, (int) $round );
	}

	/**
	 * Common check for a form post: kitchen (or POS) staff only. Each handler checks the nonce itself.
	 */
	private static function guard() {
		if ( ! current_user_can( Roles::USE_KITCHEN ) && ! current_user_can( Roles::USE_POS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
	}

	/**
	 * Answer a form post: fresh tickets as JSON for the live page, otherwise back to the screen.
	 *
	 * @param mixed  $result Result (WP_Error on failure).
	 * @param bool   $ajax   Posted by the live page's script (answer JSON).
	 * @param string $view   Screen to return to ('' = tickets).
	 */
	private static function respond( $result, $ajax, $view = '' ) {
		if ( $ajax ) {
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}
			wp_send_json_success( self::payload() );
		}
		$args = array();
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		if ( is_wp_error( $result ) ) {
			$args['seatora_error'] = rawurlencode( $result->get_error_message() );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Form post: tap a line.
	 */
	public static function handle_item() {
		self::guard();
		check_admin_referer( self::NONCE );
		$ajax   = ! empty( $_POST['ajax'] );
		$order  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$item   = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		self::respond( self::do_item( $order, $item, $status ), $ajax );
	}

	/**
	 * Form post: "All ready" on a ticket.
	 */
	public static function handle_bump() {
		self::guard();
		check_admin_referer( self::NONCE );
		$ajax  = ! empty( $_POST['ajax'] );
		$order = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$round = isset( $_POST['round'] ) ? absint( $_POST['round'] ) : 0;
		self::respond( self::do_bump( $order, $round ), $ajax );
	}

	/**
	 * Form post: mark a menu item sold out (or available again).
	 */
	public static function handle_soldout() {
		self::guard();
		check_admin_referer( self::NONCE );
		$ajax     = ! empty( $_POST['ajax'] );
		$id       = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$sold_out = ! empty( $_POST['sold_out'] );
		$post     = get_post( $id );
		if ( ! $post || Menu_Item::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			self::respond( new \WP_Error( 'seatora_not_found', __( 'Menu item not found.', 'seatora' ) ), $ajax, 'soldout' );
		}
		Menu_Item::set_sold_out( $id, $sold_out );
		Audit_Log::add(
			$sold_out ? 'item_sold_out' : 'item_available',
			array(
				'user_id'     => get_current_user_id(),
				'object_type' => 'menu_item',
				'object_id'   => $id,
			)
		);
		self::respond( true, $ajax, 'soldout' );
	}

	/**
	 * Ajax: the current tickets (the live page polls this).
	 */
	public static function ajax_tickets() {
		check_ajax_referer( self::NONCE, '_wpnonce' );
		if ( ! current_user_can( Roles::USE_KITCHEN ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'seatora' ) ), 403 );
		}
		wp_send_json_success( self::payload() );
	}

	/**
	 * Everything the live page needs after a change: the tickets HTML, a title and the server clock.
	 *
	 * @return array
	 */
	private static function payload() {
		$tickets = Orders::kitchen_tickets();
		$html    = self::tickets_html( $tickets );
		return array(
			'html'  => $html,
			'hash'  => md5( $html ),
			'title' => self::title( count( self::cooking( $tickets ) ) ),
			'now'   => time(),
		);
	}

	// Rendering.

	/**
	 * Tickets that still have something to cook.
	 *
	 * @param array[] $tickets Tickets.
	 * @return array[]
	 */
	private static function cooking( array $tickets ) {
		return array_values(
			array_filter(
				$tickets,
				function ( $t ) {
					foreach ( $t['items'] as $item ) {
						if ( 'ready' !== $item['status'] ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * "3 tickets cooking".
	 *
	 * @param int $count Tickets.
	 * @return string
	 */
	private static function title( $count ) {
		/* translators: %d: number of tickets. */
		return sprintf( _n( '%d ticket cooking', '%d tickets cooking', $count, 'seatora' ), $count );
	}

	/**
	 * "Table T1 · #12" or "Takeaway #3 · Name".
	 *
	 * @param array $t Ticket.
	 * @return string
	 */
	private static function ticket_title( array $t ) {
		if ( 'takeaway' === $t['type'] || '' === $t['table_name'] ) {
			if ( '' !== (string) $t['customer_name'] ) {
				/* translators: 1: order number, 2: customer name. */
				return sprintf( __( 'Takeaway #%1$d · %2$s', 'seatora' ), $t['number'], $t['customer_name'] );
			}
			/* translators: %d: order number. */
			return sprintf( __( 'Takeaway #%d', 'seatora' ), $t['number'] );
		}
		/* translators: 1: table name, 2: order number. */
		return sprintf( __( 'Table %1$s · #%2$d', 'seatora' ), $t['table_name'], $t['number'] );
	}

	/**
	 * The ticket grids as HTML (for the live page's JSON).
	 *
	 * @param array[] $tickets Tickets from Orders::kitchen_tickets().
	 * @return string HTML.
	 */
	public static function tickets_html( array $tickets ) {
		ob_start();
		self::tickets( $tickets );
		return (string) ob_get_clean();
	}

	/**
	 * Print the ticket grids: cooking first, then "ready, waiting for pickup".
	 *
	 * @param array[] $tickets Tickets from Orders::kitchen_tickets().
	 */
	public static function tickets( array $tickets ) {
		$cooking      = self::cooking( $tickets );
		$cooking_keys = wp_list_pluck( $cooking, 'key' );
		$ready        = array_values(
			array_filter(
				$tickets,
				function ( $t ) use ( $cooking_keys ) {
					return ! in_array( $t['key'], $cooking_keys, true );
				}
			)
		);
		$nonce        = wp_create_nonce( self::NONCE );
		if ( ! $cooking ) :
			?>
			<p class="seatora-empty seatora-kds__empty"><?php esc_html_e( 'No orders to cook. New tickets appear here automatically.', 'seatora' ); ?></p>
		<?php else : ?>
			<div class="seatora-kds__grid">
				<?php
				foreach ( $cooking as $ticket ) {
					self::ticket( $ticket, $nonce );
				}
				?>
			</div>
		<?php endif; ?>
		<?php if ( $ready ) : ?>
			<h2 class="seatora-kds__heading"><?php esc_html_e( 'Ready — waiting for pickup', 'seatora' ); ?></h2>
			<div class="seatora-kds__grid is-ready">
				<?php
				foreach ( $ready as $ticket ) {
					self::ticket( $ticket, $nonce );
				}
				?>
			</div>
			<?php
		endif;
	}

	/**
	 * One ticket.
	 *
	 * @param array  $t     Ticket.
	 * @param string $nonce Nonce for the forms.
	 */
	private static function ticket( array $t, $nonce ) {
		$labels    = self::status_labels();
		$all_ready = true;
		$count     = 0;
		foreach ( $t['items'] as $item ) {
			$count += (int) $item['quantity'];
			if ( 'ready' !== $item['status'] ) {
				$all_ready = false;
			}
		}
		$post = admin_url( 'admin-post.php' );
		?>
		<article class="seatora-kds__ticket<?php echo $all_ready ? ' is-ready' : ''; ?>" data-key="<?php echo esc_attr( $t['key'] ); ?>">
			<header>
				<div>
					<strong><?php echo esc_html( self::ticket_title( $t ) ); ?></strong>
					<small>
						<?php
						if ( $t['round'] > 1 ) {
							/* translators: %d: round number. */
							echo esc_html( sprintf( __( 'Round %d ·', 'seatora' ), $t['round'] ) ) . ' ';
						}
						/* translators: %d: number of items. */
						echo esc_html( sprintf( _n( '%d item', '%d items', $count, 'seatora' ), $count ) );
						if ( 'paid' === $t['order_status'] ) {
							echo ' · ' . esc_html__( 'Paid', 'seatora' );
						}
						?>
					</small>
				</div>
				<time class="seatora-kds__timer" data-since="<?php echo esc_attr( $t['sent_at'] ); ?>">0:00</time>
			</header>
			<ul>
				<?php foreach ( $t['items'] as $item ) : ?>
					<li>
						<form method="post" action="<?php echo esc_url( $post ); ?>" data-seatora-live>
							<input type="hidden" name="action" value="seatora_kitchen_item" />
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>" />
							<input type="hidden" name="order_id" value="<?php echo esc_attr( $t['order_id'] ); ?>" />
							<input type="hidden" name="item_id" value="<?php echo esc_attr( $item['id'] ); ?>" />
							<input type="hidden" name="status" value="<?php echo esc_attr( self::NEXT[ $item['status'] ] ); ?>" />
							<?php
							/* translators: 1: item, 2: current status. */
							$aria = sprintf( __( '%1$s — %2$s. Tap to change.', 'seatora' ), $item['name'], $labels[ $item['status'] ] );
							?>
							<button type="submit" class="seatora-kds__item is-<?php echo esc_attr( $item['status'] ); ?>" aria-label="<?php echo esc_attr( $aria ); ?>">
								<span class="seatora-kds__qty"><?php echo esc_html( $item['quantity'] ); ?>×</span>
								<span class="seatora-kds__what">
									<span class="seatora-kds__name"><?php echo esc_html( $item['name'] ); ?></span>
									<?php if ( ! empty( $item['variation_name'] ) ) : ?>
										<span class="seatora-kds__sub"><?php echo esc_html( $item['variation_name'] ); ?></span>
									<?php endif; ?>
									<?php foreach ( $item['addons'] as $addon ) : ?>
										<span class="seatora-kds__sub">+ <?php echo esc_html( $addon['name'] ); ?></span>
									<?php endforeach; ?>
									<?php if ( ! empty( $item['note'] ) ) : ?>
										<span class="seatora-kds__note"><?php echo esc_html( $item['note'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="seatora-kds__chip is-<?php echo esc_attr( $item['status'] ); ?>"><?php echo esc_html( $labels[ $item['status'] ] ); ?></span>
							</button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $all_ready ) : ?>
				<footer>
					<form method="post" action="<?php echo esc_url( $post ); ?>" data-seatora-live>
						<input type="hidden" name="action" value="seatora_kitchen_bump" />
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>" />
						<input type="hidden" name="order_id" value="<?php echo esc_attr( $t['order_id'] ); ?>" />
						<input type="hidden" name="round" value="<?php echo esc_attr( $t['round'] ); ?>" />
						<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'All ready ✓', 'seatora' ); ?></button>
					</form>
				</footer>
			<?php endif; ?>
		</article>
		<?php
	}

	/**
	 * Render the screen (tickets, or the sold-out list with ?view=soldout).
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only query args.
		$view  = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : '';
		$error = isset( $_GET['seatora_error'] ) ? sanitize_text_field( wp_unslash( $_GET['seatora_error'] ) ) : '';
		// phpcs:enable
		?>
		<div class="seatora-shell is-kitchen">
			<?php Staff_App_Page::topbar( 'kitchen' ); ?>
			<?php if ( 'soldout' === $view ) : ?>
				<?php self::render_soldout( $error ); ?>
			<?php else : ?>
				<?php self::render_tickets( $error ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The live ticket screen.
	 *
	 * @param string $error Error from the last form post.
	 */
	private static function render_tickets( $error ) {
		$tickets = Orders::kitchen_tickets();
		$data    = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( self::NONCE ),
			'poll'  => self::POLL_MS,
			'now'   => time(),
			'warn'  => self::WARN_MINUTES,
			'late'  => self::LATE_MINUTES,
		);
		wp_enqueue_script( 'seatora-kitchen' );
		?>
		<div class="seatora-offline" id="seatora-kds-offline" role="alert" hidden>
			<?php esc_html_e( 'Cannot reach the server. Check the internet connection or log in again.', 'seatora' ); ?>
			<a class="seatora-relogin" href="<?php echo esc_url( wp_login_url( self::url() ) ); ?>"><?php esc_html_e( 'Log in', 'seatora' ); ?></a>
		</div>
		<main class="seatora-kds" id="seatora-kds"
			data-ajax="<?php echo esc_url( $data['ajax'] ); ?>"
			data-nonce="<?php echo esc_attr( $data['nonce'] ); ?>"
			data-poll="<?php echo esc_attr( $data['poll'] ); ?>"
			data-now="<?php echo esc_attr( $data['now'] ); ?>"
			data-warn="<?php echo esc_attr( $data['warn'] ); ?>"
			data-late="<?php echo esc_attr( $data['late'] ); ?>"
			<?php /* translators: Kitchen timer for tickets older than an hour. %1$s: hours, %2$s: minutes (two digits). */ ?>
			data-fmt-hours="<?php echo esc_attr__( '%1$sh %2$sm', 'seatora' ); ?>"
			<?php /* translators: Kitchen timer for tickets older than a day. %1$s: days, %2$s: hours. */ ?>
			data-fmt-days="<?php echo esc_attr__( '%1$sd %2$sh', 'seatora' ); ?>">
			<div class="seatora-kds__bar">
				<h1 id="seatora-kds-title"><?php echo esc_html( self::title( count( self::cooking( $tickets ) ) ) ); ?></h1>
				<div class="seatora-kds__tools">
					<a class="seatora-btn" href="<?php echo esc_url( self::url( array( 'view' => 'soldout' ) ) ); ?>"><?php esc_html_e( 'Sold out…', 'seatora' ); ?></a>
					<button type="button" class="seatora-btn" id="seatora-kds-sound" aria-pressed="true" data-on="<?php echo esc_attr__( '🔔 Sound on', 'seatora' ); ?>" data-off="<?php echo esc_attr__( '🔕 Sound off', 'seatora' ); ?>"><?php esc_html_e( '🔔 Sound on', 'seatora' ); ?></button>
				</div>
			</div>
			<?php if ( '' !== $error ) : ?>
				<div class="seatora-toast" role="alert"><?php echo esc_html( $error ); ?></div>
			<?php endif; ?>
			<div class="seatora-toast" id="seatora-kds-error" role="alert" hidden></div>
			<div id="seatora-kds-live"><?php self::tickets( $tickets ); ?></div>
		</main>
		<?php
	}

	/**
	 * The sold-out list: tap an item to mark it sold out for today.
	 *
	 * @param string $error Error from the last form post.
	 */
	private static function render_soldout( $error ) {
		$items = Menu_Item::payload()['items'];
		$nonce = wp_create_nonce( self::NONCE );
		$post  = admin_url( 'admin-post.php' );
		?>
		<main class="seatora-kds">
			<div class="seatora-kds__bar">
				<h1><?php esc_html_e( 'Sold out today', 'seatora' ); ?></h1>
				<div class="seatora-kds__tools">
					<a class="seatora-btn" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( '← Back to tickets', 'seatora' ); ?></a>
				</div>
			</div>
			<?php if ( '' !== $error ) : ?>
				<div class="seatora-toast" role="alert"><?php echo esc_html( $error ); ?></div>
			<?php endif; ?>
			<p class="seatora-muted"><?php esc_html_e( 'Tap an item to mark it sold out. The POS updates right away; it resets tomorrow.', 'seatora' ); ?></p>
			<div class="seatora-kds__soldout">
				<?php foreach ( $items as $item ) : ?>
					<form method="post" action="<?php echo esc_url( $post ); ?>">
						<input type="hidden" name="action" value="seatora_kitchen_soldout" />
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>" />
						<input type="hidden" name="item_id" value="<?php echo esc_attr( $item['id'] ); ?>" />
						<input type="hidden" name="sold_out" value="<?php echo $item['sold_out'] ? '0' : '1'; ?>" />
						<button type="submit" class="seatora-choice<?php echo $item['sold_out'] ? ' is-on' : ''; ?>" aria-pressed="<?php echo $item['sold_out'] ? 'true' : 'false'; ?>">
							<span><?php echo esc_html( $item['name'] ); ?></span>
							<span><?php echo $item['sold_out'] ? esc_html__( 'Sold out', 'seatora' ) : esc_html__( 'Available', 'seatora' ); ?></span>
						</button>
					</form>
				<?php endforeach; ?>
			</div>
		</main>
		<?php
	}
}
