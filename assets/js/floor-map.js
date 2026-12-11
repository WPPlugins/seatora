/**
 * Seatora floor map.
 *
 * - Draws tables (round / square / rectangle) with chairs from the seat count, in SVG.
 * - Floor designer (Tables page): drag tables, resize, change shape, save the layout.
 *
 * The POS draws the same tables in PHP (includes/pos/class-map.php): keep the chair rules in sync.
 *
 * Layout units are fixed (cfg.canvas); the canvas is scaled to the available width.
 */
( function () {
	'use strict';

	const PAD = 16; // Free space around a table body for its chairs (matches Floor::PAD).
	const NS = 'http://www.w3.org/2000/svg';
	const GRID = 10;

	function el( tag, cls, text ) {
		const n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined ) {
			n.textContent = text;
		}
		return n;
	}

	function sv( tag, attrs, parent ) {
		const n = document.createElementNS( NS, tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		if ( parent ) {
			parent.appendChild( n );
		}
		return n;
	}

	function snap( v ) {
		return Math.round( v / GRID ) * GRID;
	}

	/**
	 * Where the chairs go, in table-body coordinates: [{x, y, rot}].
	 */
	function chairSlots( shape, w, h, n ) {
		const out = [];
		const off = 8;
		let i;
		if ( shape === 'round' ) {
			const r = w / 2;
			const cap = Math.max(
				1,
				Math.floor( ( 2 * Math.PI * ( r + off ) ) / 22 )
			);
			n = Math.min( n, cap );
			for ( i = 0; i < n; i++ ) {
				const a = -Math.PI / 2 + ( i * 2 * Math.PI ) / n;
				out.push( {
					x: r + ( r + off ) * Math.cos( a ),
					y: r + ( r + off ) * Math.sin( a ),
					rot: ( a * 180 ) / Math.PI + 90,
				} );
			}
			return out;
		}
		let order;
		if ( shape === 'rect' ) {
			// Chairs only along the two long sides, never at the ends.
			order = w >= h ? [ 'T', 'B' ] : [ 'L', 'R' ];
		} else {
			order = n <= 2 ? [ 'T', 'B' ] : [ 'T', 'R', 'B', 'L' ];
		}
		const caps = {
			T: Math.floor( w / 22 ),
			B: Math.floor( w / 22 ),
			L: Math.floor( h / 22 ),
			R: Math.floor( h / 22 ),
		};
		const counts = { T: 0, B: 0, L: 0, R: 0 };
		let placed = 0;
		let guard = 0;
		while ( placed < n && guard < n * 8 + 8 ) {
			const side = order[ guard % order.length ];
			guard++;
			if ( counts[ side ] < caps[ side ] ) {
				counts[ side ]++;
				placed++;
			}
		}
		[ 'T', 'B', 'L', 'R' ].forEach( function ( side ) {
			const k = counts[ side ];
			for ( i = 0; i < k; i++ ) {
				const f = ( i + 1 ) / ( k + 1 );
				if ( side === 'T' ) {
					out.push( { x: w * f, y: -off, rot: 0 } );
				} else if ( side === 'B' ) {
					out.push( { x: w * f, y: h + off, rot: 180 } );
				} else if ( side === 'L' ) {
					out.push( { x: -off, y: h * f, rot: 270 } );
				} else {
					out.push( { x: w + off, y: h * f, rot: 90 } );
				}
			}
		} );
		return out;
	}

	/**
	 * One table: wrapper div (body + chairs as SVG, name and seats as text).
	 */
	function tableNode( t, L ) {
		const node = el( 'div', 'seatora-ft is-' + t.shape );
		node.setAttribute( 'data-id', t.id );
		node.tabIndex = 0;
		node.style.left = t.x - PAD + 'px';
		node.style.top = t.y - PAD + 'px';
		node.style.width = t.w + PAD * 2 + 'px';
		node.style.height = t.h + PAD * 2 + 'px';

		const svg = sv( 'svg', {
			class: 'seatora-ft__svg',
			width: t.w + PAD * 2,
			height: t.h + PAD * 2,
			viewBox: '0 0 ' + ( t.w + PAD * 2 ) + ' ' + ( t.h + PAD * 2 ),
			'aria-hidden': 'true',
		} );
		chairSlots( t.shape, t.w, t.h, t.seats ).forEach( function ( c ) {
			sv(
				'rect',
				{
					class: 'seatora-ft__chair',
					x: -9,
					y: -4.5,
					width: 18,
					height: 9,
					rx: 3,
					transform:
						'translate(' +
						( PAD + c.x ) +
						' ' +
						( PAD + c.y ) +
						') rotate(' +
						c.rot +
						')',
				},
				svg
			);
		} );
		if ( t.shape === 'round' ) {
			sv(
				'ellipse',
				{
					class: 'seatora-ft__body',
					cx: PAD + t.w / 2,
					cy: PAD + t.h / 2,
					rx: t.w / 2,
					ry: t.h / 2,
				},
				svg
			);
		} else {
			sv(
				'rect',
				{
					class: 'seatora-ft__body',
					x: PAD,
					y: PAD,
					width: t.w,
					height: t.h,
					rx: 10,
				},
				svg
			);
		}
		node.appendChild( svg );

		const label = el( 'div', 'seatora-ft__label' );
		label.style.inset = PAD + 'px';
		label.appendChild( el( 'b', '', t.name ) );
		label.appendChild(
			el( 'small', '', t.seats + ' ' + ( L.seats || 'seats' ) )
		);
		node.appendChild( label );
		return node;
	}

	/**
	 * The canvas for one area at a time, scaled to fit its container.
	 */
	function Stage( root, cfg ) {
		const self = this;
		this.cfg = cfg;
		this.L = cfg.labels || {};
		this.tables = cfg.tables;
		this.W = cfg.canvas.w;
		this.H = cfg.canvas.h;
		this.areaId = cfg.areas.length ? cfg.areas[ 0 ].id : 0;
		this.nodes = {};
		this.scale = 1;

		this.outer = el( 'div', 'seatora-map__outer' );
		this.canvas = el( 'div', 'seatora-map__canvas' );
		this.canvas.style.width = this.W + 'px';
		this.canvas.style.height = this.H + 'px';
		this.lines = sv( 'svg', {
			class: 'seatora-map__lines',
			width: this.W,
			height: this.H,
			viewBox: '0 0 ' + this.W + ' ' + this.H,
			'aria-hidden': 'true',
		} );
		this.outer.appendChild( this.canvas );
		root.appendChild( this.outer );

		if ( window.ResizeObserver ) {
			new window.ResizeObserver( function () {
				self.fit();
			} ).observe( this.outer );
		}
		this.fit();
	}

	Stage.prototype.fit = function () {
		const w = this.outer.clientWidth;
		if ( ! w ) {
			return;
		}
		this.scale = w / this.W;
		this.canvas.style.transform = 'scale(' + this.scale + ')';
		this.outer.style.height = Math.round( this.H * this.scale ) + 'px';
	};

	Stage.prototype.byId = function ( id ) {
		let found = null;
		this.tables.forEach( function ( t ) {
			if ( t.id === id ) {
				found = t;
			}
		} );
		return found;
	};

	Stage.prototype.render = function () {
		const self = this;
		while ( this.canvas.firstChild ) {
			this.canvas.removeChild( this.canvas.firstChild );
		}
		this.nodes = {};
		this.tables.forEach( function ( t ) {
			if ( t.area_id !== self.areaId ) {
				return;
			}
			const node = tableNode( t, self.L );
			self.nodes[ t.id ] = node;
			self.canvas.appendChild( node );
		} );
		this.canvas.appendChild( this.lines );
		this.fit();
	};

	Stage.prototype.rebuild = function ( t ) {
		const old = this.nodes[ t.id ];
		if ( ! old ) {
			return;
		}
		const keep = old.className.replace( /(^| )seatora-ft( |$)/, ' ' );
		const node = tableNode( t, this.L );
		node.className = 'seatora-ft is-' + t.shape;
		[ 'is-selected', 'is-busy', 'is-short' ].forEach( function ( c ) {
			if ( keep.indexOf( c ) !== -1 ) {
				node.classList.add( c );
			}
		} );
		this.canvas.replaceChild( node, old );
		this.nodes[ t.id ] = node;
		return node;
	};

	/**
	 * Area tabs above a stage.
	 */
	function areaTabs( root, stage, onChange ) {
		const cfg = stage.cfg;
		if ( cfg.areas.length < 2 ) {
			return;
		}
		const bar = el( 'div', 'seatora-map__tabs' );
		bar.setAttribute( 'role', 'tablist' );
		cfg.areas.forEach( function ( area ) {
			const b = el( 'button', 'seatora-map__tab', area.name );
			b.type = 'button';
			b.setAttribute( 'role', 'tab' );
			b.setAttribute(
				'aria-selected',
				area.id === stage.areaId ? 'true' : 'false'
			);
			b.addEventListener( 'click', function () {
				stage.areaId = area.id;
				Array.prototype.forEach.call(
					bar.children,
					function ( other ) {
						other.setAttribute( 'aria-selected', 'false' );
					}
				);
				b.setAttribute( 'aria-selected', 'true' );
				onChange();
			} );
			bar.appendChild( b );
		} );
		root.insertBefore( bar, root.firstChild );
	}

	/* ------------------------------------------------------------------ */
	/* Floor designer                                                      */
	/* ------------------------------------------------------------------ */

	function Designer( root, cfg ) {
		const self = this;
		const L = cfg.labels || {};
		this.stage = new Stage( root.querySelector( '[data-map-stage]' ), cfg );
		const stage = this.stage;
		const side = root.querySelector( '[data-map-inspector]' );
		const status = root.querySelector( '[data-map-status]' );
		const saveBtn = root.querySelector( '[data-map-save]' );
		let selected = 0;
		let dirty = false;
		let drag = null;

		function setDirty( v ) {
			dirty = v;
			status.textContent = v ? L.unsaved : '';
			status.classList.toggle( 'is-dirty', v );
			saveBtn.disabled = ! v;
		}

		function inspector() {
			while ( side.firstChild ) {
				side.removeChild( side.firstChild );
			}
			const t = stage.byId( selected );
			if ( ! t ) {
				side.appendChild( el( 'p', 'seatora-muted', L.pick ) );
				return;
			}
			side.appendChild( el( 'h3', 'seatora-map__sidetitle', t.name ) );
			side.appendChild(
				el(
					'p',
					'seatora-muted',
					t.seats + ' ' + L.seats + ' · ' + t.w + '×' + t.h
				)
			);
			const group = el( 'div', 'seatora-map__shapes' );
			[ 'round', 'square', 'rect' ].forEach( function ( shape ) {
				const b = el( 'button', 'button', L[ shape ] );
				b.type = 'button';
				b.classList.toggle( 'is-on', t.shape === shape );
				b.addEventListener( 'click', function () {
					self.setShape( t, shape );
				} );
				group.appendChild( b );
			} );
			side.appendChild( el( 'p', 'seatora-map__sidelabel', L.shape ) );
			side.appendChild( group );
			side.appendChild( el( 'p', 'seatora-muted', L.hint ) );
			const link = el( 'a', '', L.edit );
			link.href = cfg.editUrl.replace( '__ID__', t.id );
			side.appendChild( link );
		}

		function select( id ) {
			selected = id;
			Object.keys( stage.nodes ).forEach( function ( key ) {
				const node = stage.nodes[ key ];
				const on = +key === id;
				node.classList.toggle( 'is-selected', on );
				const grip = node.querySelector( '.seatora-ft__grip' );
				if ( grip ) {
					grip.parentNode.removeChild( grip );
				}
				if ( on ) {
					const g = el( 'span', 'seatora-ft__grip' );
					g.setAttribute( 'data-grip', '1' );
					g.setAttribute( 'aria-hidden', 'true' );
					const t = stage.byId( id );
					g.style.left = PAD + t.w - 7 + 'px';
					g.style.top = PAD + t.h - 7 + 'px';
					node.appendChild( g );
				}
			} );
			inspector();
		}

		function place( t ) {
			const node = stage.nodes[ t.id ];
			node.style.left = t.x - PAD + 'px';
			node.style.top = t.y - PAD + 'px';
		}

		function clamp( t ) {
			t.w = Math.min( 300, Math.max( 40, t.w ) );
			t.h = Math.min( 300, Math.max( 40, t.h ) );
			if ( t.shape !== 'rect' ) {
				t.h = t.w;
			}
			t.x = Math.min( stage.W - t.w - PAD, Math.max( PAD, t.x ) );
			t.y = Math.min( stage.H - t.h - PAD, Math.max( PAD, t.y ) );
		}

		this.setShape = function ( t, shape ) {
			if ( t.shape === shape ) {
				return;
			}
			if ( shape === 'rect' ) {
				t.w = Math.round( t.w * 1.5 );
				t.h = Math.round( t.h * 0.8 );
			} else if ( t.shape === 'rect' ) {
				t.w = Math.max( 60, Math.round( t.h * 1.2 ) );
				t.h = t.w;
			}
			t.shape = shape;
			clamp( t );
			stage.rebuild( t );
			select( t.id );
			setDirty( true );
		};

		function redraw() {
			stage.render();
			select( 0 );
		}

		areaTabs( root.querySelector( '[data-map-wrap]' ), stage, function () {
			redraw();
		} );
		redraw();

		const canvas = stage.canvas;

		canvas.addEventListener( 'pointerdown', function ( e ) {
			const node = e.target.closest( '.seatora-ft' );
			if ( ! node ) {
				select( 0 );
				return;
			}
			const t = stage.byId( +node.getAttribute( 'data-id' ) );
			if ( ! t ) {
				return;
			}
			e.preventDefault();
			const resize = !! e.target.closest( '[data-grip]' );
			select( t.id );
			node.focus( { preventScroll: true } );
			drag = {
				t: t,
				resize: resize,
				sx: e.clientX,
				sy: e.clientY,
				ox: t.x,
				oy: t.y,
				ow: t.w,
				oh: t.h,
				moved: false,
			};
			canvas.setPointerCapture( e.pointerId );
		} );

		canvas.addEventListener( 'pointermove', function ( e ) {
			if ( ! drag ) {
				return;
			}
			const dx = ( e.clientX - drag.sx ) / stage.scale;
			const dy = ( e.clientY - drag.sy ) / stage.scale;
			const t = drag.t;
			if ( Math.abs( dx ) + Math.abs( dy ) > 2 ) {
				drag.moved = true;
			}
			if ( drag.resize ) {
				t.w = snap( drag.ow + dx );
				t.h = t.shape === 'rect' ? snap( drag.oh + dy ) : t.w;
				clamp( t );
				const node = stage.rebuild( t );
				if ( node ) {
					select( t.id );
				}
			} else {
				t.x = snap( drag.ox + dx );
				t.y = snap( drag.oy + dy );
				clamp( t );
				place( t );
			}
		} );

		function endDrag() {
			if ( drag && drag.moved ) {
				setDirty( true );
				inspector();
			}
			drag = null;
		}
		canvas.addEventListener( 'pointerup', endDrag );
		canvas.addEventListener( 'pointercancel', endDrag );

		canvas.addEventListener( 'keydown', function ( e ) {
			const t = stage.byId( selected );
			const step = e.shiftKey ? 50 : GRID;
			const move = {
				ArrowLeft: [ -step, 0 ],
				ArrowRight: [ step, 0 ],
				ArrowUp: [ 0, -step ],
				ArrowDown: [ 0, step ],
			}[ e.key ];
			if ( ! t || ! move ) {
				return;
			}
			e.preventDefault();
			t.x += move[ 0 ];
			t.y += move[ 1 ];
			clamp( t );
			place( t );
			setDirty( true );
		} );

		saveBtn.addEventListener( 'click', function () {
			saveBtn.disabled = true;
			status.textContent = L.saving;
			const data = new window.FormData();
			data.append( 'action', 'seatora_save_layout' );
			data.append( '_wpnonce', cfg.nonce );
			data.append(
				'layout',
				JSON.stringify(
					stage.tables.map( function ( t ) {
						return {
							id: t.id,
							x: t.x,
							y: t.y,
							w: t.w,
							h: t.h,
							shape: t.shape,
						};
					} )
				)
			);
			window
				.fetch( cfg.postUrl, {
					method: 'POST',
					body: data,
					credentials: 'same-origin',
				} )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( ! res || ! res.success ) {
						throw new Error( 'save' );
					}
					setDirty( false );
					status.textContent = L.saved;
					status.classList.remove( 'is-dirty' );
				} )
				.catch( function () {
					saveBtn.disabled = false;
					status.textContent = L.error;
					status.classList.add( 'is-dirty' );
				} );
		} );

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
		setDirty( false );
	}

	/* ------------------------------------------------------------------ */

	document.querySelectorAll( '[data-seatora-designer]' ).forEach( function ( root ) {
		const cfg = JSON.parse( root.getAttribute( 'data-seatora-designer' ) );
		new Designer( root, cfg ); // eslint-disable-line no-new
	} );
} )();
