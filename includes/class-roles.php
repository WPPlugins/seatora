<?php
/**
 * Staff roles and capabilities.
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Roles and capabilities.
 */
final class Roles {

	/** Settings, terminals, staff, menu. */
	const MANAGE = 'seatora_manage';

	/** Take orders on POS / waiter screens. */
	const USE_POS = 'seatora_use_pos';

	/** Settle bills. */
	const TAKE_PAYMENT = 'seatora_take_payment';

	/** Void sent items / cancel orders (manager PIN). */
	const VOID_ITEMS = 'seatora_void_items';

	/** Kitchen display. */
	const USE_KITCHEN = 'seatora_use_kitchen';

	/** Reports. */
	const VIEW_REPORTS = 'seatora_view_reports';

	/**
	 * Every Seatora capability.
	 *
	 * @return string[]
	 */
	public static function all_caps() {
		return array( self::MANAGE, self::USE_POS, self::TAKE_PAYMENT, self::VOID_ITEMS, self::USE_KITCHEN, self::VIEW_REPORTS );
	}

	/**
	 * Primitive caps of the menu item post type (capability_type seatora_menu_item).
	 *
	 * @return string[]
	 */
	public static function menu_caps() {
		$caps = array();
		foreach ( array( 'edit', 'edit_others', 'edit_published', 'edit_private', 'publish', 'delete', 'delete_others', 'delete_published', 'delete_private', 'read_private' ) as $verb ) {
			$caps[] = $verb . '_seatora_menu_items';
		}
		return $caps;
	}

	/**
	 * Role definitions: role => [label, caps].
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'seatora_manager' => array(
				'label' => __( 'Restaurant Manager', 'seatora' ),
				'caps'  => array_merge( self::all_caps(), self::menu_caps(), array( 'upload_files' ) ),
			),
			'seatora_cashier' => array(
				'label' => __( 'Cashier', 'seatora' ),
				'caps'  => array( self::USE_POS, self::TAKE_PAYMENT ),
			),
			'seatora_waiter'  => array(
				'label' => __( 'Waiter', 'seatora' ),
				'caps'  => array( self::USE_POS ),
			),
			'seatora_kitchen' => array(
				'label' => __( 'Kitchen Staff', 'seatora' ),
				'caps'  => array( self::USE_KITCHEN ),
			),
		);
	}

	/**
	 * Add roles and grant administrators every cap. Idempotent.
	 */
	public static function install() {
		foreach ( self::definitions() as $role => $def ) {
			$caps = array( 'read' => true );
			foreach ( $def['caps'] as $cap ) {
				$caps[ $cap ] = true;
			}

			$existing = get_role( $role );
			if ( $existing ) {
				foreach ( $caps as $cap => $grant ) {
					$existing->add_cap( $cap, $grant );
				}
			} else {
				add_role( $role, $def['label'], $caps );
			}
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_merge( self::all_caps(), self::menu_caps() ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove roles and caps (uninstall).
	 */
	public static function uninstall() {
		$roles = array_keys( self::definitions() );
		// remove_role() leaves the role name on its users; take it off them first.
		foreach ( get_users( array( 'role__in' => $roles ) ) as $user ) {
			foreach ( $roles as $role ) {
				$user->remove_role( $role );
			}
		}
		foreach ( $roles as $role ) {
			remove_role( $role );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_merge( self::all_caps(), self::menu_caps() ) as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}

	/**
	 * Whether a user can sign in to any staff terminal.
	 *
	 * @param int|\WP_User $user User.
	 * @return bool
	 */
	public static function is_staff( $user ) {
		foreach ( array( self::MANAGE, self::USE_POS, self::USE_KITCHEN ) as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Seatora caps a user holds (sent to the app to show/hide buttons).
	 *
	 * @param int|\WP_User $user User.
	 * @return string[]
	 */
	public static function user_caps( $user ) {
		return array_values(
			array_filter(
				self::all_caps(),
				function ( $cap ) use ( $user ) {
					return user_can( $user, $cap );
				}
			)
		);
	}
}
