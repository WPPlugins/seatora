<?php
/**
 * Menu item post type, category taxonomy and their admin screens.
 *
 * @package Seatora
 */

namespace Seatora\Menu;

use Seatora\Admin\Admin;
use Seatora\Audit_Log;
use Seatora\Money;
use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the menu content types.
 */
final class Menu_Post_Type {

	const NONCE         = 'seatora_menu_item_nonce';
	const EDITOR_HANDLE = 'seatora-menu-editor';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes_' . Menu_Item::POST_TYPE, array( __CLASS__, 'add_meta_boxes' ) );
			add_action( 'save_post_' . Menu_Item::POST_TYPE, array( __CLASS__, 'save' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_filter( 'manage_' . Menu_Item::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
			add_action( 'manage_' . Menu_Item::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
			add_action( 'admin_post_seatora_toggle_sold_out', array( __CLASS__, 'handle_toggle_sold_out' ) );
			add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
			add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'classic_editor' ), 10, 2 );
			add_action( 'edit_form_after_title', array( __CLASS__, 'description_heading' ) );
			add_action( Menu_Item::TAXONOMY . '_add_form_fields', array( __CLASS__, 'term_add_fields' ) );
			add_action( Menu_Item::TAXONOMY . '_edit_form_fields', array( __CLASS__, 'term_edit_fields' ) );
			add_action( 'created_' . Menu_Item::TAXONOMY, array( __CLASS__, 'save_term' ) );
			add_action( 'edited_' . Menu_Item::TAXONOMY, array( __CLASS__, 'save_term' ) );
			add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
			add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		}
	}

	/**
	 * Register post type and taxonomy.
	 */
	public static function register() {
		register_post_type(
			Menu_Item::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Menu items', 'seatora' ),
					'singular_name'      => __( 'Menu item', 'seatora' ),
					'menu_name'          => __( 'Menu', 'seatora' ),
					'all_items'          => __( 'Menu items', 'seatora' ),
					'add_new'            => __( 'Add menu item', 'seatora' ),
					'add_new_item'       => __( 'Add menu item', 'seatora' ),
					'edit_item'          => __( 'Edit menu item', 'seatora' ),
					'new_item'           => __( 'New menu item', 'seatora' ),
					'search_items'       => __( 'Search menu items', 'seatora' ),
					'not_found'          => __( 'No menu items yet.', 'seatora' ),
					'not_found_in_trash' => __( 'No menu items in the trash.', 'seatora' ),
					'featured_image'     => __( 'Item photo', 'seatora' ),
					'set_featured_image' => __( 'Set item photo', 'seatora' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => Admin::MENU_SLUG,
				'show_in_rest'    => true,
				'supports'        => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
				'capability_type' => array( 'seatora_menu_item', 'seatora_menu_items' ),
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);

		register_taxonomy(
			Menu_Item::TAXONOMY,
			Menu_Item::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Menu categories', 'seatora' ),
					'singular_name' => __( 'Menu category', 'seatora' ),
					'menu_name'     => __( 'Categories', 'seatora' ),
					'add_new_item'  => __( 'Add menu category', 'seatora' ),
					'edit_item'     => __( 'Edit menu category', 'seatora' ),
					'search_items'  => __( 'Search categories', 'seatora' ),
					'not_found'     => __( 'No categories yet.', 'seatora' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => true,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => Roles::MANAGE,
					'edit_terms'   => Roles::MANAGE,
					'delete_terms' => Roles::MANAGE,
					'assign_terms' => 'edit_seatora_menu_items',
				),
			)
		);
	}

	/**
	 * Keep the Seatora menu open on the category screen.
	 *
	 * @param string $parent_file Parent file.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && Menu_Item::TAXONOMY === $screen->taxonomy ) {
			return Admin::MENU_SLUG;
		}
		return $parent_file;
	}

	/**
	 * Highlight "Menu categories" in the sidebar on the category screen. WordPress names the
	 * current item "edit-tags.php?taxonomy=…&amp;post_type=…", which never matches the
	 * submenu slug we register (plain "&"), so nothing was shown as current.
	 *
	 * @param string|null $submenu_file Submenu file.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		$screen = get_current_screen();
		if ( $screen && Menu_Item::TAXONOMY === $screen->taxonomy ) {
			return 'edit-tags.php?taxonomy=' . Menu_Item::TAXONOMY . '&post_type=' . Menu_Item::POST_TYPE;
		}
		return $submenu_file;
	}

	/**
	 * Placeholder for the title field.
	 *
	 * @param string   $text Placeholder.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		return Menu_Item::POST_TYPE === $post->post_type ? __( 'Item name, e.g. Chicken Biryani', 'seatora' ) : $text;
	}

	/**
	 * Menu items use the classic editor (TinyMCE) for the description, not the block editor
	 * (user decision 2026-11-29; the rich text is for the future Pro front end).
	 *
	 * @param bool   $use_block Use the block editor.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function classic_editor( $use_block, $post_type ) {
		return Menu_Item::POST_TYPE === $post_type ? false : $use_block;
	}

	/**
	 * "Description" heading above the editor (the classic editor has no label of its own).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function description_heading( $post ) {
		if ( Menu_Item::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<h2 class="seatora-editor-label"><?php esc_html_e( 'Description', 'seatora' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Ingredients, allergens, spice level… The POS shows it as plain text.', 'seatora' ); ?></p>
		<?php
	}

	/**
	 * Meta boxes.
	 */
	public static function add_meta_boxes() {
		add_meta_box( 'seatora-menu-pricing', __( 'Price, variations and add-ons', 'seatora' ), array( __CLASS__, 'render_pricing' ), Menu_Item::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Pricing box: plain form fields (price, variations, add-on groups). The small script
	 * assets/js/menu-editor.js only adds and removes rows; ids of new rows are made on save.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_pricing( $post ) {
		wp_nonce_field( 'seatora_save_menu_item', self::NONCE );
		$data = Menu_Item::get_data( $post->ID );
		$step = Money::decimals() > 0 ? 1 / pow( 10, Money::decimals() ) : 1;
		?>
		<div class="seatora-me" data-seatora-menu-editor data-step="<?php echo esc_attr( $step ); ?>">
			<section class="seatora-me__section">
				<h3><?php esc_html_e( 'Price', 'seatora' ); ?></h3>
				<p class="seatora-me__price">
					<label>
						<span class="screen-reader-text"><?php esc_html_e( 'Price', 'seatora' ); ?></span>
						<input type="number" name="seatora_menu[price]" min="0" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $data['price'] ); ?>" class="small-text" />
						<?php echo esc_html( Settings::get( 'currency_symbol' ) ); ?>
					</label>
				</p>
				<p class="seatora-me__hint"><?php esc_html_e( 'When the item has variations, the price comes from the variation the guest picks.', 'seatora' ); ?></p>
			</section>

			<section class="seatora-me__section">
				<h3><?php esc_html_e( 'Variations', 'seatora' ); ?></h3>
				<p class="seatora-me__hint"><?php esc_html_e( 'Sizes or versions with their own price, e.g. Half / Full or Small / Large. The guest picks exactly one.', 'seatora' ); ?></p>
				<div class="seatora-me__rows" data-list>
					<?php
					foreach ( $data['variations'] as $i => $row ) {
						self::priced_row( 'seatora_menu[variations][' . $i . ']', $row, $step, __( 'e.g. Full plate', 'seatora' ) );
					}
					?>
				</div>
				<button type="button" class="button" data-add="__key__"><?php esc_html_e( 'Add variation', 'seatora' ); ?></button>
				<template>
					<?php
					self::priced_row(
						'seatora_menu[variations][__key__]',
						array(
							'id'    => '',
							'name'  => '',
							'price' => '',
						),
						$step,
						__( 'e.g. Full plate', 'seatora' )
					);
					?>
				</template>
			</section>

			<section class="seatora-me__section">
				<h3><?php esc_html_e( 'Add-on groups', 'seatora' ); ?></h3>
				<p class="seatora-me__hint"><?php esc_html_e( 'Extras and choices, e.g. "Choose sauce" (pick 1) or "Extras" (up to 3). Use price 0 for free choices.', 'seatora' ); ?></p>
				<div data-list>
					<?php
					foreach ( $data['addon_groups'] as $g => $group ) {
						self::group( 'seatora_menu[addon_groups][' . $g . ']', $group, $step );
					}
					?>
				</div>
				<button type="button" class="button" data-add="__group__"><?php esc_html_e( 'Add add-on group', 'seatora' ); ?></button>
				<template>
					<?php
					self::group(
						'seatora_menu[addon_groups][__group__]',
						array(
							'id'      => '',
							'name'    => '',
							'min'     => 0,
							'max'     => 0,
							'options' => array(),
						),
						$step
					);
					?>
				</template>
			</section>

		</div>
		<?php
	}

	/**
	 * One row with a name and a price (a variation or an add-on option).
	 *
	 * @param string $base        Field name prefix, e.g. seatora_menu[variations][0].
	 * @param array  $row         id, name, price.
	 * @param float  $step        Price step.
	 * @param string $placeholder Name placeholder.
	 */
	private static function priced_row( $base, array $row, $step, $placeholder ) {
		?>
		<div class="seatora-me__row" data-row>
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[id]" value="<?php echo esc_attr( $row['id'] ); ?>" />
			<label>
				<span class="screen-reader-text"><?php esc_html_e( 'Name', 'seatora' ); ?></span>
				<input type="text" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $row['name'] ); ?>" maxlength="100" placeholder="<?php echo esc_attr( $placeholder ); ?>" class="regular-text" />
			</label>
			<label>
				<span class="screen-reader-text"><?php esc_html_e( 'Price', 'seatora' ); ?></span>
				<input type="number" name="<?php echo esc_attr( $base ); ?>[price]" value="<?php echo esc_attr( $row['price'] ); ?>" min="0" step="<?php echo esc_attr( $step ); ?>" class="small-text" placeholder="0" />
				<?php echo esc_html( Settings::get( 'currency_symbol' ) ); ?>
			</label>
			<button type="button" class="button-link button-link-delete" data-remove><?php esc_html_e( 'Remove', 'seatora' ); ?></button>
		</div>
		<?php
	}

	/**
	 * One add-on group with its options.
	 *
	 * @param string $base  Field name prefix, e.g. seatora_menu[addon_groups][0].
	 * @param array  $group id, name, min, max, options.
	 * @param float  $step  Price step.
	 */
	private static function group( $base, array $group, $step ) {
		?>
		<div class="seatora-me__group" data-row>
			<div class="seatora-me__group-head">
				<input type="hidden" name="<?php echo esc_attr( $base ); ?>[id]" value="<?php echo esc_attr( $group['id'] ); ?>" />
				<label>
					<span><?php esc_html_e( 'Group name', 'seatora' ); ?></span>
					<input type="text" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $group['name'] ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Choose sauce', 'seatora' ); ?>" class="regular-text" />
				</label>
				<label>
					<span><?php esc_html_e( 'Min picks', 'seatora' ); ?></span>
					<input type="number" name="<?php echo esc_attr( $base ); ?>[min]" value="<?php echo esc_attr( $group['min'] ); ?>" min="0" class="small-text" />
				</label>
				<label>
					<span><?php esc_html_e( 'Max picks (0 = no limit)', 'seatora' ); ?></span>
					<input type="number" name="<?php echo esc_attr( $base ); ?>[max]" value="<?php echo esc_attr( $group['max'] ); ?>" min="0" class="small-text" />
				</label>
				<button type="button" class="button-link button-link-delete" data-remove><?php esc_html_e( 'Remove group', 'seatora' ); ?></button>
			</div>
			<div class="seatora-me__rows" data-list>
				<?php
				foreach ( $group['options'] as $o => $option ) {
					self::priced_row( $base . '[options][' . $o . ']', $option, $step, __( 'e.g. Extra cheese', 'seatora' ) );
				}
				?>
			</div>
			<button type="button" class="button" data-add="__key__"><?php esc_html_e( 'Add option', 'seatora' ); ?></button>
			<template>
				<?php
				self::priced_row(
					$base . '[options][__key__]',
					array(
						'id'    => '',
						'name'  => '',
						'price' => '',
					),
					$step,
					__( 'e.g. Extra cheese', 'seatora' )
				);
				?>
			</template>
		</div>
		<?php
	}

	/**
	 * Save pricing data.
	 *
	 * @param int $post_id Post id.
	 */
	public static function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'seatora_save_menu_item' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['seatora_menu'] ) || ! is_array( $_POST['seatora_menu'] ) ) {
			return;
		}
		// Every field is sanitized in Menu_Item::sanitize_data(); rows without a name are dropped
		// and new rows get their ids there.
		// Plain-text fields only (price, names, ids, min/max); Menu_Item::sanitize_data() then validates each one.
		Menu_Item::save_data( $post_id, map_deep( wp_unslash( $_POST['seatora_menu'] ), 'sanitize_text_field' ) );
	}

	/**
	 * Load the row script on the menu item screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || Menu_Item::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$file = 'assets/js/menu-editor.js';
		wp_enqueue_script( self::EDITOR_HANDLE, SEATORA_URL . $file, array(), SEATORA_VERSION . '.' . filemtime( SEATORA_PATH . $file ), true );
	}

	/**
	 * List table columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$out['seatora_image'] = '<span class="screen-reader-text">' . esc_html__( 'Photo', 'seatora' ) . '</span>';
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['seatora_price']  = __( 'Price', 'seatora' );
				$out['seatora_status'] = __( 'Today', 'seatora' );
			}
		}
		unset( $out['date'] );
		return $out;
	}

	/**
	 * List table cell.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 */
	public static function column( $column, $post_id ) {
		switch ( $column ) {
			case 'seatora_image':
				if ( has_post_thumbnail( $post_id ) ) {
					echo get_the_post_thumbnail( $post_id, array( 48, 48 ), array( 'class' => 'seatora-thumb' ) );
				} else {
					echo '<span class="seatora-thumb seatora-thumb--empty dashicons dashicons-format-image" aria-hidden="true"></span>';
				}
				break;

			case 'seatora_price':
				$display = Menu_Item::display_price( Menu_Item::get_data( $post_id ) );
				echo esc_html(
					$display['from']
						/* translators: %s: price. */
						? sprintf( __( 'From %s', 'seatora' ), Money::format( $display['amount'] ) )
						: Money::format( $display['amount'] )
				);
				break;

			case 'seatora_status':
				$sold_out = Menu_Item::is_sold_out( $post_id );
				$url      = wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'seatora_toggle_sold_out',
							'item'     => $post_id,
							'sold_out' => $sold_out ? '0' : '1',
						),
						admin_url( 'admin-post.php' )
					),
					'seatora_toggle_sold_out_' . $post_id
				);
				if ( $sold_out ) {
					echo '<strong style="color:#b32d2e">' . esc_html__( 'Sold out', 'seatora' ) . '</strong><br />';
					echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Make available', 'seatora' ) . '</a>';
				} else {
					echo esc_html__( 'Available', 'seatora' ) . '<br />';
					echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Mark sold out today', 'seatora' ) . '</a>';
				}
				break;
		}//end switch
	}

	/**
	 * Toggle sold-out from the list table.
	 */
	public static function handle_toggle_sold_out() {
		$id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		check_admin_referer( 'seatora_toggle_sold_out_' . $id );
		if ( ! $id || Menu_Item::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		$sold_out = ! empty( $_GET['sold_out'] );
		Menu_Item::set_sold_out( $id, $sold_out );
		Audit_Log::add(
			$sold_out ? 'item_sold_out' : 'item_available',
			array(
				'object_type' => 'menu_item',
				'object_id'   => $id,
			)
		);
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Menu_Item::POST_TYPE ) );
		exit;
	}

	/**
	 * "Order" field on the add-category form.
	 */
	public static function term_add_fields() {
		?>
		<div class="form-field">
			<label for="seatora-order"><?php esc_html_e( 'Order', 'seatora' ); ?></label>
			<input type="number" name="seatora_order" id="seatora-order" value="0" min="0" step="1" style="width:6em" />
			<?php wp_nonce_field( 'seatora_save_term', 'seatora_term_nonce', false ); ?>
			<p><?php esc_html_e( 'Lower numbers are shown first on the menu.', 'seatora' ); ?></p>
		</div>
		<?php
	}

	/**
	 * "Order" field on the edit-category form.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function term_edit_fields( $term ) {
		$order = (int) get_term_meta( $term->term_id, Menu_Item::TERM_ORDER, true );
		?>
		<tr class="form-field">
			<th scope="row"><label for="seatora-order"><?php esc_html_e( 'Order', 'seatora' ); ?></label></th>
			<td>
				<input type="number" name="seatora_order" id="seatora-order" value="<?php echo esc_attr( $order ); ?>" min="0" step="1" style="width:6em" />
				<?php wp_nonce_field( 'seatora_save_term', 'seatora_term_nonce', false ); ?>
				<p class="description"><?php esc_html_e( 'Lower numbers are shown first on the menu.', 'seatora' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the category order from the add / edit category form.
	 *
	 * @param int $term_id Term id.
	 */
	public static function save_term( $term_id ) {
		if ( ! isset( $_POST['seatora_term_nonce'], $_POST['seatora_order'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seatora_term_nonce'] ) ), 'seatora_save_term' )
			|| ! current_user_can( Roles::MANAGE ) ) {
			return;
		}
		update_term_meta( $term_id, Menu_Item::TERM_ORDER, absint( $_POST['seatora_order'] ) );
	}
}
