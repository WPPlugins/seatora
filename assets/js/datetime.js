/**
 * Seatora POS: the "Date & time" field (Pos::date_field()).
 *
 * Turns the plain date/time inputs of a [data-dt] box into one field like
 * "Sat, 28 Nov 2026 · 8:00 pm" that opens a month calendar, a list of times and a box
 * to type any time (19:40, 1940, 7:40 pm, 7pm), with Today / Tomorrow buttons.
 * Days before the date input's min are disabled; the week starts on the WordPress
 * setting and times use the Seatora time format. The inputs stay in the form as
 * hidden fields; their "change" event fires when the panel closes with a new value
 * (or at once for a date-only field), so form[data-autosubmit] reloads only then.
 * Without this script the browser's own date/time inputs are used.
 */
( function () {
	'use strict';

	const cfg = window.seatoraDateTime || {};
	const text = cfg.i18n || {};
	const t = ( key ) => text[ key ] || key;
	const FORMAT = cfg.timeFormat || 'H:i';
	const WEEK_START = Number( cfg.weekStart ) || 0;
	const locale = document.documentElement.lang || undefined;

	const pad = ( n ) => ( n < 10 ? '0' : '' ) + n;
	const iso = ( y, m, d ) => y + '-' + pad( m + 1 ) + '-' + pad( d );
	const utc = ( y, m, d ) => new Date( Date.UTC( y, m, d ) );

	function parseDate( value ) {
		const p = ( value || '' ).split( '-' );
		return p.length === 3 ? { y: +p[ 0 ], m: +p[ 1 ] - 1, d: +p[ 2 ] } : null;
	}

	function fmt( date, options ) {
		return new window.Intl.DateTimeFormat(
			locale,
			Object.assign( { timeZone: 'UTC' }, options )
		).format( date );
	}

	/** "Sat, 28 Nov 2026". */
	function dayLabel( value ) {
		const p = parseDate( value );
		if ( ! p ) {
			return value;
		}
		const parts = {};
		new window.Intl.DateTimeFormat( locale, {
			weekday: 'short',
			day: 'numeric',
			month: 'short',
			year: 'numeric',
			timeZone: 'UTC',
		} )
			.formatToParts( utc( p.y, p.m, p.d ) )
			.forEach( ( part ) => {
				parts[ part.type ] = part.value;
			} );
		return parts.weekday + ', ' + parts.day + ' ' + parts.month + ' ' + parts.year;
	}

	/** "19:30" in the site's time format (PHP letters g G h H i a A). */
	function timeLabel( hm ) {
		const bits = ( hm || '' ).split( ':' );
		const h = Number( bits[ 0 ] );
		const m = Number( bits[ 1 ] ) || 0;
		if ( ! hm || Number.isNaN( h ) ) {
			return hm || '';
		}
		const h12 = h % 12 || 12;
		const map = {
			g: h12,
			G: h,
			h: pad( h12 ),
			H: pad( h ),
			i: pad( m ),
			a: h < 12 ? 'am' : 'pm',
			A: h < 12 ? 'AM' : 'PM',
		};
		let out = '';
		for ( let i = 0; i < FORMAT.length; i++ ) {
			const c = FORMAT[ i ];
			if ( c === '\\' ) {
				out += FORMAT[ ++i ] || '';
			} else {
				out += Object.prototype.hasOwnProperty.call( map, c ) ? map[ c ] : c;
			}
		}
		return out;
	}

	/** A typed time ("19:40", "1940", "19", "7:40 pm", "7.40pm", "7pm") as H:i, or null. */
	function parseTime( typed ) {
		const s = ( typed || '' ).trim().toLowerCase().replace( /\s+/g, '' );
		const m = /^(\d{1,2})(?:[:.h]?(\d{2}))?(am|pm|a|p)?$/.exec( s );
		if ( ! m ) {
			return null;
		}
		let h = +m[ 1 ];
		const min = m[ 2 ] ? +m[ 2 ] : 0;
		if ( m[ 3 ] ) {
			if ( h < 1 || h > 12 ) {
				return null;
			}
			h = ( h % 12 ) + ( m[ 3 ][ 0 ] === 'p' ? 12 : 0 );
		}
		return h > 23 || min > 59 ? null : pad( h ) + ':' + pad( min );
	}

	/** Every 15 minutes of the day, plus `extra` when it is off that grid. */
	function quarterHours( extra ) {
		const list = [];
		for ( let m = 0; m < 24 * 60; m += 15 ) {
			list.push( pad( Math.floor( m / 60 ) ) + ':' + pad( m % 60 ) );
		}
		if ( extra && list.indexOf( extra ) === -1 ) {
			list.push( extra );
			list.sort();
		}
		return list;
	}

	function el( tag, className, content ) {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( content !== undefined ) {
			node.textContent = content;
		}
		return node;
	}

	function button( className, content, label ) {
		const b = el( 'button', className, content );
		b.type = 'button';
		if ( label ) {
			b.setAttribute( 'aria-label', label );
		}
		return b;
	}

	function enhance( box ) {
		const dateIn = box.querySelector( 'input[type="date"]' );
		const timeIn = box.querySelector( 'input[type="time"]' );
		if ( ! dateIn || ! window.Intl ) {
			return;
		}
		const today = box.dataset.today || dateIn.min || '';
		const min = dateIn.min || '';

		// The inputs stay in the form; the new field shows and changes them.
		const field = button( 'seatora-dt__field' );
		field.id = dateIn.id;
		dateIn.removeAttribute( 'id' );
		dateIn.type = 'hidden';
		if ( timeIn ) {
			timeIn.type = 'hidden';
		}
		field.setAttribute( 'aria-haspopup', 'dialog' );
		field.setAttribute( 'aria-expanded', 'false' );
		const icon = el( 'span', 'dashicons dashicons-' + ( timeIn ? 'clock' : 'calendar-alt' ) );
		icon.setAttribute( 'aria-hidden', 'true' );
		const value = el( 'span', 'seatora-dt__value' );
		const arrow = el( 'span', 'dashicons dashicons-arrow-down-alt2' );
		arrow.setAttribute( 'aria-hidden', 'true' );
		field.append( icon, value, arrow );
		box.prepend( field );

		const showValue = () => {
			value.textContent =
				dayLabel( dateIn.value ) + ( timeIn ? ' · ' + timeLabel( timeIn.value ) : '' );
		};
		showValue();

		let start = null;
		let pop = null;
		let view = null;
		let cal = null;
		let times = null;
		let typed = null;
		let hint = null;

		function commit() {
			if ( dateIn.value !== start.date ) {
				dateIn.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
			} else if ( timeIn && timeIn.value !== start.time ) {
				timeIn.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
			}
		}

		// Under the field; above it when there is no room below; on small screens (phones)
		// where it fits neither, as low as it fits, over the field. Never off screen.
		function place() {
			pop.style.maxHeight = window.innerHeight - 16 + 'px';
			const r = field.getBoundingClientRect();
			const w = pop.offsetWidth;
			const h = pop.offsetHeight;
			let top = r.bottom + 6;
			if ( top + h > window.innerHeight - 8 ) {
				top = r.top - h - 6 >= 8 ? r.top - h - 6 : window.innerHeight - h - 8;
			}
			pop.style.top = Math.max( 8, top ) + 'px';
			pop.style.left = Math.max( 8, Math.min( r.left, window.innerWidth - w - 8 ) ) + 'px';
		}

		function outside( e ) {
			if ( pop && ! pop.contains( e.target ) && ! field.contains( e.target ) ) {
				close( false );
			}
		}

		function onKey( e ) {
			if ( e.key === 'Escape' ) {
				e.stopPropagation();
				close( true );
			}
		}

		function close( refocus ) {
			if ( ! pop ) {
				return;
			}
			pop.remove();
			pop = null;
			field.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'mousedown', outside, true );
			document.removeEventListener( 'touchstart', outside, true );
			window.removeEventListener( 'keydown', onKey, true );
			window.removeEventListener( 'resize', place );
			if ( refocus ) {
				field.focus();
			}
			commit();
		}

		function setDate( v ) {
			dateIn.value = v;
			showValue();
			if ( ! timeIn ) {
				close( true );
				return;
			}
			drawCalendar();
		}

		function setTime( v ) {
			timeIn.value = v;
			showValue();
			typed.value = timeLabel( v );
			typed.removeAttribute( 'aria-invalid' );
			hint.hidden = true;
			drawTimes();
		}

		function applyTyped() {
			const v = parseTime( typed.value );
			if ( ! v ) {
				typed.setAttribute( 'aria-invalid', 'true' );
				hint.hidden = false;
				return false;
			}
			setTime( v );
			return true;
		}

		function drawCalendar() {
			cal.textContent = '';
			const head = el( 'div', 'seatora-dt__head' );
			const prev = button( 'seatora-dt__nav', '‹', t( 'prev' ) );
			const next = button( 'seatora-dt__nav', '›', t( 'next' ) );
			prev.addEventListener( 'click', () => shiftMonth( -1 ) );
			next.addEventListener( 'click', () => shiftMonth( 1 ) );
			head.append(
				prev,
				el( 'span', 'seatora-dt__title', fmt( utc( view.y, view.m, 1 ), { month: 'long', year: 'numeric' } ) ),
				next
			);
			const grid = el( 'div', 'seatora-dt__grid' );
			for ( let i = 0; i < 7; i++ ) {
				// 2023-01-01 was a Sunday (weekday 0).
				grid.append(
					el( 'span', 'seatora-dt__wd', fmt( utc( 2023, 0, 1 + ( ( WEEK_START + i ) % 7 ) ), { weekday: 'short' } ) )
				);
			}
			const blanks = ( utc( view.y, view.m, 1 ).getUTCDay() - WEEK_START + 7 ) % 7;
			for ( let i = 0; i < blanks; i++ ) {
				grid.append( el( 'span' ) );
			}
			const days = utc( view.y, view.m + 1, 0 ).getUTCDate();
			for ( let d = 1; d <= days; d++ ) {
				const v = iso( view.y, view.m, d );
				const on = v === dateIn.value;
				const day = button(
					'seatora-dt__day' + ( v === today ? ' is-today' : '' ) + ( on ? ' is-selected' : '' ),
					String( d ),
					fmt( utc( view.y, view.m, d ), { dateStyle: 'full' } )
				);
				day.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				day.disabled = '' !== min && v < min;
				day.addEventListener( 'click', () => setDate( v ) );
				grid.append( day );
			}
			cal.append( head, grid );
		}

		function shiftMonth( step ) {
			const m = view.m + step;
			view = { y: view.y + Math.floor( m / 12 ), m: ( m + 12 ) % 12 };
			drawCalendar();
		}

		function drawTimes() {
			times.textContent = '';
			quarterHours( timeIn.value ).forEach( ( v ) => {
				const on = v === timeIn.value;
				const b = button( 'seatora-dt__time' + ( on ? ' is-selected' : '' ), timeLabel( v ) );
				b.setAttribute( 'role', 'option' );
				b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				b.addEventListener( 'click', () => setTime( v ) );
				times.append( b );
			} );
		}

		function quick( days ) {
			const p = parseDate( today );
			if ( ! p ) {
				return;
			}
			const d = utc( p.y, p.m, p.d + days );
			const v = iso( d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate() );
			view = { y: d.getUTCFullYear(), m: d.getUTCMonth() };
			setDate( v );
		}

		function open() {
			start = { date: dateIn.value, time: timeIn ? timeIn.value : '' };
			const p = parseDate( dateIn.value ) || parseDate( today ) || parseDate( iso( new Date().getFullYear(), new Date().getMonth(), 1 ) );
			view = { y: p.y, m: p.m };

			pop = el( 'div', 'seatora-dt__pop' + ( timeIn ? '' : ' is-date' ) );
			pop.setAttribute( 'role', 'dialog' );
			pop.setAttribute( 'aria-label', timeIn ? t( 'choose' ) : t( 'chooseDay' ) );

			if ( timeIn ) {
				const row = el( 'div', 'seatora-dt__type' );
				const label = el( 'label', '', t( 'type' ) );
				label.htmlFor = field.id + '-type';
				typed = el( 'input', 'seatora-dt__input' );
				typed.type = 'text';
				typed.id = field.id + '-type';
				typed.autocomplete = 'off';
				typed.value = timeLabel( timeIn.value );
				typed.placeholder = timeLabel( '19:30' );
				hint = el( 'span', 'seatora-dt__hint', t( 'hint' ) );
				hint.setAttribute( 'role', 'alert' );
				hint.hidden = true;
				typed.addEventListener( 'input', () => {
					typed.removeAttribute( 'aria-invalid' );
					hint.hidden = true;
				} );
				typed.addEventListener( 'blur', () => {
					if ( pop && typed.value ) {
						applyTyped();
					}
				} );
				typed.addEventListener( 'keydown', ( e ) => {
					if ( e.key === 'Enter' ) {
						// Apply the time, do not submit the form.
						e.preventDefault();
						if ( applyTyped() ) {
							close( true );
						}
					}
				} );
				row.append( label, typed, hint );
				pop.append( row );
			}

			const body = el( 'div', 'seatora-dt__body' );
			cal = el( 'div', 'seatora-dt__cal' );
			body.append( cal );
			if ( timeIn ) {
				times = el( 'div', 'seatora-dt__times' );
				times.setAttribute( 'role', 'listbox' );
				times.setAttribute( 'aria-label', t( 'time' ) );
				body.append( times );
			}
			pop.append( body );

			const foot = el( 'div', 'seatora-dt__foot' );
			const quickBox = el( 'div', 'seatora-dt__quick' );
			const todayBtn = button( 'seatora-btn is-link is-small', t( 'today' ) );
			const tomorrowBtn = button( 'seatora-btn is-link is-small', t( 'tomorrow' ) );
			todayBtn.addEventListener( 'click', () => quick( 0 ) );
			tomorrowBtn.addEventListener( 'click', () => quick( 1 ) );
			quickBox.append( todayBtn, tomorrowBtn );
			foot.append( quickBox );
			if ( timeIn ) {
				const ok = button( 'seatora-btn is-primary is-small', t( 'ok' ) );
				ok.addEventListener( 'click', () => close( true ) );
				foot.append( ok );
			}
			pop.append( foot );

			drawCalendar();
			if ( timeIn ) {
				drawTimes();
			}
			document.body.append( pop );
			field.setAttribute( 'aria-expanded', 'true' );
			place();

			// Bring the chosen time into view (a column on wide screens, a strip on phones).
			const sel = times && times.querySelector( '.is-selected' );
			if ( sel ) {
				if ( times.scrollWidth > times.clientWidth ) {
					times.scrollLeft = sel.offsetLeft - times.clientWidth / 2 + sel.offsetWidth / 2;
				} else {
					times.scrollTop = sel.offsetTop - times.clientHeight / 2 + sel.offsetHeight / 2;
				}
			}
			const focusDay = pop.querySelector( '.seatora-dt__day.is-selected' ) || pop.querySelector( '.seatora-dt__day:not([disabled])' );
			if ( focusDay ) {
				focusDay.focus();
			}

			document.addEventListener( 'mousedown', outside, true );
			document.addEventListener( 'touchstart', outside, true );
			window.addEventListener( 'keydown', onKey, true );
			window.addEventListener( 'resize', place );
		}

		field.addEventListener( 'click', () => {
			if ( pop ) {
				close( true );
			} else {
				open();
			}
		} );
	}

	document.querySelectorAll( '[data-dt]' ).forEach( enhance );
}() );
