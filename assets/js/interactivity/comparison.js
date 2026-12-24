/**
 * Pet Comparison Store
 *
 * Dedicated store for the pet-comparison block (the comparison page).
 * Delegates to the root petstablished store for shared state and
 * extracts comparison-specific actions that were previously mixed
 * into the root store.
 *
 * @package
 * @since 1.0.0
 */

import { store, getContext } from '@wordpress/interactivity';
import {
	announce,
	storage,
	executeAbility,
	updateList,
	copyToClipboard,
	text,
} from 'petsync-utils';
import { doToggleFavorite } from 'petsync-store';

const getGlobalState = () => store( 'petsync' ).state;
const getGlobalActions = () => store( 'petsync' ).actions;

/**
 * Resolve pet ID from context — used by per-pet actions.
 */
function getPetIdFromContext() {
	const ctx = getContext();
	return {
		petId: ctx.petId ?? null,
		petName: ctx.petName ?? '',
	};
}

/**
 * Get the pet archive URL from context or DOM.
 */
function getArchiveUrl() {
	try {
		const ctx = getContext();
		if ( ctx.archiveUrl ) {
			return ctx.archiveUrl;
		}
	} catch {
		/* no context available */
	}
	return (
		document.querySelector( '[data-pets-archive-url]' )?.dataset
			.petsArchiveUrl || '/pets/'
	);
}

/**
 * The pets the comparison shows, in order: the block's own list.
 *
 * On the comparison page, the list comes from the link's ?compare=, which
 * may be someone else's comparison, not the visitor's own (#268). The
 * page's actions work on this list, never on one asked of the server: a
 * request from the browser can't carry the link, so the server answers
 * with the visitor's own list.
 *
 * @return {number[]} Pet IDs.
 */
function getPetsOnScreen() {
	const pets = getContext().comparisonPets;
	return Array.isArray( pets ) ? pets.map( ( pet ) => Number( pet.id ) ) : [];
}

/**
 * A link with these pets in its ?compare=. The commas stay as they are, as
 * the server writes them, so a shared link stays readable.
 *
 * @param {string}   base Link to start from.
 * @param {number[]} ids  Pets to compare.
 * @return {string} The link.
 */
function comparisonLink( base, ids ) {
	const url = new URL( base, window.location.origin );
	url.searchParams.delete( 'compare' );
	url.search += `${ url.search ? '&' : '?' }compare=${ ids.join( ',' ) }`;
	return url.toString();
}

/**
 * Show these pets: reload the comparison with them, or go to the pet
 * archive when fewer than two are left.
 *
 * Hard reloads, because the comparison block sits outside the grid's
 * router region (it's a sibling block in the template). Router navigation
 * only patches content inside its own region, so it can't update or
 * remove the comparison block.
 *
 * @param {number[]} ids        Pets to compare.
 * @param {string}   archiveUrl The pet archive.
 */
function showComparison( ids, archiveUrl ) {
	window.location.href =
		ids.length < 2
			? archiveUrl
			: comparisonLink( window.location.href, ids );
}

/**
 * The visitor's own saved comparison, asked of the server, which keeps a
 * logged-in visitor's list in their account. Null when it can't answer.
 *
 * @return {Promise<number[]|null>} Pet IDs.
 */
async function savedComparison() {
	try {
		const reply = await executeAbility( 'petsync/get-comparison', null, {
			method: 'GET',
		} );
		return Array.isArray( reply?.ids ) ? reply.ids.map( Number ) : null;
	} catch {
		return null;
	}
}

/**
 * Whether two lists hold the same pets, in any order.
 *
 * @param {number[]} a One list.
 * @param {number[]} b The other.
 * @return {boolean} The same pets.
 */
const samePets = ( a, b ) =>
	a.length === b.length && a.every( ( id ) => b.includes( id ) );

const { state, actions, callbacks } = store( 'petsync/comparison', {
	state: {
		/**
		 * Whether the current pet (from context) is favorited.
		 */
		get isFavorited() {
			const { petId } = getPetIdFromContext();
			if ( ! petId ) {
				return false;
			}
			return getGlobalState().favorites.includes( petId );
		},
	},

	actions: {
		/**
		 * Toggle favorite for the pet in this context.
		 */
		*toggleFavorite() {
			const { petId, petName } = getPetIdFromContext();
			if ( ! petId ) {
				return;
			}
			yield* doToggleFavorite( petId, petName );
		},

		/**
		 * Copy the current comparison URL to clipboard.
		 */
		*copyCompareUrl() {
			// The pets on screen, not a link asked of the server, which
			// would be the visitor's own list (#268).
			const link = comparisonLink( getArchiveUrl(), getPetsOnScreen() );
			try {
				const copied = yield copyToClipboard( link );
				if ( copied ) {
					getGlobalState().notification = text( 'linkCopied' );
					setTimeout(
						() => ( getGlobalState().notification = null ),
						3000
					);
					announce( text( 'comparisonLinkCopied' ) );
				}
			} catch ( error ) {
				console.error( 'Copy failed:', error );
			}
		},

		/**
		 * Clear comparison and redirect to the pet archive.
		 */
		*clearAndRedirect() {
			try {
				yield getGlobalActions().clearComparison();
			} catch {
				/* continue to redirect */
			}

			// Hard reload — the comparison block is outside the grid's
			// router region, so router navigation can't remove it.
			window.location.href = getArchiveUrl();
		},

		/**
		 * Remove a pet from the comparison on screen and show the rest.
		 *
		 * The visitor's own saved comparison loses the pet too when it is
		 * the list on screen. On a link to someone else's comparison it
		 * stays as it is: removing a pet only narrows the link (#268). This
		 * used to remove the pet from the visitor's own list and show what
		 * was left of that, so a visitor with no list of their own lost
		 * the whole comparison.
		 */
		*removeAndRefresh() {
			const { petId, petName } = getPetIdFromContext();
			if ( ! petId ) {
				return;
			}

			const onScreen = getPetsOnScreen();
			const remaining = onScreen.filter( ( id ) => id !== petId );
			const archiveUrl = getArchiveUrl();

			const gs = getGlobalState();
			gs.comparison = gs.comparison.filter( ( id ) => id !== petId );
			if ( gs.pets[ petId ] ) {
				gs.pets[ petId ].compared = false;
			}
			announce(
				petName
					? text( 'petRemovedFromComparison', petName )
					: text( 'removedFromComparison' )
			);

			// Without a link, the list on screen is the visitor's own. With
			// one, it is theirs only if their saved list holds the same pets.
			if ( gs.comparisonFromUrl ) {
				const saved = yield savedComparison();
				if ( ! saved || ! samePets( saved, onScreen ) ) {
					showComparison( remaining, archiveUrl );
					return;
				}
			}

			try {
				const { value: result, isLatest } = yield updateList(
					'comparison',
					() =>
						executeAbility( 'petsync/update-comparison', {
							action: 'remove',
							id: petId,
						} )
				);
				// Only the newest reply is the list. storage.set() writes the cookie the
				// next request carries, so an older reply must leave it to the server.
				if ( isLatest ) {
					gs.comparison = result.ids;
					storage.set( 'comparison', gs.comparison );
				}
			} catch ( error ) {
				console.error( 'Failed to remove from comparison:', error );
			}

			showComparison( remaining, archiveUrl );
		},
	},

	callbacks: {
		/**
		 * Initialize — sync favorites and comparison with server.
		 */
		init() {
			// This sync exists to pick up state the browser cannot know — a
			// logged-in user's saved list. It must only ever ADD information.
			//
			// It used to assign the result unconditionally, which broke the
			// shared-link path the Share button creates: arriving at
			// ?compare=… seeds the right list server-side, then this request —
			// which cannot carry the URL — comes back empty and overwrites it.
			// The count rendered (0) beside a full table, and the empty array
			// was persisted, wiping the visitor's OWN saved comparison.
			//
			// Two guards, because they cover different cases:
			//
			//   comparisonFromUrl — the server ranks the URL above user meta
			//   above the cookie. When the URL supplied the list, no answer
			//   from here can improve on it, including a non-empty one from a
			//   logged-in user's meta.
			//
			//   result.ids.length — otherwise, adopt the server's list only if
			//   it actually says something. An empty answer means "nothing
			//   stored for you", which is not a reason to discard what we have.
			//
			// Clearing remains possible: actions.clearComparison() writes an
			// empty list deliberately, and this guard does not touch it.
			if ( ! getGlobalState().comparisonFromUrl ) {
				executeAbility( 'petsync/get-comparison', null, {
					method: 'GET',
				} )
					.then( ( result ) => {
						getGlobalState().comparisonMax = result.max;

						if ( ! result.ids.length ) {
							return;
						}

						getGlobalState().comparison = result.ids;
						storage.set(
							'comparison',
							getGlobalState().comparison
						);
					} )
					.catch( () => {} );
			}

			executeAbility( 'petsync/get-favorites', null, { method: 'GET' } )
				.then( ( result ) => {
					// Same rule as above: an empty answer is not a reason to
					// discard a list the visitor already has.
					if ( ! result.favorites.length ) {
						return;
					}

					getGlobalState().favorites = result.favorites;
					storage.set( 'favorites', getGlobalState().favorites );
				} )
				.catch( () => {} );
		},
	},
} );

export { state, actions, callbacks };
