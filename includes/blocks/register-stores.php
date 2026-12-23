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
			// Only a logged-in visitor's page carries a REST nonce. A page
			// cache serves a logged-out visitor's page for days, a nonce lasts
			// 12–24 hours, and WordPress refuses a dead one even from a
			// visitor who isn't logged in, so every Favorite and Compare on a
			// day-old cached page failed (#206). A logged-out visitor's
			// requests need none: their lists are in their own cookies.
			'nonce'           => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			// Whether the lists in this page are the visitor's own. A
			// logged-out visitor's page may come from a page cache, rendered
			// for someone else (#206).
			'loggedIn'        => is_user_logged_in(),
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

	$favorites      = \Petsync_Helpers::get_favorites();
	$comparison     = \Petsync_Helpers::get_comparison();
	$has_comparison = ! empty( $comparison );

	// === Global Store State ===
	wp_interactivity_state(
		'petsync',
		[
			'favorites'            => $favorites,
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
		]
	);

	// The store's getters, for WordPress to work out each block's favorite
	// and compare buttons as it renders them (#264).
	wp_interactivity_state( 'petsync', Derived_State::store( $favorites, $comparison ) );

	// === Grid Store State ===
	wp_interactivity_state(
		'petsync/grid',
		[
			'isNavigating'          => false,
			'compatFiltersExpanded' => true,
			// Pet Filters' "Favorites only" button starts off (#264).
			'showFavoritesOnly'     => false,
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
 * The favorites button's text before any filter applies: "♥ Favorites", or
 * "♥ Favorites (3)" once the visitor has saved pets.
 *
 * favoritesFilterText in grid.js works it out in the browser. A block that
 * prints the button sets it as state too, because the server empties an
 * element whose text it can't work out, and on a block theme a block renders
 * before register_stores() has run.
 */
function favorites_button_text(): string {
	$strings = get_i18n_strings();
	$count   = count( \Petsync_Helpers::get_favorites() );

	return $count ? sprintf( $strings['favoritesCount'], $count ) : $strings['favoritesButton'];
}

/**
 * Every piece of text the visitor-facing scripts show or announce (#207).
 *
 * The scripts build some text themselves: toasts, the cards the favorites
 * window adds, button labels and screen-reader announcements. They read it
 * from here, through text() in utils.js, never from an English literal.
 * ScriptTextTest fails on a key a script uses that is missing here, on a key
 * no script uses, and on English written into a script.
 *
 * A name goes in through a placeholder, never by joining English around it,
 * because the order of the words differs between languages. A count goes in
 * brackets after a label, as in "♥ Favorites (3)": a script can't choose
 * between plural forms, and languages have up to six of them.
 *
 * @return array<string, string>
 */
function get_i18n_strings(): array {
	return [
		// Favorite and Compare buttons, on pet cards and the pet's page.
		'favorite'                 => __( 'Favorite', 'shelterkit-pets' ),
		'unfavorite'               => __( 'Unfavorite', 'shelterkit-pets' ),
		'compare'                  => __( 'Compare', 'shelterkit-pets' ),
		'comparing'                => __( 'Comparing', 'shelterkit-pets' ),
		/* translators: %s: pet name. A screen-reader label for the Favorite button. */
		'favoritePet'              => __( 'Favorite %s', 'shelterkit-pets' ),
		/* translators: %s: pet name. A screen-reader label for the Favorite button of a pet already favorited. */
		'unfavoritePet'            => __( 'Unfavorite %s', 'shelterkit-pets' ),
		/* translators: %s: pet name */
		'addPetToComparison'       => __( 'Add %s to comparison', 'shelterkit-pets' ),
		'addToComparison'          => __( 'Add to comparison', 'shelterkit-pets' ),
		/* translators: %s: pet name */
		'removePetFromComparison'  => __( 'Remove %s from comparison', 'shelterkit-pets' ),
		'removeFromComparison'     => __( 'Remove from comparison', 'shelterkit-pets' ),
		/* translators: %s: pet name */
		'removePetFromFavorites'   => __( 'Remove %s from favorites', 'shelterkit-pets' ),
		'removeFromFavorites'      => __( 'Remove from favorites', 'shelterkit-pets' ),

		// Messages after Favorite and Compare.
		/* translators: %s: pet name */
		'petAddedToFavorites'      => __( '%s added to favorites', 'shelterkit-pets' ),
		'addedToFavorites'         => __( 'Added to favorites', 'shelterkit-pets' ),
		/* translators: %s: pet name */
		'petRemovedFromFavorites'  => __( '%s removed from favorites', 'shelterkit-pets' ),
		'removedFromFavorites'     => __( 'Removed from favorites', 'shelterkit-pets' ),
		'favoritesFailed'          => __( 'Your favorites could not be updated. Please try again.', 'shelterkit-pets' ),
		'favoritesCleared'         => __( 'All favorites cleared', 'shelterkit-pets' ),
		'favoritesNotCleared'      => __( 'Your favorites could not be cleared, so they are still saved.', 'shelterkit-pets' ),
		/* translators: 1: pet name, 2: number of pets in the comparison, 3: the most it can hold */
		'petAddedToComparison'     => __( '%1$s added to comparison (%2$d/%3$d)', 'shelterkit-pets' ),
		/* translators: 1: number of pets in the comparison, 2: the most it can hold */
		'addedToComparison'        => __( 'Added to comparison (%1$d/%2$d)', 'shelterkit-pets' ),
		/* translators: %s: pet name */
		'petRemovedFromComparison' => __( '%s removed from comparison', 'shelterkit-pets' ),
		'removedFromComparison'    => __( 'Removed from comparison', 'shelterkit-pets' ),
		/* translators: %d: the most pets a comparison can hold */
		'comparisonFull'           => __( 'Comparison is full (max %d)', 'shelterkit-pets' ),
		'comparisonFailed'         => __( 'The comparison could not be updated. Please try again.', 'shelterkit-pets' ),
		'comparisonCleared'        => __( 'Comparison cleared', 'shelterkit-pets' ),
		'compareNeedsTwo'          => __( 'Add at least 2 pets to compare', 'shelterkit-pets' ),
		'shareNeedsTwo'            => __( 'Add at least 2 pets to share', 'shelterkit-pets' ),

		// Sharing.
		'comparePets'              => __( 'Compare Pets', 'shelterkit-pets' ),
		'copyLink'                 => __( 'Copy link', 'shelterkit-pets' ),
		'copied'                   => __( 'Copied!', 'shelterkit-pets' ),
		'linkCopied'               => __( 'Link copied!', 'shelterkit-pets' ),
		'linkCopiedToClipboard'    => __( 'Link copied to clipboard', 'shelterkit-pets' ),
		'comparisonLinkCopied'     => __( 'Comparison link copied', 'shelterkit-pets' ),
		'linkNotCopied'            => __( 'The link could not be copied', 'shelterkit-pets' ),

		// Cards the favorites window builds.
		'badgeNew'                 => __( 'New', 'shelterkit-pets' ),
		'badgeSpecialNeeds'        => __( 'Special Needs', 'shelterkit-pets' ),
		'badgeBondedPair'          => __( 'Bonded Pair', 'shelterkit-pets' ),
		'adoptTogetherWith'        => __( 'Must adopt together with:', 'shelterkit-pets' ),
		'clearAllFavorites'        => __( 'Clear all favorites', 'shelterkit-pets' ),
		'tapAgainToConfirm'        => __( 'Tap again to confirm', 'shelterkit-pets' ),

		// Filters, search and sorting.
		/* translators: %s: a filter's name, such as Species */
		'filteredBy'               => __( 'Filtered by %s', 'shelterkit-pets' ),
		/* translators: %s: a filter's name, such as Species */
		'filterCleared'            => __( '%s filter cleared', 'shelterkit-pets' ),
		/* translators: %s: a filter's name, such as Good with dogs */
		'filterOn'                 => __( '%s filter on', 'shelterkit-pets' ),
		/* translators: %s: a filter's name, such as Good with dogs */
		'filterOff'                => __( '%s filter off', 'shelterkit-pets' ),
		'filterRemoved'            => __( 'Filter removed', 'shelterkit-pets' ),
		'filtersCleared'           => __( 'All filters cleared', 'shelterkit-pets' ),
		/* translators: %s: the words searched for */
		'searchingFor'             => __( 'Searching for “%s”', 'shelterkit-pets' ),
		'searchCleared'            => __( 'Search cleared', 'shelterkit-pets' ),
		'sortUpdated'              => __( 'Sort updated', 'shelterkit-pets' ),
		'sortReset'                => __( 'Sort reset to default', 'shelterkit-pets' ),

		// The pet grid's favorites button.
		'favoritesButton'          => __( "\u{2665} Favorites", 'shelterkit-pets' ),
		/* translators: %d: number of pets the visitor has favorited */
		'favoritesCount'           => __( '♥ Favorites (%d)', 'shelterkit-pets' ),
		/* translators: 1: number of favorited pets the filters show, 2: number of pets the visitor has favorited */
		'favoritesCountOf'         => __( '♥ Favorites (%1$d of %2$d)', 'shelterkit-pets' ),
		/* translators: %d: number of favorited pets shown */
		'showingFavorites'         => __( 'Showing favorites (%d)', 'shelterkit-pets' ),
		'noFavoritesMatch'         => __( 'No favorites match your current filters', 'shelterkit-pets' ),
		'noFavoritesMatchShort'    => __( 'No favorites match filters', 'shelterkit-pets' ),
		'showingAllPets'           => __( 'Showing all pets', 'shelterkit-pets' ),
	];
}
