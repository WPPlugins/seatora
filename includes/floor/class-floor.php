<?php
/**
 * Areas and tables.
 *
 * @package Seatora
 */

namespace Seatora\Floor;

use Seatora\Clock;
use Seatora\Install\Schema;
use Seatora\Orders\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Floor plan repository.
 */
final class Floor {

	const MAX_SEATS = 99;

	/** Floor designer canvas, in layout units (same for every area). */
	const CANVAS_W = 1000;
	const CANVAS_H = 640;

	/** Space around a table body kept free for its chairs. */
	const PAD = 16;

	const SHAPES = array( 'round', 'square', 'rect' );

	/**
	 * Default body size of a table from its shape and seats.
	 *
	 * @param string $shape round|square|rect.
	 * @param int    $seats Seats.
	 * @return array{0:int,1:int} Width, height.
	 */
	public static function default_size( $shape, $seats ) {
		$seats = max( 1, (int) $seats );
		if ( 'rect' === $shape ) {
			return array( min( 260, 40 + (int) ceil( $seats / 2 ) * 40 ), 70 );
		}
		$side = $seats <= 4 ? 70 : ( $seats <= 6 ? 80 : ( $seats <= 8 ? 90 : 100 ) );
		return array( $side, $side );
	}

	/**
	 * Tables with their floor position resolved. Tables that were never placed get free spots
	 * (nothing is written until the layout is saved).
	 *
	 * @return array[] id, name, seats, area_id, shape, x, y, w, h, placed.
	 */
	public static function tables_with_layout() {
		$out   = array();
		$taken = array();
		$later = array();
		foreach ( self::tables() as $table ) {
			$shape           = in_array( $table->shape, self::SHAPES, true ) ? $table->shape : 'square';
			list( $dw, $dh ) = self::default_size( $shape, $table->seats );
			$w               = (int) $table->width ? (int) $table->width : $dw;
			$h               = (int) $table->height ? (int) $table->height : $dh;
			$row             = array(
				'id'      => (int) $table->id,
				'name'    => $table->name,
				'seats'   => (int) $table->seats,
				'area_id' => (int) $table->area_id,
				'shape'   => $shape,
				'x'       => null,
				'y'       => null,
				'w'       => $w,
				'h'       => $h,
			);
			if ( null !== $table->pos_x && null !== $table->pos_y ) {
				$row['x']                   = (int) $table->pos_x;
				$row['y']                   = (int) $table->pos_y;
				$taken[ $row['area_id'] ][] = $row;
				$out[ count( $out ) ]       = $row;
			} else {
				$later[ count( $out ) ] = true;
				$out[ count( $out ) ]   = $row;
			}
		}//end foreach
		foreach ( array_keys( $later ) as $i ) {
			$spot                             = self::free_spot( isset( $taken[ $out[ $i ]['area_id'] ] ) ? $taken[ $out[ $i ]['area_id'] ] : array(), $out[ $i ]['w'], $out[ $i ]['h'] );
			$out[ $i ]['x']                   = $spot[0];
			$out[ $i ]['y']                   = $spot[1];
			$taken[ $out[ $i ]['area_id'] ][] = $out[ $i ];
		}
		return $out;
	}

	/**
	 * Areas for the floor map JS (designer, booking pickers): real areas, plus "No area" when some
	 * table has none (or "Floor" when no area exists at all).
	 *
	 * @param array[] $tables Tables with layout (tables_with_layout()).
	 * @return array[] id, name.
	 */
	public static function map_areas( array $tables ) {
		$areas = array();
		foreach ( self::areas() as $area ) {
			$areas[] = array(
				'id'   => (int) $area->id,
				'name' => $area->name,
			);
		}
		$loose = false;
		foreach ( $tables as $table ) {
			if ( ! $table['area_id'] ) {
				$loose = true;
			}
		}
		if ( $loose || ! $areas ) {
			$areas[] = array(
				'id'   => 0,
				'name' => $areas ? __( 'No area', 'seatora' ) : __( 'Floor', 'seatora' ),
			);
		}
		return $areas;
	}

	/**
	 * First free place on a canvas for a table body of w x h (scans a 20-unit grid).
	 *
	 * @param array[] $placed Rows with x, y, w, h already on the canvas.
	 * @param int     $w      Width.
	 * @param int     $h      Height.
	 * @return array{0:int,1:int}
	 */
	public static function free_spot( array $placed, $w, $h ) {
		$gap = self::PAD * 2;
		for ( $y = self::PAD; $y + $h + self::PAD <= self::CANVAS_H; $y += 20 ) {
			for ( $x = self::PAD; $x + $w + self::PAD <= self::CANVAS_W; $x += 20 ) {
				$free = true;
				foreach ( $placed as $p ) {
					if ( $x < $p['x'] + $p['w'] + $gap && $x + $w + $gap > $p['x'] && $y < $p['y'] + $p['h'] + $gap && $y + $h + $gap > $p['y'] ) {
						$free = false;
						break;
					}
				}
				if ( $free ) {
					return array( $x, $y );
				}
			}
		}
		return array( self::PAD, self::PAD );
	}

	/**
	 * Save positions, sizes and shapes from the floor designer.
	 *
	 * @param array $items Rows with id, x, y, w, h, shape.
	 * @return int Number of tables updated.
	 */
	public static function save_layout( array $items ) {
		global $wpdb;
		$count = 0;
		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			if ( ! $id || ! self::get_table( $id ) ) {
				continue;
			}
			$shape = isset( $item['shape'] ) && in_array( $item['shape'], self::SHAPES, true ) ? $item['shape'] : 'square';
			$w     = min( 300, max( 40, isset( $item['w'] ) ? absint( $item['w'] ) : 70 ) );
			$h     = min( 300, max( 40, isset( $item['h'] ) ? absint( $item['h'] ) : 70 ) );
			if ( 'rect' !== $shape ) {
				$h = $w;
			}
			$x = min( self::CANVAS_W - $w - self::PAD, max( self::PAD, isset( $item['x'] ) ? (int) $item['x'] : self::PAD ) );
			$y = min( self::CANVAS_H - $h - self::PAD, max( self::PAD, isset( $item['y'] ) ? (int) $item['y'] : self::PAD ) );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				Schema::table( 'tables' ),
				array(
					'shape'  => $shape,
					'pos_x'  => $x,
					'pos_y'  => $y,
					'width'  => $w,
					'height' => $h,
				),
				array( 'id' => $id )
			);
			++$count;
		}//end foreach
		return $count;
	}

	/**
	 * Areas ordered for display.
	 *
	 * @return object[]
	 */
	public static function areas() {
		global $wpdb;
		$t = Schema::table( 'areas' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE location_id = %d ORDER BY sort_order, name', $t, Schema::DEFAULT_LOCATION ) );
	}

	/**
	 * Create or update an area.
	 *
	 * @param int    $id         Area id (0 = new).
	 * @param string $name       Name.
	 * @param int    $sort_order Order.
	 * @return int|\WP_Error Area id.
	 */
	public static function save_area( $id, $name, $sort_order = 0 ) {
		global $wpdb;
		$name = mb_substr( trim( sanitize_text_field( $name ) ), 0, 100 );
		if ( '' === $name ) {
			return new \WP_Error( 'seatora_area_name', __( 'Enter an area name.', 'seatora' ) );
		}
		$data = array(
			'name'       => $name,
			'sort_order' => (int) $sort_order,
		);
		if ( $id ) {
			$wpdb->update( Schema::table( 'areas' ), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $id;
		}
		$data['location_id'] = Schema::DEFAULT_LOCATION;
		$data['created_at']  = Clock::mysql();
		$wpdb->insert( Schema::table( 'areas' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete an area that has no active tables.
	 *
	 * @param int $id Area id.
	 * @return true|\WP_Error
	 */
	public static function delete_area( $id ) {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			if ( (int) $table->area_id === (int) $id ) {
				return new \WP_Error( 'seatora_area_in_use', __( 'Move or remove the tables in this area first.', 'seatora' ) );
			}
		}
		$wpdb->delete( Schema::table( 'areas' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return true;
	}

	/**
	 * Active tables ordered for display.
	 *
	 * @return object[]
	 */
	public static function tables() {
		global $wpdb;
		$t = Schema::table( 'tables' );
		$a = Schema::table( 'areas' );
		// Grouped by area order (tables without an area last), then table order, then name.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT t.* FROM %i t LEFT JOIN %i a ON a.id = t.area_id WHERE t.location_id = %d AND t.active = 1 ORDER BY a.id IS NULL, a.sort_order, a.name, t.sort_order, t.name', $t, $a, Schema::DEFAULT_LOCATION ) );
	}

	/**
	 * One table (active or not).
	 *
	 * @param int $id Table id.
	 * @return object|null
	 */
	public static function get_table( $id ) {
		global $wpdb;
		$t = Schema::table( 'tables' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) );
	}

	/**
	 * Create or update a table.
	 *
	 * @param int   $id   Table id (0 = new).
	 * @param array $data name, seats, area_id, sort_order.
	 * @return int|\WP_Error Table id.
	 */
	public static function save_table( $id, array $data ) {
		global $wpdb;
		$name = isset( $data['name'] ) ? mb_substr( trim( sanitize_text_field( $data['name'] ) ), 0, 50 ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'seatora_table_name', __( 'Enter a table name or number.', 'seatora' ) );
		}
		$row = array(
			'name'       => $name,
			'seats'      => min( self::MAX_SEATS, max( 1, isset( $data['seats'] ) ? absint( $data['seats'] ) : 4 ) ),
			'area_id'    => isset( $data['area_id'] ) ? absint( $data['area_id'] ) : 0,
			'sort_order' => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
		);
		if ( isset( $data['shape'] ) && in_array( $data['shape'], self::SHAPES, true ) ) {
			$row['shape'] = $data['shape'];
		}
		if ( $id ) {
			$wpdb->update( Schema::table( 'tables' ), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $id;
		}
		$row['location_id'] = Schema::DEFAULT_LOCATION;
		$row['active']      = 1;
		$row['created_at']  = Clock::mysql();
		$wpdb->insert( Schema::table( 'tables' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Remove a table from the floor (kept for order history).
	 *
	 * @param int $id Table id.
	 * @return true|\WP_Error
	 */
	public static function archive_table( $id ) {
		global $wpdb;
		if ( Orders::open_order_for_table( $id ) ) {
			return new \WP_Error( 'seatora_table_busy', __( 'This table has an open order. Close it first.', 'seatora' ) );
		}
		$wpdb->update( Schema::table( 'tables' ), array( 'active' => 0 ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return true;
	}

	/**
	 * Floor for the staff app: areas, and tables with status and their open order.
	 *
	 * @return array
	 */
	public static function overview() {
		$held   = \Seatora\Reservations\Reservations::holding_tables();
		$open   = array();
		$joined = array();
		foreach ( Orders::open_orders() as $order ) {
			if ( (int) $order->table_id ) {
				$open[ (int) $order->table_id ] = $order;
				foreach ( Orders::joined_tables( $order->id ) as $extra ) {
					$joined[ $extra ] = $order;
				}
			}
		}

		$tables = array();
		$layout = array();
		foreach ( self::tables_with_layout() as $row ) {
			$layout[ $row['id'] ] = $row;
		}
		foreach ( self::tables() as $table ) {
			$order   = isset( $open[ (int) $table->id ] ) ? $open[ (int) $table->id ] : null;
			$join    = ! $order && isset( $joined[ (int) $table->id ] ) ? $joined[ (int) $table->id ] : null;
			$order   = $order ? $order : $join;
			$main    = $join ? self::get_table( $join->table_id ) : null;
			$booking = isset( $held[ (int) $table->id ] ) ? $held[ (int) $table->id ] : null;
			$status  = 'free';
			if ( $order ) {
				$status = 'billed' === $order->status ? 'billed' : 'occupied';
			} elseif ( $booking ) {
				$status = 'reserved';
			}
			$tables[] = array(
				'id'          => (int) $table->id,
				'name'        => $table->name,
				'seats'       => (int) $table->seats,
				'area_id'     => (int) $table->area_id,
				'shape'       => $layout[ (int) $table->id ]['shape'],
				'x'           => $layout[ (int) $table->id ]['x'],
				'y'           => $layout[ (int) $table->id ]['y'],
				'w'           => $layout[ (int) $table->id ]['w'],
				'h'           => $layout[ (int) $table->id ]['h'],
				'status'      => $status,
				'order'       => $order ? Orders::summary( $order ) : null,
				'reservation' => $booking ? \Seatora\Reservations\Reservations::to_array( $booking ) : null,
				// Joined to the order of another table (big party): its name, else ''.
				'joined_with' => $main ? $main->name : '',
			);
		}//end foreach

		return array(
			'areas'  => self::map_areas( $layout ? array_values( $layout ) : array() ),
			'canvas' => array(
				'w' => self::CANVAS_W,
				'h' => self::CANVAS_H,
			),
			'tables' => $tables,
		);
	}
}
