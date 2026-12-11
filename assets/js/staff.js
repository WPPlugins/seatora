/**
 * Seatora staff screens: the little JavaScript they need.
 *
 * The pages are rendered by PHP and every button is a normal link or form, so everything works
 * without this script. It only makes the screens feel instant:
 *
 *  - form[data-live] / a[data-live]: send in the background, then refresh the regions of the page
 *    ([data-region="name"]) from the HTML the server returns. If the action leads to another
 *    screen, go there as usual.
 *  - [data-poll="ms"] on a region: refresh that region every few seconds.
 *  - form[data-autosubmit]: submit when a field changes.
 *  - [data-autoprint]: open the print dialog (receipts, kitchen tickets).
 *  - input[data-filter="#list"]: filter the items of the list while typing.
 */
( function () {
	'use strict';

	const doc = document;
	const offline = doc.getElementById( 'seatora-offline' );

	/** The page URL without a one-time error message. */
	function cleanUrl( href ) {
		const url = new URL( href, window.location.href );
		url.searchParams.delete( 'seatora_error' );
		return url;
	}

	/** Replace the regions of this page with the ones in `html` (only those named in `only`). */
	function refresh( html, only ) {
		const next = new window.DOMParser().parseFromString( html, 'text/html' );
		doc.querySelectorAll( '[data-region]' ).forEach( function ( region ) {
			const name = region.dataset.region;
			if ( only && only.indexOf( name ) === -1 ) {
				return;
			}
			const fresh = next.querySelector( '[data-region="' + name + '"]' );
			const typing =
				region.contains( doc.activeElement ) &&
				/^(INPUT|TEXTAREA|SELECT)$/.test( doc.activeElement.tagName );
			if ( fresh && ! typing && fresh.innerHTML !== region.innerHTML ) {
				region.innerHTML = fresh.innerHTML;
			}
		} );
	}

	function send( url, options, onSameScreen ) {
		doc.documentElement.classList.add( 'seatora-busy' );
		return window
			.fetch( url, Object.assign( { credentials: 'same-origin' }, options ) )
			.then( function ( res ) {
				if ( offline ) {
					offline.hidden = true;
				}
				return res.text().then( function ( html ) {
					const here = cleanUrl( window.location.href );
					const there = cleanUrl( res.url );
					if ( here.href !== there.href && ! onSameScreen.force ) {
						// The action leads to another screen: really go there.
						window.location.assign( res.url );
						return;
					}
					refresh( html );
					if ( onSameScreen.push ) {
						window.history.replaceState( null, '', res.url );
					}
				} );
			} )
			.catch( function () {
				if ( offline ) {
					offline.hidden = false;
				}
			} )
			.finally( function () {
				doc.documentElement.classList.remove( 'seatora-busy' );
			} );
	}

	doc.addEventListener( 'submit', function ( e ) {
		const form = e.target.closest( 'form[data-live]' );
		if ( ! form || ! window.fetch || ! window.FormData ) {
			return;
		}
		e.preventDefault();
		// Not form.action: forms carry a hidden input named "action" that shadows it.
		send(
			form.getAttribute( 'action' ),
			{ method: 'POST', body: new window.FormData( form, e.submitter ) },
			{}
		);
	} );

	doc.addEventListener( 'click', function ( e ) {
		const link = e.target.closest( 'a[data-live]' );
		if ( ! link || ! window.fetch || e.metaKey || e.ctrlKey || e.shiftKey ) {
			return;
		}
		e.preventDefault();
		send( link.href, {}, { force: true, push: true } );
	} );

	doc.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-print]' ) ) {
			window.print();
		}
	} );

	doc.addEventListener( 'change', function ( e ) {
		const form = e.target.closest( 'form[data-autosubmit]' );
		if ( form ) {
			form.requestSubmit();
		}
	} );

	doc.addEventListener( 'input', function ( e ) {
		const box = e.target.closest( 'input[data-filter]' );
		if ( ! box ) {
			return;
		}
		const query = box.value.trim().toLowerCase();
		doc.querySelectorAll( box.dataset.filter + ' [data-name]' ).forEach( function ( el ) {
			el.hidden = query !== '' && el.dataset.name.toLowerCase().indexOf( query ) === -1;
		} );
	} );

	// Regions that refresh themselves.
	const polled = Array.prototype.map.call(
		doc.querySelectorAll( '[data-poll]' ),
		function ( el ) {
			return { name: el.dataset.region, ms: Number( el.dataset.poll ) || 5000 };
		}
	);
	if ( polled.length && window.fetch ) {
		const every = Math.min.apply(
			null,
			polled.map( ( p ) => p.ms )
		);
		window.setInterval( function () {
			if ( doc.visibilityState !== 'visible' ) {
				return;
			}
			window
				.fetch( cleanUrl( window.location.href ), { credentials: 'same-origin' } )
				.then( ( res ) => res.text() )
				.then( function ( html ) {
					refresh( html, polled.map( ( p ) => p.name ) );
					if ( offline ) {
						offline.hidden = true;
					}
				} )
				.catch( function () {
					if ( offline ) {
						offline.hidden = false;
					}
				} );
		}, every );
	}

	if ( doc.querySelector( '[data-autoprint]' ) ) {
		window.addEventListener( 'load', function () {
			window.setTimeout( window.print.bind( window ), 150 );
		} );
	}
}() );
