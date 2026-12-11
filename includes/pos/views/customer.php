<?php
/**
 * POS: attach a customer to the order by phone number; shows returning guests.
 *
 * Two steps without JavaScript: look the phone up (GET), then save the names (POST).
 *
 * @package Seatora
 */

use Seatora\Admin\Staff_App_Page;
use Seatora\Customers\Customers;
use Seatora\Names;
use Seatora\Orders\Orders;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_order = Orders::to_array( absint( Pos::arg( 'order' ) ) );
if ( ! $seatora_order ) {
	Pos::view( 'floor' );
	return;
}
$seatora_current = $seatora_order['customer'];
$seatora_phone   = Pos::arg( 'phone', $seatora_current ? $seatora_current['phone'] : '' );
$seatora_found   = null;
if ( strlen( preg_replace( '/\D/', '', $seatora_phone ) ) >= 6 ) {
	$seatora_row   = Customers::find_by_phone( $seatora_phone );
	$seatora_found = $seatora_row ? Customers::to_array( $seatora_row ) : null;
}
$seatora_person = $seatora_found ? $seatora_found : $seatora_current;
if ( $seatora_person && ! empty( $seatora_person['first_name'] ) ) {
	$seatora_names = array(
		'first' => $seatora_person['first_name'],
		'last'  => isset( $seatora_person['last_name'] ) ? $seatora_person['last_name'] : '',
	);
} else {
	$seatora_names = Names::split( $seatora_person ? $seatora_person['name'] : (string) $seatora_order['customer_name'] );
}
Pos::head( __( 'Customer', 'seatora' ), Pos::order_url( $seatora_order['id'] ), __( 'Order', 'seatora' ) );
?>
<section class="seatora-card">
	<form method="get" class="seatora-inline">
		<input type="hidden" name="page" value="<?php echo esc_attr( Staff_App_Page::POS ); ?>" />
		<input type="hidden" name="view" value="customer" />
		<input type="hidden" name="order" value="<?php echo esc_attr( $seatora_order['id'] ); ?>" />
		<p class="seatora-field">
			<label for="seatora-cust-phone"><?php esc_html_e( 'Phone', 'seatora' ); ?></label>
			<input type="tel" id="seatora-cust-phone" name="phone" inputmode="tel" maxlength="30" value="<?php echo esc_attr( $seatora_phone ); ?>" required />
		</p>
		<button type="submit" class="seatora-btn"><?php esc_html_e( 'Look up', 'seatora' ); ?></button>
	</form>

	<?php if ( $seatora_found ) : ?>
		<div class="seatora-customer-card">
			<strong><?php echo esc_html( $seatora_found['name'] ? $seatora_found['name'] : $seatora_found['phone'] ); ?></strong>
			<span>
				<?php
				/* translators: 1: number of visits, 2: amount spent. */
				echo esc_html( sprintf( _n( '%1$d visit · %2$s spent', '%1$d visits · %2$s spent', $seatora_found['visits'], 'seatora' ), $seatora_found['visits'], Pos::money( $seatora_found['spent'] ) ) );
				if ( ! empty( $seatora_found['bookings'] ) ) {
					/* translators: %d: number of bookings. */
					echo ' · ' . esc_html( sprintf( _n( '%d booking', '%d bookings', $seatora_found['bookings'], 'seatora' ), $seatora_found['bookings'] ) );
				}
				?>
			</span>
			<?php if ( ! empty( $seatora_found['note'] ) ) : ?>
				<em><?php echo esc_html( $seatora_found['note'] ); ?></em>
			<?php endif; ?>
		</div>
	<?php elseif ( '' !== $seatora_phone ) : ?>
		<p class="seatora-muted"><?php esc_html_e( 'New customer — they will be saved with this order.', 'seatora' ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $seatora_phone ) : ?>
		<?php
		Pos::form(
			'customer',
			array(
				'order_id' => $seatora_order['id'],
				'phone'    => $seatora_phone,
			)
		);
		?>
			<div class="seatora-grid">
				<p class="seatora-field">
					<label for="seatora-cust-first"><?php esc_html_e( 'First name', 'seatora' ); ?></label>
					<input type="text" id="seatora-cust-first" name="first_name" maxlength="60" value="<?php echo esc_attr( $seatora_names['first'] ); ?>" />
				</p>
				<p class="seatora-field">
					<label for="seatora-cust-last"><?php esc_html_e( 'Last name (optional)', 'seatora' ); ?></label>
					<input type="text" id="seatora-cust-last" name="last_name" maxlength="60" value="<?php echo esc_attr( $seatora_names['last'] ); ?>" />
				</p>
			</div>
			<div class="seatora-actions">
				<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Save to order', 'seatora' ); ?></button>
			</div>
		</form>
	<?php endif; ?>
</section>
