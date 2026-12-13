<?php
/**
 * Pet blocks take an accent: their own, or the shelter's Brand color.
 *
 * Issue #168. 102 rules took the accent from the theme's "primary" color,
 * which Twenty Twenty-Five, Twenty Twenty-Four and Ipsum do not define, so
 * every button and highlight was one of four fallback blues whatever the
 * shelter's colors. Now:
 *
 * - a block's own Styles → Accent is written on its wrapper as
 *   --petsync-accent, by a block support, as core writes a block's colors;
 * - the shelter's Brand color, from Shelter Details, sets it on :root;
 * - with neither, a theme's primary color still applies, else one blue.
 *
 * The colors on the page were measured in a browser. This guards what the
 * server writes, because it goes into a style attribute and a stylesheet.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block_Type_Registry;

final class AccentColorTest extends PetTestCase {

	public function tear_down(): void {
		delete_option( \ShelterKit_Profile::OPTION );
		parent::tear_down();
	}

	/**
	 * The plugin's blocks that have the setting, by name.
	 *
	 * @return array<string, \WP_Block_Type>
	 */
	private function accent_blocks(): array {
		return array_filter(
			WP_Block_Type_Registry::get_instance()->get_all_registered(),
			static fn( \WP_Block_Type $type, string $name ): bool => str_starts_with( $name, 'petsync/' ) && isset( $type->attributes['accentColor'] ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	// ─── Which blocks ──────────────────────────────────────────────────────

	/**
	 * A block whose stylesheet reads the accent but offers no setting would
	 * follow only the Brand color, with no way to give it its own.
	 */
	public function test_every_block_whose_styles_use_the_accent_has_the_setting(): void {
		$checked = 0;
		foreach ( glob( PETSYNC_DIR . 'blocks/*/style.css' ) as $css ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
			if ( ! str_contains( (string) file_get_contents( $css ), '--petsync-accent' ) ) {
				continue;
			}
			$name = 'petsync/' . basename( dirname( $css ) );
			$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );

			$this->assertNotNull( $type, "{$name} is not registered" );
			$this->assertArrayHasKey( 'accentColor', $type->attributes, "{$name} uses the accent but has no Accent setting" );
			$this->assertArrayHasKey( 'customAccentColor', $type->attributes, "{$name} has accentColor without customAccentColor" );
			++$checked;
		}
		$this->assertGreaterThanOrEqual( 12, $checked );
	}

	/**
	 * Pet Card has no accent rules of its own: its Favorite and Compare
	 * buttons are styled in frontend.css, which the grid shares.
	 */
	public function test_the_pet_card_has_the_setting_for_its_shared_buttons(): void {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- files inside this plugin.
		$frontend = (string) file_get_contents( PETSYNC_DIR . 'assets/css/frontend.css' );
		$card     = (string) file_get_contents( PETSYNC_DIR . 'blocks/pet-card/render.php' );
		// phpcs:enable

		$this->assertMatchesRegularExpression( '/\.pet-compare-btn[^{]*\{[^}]*--petsync-accent/', $frontend );
		$this->assertStringContainsString( 'pet-compare-btn', $card );
		$this->assertArrayHasKey( 'petsync/pet-card', $this->accent_blocks() );
	}

	// ─── What a chosen color becomes ───────────────────────────────────────

	public function test_a_palette_color_is_written_as_its_custom_property(): void {
		$this->assertSame( 'var(--wp--preset--color--accent-2)', \Petsync_Blocks::block_color( 'accent-2', null ) );
		$this->assertSame( 'var(--wp--preset--color--vivid-red)', \Petsync_Blocks::block_color( 'vivid-red', '#000000' ), 'the palette color wins' );
	}

	public function test_a_custom_color_must_be_hex(): void {
		foreach ( array( '#2271b1', '#ABC', '#2271b1cc' ) as $good ) {
			$this->assertSame( $good, \Petsync_Blocks::block_color( null, $good ) );
		}
		foreach ( array( 'red', 'rgb(0,0,0)', '#2271b1;background:url(https://example.com/x)', '#12345g', '', array( '#000000' ) ) as $bad ) {
			$this->assertSame( '', \Petsync_Blocks::block_color( null, $bad ), 'rejected: ' . wp_json_encode( $bad ) );
		}
	}

	/**
	 * A slug is kebab-cased before it is checked, so punctuation cannot
	 * survive into the style attribute.
	 */
	public function test_a_slug_cannot_add_declarations(): void {
		$color = \Petsync_Blocks::block_color( 'x);background:url(https://example.com/x', null );

		$this->assertDoesNotMatchRegularExpression( '/[;:]\s*background|https?:/', $color );
		$this->assertMatchesRegularExpression( '/^(var\(--wp--preset--color--[a-z0-9-]+\))?$/', $color );
	}

	// ─── The wrapper ───────────────────────────────────────────────────────

	public function test_every_block_with_the_setting_applies_it(): void {
		$blocks = $this->accent_blocks();
		$this->assertCount( 13, $blocks );

		foreach ( $blocks as $name => $type ) {
			$this->assertSame(
				array( 'style' => '--petsync-accent:#123456;' ),
				\Petsync_Blocks::apply_accent_support( $type, array( 'customAccentColor' => '#123456' ) ),
				$name
			);
			$this->assertSame( array(), \Petsync_Blocks::apply_accent_support( $type, array() ), "{$name}, none chosen" );
		}
	}

	public function test_other_blocks_are_left_alone(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		$this->assertSame( array(), \Petsync_Blocks::apply_accent_support( $registry->get_registered( 'core/paragraph' ), array( 'customAccentColor' => '#123456' ) ) );
		$this->assertSame( array(), \Petsync_Blocks::apply_accent_support( $registry->get_registered( 'petsync/back-to-top' ), array( 'customAccentColor' => '#123456' ) ), 'a pet block without the setting' );

		// Another plugin's block may well have an accentColor of its own.
		$other = new \WP_Block_Type( 'acme/widget', array( 'attributes' => array( 'accentColor' => array( 'type' => 'string' ) ) ) );
		$this->assertSame( array(), \Petsync_Blocks::apply_accent_support( $other, array( 'accentColor' => 'accent-2' ) ), "another plugin's block with the same attribute" );
	}

	public function test_a_rendered_block_carries_its_accent(): void {
		$tags = new \WP_HTML_Tag_Processor( do_blocks( '<!-- wp:petsync/pet-compare-bar {"accentColor":"accent-2"} /-->' ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'wp-block-petsync-pet-compare-bar' ) ) );
		$this->assertMatchesRegularExpression( '/--petsync-accent:\s*var\(--wp--preset--color--accent-2\)/', (string) $tags->get_attribute( 'style' ) );
	}

	public function test_a_block_with_no_accent_writes_none(): void {
		$this->assertStringNotContainsString( '--petsync-accent', do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' ) );
	}

	public function test_an_unsafe_custom_color_never_reaches_the_page(): void {
		$html = do_blocks( '<!-- wp:petsync/pet-compare-bar {"customAccentColor":"#fff;background:url(https://example.com/x)"} /-->' );

		$this->assertStringNotContainsString( 'example.com', $html );
		$this->assertStringNotContainsString( '--petsync-accent', $html );
	}

	// ─── The Brand color ───────────────────────────────────────────────────

	public function test_no_brand_color_adds_no_stylesheet(): void {
		$this->assertSame( '', \Petsync_Blocks::brand_color_css() );
	}

	public function test_the_brand_color_becomes_the_accent(): void {
		\ShelterKit_Profile::save( array( 'brand_color' => '#7B2CBF' ) );

		$css = \Petsync_Blocks::brand_color_css();
		$this->assertStringContainsString( ':root{--petsync-accent:#7b2cbf;', $css );
		$this->assertStringContainsString( '--petsync-accent-dark:color-mix(in srgb,#7b2cbf 85%,#000);', $css );
	}

	/**
	 * The option is shared with other plugins and could be written by any of
	 * them, so the color is checked again before it is printed.
	 */
	public function test_a_brand_color_stored_by_other_means_is_checked_again(): void {
		update_option( \ShelterKit_Profile::OPTION, array( 'brand_color' => 'red}body{display:none' ) );

		$this->assertSame( '', \Petsync_Blocks::brand_color_css() );
	}
}
