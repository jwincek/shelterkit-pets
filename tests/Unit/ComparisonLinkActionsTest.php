<?php
/**
 * Pet Comparison's Remove and Share buttons work on the pets on screen
 * (#268).
 *
 * On a comparison link, the pets come from the link, which may be someone
 * else's comparison. Remove sent the pet to the server, which took it out of
 * the visitor's own saved list and answered with what was left of that: a
 * visitor with no list of their own lost the whole comparison, and one with
 * a list of their own was shown it instead. Share asked the server for the
 * link, and got the visitor's own list too. Pets has no JavaScript test
 * runner, so this reads the script, as SliderToggleActionsTest does.
 * ComparisonLinkContextTest covers what the block gives the script.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ComparisonLinkActionsTest extends TestCase {

	private const SCRIPT = 'assets/js/interactivity/comparison.js';

	/**
	 * A file of the plugin.
	 */
	private static function file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
	}

	/**
	 * The comparison script, without its comments.
	 */
	private static function script(): string {
		$src = (string) preg_replace( '#/\*.*?\*/#s', '', self::file( self::SCRIPT ) );

		return (string) preg_replace( '#(?<![:\'"])//[^\n]*#', '', $src );
	}

	/**
	 * The body of one of the comparison store's actions.
	 */
	private static function action( string $name ): string {
		$at = preg_match( '/\n\t\t\*?' . preg_quote( $name, '/' ) . '\(\) \{\n(.*?)\n\t\t\},?\n/s', self::script(), $m );
		self::assertSame( 1, $at, "comparison.js defines the action $name()" );

		return $m[1];
	}

	/**
	 * The body of one of the script's own functions.
	 */
	private static function helper( string $name ): string {
		$at = preg_match( '/\n(?:async )?function ' . preg_quote( $name, '/' ) . '\([^)]*\) \{\n(.*?)\n\}\n/s', self::script(), $m );
		self::assertSame( 1, $at, "comparison.js defines the function $name()" );

		return $m[1];
	}

	/**
	 * Whitespace-tolerant pattern for a piece of code.
	 */
	private static function code( string $code ): string {
		$parts = preg_split( '/\s+/', trim( $code ) );

		return '/' . implode( '\s*', array_map( static fn( string $part ): string => preg_quote( $part, '/' ), (array) $parts ) ) . '/';
	}

	public function test_the_pets_on_screen_come_from_the_blocks_context(): void {
		$this->assertMatchesRegularExpression( self::code( 'const pets = getContext().comparisonPets;' ), self::helper( 'getPetsOnScreen' ) );
		$this->assertMatchesRegularExpression( self::code( 'pets.map( ( pet ) => Number( pet.id ) )' ), self::helper( 'getPetsOnScreen' ) );
	}

	public function test_removing_shows_the_pets_on_screen_without_that_pet(): void {
		$body = self::action( 'removeAndRefresh' );

		$this->assertMatchesRegularExpression( self::code( 'const onScreen = getPetsOnScreen();' ), $body );
		$this->assertMatchesRegularExpression( self::code( 'const remaining = onScreen.filter( ( id ) => id !== petId );' ), $body );

		preg_match_all( '/\bshowComparison\(\s*([A-Za-z_.]+)\s*,/', $body, $shown );
		$this->assertCount( 2, $shown[1], 'shown once on each path' );
		$this->assertSame( array( 'remaining', 'remaining' ), $shown[1], 'never the list the server answers with' );
		$this->assertStringNotContainsString( 'location', $body, 'it goes nowhere else' );
	}

	/**
	 * On a link, the visitor's own list loses the pet only when it holds the
	 * pets on screen; otherwise nothing is sent and nothing is saved.
	 */
	public function test_a_link_to_another_comparison_leaves_the_visitors_own_alone(): void {
		$body  = self::action( 'removeAndRefresh' );
		$guard = self::code(
			'if ( gs.comparisonFromUrl ) {
				const saved = yield savedComparison();
				if ( ! saved || ! samePets( saved, onScreen ) ) {
					showComparison( remaining, archiveUrl );
					return;
				}
			}'
		);
		$this->assertSame( 1, preg_match( $guard, $body, $m, PREG_OFFSET_CAPTURE ), 'the link check' );

		$guard_at = $m[0][1];
		foreach ( array( "'petsync/update-comparison'", 'storage.set(' ) as $change ) {
			$at = strpos( $body, $change );
			$this->assertNotFalse( $at, "$change is still there for the visitor's own list" );
			$this->assertLessThan( $at, $guard_at, "the link check comes before $change" );
		}
	}

	/**
	 * The server keeps a logged-in visitor's list in their account, so it is
	 * asked, not the cookie. When it can't answer, the saved list is left
	 * alone.
	 */
	public function test_the_saved_comparison_is_asked_of_the_server_and_a_failure_changes_nothing(): void {
		$body = self::helper( 'savedComparison' );

		$this->assertMatchesRegularExpression( self::code( "await executeAbility( 'petsync/get-comparison', null, { method: 'GET', } );" ), $body );
		$this->assertMatchesRegularExpression( self::code( '} catch { return null; }' ), $body );
		$this->assertMatchesRegularExpression( self::code( 'const samePets = ( a, b ) => a.length === b.length && a.every( ( id ) => b.includes( id ) );' ), self::script() );
	}

	public function test_share_copies_a_link_to_the_pets_on_screen(): void {
		$body = self::action( 'copyCompareUrl' );

		$this->assertMatchesRegularExpression( self::code( 'const link = comparisonLink( getArchiveUrl(), getPetsOnScreen() );' ), $body );
		$this->assertMatchesRegularExpression( self::code( 'yield copyToClipboard( link );' ), $body );
		foreach ( array( 'executeAbility', 'get-comparison', 'shareUrl' ) as $server ) {
			$this->assertStringNotContainsString( $server, $body, 'no link asked of the server' );
		}
	}

	/**
	 * A link keeps its other parameters, such as ?from=, and its commas, as
	 * the server writes them.
	 */
	public function test_a_comparison_link_replaces_only_its_compare_parameter(): void {
		$body = self::helper( 'comparisonLink' );

		$this->assertMatchesRegularExpression( self::code( "url.searchParams.delete( 'compare' );" ), $body );
		$this->assertMatchesRegularExpression( self::code( "url.search += `\${ url.search ? '&' : '?' }compare=\${ ids.join( ',' ) }`;" ), $body );
		$this->assertMatchesRegularExpression( self::code( 'ids.length < 2 ? archiveUrl : comparisonLink( window.location.href, ids );' ), self::helper( 'showComparison' ) );
	}

	/**
	 * Every action the comparison's markup calls is one its store defines.
	 */
	public function test_every_action_the_comparison_markup_calls_exists(): void {
		preg_match_all( '/data-wp-on(?:-async)?--[a-z]+="actions\.([A-Za-z]+)"/', self::file( 'blocks/pet-comparison/render.php' ), $m );
		$names = array_unique( $m[1] );

		$this->assertContains( 'removeAndRefresh', $names );
		$this->assertContains( 'copyCompareUrl', $names );
		foreach ( $names as $name ) {
			self::action( $name );
		}
	}
}
