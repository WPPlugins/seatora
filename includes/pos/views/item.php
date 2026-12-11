<?php
/**
 * POS: choose the variation, add-ons, quantity and note of a menu item (when it has choices).
 *
 * @package Seatora
 */

use Seatora\Menu\Menu_Item;
use Seatora\Orders\Orders;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::get( absint( Pos::arg( 'order' ) ) );
$seatora_post  = get_post( absint( Pos::arg( 'menu_item' ) ) );
if ( ! $seatora_order || ! $seatora_post || Menu_Item::POST_TYPE !== $seatora_post->post_type ) {
	Pos::view( 'floor' );
	return;
}
$seatora_item = Menu_Item::to_array( $seatora_post );

/**
 * "Pick 2", "Optional, up to 3"…
 *
 * @param array $seatora_g Add-on group (min, max).
 * @return string
 */
$seatora_rule = function ( $seatora_g ) {
	if ( $seatora_g['min'] > 0 && $seatora_g['max'] > 0 && $seatora_g['min'] === $seatora_g['max'] ) {
		/* translators: %d: number of choices. */
		return sprintf( __( 'Pick %d', 'seatora' ), $seatora_g['min'] );
	}
	if ( $seatora_g['min'] > 0 && $seatora_g['max'] > 0 ) {
		/* translators: 1: minimum, 2: maximum. */
		return sprintf( __( 'Pick %1$d–%2$d', 'seatora' ), $seatora_g['min'], $seatora_g['max'] );
	}
	if ( $seatora_g['min'] > 0 ) {
		/* translators: %d: minimum. */
		return sprintf( __( 'Pick at least %d', 'seatora' ), $seatora_g['min'] );
	}
	if ( $seatora_g['max'] > 0 ) {
		/* translators: %d: maximum. */
		return sprintf( __( 'Optional, up to %d', 'seatora' ), $seatora_g['max'] );
	}
	return __( 'Optional', 'seatora' );
};

Pos::head( $seatora_item['name'], Pos::order_url( $seatora_order->id ), __( 'Order', 'seatora' ) );
Pos::form(
	'add_item',
	array(
		'order_id'     => $seatora_order->id,
		'menu_item_id' => $seatora_item['id'],
	),
	array( 'next' => Pos::order_url( $seatora_order->id ) )
);
?>
	<?php if ( $seatora_item['description'] ) : ?>
		<p class="seatora-muted"><?php echo esc_html( $seatora_item['description'] ); ?></p>
	<?php endif; ?>

	<?php if ( $seatora_item['variations'] ) : ?>
		<fieldset class="seatora-choices">
			<legend><?php esc_html_e( 'Choose one', 'seatora' ); ?> <small><?php esc_html_e( 'Required', 'seatora' ); ?></small></legend>
			<?php foreach ( $seatora_item['variations'] as $seatora_v ) : ?>
				<label class="seatora-choice">
					<input type="radio" name="variation_id" value="<?php echo esc_attr( $seatora_v['id'] ); ?>" required<?php checked( 1, count( $seatora_item['variations'] ) ); ?> />
					<span class="seatora-choice__name"><?php echo esc_html( $seatora_v['name'] ); ?></span>
					<span class="seatora-choice__price"><?php echo esc_html( Pos::money( $seatora_v['price'] ) ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endif; ?>

	<?php foreach ( $seatora_item['addon_groups'] as $seatora_g ) : ?>
		<fieldset class="seatora-choices">
			<legend><?php echo esc_html( $seatora_g['name'] ); ?> <small><?php echo esc_html( $seatora_rule( $seatora_g ) ); ?></small></legend>
			<?php foreach ( $seatora_g['options'] as $seatora_o ) : ?>
				<label class="seatora-choice">
					<input type="<?php echo 1 === (int) $seatora_g['max'] ? 'radio' : 'checkbox'; ?>" name="<?php echo 1 === (int) $seatora_g['max'] ? 'option_ids[' . esc_attr( $seatora_g['id'] ) . ']' : 'option_ids[]'; ?>" value="<?php echo esc_attr( $seatora_o['id'] ); ?>" />
					<span class="seatora-choice__name"><?php echo esc_html( $seatora_o['name'] ); ?></span>
					<span class="seatora-choice__price"><?php echo (float) $seatora_o['price'] > 0 ? esc_html( '+' . Pos::money( $seatora_o['price'] ) ) : esc_html__( 'Free', 'seatora' ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>

	<div class="seatora-grid">
		<p class="seatora-field">
			<label for="seatora-item-qty"><?php esc_html_e( 'Quantity', 'seatora' ); ?></label>
			<input type="number" id="seatora-item-qty" name="quantity" min="1" max="99" value="1" required />
		</p>
		<p class="seatora-field is-full">
			<label for="seatora-item-note"><?php esc_html_e( 'Note for the kitchen', 'seatora' ); ?></label>
			<input type="text" id="seatora-item-note" name="note" maxlength="255" placeholder="<?php esc_attr_e( 'e.g. less spicy, no onion', 'seatora' ); ?>" />
		</p>
	</div>
	<div class="seatora-actions">
		<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Add to order', 'seatora' ); ?></button>
	</div>
</form>
