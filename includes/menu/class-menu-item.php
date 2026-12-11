<?php
/**
 * Menu item data: price, variations, add-on groups, sold-out state.
 *
 * Variation and add-on option ids are stable strings so orders can refer to
 * them; orders will also snapshot names and prices.
 *
 * @package Seatora
 */

namespace Seatora\Menu;

use Seatora\Money;

defined( 'ABSPATH' ) || exit;

/**
 * Menu item repository.
 */
final class Menu_Item {

	const POST_TYPE = 'seatora_menu_item';
	const TAXONOMY  = 'seatora_menu_category';

	const META_PRICE         = '_seatora_price';
	const META_VARIATIONS    = '_seatora_variations';
	const META_ADDON_GROUPS  = '_seatora_addon_groups';
	const META_SOLD_OUT_DATE = '_seatora_sold_out_date';
	const TERM_ORDER         = 'seatora_order';

	const MAX_VARIATIONS = 20;
	const MAX_GROUPS     = 20;
	const MAX_OPTIONS    = 50;
	const NAME_LENGTH    = 100;

	/**
	 * Sanitize the editor payload: price, variations, addon_groups.
	 *
	 * @param mixed $data Raw decoded data.
	 * @return array{price:string,variations:array,addon_groups:array}
	 */
	public static function sanitize_data( $data ) {
		$data = is_array( $data ) ? $data : array();
		$used = array();

		$variations = array();
		foreach ( self::rows( $data, 'variations', self::MAX_VARIATIONS ) as $row ) {
			$name = self::name( $row );
			if ( '' === $name ) {
				continue;
			}
			$variations[] = array(
				'id'    => self::id( $row, 'v', $used ),
				'name'  => $name,
				'price' => Money::normalize( isset( $row['price'] ) ? $row['price'] : 0 ),
			);
		}

		$groups = array();
		foreach ( self::rows( $data, 'addon_groups', self::MAX_GROUPS ) as $row ) {
			$name = self::name( $row );
			if ( '' === $name ) {
				continue;
			}
			$options = array();
			foreach ( self::rows( $row, 'options', self::MAX_OPTIONS ) as $opt ) {
				$opt_name = self::name( $opt );
				if ( '' === $opt_name ) {
					continue;
				}
				$options[] = array(
					'id'    => self::id( $opt, 'o', $used ),
					'name'  => $opt_name,
					'price' => Money::normalize( isset( $opt['price'] ) ? $opt['price'] : 0 ),
				);
			}
			if ( ! $options ) {
				continue;
			}

			$count = count( $options );
			$min   = isset( $row['min'] ) ? min( $count, absint( $row['min'] ) ) : 0;
			$max   = isset( $row['max'] ) ? min( $count, absint( $row['max'] ) ) : 0;
			// 0 = no limit.
			if ( $max > 0 && $max < $min ) {
				$max = $min;
			}

			$groups[] = array(
				'id'      => self::id( $row, 'g', $used ),
				'name'    => $name,
				'min'     => $min,
				'max'     => $max,
				'options' => $options,
			);
		}//end foreach

		return array(
			'price'        => Money::normalize( isset( $data['price'] ) ? $data['price'] : 0 ),
			'variations'   => $variations,
			'addon_groups' => $groups,
		);
	}

	/**
	 * Save sanitized data on an item.
	 *
	 * @param int   $post_id Item id.
	 * @param mixed $data    Raw data (sanitized here).
	 * @return array Saved data.
	 */
	public static function save_data( $post_id, $data ) {
		$clean = self::sanitize_data( $data );
		update_post_meta( $post_id, self::META_PRICE, $clean['price'] );
		update_post_meta( $post_id, self::META_VARIATIONS, $clean['variations'] );
		update_post_meta( $post_id, self::META_ADDON_GROUPS, $clean['addon_groups'] );
		return $clean;
	}

	/**
	 * Editable data of an item.
	 *
	 * @param int $post_id Item id.
	 * @return array{price:string,variations:array,addon_groups:array}
	 */
	public static function get_data( $post_id ) {
		$variations = get_post_meta( $post_id, self::META_VARIATIONS, true );
		$groups     = get_post_meta( $post_id, self::META_ADDON_GROUPS, true );
		$price      = get_post_meta( $post_id, self::META_PRICE, true );

		return array(
			'price'        => '' === $price ? Money::normalize( 0 ) : (string) $price,
			'variations'   => is_array( $variations ) ? $variations : array(),
			'addon_groups' => is_array( $groups ) ? $groups : array(),
		);
	}

	/**
	 * Today's date in the site timezone (the "sold out today" key).
	 *
	 * @return string Y-m-d.
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Whether the item is sold out today.
	 *
	 * @param int $post_id Item id.
	 * @return bool
	 */
	public static function is_sold_out( $post_id ) {
		return get_post_meta( $post_id, self::META_SOLD_OUT_DATE, true ) === self::today();
	}

	/**
	 * Mark the item sold out for today, or available again.
	 *
	 * @param int  $post_id  Item id.
	 * @param bool $sold_out Sold out.
	 */
	public static function set_sold_out( $post_id, $sold_out ) {
		if ( $sold_out ) {
			update_post_meta( $post_id, self::META_SOLD_OUT_DATE, self::today() );
		} else {
			delete_post_meta( $post_id, self::META_SOLD_OUT_DATE );
		}
	}

	/**
	 * Lowest price a guest can pay (base price, or cheapest variation).
	 *
	 * @param array $data get_data() result.
	 * @return array{amount:string,from:bool}
	 */
	public static function display_price( array $data ) {
		if ( ! $data['variations'] ) {
			return array(
				'amount' => $data['price'],
				'from'   => false,
			);
		}
		$prices = wp_list_pluck( $data['variations'], 'price' );
		$min    = min( array_map( 'floatval', $prices ) );
		return array(
			'amount' => Money::normalize( $min ),
			'from'   => count( array_unique( $prices ) ) > 1,
		);
	}

	/**
	 * The description (classic editor, post_content) as plain text for the POS: shortcodes and
	 * tags removed; paragraphs, line breaks and list items joined with " · " (or a space after
	 * a full stop, "!" or "?").
	 *
	 * @param \WP_Post $post Item.
	 * @return string
	 */
	public static function plain_description( \WP_Post $post ) {
		$html = strip_shortcodes( $post->post_content );
		$html = preg_replace( '#<br\s*/?>|</(p|li|div|h[1-6])>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		$out  = '';
		foreach ( preg_split( '/\n/u', $text ) as $part ) {
			$part = trim( preg_replace( '/\s+/u', ' ', $part ) );
			if ( '' === $part ) {
				continue;
			}
			if ( '' !== $out ) {
				$out .= preg_match( '/[.!?]$/u', $out ) ? ' ' : ' · ';
			}
			$out .= $part;
		}
		return $out;
	}

	/**
	 * Full item shape for the staff app / renderer.
	 *
	 * @param \WP_Post $post Item.
	 * @return array
	 */
	public static function to_array( \WP_Post $post ) {
		$data    = self::get_data( $post->ID );
		$display = self::display_price( $data );
		$image   = get_the_post_thumbnail_url( $post, 'medium' );
		$terms   = get_the_terms( $post, self::TAXONOMY );

		return array(
			'id'            => (int) $post->ID,
			'name'          => get_the_title( $post ),
			'description'   => self::plain_description( $post ),
			'price'         => $data['price'],
			'display_price' => $display,
			'variations'    => $data['variations'],
			'addon_groups'  => $data['addon_groups'],
			'sold_out'      => self::is_sold_out( $post->ID ),
			'image'         => $image ? $image : null,
			'category_ids'  => is_array( $terms ) ? array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) : array(),
			'menu_order'    => (int) $post->menu_order,
		);
	}

	/**
	 * Published items, ordered for display.
	 *
	 * @param int[] $category_ids Limit to these categories (empty = all).
	 * @return \WP_Post[]
	 */
	public static function query( array $category_ids = array() ) {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- a full menu is shown on one page.
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'no_found_rows'  => true,
		);
		if ( $category_ids ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'] = array(
				array(
					'taxonomy' => self::TAXONOMY,
					'terms'    => array_map( 'intval', $category_ids ),
				),
			);
		}
		return get_posts( $args );
	}

	/**
	 * Categories ordered by their "order" field, then name.
	 *
	 * @param int[] $only Only these ids (empty = all).
	 * @return \WP_Term[]
	 */
	public static function categories( array $only = array() ) {
		$args = array(
			'taxonomy'   => self::TAXONOMY,
			'hide_empty' => false,
		);
		if ( $only ) {
			$args['include'] = array_map( 'intval', $only );
		}
		$terms = get_terms( $args );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		usort(
			$terms,
			function ( $a, $b ) {
				$oa = (int) get_term_meta( $a->term_id, self::TERM_ORDER, true );
				$ob = (int) get_term_meta( $b->term_id, self::TERM_ORDER, true );
				return $oa === $ob ? strcasecmp( $a->name, $b->name ) : $oa - $ob;
			}
		);
		return $terms;
	}

	/**
	 * Menu for the staff app and the guest QR page: categories and published items.
	 *
	 * @return array{categories:array,items:array}
	 */
	public static function payload() {
		$categories = array();
		foreach ( self::categories() as $term ) {
			$categories[] = array(
				'id'     => (int) $term->term_id,
				'name'   => $term->name,
				'parent' => (int) $term->parent,
			);
		}
		$items = array();
		foreach ( self::query() as $post ) {
			$item                       = self::to_array( $post );
			$item['display_price_text'] = Money::format( $item['display_price']['amount'] );
			$items[]                    = $item;
		}
		return array(
			'categories' => $categories,
			'items'      => $items,
		);
	}

	/**
	 * List rows under a key, capped.
	 *
	 * @param array  $data  Data.
	 * @param string $key   Key.
	 * @param int    $limit Max rows.
	 * @return array[]
	 */
	private static function rows( array $data, $key, $limit ) {
		if ( empty( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
			return array();
		}
		return array_slice( array_values( array_filter( $data[ $key ], 'is_array' ) ), 0, $limit );
	}

	/**
	 * Sanitized row name.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function name( array $row ) {
		$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '';
		return mb_substr( $name, 0, self::NAME_LENGTH );
	}

	/**
	 * Keep a well-formed unique id, or make a new one.
	 *
	 * @param array  $row    Row.
	 * @param string $prefix One letter.
	 * @param array  $used   Ids used so far (by reference).
	 * @return string
	 */
	private static function id( array $row, $prefix, array &$used ) {
		$id = isset( $row['id'] ) && is_string( $row['id'] ) ? $row['id'] : '';
		if ( ! preg_match( '/^' . $prefix . '_[a-z0-9]{4,16}$/', $id ) || isset( $used[ $id ] ) ) {
			do {
				$id = $prefix . '_' . strtolower( wp_generate_password( 8, false, false ) );
			} while ( isset( $used[ $id ] ) );
		}
		$used[ $id ] = true;
		return $id;
	}
}
