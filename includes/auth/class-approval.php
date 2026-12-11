<?php
/**
 * Who may void items, give discounts and cancel orders.
 *
 * @package Seatora
 */

namespace Seatora\Auth;

use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Manager-only actions.
 */
final class Approval {

	/**
	 * The approving user: the user themself when they are allowed (managers), else an error.
	 *
	 * @param int $user_id User doing the action.
	 * @return int|\WP_Error
	 */
	public static function approver( $user_id ) {
		if ( $user_id && user_can( (int) $user_id, Roles::VOID_ITEMS ) ) {
			return (int) $user_id;
		}
		return new \WP_Error( 'seatora_manager_only', __( 'Only a manager can do this. Ask a manager to do it from their login.', 'seatora' ), array( 'status' => 403 ) );
	}
}
