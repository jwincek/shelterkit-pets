<?php
/**
 * Interactivity Store Registration
 *
 * Centralizes all wp_interactivity_state() and wp_interactivity_config() calls.
 *
 * Also registers the plugin's script modules: see script_modules().
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

namespace Petsync\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register all interactivity stores and config.
 */
function register_stores(): void {
	// === Shared Config (non-reactive, available to all stores) ===
	wp_interactivity_config(
		'petsync',
		[
			'restUrl'         => rest_url(),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'maxCompare'      => 4,
			'features'        => [
				'serverFiltering' => true,
				'searchHighlight' => true,
			],
			'i18n'            => get_i18n_strings(),
			// A saved pet with one of these statuses is labeled with it in
			// the favorites, the compare bar and the comparison (#203).
			// Names, because pets cached from a card carry only the name.
			'adoptedStatuses' => \Petsync\Core\Pet_Visibility::adopted_status_names(),
		]
	);

	$comparison     = \Petsync_Helpers::get_comparison();
	$has_comparison = ! empty( $comparison );

	// === Global Store State ===
	wp_interactivity_state(
		'petsync',
		[
			'favorites'            => \Petsync_Helpers::get_favorites(),
			'comparison'           => $comparison,
			// Tells the client that this list came from the URL and is therefore
			// authoritative. Without it, comparison.js re-fetches over REST — a
			// request that cannot carry ?compare= — and overwrites this with the
			// visitor's own (empty) saved state.
			'comparisonFromUrl'    => \Petsync_Helpers::comparison_is_from_url(),
			'comparisonMax'        => 4,
			'pets'                 => array(),
			'isLoading'            => false,
			'notification'         => null,
			'noNotification'       => true,
			'_compareBarExpanded'  => $has_comparison,
			'_compareBarPrevCount' => count( $comparison ),
			'isCompareBarHidden'   => ! $has_comparison,
			'isCompareBarVisible'  => $has_comparison,
			// Button text for pet-actions (used by derived state getters).
			'_i18n'                => [
				'favorite'       => __( 'Favorite', 'shelterkit-pets' ),
				'unfavorite'     => __( 'Unfavorite', 'shelterkit-pets' ),
				'compare'        => __( 'Compare', 'shelterkit-pets' ),
				'comparing'      => __( 'Comparing', 'shelterkit-pets' ),
				'share'          => __( 'Share', 'shelterkit-pets' ),
				'copyLink'       => __( 'Copy link', 'shelterkit-pets' ),
				'copied'         => __( 'Copied!', 'shelterkit-pets' ),
				'copiedAnnounce' => __( 'Link copied to clipboard', 'shelterkit-pets' ),
			],
		]
	);

	// === Grid Store State ===
	wp_interactivity_state(
		'petsync/grid',
		[
			'isNavigating'          => false,
			'compatFiltersExpanded' => true,
		]
	);
}

/**
 * The plugin's script modules, by ID: each file and what it imports.
 *
 * Every module imports the others by these IDs, never by a relative path, and
 * each block's viewScriptModule in block.json names one. A module imported by
 * a path is a different module to the browser from the same file enqueued
 * under its ID, which carries ?ver=. Until #175, each block's view.js imported
 * the shared modules by path while PHP enqueued them by ID, so store.js,
 * utils.js, grid.js and favorites-modal.js loaded and ran twice. Each copy
 * kept its own module state, such as the scroll lock the gallery and the
 * favorites window share.
 *
 * `deps` must list exactly what the file imports: the import map lists only
 * what is declared, and a module whose import is missing from it fails to
 * load. ScriptModulesTest compares the two.
 *
 * `block` marks a module that a block loads as its viewScriptModule. It gets
 * what WordPress gives an interactive block's own view module: printed in
 * the footer, at low fetch priority.
 *
 * @since 3.1.0
 *
 * @return array<string, array{src: string, deps: list<string|array{id: string, import: string}>, block?: bool}>
 */
function script_modules(): array {
	$router = [
		'id'     => '@wordpress/interactivity-router',
		'import' => 'dynamic',
	];

	return [
		'petsync-utils'           => [
			'src'  => 'assets/js/utils.js',
			'deps' => [ '@wordpress/interactivity' ],
		],
		'petsync-store'           => [
			'src'  => 'assets/js/store.js',
			'deps' => [ '@wordpress/interactivity', 'petsync-utils' ],
		],
		'petsync-back-to-top'     => [
			'src'   => 'blocks/back-to-top/view.js',
			'deps'  => [ '@wordpress/interactivity' ],
			'block' => true,
		],
		'petsync-compare-bar'     => [
			'src'   => 'assets/js/interactivity/compare-bar.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store', 'petsync-utils' ],
			'block' => true,
		],
		'petsync-comparison'      => [
			'src'   => 'assets/js/interactivity/comparison.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store', 'petsync-utils' ],
			'block' => true,
		],
		'petsync-favorites-modal' => [
			'src'   => 'assets/js/interactivity/favorites-modal.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store', 'petsync-utils' ],
			'block' => true,
		],
		'petsync-filters'         => [
			'src'   => 'assets/js/interactivity/filters.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store', 'petsync-utils' ],
			'block' => true,
		],
		'petsync-gallery'         => [
			'src'   => 'assets/js/interactivity/gallery.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-favorites-modal', 'petsync-store' ],
			'block' => true,
		],
		'petsync-grid'            => [
			'src'   => 'assets/js/interactivity/grid.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store', 'petsync-utils', $router ],
			'block' => true,
		],
		'petsync-slider'          => [
			'src'   => 'assets/js/interactivity/slider.js',
			'deps'  => [ '@wordpress/interactivity', 'petsync-store' ],
			'block' => true,
		],
	];
}

/**
 * Register the script modules.
 *
 * Runs on init everywhere, not only on front-end pages that load pet
 * scripts. WordPress enqueues a block's viewScriptModule wherever the block
 * renders, the block editor included: it renders the post being edited while
 * the editor loads. A module enqueued there but never registered printed no
 * import map, and the grid's script failed with "Failed to resolve module
 * specifier @wordpress/interactivity" (#175). Registering costs nothing; only
 * enqueued modules are printed.
 */
function register_script_modules(): void {
	foreach ( script_modules() as $id => $module ) {
		wp_register_script_module(
			$id,
			PETSYNC_URL . $module['src'],
			$module['deps'],
			PETSYNC_VERSION,
			empty( $module['block'] ) ? [] : [
				'in_footer'     => true,
				'fetchpriority' => 'low',
			]
		);

		// When the router navigates to a page that needs a module the current
		// page lacks, such as the compare bar or the favorites window, it
		// loads only modules marked as safe to load on client navigation.
		if ( method_exists( wp_interactivity(), 'add_client_navigation_support_to_script_module' ) ) {
			wp_interactivity()->add_client_navigation_support_to_script_module( $id );
		}
	}
}

/**
 * Get translatable UI strings.
 */
function get_i18n_strings(): array {
	return [
		'added'             => __( 'Added to favorites', 'shelterkit-pets' ),
		'removed'           => __( 'Removed from favorites', 'shelterkit-pets' ),
		'compareAdd'        => __( 'Added to comparison', 'shelterkit-pets' ),
		'compareRemove'     => __( 'Removed from comparison', 'shelterkit-pets' ),
		'compareFull'       => __( 'Comparison is full (max 4)', 'shelterkit-pets' ),
		'copied'            => __( 'Link copied!', 'shelterkit-pets' ),
		'loading'           => __( 'Loading...', 'shelterkit-pets' ),
		'error'             => __( 'Something went wrong', 'shelterkit-pets' ),
		'noResults'         => __( 'No pets match your filters.', 'shelterkit-pets' ),
		'searchPlaceholder' => __( 'Search by name or breed…', 'shelterkit-pets' ),
	];
}
