<?php
/**
 * The floor map drawn by PHP: tables (round / square / rectangle) with chairs, as SVG.
 *
 * The map is scaled with CSS only (container query units), so no script is needed to draw it.
 * assets/js/map.js adds the curves between chosen tables.
 *
 * @package Seatora
 */

namespace Seatora\Pos;

defined( 'ABSPATH' ) || exit;

/**
 * Map rendering.
 */
final class Map {

	/** Room around a table body for its chairs (same as Floor::PAD and assets/js/map.js). */
	const PAD = 16;

	/**
	 * Where the chairs go, in table-body coordinates.
	 *
	 * @param string $shape round|square|rect.
	 * @param int    $w     Body width.
	 * @param int    $h     Body height.
	 * @param int    $count Seats.
	 * @return array[] x, y, rot.
	 */
	public static function chair_slots( $shape, $w, $h, $count ) {
		$out = array();
		$off = 8;
		if ( 'round' === $shape ) {
			$r   = $w / 2;
			$cap = max( 1, (int) floor( ( 2 * M_PI * ( $r + $off ) ) / 22 ) );
			$n   = min( $count, $cap );
			for ( $i = 0; $i < $n; $i++ ) {
				$a     = -M_PI / 2 + ( $i * 2 * M_PI ) / $n;
				$out[] = array(
					'x'   => $r + ( $r + $off ) * cos( $a ),
					'y'   => $r + ( $r + $off ) * sin( $a ),
					'rot' => ( $a * 180 ) / M_PI + 90,
				);
			}
			return $out;
		}
		if ( 'rect' === $shape ) {
			// Chairs only along the two long sides, never at the ends.
			$order = $w >= $h ? array( 'T', 'B' ) : array( 'L', 'R' );
		} else {
			$order = $count <= 2 ? array( 'T', 'B' ) : array( 'T', 'R', 'B', 'L' );
		}
		$caps   = array(
			'T' => (int) floor( $w / 22 ),
			'B' => (int) floor( $w / 22 ),
			'L' => (int) floor( $h / 22 ),
			'R' => (int) floor( $h / 22 ),
		);
		$counts = array(
			'T' => 0,
			'B' => 0,
			'L' => 0,
			'R' => 0,
		);
		$placed = 0;
		$guard  = 0;
		while ( $placed < $count && $guard < $count * 8 + 8 ) {
			$side = $order[ $guard % count( $order ) ];
			++$guard;
			if ( $counts[ $side ] < $caps[ $side ] ) {
				++$counts[ $side ];
				++$placed;
			}
		}
		foreach ( array( 'T', 'B', 'L', 'R' ) as $side ) {
			$k = $counts[ $side ];
			for ( $i = 0; $i < $k; $i++ ) {
				$f = ( $i + 1 ) / ( $k + 1 );
				if ( 'T' === $side ) {
					$out[] = array(
						'x'   => $w * $f,
						'y'   => -$off,
						'rot' => 0,
					);
				} elseif ( 'B' === $side ) {
					$out[] = array(
						'x'   => $w * $f,
						'y'   => $h + $off,
						'rot' => 180,
					);
				} elseif ( 'L' === $side ) {
					$out[] = array(
						'x'   => -$off,
						'y'   => $h * $f,
						'rot' => 270,
					);
				} else {
					$out[] = array(
						'x'   => $w + $off,
						'y'   => $h * $f,
						'rot' => 90,
					);
				}//end if
			}//end for
		}//end foreach
		return $out;
	}

	/**
	 * Print the drawing of one table: chairs and body.
	 *
	 * @param array $t Table (shape, w, h, seats).
	 */
	public static function svg( array $t ) {
		$pad = self::PAD;
		$w   = (int) $t['w'];
		$h   = (int) $t['h'];
		echo '<svg class="seatora-ft__svg" viewBox="0 0 ' . esc_attr( ( $w + $pad * 2 ) . ' ' . ( $h + $pad * 2 ) ) . '" aria-hidden="true">';
		foreach ( self::chair_slots( $t['shape'], $w, $h, (int) $t['seats'] ) as $c ) {
			$move = 'translate(' . round( $pad + $c['x'], 2 ) . ' ' . round( $pad + $c['y'], 2 ) . ') rotate(' . round( $c['rot'], 2 ) . ')';
			echo '<rect class="seatora-ft__chair" x="-9" y="-4.5" width="18" height="9" rx="3" transform="' . esc_attr( $move ) . '"/>';
		}
		if ( 'round' === $t['shape'] ) {
			echo '<ellipse class="seatora-ft__body" cx="' . esc_attr( $pad + $w / 2 ) . '" cy="' . esc_attr( $pad + $h / 2 ) . '" rx="' . esc_attr( $w / 2 ) . '" ry="' . esc_attr( $h / 2 ) . '"/>';
		} else {
			echo '<rect class="seatora-ft__body" x="' . esc_attr( $pad ) . '" y="' . esc_attr( $pad ) . '" width="' . esc_attr( $w ) . '" height="' . esc_attr( $h ) . '" rx="10"/>';
		}
		echo '</svg>';
	}

	/**
	 * Height of the map for the tables of one floor: as tall as they need (at least 220 units).
	 *
	 * @param array[] $tables Tables of the floor (y, h).
	 * @param int     $max    Canvas height.
	 * @return int
	 */
	public static function height( array $tables, $max ) {
		$bottom = 220;
		foreach ( $tables as $t ) {
			$bottom = max( $bottom, $t['y'] + $t['h'] + self::PAD + 24 );
		}
		return (int) min( $max, $bottom );
	}

	/**
	 * Width the tables of a floor really use (right edge + room for chairs). Phones show only
	 * this part of the canvas, so they do not scroll over empty floor.
	 *
	 * @param array[] $tables Tables of the floor (x, w).
	 * @param int     $max    Canvas width.
	 * @return int
	 */
	public static function width( array $tables, $max ) {
		$right = 300;
		foreach ( $tables as $t ) {
			$right = max( $right, $t['x'] + $t['w'] + self::PAD + 24 );
		}
		return (int) min( $max, $right );
	}

	/**
	 * One table of the map.
	 *
	 * The element is a link, a label (with a checkbox inside) or a plain span, so the map needs no
	 * script to be clickable.
	 *
	 * @param array  $t      Table with layout (id, name, seats, area_id, shape, x, y, w, h).
	 * @param string $tag    a | label | span.
	 * @param string $meta   Second line (seats, total, time…).
	 * @param array  $args   class (extra classes), attrs (name => value), badge (class + text),
	 *                       check (null, or array( 'checked' => bool, 'disabled' => bool ): a table_ids[] checkbox first).
	 */
	public static function table( array $t, $tag, $meta, array $args = array() ) {
		$args  = array_merge(
			array(
				'class' => '',
				'attrs' => array(),
				'badge' => null,
				'check' => null,
			),
			$args
		);
		$attrs = array_merge(
			array(
				'class'      => trim( 'seatora-ft ' . $args['class'] ),
				'style'      => sprintf( '--x:%d;--y:%d;--w:%d;--h:%d', $t['x'], $t['y'], $t['w'], $t['h'] ),
				'data-table' => $t['id'],
				'data-area'  => $t['area_id'],
				'data-seats' => $t['seats'],
				'data-name'  => $t['name'],
				'data-x'     => $t['x'],
				'data-y'     => $t['y'],
				'data-w'     => $t['w'],
				'data-h'     => $t['h'],
			),
			$args['attrs']
		);
		$tag   = in_array( $tag, array( 'a', 'label', 'span' ), true ) ? $tag : 'span';
		echo '<' . esc_attr( $tag );
		foreach ( $attrs as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		echo '>';
		if ( is_array( $args['check'] ) ) {
			echo '<input type="checkbox" class="seatora-ft__check" name="table_ids[]" value="' . esc_attr( (int) $t['id'] ) . '"' . checked( ! empty( $args['check']['checked'] ), true, false ) . disabled( ! empty( $args['check']['disabled'] ), true, false ) . ' />';
		}
		self::svg( $t );
		echo '<span class="seatora-ft__label"><b>' . esc_html( $t['name'] ) . '</b><small class="seatora-ft__seats">' . esc_html( $meta ) . '</small></span>';
		if ( $args['badge'] ) {
			echo '<span class="seatora-ft__badge ' . esc_attr( $args['badge']['class'] ) . '">' . esc_html( $args['badge']['text'] ) . '</span>';
		}
		echo '</' . esc_attr( $tag ) . '>';
	}

	/**
	 * Start a map of one floor.
	 *
	 * @param int $width  Canvas width (layout units).
	 * @param int $height Map height (layout units).
	 * @param int $used   Width the tables use (Map::width()); 0 = the whole canvas.
	 */
	public static function open( $width, $height, $used = 0 ) {
		$style = '--cw:' . (int) $width . ';--ch:' . (int) $height . ';--uw:' . (int) ( $used ? $used : $width );
		echo '<div class="seatora-map" data-map style="' . esc_attr( $style ) . '"><div class="seatora-map__canvas">';
	}

	/**
	 * End a map: the layer the curves are drawn on, then the wrapper.
	 *
	 * @param int $width  Canvas width.
	 * @param int $height Map height.
	 */
	public static function close( $width, $height ) {
		printf( '<svg class="seatora-map__lines" viewBox="0 0 %d %d" aria-hidden="true"></svg></div></div>', (int) $width, (int) $height );
	}
}
