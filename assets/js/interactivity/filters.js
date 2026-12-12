/**
 * Pet Filters View Module
 *
 * The Pet Filters block is a plain form: Apply Filters opens the pets page
 * with the visitor's choices, and its grid filters by them. This script only
 * announces each change to screen readers and opens and closes More Filters.
 * Most filter logic lives in the grid module.
 *
 * Until 3.2.0 it also kept the choices in a context the block never gave it,
 * so every change threw (#209).
 *
 * @package
 * @since 1.0.0
 */

import { store, getContext } from '@wordpress/interactivity';
import { announce, text } from 'petsync-utils';
// The global petsync store: until #175 the block's view.js loaded it.
import 'petsync-store';

const { actions } = store( 'petsync/filters', {
	actions: {
		handleFilterChange( event ) {
			const select = event.target;
			const label = select.dataset.filterLabel || select.name;
			announce(
				select.value
					? text( 'filteredBy', label )
					: text( 'filterCleared', label )
			);
		},

		handleCompatFilterChange( event ) {
			const input = event.target;
			const label = input.dataset.filterLabel || input.name;
			announce(
				input.checked
					? text( 'filterOn', label )
					: text( 'filterOff', label )
			);
		},

		toggleCompatFilters() {
			const ctx = getContext();
			ctx.expanded = ! ctx.expanded;
		},
	},
} );

export { actions };
