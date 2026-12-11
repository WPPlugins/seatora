<?php
/**
 * POS: void a line that was already sent to the kitchen. Managers only.
 *
 * @package Seatora
 */

use Seatora\Orders\Orders;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_oid  = absint( Pos::arg( 'order' ) );
$seatora_item = Orders::item( $seatora_oid, absint( Pos::arg( 'item' ) ) );
if ( ! $seatora_item ) {
	Pos::view( 'floor' );
	return;
}
/* translators: %s: item name. */
Pos::head( sprintf( __( 'Void %s', 'seatora' ), $seatora_item->name ), Pos::order_url( $seatora_oid ), __( 'Order', 'seatora' ) );
Pos::view(
	'_reason',
	array(
		'do'      => 'void',
		'fields'  => array(
			'order_id' => $seatora_oid,
			'item_id'  => $seatora_item->id,
		),
		'text'    => __( 'The item was already sent to the kitchen. Voiding removes it from the bill.', 'seatora' ),
		'action'  => __( 'Void item', 'seatora' ),
		'reasons' => array(
			__( 'Guest changed mind', 'seatora' ),
			__( 'Wrong item entered', 'seatora' ),
			__( 'Food quality', 'seatora' ),
			__( 'Took too long', 'seatora' ),
		),
	)
);
