<?php
/**
 * Each block keeps its stacking levels to itself (#271).
 *
 * Pet Slider's arrows (z-index 10) and badges (2) painted over the theme's
 * menu dropdowns, which WordPress puts at z-index 2, and over a sticky
 * header (10). A z-index competes with the whole page unless an ancestor
 * starts a stacking context, so every block that raises something above 1
 * isolates its wrapper, and the levels then only order the block's own
 * parts. The exceptions are the layers meant to cover the page, and those
 * inside a <dialog> opened with showModal(), which the browser's top layer
 * puts above the page whatever their z-index.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BlockStackingTest extends TestCase {

	/**
	 * Layers meant to cover the page. Isolating their block would confine
	 * them to it, so these blocks must not be isolated.
	 */
	private const PAGE_LAYERS = array(
		'.back-to-top',
		'.pet-compare-bar',
		'.pet-details.is-loading::before',
		'.pet-favorites-modal__trigger',
		'.pet-toast',
	);

	/**
	 * Layers inside a <dialog> opened with showModal(): selector => the block
	 * markup that holds the dialog, and the script that opens it.
	 */
	private const DIALOG_LAYERS = array(
		'.pet-favorites-modal__bonded-popover' => array( 'blocks/pet-favorites-modal/render.php', 'assets/js/interactivity/favorites-modal.js' ),
		'.pet-gallery__lightbox-nav'           => array( 'blocks/pet-gallery/render.php', 'assets/js/interactivity/gallery.js' ),
		'.pet-gallery__lightbox-close'         => array( 'blocks/pet-gallery/render.php', 'assets/js/interactivity/gallery.js' ),
	);

	/**
	 * A block that raises its own wrapper is positioned against an element
	 * of another block, which must be isolated instead: wrapper selector =>
	 * that element, and the stylesheet that isolates it. Pet Actions' overlay
	 * mode floats its buttons on Pet Details' gallery column.
	 */
	private const CONTAINERS = array(
		'.pet-actions--overlay' => array( '.pet-details__gallery-col', 'blocks/pet-details/style.css' ),
	);

	/**
	 * The plugin's root.
	 */
	private static function root(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * A file of the plugin.
	 */
	private static function file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( self::root() . '/' . $path );
	}

	/**
	 * The stylesheets every page with Pets' blocks can load.
	 *
	 * @return array<string, string> Path => the block's wrapper class, or ''
	 *                               for a stylesheet that isn't one block's.
	 */
	private static function stylesheets(): array {
		$sheets = array();
		foreach ( (array) glob( self::root() . '/blocks/*/style.css' ) as $path ) {
			$block = basename( dirname( (string) $path ) );

			$sheets[ 'blocks/' . $block . '/style.css' ] = '.' . $block;
		}
		$sheets['assets/css/frontend.css'] = '';

		return $sheets;
	}

	/**
	 * The rules of a stylesheet.
	 *
	 * @return list<array{selectors: list<string>, body: string, top: bool}>
	 *         Each rule's selectors, declarations, and whether it applies
	 *         unconditionally (not inside @media, @supports and the like).
	 */
	private static function rules( string $path ): array {
		$css   = (string) preg_replace( '#/\*.*?\*/#s', '', self::file( $path ) );
		$rules = array();
		$depth = 0;
		$start = 0;
		$len   = strlen( $css );

		for ( $i = 0; $i < $len; $i++ ) {
			if ( '}' === $css[ $i ] ) {
				--$depth;
				$start = $i + 1;
				continue;
			}
			if ( '{' !== $css[ $i ] ) {
				continue;
			}
			$prelude = trim( substr( $css, $start, $i - $start ) );
			if ( str_starts_with( $prelude, '@' ) ) {
				++$depth;
				$start = $i + 1;
				continue;
			}
			$end     = strpos( $css, '}', $i );
			$rules[] = array(
				'selectors' => array_map(
					static fn( string $s ): string => (string) preg_replace( '/\s+/', ' ', trim( $s ) ),
					explode( ',', $prelude )
				),
				'body'      => substr( $css, $i + 1, $end - $i - 1 ),
				'top'       => 0 === $depth,
			);
			$i       = $end;
			$start   = $end + 1;
		}

		return $rules;
	}

	/**
	 * The z-index a rule sets, or null.
	 */
	private static function z_index( string $body ): ?int {
		return preg_match( '/(?:^|;)\s*z-index\s*:\s*(-?\d+)/', $body, $m ) ? (int) $m[1] : null;
	}

	/**
	 * Every rule that raises something above 1, where a theme's dropdowns
	 * (2) and sticky headers (10) sit.
	 *
	 * @return list<array{path: string, wrapper: string, selector: string, z: int}>
	 */
	private static function raised(): array {
		$raised = array();
		foreach ( self::stylesheets() as $path => $wrapper ) {
			foreach ( self::rules( $path ) as $rule ) {
				$z = self::z_index( $rule['body'] );
				if ( null === $z || $z <= 1 ) {
					continue;
				}
				foreach ( $rule['selectors'] as $selector ) {
					$raised[] = compact( 'path', 'wrapper', 'selector', 'z' );
				}
			}
		}

		return $raised;
	}

	/**
	 * Whether a stylesheet isolates an element at every width: a rule outside
	 * any at-rule, listing exactly that selector, sets isolation: isolate.
	 */
	private static function isolates( string $path, string $selector ): bool {
		foreach ( self::rules( $path ) as $rule ) {
			if ( $rule['top'] && in_array( $selector, $rule['selectors'], true )
				&& preg_match( '/(?:^|;)\s*isolation\s*:\s*isolate\s*(?:;|$)/', $rule['body'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a selector targets the block's wrapper itself (the class, or a
	 * modifier of it, in its last compound) rather than a part inside it. A
	 * ::before or ::after is a part: it's drawn inside its element.
	 */
	private static function is_wrapper( string $selector, string $wrapper ): bool {
		$parts = preg_split( '/[\s>+~]+/', $selector );
		$last  = (string) end( $parts );
		if ( str_contains( $last, '::' ) ) {
			return false;
		}

		return (bool) preg_match( '/' . preg_quote( $wrapper, '/' ) . '(?:--[\w-]+)?(?![\w-])/', $last );
	}

	public function test_every_raised_layer_stays_inside_its_block(): void {
		$loose = array();
		foreach ( self::raised() as $r ) {
			$where = "{$r['selector']} (z-index {$r['z']}) in {$r['path']}";
			if ( in_array( $r['selector'], self::PAGE_LAYERS, true ) || isset( self::DIALOG_LAYERS[ $r['selector'] ] ) ) {
				continue;
			}
			if ( '' === $r['wrapper'] ) {
				$loose[] = "$where: not one block's stylesheet, so nothing contains it";
				continue;
			}
			if ( self::is_wrapper( $r['selector'], $r['wrapper'] ) ) {
				if ( ! isset( self::CONTAINERS[ $r['selector'] ] ) ) {
					$loose[] = "$where: raises the block itself; isolate what it's positioned against, and list it in CONTAINERS";
					continue;
				}
				[ $container, $sheet ] = self::CONTAINERS[ $r['selector'] ];
				if ( ! self::isolates( $sheet, $container ) ) {
					$loose[] = "$where: $sheet doesn't isolate $container at every width";
				}
				continue;
			}
			if ( ! self::isolates( $r['path'], $r['wrapper'] ) ) {
				$loose[] = "$where: {$r['wrapper']} isn't isolated at every width";
			}
		}

		$this->assertSame( array(), $loose, 'a z-index above 1 painted over the theme\'s menu dropdowns or a sticky header (#271)' );
	}

	public function test_page_layers_are_not_confined_to_their_block(): void {
		foreach ( self::raised() as $r ) {
			if ( ! in_array( $r['selector'], self::PAGE_LAYERS, true ) || self::is_wrapper( $r['selector'], $r['wrapper'] ) ) {
				continue;
			}
			foreach ( self::rules( $r['path'] ) as $rule ) {
				if ( in_array( $r['wrapper'], $rule['selectors'], true ) ) {
					$this->assertDoesNotMatchRegularExpression(
						'/(?:^|;)\s*isolation\s*:\s*isolate/',
						$rule['body'],
						"{$r['wrapper']} is isolated, which confines {$r['selector']} to the block instead of covering the page"
					);
				}
			}
		}
	}

	public function test_dialog_layers_open_in_the_top_layer(): void {
		foreach ( self::DIALOG_LAYERS as $selector => [ $markup, $script ] ) {
			$this->assertSame( 1, preg_match( '#<dialog\b.*?</dialog>#s', self::file( $markup ), $dialog ), "$markup has a <dialog>" );
			$this->assertStringContainsString( ltrim( $selector, '.' ), $dialog[0], "$selector is inside the <dialog> in $markup" );

			$code = (string) preg_replace( array( '#/\*.*?\*/#s', '#(?<![:\'"])//[^\n]*#' ), '', self::file( $script ) );
			$this->assertMatchesRegularExpression( '/\.showModal\(\s*\)/', $code, "$script opens the dialog with showModal(), which puts it in the top layer" );
		}
	}

	public function test_every_exemption_names_a_raised_layer(): void {
		$selectors = array_column( self::raised(), 'selector' );
		foreach ( array_merge( self::PAGE_LAYERS, array_keys( self::DIALOG_LAYERS ), array_keys( self::CONTAINERS ) ) as $selector ) {
			$this->assertContains( $selector, $selectors, "$selector is exempt, but no stylesheet raises it any more" );
		}
	}
}
