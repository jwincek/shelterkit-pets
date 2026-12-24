<?php
/**
 * Markup the accessibility checker flagged on the pets archive and the
 * Adoptable Pets page (#270).
 *
 * Each filter chip was a <button role="listitem">: the role replaced the
 * button's own, so screen readers announced a list item, not a button that
 * removes the filter, and "Clear all" sat in the list as a plain button.
 * Pet Listing Grid's pet names were <h3>, with only the page's <h1> above
 * them. And the shipped templates printed the Pet Floating UI part after the
 * footer, which left back to top outside every landmark.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Templates;

final class ListingLandmarksTest extends PetTestCase {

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
		unset( $_GET['filter_animal'], $_GET['compat_goodWithDogs'], $_GET['pet_search'] );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		parent::tear_down();
	}

	private function render( string $markup ): string {
		$GLOBALS['wp_interactivity'] = null;

		return render_block( parse_blocks( $markup )[0] );
	}

	/**
	 * A grid with one adoptable dog in it.
	 */
	private function make_dog(): void {
		wp_insert_term( 'Dog', 'vcps_pet_animal', array( 'slug' => 'dog' ) );
		$pet = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		wp_set_object_terms( $pet, 'dog', 'vcps_pet_animal' );
	}

	/**
	 * The active filters list: its opening tag, and each of its items.
	 *
	 * @return array{string, list<string>}
	 */
	private function chips( string $html ): array {
		$this->assertSame( 1, preg_match( '/(<ul class="pet-listing-grid__active-filters"[^>]*>)(.*?)<\/ul>/s', $html, $list ), 'the chips are a <ul>' );
		preg_match_all( '/<li\b[^>]*>(.*?)<\/li>/s', $list[2], $items );
		$this->assertSame( '', trim( (string) preg_replace( '/<li\b[^>]*>.*?<\/li>/s', '', $list[2] ) ), 'the list holds nothing but its items' );

		return array( $list[1], $items[1] );
	}

	public function test_each_chip_is_a_plain_button_in_its_own_list_item(): void {
		$this->make_dog();
		$_GET['filter_animal']       = 'dog';
		$_GET['compat_goodWithDogs'] = '1';
		$_GET['pet_search']          = 'Bis';

		$html             = $this->render( '<!-- wp:petsync/pet-listing-grid /-->' );
		[ $list, $items ] = $this->chips( $html );
		$last             = array_pop( $items );
		$filters          = $items;

		$this->assertStringContainsString( 'role="list"', $list, 'still a list in Safari, which drops the role from a list without bullets' );
		$this->assertStringContainsString( 'aria-label="Active filters"', $list );
		$this->assertCount( 3, $filters, 'an item for each filter' );
		foreach ( array_merge( $filters, array( $last ) ) as $item ) {
			$this->assertSame( 1, preg_match_all( '/<button\b([^>]*)>/', $item, $buttons ), 'one button in each item' );
			$this->assertDoesNotMatchRegularExpression( '/\srole=/', $buttons[1][0], 'the button keeps its own role' );
		}
		foreach ( $filters as $item ) {
			$this->assertStringContainsString( 'data-wp-on--click="actions.removeFilter"', $item );
		}
		$this->assertStringContainsString( 'data-wp-on--click="actions.resetFilters"', $last, 'Clear all is in an item of its own' );
		$this->assertStringNotContainsString( 'role="listitem"', $html );
	}

	public function test_one_filter_has_no_clear_all(): void {
		$this->make_dog();
		$_GET['filter_animal'] = 'dog';

		[ , $items ] = $this->chips( $this->render( '<!-- wp:petsync/pet-listing-grid /-->' ) );

		$this->assertCount( 1, $items );
		$this->assertStringNotContainsString( 'actions.resetFilters', $items[0] );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function heading_levels(): array {
		return array(
			'none set: right under the page title' => array( null, 'h2' ),
			'under a section heading'              => array( 3, 'h3' ),
			'deeper'                               => array( 4, 'h4' ),
			'the deepest'                          => array( 6, 'h6' ),
			'the page title\'s level'              => array( 1, 'h2' ),
			'past h6'                              => array( 7, 'h2' ),
			'not a number'                         => array( 'h1', 'h2' ),
		);
	}

	/**
	 * @dataProvider heading_levels
	 *
	 * @param mixed $level The block's headingLevel, or null for none.
	 */
	public function test_pet_names_use_the_heading_level( $level, string $tag ): void {
		$this->make_dog();
		$attrs = null === $level ? '' : ' ' . wp_json_encode( array( 'headingLevel' => $level ) );
		$html  = $this->render( "<!-- wp:petsync/pet-listing-grid$attrs /-->" );

		$this->assertSame( 1, preg_match_all( '/<(h[1-6])\b[^>]*\bclass="pet-listing-grid__card-name"[^>]*>.*?<\/(h[1-6])>/s', $html, $names, PREG_SET_ORDER ), 'one pet name' );
		$this->assertSame( array( $tag, $tag ), array( $names[0][1], $names[0][2] ) );
	}

	public function test_the_heading_level_is_a_block_setting(): void {
		$json = json_decode( (string) file_get_contents( PETSYNC_DIR . 'blocks/pet-listing-grid/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.

		$this->assertSame(
			array(
				'type'    => 'integer',
				'default' => 2,
				'enum'    => array( 2, 3, 4, 5, 6 ),
			),
			$json['attributes']['headingLevel']
		);
	}

	/**
	 * The chain of blocks from the top of a template down to the first block
	 * that matches, or null.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return list<array<string, mixed>>|null
	 */
	private static function path_to( array $blocks, callable $is_target ): ?array {
		foreach ( $blocks as $block ) {
			if ( $is_target( $block ) ) {
				return array( $block );
			}
			$below = self::path_to( $block['innerBlocks'], $is_target );
			if ( null !== $below ) {
				return array_merge( array( $block ), $below );
			}
		}

		return null;
	}

	public function test_every_template_puts_the_floating_ui_inside_main(): void {
		$files = (array) glob( PETSYNC_DIR . 'templates/*.php' );
		$this->assertNotEmpty( $files );

		foreach ( $files as $file ) {
			$slug   = basename( $file, '.php' );
			$blocks = parse_blocks( Petsync_Templates::markup( 'templates', $slug ) );
			$path   = self::path_to(
				$blocks,
				static fn( array $b ): bool => 'core/template-part' === $b['blockName'] && 'pet-floating-ui' === ( $b['attrs']['slug'] ?? '' )
			);
			$this->assertNotNull( $path, "$slug prints the Pet Floating UI part" );

			$ancestors = array_slice( $path, 0, -1 );
			$in_main   = array_filter( $ancestors, static fn( array $b ): bool => 'core/group' === $b['blockName'] && 'main' === ( $b['attrs']['tagName'] ?? '' ) );
			$this->assertNotEmpty( $in_main, "$slug prints the Pet Floating UI part inside <main>, so back to top is in a landmark" );
		}
	}
}
