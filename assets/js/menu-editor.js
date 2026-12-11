/**
 * Menu item screen: add and remove variation / add-on rows.
 *
 * The rows are plain form fields rendered by PHP. Each "Add" button is followed by a <template>;
 * the button copies it and replaces its placeholder (data-add, e.g. __key__) with a new key. A new
 * group keeps its own "Add option" placeholder (__key__) for later. The server makes the ids and
 * drops rows without a name when saving.
 */
( function () {
	'use strict';

	const editor = document.querySelector( '[data-seatora-menu-editor]' );
	if ( ! editor ) {
		return;
	}
	let next = Date.now();

	editor.addEventListener( 'click', function ( e ) {
		const add = e.target.closest( '[data-add]' );
		if ( add ) {
			const template = add.nextElementSibling;
			const list = add.previousElementSibling;
			const html = template.innerHTML.split( add.dataset.add ).join( 'n' + next++ );
			list.insertAdjacentHTML( 'beforeend', html );
			const field = list.lastElementChild.querySelector( 'input[type=text]' );
			if ( field ) {
				field.focus();
			}
			return;
		}
		const remove = e.target.closest( '[data-remove]' );
		if ( remove ) {
			remove.closest( '[data-row]' ).remove();
		}
	} );
}() );
