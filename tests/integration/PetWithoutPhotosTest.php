<?php
/**
 * A pet with no photos still gets its badges, its videos and usable action
 * buttons on its own page (#142).
 *
 * Pet Gallery draws the badges, and it returned before drawing anything when
 * there was no photo. So a pet with no photo showed none of Bonded Pair,
 * Special Needs or New on its own page, and no videos either. Pets entered by
 * hand are the ones most likely to have no photo yet. Pet Actions in overlay
 * mode floated its buttons over a photo that wasn't there, and on a phone
 * they covered the pet's details below.
 *
 * The compare bar and the slider drew an image with no source for a pet with
 * no photo, which browsers show as a broken image with the pet's name
 * squeezed inside (#257). They now show a paw, as the pet listing does.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block;

final class PetWithoutPhotosTest extends PetTestCase {

	/**
	 * A block rendered for a pet, as the single-pet template renders it.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	private function render( string $name, int $pet, array $attrs = array() ): string {
		return ( new WP_Block(
			array(
				'blockName'    => $name,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'postId' => $pet )
		) )->render();
	}

	/**
	 * A pet entered by hand this week, bonded and with special needs, and no
	 * photo.
	 */
	private function pepper(): int {
		$pet = $this->make_manual_pet( array( 'post_title' => 'Pepper' ) );
		update_post_meta( $pet, $this->prefix . 'bonded_names', 'Salt' );
		update_post_meta( $pet, $this->prefix . 'has_special_needs', 'yes' );
		wp_set_object_terms( $pet, 'available', 'vcps_pet_status' );

		return $pet;
	}

	private function give_photo( int $pet ): void {
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => 'pepper.jpg',
				'post_parent'    => $pet,
				'post_mime_type' => 'image/jpeg',
			)
		);
		set_post_thumbnail( $pet, $attachment );
		\Petsync\Core\Pet_Hydrator::flush_cache();
	}

	private function assert_badge( string $label, string $html ): void {
		$this->assertMatchesRegularExpression( '/class="pet-gallery__badge [^"]*">\s*' . preg_quote( $label, '/' ) . '\s*</', $html, "the $label badge" );
	}

	public function test_a_pet_without_photos_shows_its_badges(): void {
		$html = $this->render( 'petsync/pet-gallery', $this->pepper() );

		$this->assertStringContainsString( 'pet-gallery__badge--status-available', $html );
		$this->assert_badge( 'New', $html );
		$this->assert_badge( 'Bonded Pair', $html );
		$this->assert_badge( 'Special Needs', $html );

		$this->assertStringContainsString( 'pet-gallery--no-photos', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<dialog', $html, 'no lightbox with no photo to open it from' );
		$this->assertStringNotContainsString( 'No photos available', $html, 'the note about missing photos is for editors only' );
	}

	public function test_a_pet_without_photos_shows_its_videos(): void {
		$pet = $this->pepper();
		update_post_meta( $pet, $this->prefix . 'youtube_url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' );

		$no_badges = array(
			'showBadgeStatus'       => false,
			'showBadgeNew'          => false,
			'showBadgeBondedPair'   => false,
			'showBadgeSpecialNeeds' => false,
		);

		$this->assertStringContainsString( 'youtube-nocookie.com/embed/dQw4w9WgXcQ', $this->render( 'petsync/pet-gallery', $pet, $no_badges ) );
	}

	public function test_a_pet_without_photos_or_badges_still_renders_nothing(): void {
		$html = $this->render(
			'petsync/pet-gallery',
			$this->make_manual_pet(),
			array(
				'showBadgeStatus' => false,
				'showBadgeNew'    => false,
			)
		);

		$this->assertSame( '', trim( $html ) );
	}

	public function test_a_pet_with_a_photo_keeps_its_gallery(): void {
		$pet = $this->pepper();
		$this->give_photo( $pet );
		$html = $this->render( 'petsync/pet-gallery', $pet );

		$this->assertStringContainsString( 'pet-gallery__featured-image', $html );
		$this->assertStringNotContainsString( 'pet-gallery--no-photos', $html );
		$this->assert_badge( 'Bonded Pair', $html );
	}

	public function test_overlay_actions_sit_in_a_row_when_there_is_no_photo_to_float_over(): void {
		$pet     = $this->pepper();
		$overlay = array( 'displayMode' => 'overlay' );

		$html = $this->render( 'petsync/pet-actions', $pet, $overlay );
		$this->assertStringContainsString( 'pet-actions--inline', $html );
		$this->assertStringContainsString( 'pet-actions--display-icon-only', $html, 'icons only, as on the photo' );
		$this->assertStringNotContainsString( 'pet-actions--overlay', $html );

		$this->give_photo( $pet );
		$html = $this->render( 'petsync/pet-actions', $pet, $overlay );
		$this->assertStringContainsString( 'pet-actions--overlay', $html );
		$this->assertStringContainsString( 'pet-actions--display-icon-and-text', $html, 'overlay keeps the chosen labels; its CSS hides them' );
	}

	public function test_inline_actions_are_left_alone(): void {
		$html = $this->render( 'petsync/pet-actions', $this->pepper(), array( 'displayMode' => 'inline' ) );

		$this->assertStringContainsString( 'pet-actions--inline', $html );
		$this->assertStringContainsString( 'pet-actions--display-icon-and-text', $html );
	}

	/**
	 * A pet with a photo, beside Pepper, who has none.
	 */
	private function salt(): int {
		$pet = $this->make_manual_pet( array( 'post_title' => 'Salt' ) );
		wp_set_object_terms( $pet, 'available', 'vcps_pet_status' );
		$this->give_photo( $pet );
		return $pet;
	}

	/**
	 * Every image with no source is hidden, so none shows as broken.
	 *
	 * WordPress sets an empty `src` from a binding whose value is '', as the
	 * script does, on an image that is hidden at the same time.
	 */
	private function assert_no_image_shows_without_a_source( string $html ): void {
		preg_match_all( '/<img\\b[^>]*>/', $html, $images );
		foreach ( $images[0] as $image ) {
			if ( ! preg_match( '/\\ssrc="[^"]+"/', $image ) ) {
				$this->assertMatchesRegularExpression( '/\\shidden[\\s>]/', $image, "an image with no source is hidden: $image" );
			}
		}
	}

	/**
	 * A stylesheet or script inside the plugin.
	 */
	private function source( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		return (string) file_get_contents( PETSYNC_DIR . $path );
	}

	public function test_the_compare_bar_shows_a_paw_for_a_pet_without_photos(): void {
		$pets = array( $this->pepper(), $this->salt() );
		wp_set_current_user( 0 );
		$_COOKIE['pet_comparison'] = wp_slash( (string) wp_json_encode( $pets ) );
		$html                      = do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' );
		unset( $_COOKIE['pet_comparison'] );

		// Every slot has both; the script switches them as the comparison
		// changes, and the server works out the same on arrival (#261).
		$this->assertSame( 4, substr_count( $html, 'class="pet-compare-bar__pet-placeholder"' ), 'every slot has a paw' );
		$this->assertSame( 4, substr_count( $html, 'data-wp-bind--hidden="!state.slotShowsPlaceholder"' ) );
		$this->assertSame( 4, substr_count( $html, 'data-wp-bind--hidden="!state.slotShowsImage"' ), 'and its photo only when there is one' );
		$this->assertSame( 1, preg_match_all( '/<span\\b(?![^>]*\\shidden[\\s>=])[^>]*class="pet-compare-bar__pet-placeholder"/', $html ), "only Pepper's paw shows" );
		$this->assertSame( 1, preg_match_all( '/<img\\b(?![^>]*\\shidden[\\s>=])[^>]*class="pet-compare-bar__pet-image"/', $html ), "and only Salt's photo" );
		$this->assert_no_image_shows_without_a_source( $html );

		$script = $this->source( 'assets/js/interactivity/compare-bar.js' );
		$this->assertMatchesRegularExpression( "/get slotShowsImage\\(\\) \\{\\s*return state\\.slotHasPet && state\\.slotImage !== '';/", $script );
		$this->assertMatchesRegularExpression( "/get slotShowsPlaceholder\\(\\) \\{\\s*return state\\.slotHasPet && state\\.slotImage === '';/", $script );

		// Its display: flex would otherwise beat the hidden attribute.
		$this->assertMatchesRegularExpression( '/\\.pet-compare-bar__pet-placeholder\\[hidden\\]\\s*\\{\\s*display:\\s*none;/', $this->source( 'blocks/pet-compare-bar/style.css' ) );
	}

	public function test_slider_cards_show_a_paw_for_a_pet_without_photos(): void {
		$this->pepper();
		$this->salt();

		foreach ( array( 'carousel', 'grid' ) as $mode ) {
			$html = do_blocks( '<!-- wp:petsync/pet-slider {"displayMode":"' . $mode . '","orderBy":"name"} /-->' );

			$this->assertSame( 1, substr_count( $html, 'class="pet-slider__image-placeholder"' ), "$mode: Pepper's card has a paw" );
			$this->assertSame( 1, substr_count( $html, 'class="pet-slider__image"' ), "$mode: Salt's card keeps its photo" );
			$this->assertStringNotContainsString( 'src=""', $html, $mode );
		}
	}

	public function test_the_slider_hero_shows_a_paw_for_a_pet_without_photos(): void {
		$this->pepper();
		$this->salt();
		$html = do_blocks( '<!-- wp:petsync/pet-slider {"displayMode":"hero","orderBy":"name"} /-->' );

		$this->assertSame( 1, substr_count( $html, 'class="pet-slider__hero-thumb-placeholder"' ), "Pepper's thumbnail is a paw" );
		$this->assertMatchesRegularExpression( '/<img\\s+src="[^"]+pepper\\.jpg"\\s+alt="Salt"/', $html, "Salt's thumbnail keeps its photo" );
		$this->assert_no_image_shows_without_a_source( $html );

		// The pet shown changes as the visitor moves, so the script switches
		// the large photo and its paw. Pepper comes first, so the server
		// sends the paw showing (#261).
		$this->assertMatchesRegularExpression( '/<div\\b(?![^>]*\\shidden[\\s>=])[^>]*class="pet-slider__hero-placeholder"/', $html );
		$this->assertMatchesRegularExpression( '/class="pet-slider__hero-image"[^>]*data-wp-bind--hidden="state\\.currentPetHasNoImage"/', $html );
		$this->assertMatchesRegularExpression( '/class="pet-slider__hero-placeholder"[^>]*data-wp-bind--hidden="!state\\.currentPetHasNoImage"/', $html );
		$this->assertMatchesRegularExpression( "/get currentPetHasNoImage\\(\\) \\{\\s*return state\\.currentPetImage === '';/", $this->source( 'assets/js/interactivity/slider.js' ) );
		$this->assertMatchesRegularExpression( '/\\.pet-slider__hero-placeholder\\[hidden\\]\\s*\\{\\s*display:\\s*none;/', $this->source( 'blocks/pet-slider/style.css' ) );
	}
}
