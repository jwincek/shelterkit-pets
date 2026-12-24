<?php
/**
 * Keyboard focus stays where a keyboard user can follow it (#269).
 *
 * The favorites modal let Tab move focus to the page behind it, and Escape
 * stopped working once it had. Escape on a share menu item, and removing a
 * filter chip or clearing the filters, left focus on the page itself, so the
 * next Tab started again from the top. Unfavoriting a pet in the modal did
 * the same, as every card is drawn again. Pets has no JavaScript test
 * runner, so this reads the scripts and the stylesheet, as
 * SliderToggleActionsTest does. KeyboardFocusMarkupTest covers the markup
 * they rely on.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class KeyboardFocusTest extends TestCase {

	private const MODAL = 'assets/js/interactivity/favorites-modal.js';
	private const GRID  = 'assets/js/interactivity/grid.js';
	private const STORE = 'assets/js/store.js';

	/**
	 * A file of the plugin.
	 */
	private static function file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
	}

	/**
	 * A script of the plugin, without its comments.
	 */
	private static function script( string $path ): string {
		$src = (string) preg_replace( '#/\*.*?\*/#s', '', self::file( $path ) );

		return (string) preg_replace( '#(?<![:\'"])//[^\n]*#', '', $src );
	}

	/**
	 * The body of a store action or callback, two tabs in.
	 */
	private static function method( string $path, string $name ): string {
		$at = preg_match( '/\n\t\t\*?' . preg_quote( $name, '/' ) . '\([^)]*\) \{\n(.*?)\n\t\t\},?\n/s', self::script( $path ), $m );
		self::assertSame( 1, $at, "$path defines $name()" );

		return $m[1];
	}

	/**
	 * The body of a function of the script's own.
	 */
	private static function helper( string $path, string $name ): string {
		$at = preg_match( '/\nfunction ' . preg_quote( $name, '/' ) . '\([^)]*\) \{\n(.*?)\n\}\n/s', self::script( $path ), $m );
		self::assertSame( 1, $at, "$path defines the function $name()" );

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
	 * The declarations of every rule with exactly this selector.
	 */
	private static function rules( string $selector ): string {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', self::file( 'blocks/pet-favorites-modal/style.css' ) );
		preg_match_all( '/(?:^|\})\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', $css, $m );

		return implode( "\n", $m[1] );
	}

	// ── The favorites modal ──────────────────────────────────────────────────

	/**
	 * Only showModal() keeps focus inside and makes the page behind inert.
	 */
	public function test_the_modal_opens_as_a_modal_dialog(): void {
		$body = self::method( self::MODAL, 'syncDialog' );

		$this->assertMatchesRegularExpression( self::code( 'if ( isOpen && ! ref.open ) { ref.showModal(); } else if ( ! isOpen && ref.open ) { ref.close(); }' ), $body );
	}

	/**
	 * Escape is the dialog's own; the store follows it through `close`.
	 */
	public function test_escape_closes_the_modal_wherever_focus_is_in_it(): void {
		$this->assertMatchesRegularExpression( self::code( 'if ( getContext().isOpen ) { actions.closeModal(); }' ), self::method( self::MODAL, 'handleDialogClose' ) );
		$this->assertStringNotContainsString( "'Escape'", self::script( self::MODAL ), 'no Escape handler of its own that a second close would follow' );
	}

	public function test_closing_returns_focus_to_what_opened_the_modal(): void {
		$open = self::method( self::MODAL, 'toggleModal' );
		$this->assertMatchesRegularExpression( self::code( 'if ( ctx.isOpen ) { actions.closeModal(); return; }' ), $open, 'the trigger closes the modal through closeModal(), which returns focus' );
		$this->assertMatchesRegularExpression( self::code( 'opener = active && active !== doc.body ? active : null;' ), $open );
		$this->assertLessThan( strpos( $open, 'ctx.isOpen = true;' ), strpos( $open, 'opener =' ), 'the opener is noted before the modal opens' );

		$close = self::method( self::MODAL, 'closeModal' );
		$this->assertMatchesRegularExpression( self::code( 'if ( ! ctx.isOpen ) { return; }' ), $close, 'closing twice releases the scroll lock once' );
		$this->assertMatchesRegularExpression( self::code( 'returnFocus();' ), $close );

		$return = self::helper( self::MODAL, 'returnFocus' );
		$this->assertMatchesRegularExpression( self::code( "const target = opener?.isConnected ? opener : document.querySelector( '.pet-favorites-modal__trigger' );" ), $return );
		$this->assertMatchesRegularExpression( self::code( 'opener = null;' ), $return, 'an opener is used once, not by the next close' );
		$this->assertMatchesRegularExpression( self::code( 'requestAnimationFrame( () => target.focus() );' ), $return, 'after the dialog has closed and the page is no longer inert' );
	}

	/**
	 * syncCards draws every card again a frame after a change, so focus is
	 * found again by pet, not kept as an element.
	 */
	public function test_unfavoriting_and_redrawing_keep_focus_on_a_card(): void {
		$script = self::script( self::MODAL );
		$this->assertMatchesRegularExpression( self::code( 'card?.nextElementSibling?.dataset.petId, card?.previousElementSibling?.dataset.petId,' ), $script );
		$this->assertMatchesRegularExpression( self::code( 'grid.querySelector( `.js-unfavorite[data-pet-id="${ CSS.escape( id ) }"]` )' ), $script );

		$sync = self::method( self::MODAL, 'syncCards' );
		$this->assertMatchesRegularExpression( self::code( 'at: controls( focusedCard ).indexOf( focused ),' ), $sync );
		$this->assertMatchesRegularExpression( self::code( 'controls( card )[ refocus.at ]?.focus();' ), $sync );
		$this->assertLessThan( strpos( $sync, 'removeChild' ), strpos( $sync, 'const refocus' ), 'noted before the cards go' );
	}

	/**
	 * A `display` on the closed dialog would override the browser's own
	 * `dialog:not([open]) { display: none }`; z-index is meaningless in the
	 * top layer; the browser's backdrop would darken the page twice.
	 */
	public function test_the_modal_is_styled_as_a_dialog(): void {
		$base = self::rules( '.pet-favorites-modal__overlay' );
		$this->assertNotSame( '', $base );
		$this->assertDoesNotMatchRegularExpression( '/(?:^|;|\s)display\s*:/', $base, 'only an open dialog is displayed' );
		$this->assertDoesNotMatchRegularExpression( '/z-index\s*:/', $base );
		foreach ( array( 'margin: 0', 'padding: 0', 'border: 0', 'max-width: none', 'max-height: none' ) as $reset ) {
			$this->assertMatchesRegularExpression( self::code( $reset . ';' ), $base, "resets the browser's dialog box: $reset" );
		}

		$this->assertMatchesRegularExpression( self::code( 'display: flex;' ), self::rules( '.pet-favorites-modal__overlay[open]' ) );
		$this->assertMatchesRegularExpression( self::code( 'background: transparent;' ), self::rules( '.pet-favorites-modal__overlay::backdrop' ) );
	}

	/**
	 * Every action and callback the modal's markup calls is one its store
	 * defines, so a renamed one can't leave the dialog unopenable.
	 */
	public function test_everything_the_modal_markup_calls_exists(): void {
		preg_match_all( '/data-wp-(?:on(?:-async)?--[a-z]+|watch(?:---[a-z]+)?)="(actions|callbacks)\.([A-Za-z]+)"/', self::file( 'blocks/pet-favorites-modal/render.php' ), $m, PREG_SET_ORDER );
		$names = array_unique( array_map( static fn( array $call ): string => $call[2], $m ) );

		$this->assertContains( 'syncDialog', $names );
		$this->assertContains( 'handleDialogClose', $names );
		foreach ( $names as $name ) {
			self::method( self::MODAL, $name );
		}
	}

	// ── The share menu ───────────────────────────────────────────────────────

	public function test_escape_in_the_share_menu_returns_focus_to_the_share_button(): void {
		$body = self::method( self::STORE, 'closeShareMenuOnEscape' );

		$this->assertMatchesRegularExpression( self::code( "const wrapper = ref?.closest( '.pet-actions__share-wrapper' );" ), $body );
		$this->assertMatchesRegularExpression( self::code( "if ( wrapper?.contains( ref.ownerDocument.activeElement ) ) { wrapper .querySelector( '.pet-actions__button--share' ) ?.focus(); }" ), $body, 'only when focus was in the menu' );
	}

	// ── Filter chips and reset buttons ───────────────────────────────────────

	public function test_removing_a_chip_moves_focus_to_the_next_chip(): void {
		$body = self::method( self::GRID, 'removeFilter' );

		$this->assertMatchesRegularExpression( self::code( "?.querySelectorAll( '[data-filter-type]' )" ), $body );
		$this->assertMatchesRegularExpression( self::code( '...chips.slice( at + 1 ), ...chips.slice( 0, Math.max( at, 0 ) ).reverse(), ].map( chipSelector );' ), $body, 'the next chips, then the nearest before' );
		$this->assertMatchesRegularExpression( self::code( 'yield* doNavigate( ctx, null, 1 ); yield afterBindings(); restoreFocus( ctx, ref.ownerDocument, focusNext );' ), $body );
		$this->assertLessThan( strpos( $body, 'doNavigate' ), strpos( $body, 'const focusNext' ), 'noted while the chips are still there' );
		$this->assertMatchesRegularExpression( self::code( 'const afterBindings = () => new Promise( ( resolve ) => requestAnimationFrame( () => setTimeout( resolve, 0 ) ) );' ), self::script( self::GRID ), 'waits for the bindings, which run after the next frame' );

		$chip = self::helper( self::GRID, 'chipSelector' );
		$this->assertStringContainsString( 'CSS.escape(', $chip );
		$this->assertMatchesRegularExpression( '/data-filter-type="\$\{ CSS\.escape\(\s*type\s*\) \}"\]\[data-filter-key="\$\{ CSS\.escape\( key \) \}"/s', $chip );
	}

	public function test_clearing_the_filters_moves_focus_to_the_results(): void {
		$this->assertMatchesRegularExpression( self::code( 'yield* doNavigate( ctx, null, 1 ); yield afterBindings(); restoreFocus( ctx, ref?.ownerDocument || document );' ), self::method( self::GRID, 'resetFilters' ) );
	}

	/**
	 * Focus moves only when it was lost, so a visitor who moved on keeps
	 * theirs; and a hidden control counts as lost.
	 */
	public function test_focus_is_restored_only_where_it_was_lost(): void {
		$body = self::helper( self::GRID, 'restoreFocus' );

		$this->assertMatchesRegularExpression( self::code( "const lost = ! active || active === doc.body || ! active.isConnected || ! active.getClientRects().length || !! active.closest( '.pet-listing-grid__active-filters' ); if ( ! lost ) { return; }" ), $body );

		$chips   = strpos( $body, 'for ( const selector of chips )' );
		$results = strpos( $body, "'.pet-listing-grid__results-info'" );
		$this->assertNotFalse( $chips );
		$this->assertNotFalse( $results );
		$this->assertLessThan( $results, $chips, 'a chip first, then the results count' );
		$this->assertMatchesRegularExpression( self::code( "results.setAttribute( 'tabindex', '-1' ); results.focus( { preventScroll: true } );" ), $body, 'the results count can take focus' );
		$this->assertMatchesRegularExpression( self::code( "'.pet-listing-grid__favorites-toggle' ) ?.focus(" ), $body, 'and without a results count, the Favorites button' );
	}
}
