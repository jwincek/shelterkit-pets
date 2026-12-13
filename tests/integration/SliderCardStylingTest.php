<?php
/**
 * Pet Slider's card gap and corners use the standard settings.
 *
 * Issue #171. The slider had its own Card Gap and Card Border Radius
 * sliders, stored as cardGap and cardBorderRadius in pixels. They are now
 * the standard Block spacing and Radius settings, which offer the theme's
 * spacing sizes and any unit. render.php still feeds the same two custom
 * properties, so:
 *
 * - an untouched slider writes exactly what it always wrote (16px, 12px);
 * - a slider saved before the change keeps its values until it is saved
 *   again, when the editor moves them into the standard settings;
 * - Styles → Blocks → Pet Slider applies too, which core would not do for
 *   this block on its own.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Blocks;
use WP_Block_Type_Registry;
use WP_Theme_JSON_Data;
use WP_Theme_JSON_Resolver;

final class SliderCardStylingTest extends PetTestCase {

	/** Styles → Blocks → Pet Slider, for the tests that set them. */
	private array $global_slider_styles = array();

	public function tear_down(): void {
		remove_filter( 'wp_theme_json_data_user', array( $this, 'add_global_slider_styles' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		parent::tear_down();
	}

	public function test_the_slider_offers_the_standard_settings_without_styling_its_wrapper(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'petsync/pet-slider' );

		$this->assertTrue( block_has_support( $type, array( 'spacing', 'blockGap' ) ) );
		$this->assertTrue( block_has_support( $type, array( '__experimentalBorder', 'radius' ) ) );
		$this->assertTrue( wp_should_skip_block_supports_serialization( $type, 'spacing', 'blockGap' ) );
		$this->assertTrue( wp_should_skip_block_supports_serialization( $type, '__experimentalBorder', 'radius' ) );
		$this->assertFalse(
			wp_should_skip_block_supports_serialization( $type, 'spacing', 'padding' ),
			'padding and margin still style the wrapper'
		);
		$this->assertArrayNotHasKey( 'cardGap', $type->attributes );
		$this->assertArrayNotHasKey( 'cardBorderRadius', $type->attributes );
	}

	public function test_nothing_set_keeps_what_the_slider_always_wrote(): void {
		$this->assertSame(
			array(
				'gap'          => '16px',
				'radius'       => '12px',
				'radius_top'   => '',
				'flush_cards'  => false,
				'flush_radius' => false,
			),
			Petsync_Blocks::slider_card_styling( array() )
		);

		$html = $this->render( '<!-- wp:petsync/pet-slider /-->' );
		$this->assertSliderVars( '16px', '12px', $html );
		$this->assertStringNotContainsString( '--slider-card-radius-top', $html );
		$this->assertStringNotContainsString( 'data-flush-', $html );
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public static function standard_values(): array {
		return array(
			'custom units'  => array(
				array(
					'spacing' => array( 'blockGap' => '2rem' ),
					'border'  => array( 'radius' => '8px' ),
				),
				'2rem',
				'8px',
			),
			'theme presets' => array(
				array(
					'spacing' => array( 'blockGap' => 'var:preset|spacing|40' ),
					'border'  => array( 'radius' => 'var:preset|border-radius|small' ),
				),
				'var(--wp--preset--spacing--40)',
				'var(--wp--preset--border-radius--small)',
			),
			'only the gap'  => array(
				array( 'spacing' => array( 'blockGap' => '0.5rem' ) ),
				'0.5rem',
				'12px',
			),
			'only a radius' => array(
				array( 'border' => array( 'radius' => '50%' ) ),
				'16px',
				'50%',
			),
			'a bare number' => array(
				array( 'spacing' => array( 'blockGap' => '24' ) ),
				'24px',
				'12px',
			),
		);
	}

	/**
	 * @dataProvider standard_values
	 */
	public function test_the_standard_settings_feed_the_slider( array $style, string $gap, string $radius ): void {
		$styling = Petsync_Blocks::slider_card_styling( array( 'style' => $style ) );

		$this->assertSame( $gap, $styling['gap'] );
		$this->assertSame( $radius, $styling['radius'] );

		$html = $this->render( '<!-- wp:petsync/pet-slider ' . wp_json_encode( array( 'style' => $style ) ) . ' /-->' );
		$this->assertSliderVars( $gap, $radius, $html );
	}

	public function test_corners_set_one_by_one_reach_the_image_too(): void {
		$styling = Petsync_Blocks::slider_card_styling(
			array(
				'style' => array(
					'border' => array(
						'radius' => array(
							'topLeft'     => '20px',
							'topRight'    => '4px',
							'bottomRight' => '0',
						),
					),
				),
			)
		);

		// The corner left out keeps the default.
		$this->assertSame( '20px 4px 0 12px', $styling['radius'] );
		$this->assertSame( '20px 4px', $styling['radius_top'] );
		$this->assertFalse( $styling['flush_radius'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
		$css = (string) file_get_contents( PETSYNC_DIR . 'blocks/pet-slider/style.css' );
		$this->assertStringContainsString(
			'border-radius: var(--slider-card-radius-top, var(--slider-card-radius) var(--slider-card-radius)) 0 0;',
			$css,
			'a four-value radius cannot be repeated for the top corners, so the image needs its own pair'
		);
	}

	public function test_zero_still_makes_the_cards_flush(): void {
		$styling = Petsync_Blocks::slider_card_styling(
			array(
				'style' => array(
					'spacing' => array( 'blockGap' => '0px' ),
					'border'  => array(
						'radius' => array(
							'topLeft'     => '0',
							'topRight'    => '0rem',
							'bottomRight' => '0px',
							'bottomLeft'  => '0%',
						),
					),
				),
			)
		);

		$this->assertTrue( $styling['flush_cards'] );
		$this->assertTrue( $styling['flush_radius'] );

		$this->assertFalse( Petsync_Blocks::slider_card_styling( array( 'style' => array( 'spacing' => array( 'blockGap' => '0.5rem' ) ) ) )['flush_cards'] );

		$html = $this->render( '<!-- wp:petsync/pet-slider {"style":{"spacing":{"blockGap":"0"}}} /-->' );
		$this->assertStringContainsString( 'data-flush-cards', $html );
	}

	/**
	 * A slider saved before 3.3.0 keeps its look on the front end until it
	 * is next saved. WordPress keeps attributes a block no longer declares,
	 * so render.php still sees them.
	 */
	public function test_a_slider_saved_with_the_old_settings_keeps_them(): void {
		$html = $this->render( '<!-- wp:petsync/pet-slider {"cardGap":24,"cardBorderRadius":0} /-->' );

		$this->assertSliderVars( '24px', '0px', $html );
		$this->assertStringContainsString( 'data-flush-radius', $html );
		$this->assertStringNotContainsString( 'data-flush-cards', $html );

		$flush = $this->render( '<!-- wp:petsync/pet-slider {"cardGap":0} /-->' );
		$this->assertStringContainsString( 'data-flush-cards', $flush );
	}

	public function test_the_blocks_own_setting_beats_an_old_one(): void {
		$styling = Petsync_Blocks::slider_card_styling(
			array(
				'cardGap'          => 40,
				'cardBorderRadius' => 2,
				'style'            => array(
					'spacing' => array( 'blockGap' => '1rem' ),
					'border'  => array( 'radius' => array( 'topLeft' => '6px' ) ),
				),
			)
		);

		$this->assertSame( '1rem', $styling['gap'] );
		// Corners the block leaves out keep the slider's old radius.
		$this->assertSame( '6px 2px 2px 2px', $styling['radius'] );
	}

	public function test_styles_for_the_pet_slider_block_apply(): void {
		$this->set_global_slider_styles(
			array(
				'spacing' => array( 'blockGap' => 'var:preset|spacing|30' ),
				'border'  => array( 'radius' => '4px' ),
			)
		);

		$this->assertSame( 'var(--wp--preset--spacing--30)', Petsync_Blocks::slider_card_styling( array() )['gap'] );
		$this->assertSame( '4px', Petsync_Blocks::slider_card_styling( array() )['radius'] );

		// The block's own settings, old or new, come first.
		$own = Petsync_Blocks::slider_card_styling(
			array(
				'cardGap' => 8,
				'style'   => array( 'border' => array( 'radius' => '10px' ) ),
			)
		);
		$this->assertSame( '8px', $own['gap'] );
		$this->assertSame( '10px', $own['radius'] );
	}

	public function test_styles_for_other_blocks_do_not_apply(): void {
		$this->set_global_slider_styles( array(), array( 'spacing' => array( 'blockGap' => '3rem' ) ) );

		$this->assertSame( '16px', Petsync_Blocks::slider_card_styling( array() )['gap'] );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function unsafe_values(): array {
		return array(
			'a second declaration' => array( '1px;position:fixed' ),
			'a closing brace'      => array( '1px}body{display:none' ),
			'a quoted value'       => array( '"1px"' ),
			'an odd preset'        => array( 'var:preset|spacing|40;x' ),
			'not a value'          => array( array( 'nested' => true ) ),
		);
	}

	/**
	 * Saved style values are only as trustworthy as whoever wrote the post.
	 *
	 * @dataProvider unsafe_values
	 */
	public function test_a_value_that_could_end_the_declaration_is_refused( mixed $value ): void {
		$styling = Petsync_Blocks::slider_card_styling(
			array(
				'style' => array(
					'spacing' => array( 'blockGap' => $value ),
					'border'  => array( 'radius' => $value ),
				),
			)
		);

		$this->assertSame( '16px', $styling['gap'] );
		$this->assertSame( '12px', $styling['radius'] );
	}

	public function test_the_editor_moves_the_old_settings_and_drops_the_old_controls(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
		$js = (string) file_get_contents( PETSYNC_DIR . 'blocks/pet-slider/editor.js' );

		$this->assertStringContainsString( "'blocks.getBlockAttributes'", $js );
		$this->assertStringContainsString( 'saved.cardGap', $js );
		$this->assertStringContainsString( 'saved.cardBorderRadius', $js );
		$this->assertStringNotContainsString( 'RangeControl', $js, 'the Card Styling sliders are replaced by the standard controls' );
		$this->assertStringNotContainsString( '--slider-gap', $js, 'the editor preview takes the gap from the server like the front end' );
	}

	public function add_global_slider_styles( WP_Theme_JSON_Data $data ): WP_Theme_JSON_Data {
		return $data->update_with(
			array(
				'version' => 3,
				'styles'  => array( 'blocks' => $this->global_slider_styles ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $slider Styles for Pet Slider.
	 * @param array<string, mixed> $group  Styles for core/group, to show they stay there.
	 */
	private function set_global_slider_styles( array $slider, array $group = array() ): void {
		$this->global_slider_styles = array_filter(
			array(
				'petsync/pet-slider' => $slider,
				'core/group'         => $group,
			)
		);
		add_filter( 'wp_theme_json_data_user', array( $this, 'add_global_slider_styles' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	/**
	 * The two properties, whole: WordPress 7.2 drops the style attribute's
	 * trailing semicolon, 6.9 keeps it.
	 */
	private function assertSliderVars( string $gap, string $radius, string $html ): void {
		$this->assertMatchesRegularExpression(
			'/style="--slider-gap:' . preg_quote( $gap, '/' ) . ';--slider-card-radius:' . preg_quote( $radius, '/' ) . '[;"]/',
			$html
		);
	}

	private function render( string $markup ): string {
		$this->make_manual_pet( array( 'post_title' => 'Juniper' ) );

		$html = do_blocks( $markup );
		$this->assertStringContainsString( 'pet-slider__', $html, 'the slider must render for this to test anything' );

		return $html;
	}
}
