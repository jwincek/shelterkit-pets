<?php
/**
 * Pet Listing Grid keeps its listing in step with the server after an
 * in-place update (#275).
 *
 * When the router updates the grid in place, WordPress merges the new
 * context into the old one without overwriting keys that are already
 * there. That keeps the filters the script set, but it kept `total` and
 * `petIds` at their first-load values too, so the "No pets match your
 * filters." message and the Favorites button's "(2 of 5)" count followed
 * the first page, not the results on screen. A watch on the element that
 * declares the context copies the server's values back. Only that element
 * sees them: read from a child, getServerContext() kept the first page's.
 * Pets has no JavaScript test runner, so this reads the script, as
 * KeyboardFocusTest does. GridServerContextMarkupTest covers the markup.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class GridServerContextTest extends TestCase {

	private const GRID = 'assets/js/interactivity/grid.js';

	/**
	 * The keys the server owns, as GridServerContextMarkupTest has them.
	 */
	private const RENDERED_LISTING_KEYS = array( 'total', 'totalPages', 'page', 'petIds', 'filterCounts' );

	/**
	 * The grid's script, without its comments.
	 */
	private static function script(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		$src = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . self::GRID ) );

		return (string) preg_replace( '#(?<![:\'"])//[^\n]*#', '', $src );
	}

	/**
	 * The body of a store getter, action or callback, two tabs in.
	 */
	private static function member( string $declaration ): string {
		$at = preg_match( '/\n\t\t' . preg_quote( $declaration, '/' ) . ' \{\n(.*?)\n\t\t\},?\n/s', self::script(), $m );
		self::assertSame( 1, $at, "the grid's store has $declaration" );

		return $m[1];
	}

	/**
	 * Whitespace-tolerant pattern for a piece of code.
	 */
	private static function code( string $code ): string {
		$parts = preg_split( '/\s+/', trim( $code ) );

		return '/' . implode( '\s*', array_map( static fn( string $part ): string => preg_quote( $part, '/' ), (array) $parts ) ) . '/';
	}

	/**
	 * The keys copied are the listing's, never the visitor's choices, which
	 * the script sets and the merge is there to keep.
	 */
	public function test_the_listings_keys_are_the_servers_alone(): void {
		$this->assertSame( 1, preg_match( '/const RENDERED_LISTING_KEYS = \[(.*?)\];/s', self::script(), $m ), 'the script lists the keys' );
		preg_match_all( "/'([A-Za-z]+)'/", $m[1], $keys );

		$this->assertSame( self::RENDERED_LISTING_KEYS, $keys[1] );
		foreach ( array( 'searchQuery', 'filters', 'compatFilters', 'sort', 'routerRegionId', 'archiveUrl', 'badgeType', 'perPage' ) as $choice ) {
			$this->assertNotContains( $choice, $keys[1], "$choice is the visitor's or the block's, not the listing's" );
		}
	}

	/**
	 * The watch copies each of them from the server's context.
	 */
	public function test_the_watch_copies_the_servers_listing_into_the_context(): void {
		$this->assertMatchesRegularExpression( self::code( 'import { store, getContext, getServerContext, getElement, withSyncEvent, } from \'@wordpress/interactivity\';' ), self::script() );
		$this->assertMatchesRegularExpression(
			self::code( 'const ctx = getContext(); const server = getServerContext(); for ( const key of RENDERED_LISTING_KEYS ) { if ( server && key in server ) { ctx[ key ] = server[ key ]; } }' ),
			self::member( 'syncRenderedListing()' )
		);
	}

	/**
	 * The empty message and the Favorites count read the context the watch
	 * keeps in step.
	 */
	public function test_the_counts_read_the_listing_in_the_context(): void {
		$this->assertMatchesRegularExpression( self::code( 'const ctx = getContext(); return ctx.total ?? ctx.petIds?.length ?? 0;' ), self::member( 'get visibleCount()' ) );
		$this->assertMatchesRegularExpression( self::code( 'return state.visibleCount > 0;' ), self::member( 'get hasVisiblePets()' ) );
		$this->assertMatchesRegularExpression( self::code( 'const viewIds = ctx.petIds?.map( ( p ) => p.id ?? p ) ?? [];' ), self::member( 'get favoritesInViewCount()' ) );
	}
}
