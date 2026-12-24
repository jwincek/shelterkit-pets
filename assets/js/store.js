/**
 * Petstablished Global Store
 *
 * Root 'petsync' namespace — shared state across all pet blocks.
 *
 * Provides: favorites, comparison, pets cache, notifications, gallery
 * lightbox, and comparison-page actions.
 *
 * Block-specific UI stores (grid, slider, filters, compare-bar, gallery,
 * favorites-modal) live in assets/js/interactivity/ under their own child
 * namespaces and cross-reference this root store via imports.
 *
 * v4.2.0: Removed favorites-as-filter (toggleShowFavorites, showAllFavorites).
 * Favorites are now a standalone modal, not a grid filter mode.
 * Router-based navigation for comparison actions.
 *
 * @package
 * @since 1.0.0
 */

import {
	store,
	getConfig,
	getContext,
	getElement,
} from '@wordpress/interactivity';
import {
	storage,
	announce,
	executeAbility,
	updateList,
	copyToClipboard,
	text,
} from 'petsync-utils';

/**
 * Resolve petId from context or DOM — used by actions that operate
 * on "the current pet" (favorite toggle, comparison toggle, etc.).
 */
const getPetIdFromContext = () => {
	try {
		const ctx = getContext();
		if ( ctx?.petId ) {
			return { petId: ctx.petId, petName: ctx.petName };
		}
	} catch {}
	try {
		const el = getElement();
		if ( el?.ref ) {
			const petId =
				el.ref.dataset?.petId ||
				el.ref.closest( '[data-pet-id]' )?.dataset?.petId;
			if ( petId ) {
				return { petId: parseInt( petId, 10 ), petName: null };
			}
			const contextEl = el.ref.closest( '[data-wp-context]' );
			if ( contextEl ) {
				try {
					const ctxData = JSON.parse( contextEl.dataset.wpContext );
					if ( ctxData?.petId ) {
						return {
							petId: ctxData.petId,
							petName: ctxData.petName,
						};
					}
				} catch {}
			}
		}
	} catch {}
	return { petId: null, petName: null };
};

/**
 * Helper: get the archive URL from context, DOM, or fallback.
 */
const getArchiveUrl = () => {
	try {
		const ctx = getContext();
		if ( ctx?.archiveUrl ) {
			return ctx.archiveUrl;
		}
	} catch {}
	return (
		document.querySelector( '[data-pets-archive-url]' )?.dataset
			.petsArchiveUrl || '/pets/'
	);
};

/* =========================================================================
 * Shared helper generators
 *
 * These are importable by child-namespace stores (grid, modal, compare-bar)
 * so they can pass petId explicitly — avoiding the cross-namespace
 * getContext() problem where the root store can't read child context.
 * ========================================================================= */

/**
 * Toast + screen-reader notification.
 *
 * Writes to state.notification, which the petsync/pet-toast block (an
 * aria-live region in the pet-floating-ui part) renders visibly and
 * announces. On pages without that block, fall back to the SR-only
 * announcer so messages are never lost. Calling announce()
 * unconditionally would double-announce wherever the toast exists.
 *
 * @param {string} message The message to show.
 */
let toastTimer;
function showToast( message ) {
	const s = store( 'petsync' ).state;
	s.notification = message;
	if ( ! document.querySelector( '.pet-toast' ) ) {
		announce( message );
	}
	clearTimeout( toastTimer );
	toastTimer = setTimeout( () => {
		s.notification = null;
	}, 3000 );
}

/**
 * Core favorites toggle logic. Accepts petId explicitly.
 *
 * @param {number}      petId   Pet post ID.
 * @param {string|null} petName Pet display name (for announcements).
 */
function* doToggleFavorite( petId, petName ) {
	if ( ! petId ) {
		return;
	}
	const s = store( 'petsync' ).state;
	const wasIn = s.favorites.includes( petId );

	// Optimistic update.
	s.favorites = wasIn
		? s.favorites.filter( ( id ) => id !== petId )
		: [ ...s.favorites, petId ];
	if ( s.pets[ petId ] ) {
		s.pets[ petId ].favorited = ! wasIn;
	}

	const name = petName || s.pets[ petId ]?.name;
	if ( wasIn ) {
		showToast(
			name
				? text( 'petRemovedFromFavorites', name )
				: text( 'removedFromFavorites' )
		);
	} else {
		showToast(
			name
				? text( 'petAddedToFavorites', name )
				: text( 'addedToFavorites' )
		);
	}

	try {
		const { value: result, isLatest } = yield updateList( 'favorites', () =>
			executeAbility( 'petsync/toggle-favorite', { id: petId } )
		);
		// Only the newest reply is the list. storage.set() writes the cookie the
		// next request carries, so an older reply must leave it to the server.
		if ( isLatest ) {
			s.favorites = result.favorites;
			storage.set( 'favorites', s.favorites );
		}
	} catch ( error ) {
		// Rollback state and localStorage.
		s.favorites = wasIn
			? [ ...s.favorites, petId ]
			: s.favorites.filter( ( id ) => id !== petId );
		if ( s.pets[ petId ] ) {
			s.pets[ petId ].favorited = wasIn;
		}
		if ( error.isLatest !== false ) {
			storage.set( 'favorites', s.favorites );
		}
		console.error( 'Failed to toggle favorite:', error );
		showToast( text( 'favoritesFailed' ) );
	}
}

/**
 * Core comparison toggle logic. Accepts petId explicitly.
 *
 * @param {number}      petId   Pet post ID.
 * @param {string|null} petName Pet display name (for announcements).
 */
function* doToggleComparison( petId, petName ) {
	if ( ! petId ) {
		return;
	}
	const s = store( 'petsync' ).state;
	const wasIn = s.comparison.includes( petId );

	if ( ! wasIn && s.comparison.length >= s.comparisonMax ) {
		showToast( text( 'comparisonFull', s.comparisonMax ) );
		return;
	}

	s.comparison = wasIn
		? s.comparison.filter( ( id ) => id !== petId )
		: [ ...s.comparison, petId ];
	if ( s.pets[ petId ] ) {
		s.pets[ petId ].compared = ! wasIn;
	}

	const name = petName || s.pets[ petId ]?.name;
	if ( wasIn ) {
		showToast(
			name
				? text( 'petRemovedFromComparison', name )
				: text( 'removedFromComparison' )
		);
	} else {
		const count = s.comparison.length;
		showToast(
			name
				? text( 'petAddedToComparison', name, count, s.comparisonMax )
				: text( 'addedToComparison', count, s.comparisonMax )
		);
	}

	try {
		const { value: result, isLatest } = yield updateList(
			'comparison',
			() =>
				executeAbility( 'petsync/update-comparison', {
					action: wasIn ? 'remove' : 'add',
					id: petId,
				} )
		);
		// Only the newest reply is the list. storage.set() writes the cookie the
		// next request carries, so an older reply must leave it to the server.
		if ( isLatest ) {
			s.comparison = result.ids;
			storage.set( 'comparison', s.comparison );
		}
		s.comparisonMax = result.max;
	} catch ( error ) {
		s.comparison = wasIn
			? [ ...s.comparison, petId ]
			: s.comparison.filter( ( id ) => id !== petId );
		if ( s.pets[ petId ] ) {
			s.pets[ petId ].compared = wasIn;
		}
		console.error( 'Failed to update comparison:', error );
		showToast( text( 'comparisonFailed' ) );
	}
}

/* =========================================================================
 * Store definition
 * ========================================================================= */

const { state, actions } = store( 'petsync', {
	/* -----------------------------------------------------------------
	 * STATE
	 * ----------------------------------------------------------------- */

	state: {
		// favorites and comparison are provided by the server via
		// wp_interactivity_state() in register-stores.php.
		// Do NOT declare defaults here — store() merges client state
		// ON TOP of server state, so [] would overwrite the hydrated values.
		comparisonMax: 4,
		pets: {},
		isLoading: false,
		notification: null,

		// Gallery lightbox state removed — owned by petsync/gallery store
		// (see assets/js/interactivity/gallery.js).

		/* --- Derived: favorites & comparison counts --- */

		get favoritesCount() {
			return state.favorites.length;
		},
		get comparisonCount() {
			return state.comparison.length;
		},
		get isCompareBarHidden() {
			return state.comparison.length === 0;
		},
		get isCompareBarVisible() {
			return state.comparison.length > 0;
		},
		get noNotification() {
			return ! state.notification;
		},
		get isCompareBarExpanded() {
			return state._compareBarExpanded ?? true;
		},
		get canAddToComparison() {
			return state.comparison.length < state.comparisonMax;
		},

		get isFavorited() {
			const { petId } = getPetIdFromContext();
			return petId ? state.favorites.includes( petId ) : false;
		},
		get isInComparison() {
			const { petId } = getPetIdFromContext();
			return petId ? state.comparison.includes( petId ) : false;
		},
		get isCompareDisabled() {
			const { petId } = getPetIdFromContext();
			if ( ! petId ) {
				return true;
			}
			return (
				! state.comparison.includes( petId ) &&
				state.comparison.length >= state.comparisonMax
			);
		},
		get currentPet() {
			const { petId } = getPetIdFromContext();
			return petId ? state.pets[ petId ] : null;
		},
		get comparedPets() {
			return state.comparison
				.map( ( id ) => state.pets[ id ] )
				.filter( Boolean );
		},

		/* --- Derived: accessible labels (pet-card / pet-actions) --- */

		get favoriteLabel() {
			const { petId, petName } = getPetIdFromContext();
			const name = petName || state.pets[ petId ]?.name;
			if ( state.favorites.includes( petId ) ) {
				return name
					? text( 'unfavoritePet', name )
					: text( 'unfavorite' );
			}
			return name ? text( 'favoritePet', name ) : text( 'favorite' );
		},
		get compareLabel() {
			const { petId, petName } = getPetIdFromContext();
			const name = petName || state.pets[ petId ]?.name;
			if ( state.comparison.includes( petId ) ) {
				return name
					? text( 'removePetFromComparison', name )
					: text( 'removeFromComparison' );
			}
			return name
				? text( 'addPetToComparison', name )
				: text( 'addToComparison' );
		},

		/* --- Derived: button text (pet-actions) --- */

		get favoriteButtonText() {
			return state.isFavorited
				? text( 'unfavorite' )
				: text( 'favorite' );
		},
		get compareButtonText() {
			return state.isInComparison
				? text( 'comparing' )
				: text( 'compare' );
		},

		/* --- Derived: share dropdown (pet-actions) --- */

		get isShareMenuOpen() {
			const ctx = getContext();
			return ctx._shareMenuOpen ?? false;
		},
		get hasNativeShare() {
			return typeof navigator !== 'undefined' && !! navigator.share;
		},
		get isLinkCopied() {
			const ctx = getContext();
			return ctx._linkCopied ?? false;
		},
		get copyButtonText() {
			const ctx = getContext();
			return ctx._linkCopied ? text( 'copied' ) : text( 'copyLink' );
		},
	},

	/* -----------------------------------------------------------------
	 * ACTIONS
	 * ----------------------------------------------------------------- */

	actions: {
		/* === Favorites === */

		/**
		 * Toggle favorite — directive handler.
		 *
		 * When called from a data-wp-on--click directive on an element whose
		 * context (in the petsync namespace) contains petId,
		 * getPetIdFromContext() finds it directly. Child namespaces (grid,
		 * modal) should import and call doToggleFavorite() instead.
		 */
		*toggleFavorite() {
			const { petId, petName: ctxPetName } = getPetIdFromContext();
			yield* doToggleFavorite( petId, ctxPetName );
		},

		/**
		 * Open the favorites modal.
		 * Used by the deprecated pet-favorites-toggle block for backward compat.
		 * Finds the favorites modal trigger and clicks it.
		 */
		openFavoritesModal() {
			const trigger = document.querySelector(
				'.pet-favorites-modal__trigger'
			);
			if ( trigger ) {
				trigger.click();
			}
		},

		/* === Comparison === */

		*toggleComparison() {
			const { petId, petName: ctxPetName } = getPetIdFromContext();
			yield* doToggleComparison( petId, ctxPetName );
		},

		*removeFromComparison() {
			const { petId, petName: ctxPetName } = getPetIdFromContext();
			if ( ! petId ) {
				return;
			}
			state.comparison = state.comparison.filter(
				( id ) => id !== petId
			);
			if ( state.pets[ petId ] ) {
				state.pets[ petId ].compared = false;
			}
			const petName = ctxPetName || state.pets[ petId ]?.name;
			announce(
				petName
					? text( 'petRemovedFromComparison', petName )
					: text( 'removedFromComparison' )
			);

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
					state.comparison = result.ids;
					storage.set( 'comparison', state.comparison );
				}
			} catch ( error ) {
				state.comparison = [ ...state.comparison, petId ];
				if ( state.pets[ petId ] ) {
					state.pets[ petId ].compared = true;
				}
				console.error( 'Failed to remove from comparison:', error );
			}
		},

		*clearComparison() {
			const oldComparison = [ ...state.comparison ];
			oldComparison.forEach( ( id ) => {
				if ( state.pets[ id ] ) {
					state.pets[ id ].compared = false;
				}
			} );
			state.comparison = [];
			announce( text( 'comparisonCleared' ) );

			try {
				const { isLatest } = yield updateList( 'comparison', () =>
					executeAbility( 'petsync/update-comparison', {
						action: 'clear',
					} )
				);
				// A pet added since is still on its way; its reply sets the list.
				if ( isLatest ) {
					storage.set( 'comparison', [] );
				}
			} catch ( error ) {
				state.comparison = oldComparison;
				oldComparison.forEach( ( id ) => {
					if ( state.pets[ id ] ) {
						state.pets[ id ].compared = true;
					}
				} );
				console.error( 'Failed to clear comparison:', error );
			}
		},

		*viewComparison() {
			if ( state.comparison.length < 2 ) {
				announce( text( 'compareNeedsTwo' ) );
				return;
			}
			const archiveUrl = getArchiveUrl();
			const compareUrl = new URL( archiveUrl, window.location.origin );
			compareUrl.searchParams.set(
				'compare',
				state.comparison.join( ',' )
			);
			// Hard reload — the comparison block is outside the grid's
			// router region, so router navigation can't render it.
			window.location.href = compareUrl.toString();
		},

		*shareComparison() {
			if ( state.comparison.length < 2 ) {
				announce( text( 'shareNeedsTwo' ) );
				return;
			}
			try {
				const result = yield executeAbility(
					'petsync/get-comparison',
					null,
					{ method: 'GET' }
				);
				if ( navigator.share ) {
					yield navigator.share( {
						title: text( 'comparePets' ),
						url: result.shareUrl,
					} );
				} else {
					const copied = yield copyToClipboard( result.shareUrl );
					if ( copied ) {
						showToast( text( 'linkCopied' ) );
					}
				}
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					console.error( 'Share failed:', error );
				}
			}
		},

		/* === Pet cache & misc === */

		cachePet( pet ) {
			if ( ! pet?.id ) {
				return;
			}
			state.pets[ pet.id ] = {
				...state.pets[ pet.id ],
				...pet,
				favorited: state.favorites.includes( pet.id ),
				compared: state.comparison.includes( pet.id ),
			};
		},

		cachePets( pets ) {
			if ( ! Array.isArray( pets ) ) {
				return;
			}
			pets.forEach( ( pet ) => actions.cachePet( pet ) );
		},

		notify( message ) {
			showToast( message );
		},

		clearNotification() {
			state.notification = null;
		},

		/* === Share dropdown === */

		// _shareMenuOpen and _linkCopied live in each Pet Actions block's own
		// context, which its render.php declares. A key it doesn't declare
		// lands on Pet Details' context and every Pet Actions shares it (#281).
		toggleShareMenu() {
			const ctx = getContext();
			ctx._shareMenuOpen = ! ( ctx._shareMenuOpen ?? false );
			// Reset copy state when opening.
			if ( ctx._shareMenuOpen ) {
				ctx._linkCopied = false;
			}
		},

		closeShareMenu() {
			const ctx = getContext();
			ctx._shareMenuOpen = false;
		},

		closeShareMenuOnOutsideClick( event ) {
			const ctx = getContext();
			if ( ! ( ctx._shareMenuOpen ?? false ) ) {
				return;
			}
			const { ref } = getElement();
			const wrapper = ref?.closest( '.pet-actions__share-wrapper' );
			if ( wrapper && ! wrapper.contains( event.target ) ) {
				ctx._shareMenuOpen = false;
			}
		},

		closeShareMenuOnEscape( event ) {
			const ctx = getContext();
			if ( event.key === 'Escape' && ( ctx._shareMenuOpen ?? false ) ) {
				ctx._shareMenuOpen = false;
				event.preventDefault();

				// Focus on one of the menu's items would go with the menu, and
				// the next Tab would start from the top of the page (#269).
				const { ref } = getElement();
				const wrapper = ref?.closest( '.pet-actions__share-wrapper' );
				if ( wrapper?.contains( ref.ownerDocument.activeElement ) ) {
					wrapper
						.querySelector( '.pet-actions__button--share' )
						?.focus();
				}
			}
		},

		nativeShare() {
			const ctx = getContext();
			const petUrl = ctx.petUrl || window.location.href;
			ctx._shareMenuOpen = false;
			if ( navigator.share ) {
				navigator
					.share( {
						title: ctx.petName || document.title,
						url: petUrl,
					} )
					.catch( () => {} );
			}
		},

		copyPetLink() {
			const ctx = getContext();
			const petUrl = ctx.petUrl || window.location.href;
			if ( navigator.clipboard ) {
				navigator.clipboard
					.writeText( petUrl )
					.then( () => {
						ctx._linkCopied = true;
						announce( text( 'linkCopiedToClipboard' ) );
						// Reset after 2 seconds.
						setTimeout( () => {
							ctx._linkCopied = false;
						}, 2000 );
					} )
					.catch( () => {
						announce( text( 'linkNotCopied' ) );
					} );
			}
		},
	},
} );

/* -----------------------------------------------------------------
 * THE VISITOR'S OWN LISTS (#206)
 * ----------------------------------------------------------------- */

/*
 * A page cache stores a page rendered for one logged-out visitor and serves
 * it to the next ones, with the first visitor's favorites and comparison in
 * its state. Start-up code then saved those lists as each later visitor's
 * own: a new visitor took on someone else's lists, and a returning one lost
 * theirs to the empty lists of a page cached for a visitor with none.
 *
 * So for a logged-out visitor the page's lists are only a first guess. Their
 * own are in their cookies, which no page cache sees: when those differ from
 * the page, the page's lists are replaced, from the server when there is
 * anything to fetch, so that pets that are gone are dropped (#203). Changes
 * go through updateList(), so a click made meanwhile is not overwritten.
 * Nothing here saves the page's lists as the visitor's.
 *
 * A logged-in visitor's lists come from their account, and page caches do
 * not serve logged-in visitors.
 */

/**
 * Whether two lists hold the same pet IDs in the same order.
 *
 * @param {Array} a One list.
 * @param {Array} b The other.
 * @return {boolean} The same.
 */
const sameIds = ( a, b ) =>
	a.length === b.length &&
	a.every( ( id, i ) => Number( id ) === Number( b[ i ] ) );

const ownLists = [
	[ 'favorites', 'petsync/get-favorites', ( reply ) => reply.favorites ],
	[ 'comparison', 'petsync/get-comparison', ( reply ) => reply.ids ],
];

if ( ! getConfig( 'petsync' )?.loggedIn ) {
	ownLists.forEach( ( [ list, ability, idsIn ] ) => {
		// A shared comparison link's list is the page's own, by design.
		if ( list === 'comparison' && state.comparisonFromUrl ) {
			return;
		}

		const own = storage.own( list );
		if ( sameIds( own, state[ list ] || [] ) ) {
			return;
		}
		if ( ! own.length ) {
			state[ list ] = [];
			return;
		}

		updateList( list, () =>
			executeAbility( ability, null, { method: 'GET' } )
		)
			.then( ( { value, isLatest } ) => {
				if ( ! isLatest || ! Array.isArray( idsIn( value ) ) ) {
					return;
				}
				if ( value.pets?.length ) {
					actions.cachePets( value.pets );
				}
				state[ list ] = idsIn( value );
				storage.set( list, state[ list ] );
			} )
			.catch( () => {} );
	} );
}

export {
	state,
	actions,
	storage,
	announce,
	executeAbility,
	doToggleFavorite,
	doToggleComparison,
};
