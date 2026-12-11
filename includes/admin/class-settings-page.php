<?php
/**
 * Admin: settings page.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Roles;
use Seatora\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
final class Settings_Page {

	const SLUG  = 'seatora-settings';
	const GROUP = 'seatora_settings_group';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		// Managers may save without manage_options.
		add_filter(
			'option_page_capability_' . self::GROUP,
			function () {
				return Roles::MANAGE;
			}
		);
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		$s    = Settings::all();
		$name = Settings::OPTION;
		?>
		<?php
		Admin_Ui::tabs(
			array(
				'restaurant'   => __( 'Restaurant', 'seatora' ),
				'bills'        => __( 'Bills and tax', 'seatora' ),
				'reservations' => __( 'Reservations', 'seatora' ),
				'advanced'     => __( 'Advanced', 'seatora' ),
			)
		);
		?>
		<div class="wrap seatora-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Seatora settings', 'seatora' ); ?></h1>
			<hr class="wp-header-end" />
			<?php settings_errors(); ?>
			<form method="post" action="options.php" class="seatora-card">
				<?php settings_fields( self::GROUP ); ?>

				<div class="seatora-panel" id="seatora-panel-restaurant" data-panel="restaurant" role="tabpanel">
				<h2><?php esc_html_e( 'Restaurant', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::text_row( 'restaurant_name', __( 'Restaurant name', 'seatora' ), $s ); ?>
					<?php self::textarea_row( 'restaurant_address', __( 'Address', 'seatora' ), $s, __( 'Printed on bills.', 'seatora' ) ); ?>
					<?php self::text_row( 'restaurant_phone', __( 'Phone', 'seatora' ), $s ); ?>
					<?php self::text_row( 'tax_number', __( 'Tax registration number', 'seatora' ), $s, __( 'e.g. VAT registration / BIN. Printed on bills when set.', 'seatora' ) ); ?>
				</table>

				<h2><?php esc_html_e( 'Date and time', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="seatora-time_format"><?php esc_html_e( 'Time format', 'seatora' ); ?></label></th>
						<td>
							<select id="seatora-time_format" name="<?php echo esc_attr( $name ); ?>[time_format]">
								<?php foreach ( Settings::time_formats() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['time_format'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to Settings > General. */
									esc_html__( 'Used for bookings, the staff screens and booking emails. "Same as WordPress" follows %s.', 'seatora' ),
									'<a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Settings → General', 'seatora' ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				</div>

				<div class="seatora-panel" id="seatora-panel-bills" data-panel="bills" role="tabpanel">
				<h2><?php esc_html_e( 'Bills and payments', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="seatora-payment_methods"><?php esc_html_e( 'Payment methods', 'seatora' ); ?></label></th>
						<td>
							<textarea id="seatora-payment_methods" name="<?php echo esc_attr( $name ); ?>[payment_methods]" rows="5" class="regular-text"><?php echo esc_textarea( implode( "\n", (array) $s['payment_methods'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line, e.g. Card, bKash, Nagad. Cash is always available and gives change.', 'seatora' ); ?></p>
						</td>
					</tr>
					<?php self::textarea_row( 'receipt_footer', __( 'Bill footer', 'seatora' ), $s ); ?>
					<?php self::checkbox_row( 'print_kot_on_send', __( 'Kitchen tickets', 'seatora' ), $s, __( 'Print a kitchen ticket when items are sent to the kitchen.', 'seatora' ) ); ?>
				</table>

				<h2><?php esc_html_e( 'Currency', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::text_row( 'currency_code', __( 'Currency code', 'seatora' ), $s, __( 'ISO code, e.g. BDT, USD.', 'seatora' ), 'small-text' ); ?>
					<?php self::text_row( 'currency_symbol', __( 'Currency symbol', 'seatora' ), $s, '', 'small-text' ); ?>
					<tr>
						<th scope="row"><label for="seatora-currency_position"><?php esc_html_e( 'Symbol position', 'seatora' ); ?></label></th>
						<td>
							<select id="seatora-currency_position" name="<?php echo esc_attr( $name ); ?>[currency_position]">
								<?php foreach ( Settings::currency_positions() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['currency_position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<?php self::number_row( 'decimals', __( 'Decimals', 'seatora' ), $s, 0, 4, 1 ); ?>
					<?php self::text_row( 'thousand_separator', __( 'Thousand separator', 'seatora' ), $s, '', 'small-text' ); ?>
					<?php self::text_row( 'decimal_separator', __( 'Decimal separator', 'seatora' ), $s, '', 'small-text' ); ?>
				</table>

				<h2><?php esc_html_e( 'Tax and service charge', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::text_row( 'tax_label', __( 'Tax label', 'seatora' ), $s, __( 'Shown on bills, e.g. VAT.', 'seatora' ), 'small-text' ); ?>
					<?php self::number_row( 'tax_rate', __( 'Tax rate (%)', 'seatora' ), $s, 0, 100, 0.01 ); ?>
					<?php self::checkbox_row( 'tax_inclusive', __( 'Prices include tax', 'seatora' ), $s, __( 'Menu prices already include tax (tax is shown as part of the price on the bill).', 'seatora' ) ); ?>
					<?php self::number_row( 'service_charge_rate', __( 'Service charge (%)', 'seatora' ), $s, 0, 100, 0.01 ); ?>
				</table>

				</div>

				<div class="seatora-panel" id="seatora-panel-reservations" data-panel="reservations" role="tabpanel">
				<h2><?php esc_html_e( 'Reservations', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::number_row( 'reservation_duration', __( 'Table time (minutes)', 'seatora' ), $s, 15, 480, 5, __( 'How long a booking holds a table.', 'seatora' ) ); ?>
					<?php self::text_row( 'reservation_email', __( 'Reply-to email', 'seatora' ), $s, __( 'Booking emails to guests use this as the reply address.', 'seatora' ) ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Opening hours', 'seatora' ); ?></th>
						<td>
							<table class="seatora-hours">
								<?php foreach ( Settings::weekdays() as $day => $label ) : ?>
									<?php
									$h    = $s['opening_hours'][ $day ];
									$base = Settings::OPTION . '[opening_hours][' . $day . ']';
									?>
									<tr>
										<th scope="row"><?php echo esc_html( $label ); ?></th>
										<td>
											<input type="time" name="<?php echo esc_attr( $base . '[open]' ); ?>" value="<?php echo esc_attr( $h['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday. */ __( '%s opens', 'seatora' ), $label ) ); ?>" />
											–
											<input type="time" name="<?php echo esc_attr( $base . '[close]' ); ?>" value="<?php echo esc_attr( $h['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday. */ __( '%s closes', 'seatora' ), $label ) ); ?>" />
											<label class="seatora-hours__closed"><input type="checkbox" name="<?php echo esc_attr( $base . '[closed]' ); ?>" value="1" <?php checked( ! empty( $h['closed'] ) ); ?> /> <?php esc_html_e( 'Closed', 'seatora' ); ?></label>
										</td>
									</tr>
								<?php endforeach; ?>
							</table>
							<p class="description"><?php esc_html_e( 'New bookings for another day start at the opening time.', 'seatora' ); ?></p>
						</td>
					</tr>
				</table>

				</div>

				<div class="seatora-panel" id="seatora-panel-advanced" data-panel="advanced" role="tabpanel">
				<h2><?php esc_html_e( 'Uninstall', 'seatora' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( 'remove_data_on_uninstall', __( 'Remove all data on uninstall', 'seatora' ), $s, __( 'Deletes all Seatora orders, reservations and settings when the plugin is deleted. This cannot be undone.', 'seatora' ) ); ?>
				</table>

				</div>

				<div class="seatora-savebar">
					<?php submit_button( __( 'Save settings', 'seatora' ), 'primary', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Text input row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 * @param string $help  Description.
	 * @param string $css   CSS class.
	 */
	private static function text_row( $key, $label, $s, $help = '', $css = 'regular-text' ) {
		?>
		<tr>
			<th scope="row"><label for="seatora-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="text" id="seatora-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" class="<?php echo esc_attr( $css ); ?>" />
				<?php if ( $help ) : ?>
					<p class="description"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Textarea row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 * @param string $help  Description.
	 */
	private static function textarea_row( $key, $label, $s, $help = '' ) {
		?>
		<tr>
			<th scope="row"><label for="seatora-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<textarea id="seatora-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" rows="3" class="regular-text"><?php echo esc_textarea( $s[ $key ] ); ?></textarea>
				<?php if ( $help ) : ?>
					<p class="description"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Number input row.
	 *
	 * @param string    $key   Setting key.
	 * @param string    $label Label.
	 * @param array     $s     Settings.
	 * @param int|float $min   Min.
	 * @param int|float $max   Max.
	 * @param int|float $step  Step.
	 * @param string    $help  Description.
	 */
	private static function number_row( $key, $label, $s, $min, $max, $step, $help = '' ) {
		?>
		<tr>
			<th scope="row"><label for="seatora-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="number" id="seatora-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" step="<?php echo esc_attr( $step ); ?>" class="small-text" />
				<?php if ( $help ) : ?>
					<p class="description"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 * @param string $help  Description.
	 */
	private static function checkbox_row( $key, $label, $s, $help = '' ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<?php Admin_Ui::toggle( Settings::OPTION . '[' . $key . ']', ! empty( $s[ $key ] ), $help ); ?>
			</td>
		</tr>
		<?php
	}
}
