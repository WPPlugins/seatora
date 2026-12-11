<?php
/**
 * POS: the order is paid: give change, print the receipt.
 *
 * @package Seatora
 */

use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_oid    = absint( Pos::arg( 'id' ) );
$seatora_change = (float) Pos::arg( 'change', '0' );
?>
<section class="seatora-card seatora-paid">
	<span class="seatora-paid__tick" aria-hidden="true">✓</span>
	<?php if ( $seatora_change > 0 ) : ?>
		<p><?php esc_html_e( 'Give change', 'seatora' ); ?> <strong><?php echo esc_html( Pos::money( $seatora_change ) ); ?></strong></p>
	<?php else : ?>
		<p><?php esc_html_e( 'The order is fully paid.', 'seatora' ); ?></p>
	<?php endif; ?>
	<div class="seatora-actions">
		<a class="seatora-btn is-big" href="
		<?php
		echo esc_url(
			Pos::url(
				array(
					'view' => 'receipt',
					'id'   => $seatora_oid,
					'type' => 'receipt',
				)
			)
		);
		?>
		"><?php esc_html_e( 'Print receipt', 'seatora' ); ?></a>
		<a class="seatora-btn is-primary is-big" href="<?php echo esc_url( Pos::url() ); ?>"><?php esc_html_e( 'Done', 'seatora' ); ?></a>
	</div>
</section>
