/**
 * The POS floor map: the part that needs JavaScript.
 *
 * PHP draws the tables (SVG) and scales the map with CSS. This script adds:
 *  - hover a booking in the timeline ([data-tables="1,2"]): light up its tables and join them
 *    with curved lines;
 *  - choosing tables for a booking (form[data-select]): the same curves between the chosen
 *    tables in the order they were picked, a seat count against the party size, and one floor
 *    per booking (tables on other floors are locked once one is chosen).
 */
( function () {
	'use strict';

	const NS = 'http://www.w3.org/2000/svg';
	const PAD = 16; // Room around a table body for its chairs (PHP Pos\Map::PAD).

	function box( el ) {
		return {
			x: Number( el.dataset.x ),
			y: Number( el.dataset.y ),
			w: Number( el.dataset.w ),
			h: Number( el.dataset.h ),
		};
	}

	/** An n8n-style curve from the edge of table a to the edge of table b. */
	function curve( a, b ) {
		const ax = a.x + a.w / 2;
		const ay = a.y + a.h / 2;
		const bx = b.x + b.w / 2;
		const by = b.y + b.h / 2;
		if ( Math.abs( bx - ax ) >= Math.abs( by - ay ) ) {
			const dir = bx >= ax ? 1 : -1;
			const p1 = { x: ax + dir * ( a.w / 2 + PAD ), y: ay };
			const p2 = { x: bx - dir * ( b.w / 2 + PAD ), y: by };
			const c = Math.max( 40, Math.abs( p2.x - p1.x ) / 2 );
			return {
				d: `M${ p1.x } ${ p1.y } C${ p1.x + dir * c } ${ p1.y } ${ p2.x - dir * c } ${ p2.y } ${ p2.x } ${ p2.y }`,
				ports: [ p1, p2 ],
			};
		}
		const dir = by >= ay ? 1 : -1;
		const p1 = { x: ax, y: ay + dir * ( a.h / 2 + PAD ) };
		const p2 = { x: bx, y: by - dir * ( b.h / 2 + PAD ) };
		const c = Math.max( 40, Math.abs( p2.y - p1.y ) / 2 );
		return {
			d: `M${ p1.x } ${ p1.y } C${ p1.x } ${ p1.y + dir * c } ${ p2.x } ${ p2.y - dir * c } ${ p2.x } ${ p2.y }`,
			ports: [ p1, p2 ],
		};
	}

	function add( parent, tag, attrs ) {
		const node = document.createElementNS( NS, tag );
		Object.keys( attrs ).forEach( ( k ) => node.setAttribute( k, attrs[ k ] ) );
		parent.appendChild( node );
	}

	/** Draw the lines for `ids` (in order) on the map, between tables of the same floor. */
	function lines( map, ids ) {
		const svg = map.querySelector( '.seatora-map__lines' );
		if ( ! svg ) {
			return;
		}
		svg.textContent = '';
		for ( let i = 1; i < ids.length; i++ ) {
			const a = map.querySelector( '[data-table="' + ids[ i - 1 ] + '"]' );
			const b = map.querySelector( '[data-table="' + ids[ i ] + '"]' );
			if ( ! a || ! b || a.dataset.area !== b.dataset.area ) {
				continue;
			}
			const c = curve( box( a ), box( b ) );
			add( svg, 'path', { class: 'seatora-map__line', d: c.d } );
			c.ports.forEach( ( p ) =>
				add( svg, 'circle', { class: 'seatora-map__port', cx: p.x, cy: p.y, r: 5 } )
			);
		}
	}

	/* Hover a booking in the timeline. */
	function focus( item, on ) {
		const ids = item.dataset.tables ? item.dataset.tables.split( ',' ) : [];
		document.querySelectorAll( '[data-map]' ).forEach( function ( map ) {
			map.querySelectorAll( '.seatora-ft' ).forEach( ( t ) =>
				t.classList.toggle( 'is-focus', on && ids.indexOf( t.dataset.table ) !== -1 )
			);
			lines( map, on ? ids : [] );
		} );
	}
	document.addEventListener( 'mouseover', function ( e ) {
		const item = e.target.closest( '[data-tables]' );
		if ( item ) {
			focus( item, true );
		}
	} );
	document.addEventListener( 'mouseout', function ( e ) {
		const item = e.target.closest( '[data-tables]' );
		if ( item && ! item.contains( e.relatedTarget ) ) {
			focus( item, false );
		}
	} );

	/* Choosing tables for a booking. */
	function fill( text, a, b ) {
		return text.replace( '%1$s', a ).replace( '%2$s', b );
	}

	document.querySelectorAll( 'form[data-select]' ).forEach( function ( form ) {
		const map = form.querySelector( '[data-map]' );
		const names = form.querySelector( '[data-names]' );
		const fit = form.querySelector( '[data-fit]' );
		const party = Number( form.dataset.party ) || 1;
		let order = []; // Table ids in the order they were picked.

		function update() {
			const boxes = Array.prototype.slice.call(
				form.querySelectorAll( 'input[name="table_ids[]"]' )
			);
			const checked = boxes.filter( ( b ) => b.checked );
			// Keep the picking order: new ones at the end, unticked ones out.
			order = order.filter( ( id ) => checked.some( ( b ) => b.value === id ) );
			checked.forEach( ( b ) => order.indexOf( b.value ) === -1 && order.push( b.value ) );

			const first = order.length
				? form.querySelector( '[data-table="' + order[ 0 ] + '"]' )
				: null;
			boxes.forEach( function ( b ) {
				const table = b.closest( '[data-table]' );
				const other = !! first && table.dataset.area !== first.dataset.area;
				table.classList.toggle( 'is-other', other );
				b.disabled = other || table.classList.contains( 'is-busy' );
			} );

			let seats = 0;
			const list = order.map( function ( id ) {
				const t = form.querySelector( '[data-table="' + id + '"]' );
				seats += Number( t.dataset.seats );
				return t.dataset.name;
			} );
			names.textContent = list.length ? list.join( ' + ' ) : form.dataset.none;
			fit.textContent = list.length ? fill( form.dataset.fit, seats, party ) : '';
			fit.classList.toggle( 'is-short', list.length > 0 && seats < party );
			if ( list.length && seats < party ) {
				fit.textContent += ' – ' + form.dataset.short;
			}
			lines( map, order );
		}

		form.addEventListener( 'change', update );
		update();
	} );
}() );
