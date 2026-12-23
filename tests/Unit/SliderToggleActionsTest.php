<?php
/**
 * Pet Slider's favorite and compare buttons pass their pet to the global
 * store (#263).
 *
 * The hero's buttons put the shown pet on the slider's own context, then
 * called the global store's toggleFavorite() and toggleComparison()
 * actions. Those look for the pet in the petsync namespace's context, which
 * never holds the slider's pets, so the buttons did nothing. Pets has no
 * JavaScript test runner, so this reads the script, as the CSS tests read
 * the stylesheets.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SliderToggleActionsTest extends TestCase {

	/**
	 * A script of the plugin, without its comments.
	 */
	private static function script( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
		$src = (string) preg_replace( '#/\*.*?\*/#s', '', $src );

		return (string) preg_replace( '#(?<![:\'"])//[^\n]*#', '', $src );
	}

	/**
	 * The body of one of the slider store's functions.
	 */
	private static function action( string $name ): string {
		$src = self::script( 'assets/js/interactivity/slider.js' );
		$at  = preg_match( '/\n\t\t\*?' . preg_quote( $name, '/' ) . '\([^)]*\) \{\n(.*?)\n\t\t\},?\n/s', $src, $m );
		self::assertSame( 1, $at, "slider.js defines $name()" );

		return $m[1];
	}

	public function test_the_hero_buttons_pass_the_pet_the_hero_shows(): void {
		$this->assertMatchesRegularExpression(
			'/^\s*yield\*\s*doToggleFavorite\(\s*state\.currentPetId,\s*state\.currentPetName\s*\);\s*$/',
			self::action( 'toggleCurrentPetFavorite' )
		);
		$this->assertMatchesRegularExpression(
			'/^\s*yield\*\s*doToggleComparison\(\s*state\.currentPetId,\s*state\.currentPetName\s*\);\s*$/',
			self::action( 'toggleCurrentPetComparison' )
		);
	}

	public function test_the_card_buttons_pass_their_cards_pet(): void {
		foreach ( array(
			'toggleFavorite'   => 'doToggleFavorite',
			'toggleComparison' => 'doToggleComparison',
		) as $action => $call ) {
			$this->assertMatchesRegularExpression(
				'/^\s*const \{ petId, petName \} = getContext\(\);\s*yield\*\s*' . $call . '\(\s*petId,\s*petName\s*\);\s*$/',
				self::action( $action ),
				$action
			);
		}
	}

	/**
	 * The global actions only find a pet in the petsync namespace's context,
	 * so a block in a namespace of its own must not route a pet through them.
	 */
	public function test_no_slider_action_goes_through_the_global_toggles(): void {
		$this->assertDoesNotMatchRegularExpression(
			'/globalActions\.toggle(?:Favorite|Comparison)\b/',
			self::script( 'assets/js/interactivity/slider.js' )
		);
	}

	public function test_the_store_exports_what_the_slider_imports(): void {
		$this->assertSame( 1, preg_match( "/import \{([^}]*)\} from 'petsync-store';/", self::script( 'assets/js/interactivity/slider.js' ), $imports ) );
		$this->assertSame( 1, preg_match( '/export \{([^}]*)\};/', self::script( 'assets/js/store.js' ), $exports ) );

		foreach ( array( 'doToggleFavorite', 'doToggleComparison' ) as $name ) {
			$this->assertMatchesRegularExpression( '/\b' . $name . '\b/', $imports[1], "slider.js imports $name" );
			$this->assertMatchesRegularExpression( '/\b' . $name . '\b/', $exports[1], "store.js exports $name" );
		}
	}

	/**
	 * Every action the slider's markup calls is one its store defines, so a
	 * renamed action can't leave a button calling nothing.
	 */
	public function test_every_action_the_slider_markup_calls_exists(): void {
		$root   = dirname( __DIR__, 2 ) . '/blocks/pet-slider/';
		$markup = '';
		foreach ( array_merge( array( $root . 'render.php' ), (array) glob( $root . 'partials/*.php' ) ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a template inside this plugin.
			$markup .= (string) file_get_contents( (string) $file );
		}
		preg_match_all( '/data-wp-on(?:-async)?--[a-z]+="actions\.([A-Za-z]+)"/', $markup, $m );
		$names = array_unique( $m[1] );

		$this->assertContains( 'toggleCurrentPetFavorite', $names, 'the hero buttons are found' );
		$this->assertContains( 'toggleFavorite', $names, 'the card buttons are found' );
		foreach ( $names as $name ) {
			self::action( $name );
		}
	}
}
