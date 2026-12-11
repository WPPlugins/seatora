<?php
/**
 * POS: one order: the menu on the left, the ticket (lines, totals, actions) on the right.
 *
 * Both are page regions: forms here are "live", so a tap changes the ticket without a reload.
 *
 * @package Seatora
 */

use Seatora\Menu\Menu_Item;
use Seatora\Orders\Orders;
use Seatora\Pos\Pos;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::to_array( absint( Pos::arg( 'id' ) ) );
if ( ! $seatora_order ) {
	Pos::view( 'floor' );
	return;
}
$seatora_oid        = $seatora_order['id'];
$seatora_closed     = ! in_array( $seatora_order['status'], array( 'open', 'billed' ), true );
$seatora_is_manager = current_user_can( Roles::VOID_ITEMS );
$seatora_live       = array_filter(
	$seatora_order['items'],
	function ( $seatora_i ) {
		return 'void' !== $seatora_i['status'];
	}
);
$seatora_unsent     = 0;
$seatora_last_round = 0;
foreach ( $seatora_order['items'] as $seatora_i ) {
	if ( 'new' === $seatora_i['status'] ) {
		$seatora_unsent += $seatora_i['quantity'];
	}
	$seatora_last_round = max( $seatora_last_round, $seatora_i['round'] );
}
$seatora_status_label = array(
	'new'     => __( 'Not sent', 'seatora' ),
	'pending' => __( 'In kitchen', 'seatora' ),
	'cooking' => __( 'Cooking', 'seatora' ),
	'ready'   => __( 'Ready', 'seatora' ),
	'served'  => __( 'Served', 'seatora' ),
	'void'    => __( 'Void', 'seatora' ),
);
$seatora_link         = function ( $seatora_view, array $seatora_more = array() ) use ( $seatora_oid ) {
	return Pos::url(
		array_merge(
			array(
				'view'  => $seatora_view,
				'order' => $seatora_oid,
			),
			$seatora_more
		)
	);
};
?>
<div class="seatora-order<?php echo $seatora_closed ? ' is-closed' : ''; ?>">
	<?php if ( ! $seatora_closed ) : ?>
		<?php
		$seatora_menu = Menu_Item::payload();
		$seatora_cat  = absint( Pos::arg( 'cat' ) );
		?>
		<section class="seatora-menu" data-region="menu" aria-label="<?php esc_attr_e( 'Menu', 'seatora' ); ?>">
			<input type="search" class="seatora-search" data-filter="#seatora-items" placeholder="<?php esc_attr_e( 'Search menu…', 'seatora' ); ?>" aria-label="<?php esc_attr_e( 'Search menu', 'seatora' ); ?>" />
			<nav class="seatora-tabs is-scroll" aria-label="<?php esc_attr_e( 'Categories', 'seatora' ); ?>">
				<a class="seatora-tab<?php echo ! $seatora_cat ? ' is-active' : ''; ?>" data-live href="<?php echo esc_url( Pos::order_url( $seatora_oid ) ); ?>"><?php esc_html_e( 'All', 'seatora' ); ?></a>
				<?php foreach ( $seatora_menu['categories'] as $seatora_c ) : ?>
					<a class="seatora-tab<?php echo (int) $seatora_c['id'] === $seatora_cat ? ' is-active' : ''; ?>" data-live href="<?php echo esc_url( add_query_arg( 'cat', $seatora_c['id'], Pos::order_url( $seatora_oid ) ) ); ?>"><?php echo esc_html( $seatora_c['name'] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="seatora-items" id="seatora-items">
				<?php foreach ( $seatora_menu['items'] as $seatora_item ) : ?>
					<?php
					if ( $seatora_cat && ! in_array( $seatora_cat, $seatora_item['category_ids'], true ) ) {
						continue;
					}
					if ( $seatora_item['sold_out'] ) {
						$seatora_price = __( 'Sold out', 'seatora' );
					} elseif ( $seatora_item['display_price']['from'] ) {
						/* translators: %s: lowest price. */
						$seatora_price = sprintf( __( 'from %s', 'seatora' ), Pos::money( $seatora_item['display_price']['amount'] ) );
					} else {
						$seatora_price = Pos::money( $seatora_item['display_price']['amount'] );
					}
					$seatora_needs_choice = $seatora_item['variations'] || $seatora_item['addon_groups'];
					?>
					<div data-name="<?php echo esc_attr( $seatora_item['name'] ); ?>">
						<?php if ( $seatora_item['sold_out'] ) : ?>
							<span class="seatora-item is-sold-out"><span class="seatora-item__name"><?php echo esc_html( $seatora_item['name'] ); ?></span><span class="seatora-item__price"><?php echo esc_html( $seatora_price ); ?></span></span>
						<?php elseif ( $seatora_needs_choice ) : ?>
							<a class="seatora-item" href="<?php echo esc_url( $seatora_link( 'item', array( 'menu_item' => $seatora_item['id'] ) ) ); ?>"><span class="seatora-item__name"><?php echo esc_html( $seatora_item['name'] ); ?></span><span class="seatora-item__price"><?php echo esc_html( $seatora_price ); ?></span></a>
						<?php else : ?>
							<?php
							Pos::form(
								'add_item',
								array(
									'order_id'     => $seatora_oid,
									'menu_item_id' => $seatora_item['id'],
									'quantity'     => 1,
								),
								array( 'live' => true )
							);
							?>
								<button type="submit" class="seatora-item"><span class="seatora-item__name"><?php echo esc_html( $seatora_item['name'] ); ?></span><span class="seatora-item__price"><?php echo esc_html( $seatora_price ); ?></span></button>
							</form>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<section class="seatora-ticket" data-region="ticket" data-poll="4000" aria-label="<?php esc_attr_e( 'Order', 'seatora' ); ?>">
		<header class="seatora-ticket__head">
			<a class="seatora-btn" href="<?php echo esc_url( Pos::url() ); ?>">← <?php esc_html_e( 'Floor', 'seatora' ); ?></a>
			<div class="seatora-ticket__title">
				<strong><?php echo esc_html( Pos::order_title( $seatora_order ) ); ?></strong>
				<?php if ( $seatora_order['customer'] ) : ?>
					<span class="seatora-ticket__customer">
						<?php echo esc_html( $seatora_order['customer']['name'] ? $seatora_order['customer']['name'] : $seatora_order['customer']['phone'] ); ?>
						<?php
						if ( $seatora_order['customer']['visits'] > 0 ) {
							/* translators: %d: number of earlier visits. */
							echo ' · ' . esc_html( sprintf( _n( '%d visit', '%d visits', $seatora_order['customer']['visits'], 'seatora' ), $seatora_order['customer']['visits'] ) );
						}
						?>
					</span>
				<?php endif; ?>
				<small>
					<?php
					if ( $seatora_order['guests'] > 0 ) {
						/* translators: %d: guests. */
						echo esc_html( sprintf( _n( '%d guest', '%d guests', $seatora_order['guests'], 'seatora' ), $seatora_order['guests'] ) );
					}
					$seatora_state = array(
						'billed'    => __( 'Bill printed', 'seatora' ),
						'paid'      => __( 'Paid', 'seatora' ),
						'cancelled' => __( 'Cancelled', 'seatora' ),
					);
					if ( isset( $seatora_state[ $seatora_order['status'] ] ) ) {
						echo ' · ' . esc_html( $seatora_state[ $seatora_order['status'] ] );
					}
					?>
				</small>
			</div>
			<?php if ( ! $seatora_closed ) : ?>
				<details class="seatora-more">
					<summary class="seatora-btn"><?php esc_html_e( 'More', 'seatora' ); ?> ▾</summary>
					<div class="seatora-more__menu">
						<a class="seatora-more__item" href="<?php echo esc_url( $seatora_link( 'customer' ) ); ?>"><?php echo $seatora_order['customer'] ? esc_html__( 'Change customer', 'seatora' ) : esc_html__( 'Add customer (phone)', 'seatora' ); ?></a>
						<?php if ( $seatora_is_manager ) : ?>
							<a class="seatora-more__item" href="<?php echo esc_url( $seatora_link( 'discount' ) ); ?>"><?php esc_html_e( 'Discount', 'seatora' ); ?></a>
						<?php endif; ?>
						<a class="seatora-more__item" href="<?php echo esc_url( $seatora_link( 'move' ) ); ?>"><?php esc_html_e( 'Move to another table', 'seatora' ); ?></a>
						<a class="seatora-more__item" href="<?php echo esc_url( $seatora_link( 'merge' ) ); ?>"><?php esc_html_e( 'Merge another order', 'seatora' ); ?></a>
						<?php if ( $seatora_last_round > 0 ) : ?>
							<a class="seatora-more__item" href="
							<?php
							echo esc_url(
								Pos::url(
									array(
										'view'  => 'receipt',
										'id'    => $seatora_oid,
										'type'  => 'kitchen',
										'round' => $seatora_last_round,
									)
								)
							);
							?>
																"><?php esc_html_e( 'Reprint last kitchen ticket', 'seatora' ); ?></a>
						<?php endif; ?>
						<?php if ( $seatora_is_manager ) : ?>
							<a class="seatora-more__item is-danger" href="<?php echo esc_url( $seatora_link( 'cancel' ) ); ?>"><?php esc_html_e( 'Cancel order', 'seatora' ); ?></a>
						<?php endif; ?>
					</div>
				</details>
			<?php endif; ?>
		</header>

		<ul class="seatora-lines">
			<?php if ( ! $seatora_order['items'] ) : ?>
				<li class="seatora-empty"><?php esc_html_e( 'Tap menu items to add them.', 'seatora' ); ?></li>
			<?php endif; ?>
			<?php foreach ( $seatora_order['items'] as $seatora_item ) : ?>
				<li class="seatora-line is-<?php echo esc_attr( $seatora_item['status'] ); ?>">
					<div class="seatora-line__main">
						<span class="seatora-line__name">
							<?php echo esc_html( $seatora_item['quantity'] . ' × ' . $seatora_item['name'] ); ?>
							<?php if ( $seatora_item['variation_name'] ) : ?>
								<small> · <?php echo esc_html( $seatora_item['variation_name'] ); ?></small>
							<?php endif; ?>
						</span>
						<span class="seatora-line__price"><?php echo esc_html( Pos::money( $seatora_item['line_total'] ) ); ?></span>
					</div>
					<?php if ( $seatora_item['addons'] ) : ?>
						<div class="seatora-line__sub">+ <?php echo esc_html( implode( ', ', wp_list_pluck( $seatora_item['addons'], 'name' ) ) ); ?></div>
					<?php endif; ?>
					<?php if ( $seatora_item['note'] ) : ?>
						<div class="seatora-line__sub">» <?php echo esc_html( $seatora_item['note'] ); ?></div>
					<?php endif; ?>
					<?php if ( 'void' === $seatora_item['status'] && $seatora_item['void_reason'] ) : ?>
						<div class="seatora-line__sub"><?php echo esc_html( $seatora_item['void_reason'] ); ?></div>
					<?php endif; ?>
					<div class="seatora-line__actions">
						<span class="seatora-status is-<?php echo esc_attr( $seatora_item['status'] ); ?>"><?php echo esc_html( $seatora_status_label[ $seatora_item['status'] ] ); ?></span>
						<?php if ( ! $seatora_closed && 'new' === $seatora_item['status'] ) : ?>
							<?php
							if ( $seatora_item['quantity'] > 1 ) {
								Pos::form(
									'set_quantity',
									array(
										'order_id' => $seatora_oid,
										'item_id'  => $seatora_item['id'],
										'quantity' => $seatora_item['quantity'] - 1,
									),
									array( 'live' => true )
								);
							} else {
								Pos::form(
									'remove_item',
									array(
										'order_id' => $seatora_oid,
										'item_id'  => $seatora_item['id'],
									),
									array( 'live' => true )
								);
							}
							?>
								<button type="submit" class="seatora-btn is-small" aria-label="<?php esc_attr_e( 'One less', 'seatora' ); ?>">−</button>
							</form>
							<?php
							Pos::form(
								'set_quantity',
								array(
									'order_id' => $seatora_oid,
									'item_id'  => $seatora_item['id'],
									'quantity' => $seatora_item['quantity'] + 1,
								),
								array( 'live' => true )
							);
							?>
								<button type="submit" class="seatora-btn is-small" aria-label="<?php esc_attr_e( 'One more', 'seatora' ); ?>"<?php disabled( $seatora_item['quantity'] >= 99 ); ?>>+</button>
							</form>
							<?php
							Pos::form(
								'remove_item',
								array(
									'order_id' => $seatora_oid,
									'item_id'  => $seatora_item['id'],
								),
								array( 'live' => true )
							);
							?>
								<button type="submit" class="seatora-btn is-small is-link"><?php esc_html_e( 'Remove', 'seatora' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( ( ! $seatora_closed || 'paid' === $seatora_order['status'] ) && in_array( $seatora_item['status'], array( 'pending', 'cooking', 'ready' ), true ) ) : ?>
							<?php
							Pos::form(
								'served',
								array(
									'order_id' => $seatora_oid,
									'item_id'  => $seatora_item['id'],
								),
								array( 'live' => true )
							);
							?>
								<button type="submit" class="seatora-btn is-small"><?php esc_html_e( 'Served', 'seatora' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( $seatora_is_manager && ! $seatora_closed && ! in_array( $seatora_item['status'], array( 'new', 'void' ), true ) ) : ?>
							<a class="seatora-btn is-small is-link" href="<?php echo esc_url( $seatora_link( 'void', array( 'item' => $seatora_item['id'] ) ) ); ?>"><?php esc_html_e( 'Void', 'seatora' ); ?></a>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>

		<div class="seatora-totals">
			<div><span><?php esc_html_e( 'Subtotal', 'seatora' ); ?></span><span><?php echo esc_html( Pos::money( $seatora_order['subtotal'] ) ); ?></span></div>
			<?php if ( (float) $seatora_order['discount_total'] > 0 ) : ?>
				<div><span><?php esc_html_e( 'Discount', 'seatora' ); ?></span><span>−<?php echo esc_html( Pos::money( $seatora_order['discount_total'] ) ); ?></span></div>
			<?php endif; ?>
			<?php if ( (float) $seatora_order['service_total'] > 0 ) : ?>
				<div><span><?php esc_html_e( 'Service charge', 'seatora' ); ?></span><span><?php echo esc_html( Pos::money( $seatora_order['service_total'] ) ); ?></span></div>
			<?php endif; ?>
			<?php if ( (float) $seatora_order['tax_total'] > 0 ) : ?>
				<div>
					<span><?php echo esc_html( Settings::get( 'tax_label' ) . ( Settings::get( 'tax_inclusive' ) ? ' ' . __( '(included)', 'seatora' ) : '' ) ); ?></span>
					<span><?php echo esc_html( Pos::money( $seatora_order['tax_total'] ) ); ?></span>
				</div>
			<?php endif; ?>
			<div class="is-total"><span><?php esc_html_e( 'Total', 'seatora' ); ?></span><span><?php echo esc_html( Pos::money( $seatora_order['total'] ) ); ?></span></div>
			<?php if ( (float) $seatora_order['paid_total'] > 0 ) : ?>
				<div><span><?php esc_html_e( 'Paid', 'seatora' ); ?></span><span><?php echo esc_html( Pos::money( $seatora_order['paid_total'] ) ); ?></span></div>
				<?php if ( (float) $seatora_order['due'] > 0 ) : ?>
					<div class="is-total"><span><?php esc_html_e( 'Due', 'seatora' ); ?></span><span><?php echo esc_html( Pos::money( $seatora_order['due'] ) ); ?></span></div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="seatora-ticket__actions">
			<?php if ( $seatora_closed ) : ?>
				<?php if ( 'paid' === $seatora_order['status'] ) : ?>
					<a class="seatora-btn is-big" href="
					<?php
					echo esc_url(
						Pos::url(
							array(
								'view' => 'receipt',
								'id'   => $seatora_oid,
								'type' => 'receipt',
							)
						)
					);
					?>
														"><?php esc_html_e( 'Print receipt', 'seatora' ); ?></a>
				<?php endif; ?>
				<a class="seatora-btn is-primary is-big" href="<?php echo esc_url( Pos::url() ); ?>"><?php esc_html_e( 'Back to floor', 'seatora' ); ?></a>
			<?php else : ?>
				<?php if ( $seatora_unsent > 0 ) : ?>
					<?php Pos::form( 'send', array( 'order_id' => $seatora_oid ), array( 'live' => true ) ); ?>
						<button type="submit" class="seatora-btn is-primary is-big">
							<?php
							/* translators: %d: number of items. */
							echo esc_html( sprintf( _n( 'Send %d item to kitchen', 'Send %d items to kitchen', $seatora_unsent, 'seatora' ), $seatora_unsent ) );
							?>
						</button>
					</form>
				<?php elseif ( $seatora_live ) : ?>
					<?php if ( 'billed' === $seatora_order['status'] ) : ?>
						<a class="seatora-btn is-big" href="
						<?php
						echo esc_url(
							Pos::url(
								array(
									'view' => 'receipt',
									'id'   => $seatora_oid,
									'type' => 'bill',
								)
							)
						);
						?>
															"><?php esc_html_e( 'Reprint bill', 'seatora' ); ?></a>
					<?php else : ?>
						<?php Pos::form( 'bill', array( 'order_id' => $seatora_oid ) ); ?>
							<button type="submit" class="seatora-btn is-big"><?php esc_html_e( 'Print bill', 'seatora' ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( current_user_can( Roles::TAKE_PAYMENT ) ) : ?>
						<a class="seatora-btn is-primary is-big" href="<?php echo esc_url( $seatora_link( 'pay' ) ); ?>"><?php esc_html_e( 'Pay', 'seatora' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</section>
</div>
