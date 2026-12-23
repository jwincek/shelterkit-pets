<?php
/**
 * Pet blocks take an accent: their own, or the one every ShelterKit block
 * shares.
 *
 * Issue #168. 102 rules took the accent from the theme's "primary" color,
 * which Twenty Twenty-Five, Twenty Twenty-Four and Ipsum do not define, so
 * every button and highlight was one of four fallback blues whatever the
 * shelter's colors. Now:
 *
 * - a block's own Styles → Accent is written on its wrapper as
 *   --petsync-accent, by a block support, as core writes a block's colors,
 *   with white text as before;
 * - otherwise the block takes the shared accent that Shelter Details prints
 *   on :root since 1.6.0 (shelterkit-profile#12): the shelter's Brand color,
 *   else the theme's button colors, with a text color that reads on it;
 * - with neither, the blue and white text.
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
		remove_theme_mod( 'background_color' );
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
		// The Adopt card is a core Group, whose own Color settings give it
		// other colors, and the button inside it takes the card's (#233).
		$card    = array( 'petsync/pet-adoption-cta', 'petsync/adoption-action' );
		$checked = 0;
		foreach ( glob( PETSYNC_DIR . 'blocks/*/style.css' ) as $css ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
			if ( ! str_contains( (string) file_get_contents( $css ), '--petsync-accent' ) ) {
				continue;
			}
			$name = 'petsync/' . basename( dirname( $css ) );
			if ( in_array( $name, $card, true ) ) {
				continue;
			}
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

		// The suite's classic theme has no background color, so no text color
		// for the accent is known, and none is written.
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

	// ─── The shared accent ─────────────────────────────────────────────────

	/**
	 * tokens.css reads Shelter Details' three custom properties, without
	 * fallbacks, so a rule's own fallback applies when none is printed.
	 */
	public function test_the_tokens_read_the_shared_accent(): void {
		$tokens = $this->css( 'assets/css/tokens.css' );

		$this->assertMatchesRegularExpression( '/--petsync-accent-theme:\s*var\(--shelterkit-accent\);/', $tokens );
		$this->assertMatchesRegularExpression( '/--petsync-accent-theme-dark:\s*var\(--shelterkit-accent-hover\);/', $tokens );
		$this->assertMatchesRegularExpression( '/--petsync-on-accent-theme:\s*var\(--shelterkit-on-accent\);/', $tokens );
		$this->assertMatchesRegularExpression( '/--petsync-accent-text-theme:\s*var\(--shelterkit-accent-text\);/', $tokens );
		$this->assertStringNotContainsString( '--wp--preset--color--primary', $tokens, 'the theme\'s primary is no longer a fallback' );
	}

	/**
	 * The shared text color was chosen for the shared accent, so a block with
	 * its own accent sets its own: white, as before.
	 */
	public function test_a_block_with_its_own_accent_keeps_white_text(): void {
		$this->assertMatchesRegularExpression(
			'/\[style\*="--petsync-accent"\]\s*\{[^}]*--petsync-on-accent:\s*#fff;/',
			$this->css( 'assets/css/tokens.css' )
		);
	}

	/**
	 * Every rule that puts text on the accent takes the text color chosen
	 * for it (#216), not a fixed white.
	 */
	public function test_text_on_the_accent_uses_the_text_chosen_for_it(): void {
		$on      = 'var(--petsync-on-accent, var(--petsync-on-accent-theme, #fff))';
		$checked = 0;
		$files   = array_merge( glob( PETSYNC_DIR . 'blocks/*/style.css' ), array( PETSYNC_DIR . 'assets/css/frontend.css' ) );
		foreach ( $files as $path ) {
			$file = substr( $path, strlen( PETSYNC_DIR ) );
			preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $this->css( $file ), $rules, PREG_SET_ORDER );
			foreach ( $rules as $rule ) {
				if ( ! preg_match( '/background(?:-color|-image)?\s*:[^;]*--petsync-accent/', $rule[2] ) ) {
					continue;
				}
				if ( ! preg_match( '/(?<![-\w])color\s*:\s*([^;]+);/', $rule[2], $color ) ) {
					continue;
				}
				$this->assertSame( $on, trim( $color[1] ), $file . ': ' . trim( $rule[1] ) );
				++$checked;
			}
		}
		$this->assertGreaterThanOrEqual( 28, $checked );
	}

	// ─── The accent as text (#216) ─────────────────────────────────────────

	/**
	 * A block with its own accent gets a text color for it, which Shelter
	 * Details works out for the page the block sits on, since 1.7.0
	 * (shelterkit-profile#21). A yellow can't be text on white, so the text
	 * is a darker yellow.
	 */
	public function test_a_blocks_own_accent_gets_text_that_reads_on_the_page(): void {
		set_theme_mod( 'background_color', 'ffffff' );
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'petsync/pet-compare-bar' );

		$text = \ShelterKit_Profile::accent_text( '#ffd60a' );
		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $text );
		$this->assertNotSame( '#ffd60a', $text );
		$this->assertSame(
			array( 'style' => '--petsync-accent:#ffd60a;--petsync-accent-text:' . $text . ';' ),
			\Petsync_Blocks::apply_accent_support( $type, array( 'customAccentColor' => '#ffd60a' ) )
		);
	}

	/**
	 * A block with its own accent and no text worked out for it, as in the
	 * editor, mixes its accent with the text around it, as the shared
	 * fallback does.
	 */
	public function test_a_blocks_own_accent_has_text_to_fall_back_on(): void {
		$this->assertMatchesRegularExpression(
			'/\[style\*="--petsync-accent"\]\s*\{[^}]*--petsync-accent-text:\s*color-mix\(in srgb, var\(--petsync-accent\) 70%, currentcolor\);/',
			$this->css( 'assets/css/tokens.css' )
		);
	}

	/**
	 * Text in the accent color takes the accent text: the block's own, the
	 * shared one, or else 70% of the accent mixed with the text around it,
	 * as ShelterKit Donations does. The accent itself stays only where the
	 * text sits on a background the rule sets: the Adopt button, which
	 * reverses the card's colors, and the light blue of an active compare
	 * button.
	 */
	public function test_text_in_the_accent_uses_the_accent_text(): void {
		$text = 'var(--petsync-accent-text, var(--petsync-accent-text-theme, color-mix(in srgb, var(--petsync-accent-theme, #2271b1) 70%, currentcolor)))';
		$kept = array(
			'blocks/adoption-action/style.css' => array( '.pet-adoption-cta__action-btn', '.pet-adoption-cta__action-btn:hover' ),
			'blocks/pet-actions/style.css'     => array( '.pet-actions__button--compare.is-active' ),
			'blocks/pet-details/style.css'     => array( '.pet-details__action-btn--compare.is-active' ),
			'blocks/pet-slider/style.css'      => array(
				'.pet-slider__action--compare:hover, .pet-slider__action--compare.is-active',
				'.pet-slider__hero-action--compare.is-active',
				'.pet-slider--cards .pet-slider__action--compare.is-active',
			),
		);

		$checked = 0;
		$found   = array();
		$files   = array_merge( glob( PETSYNC_DIR . 'blocks/*/style.css' ), array( PETSYNC_DIR . 'assets/css/frontend.css' ) );
		foreach ( $files as $path ) {
			$file = substr( $path, strlen( PETSYNC_DIR ) );
			$css  = (string) preg_replace( '#/\*.*?\*/#s', '', $this->css( $file ) );
			preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
			foreach ( $rules as $rule ) {
				if ( ! preg_match( '/(?<![-\w])color\s*:\s*([^;]+);/', $rule[2], $color ) ) {
					continue;
				}
				if ( ! str_contains( $color[1], '--petsync-accent' ) || str_contains( $color[1], 'on-accent' ) ) {
					continue;
				}
				$selector = trim( (string) preg_replace( '/\s+/', ' ', $rule[1] ) );
				if ( in_array( $selector, $kept[ $file ] ?? array(), true ) ) {
					// The accent text is worked out for the page, not for
					// the rule's own background.
					$this->assertStringNotContainsString( '--petsync-accent-text', $color[1], $file . ': ' . $selector );
					$found[] = $file . ': ' . $selector;
					continue;
				}
				$this->assertSame( $text, trim( $color[1] ), $file . ': ' . $selector );
				++$checked;
			}
		}

		$this->assertGreaterThanOrEqual( 16, $checked );
		$this->assertCount( 7, $found, 'every rule listed as keeping the accent still exists' );
	}

	public function test_the_plugin_adds_no_brand_color_style_of_its_own(): void {
		\ShelterKit_Profile::save( array( 'brand_color' => '#7b2cbf' ) );
		wp_styles()->remove( \Petsync_Blocks::TOKENS_STYLE );
		// Registering again, with a Brand color set, repeats the blocks too.
		$this->setExpectedIncorrectUsage( 'WP_Block_Type_Registry::register' );
		( new \Petsync_Blocks() )->register_blocks();

		$this->assertFalse( wp_styles()->get_data( \Petsync_Blocks::TOKENS_STYLE, 'after' ) );
	}

	/**
	 * Pets carries Shelter Details 1.6.0, so the copy that loads prints the
	 * accent tokens.css reads.
	 */
	public function test_shelter_details_prints_the_shared_accent(): void {
		\ShelterKit_Profile::save( array( 'brand_color' => '#7b2cbf' ) );
		\ShelterKit_Profile::enqueue_accent_style();

		$this->assertTrue( version_compare( \ShelterKit_Profile::VERSION, '1.6.0', '>=' ) );
		$this->assertSame(
			array( ':root{--shelterkit-accent:#7b2cbf;--shelterkit-on-accent:#ffffff;--shelterkit-accent-hover:#8f4cc9;}' ),
			wp_styles()->get_data( \ShelterKit_Profile::ACCENT_STYLE, 'after' )
		);
	}

	// ─── The Adopt card (#233) ─────────────────────────────────────────────

	public function test_the_adopt_card_has_no_fixed_colors(): void {
		$template = $this->css( 'templates/single-vcps_pet.php' );
		$editor   = $this->css( 'assets/js/blocks-editor.js' );

		$this->assertMatchesRegularExpression( '/<!-- wp:group \{"className":"pet-adoption-cta__card"\} -->/', $template );
		$this->assertStringNotContainsString( 'linear-gradient', $template );
		$this->assertStringNotContainsString( '#1e3a5f', $editor, 'the editor\'s template for a new card' );
	}

	public function test_the_adopt_card_follows_the_accent_unless_staff_color_it(): void {
		$css = $this->css( 'blocks/pet-adoption-cta/style.css' );

		$this->assertMatchesRegularExpression( '/:where\(\.pet-adoption-cta__card\)\s*\{[^}]*--petsync-accent/', $css );
		$this->assertMatchesRegularExpression( '/:where\(\.pet-adoption-cta__card\)\s*\{[^}]*color:\s*var\(--petsync-on-accent/', $css );
		$this->assertMatchesRegularExpression( '/:where\(\.pet-adoption-cta__card\)\s*\{[^}]*#1e3a5f[^}]*#2d5a87/', $css, 'navy with no accent at all, as before' );
	}

	public function test_the_adopt_button_reverses_the_cards_colors(): void {
		$css = $this->css( 'blocks/adoption-action/style.css' );

		$this->assertMatchesRegularExpression( '/\.pet-adoption-cta__action-btn\s*\{[^}]*background:\s*var\(--petsync-on-accent/', $css );
		$this->assertMatchesRegularExpression( '/\.pet-adoption-cta__action-btn\s*\{[^}]*color:\s*var\(--pet-cta-btn-color,\s*var\(--petsync-accent/', $css );
	}

	// ─── Kennel cards ──────────────────────────────────────────────────────

	/**
	 * The "Adopt me!" banner took the theme's "primary" color with white
	 * text, which is unreadable on Twenty Twenty-Three's lime.
	 */
	public function test_the_kennel_card_banner_takes_the_shared_accent(): void {
		$css = $this->css( 'assets/css/kennel-cards.css' );

		$this->assertMatchesRegularExpression(
			'/\.kennel-card__banner \{[^}]*background: var\( --shelterkit-accent, #0e7e76 \);\s*color: var\( --shelterkit-on-accent, #fff \);/',
			$css
		);
		$this->assertStringNotContainsString( '--wp--preset--color--primary', $css );
	}

	public function test_the_kennel_cards_screen_prints_the_shared_accent(): void {
		\ShelterKit_Profile::save( array( 'brand_color' => '#7b2cbf' ) );
		wp_styles()->remove( \ShelterKit_Profile::ACCENT_STYLE );

		( new \Petsync_Kennel_Cards() )->enqueue( 'vcps_pet_page_' . \Petsync_Kennel_Cards::PAGE_SLUG );

		$this->assertTrue( wp_style_is( \ShelterKit_Profile::ACCENT_STYLE, 'enqueued' ) );
		$this->assertSame(
			array( ':root{--shelterkit-accent:#7b2cbf;--shelterkit-on-accent:#ffffff;--shelterkit-accent-hover:#8f4cc9;}' ),
			wp_styles()->get_data( \ShelterKit_Profile::ACCENT_STYLE, 'after' )
		);
		$this->assertTrue( wp_style_is( 'petsync-kennel-cards', 'enqueued' ), 'the card styles still load, accent or not' );
	}

	// ─── Deprecated ────────────────────────────────────────────────────────

	public function test_the_deprecated_helpers_hand_over_to_shelter_details(): void {
		\ShelterKit_Profile::save( array( 'brand_color' => '#7B2CBF' ) );

		$this->assertSame( '#7b2cbf', \Petsync_Blocks::brand_color() );
		$this->assertSame( \ShelterKit_Profile::block_color( 'vividRed', null ), \Petsync_Blocks::block_color( 'vividRed', null ) );
	}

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

	private function css( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( PETSYNC_DIR . $file );
	}
}
