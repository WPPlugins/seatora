<?php
/**
 * POS: cancel a whole order. Managers only.
 *
 * @package Seatora
 */

use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_oid = absint( Pos::arg( 'order' ) );
Pos::head( __( 'Cancel order', 'seatora' ), Pos::order_url( $seatora_oid ), __( 'Order', 'seatora' ) );
Pos::view(
	'_reason',
	array(
		'do'      => 'cancel',
		'fields'  => array( 'order_id' => $seatora_oid ),
		'text'    => __( 'The whole order is cancelled and the table becomes free.', 'seatora' ),
		'action'  => __( 'Cancel order', 'seatora' ),
		'reasons' => array(
			__( 'Guest left', 'seatora' ),
			__( 'Opened by mistake', 'seatora' ),
			__( 'Test order', 'seatora' ),
		),
	)
);
