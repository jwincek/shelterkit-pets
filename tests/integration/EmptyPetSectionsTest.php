<?php
/**
 * A pet's page leaves out a section with nothing under its heading (#258).
 *
 * The About, Health and Story sections are groups of a heading and a block
 * that prints the pet's details. The heading is a block of its own, so it
 * printed even when the block beside it printed nothing: a pet with no health
 * details showed "Health" over empty space, and one with no description
 * showed "Meet Biscuit". Pets entered by hand or imported from a spreadsheet
 * are the likeliest to have neither.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Templates;
use WP_Block;

final class EmptyPetSectionsTest extends PetTestCase {

	/**
	 * Pet Details rendered for a pet, from the plugin's pet page template or
	 * from the given markup.
	 */
	private function render_details( int $pet, string $markup = '' ): string {
		$blocks  = parse_blocks( '' !== $markup ? $markup : Petsync_Templates::markup( 'templates', 'single-vcps_pet' ) );
		$details = $this->find( $blocks, 'petsync/pet-details' );
		$this->assertNotNull( $details, 'the markup has a Pet Details block' );

		return ( new WP_Block(
			$details,
			array(
				'postId'   => $pet,
				'postType' => 'vcps_pet',
			)
		) )->render();
	}

	/**
	 * The first block of the given name, searched depth first.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<string, mixed>|null
	 */
	private function find( array $blocks, string $name ): ?array {
		foreach ( $blocks as $block ) {
			if ( $name === $block['blockName'] ) {
				return $block;
			}
			$inner = $this->find( $block['innerBlocks'], $name );
			if ( null !== $inner ) {
				return $inner;
			}
		}
		return null;
	}

	/**
	 * A pet with a weight for About, a health detail and a description.
	 */
	private function biscuit_with_details(): int {
		$pet = $this->make_manual_pet(
			array(
				'post_title'   => 'Biscuit',
				'post_content' => 'Biscuit loves long walks and naps in the sun.',
			)
		);
		update_post_meta( $pet, $this->prefix . 'weight', '41 lbs' );
		update_post_meta( $pet, $this->prefix . 'spayed_neutered', 'yes' );
		\Petsync\Core\Pet_Hydrator::flush_cache();
		return $pet;
	}

	public function test_a_pet_with_no_details_shows_no_empty_sections(): void {
		$pet  = $this->make_manual_pet(
			array(
				'post_title'   => 'Biscuit',
				'post_content' => '',
			)
		);
		$html = $this->render_details( $pet );

		$this->assertStringNotContainsString( 'pet-details__about', $html );
		$this->assertStringNotContainsString( '>About</h2>', $html );
		$this->assertStringNotContainsString( 'pet-details__health-section', $html );
		$this->assertStringNotContainsString( '>Health</h2>', $html );
		$this->assertStringNotContainsString( 'pet-details__story', $html );
		$this->assertStringNotContainsString( '>Meet Biscuit</h2>', $html );
		$this->assertStringContainsString( 'pet-details__name', $html, 'the rest of the page stays' );
	}

	public function test_a_pet_with_details_keeps_its_sections(): void {
		$html = $this->render_details( $this->biscuit_with_details() );

		$this->assertStringContainsString( '>About</h2>', $html );
		$this->assertStringContainsString( '41 lbs', $html );
		$this->assertStringContainsString( '>Health</h2>', $html );
		$this->assertStringContainsString( 'pet-health__item', $html );
		$this->assertStringContainsString( '>Meet Biscuit</h2>', $html );
		$this->assertStringContainsString( 'loves long walks', $html );
	}

	public function test_each_section_is_left_out_on_its_own(): void {
		$pet  = $this->make_manual_pet(
			array(
				'post_title'   => 'Biscuit',
				'post_content' => 'Biscuit loves long walks.',
			)
		);
		$html = $this->render_details( $pet );

		$this->assertStringContainsString( '>Meet Biscuit</h2>', $html, 'Story has the description' );
		$this->assertStringNotContainsString( '>About</h2>', $html );
		$this->assertStringNotContainsString( '>Health</h2>', $html );
	}

	public function test_a_section_with_something_added_to_it_stays(): void {
		$pet     = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		$section = static fn( string $inner ): string => '<!-- wp:petsync/pet-details -->'
			. '<!-- wp:group {"className":"pet-details__section pet-details__health-section"} -->'
			. '<div class="wp-block-group pet-details__section pet-details__health-section">'
			. '<!-- wp:heading --><h2 class="wp-block-heading">Health</h2><!-- /wp:heading -->'
			. $inner
			. '<!-- wp:petsync/pet-health /-->'
			. '</div><!-- /wp:group --><!-- /wp:petsync/pet-details -->';

		$text = $this->render_details( $pet, $section( '<!-- wp:paragraph --><p>Ask us for the vet records.</p><!-- /wp:paragraph -->' ) );
		$this->assertStringContainsString( '>Health</h2>', $text, 'a paragraph someone wrote' );
		$this->assertStringContainsString( 'vet records', $text );

		$image = $this->render_details( $pet, $section( '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.org/vet.jpg" alt=""/></figure><!-- /wp:image -->' ) );
		$this->assertStringContainsString( '>Health</h2>', $image, 'an image without text' );

		$blank = $this->render_details( $pet, $section( '<!-- wp:paragraph --><p>&nbsp;</p><!-- /wp:paragraph -->' ) );
		$this->assertStringNotContainsString( '>Health</h2>', $blank, 'a paragraph of only a space is still empty' );
	}

	public function test_other_groups_are_left_alone(): void {
		$html = do_blocks( '<!-- wp:group {"className":"pet-details__section"} --><div class="wp-block-group pet-details__section"><!-- wp:heading --><h2 class="wp-block-heading">Coming soon</h2><!-- /wp:heading --></div><!-- /wp:group -->' );

		$this->assertStringContainsString( 'Coming soon', $html, 'only About, Health and Story are left out' );
	}
}
