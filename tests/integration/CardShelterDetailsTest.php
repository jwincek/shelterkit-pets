<?php
/**
 * The kennel card's contact line is data, not text in a design.
 *
 * It used to be literal prose in parts/kennel-card.html — "Add your shelter's
 * phone, email and address here" — which meant the instruction printed on every
 * card until someone edited the design. On the live site nobody did, and four
 * real cards went out telling the reader to enter an address.
 *
 * The org name above it never had that problem, because it came from
 * wp:site-title. The difference was never the wording; it was that one was
 * bound and the other was typed.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class CardShelterDetailsTest extends PetTestCase {

	public function tear_down(): void {
		delete_option( \ShelterKit_Profile::OPTION );
		parent::tear_down();
	}

	private function binding( string $key ): ?string {
		return ( new \Petsync_Blocks() )->get_shelter_binding_value( array( 'key' => $key ) );
	}

	/**
	 * The shipped card's contact line, rendered as WordPress renders the card.
	 */
	private function render_contact_line( string $source = 'shelterkit/profile', string $key = 'address_phone' ): string {
		return trim(
			do_blocks(
				'<!-- wp:paragraph {"className":"kennel-card__contact","metadata":{"bindings":{"content":{"source":"' . $source . '","args":{"key":"' . $key . '"}}}}} -->'
				. '<p class="kennel-card__contact"></p><!-- /wp:paragraph -->'
			)
		);
	}

	/**
	 * The regression this whole change exists for.
	 */
	public function test_the_shipped_card_carries_no_placeholder_prose(): void {
		$card = \Petsync_Templates::markup( 'parts', 'kennel-card' );

		$this->assertStringNotContainsString( 'Add your shelter', $card, 'the card must not instruct the public' );
		$this->assertStringContainsString(
			'"bindings":{"content":{"source":"shelterkit/profile","args":{"key":"address_phone"}}}',
			$card,
			"the contact line must be bound, not typed, to Shelter Details' own source"
		);
		$this->assertStringNotContainsString( 'petsync/shelter', $card, 'the older source is only for designs that still name it' );
	}

	/**
	 * The profile's source leaves the block out when its field is blank, so an
	 * unfilled profile prints no empty paragraph on the card.
	 */
	public function test_the_shipped_line_is_left_out_until_there_is_an_address_or_phone(): void {
		$this->assertSame( '', $this->render_contact_line() );

		\ShelterKit_Profile::save( array( 'email' => 'adopt@example.org' ) );
		$this->assertSame( '', $this->render_contact_line(), 'the email is not part of the line' );

		\ShelterKit_Profile::save( array( 'phone' => '202-555-0142' ) );
		$this->assertMatchesRegularExpression( '#^<p class="kennel-card__contact[^"]*">202-555-0142</p>$#', $this->render_contact_line() );
	}

	/**
	 * Edited designs keep the older source. It prints what the shipped card
	 * prints, through the profile, but a blank field leaves an empty block.
	 */
	public function test_a_design_that_still_names_the_older_source_prints_the_same_line(): void {
		\ShelterKit_Profile::save(
			array(
				'street_address' => '120 Mill Street',
				'locality'       => 'Riverbend',
				'region'         => 'PA',
				'postal_code'    => '16000',
				'phone'          => '202-555-0142',
			)
		);

		$this->assertSame( $this->render_contact_line(), $this->render_contact_line( 'petsync/shelter', 'contact' ) );
		$this->assertStringContainsString( '120 Mill Street, Riverbend, PA 16000 · 202-555-0142', $this->render_contact_line( 'petsync/shelter', 'contact' ) );
	}

	public function test_the_older_source_says_it_is_the_older_one(): void {
		$source = get_block_bindings_source( 'petsync/shelter' );

		$this->assertNotNull( $source, 'saved content names it, so it stays registered' );
		$this->assertNotSame( get_block_bindings_source( 'shelterkit/profile' )->label, $source->label, 'two sources with one name could not be told apart in the editor' );
	}

	/**
	 * A link bound to the older source behaves as the profile's does.
	 */
	public function test_a_link_bound_to_the_older_source_calls_the_phone(): void {
		\ShelterKit_Profile::save( array( 'phone' => '202-555-0142' ) );

		$html = do_blocks( '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"petsync/shelter","args":{"key":"phone"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Call us</a></div><!-- /wp:button --></div><!-- /wp:buttons -->' );

		$this->assertStringContainsString( 'href="tel:2025550142"', $html );
	}

	/**
	 * A shelter that has filled nothing in gets a clean card, not a prompt aimed
	 * at someone who will never see it.
	 */
	public function test_an_unfilled_profile_prints_nothing(): void {
		delete_option( \ShelterKit_Profile::OPTION );

		$this->assertSame( '', $this->binding( 'contact' ) );
		$this->assertSame( '', $this->binding( 'address' ) );
	}

	public function test_a_filled_profile_composes_one_line(): void {
		\ShelterKit_Profile::save(
			array(
				'street_address' => '120 Mill Street',
				'locality'       => 'Riverbend',
				'region'         => 'PA',
				'postal_code'    => '16000',
				'phone'          => '202-555-0142',
			)
		);

		$this->assertSame(
			'120 Mill Street, Riverbend, PA 16000 · 202-555-0142',
			$this->binding( 'contact' )
		);
	}

	/**
	 * A phone but no address must not print a leading separator.
	 */
	public function test_a_partial_profile_does_not_print_a_stray_separator(): void {
		\ShelterKit_Profile::save( array( 'phone' => '202-555-0142' ) );

		$this->assertSame( '202-555-0142', $this->binding( 'contact' ) );
	}

	/**
	 * The name falls back to the site title, so it is never blank — which is
	 * why has_contact_details() must not count it, or an empty profile would
	 * still render a contact line.
	 */
	public function test_the_name_alone_does_not_produce_a_contact_line(): void {
		\ShelterKit_Profile::save( array( 'name' => 'Riverbend Animal Shelter' ) );

		$this->assertSame( 'Riverbend Animal Shelter', $this->binding( 'name' ) );
		$this->assertSame( '', $this->binding( 'contact' ) );
	}

	/**
	 * A key Shelter Details doesn't know keeps the block's saved text, as
	 * WordPress does for any binding it can't resolve, and raises no notice.
	 */
	public function test_an_unknown_key_keeps_the_saved_text(): void {
		$this->assertNull( $this->binding( 'no_such_field' ) );
		$this->assertNull( ( new \Petsync_Blocks() )->get_shelter_binding_value( array() ) );
		$this->assertMatchesRegularExpression( '#^<p[^>]*>Saved text</p>$#', trim( do_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"petsync/shelter","args":{"key":"no_such_field"}}}}} --><p>Saved text</p><!-- /wp:paragraph -->' ) ) );
	}

	/**
	 * The prompt moved to where the person who can act on it is standing.
	 */
	public function test_the_admin_screen_prompts_when_details_are_missing(): void {
		$src = (string) file_get_contents( PETSYNC_DIR . 'includes/class-petsync-kennel-cards.php' );

		$this->assertStringContainsString( 'render_shelter_details_notice', $src );
		$this->assertStringContainsString( 'has_contact_details', $src, 'the prompt must be conditional, not permanent' );
	}
}
