<?php
/**
 * POS: pick or type a reason, then confirm (void a line, cancel an order). Managers only.
 *
 * Variables ($seatora_vars): do (action), fields (hidden fields), text (explanation), action (button label),
 * reasons (quick reasons).
 *
 * @package Seatora
 */

use Seatora\Pos\Pos;
use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

$seatora_do      = $seatora_vars['do'];
$seatora_fields  = $seatora_vars['fields'];
$seatora_text    = $seatora_vars['text'];
$seatora_action  = $seatora_vars['action'];
$seatora_reasons = $seatora_vars['reasons'];

if ( ! current_user_can( Roles::VOID_ITEMS ) ) {
	echo '<p class="seatora-toast">' . esc_html__( 'Only a manager can do this. Ask a manager to do it from their login.', 'seatora' ) . '</p>';
	return;
}
?>
<section class="seatora-card">
	<p><?php echo esc_html( $seatora_text ); ?></p>
	<?php Pos::form( $seatora_do, $seatora_fields ); ?>
		<p class="seatora-muted"><?php esc_html_e( 'Tap a reason:', 'seatora' ); ?></p>
		<div class="seatora-chips">
			<?php foreach ( $seatora_reasons as $seatora_r ) : ?>
				<button type="submit" class="seatora-chip is-danger" name="reason" value="<?php echo esc_attr( $seatora_r ); ?>"><?php echo esc_html( $seatora_r ); ?></button>
			<?php endforeach; ?>
		</div>
	</form>
	<?php Pos::form( $seatora_do, $seatora_fields ); ?>
		<p class="seatora-field">
			<label for="seatora-reason"><?php esc_html_e( 'Or type the reason', 'seatora' ); ?></label>
			<input type="text" id="seatora-reason" name="reason" maxlength="255" required />
		</p>
		<div class="seatora-actions">
			<button type="submit" class="seatora-btn is-danger is-big"><?php echo esc_html( $seatora_action ); ?></button>
		</div>
	</form>
</section>
