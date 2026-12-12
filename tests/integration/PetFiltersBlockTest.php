<?php
/**
 * The Pet Filters block filters the pets page, and its script runs (#209).
 *
 * Three things were wrong with it since the first release:
 *
 * - Apply Filters sent `animal=cat` and `good_with_dogs=yes`, and the pet grid
 *   reads `filter_animal` and `compat_goodWithDogs`. Nothing filtered.
 * - Its counts were plain term counts, which include adopted pets the grid
 *   hides, so "Cat (8)" found seven.
 * - Its script read a context the block never printed, so every change threw
 *   and no announcement ran.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class PetFiltersBlockTest extends PetTestCase {

	private const BLOCK = '<!-- wp:petsync/pet-filters /-->';

	public function tear_down(): void {
		unset( $_GET['filter_animal'], $_GET['compat_goodWithDogs'] );
		parent::tear_down();
	}

	/**
	 * A pet of this animal, with this status.
	 */
	private function pet( string $animal, string $status ): int {
		$id = $this->make_manual_pet( array( 'post_title' => ucfirst( $animal ) . ' ' . $status ) );
		wp_set_object_terms( $id, $animal, 'vcps_pet_animal' );
		wp_set_object_terms( $id, $status, 'vcps_pet_status' );

		return $id;
	}

	/**
	 * The names the pet grid reads from the address.
	 *
	 * @return string[]
	 */
	private function grid_parameters(): array {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/pet-listing-grid/render.php' );
		preg_match_all( "/query_param\\( '([A-Za-z_]+)' \\)/", $source, $matches );

		return $matches[1];
	}

	public function test_every_field_is_one_the_grid_reads(): void {
		$this->pet( 'cat', 'available' );

		$html = do_blocks( self::BLOCK );
		preg_match_all( '/<(?:select|input)[^>]*\sname="([^"]+)"/', $html, $matches );

		$this->assertContains( 'filter_animal', $matches[1] );
		$this->assertContains( 'compat_goodWithDogs', $matches[1] );
		$this->assertSame(
			array(),
			array_values( array_diff( $matches[1], $this->grid_parameters() ) ),
			'every field the form sends is one the grid filters by'
		);
	}

	public function test_counts_leave_out_pets_the_grid_hides(): void {
		$this->pet( 'cat', 'available' );
		$this->pet( 'cat', 'available' );
		$this->pet( 'cat', 'adopted' );

		$html = do_blocks( self::BLOCK );

		$this->assertMatchesRegularExpression( '/value="cat"[^>]*>\s*cat\s*\(2\)/i', $html );
	}

	public function test_the_choices_in_the_address_are_shown(): void {
		$cat = $this->pet( 'cat', 'available' );
		wp_set_object_terms( $cat, 'good-with-dogs', 'vcps_pet_attribute' );
		$this->pet( 'dog', 'available' );
		$_GET['filter_animal']       = 'cat';
		$_GET['compat_goodWithDogs'] = '1';

		$html = do_blocks( self::BLOCK );

		$this->assertMatchesRegularExpression( '/value="cat"\s*selected=\'selected\'\s*>\s*cat\s*\(1\)/i', $html );
		$this->assertMatchesRegularExpression( '/name="compat_goodWithDogs"[^>]*checked=\'checked\'/', $html );
		$this->assertStringContainsString( 'class="pet-filters__reset"', $html );
	}

	/**
	 * When nothing matches the choice any more, it stays listed, at 0, so the
	 * visitor can see it and change it. The counts alone drop it, and with it
	 * the whole select.
	 */
	public function test_a_choice_nothing_matches_stays_listed(): void {
		$this->pet( 'cat', 'available' );
		$this->pet( 'rabbit', 'adopted' );
		$_GET['filter_animal'] = 'rabbit';

		$html = do_blocks( self::BLOCK );

		$this->assertMatchesRegularExpression( '/value="rabbit"\s*selected=\'selected\'\s*>\s*rabbit\s*\(0\)/i', $html );
	}

	/**
	 * Every `context.` the markup or the script reads is in the block's own
	 * context, open or closed as the block is set.
	 */
	public function test_the_script_has_the_context_it_reads(): void {
		$this->pet( 'cat', 'available' );

		foreach ( array( true, false ) as $collapsed ) {
			$html = do_blocks( '<!-- wp:petsync/pet-filters {"compatibilityCollapsed":' . ( $collapsed ? 'true' : 'false' ) . '} /-->' );

			$this->assertSame( 1, preg_match( '/<div[^>]*class="[^"]*\bpet-filters\b[^"]*"[^>]*data-wp-context="([^"]*)"/', $html, $match ), 'the wrapper has a context' );
			$context = json_decode( html_entity_decode( $match[1], ENT_QUOTES ), true );
			$this->assertSame( array( 'expanded' => ! $collapsed ), $context );

			preg_match_all( '/data-wp-[a-z-]+="!?context\.([A-Za-z]+)/', $html, $used );
			$this->assertNotEmpty( $used[1] );
			$this->assertSame( array(), array_values( array_diff( $used[1], array_keys( $context ) ) ) );

			$this->assertMatchesRegularExpression(
				'/class="pet-filters__compat-toggle"[^>]*aria-expanded="' . ( $collapsed ? 'false' : 'true' ) . '"/',
				$html
			);
		}

		$script = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/interactivity/filters.js' );
		preg_match_all( '/\bctx\.([A-Za-z_]+)/', $script, $read );
		$this->assertSame( array( 'expanded' ), array_values( array_unique( $read[1] ) ) );
		$this->assertStringNotContainsString( 'callbacks.init', do_blocks( self::BLOCK ), 'no init callback is left to throw' );
	}
}
