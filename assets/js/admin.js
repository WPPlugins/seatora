/**
 * Seatora admin: top nav, full-screen switch, and settings tabs
 * (all settings panels live in one form; only one shows at a time).
 */
( function () {
	const body = document.body;

	// Forms that need a yes first (e.g. deleting a customer): <form data-seatora-confirm="Question?">.
	document.addEventListener( 'submit', function ( e ) {
		const question = e.target.getAttribute && e.target.getAttribute( 'data-seatora-confirm' );
		if ( question && ! window.confirm( question ) ) {
			e.preventDefault();
		}
	} );
	const nav = document.querySelector( '.seatora-topnav' );

	// Phones: the nav is a scrolling strip; bring the current page into view.
	function scrollNav() {
		const current = nav && nav.querySelector( '.is-current' );
		if ( current && nav.scrollWidth > nav.clientWidth ) {
			nav.scrollLeft =
				current.getBoundingClientRect().left -
				nav.getBoundingClientRect().left -
				8;
		}
	}
	scrollNav();

	// "More" dropdown: close on a click outside it or on Esc.
	const more = document.querySelector( '.seatora-more' );
	if ( more ) {
		document.addEventListener( 'click', function ( e ) {
			if ( more.open && ! more.contains( e.target ) ) {
				more.open = false;
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && more.open ) {
				more.open = false;
				more.querySelector( 'summary' ).focus();
			}
		} );
	}

	// Switch at once, then save the choice in the background (the link still works without JS).
	const toggle = document.querySelector( '.seatora-mode' );
	if ( ! toggle || ! window.fetch ) {
		return;
	}
	toggle.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		const on = ! body.classList.contains( 'seatora-full' );
		body.classList.toggle( 'seatora-full', on );
		document.documentElement.scrollTop = 0;
		scrollNav();
		const url =
			toggle.getAttribute( on ? 'data-on' : 'data-off' ) + '&ajax=1';
		window.fetch( url, { credentials: 'same-origin' } ).catch( function () {
			// Not saved: the next page load shows the previous mode; nothing else to undo.
		} );
	} );
} )();

( function () {
	const tabs = Array.prototype.slice.call(
		document.querySelectorAll( '.seatora-tabs__tab' )
	);
	const panels = Array.prototype.slice.call(
		document.querySelectorAll( '.seatora-panel' )
	);
	if ( ! tabs.length || ! panels.length ) {
		return;
	}
	const form = panels[ 0 ].closest( 'form' );
	// Panels carry data-panel; their element ids differ so the URL hash never makes the page jump.
	const ids = panels.map( function ( p ) {
		return p.getAttribute( 'data-panel' );
	} );

	function show( id ) {
		if ( ids.indexOf( id ) === -1 ) {
			id = ids[ 0 ];
		}
		panels.forEach( function ( p ) {
			p.classList.toggle(
				'is-active',
				p.getAttribute( 'data-panel' ) === id
			);
		} );
		tabs.forEach( function ( t ) {
			const on = t.getAttribute( 'data-panel' ) === id;
			t.classList.toggle( 'is-active', on );
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
		} );
		// After saving, WordPress redirects to the referer: keep the open tab.
		const ref =
			form && form.querySelector( 'input[name="_wp_http_referer"]' );
		if ( ref ) {
			ref.value = ref.value.split( '#' )[ 0 ] + '#' + id;
		}
		return id;
	}

	tabs.forEach( function ( t ) {
		t.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			const id = show( t.getAttribute( 'data-panel' ) );
			window.history.replaceState( null, '', '#' + id );
		} );
	} );

	// A required/invalid field in a hidden panel would block saving silently: open its panel.
	if ( form ) {
		form.addEventListener(
			'invalid',
			function ( e ) {
				const panel = e.target.closest( '.seatora-panel' );
				if ( panel && ! panel.classList.contains( 'is-active' ) ) {
					show( panel.getAttribute( 'data-panel' ) );
				}
			},
			true
		);
	}

	if ( form ) {
		form.classList.add( 'seatora-tabs-ready' );
	}
	show( window.location.hash.replace( '#', '' ) );
} )();

/**
 * Day filter (.seatora-day): a day/month/year text field plus a calendar button (Orders and
 * Reservations filters). The text field works without JS.
 */
( function () {
	const locale = document.documentElement.lang || undefined;

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}
	function iso( y, m, d ) {
		return y + '-' + pad( m + 1 ) + '-' + pad( d );
	}
	function parse( value ) {
		const p = ( value || '' ).split( '-' );
		return p.length === 3
			? { y: +p[ 0 ], m: +p[ 1 ] - 1, d: +p[ 2 ] }
			: null;
	}
	function utc( y, m, d ) {
		return new Date( Date.UTC( y, m, d ) );
	}
	function fmt( date, options ) {
		return new window.Intl.DateTimeFormat(
			locale,
			Object.assign( { timeZone: 'UTC' }, options )
		).format( date );
	}
	function el( tag, cls, text ) {
		const node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	// Day filter (.seatora-day): a day/month/year text field plus a calendar button.
	// Picking a day fills the field and loads it; a typed day loads on Enter.
	function dmy( value ) {
		const p = parse( value );
		return p ? pad( p.d ) + '/' + pad( p.m + 1 ) + '/' + p.y : '';
	}
	function fromDmy( text ) {
		const m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(
			( text || '' ).trim()
		);
		if ( ! m ) {
			return '';
		}
		const d = utc( +m[ 3 ], +m[ 2 ] - 1, +m[ 1 ] );
		return d.getUTCDate() === +m[ 1 ] && d.getUTCMonth() === +m[ 2 ] - 1
			? iso( +m[ 3 ], +m[ 2 ] - 1, +m[ 1 ] )
			: '';
	}

	document.querySelectorAll( '.seatora-day' ).forEach( function ( root ) {
		if ( ! window.Intl || ! window.Intl.DateTimeFormat ) {
			return; // The plain text field still works.
		}
		const input = root.querySelector( '.seatora-day__input' );
		const toggle = root.querySelector( '.seatora-day__toggle' );
		const form = root.closest( 'form' );
		const today = root.getAttribute( 'data-today' );
		const weekStart = +root.getAttribute( 'data-week-start' ) || 0;
		const L = JSON.parse( root.getAttribute( 'data-labels' ) || '{}' );
		let pop = null;
		let view = null;
		const hint = el( 'span', 'seatora-day__hint', L.invalid );
		hint.setAttribute( 'role', 'alert' );
		hint.hidden = true;
		root.append( hint );

		toggle.hidden = false;
		root.classList.add( 'is-enhanced' );

		// Fill the field; load the day at once unless the field waits for an Apply button (date ranges).
		function go( value ) {
			input.value = dmy( value );
			input.removeAttribute( 'aria-invalid' );
			hint.hidden = true;
			if ( root.hasAttribute( 'data-submit' ) ) {
				form.submit();
			} else {
				close( true );
			}
		}

		function build( cal ) {
			cal.textContent = '';
			const head = el( 'div', 'seatora-dt__head' );
			const prev = el( 'button', 'seatora-dt__nav', '‹' );
			const next = el( 'button', 'seatora-dt__nav', '›' );
			prev.type = next.type = 'button';
			prev.setAttribute( 'aria-label', L.prev || '' );
			next.setAttribute( 'aria-label', L.next || '' );
			head.append(
				prev,
				el(
					'span',
					'seatora-dt__title',
					fmt( utc( view.y, view.m, 1 ), {
						month: 'long',
						year: 'numeric',
					} )
				),
				next
			);
			prev.addEventListener( 'click', function () {
				view = {
					y: view.m ? view.y : view.y - 1,
					m: ( view.m + 11 ) % 12,
				};
				build( cal );
			} );
			next.addEventListener( 'click', function () {
				view = {
					y: view.m === 11 ? view.y + 1 : view.y,
					m: ( view.m + 1 ) % 12,
				};
				build( cal );
			} );
			cal.append( head );

			const grid = el( 'div', 'seatora-dt__grid' );
			for ( let i = 0; i < 7; i++ ) {
				grid.append(
					el(
						'span',
						'seatora-dt__wd',
						fmt( utc( 2023, 0, 1 + ( ( weekStart + i ) % 7 ) ), {
							weekday: 'short',
						} )
					)
				);
			}
			const first = utc( view.y, view.m, 1 ).getUTCDay();
			const blanks = ( first - weekStart + 7 ) % 7;
			const days = utc( view.y, view.m + 1, 0 ).getUTCDate();
			const chosen = fromDmy( input.value );
			for ( let i = 0; i < blanks; i++ ) {
				grid.append( el( 'span' ) );
			}
			for ( let d = 1; d <= days; d++ ) {
				const v = iso( view.y, view.m, d );
				const btn = el( 'button', 'seatora-dt__day', String( d ) );
				btn.type = 'button';
				btn.setAttribute(
					'aria-label',
					fmt( utc( view.y, view.m, d ), { dateStyle: 'full' } )
				);
				if ( v === today ) {
					btn.classList.add( 'is-today' );
				}
				if ( v === chosen ) {
					btn.classList.add( 'is-selected' );
					btn.setAttribute( 'aria-pressed', 'true' );
				}
				btn.addEventListener( 'click', function () {
					go( v );
				} );
				grid.append( btn );
			}
			cal.append( grid );
		}

		function close( refocus ) {
			if ( ! pop ) {
				return;
			}
			pop.remove();
			pop = null;
			toggle.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'mousedown', outside, true );
			if ( refocus ) {
				toggle.focus();
			}
		}

		function outside( e ) {
			if (
				pop &&
				! pop.contains( e.target ) &&
				! root.contains( e.target )
			) {
				close( false );
			}
		}

		function open() {
			view = parse( fromDmy( input.value ) || today );
			pop = el( 'div', 'seatora-dt__pop seatora-day__pop' );
			pop.setAttribute( 'role', 'dialog' );
			pop.setAttribute( 'aria-label', L.open || '' );
			const cal = el( 'div', 'seatora-dt__cal' );
			const foot = el( 'div', 'seatora-dt__foot' );
			const todayBtn = el( 'button', 'button-link', L.today );
			todayBtn.type = 'button';
			todayBtn.addEventListener( 'click', function () {
				go( today );
			} );
			foot.append( todayBtn );
			pop.append( cal, foot );
			build( cal );
			document.body.append( pop );

			const r = root.getBoundingClientRect();
			const left = Math.max(
				8,
				Math.min( r.left, window.innerWidth - pop.offsetWidth - 8 )
			);
			let top = r.bottom + 6;
			if (
				top + pop.offsetHeight > window.innerHeight - 8 &&
				r.top - pop.offsetHeight - 6 > 8
			) {
				top = r.top - pop.offsetHeight - 6;
			}
			pop.style.top = Math.max( 8, top ) + 'px';
			pop.style.left = left + 'px';

			toggle.setAttribute( 'aria-expanded', 'true' );
			document.addEventListener( 'mousedown', outside, true );
			(
				cal.querySelector( '.is-selected' ) ||
				cal.querySelector( '.seatora-dt__day' )
			).focus();
		}

		toggle.addEventListener( 'click', function () {
			if ( pop ) {
				close( true );
			} else {
				open();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && pop ) {
				close( true );
			}
		} );

		// Typed day: check it before loading, so a typo does not silently show today.
		form.addEventListener( 'submit', function ( e ) {
			if ( ! fromDmy( input.value ) ) {
				e.preventDefault();
				input.setAttribute( 'aria-invalid', 'true' );
				hint.hidden = false;
				input.focus();
			}
		} );
		input.addEventListener( 'input', function () {
			input.removeAttribute( 'aria-invalid' );
			hint.hidden = true;
		} );
	} );
} )();

/**
 * "⋯" row menus (<details class="seatora-kebab">): only one open; close on outside click or Esc.
 */
( function () {
	document.addEventListener( 'click', function ( e ) {
		document
			.querySelectorAll( '.seatora-kebab[open]' )
			.forEach( function ( menu ) {
				if ( ! menu.contains( e.target ) ) {
					menu.removeAttribute( 'open' );
				}
			} );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		document
			.querySelectorAll( '.seatora-kebab[open]' )
			.forEach( function ( menu ) {
				menu.removeAttribute( 'open' );
				menu.querySelector( 'summary' ).focus();
			} );
	} );
} )();

/**
 * Several-tables picker (.seatora-tp): field label + live seat-count line; one panel open at a time.
 */
( function () {
	function fill( text, args ) {
		let i = 0;
		return text.replace( /%(\d)\$s|%s/g, function ( m, n ) {
			return String( n ? args[ n - 1 ] : args[ i++ ] );
		} );
	}

	function update( root ) {
		const L = JSON.parse( root.getAttribute( 'data-labels' ) || '{}' );
		const sel = root.getAttribute( 'data-party-input' );
		const partyInput = sel ? document.querySelector( sel ) : null;
		const party = partyInput
			? parseInt( partyInput.value, 10 ) || 0
			: parseInt( root.getAttribute( 'data-party' ), 10 ) || 0;
		const checked = root.querySelectorAll( 'input[type=checkbox]:checked' );
		let seats = 0;
		const names = [];
		checked.forEach( function ( box ) {
			seats += parseInt( box.getAttribute( 'data-seats' ), 10 ) || 0;
			names.push( box.getAttribute( 'data-name' ) );
		} );
		// Tables of one booking stand together: once one is chosen, other floors are locked.
		const area = checked.length
			? checked[ 0 ].getAttribute( 'data-area' )
			: null;
		root.querySelectorAll( 'input[type=checkbox]' ).forEach( function ( box ) {
			const other =
				area !== null &&
				! box.checked &&
				box.getAttribute( 'data-area' ) !== area;
			const label = box.closest( 'label' );
			label.classList.toggle( 'is-other', other );
			box.disabled = other || box.getAttribute( 'data-busy' ) === '1';
			if ( other && L.other ) {
				label.title = L.other;
			} else {
				label.removeAttribute( 'title' );
			}
		} );
		root.querySelector( '.seatora-tp__value' ).textContent = names.length
			? names.join( ', ' )
			: L.none;
		const line = root.querySelector( '.seatora-tp__fit' );
		line.classList.remove( 'is-ok', 'is-short', 'is-empty' );
		if ( ! seats ) {
			line.textContent = L.empty;
			line.classList.add( 'is-empty' );
		} else if ( seats < party ) {
			line.textContent =
				fill( L.fit, [ seats, party ] ) + ' – ' + L.short;
			line.classList.add( 'is-short' );
		} else {
			line.textContent = fill( L.fit, [ seats, party ] );
			line.classList.add( 'is-ok' );
		}
	}

	document.querySelectorAll( '.seatora-tp' ).forEach( function ( root ) {
		root.addEventListener( 'change', function () {
			update( root );
		} );
		update( root ); // Lock other floors for tables that are already chosen.
		const sel = root.getAttribute( 'data-party-input' );
		const partyInput = sel ? document.querySelector( sel ) : null;
		if ( partyInput ) {
			partyInput.addEventListener( 'input', function () {
				update( root );
			} );
		}
		const form = partyInput && partyInput.closest( 'form' );
		if ( form ) {
			form.addEventListener( 'reset', function () {
				window.setTimeout( function () {
					update( root );
				} );
			} );
		}
	} );

	// Close an open panel on outside click / Esc; only one open at a time.
	document.addEventListener( 'click', function ( e ) {
		document
			.querySelectorAll( '.seatora-tp__drop[open]' )
			.forEach( function ( drop ) {
				if ( ! drop.contains( e.target ) ) {
					drop.removeAttribute( 'open' );
				}
			} );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		const open = document.querySelector( '.seatora-tp__drop[open]' );
		if ( open ) {
			e.preventDefault();
			open.removeAttribute( 'open' );
			open.querySelector( 'summary' ).focus();
		}
	} );
} )();
