<?php
/**
 * Pet Listing Grid's server context describes the pets it renders (#275).
 *
 * After an in-place update, a watch on the element that declares the
 * grid's context copies the listing the server rendered for the update back
 * into it: the total, the pets on screen and the rest of the keys below,
 * which GridServerContextTest checks the script copies. So the element
 * carries the watch, the context carries those keys, and they match the
 * cards: the same total, and the same pets in the same order, filtered or
 * not. GridServerContextTest covers the script's side.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class GridServerContextMarkupTest extends PetTestCase {

	/**
	 * The keys the script copies, as GridServerContextTest has them.
	 */
	private const RENDERED_LISTING_KEYS = array( 'total', 'totalPages', 'page', 'petIds', 'filterCounts' );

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
		unset( $_GET['filter_animal'], $_GET['pet_search'] );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		parent::tear_down();
	}

	/**
	 * The grid's context, and the pets its cards show, in order.
	 *
	 * @return array{0: array<string, mixed>, 1: int[]}
	 */
	private function render_grid(): array {
		$GLOBALS['wp_interactivity'] = null;
		$html                        = render_block( parse_blocks( '<!-- wp:petsync/pet-listing-grid /-->' )[0] );

		$this->assertSame( 1, preg_match( '/<div class="pet-listing-grid__inner"[^>]*>/', $html, $tag ), 'the grid has its inner element' );
		$this->assertStringContainsString( 'data-wp-watch="callbacks.syncRenderedListing"', $tag[0], 'the watch is on the element that declares the context' );
		$this->assertSame( 1, preg_match( '/data-wp-context=\'([^\']*)\'/', $tag[0], $m ), 'and that element prints the context' );
		$context = json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
		$this->assertIsArray( $context );
		foreach ( self::RENDERED_LISTING_KEYS as $key ) {
			$this->assertArrayHasKey( $key, $context, "the server renders $key for the watch to copy" );
		}

		preg_match_all( '/<li\b[^>]*\bclass="pet-listing-grid__item[^"]*"[^>]*\bdata-wp-key="pet-(\d+)"/', $html, $cards );

		return array( $context, array_map( 'intval', $cards[1] ) );
	}

	/**
	 * Context and cards agree.
	 *
	 * @param array<string, mixed> $context The grid's context.
	 * @param int[]                $cards   The pets on its cards.
	 */
	private function assert_describes( array $context, array $cards, string $when ): void {
		$this->assertSame( count( $cards ), $context['total'], "the total is the pets on screen, $when" );
		$this->assertSame( $cards, array_map( static fn( array $pet ): int => (int) $pet['id'], $context['petIds'] ), "petIds are the pets on screen, $when" );
	}

	public function test_the_context_describes_the_pets_on_screen_filtered_or_not(): void {
		wp_insert_term( 'Dog', 'vcps_pet_animal', array( 'slug' => 'dog' ) );
		wp_insert_term( 'Cat', 'vcps_pet_animal', array( 'slug' => 'cat' ) );
		$dogs = array();
		foreach ( array( 'Biscuit', 'Pepper' ) as $name ) {
			$dogs[] = $this->make_manual_pet( array( 'post_title' => $name ) );
			wp_set_object_terms( end( $dogs ), 'dog', 'vcps_pet_animal' );
		}
		$cat = $this->make_manual_pet( array( 'post_title' => 'Juniper' ) );
		wp_set_object_terms( $cat, 'cat', 'vcps_pet_animal' );

		list( $all, $all_cards ) = $this->render_grid();
		$this->assertCount( 3, $all_cards );
		$this->assert_describes( $all, $all_cards, 'unfiltered' );

		$_GET['filter_animal']    = 'dog';
		list( $dog, $dog_cards ) = $this->render_grid();
		$this->assertEqualsCanonicalizing( $dogs, $dog_cards );
		$this->assert_describes( $dog, $dog_cards, 'filtered to dogs' );

		unset( $_GET['filter_animal'] );
		$_GET['pet_search']          = 'zebra';
		list( $none, $none_cards ) = $this->render_grid();
		$this->assertSame( array(), $none_cards );
		$this->assert_describes( $none, $none_cards, 'with no results' );
	}
}
