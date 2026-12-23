<?php
/**
 * The plugin's greys come from its own tokens, not from theme presets.
 *
 * Issue #170. A grey preset name means something different in each theme.
 * `contrast-2` is a mid grey in Twenty Twenty-Four, undefined in Twenty
 * Twenty-Five and a pink in one of Ipsum's dark styles. `cyan-bluish-gray` is
 * in core's default palette, so every site defines it and the light fallbacks
 * written beside it never applied: muted text read at about 2:1. Twenty
 * Twenty-Four's `spacing--10` is 16px where the plugin's own values are 4–8px,
 * so buttons and pills there were three times as padded as on other themes.
 *
 * assets/css/tokens.css derives the same roles from the text color each
 * element already has, so they follow any theme, dark style or dark section.
 * The colors themselves were measured in a browser on five themes. This test
 * guards the structure around them:
 *
 * - every stylesheet that uses a token loads tokens.css;
 * - every token used is defined there;
 * - no theme-specific grey or spacing preset comes back.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block_Type_Registry;

final class ThemeColorTokensTest extends PetTestCase {

	/**
	 * Color presets a block stylesheet may still name.
	 *
	 * Only base and contrast exist in every theme. The vivid colors are in
	 * core's default palette, which every site defines, so they are fixed
	 * status colors in practice. The accent comes from Shelter Details'
	 * --shelterkit-accent, not a theme color (shelterkit-profile#12).
	 */
	private const ALLOWED_COLOR_PRESETS = array(
		'base',
		'contrast',
		'vivid-red',
		'vivid-cyan-blue',
		'vivid-green-cyan',
		'vivid-amber',
		'luminous-vivid-amber',
	);

	/**
	 * Tokens the server sets rather than tokens.css: --petsync-accent, on a
	 * block's wrapper from its Accent and on :root from the Brand color.
	 */
	private const SET_BY_SERVER = array( 'petsync-accent' );

	/**
	 * Stylesheets that load tokens.css, relative to the plugin directory.
	 * Block stylesheets are added by blocks().
	 */
	private const TOKEN_USERS = array(
		'assets/css/frontend.css',
		'assets/css/editor.css',
	);

	/** @var mixed */
	private $saved_screen;

	/** @var mixed */
	private $saved_interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->saved_screen          = $GLOBALS['current_screen'] ?? null;
		$this->saved_interactivity   = $GLOBALS['wp_interactivity'] ?? null;
		$GLOBALS['wp_interactivity'] = null;
	}

	public function tear_down(): void {
		wp_dequeue_style( \Petsync_Blocks::BLOCK_NAMESPACE . '-frontend' );
		wp_dequeue_style( \Petsync_Blocks::BLOCK_NAMESPACE . '-editor' );
		wp_dequeue_script_module( 'petsync-store' );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		$GLOBALS['current_screen']   = $this->saved_screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		parent::tear_down();
	}

	/**
	 * The plugin's registered block types, by name.
	 *
	 * @return array<string, \WP_Block_Type>
	 */
	private function blocks(): array {
		return array_filter(
			WP_Block_Type_Registry::get_instance()->get_all_registered(),
			static fn( string $name ): bool => str_starts_with( $name, 'petsync/' ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Every stylesheet the front end or the editor loads for the plugin's
	 * blocks, relative to the plugin directory.
	 *
	 * @return string[]
	 */
	private function stylesheets(): array {
		$files = self::TOKEN_USERS;
		foreach ( glob( PETSYNC_DIR . 'blocks/*/style.css' ) as $path ) {
			$files[] = substr( $path, strlen( PETSYNC_DIR ) );
		}
		return $files;
	}

	private function css( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
		$css = (string) file_get_contents( PETSYNC_DIR . $file );

		// Comments may name a preset to explain why it is gone.
		return (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	}

	/**
	 * @return string[] The petsync- variables a stylesheet reads, without the dashes.
	 */
	private function variables_read( string $file ): array {
		preg_match_all( '/var\(\s*--(petsync-[a-z0-9-]+)/', $this->css( $file ), $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * @return string[] The petsync- variables a stylesheet sets, without the dashes.
	 */
	private function variables_set( string $file ): array {
		preg_match_all( '/(?:^|[;{])\s*--(petsync-[a-z0-9-]+)\s*:/m', $this->css( $file ), $m );
		return array_values( array_unique( $m[1] ) );
	}

	public function test_the_tokens_stylesheet_is_registered(): void {
		$style = wp_styles()->query( \Petsync_Blocks::TOKENS_STYLE );

		$this->assertNotFalse( $style, 'petsync-tokens must be registered with the blocks' );
		$this->assertSame( PETSYNC_URL . 'assets/css/tokens.css', $style->src );
		$this->assertFileExists( PETSYNC_DIR . 'assets/css/tokens.css' );
	}

	/**
	 * A block's stylesheet is what WordPress loads for it on the page, in the
	 * editor canvas and on the kennel card sheet, so the dependency carries
	 * the tokens to all three.
	 */
	public function test_every_block_stylesheet_loads_the_tokens(): void {
		$blocks = $this->blocks();
		$this->assertNotEmpty( $blocks );

		$checked = 0;
		foreach ( $blocks as $name => $block ) {
			foreach ( $block->style_handles as $handle ) {
				$style = wp_styles()->query( $handle );
				$this->assertNotFalse( $style, "{$name}: {$handle} is not registered" );
				$this->assertContains( \Petsync_Blocks::TOKENS_STYLE, $style->deps, "{$name}: {$handle} must depend on the tokens" );
				++$checked;
			}
		}
		$this->assertGreaterThan( 10, $checked );
	}

	public function test_the_front_end_stylesheet_loads_the_tokens(): void {
		$this->go_to( get_tag_link( self::factory()->tag->create() ) );
		$blocks = ( new \ReflectionClass( \Petsync_Blocks::class ) )->newInstanceWithoutConstructor();

		$blocks->note_pet_block( array( 'blockName' => 'petsync/pet-slider' ) );
		$blocks->enqueue_interactivity();

		$style = wp_styles()->query( \Petsync_Blocks::BLOCK_NAMESPACE . '-frontend' );
		$this->assertNotFalse( $style );
		$this->assertContains( \Petsync_Blocks::TOKENS_STYLE, $style->deps );
	}

	public function test_the_editor_stylesheet_loads_the_tokens(): void {
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'vcps_pet' );

		( new \Petsync_Blocks() )->enqueue_canvas_styles();

		$style = wp_styles()->query( \Petsync_Blocks::BLOCK_NAMESPACE . '-editor' );
		$this->assertNotFalse( $style );
		$this->assertContains( \Petsync_Blocks::TOKENS_STYLE, $style->deps );
	}

	/**
	 * A token used anywhere else would resolve to nothing on pages that do
	 * not happen to load a block stylesheet too.
	 */
	public function test_only_stylesheets_that_load_the_tokens_use_them(): void {
		$tokens  = array_merge( $this->variables_set( 'assets/css/tokens.css' ), self::SET_BY_SERVER );
		$loaders = $this->stylesheets();
		$css     = array_merge(
			glob( PETSYNC_DIR . 'assets/css/*.css' ),
			glob( PETSYNC_DIR . 'blocks/*/*.css' )
		);

		foreach ( $css as $path ) {
			$file = substr( $path, strlen( PETSYNC_DIR ) );
			if ( 'assets/css/tokens.css' === $file || in_array( $file, $loaders, true ) ) {
				continue;
			}
			$this->assertSame( array(), array_values( array_intersect( $this->variables_read( $file ), $tokens ) ), "{$file} uses tokens but does not load tokens.css" );
		}
	}

	/**
	 * A misspelled token resolves to nothing, and the property silently falls
	 * back to the browser default. A file's own variables are allowed.
	 */
	public function test_every_token_used_is_defined(): void {
		$tokens = array_merge( $this->variables_set( 'assets/css/tokens.css' ), self::SET_BY_SERVER );
		// 5 greys and surfaces (#170), 6 accent (#168, and its text for
		// shelterkit-profile#12), 2 accent as text (#216), 3 text size (#169).
		$this->assertCount( 16, $tokens );

		$used = 0;
		foreach ( $this->stylesheets() as $file ) {
			$own = $this->variables_set( $file );
			foreach ( $this->variables_read( $file ) as $name ) {
				if ( in_array( $name, $own, true ) ) {
					continue;
				}
				$this->assertContains( $name, $tokens, "{$file} uses --{$name}, which tokens.css does not define" );
				++$used;
			}
		}
		$this->assertGreaterThan( 50, $used );
	}

	public function test_no_theme_specific_color_preset_is_used(): void {
		foreach ( $this->stylesheets() as $file ) {
			preg_match_all( '/--wp--preset--color--([a-z0-9-]+)/', $this->css( $file ), $m );
			foreach ( array_unique( $m[1] ) as $slug ) {
				$this->assertContains( $slug, self::ALLOWED_COLOR_PRESETS, "{$file} uses the {$slug} color preset; use a --petsync- token" );
			}
		}
	}

	public function test_the_smallest_spacing_preset_is_not_used(): void {
		foreach ( $this->stylesheets() as $file ) {
			$this->assertStringNotContainsString(
				'--wp--preset--spacing--10',
				$this->css( $file ),
				"{$file}: spacing--10 is 16px in Twenty Twenty-Four and undefined elsewhere; write the size"
			);
		}
	}
}
