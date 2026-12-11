<?php
/**
 * POS: the floor map to choose the tables of a booking. Put inside a <form data-select>.
 *
 * Variables ($seatora_vars): tables (with layout), areas, canvas, busy (table id => label), selected (ids).
 * One map per floor; the floor is picked with CSS-only tabs (rules from Pos::area_tabs_css()).
 *
 * @package Seatora
 */

use Seatora\Pos\Map;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_tables   = $seatora_vars['tables'];
$seatora_areas    = $seatora_vars['areas'];
$seatora_canvas   = $seatora_vars['canvas'];
$seatora_busy     = $seatora_vars['busy'];
$seatora_selected = $seatora_vars['selected'];

$seatora_first_area = $seatora_areas ? $seatora_areas[0]['id'] : 0;
foreach ( $seatora_selected as $seatora_sid ) {
	foreach ( $seatora_tables as $seatora_t ) {
		if ( (int) $seatora_t['id'] === (int) $seatora_sid ) {
			$seatora_first_area = $seatora_t['area_id'];
			break 2;
		}
	}
}
?>
<div class="seatora-areas">
	<?php if ( count( $seatora_areas ) > 1 ) : ?>
		<div class="seatora-tabs">
			<?php foreach ( $seatora_areas as $seatora_a ) : ?>
				<input type="radio" name="seatora-area" form="seatora-none" class="seatora-tab__radio" id="seatora-area-<?php echo (int) $seatora_a['id']; ?>"<?php checked( (int) $seatora_a['id'], (int) $seatora_first_area ); ?> />
				<label class="seatora-tab" for="seatora-area-<?php echo (int) $seatora_a['id']; ?>"><?php echo esc_html( $seatora_a['name'] ); ?></label>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<input type="radio" name="seatora-area" form="seatora-none" class="seatora-tab__radio" id="seatora-area-<?php echo (int) $seatora_first_area; ?>" checked />
	<?php endif; ?>

	<?php foreach ( $seatora_areas as $seatora_a ) : ?>
		<?php
		$seatora_shown  = array_values(
			array_filter(
				$seatora_tables,
				function ( $seatora_t ) use ( $seatora_a ) {
					return (int) $seatora_t['area_id'] === (int) $seatora_a['id'];
				}
			)
		);
		$seatora_height = Map::height( $seatora_shown, $seatora_canvas['h'] );
		?>
		<div data-panel="<?php echo (int) $seatora_a['id']; ?>">
			<?php Map::open( $seatora_canvas['w'], $seatora_height, Map::width( $seatora_shown, $seatora_canvas['w'] ) ); ?>
			<?php
			foreach ( $seatora_shown as $seatora_t ) {
				$seatora_is_busy = isset( $seatora_busy[ $seatora_t['id'] ] );
				/* translators: %d: seats. */
				$seatora_seats = sprintf( _n( '%d seat', '%d seats', (int) $seatora_t['seats'], 'seatora' ), (int) $seatora_t['seats'] );
				Map::table(
					$seatora_t,
					'label',
					$seatora_is_busy ? $seatora_busy[ $seatora_t['id'] ] : $seatora_seats,
					array(
						'class' => $seatora_is_busy ? 'is-busy' : '',
						'attrs' => $seatora_is_busy ? array( 'title' => $seatora_busy[ $seatora_t['id'] ] ) : array(),
						'check' => array(
							'checked'  => in_array( (int) $seatora_t['id'], array_map( 'intval', $seatora_selected ), true ),
							'disabled' => $seatora_is_busy,
						),
					)
				);
			}//end foreach
			?>
			<?php Map::close( $seatora_canvas['w'], $seatora_height ); ?>
		</div>
	<?php endforeach; ?>
	<p class="seatora-map__legend">
		<span class="seatora-map__key is-free"><?php esc_html_e( 'Free', 'seatora' ); ?></span>
		<span class="seatora-map__key is-selected"><?php esc_html_e( 'Chosen', 'seatora' ); ?></span>
		<span class="seatora-map__key is-busy"><?php esc_html_e( 'Booked at this time', 'seatora' ); ?></span>
		<span class="seatora-muted"><?php esc_html_e( 'Tap tables to choose them. Several tables are joined with a line.', 'seatora' ); ?></span>
	</p>
	<div class="seatora-summary" data-summary>
		<strong data-names></strong>
		<span class="seatora-map__fit" data-fit></span>
	</div>
</div>
