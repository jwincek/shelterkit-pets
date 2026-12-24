<?php
/**
 * The favorites modal's cards fit its panel (#276), and their links close
 * the modal without an error (#277).
 *
 * A pet with a long details line widened every column past the panel,
 * which cut the cards off: a 1fr column is never narrower than its
 * content's minimum width, and the details line doesn't wrap. A click on a
 * pet's link, or a bonded partner's, threw "Cannot read properties of
 * undefined (reading 'context')": the modal's grid listener is a plain
 * listener, outside the Interactivity API's scope, and called getContext().
 * Pets has no JavaScript test runner, so this reads the script and the
 * stylesheet, as KeyboardFocusTest does.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FavoritesModalCardsTest extends TestCase {

	private const MODAL = 'assets/js/interactivity/favorites-modal.js';
	private const STYLE = 'blocks/pet-favorites-modal/style.css';

	/**
	 * A file of the plugin.
	 */
	private static function file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
	}

	/**
	 * A script or stylesheet of the plugin, without its comments.
	 */
	private static function source( string $path ): string {
		$src = (string) preg_replace( '#/\*.*?\*/#s', '', self::file( $path ) );

		return (string) preg_replace( '#(?<![:\'"])//[^\n]*#', '', $src );
	}

	/**
	 * The body of a function of the script's own.
	 */
	private static function helper( string $name ): string {
		$at = preg_match( '/\nfunction ' . preg_quote( $name, '/' ) . '\([^)]*\) \{\n(.*?)\n\}\n/s', self::source( self::MODAL ), $m );
		self::assertSame( 1, $at, "the script defines the function $name()" );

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
	 * The value of one property in every rule for a selector, media queries
	 * included, in the order they appear.
	 *
	 * @return string[]
	 */
	private static function values( string $selector, string $property ): array {
		preg_match_all( '/(?:^|[{}])\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', self::source( self::STYLE ), $rules );

		$values = array();
		foreach ( $rules[1] as $body ) {
			if ( preg_match( '/(?:^|;)\s*' . preg_quote( $property, '/' ) . '\s*:\s*([^;]+);/', $body, $m ) ) {
				$values[] = trim( $m[1] );
			}
		}

		return $values;
	}

	// ── #276: the cards fit the panel ────────────────────────────────────────

	/**
	 * One column on a phone and two from 480px, each allowed to shrink below
	 * its content, so the details line is shortened instead of widening it.
	 */
	public function test_the_columns_can_shrink_below_their_content(): void {
		$columns = self::values( '.pet-favorites-modal__grid', 'grid-template-columns' );

		$this->assertSame( array( 'minmax(0, 1fr)', 'repeat(2, minmax(0, 1fr))' ), $columns );
		foreach ( $columns as $value ) {
			$this->assertDoesNotMatchRegularExpression( '/(?<!minmax\(0, )\b1fr\b/', $value, "no column with a content-sized minimum: $value" );
		}
	}

	/**
	 * The details line is shortened with an ellipsis, as it was meant to be.
	 */
	public function test_the_details_line_ends_in_an_ellipsis(): void {
		$this->assertSame( array( 'nowrap' ), self::values( '.pet-favorites-modal__card-meta', 'white-space' ) );
		$this->assertSame( array( 'hidden' ), self::values( '.pet-favorites-modal__card-meta', 'overflow' ) );
		$this->assertSame( array( 'ellipsis' ), self::values( '.pet-favorites-modal__card-meta', 'text-overflow' ) );
	}

	// ── #277: the links close the modal ──────────────────────────────────────

	/**
	 * The listener keeps the scope of syncCards, which binds it.
	 */
	public function test_the_grid_listener_runs_in_the_modals_scope(): void {
		$this->assertMatchesRegularExpression( self::code( 'import { store, getContext, getElement, withScope, } from \'@wordpress/interactivity\';' ), self::source( self::MODAL ) );

		$bind = self::helper( 'bindGridDelegation' );
		$this->assertMatchesRegularExpression( self::code( "grid.addEventListener( 'click', withScope( handleClick ) );" ), $bind );
		$this->assertSame( 1, substr_count( $bind, 'grid.addEventListener(' ), 'one listener on the grid, the scoped one' );
		$this->assertStringNotContainsString( 'getContext(', $bind, 'the listener reaches the modal through its actions' );
	}

	/**
	 * A pet's link and a bonded partner's close the modal through
	 * closeModal(), which also closes the dialog and releases the page's
	 * scroll lock once.
	 */
	public function test_a_pets_link_closes_the_modal_through_close_modal(): void {
		$bind = self::helper( 'bindGridDelegation' );

		$this->assertMatchesRegularExpression( self::code( "const link = e.target.closest( '.js-card-nav, .pet-favorites-modal__bonded-popover-link' ); if ( link && ! opensElsewhere( e ) ) { actions.closeModal(); }" ), $bind );
		$this->assertStringNotContainsString( 'isOpen = false', $bind );
		$this->assertStringNotContainsString( 'overflowLock.unlock()', $bind );

		// The classes the listener looks for are the ones on the links.
		$script = self::source( self::MODAL );
		$this->assertStringContainsString( "el( 'a', 'pet-favorites-modal__card-link js-card-nav'", $script );
		$this->assertStringContainsString( "el( 'a', 'js-card-nav'", $script );
		$this->assertStringContainsString( "el( 'a', 'pet-favorites-modal__bonded-popover-link'", $script );
	}

	/**
	 * A link opened in a new tab or window, or downloaded, leaves the
	 * visitor on this page, so the modal stays open.
	 */
	public function test_a_link_opened_elsewhere_leaves_the_modal_open(): void {
		$this->assertMatchesRegularExpression(
			self::code( 'return ( event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey );' ),
			self::helper( 'opensElsewhere' )
		);
	}
}
