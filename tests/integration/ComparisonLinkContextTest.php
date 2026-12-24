<?php
/**
 * Pet Comparison gives its script the pets it shows (#268).
 *
 * On the comparison page, the pets come from the link's ?compare=, which may
 * be someone else's comparison. The script's Remove and Share buttons work
 * on the block's own list of pets, which the block puts in its context. A
 * request from the browser can't carry the link, so asking the server would
 * answer with the visitor's own list instead. ComparisonLinkActionsTest
 * covers the script's side.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class ComparisonLinkContextTest extends PetTestCase {

	/**
	 * The Interactivity API instance, kept so this test leaves it as found.
	 *
	 * @var mixed
	 */
	private $saved_interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->saved_interactivity   = $GLOBALS['wp_interactivity'] ?? null;
		$GLOBALS['wp_interactivity'] = null;
	}

	public function tear_down(): void {
		unset( $_COOKIE['pet_comparison'], $_GET['compare'] );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		parent::tear_down();
	}

	/**
	 * Pet Comparison on a comparison link, for a visitor whose own saved
	 * comparison holds other pets.
	 *
	 * @param int[] $link Pets in the link.
	 * @param int[] $own  Pets in the visitor's own saved comparison.
	 */
	private function render( array $link, array $own ): string {
		wp_set_current_user( 0 );
		$_COOKIE['pet_comparison']   = wp_slash( (string) wp_json_encode( $own ) );
		$_GET['compare']             = implode( ',', $link );
		$GLOBALS['wp_interactivity'] = null;

		return render_block( parse_blocks( '<!-- wp:petsync/pet-comparison /-->' )[0] );
	}

	/**
	 * Every data-wp-context in the markup, as written.
	 *
	 * @return string[]
	 */
	private static function contexts( string $html ): array {
		preg_match_all( '/\sdata-wp-context=(["\'])(.*?)\1/s', $html, $m );

		return array_map( static fn( string $raw ): string => html_entity_decode( $raw, ENT_QUOTES ), $m[2] );
	}

	public function test_the_block_gives_its_script_the_links_pets_in_the_links_order(): void {
		$pets = array();
		foreach ( array( 'Rocco', 'Cocoa', 'Maple', 'Sunny' ) as $name ) {
			$pets[ $name ] = $this->make_manual_pet( array( 'post_title' => $name ) );
		}
		$link = array( $pets['Maple'], $pets['Rocco'], $pets['Cocoa'] );

		$contexts = self::contexts( $this->render( $link, array( $pets['Sunny'], $pets['Rocco'] ) ) );
		$this->assertNotEmpty( $contexts, 'the block has a context' );

		$block = json_decode( $contexts[0], true );
		$this->assertIsArray( $block, 'the block context is JSON' );
		$this->assertSame( $link, array_map( 'intval', array_column( $block['comparisonPets'] ?? array(), 'id' ) ), 'the pets on screen, in the link order' );
		$this->assertSame( get_post_type_archive_link( 'vcps_pet' ), $block['archiveUrl'] ?? null, 'the link Share and Remove build on' );
	}

	/**
	 * The Remove buttons read the block's pets through their own context,
	 * which holds only their pet. A context that named another namespace, or
	 * held a list of its own, would hide the block's.
	 */
	public function test_each_remove_button_can_see_the_blocks_pets(): void {
		$link = array( $this->make_manual_pet(), $this->make_manual_pet(), $this->make_manual_pet() );
		$html = $this->render( $link, array() );

		preg_match_all( '/data-wp-on--click="actions\.removeAndRefresh"/', $html, $buttons );
		$this->assertGreaterThanOrEqual( count( $link ), count( $buttons[0] ), 'a Remove button for each pet' );

		$pet_contexts = array_slice( self::contexts( $html ), 1 );
		$this->assertNotEmpty( $pet_contexts, 'the pets have contexts of their own' );
		foreach ( $pet_contexts as $context ) {
			$this->assertStringStartsWith( '{', $context, 'no other namespace' );
			$pet = json_decode( $context, true );
			$this->assertIsArray( $pet );
			$this->assertArrayNotHasKey( 'comparisonPets', $pet );
			$this->assertArrayNotHasKey( 'archiveUrl', $pet );
			$this->assertContains( (int) ( $pet['petId'] ?? 0 ), $link, 'one of the pets on screen' );
		}
	}
}
