<?php
/**
 * Typography → Size reaches the text inside the pet blocks.
 *
 * Issue #169. The Size setting writes a size on a block's wrapper only, and
 * every font size inside the pet blocks was fixed in rem or px, so it moved
 * nothing. Now:
 *
 * - the page-level blocks (Pet Listing Grid, Pet Slider, Pet Details, Pet
 *   Comparison, Pet Card) offer Size;
 * - their font sizes, and those of the blocks that sit inside Pet Details,
 *   are multiples of --petsync-base-size, which is 1rem until a Size is
 *   chosen, so nothing changes until then;
 * - a block support adds the class petsync-sized when a Size is chosen, and
 *   tokens.css switches the base to the chosen size on it.
 *
 * The sizes on the page were measured in a browser, before and after, on four
 * themes. This guards the shape that keeps them right.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block_Type_Registry;

final class BlockFontSizeTest extends PetTestCase {

	/** The blocks that offer Size, chosen in #169. */
	private const SIZED_BLOCKS = array(
		'pet-listing-grid',
		'pet-slider',
		'pet-details',
		'pet-comparison',
		'pet-card',
	);

	/**
	 * Stylesheets whose font sizes follow the base: the blocks above, the
	 * blocks that sit inside Pet Details, and the shared Compare button.
	 */
	private const FOLLOWING_STYLESHEETS = array(
		'blocks/pet-listing-grid/style.css',
		'blocks/pet-slider/style.css',
		'blocks/pet-details/style.css',
		'blocks/pet-comparison/style.css',
		'blocks/pet-card/style.css',
		'blocks/pet-gallery/style.css',
		'blocks/pet-actions/style.css',
		'blocks/pet-attributes/style.css',
		'blocks/pet-compatibility/style.css',
		'blocks/pet-health/style.css',
		'blocks/pet-adoption-cta/style.css',
		'blocks/adoption-action/style.css',
	);

	public function test_exactly_the_page_level_blocks_offer_size(): void {
		$offering = array();
		foreach ( glob( PETSYNC_DIR . 'blocks/*/block.json' ) as $file ) {
			$json = json_decode( (string) file_get_contents( $file ), true );
			if ( ! empty( $json['supports']['typography']['fontSize'] ) ) {
				$offering[] = basename( dirname( $file ) );
				$this->assertTrue(
					! empty( $json['supports']['typography']['__experimentalDefaultControls']['fontSize'] ),
					basename( dirname( $file ) ) . ': show the control without opening the panel menu'
				);
			}
		}
		sort( $offering );
		$expected = self::SIZED_BLOCKS;
		sort( $expected );

		$this->assertSame( $expected, $offering );
	}

	/**
	 * A rem or px size, or a theme preset used bare, would ignore the chosen
	 * Size again. em follows the wrapper already; the slider's own variables
	 * are set from the base where they are defined.
	 */
	public function test_every_font_size_in_the_following_blocks_follows_the_base(): void {
		foreach ( self::FOLLOWING_STYLESHEETS as $file ) {
			$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( PETSYNC_DIR . $file ) );
			preg_match_all( '/(?<![\w-])(font-size|--slider-(?:name|meta)-font-size)\s*:\s*([^;}]+)/', $css, $m, PREG_SET_ORDER );
			$this->assertNotEmpty( $m, $file );

			foreach ( $m as $decl ) {
				$value = trim( $decl[2] );
				// The preset fallbacks are allowed inside the sized override only.
				$bare = (string) preg_replace( '/var\(--petsync-size-(?:small|medium), var\(--wp--preset--font-size--(?:small|medium), [0-9.]+rem\)\)/', '', $value );

				$this->assertDoesNotMatchRegularExpression( '/\d(?:rem|px)\b/', $bare, "{$file}: {$decl[1]}: {$value}" );
				$this->assertStringNotContainsString( '--wp--preset--font-size', $bare, "{$file}: a theme size must be wrapped: {$value}" );
			}
		}

		$frontend = (string) file_get_contents( PETSYNC_DIR . 'assets/css/frontend.css' );
		$this->assertStringContainsString( 'var(--petsync-size-small, var(--wp--preset--font-size--small, 0.875rem))', $frontend, "Pet Card's Compare button" );
	}

	public function test_the_base_is_one_rem_until_a_size_is_chosen(): void {
		$tokens = (string) file_get_contents( PETSYNC_DIR . 'assets/css/tokens.css' );

		$this->assertMatchesRegularExpression( '/@property --petsync-base-size \{\s*syntax: "<length>";\s*inherits: true;\s*initial-value: 16px;/', $tokens, 'registered, so 1em is worked out once, on the wrapper' );
		$this->assertMatchesRegularExpression( '/:root \{\s*--petsync-base-size: 1rem;/', $tokens );
	}

	/**
	 * The switch must cover every block that offers Size, and only those: a
	 * block missing here would show the control and change only its wrapper.
	 */
	public function test_the_switch_covers_exactly_the_blocks_offering_size(): void {
		$tokens = (string) file_get_contents( PETSYNC_DIR . 'assets/css/tokens.css' );
		preg_match( '/((?:\.wp-block-petsync-[a-z-]+\.petsync-sized,?\s*)+)\{([^}]*)\}/', $tokens, $rule );
		$this->assertNotEmpty( $rule, 'the sized rule' );

		preg_match_all( '/\.wp-block-petsync-([a-z-]+)\.petsync-sized/', $rule[1], $names );
		$switched = $names[1];
		sort( $switched );
		$expected = self::SIZED_BLOCKS;
		sort( $expected );

		$this->assertSame( $expected, $switched );
		$this->assertStringContainsString( '--petsync-base-size: 1em;', $rule[2] );
	}

	public function test_a_chosen_size_adds_the_class(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::SIZED_BLOCKS as $block ) {
			$type = $registry->get_registered( 'petsync/' . $block );
			$this->assertNotNull( $type, $block );

			$this->assertSame( array( 'class' => \Petsync_Blocks::SIZED_CLASS ), \Petsync_Blocks::apply_size_support( $type, array( 'fontSize' => 'large' ) ), "{$block}: a theme size" );
			$this->assertSame( array( 'class' => \Petsync_Blocks::SIZED_CLASS ), \Petsync_Blocks::apply_size_support( $type, array( 'style' => array( 'typography' => array( 'fontSize' => '24px' ) ) ) ), "{$block}: a custom size" );
			$this->assertSame( array(), \Petsync_Blocks::apply_size_support( $type, array() ), "{$block}: none chosen" );
		}
	}

	/**
	 * Pet Slider's own name and meta sizes put a class and a style containing
	 * "font-size" on its wrapper. They must not count as a chosen Size, which
	 * is why the switch keys on the plugin's own class.
	 */
	public function test_the_sliders_own_text_sizes_are_not_a_chosen_size(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'petsync/pet-slider' );

		$this->assertSame(
			array(),
			\Petsync_Blocks::apply_size_support(
				$type,
				array(
					'nameFontSize' => '20px',
					'metaFontSize' => '15px',
				)
			)
		);
	}

	public function test_other_blocks_are_left_alone(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		$this->assertSame( array(), \Petsync_Blocks::apply_size_support( $registry->get_registered( 'core/paragraph' ), array( 'fontSize' => 'large' ) ), 'a core block' );
		$this->assertSame( array(), \Petsync_Blocks::apply_size_support( $registry->get_registered( 'petsync/pet-gallery' ), array( 'fontSize' => 'large' ) ), 'a pet block that follows Pet Details instead' );
	}

	public function test_a_rendered_block_carries_the_class_only_with_a_size(): void {
		// The comparison renders only on a ?compare= request; an unknown pet
		// gives its empty state, which still has the block's wrapper.
		$_GET['compare'] = '999999';

		$sized = new \WP_HTML_Tag_Processor( do_blocks( '<!-- wp:petsync/pet-comparison {"style":{"typography":{"fontSize":"24px"}}} /-->' ) );
		$this->assertTrue( $sized->next_tag( array( 'class_name' => 'wp-block-petsync-pet-comparison' ) ) );
		$this->assertTrue( $sized->has_class( \Petsync_Blocks::SIZED_CLASS ) );

		$plain = new \WP_HTML_Tag_Processor( do_blocks( '<!-- wp:petsync/pet-comparison /-->' ) );
		$this->assertTrue( $plain->next_tag( array( 'class_name' => 'wp-block-petsync-pet-comparison' ) ) );
		$this->assertFalse( $plain->has_class( \Petsync_Blocks::SIZED_CLASS ) );
	}

	public function tear_down(): void {
		unset( $_GET['compare'] );
		parent::tear_down();
	}
}
