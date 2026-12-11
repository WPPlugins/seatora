/**
 * Kitchen display, the small part that needs JavaScript: keep the tickets fresh, run the
 * timers and play a sound for new tickets. Every button is a normal form that works without
 * this script (it only sends the form in the background so the page does not reload).
 */
( function () {
	'use strict';

	const root = document.getElementById( 'seatora-kds' );
	if ( ! root ) {
		return;
	}
	const live = document.getElementById( 'seatora-kds-live' );
	const title = document.getElementById( 'seatora-kds-title' );
	const offline = document.getElementById( 'seatora-kds-offline' );
	const errorBox = document.getElementById( 'seatora-kds-error' );
	const soundButton = document.getElementById( 'seatora-kds-sound' );
	const SOUND_KEY = 'seatoraKitchenSound';

	let offset = Number( root.dataset.now ) - Date.now() / 1000; // Server clock minus ours.
	let hash = '';
	let audio = null;
	let sound = true;
	try {
		sound = window.localStorage.getItem( SOUND_KEY ) !== 'off';
	} catch ( e ) {}

	const keys = () =>
		new Set(
			Array.from( live.querySelectorAll( '[data-key]' ) ).map(
				( el ) => el.dataset.key
			)
		);
	let seen = keys();

	/* Sound: two short beeps (Web Audio, no file). Browsers allow it after the first tap. */
	function beep() {
		const Ctx = window.AudioContext || window.webkitAudioContext;
		if ( ! Ctx || ! sound ) {
			return;
		}
		audio = audio || new Ctx();
		[ 0, 0.22 ].forEach( function ( delay ) {
			const osc = audio.createOscillator();
			const gain = audio.createGain();
			const start = audio.currentTime + delay;
			osc.frequency.value = 880;
			gain.gain.setValueAtTime( 0.25, start );
			gain.gain.exponentialRampToValueAtTime( 0.001, start + 0.18 );
			osc.connect( gain ).connect( audio.destination );
			osc.start( start );
			osc.stop( start + 0.2 );
		} );
	}

	function paintSound() {
		soundButton.setAttribute( 'aria-pressed', sound ? 'true' : 'false' );
		soundButton.textContent = sound
			? soundButton.dataset.on
			: soundButton.dataset.off;
	}
	paintSound();
	soundButton.addEventListener( 'click', function () {
		sound = ! sound;
		try {
			window.localStorage.setItem( SOUND_KEY, sound ? 'on' : 'off' );
		} catch ( e ) {}
		paintSound();
		beep();
	} );
	document.addEventListener(
		'pointerdown',
		function () {
			const Ctx = window.AudioContext || window.webkitAudioContext;
			audio = audio || ( Ctx ? new Ctx() : null );
			if ( audio && audio.state === 'suspended' ) {
				audio.resume();
			}
		},
		{ once: true }
	);

	/* Time since the ticket was sent: "12:05" under an hour, then "1h 05m", from a day "4d 10h". */
	function fill( format, a, b ) {
		return String( format || '%1$s:%2$s' )
			.replace( '%1$s', a )
			.replace( '%2$s', b );
	}

	function elapsed( secs ) {
		const minutes = Math.floor( secs / 60 );
		if ( minutes < 60 ) {
			return minutes + ':' + String( secs % 60 ).padStart( 2, '0' );
		}
		const hours = Math.floor( minutes / 60 );
		if ( hours < 24 ) {
			return fill(
				root.dataset.fmtHours,
				hours,
				String( minutes % 60 ).padStart( 2, '0' )
			);
		}
		return fill( root.dataset.fmtDays, Math.floor( hours / 24 ), hours % 24 );
	}

	/* Timers; yellow, then red. */
	function tick() {
		const now = Date.now() / 1000 + offset;
		root.querySelectorAll( '.seatora-kds__timer' ).forEach( function ( el ) {
			const secs = Math.max( 0, Math.floor( now - Number( el.dataset.since ) ) );
			const minutes = Math.floor( secs / 60 );
			el.textContent = elapsed( secs );
			el.classList.toggle( 'is-late', minutes >= Number( root.dataset.late ) );
			el.classList.toggle(
				'is-warn',
				minutes >= Number( root.dataset.warn ) &&
					minutes < Number( root.dataset.late )
			);
		} );
	}

	/* Show new data from the server (the tickets HTML is built by PHP). */
	function show( data ) {
		offset = data.now - Date.now() / 1000;
		title.textContent = data.title;
		if ( data.hash !== hash ) {
			hash = data.hash;
			live.innerHTML = data.html;
			const current = keys();
			const added = Array.from( current ).filter( ( k ) => ! seen.has( k ) );
			seen = current;
			if ( added.length ) {
				beep();
				added.forEach( function ( key ) {
					const el = live.querySelector( '[data-key="' + key + '"]' );
					if ( el ) {
						el.classList.add( 'is-fresh' );
						window.setTimeout( () => el.classList.remove( 'is-fresh' ), 6000 );
					}
				} );
			}
		}
		tick();
	}

	function fail( message ) {
		errorBox.textContent = message;
		errorBox.hidden = false;
	}

	/* Poll for new tickets. */
	function poll() {
		const url =
			root.dataset.ajax +
			'?action=seatora_kitchen_tickets&_wpnonce=' +
			encodeURIComponent( root.dataset.nonce );
		window
			.fetch( url, { credentials: 'same-origin' } )
			.then( ( r ) => r.json() )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( 'poll' );
				}
				offline.hidden = true;
				show( res.data );
			} )
			.catch( function () {
				offline.hidden = false;
			} );
	}

	/* Forms (tap a line, All ready): send in the background and show the fresh tickets. */
	document.addEventListener( 'submit', function ( e ) {
		const form = e.target.closest( 'form[data-seatora-live]' );
		if ( ! form || ! window.fetch ) {
			return; // A normal post: the page reloads with the result.
		}
		e.preventDefault();
		const body = new window.FormData( form );
		body.append( 'ajax', '1' );
		root.classList.add( 'is-busy' );
		// Not form.action: the hidden input named "action" shadows it.
		window
			.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body: body,
				credentials: 'same-origin',
			} )
			.then( ( r ) => r.json() )
			.then( function ( res ) {
				if ( res && res.success ) {
					errorBox.hidden = true;
					show( res.data );
				} else {
					fail( res && res.data ? res.data.message : 'Error' );
				}
			} )
			.catch( () => fail( 'Error' ) )
			.finally( () => root.classList.remove( 'is-busy' ) );
	} );

	tick();
	window.setInterval( tick, 1000 );
	window.setInterval( poll, Number( root.dataset.poll ) || 4000 );
}() );
