<?php
/**
 * Status badges take their color from the status's slug, not its name (#267).
 *
 * Pet Gallery and Pet Card built the color class from the status's name, so
 * "Adoption Pending" printed `…--adoption-pending` and "On Hold" printed
 * `…--on-hold`. The stylesheets color `available`, `pending` and `adopted`,
 * so two of the four default statuses got no color: a gray gallery badge
 * below 4.5:1, and a Pet Card label with no background over the photo.
 * Renaming a status lost its color the same way.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Pet_Hydrator;
use WP_Block;

final class StatusBadgeClassTest extends PetTestCase {

	private const TAXONOMY = 'vcps_pet_status';

	/**
	 * The default statuses, as config/taxonomies.json declares them.
	 *
	 * @return array<string, string> Slug => name.
	 */
	private static function default_statuses(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a config file inside this plugin.
		$config = json_decode( (string) file_get_contents( PETSYNC_DIR . 'config/taxonomies.json' ), true );
		$terms  = $config['taxonomies'][ self::TAXONOMY ]['default_terms'] ?? array();

		return array_column( $terms, 'name', 'slug' );
	}

	/**
	 * A pet with this status, the term named as a shelter would see it.
	 */
	private function pet_with_status( string $slug, string $name ): int {
		$term = term_exists( $slug, self::TAXONOMY );
		if ( $term ) {
			wp_update_term( (int) $term['term_id'], self::TAXONOMY, array( 'name' => $name ) );
		} else {
			wp_insert_term( $name, self::TAXONOMY, array( 'slug' => $slug ) );
		}

		$pet = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		wp_set_object_terms( $pet, $slug, self::TAXONOMY );
		Pet_Hydrator::flush_cache();

		return $pet;
	}

	private function render( string $name, int $pet ): string {
		$GLOBALS['post'] = get_post( $pet ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the block reads the current pet.

		return ( new WP_Block(
			array(
				'blockName'    => $name,
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array(
				'postId'   => $pet,
				'postType' => 'vcps_pet',
			)
		) )->render();
	}

	/**
	 * The class attribute of the element carrying this class.
	 */
	private static function classes_of( string $class_name, string $html ): string {
		preg_match( '/class="([^"]*\b' . preg_quote( $class_name, '/' ) . '\b[^"]*)"/', $html, $match );

		return $match[1] ?? '';
	}

	public function test_the_defaults_are_the_four_statuses_this_test_expects(): void {
		$this->assertSame(
			array(
				'available' => 'Available',
				'pending'   => 'Adoption Pending',
				'adopted'   => 'Adopted',
				'hold'      => 'On Hold',
			),
			self::default_statuses()
		);
	}

	public function test_each_default_status_prints_its_slug(): void {
		foreach ( self::default_statuses() as $slug => $name ) {
			$pet = $this->pet_with_status( $slug, $name );

			$gallery = self::classes_of( 'pet-gallery__badge--status', $this->render( 'petsync/pet-gallery', $pet ) );
			$this->assertContains( "pet-gallery__badge--status-$slug", explode( ' ', $gallery ), "the gallery's $name badge" );

			$card = self::classes_of( 'pet-card__status', $this->render( 'petsync/pet-card', $pet ) );
			$this->assertContains( "pet-card__status--$slug", explode( ' ', $card ), "Pet Card's $name label" );
		}
	}

	public function test_a_renamed_status_keeps_its_color(): void {
		$pet = $this->pet_with_status( 'available', 'Adoptable' );

		$gallery = $this->render( 'petsync/pet-gallery', $pet );
		$this->assertStringContainsString( '>Adoptable<', preg_replace( '/\s+/', '', $gallery ), 'the badge shows the new name' );
		$this->assertContains( 'pet-gallery__badge--status-available', explode( ' ', self::classes_of( 'pet-gallery__badge--status', $gallery ) ) );

		$card = $this->render( 'petsync/pet-card', $pet );
		$this->assertContains( 'pet-card__status--available', explode( ' ', self::classes_of( 'pet-card__status', $card ) ) );
	}

	public function test_a_status_added_by_the_shelter_gets_the_default_color(): void {
		$pet = $this->pet_with_status( 'foster', 'In Foster Care' );

		$gallery = explode( ' ', self::classes_of( 'pet-gallery__badge--status', $this->render( 'petsync/pet-gallery', $pet ) ) );
		$this->assertContains( 'pet-gallery__badge--status', $gallery, 'the default status color applies' );
		$this->assertContains( 'pet-gallery__badge--status-foster', $gallery );
		$this->assertNotContains( 'pet-gallery__badge--status-in-foster-care', $gallery, 'not from the name' );

		$card = explode( ' ', self::classes_of( 'pet-card__status', $this->render( 'petsync/pet-card', $pet ) ) );
		$this->assertContains( 'pet-card__status', $card );
		$this->assertContains( 'pet-card__status--foster', $card );
	}
}
