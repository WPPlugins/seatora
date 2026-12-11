<?php
/**
 * Admin: staff list (WordPress users with a Seatora role).
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Staff page.
 */
final class Staff_Profile {

	const PAGE_SLUG = 'seatora-staff';

	/**
	 * What a user opens in Seatora, for the list.
	 *
	 * @param \WP_User $user User.
	 * @return string
	 */
	private static function opens( $user ) {
		$screens = array();
		if ( user_can( $user, Roles::MANAGE ) ) {
			$screens[] = __( 'All Seatora pages', 'seatora' );
		} else {
			if ( user_can( $user, Roles::USE_POS ) ) {
				$screens[] = __( 'POS', 'seatora' );
			}
			if ( user_can( $user, Roles::USE_KITCHEN ) ) {
				$screens[] = __( 'Kitchen', 'seatora' );
			}
		}
		return $screens ? implode( ', ', $screens ) : '—';
	}

	/**
	 * Staff list page.
	 */
	public static function render_list() {
		$roles = array_merge( array_keys( Roles::definitions() ), array( 'administrator' ) );
		$users = get_users(
			array(
				'role__in' => $roles,
				'orderby'  => 'display_name',
			)
		);
		$names = wp_roles()->get_names();
		?>
		<div class="wrap seatora-page seatora-wide">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Staff', 'seatora' ); ?></h1>
					<p class="seatora-dash__date"><?php esc_html_e( 'Each staff member logs into WordPress with their own account. Give them a Seatora role: Restaurant Manager, Cashier, Waiter or Kitchen Staff. Only managers can void items, give discounts and cancel orders.', 'seatora' ); ?></p>
				</div>
				<div class="seatora-page-head__actions">
					<a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Add staff member', 'seatora' ); ?></a>
				</div>
			</div>
			<hr class="wp-header-end" />
			<div class="seatora-listcard">
				<div class="seatora-listcard__bar">
					<h2 class="seatora-listcard__title">
						<?php
						/* translators: %s: number of staff members. */
						echo esc_html( sprintf( _n( '%s staff member', '%s staff members', count( $users ), 'seatora' ), number_format_i18n( count( $users ) ) ) );
						?>
					</h2>
				</div>
				<table class="widefat seatora-stack">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Username', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Role', 'seatora' ); ?></th>
							<th><?php esc_html_e( 'Opens', 'seatora' ); ?></th>
							<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'seatora' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $users as $u ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Name', 'seatora' ); ?>">
								<strong><?php echo esc_html( $u->display_name ); ?></strong>
							</td>
							<td data-label="<?php esc_attr_e( 'Username', 'seatora' ); ?>"><?php echo esc_html( $u->user_login ); ?></td>
							<td data-label="<?php esc_attr_e( 'Role', 'seatora' ); ?>">
								<?php foreach ( (array) $u->roles as $r ) : ?>
									<span class="seatora-badge is-role-<?php echo esc_attr( str_replace( 'seatora_', '', $r ) ); ?>"><?php echo esc_html( isset( $names[ $r ] ) ? translate_user_role( $names[ $r ] ) : $r ); ?></span>
								<?php endforeach; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Opens', 'seatora' ); ?>"><?php echo esc_html( self::opens( $u ) ); ?></td>
							<td class="seatora-num"><a href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>"><?php esc_html_e( 'Edit', 'seatora' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}
