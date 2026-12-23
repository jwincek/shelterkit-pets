/**
 * Pet Compare Bar View Module
 *
 * v4.2.0: Fully declarative — no imperative DOM manipulation.
 *
 * Each slot has a context with { slotIndex, petId }. Derived getters
 * read getGlobalState().comparison[slotIndex] and resolve pet data from the
 * global pets cache. The server works out the same getters in
 * includes/blocks/class-derived-state.php, so it sends real HTML with the
 * right initial state (#261), and the client bindings update reactively
 * when comparison state changes. A getter used in the markup needs a
 * closure there too.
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
	adoptedLabel,
	text,
} from 'petsync-utils';
// The global petsync store: until #175 the block's view.js loaded it.
import 'petsync-store';

const getGlobalState = () => store( 'petsync' ).state;

const { state, actions, callbacks } = store( 'petsync/compare-bar', {
	state: {
		get comparisonCount() {
			return getGlobalState().comparison.length;
		},

		get isEmpty() {
			return getGlobalState().comparison.length === 0;
		},

		get isFull() {
			return (
				getGlobalState().comparison.length >=
				getGlobalState().comparisonMax
			);
		},

		get canCompare() {
			return getGlobalState().comparison.length >= 2;
		},

		get comparisonMax() {
			return getGlobalState().comparisonMax;
		},

		/**
		 * Per-slot derived getters.
		 * Each slot element has context.slotIndex set by the server.
		 */
		get slotPet() {
			const ctx = getContext();
			if ( typeof ctx.slotIndex !== 'number' ) {
				return null;
			}
			const petId = getGlobalState().comparison[ ctx.slotIndex ];
			return petId ? getGlobalState().pets[ petId ] : null;
		},

		get slotHasPet() {
			const ctx = getContext();
			if ( typeof ctx.slotIndex !== 'number' ) {
				return false;
			}
			return ctx.slotIndex < getGlobalState().comparison.length;
		},

		get slotImage() {
			const pet = state.slotPet;
			return pet?.image || pet?.thumb || '';
		},

		/**
		 * Whether this slot shows its pet's photo: only a pet that has one (#257).
		 */
		get slotShowsImage() {
			return state.slotHasPet && state.slotImage !== '';
		},

		/**
		 * Whether this slot shows a paw instead: a pet with no photo (#257).
		 */
		get slotShowsPlaceholder() {
			return state.slotHasPet && state.slotImage === '';
		},

		get slotName() {
			const pet = state.slotPet;
			return pet?.name || '';
		},

		/**
		 * The adopted status of the pet in this slot, or '' (#203).
		 */
		get slotStatus() {
			return adoptedLabel( state.slotPet );
		},

		get slotRemoveLabel() {
			const name = state.slotPet?.name;
			return name
				? text( 'removePetFromComparison', name )
				: text( 'removeFromComparison' );
		},
	},

	actions: {
		/**
		 * Remove the pet in this slot from comparison.
		 * Reads petId from the resolved comparison array via slotIndex.
		 */
		*removeFromSlot() {
			const ctx = getContext();
			const petId = getGlobalState().comparison[ ctx.slotIndex ];
			if ( ! petId ) {
				return;
			}

			// Optimistic update.
			getGlobalState().comparison = getGlobalState().comparison.filter(
				( id ) => id !== petId
			);
			if ( getGlobalState().pets[ petId ] ) {
				getGlobalState().pets[ petId ].compared = false;
			}
			announce( text( 'removedFromComparison' ) );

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
					getGlobalState().comparison = result.ids;
					storage.set( 'comparison', getGlobalState().comparison );
				}
			} catch ( error ) {
				if ( error.isLatest !== false ) {
					storage.set( 'comparison', getGlobalState().comparison );
				}
			}
		},

		*clearComparison() {
			yield store( 'petsync' ).actions.clearComparison();
		},

		/**
		 * Navigate to comparison page.
		 * Uses hard reload because the comparison block sits outside
		 * the grid's router region in the template.
		 */
		*viewComparison() {
			if ( getGlobalState().comparison.length < 2 ) {
				announce( text( 'compareNeedsTwo' ) );
				return;
			}

			const ctx = getContext();
			const archiveUrl =
				ctx.archiveUrl ||
				document.querySelector( '[data-pets-archive-url]' )?.dataset
					.petsArchiveUrl ||
				'/pets/';

			const url = new URL( archiveUrl, window.location.origin );
			url.searchParams.set(
				'compare',
				getGlobalState().comparison.join( ',' )
			);

			// On a pet's own page, pass its ID so the comparison page can
			// offer a "Continue viewing [Pet]" link back to it.
			if ( ctx.fromPetId ) {
				url.searchParams.set( 'from', String( ctx.fromPetId ) );
			}

			window.location.href = url.toString();
		},

		*shareComparison() {
			yield store( 'petsync' ).actions.shareComparison();
		},

		/**
		 * Toggle compare bar between expanded (full) and collapsed (pill).
		 */
		toggleBar() {
			const gs = getGlobalState();
			gs._compareBarExpanded = ! gs._compareBarExpanded;
			storage.set( 'compareBarExpanded', gs._compareBarExpanded );
		},

		/**
		 * Expand the bar (e.g. clicking the collapsed pill).
		 */
		expandBar() {
			const gs = getGlobalState();
			gs._compareBarExpanded = true;
			storage.set( 'compareBarExpanded', true );
		},
	},

	callbacks: {
		/**
		 * Initialize — restore the expand/collapse preference. It no longer
		 * saves the page's comparison as the visitor's: a page cache may have
		 * rendered the page for someone else (#206). store.js settles the list.
		 */
		init() {
			const gs = getGlobalState();

			// Restore user preference. Default to expanded.
			const savedPref = storage.get( 'compareBarExpanded' );
			gs._compareBarExpanded = savedPref !== null ? savedPref : true;

			// Seed the previous count so watchAutoExpand doesn't
			// false-trigger on the first evaluation.
			gs._compareBarPrevCount = gs.comparison.length;
		},

		/**
		 * Auto-expand the bar when the first pet is added to comparison.
		 * Tracks the previous count to detect the 0→1 transition only.
		 */
		watchAutoExpand() {
			const gs = getGlobalState();
			const count = gs.comparison.length;
			const prev = gs._compareBarPrevCount ?? 0;
			gs._compareBarPrevCount = count;

			// Only auto-expand on the 0→1 transition.
			if ( prev === 0 && count === 1 ) {
				gs._compareBarExpanded = true;
				storage.set( 'compareBarExpanded', true );
			}
		},
	},
} );

export { state, actions, callbacks };
