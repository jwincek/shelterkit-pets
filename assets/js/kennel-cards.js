/**
 * Kennel Cards (No Build)
 *
 * The picker: "Select all / none" ticks every pet unless every pet is
 * already ticked.
 *
 * The print view: cards too tall for their cell (#155).
 *
 * @package
 */

( function () {
	document
		.querySelector( '[data-petsync-toggle-all]' )
		?.addEventListener( 'click', () => {
			const boxes = document.querySelectorAll(
				'.petsync-kennel__picker input[type=checkbox]'
			);
			const target = ! Array.from( boxes ).every( ( b ) => b.checked );
			boxes.forEach( ( b ) => {
				b.checked = target;
			} );
		} );
} )();

/*
 * A card taller than its cell keeps its footer, the shelter's name and phone
 * number and the pet's web address, because the stylesheet pins the footer
 * to the bottom of the cell and lets the attribute rows give way instead.
 * That alone would print half a row cut through the middle, and nobody would
 * know a card had lost anything.
 *
 * So rows that do not fit in full are left off, last first, and the card is
 * marked on screen, with a notice above the sheets. The preview measures what
 * prints: the sheet is drawn at the page's printable width, and the theme's
 * fluid sizes are measured against it.
 */
( function () {
	const view = document.querySelector( '.petsync-kennel--print' );
	if ( ! view ) {
		return;
	}

	const LEFT_OFF = 'petsync-cards__left-off';
	const SHORTENED = 'petsync-cards__cell--shortened';

	// Whether the last row still showing is cut by the bottom of the list.
	const cut = ( list ) => {
		const shown = [
			...list.querySelectorAll( '.pet-attributes__item' ),
		].filter( ( item ) => ! item.classList.contains( LEFT_OFF ) );
		const last = shown[ shown.length - 1 ];
		return (
			!! last &&
			last.getBoundingClientRect().bottom >
				list.getBoundingClientRect().bottom + 0.5
		);
	};

	const fit = () => {
		let shortened = 0;

		view.querySelectorAll( '.petsync-cards__cell' ).forEach( ( cell ) => {
			cell.querySelectorAll( '.' + LEFT_OFF ).forEach( ( item ) =>
				item.classList.remove( LEFT_OFF )
			);

			const list = cell.querySelector(
				'.kennel-card > .wp-block-petsync-pet-attributes'
			);
			if ( list ) {
				const items = [
					...list.querySelectorAll( '.pet-attributes__item' ),
				];
				while ( items.length && cut( list ) ) {
					items.pop().classList.add( LEFT_OFF );
				}
			}

			// Rows left off, or a card that does not fit even without them.
			const isShortened =
				!! cell.querySelector( '.' + LEFT_OFF ) ||
				cell.scrollHeight > cell.clientHeight + 1;

			cell.classList.toggle( SHORTENED, isShortened );
			if ( isShortened ) {
				cell.dataset.petsyncLabel = view.dataset.petsyncShortened || '';
				shortened++;
			}
		} );

		const notice = document.querySelector( '.petsync-kennel__shortened' );
		if ( notice ) {
			notice.hidden = 0 === shortened;
		}

		// For bin/screenshots.mjs, which waits for this.
		view.dataset.petsyncFitted = String( shortened );
	};

	// Web fonts and photos change the heights, so measure once they are in.
	window.addEventListener( 'load', () => {
		fit();
		document.fonts?.ready.then( fit );
	} );
} )();
