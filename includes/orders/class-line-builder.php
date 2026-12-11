<?php
/**
 * Builds an order line from a menu item and the guest's choices, enforcing
 * variation and add-on rules, and snapshotting names and prices.
 *
 * @package Seatora
 */

namespace Seatora\Orders;

use Seatora\Menu\Menu_Item;
use Seatora\Money;

defined( 'ABSPATH' ) || exit;

/**
 * Order line builder.
 */
final class Line_Builder {

	const MAX_QUANTITY = 99;

	/**
	 * Build a line.
	 *
	 * @param int      $menu_item_id Menu item id.
	 * @param string   $variation_id Variation id ('' if none).
	 * @param string[] $option_ids   Chosen add-on option ids.
	 * @param int      $quantity     Quantity.
	 * @param string   $note         Kitchen note.
	 * @return array|\WP_Error Line data.
	 */
	public static function build( $menu_item_id, $variation_id, array $option_ids, $quantity, $note = '' ) {
		$post = get_post( (int) $menu_item_id );
		if ( ! $post || Menu_Item::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'seatora_item_not_found', __( 'This menu item is not available.', 'seatora' ), array( 'status' => 404 ) );
		}
		if ( Menu_Item::is_sold_out( $post->ID ) ) {
			/* translators: %s: item name. */
			return new \WP_Error( 'seatora_sold_out', sprintf( __( '%s is sold out today.', 'seatora' ), get_the_title( $post ) ), array( 'status' => 409 ) );
		}

		$data      = Menu_Item::get_data( $post->ID );
		$price     = (float) $data['price'];
		$variation = null;

		if ( $data['variations'] ) {
			foreach ( $data['variations'] as $v ) {
				if ( $v['id'] === $variation_id ) {
					$variation = $v;
				}
			}
			if ( ! $variation ) {
				return new \WP_Error( 'seatora_variation_required', __( 'Choose a variation (e.g. size) for this item.', 'seatora' ), array( 'status' => 400 ) );
			}
			$price = (float) $variation['price'];
		}

		$option_ids = array_values( array_unique( array_map( 'strval', $option_ids ) ) );
		$known      = array();
		$addons     = array();

		foreach ( $data['addon_groups'] as $group ) {
			$picked = array();
			foreach ( $group['options'] as $opt ) {
				$known[ $opt['id'] ] = true;
				if ( in_array( $opt['id'], $option_ids, true ) ) {
					$picked[] = $opt;
				}
			}
			$count = count( $picked );
			if ( $count < (int) $group['min'] || ( (int) $group['max'] > 0 && $count > (int) $group['max'] ) ) {
				return new \WP_Error(
					'seatora_addon_rule',
					/* translators: %s: add-on group name. */
					sprintf( __( 'Check the choices for "%s".', 'seatora' ), $group['name'] ),
					array(
						'status' => 400,
						'group'  => $group['id'],
					)
				);
			}
			foreach ( $picked as $opt ) {
				$addons[] = array(
					'group_id'  => $group['id'],
					'group'     => $group['name'],
					'option_id' => $opt['id'],
					'name'      => $opt['name'],
					'price'     => $opt['price'],
				);
				$price   += (float) $opt['price'];
			}
		}//end foreach

		foreach ( $option_ids as $id ) {
			if ( ! isset( $known[ $id ] ) ) {
				return new \WP_Error( 'seatora_addon_unknown', __( 'An add-on is no longer available. Pick the choices again.', 'seatora' ), array( 'status' => 400 ) );
			}
		}

		$quantity = min( self::MAX_QUANTITY, max( 1, (int) $quantity ) );
		$unit     = Money::normalize( $price );

		return array(
			'menu_item_id'   => (int) $post->ID,
			'name'           => mb_substr( get_the_title( $post ), 0, 150 ),
			'variation_id'   => $variation ? $variation['id'] : '',
			'variation_name' => $variation ? $variation['name'] : '',
			'addons'         => $addons,
			'unit_price'     => $unit,
			'quantity'       => $quantity,
			'line_total'     => Money::normalize( (float) $unit * $quantity ),
			'note'           => mb_substr( sanitize_text_field( (string) $note ), 0, 255 ),
		);
	}
}
