<?php
/**
 * Pets' blocks arrive filled in, before their scripts run (#261, #264).
 *
 * Both print a pet's photo, name and links, and bind each to a getter in
 * their script. WordPress processes those bindings on the server, and a
 * getter that exists only in the script resolved to null there: WordPress
 * removed each bound attribute and emptied each bound text. So the slider's
 * hero arrived with no photo, name or details, "Meet Me" buttons that went
 * nowhere and a counter reading " / 2", until the script ran. Visitors
 * without JavaScript, and link previews, never saw them. Derived_State gives
 * the server the same getters.
 *
 * Pet Actions' buttons lost their text and pressed state the same way, and
 * on a block theme every block lost the global store's state too, because
 * it was registered only after the template had rendered (#264). Each test
 * here renders as a block theme does: before wp_enqueue_scripts.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Blocks\Derived_State;

final class DerivedStateTest extends PetTestCase {

	/** @var mixed */
	private $saved_interactivity;
	/** @var int|null */
	private $saved_enqueue_count;

	public function set_up(): void {
		parent::set_up();
		// A fresh WP_Interactivity_API, and no wp_enqueue_scripts yet: the
		// order a block theme renders in.
		$this->saved_interactivity   = $GLOBALS['wp_interactivity'] ?? null;
		$GLOBALS['wp_interactivity'] = null;
		$this->saved_enqueue_count   = $GLOBALS['wp_actions']['wp_enqueue_scripts'] ?? null;
		unset( $GLOBALS['wp_actions']['wp_enqueue_scripts'] );
	}

	public function tear_down(): void {
		unset( $_COOKIE['pet_comparison'], $_COOKIE['pet_favorites'], $_GET['compare'] );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		if ( null !== $this->saved_enqueue_count ) {
			$GLOBALS['wp_actions']['wp_enqueue_scripts'] = $this->saved_enqueue_count; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		}
		parent::tear_down();
	}

	/**
	 * Render block markup on a pet's page, as a fresh request would.
	 */
	private function render( string $markup, int $pet ): string {
		$GLOBALS['wp_interactivity'] = null;
		$GLOBALS['post']             = get_post( $pet ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the pet page being rendered.
		return render_block( parse_blocks( $markup )[0] );
	}

	/**
	 * Pet Actions inside Pet Details, as the pet page template places it.
	 */
	private function pet_page( int $pet ): string {
		return $this->render( '<!-- wp:petsync/pet-details --><!-- wp:petsync/pet-actions /--><!-- /wp:petsync/pet-details -->', $pet );
	}

	/**
	 * An available pet, with a photo unless told otherwise.
	 */
	private function pet( string $name, bool $photo = true ): int {
		$pet = $this->make_manual_pet( array( 'post_title' => $name ) );
		wp_set_object_terms( $pet, 'available', 'vcps_pet_status' );
		if ( $photo ) {
			$attachment = self::factory()->attachment->create_object(
				array(
					'file'           => strtolower( $name ) . '.jpg',
					'post_parent'    => $pet,
					'post_mime_type' => 'image/jpeg',
				)
			);
			set_post_thumbnail( $pet, $attachment );
		}
		\Petsync\Core\Pet_Hydrator::flush_cache();
		return $pet;
	}

	/**
	 * A visitor's saved list, in the cookie the server reads.
	 *
	 * @param int[] $ids Pet IDs.
	 */
	private function save( string $which, array $ids ): void {
		wp_set_current_user( 0 );
		$_COOKIE[ 'pet_' . $which ] = wp_slash( (string) wp_json_encode( $ids ) );
	}

	/**
	 * The opening tag of the first element with this class.
	 */
	private function tag( string $class_name, string $html ): string {
		$this->assertSame( 1, preg_match( '/<[a-z0-9]+\b[^>]*class="(?:[^"]*\s)?' . preg_quote( $class_name, '/' ) . '(?=[\s"])[^"]*"[^>]*>/', $html, $tag ), "a .$class_name" );
		return $tag[0];
	}

	/**
	 * Whether a tag's class attribute has this class.
	 */
	private function has_class( string $tag, string $class_name ): bool {
		return 1 === preg_match( '/\sclass="([^"]*)"/', $tag, $classes )
			&& in_array( $class_name, preg_split( '/\s+/', trim( $classes[1] ) ), true );
	}

	/**
	 * Whether a tag carries the hidden attribute, not aria-hidden or the
	 * binding's name.
	 */
	private function is_hidden( string $tag ): bool {
		return 1 === preg_match( '/\shidden[\s>=]/', $tag );
	}

	public function test_the_hero_arrives_with_the_first_pets_photo_name_and_links(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$this->pet( 'Pumpkin', false );
		wp_set_object_terms( $biscuit, 'Beagle', 'vcps_pet_breed' );
		wp_set_object_terms( $biscuit, 'Adult', 'vcps_pet_age' );
		\Petsync\Core\Pet_Hydrator::flush_cache();
		$url = (string) get_permalink( $biscuit );

		$html = do_blocks( '<!-- wp:petsync/pet-slider {"displayMode":"hero","orderBy":"name"} /-->' );

		$image = $this->tag( 'pet-slider__hero-image', $html );
		$this->assertMatchesRegularExpression( '/\ssrc="[^"]+biscuit\.jpg"/', $image, 'the photo' );
		$this->assertStringContainsString( 'alt="Biscuit"', $image );
		$this->assertFalse( $this->is_hidden( $image ) );
		$this->assertTrue( $this->is_hidden( $this->tag( 'pet-slider__hero-placeholder', $html ) ), 'no paw' );

		$linked_name = '/<a\s+href="' . preg_quote( esc_url( $url ), '/' ) . '"[^>]*>\s*Biscuit\s*<\/a>/';
		$this->assertSame( 2, preg_match_all( $linked_name, $html ), 'the name, linked, in both layouts' );
		$this->assertSame( 2, preg_match_all( '/<a\s+href="' . preg_quote( esc_url( $url ), '/' ) . '"[^>]*class="pet-slider__hero(-overlay)?-btn"/', $html ), 'both Meet Me buttons link to the pet' );
		$this->assertSame( 2, substr_count( $html, '>Beagle · Adult</p>' ), 'the details, in both layouts' );
		$this->assertMatchesRegularExpression( '/<span data-wp-text="state\.currentNumber">1<\/span> \/ 2/', $html, 'the counter' );
		preg_match_all( '/<button\b[^>]*class="pet-slider__hero-thumb\b[^>]*>/', $html, $thumbs );
		$this->assertCount( 2, $thumbs[0] );
		$this->assertTrue( $this->has_class( $thumbs[0][0], 'is-active' ), 'the first thumbnail is marked' );
		$this->assertFalse( $this->has_class( $thumbs[0][1], 'is-active' ) );
	}

	public function test_the_hero_arrives_with_a_paw_for_a_first_pet_without_photos(): void {
		$this->pet( 'Biscuit', false );
		$this->pet( 'Pumpkin' );

		$html = do_blocks( '<!-- wp:petsync/pet-slider {"displayMode":"hero","orderBy":"name"} /-->' );

		$this->assertTrue( $this->is_hidden( $this->tag( 'pet-slider__hero-image', $html ) ), 'no photo to show' );
		$this->assertFalse( $this->is_hidden( $this->tag( 'pet-slider__hero-placeholder', $html ) ), 'the paw shows' );
	}

	public function test_the_hero_arrives_with_the_visitors_lists(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$this->pet( 'Pumpkin' );
		$this->save( 'favorites', array( $biscuit ) );

		$html = do_blocks( '<!-- wp:petsync/pet-slider {"displayMode":"hero","orderBy":"name"} /-->' );

		$this->assertTrue( $this->has_class( $this->tag( 'pet-slider__hero-action--favorite', $html ), 'is-active' ), 'Biscuit is a favorite' );
		$this->assertFalse( $this->has_class( $this->tag( 'pet-slider__hero-action--compare', $html ), 'is-active' ), 'but not compared' );
	}

	public function test_slider_cards_arrive_with_the_visitors_lists(): void {
		$pets = array();
		foreach ( array( 'Biscuit', 'Clover', 'Domino', 'Juniper', 'Pumpkin' ) as $name ) {
			$pets[ $name ] = $this->pet( $name );
		}
		$this->save( 'favorites', array( $pets['Clover'] ) );
		$this->save( 'comparison', array( $pets['Biscuit'], $pets['Clover'], $pets['Domino'], $pets['Juniper'] ) );

		$html = do_blocks( '<!-- wp:petsync/pet-slider {"orderBy":"name","count":5} /-->' );

		preg_match_all( '/<article\b[^>]*class="pet-slider__slide[^"]*"[^>]*>.*?<\/article>/s', $html, $slides );
		$this->assertCount( 5, $slides[0] );
		list( $biscuit, $clover, , , $pumpkin ) = $slides[0];

		$this->assertTrue( $this->has_class( $this->tag( 'pet-slider__slide', $biscuit ), 'is-active' ), 'the first slide is current' );
		$this->assertFalse( $this->has_class( $this->tag( 'pet-slider__slide', $clover ), 'is-active' ) );

		$this->assertStringContainsString( 'aria-pressed="true"', $this->tag( 'pet-slider__action--favorite', $clover ), 'Clover is a favorite' );
		$this->assertStringContainsString( 'aria-pressed="false"', $this->tag( 'pet-slider__action--favorite', $biscuit ) );
		$this->assertStringContainsString( 'aria-pressed="true"', $this->tag( 'pet-slider__action--compare', $biscuit ), 'Biscuit is compared' );
		$this->assertStringContainsString( 'aria-pressed="false"', $this->tag( 'pet-slider__action--compare', $pumpkin ) );

		$this->assertMatchesRegularExpression( '/\sdisabled[\s>]/', $this->tag( 'pet-slider__action--compare', $pumpkin ), 'the comparison is full' );
		$this->assertDoesNotMatchRegularExpression( '/\sdisabled[\s>]/', $this->tag( 'pet-slider__action--compare', $biscuit ), 'a compared pet can still be taken out' );
	}

	public function test_the_compare_bar_arrives_with_its_pets(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$pumpkin = $this->pet( 'Pumpkin', false );
		$this->save( 'comparison', array( $biscuit, $pumpkin ) );

		$html = do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' );

		preg_match_all( '/<div\s+class="pet-compare-bar__slot[^"]*".*?(?=<div\s+class="pet-compare-bar__slot|<div class="pet-compare-bar__actions")/s', $html, $slots );
		$this->assertCount( 4, $slots[0] );
		list( $first, $second, $third ) = $slots[0];

		$this->assertStringContainsString( 'pet-compare-bar__pet--filled', $first );
		$this->assertMatchesRegularExpression( '/<img\s+src="[^"]+biscuit\.jpg"\s+alt="Biscuit"/', $first, "Biscuit's photo" );
		$this->assertMatchesRegularExpression( '/class="pet-compare-bar__pet-name"[^>]*>Biscuit</', $first, 'and name' );
		$this->assertStringContainsString( 'aria-label="Remove Biscuit from comparison"', $first );

		$this->assertStringContainsString( 'pet-compare-bar__pet--filled', $second );
		$this->assertFalse( $this->is_hidden( $this->tag( 'pet-compare-bar__pet-placeholder', $second ) ), "Pumpkin's paw" );
		$this->assertMatchesRegularExpression( '/class="pet-compare-bar__pet-name"[^>]*>Pumpkin</', $second );

		$this->assertStringContainsString( 'pet-compare-bar__pet--empty', $third );
		$this->assertTrue( $this->is_hidden( $this->tag( 'pet-compare-bar__pet-name', $third ) ) );

		$this->assertSame( 2, preg_match_all( '/data-wp-text="petsync::state\.comparisonCount"\s*>2</', $html ), 'the counts' );
		$this->assertDoesNotMatchRegularExpression( '/\sdisabled[\s>]/', $this->tag( 'pet-compare-bar__btn--primary', $html ), 'two pets can be compared' );
	}

	public function test_the_compare_bar_arrives_saying_a_pet_was_adopted(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$pumpkin = $this->pet( 'Pumpkin' );
		wp_set_object_terms( $biscuit, 'adopted', 'vcps_pet_status' );
		$adopted = get_term_by( 'slug', 'adopted', 'vcps_pet_status' );
		$this->assertInstanceOf( \WP_Term::class, $adopted );
		$this->save( 'comparison', array( $biscuit, $pumpkin ) );

		$html = do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' );

		preg_match_all( '/<span\b[^>]*class="pet-compare-bar__pet-status"[^>]*>([^<]*)<\/span>/', $html, $statuses );
		$this->assertCount( 4, $statuses[0] );
		$this->assertFalse( $this->is_hidden( $statuses[0][0] ), "Biscuit's status shows" );
		$this->assertSame( $adopted->name, $statuses[1][0] );
		$this->assertTrue( $this->is_hidden( $statuses[0][1] ), 'Pumpkin is still available' );
	}

	public function test_the_compare_bar_with_one_pet_cannot_compare_yet(): void {
		$this->save( 'comparison', array( $this->pet( 'Biscuit' ) ) );

		$html = do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' );

		$this->assertMatchesRegularExpression( '/\sdisabled[\s>]/', $this->tag( 'pet-compare-bar__btn--primary', $html ) );
	}

	public function test_pet_actions_arrive_with_their_text_and_pressed_state(): void {
		$pet = $this->pet( 'Biscuit' );
		$this->save( 'favorites', array( $pet ) );
		$this->save( 'comparison', array( $pet ) );
		$html = $this->pet_page( $pet );

		$favorite = $this->tag( 'pet-actions__button--favorite', $html );
		$this->assertStringContainsString( 'aria-pressed="true"', $favorite );
		$this->assertStringContainsString( 'aria-label="Unfavorite Biscuit"', $favorite );
		$this->assertTrue( $this->has_class( $favorite, 'is-active' ) );

		$compare = $this->tag( 'pet-actions__button--compare', $html );
		$this->assertStringContainsString( 'aria-pressed="true"', $compare, 'the template printed false for a compared pet' );
		$this->assertStringContainsString( 'aria-label="Remove Biscuit from comparison"', $compare );
		$this->assertTrue( $this->has_class( $compare, 'is-active' ) );
		$this->assertDoesNotMatchRegularExpression( '/\sdisabled[\s>=]/', $compare );

		$this->assertMatchesRegularExpression( '/data-wp-text="state\.favoriteButtonText"[^>]*>\s*Unfavorite\s*</', $html );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.compareButtonText"[^>]*>\s*Comparing\s*</', $html );
		$this->assertStringContainsString( 'aria-expanded="false"', $this->tag( 'pet-actions__button--share', $html ) );
		$this->assertTrue( $this->is_hidden( $this->tag( 'pet-actions__share-dropdown', $html ) ), 'the share menu starts closed' );
		$this->assertTrue( $this->is_hidden( $this->tag( 'pet-actions__share-item--native', $html ) ), 'the script decides on native sharing' );
		$this->assertFalse( $this->has_class( $this->tag( 'pet-actions__share-item--copy', $html ), 'is-copied' ) );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.copyButtonText"[^>]*>\s*Copy link\s*</', $html );
	}

	/**
	 * The store's labels and Compare follow the script where the context has
	 * no pet name, or no pet at all.
	 */
	public function test_the_store_getters_follow_the_script_without_a_name_or_a_pet(): void {
		$markup = static fn( string $context ): string => '<div data-wp-interactive="petsync"' . $context . '>'
			. '<button class="fav" data-wp-bind--aria-label="state.favoriteLabel"></button>'
			. '<button class="cmp" data-wp-bind--aria-label="state.compareLabel" data-wp-bind--disabled="state.isCompareDisabled"></button></div>';

		// A name from the pets cache, as the script looks it up.
		wp_interactivity_state( 'petsync', Derived_State::store( array( 7 ), array() ) + array( 'pets' => array( 7 => array( 'name' => 'Salt' ) ) ) );
		$html = wp_interactivity_process_directives( $markup( " data-wp-context='{\"petId\":7}'" ) );
		$this->assertStringContainsString( 'aria-label="Unfavorite Salt"', $this->tag( 'fav', $html ) );
		$this->assertStringContainsString( 'aria-label="Add Salt to comparison"', $this->tag( 'cmp', $html ) );
		$this->assertDoesNotMatchRegularExpression( '/\sdisabled[\s>=]/', $this->tag( 'cmp', $html ) );

		// No name anywhere: the plain labels.
		$GLOBALS['wp_interactivity'] = null;
		wp_interactivity_state( 'petsync', Derived_State::store( array(), array( 8 ) ) );
		$html = wp_interactivity_process_directives( $markup( " data-wp-context='{\"petId\":8}'" ) );
		$this->assertStringContainsString( 'aria-label="Favorite"', $this->tag( 'fav', $html ) );
		$this->assertStringContainsString( 'aria-label="Remove from comparison"', $this->tag( 'cmp', $html ) );

		// No pet: Compare is disabled, as the script has it.
		$html = wp_interactivity_process_directives( $markup( '' ) );
		$this->assertMatchesRegularExpression( '/\sdisabled[\s>=]/', $this->tag( 'cmp', $html ) );
	}

	public function test_the_gallery_lightbox_arrives_on_its_first_photo(): void {
		$pet    = $this->pet( 'Biscuit' );
		$photos = array();
		foreach ( array( 'one', 'two', 'three' ) as $name ) {
			$photos[] = self::factory()->attachment->create_object(
				array(
					'file'           => "$name.jpg",
					'post_parent'    => $pet,
					'post_mime_type' => 'image/jpeg',
				)
			);
		}
		update_post_meta( $pet, $this->prefix . 'gallery_ids', $photos );
		\Petsync\Core\Pet_Hydrator::flush_cache();
		$html = $this->render( '<!-- wp:petsync/pet-gallery /-->', $pet );

		$this->assertMatchesRegularExpression( '#src="[^"]*/one\.jpg"#', $this->tag( 'pet-gallery__lightbox-image', $html ) );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.currentNumber"[^>]*>1</', $html );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.totalImages"[^>]*>3</', $html );
	}

	public function test_pet_actions_compare_arrives_disabled_when_the_comparison_is_full(): void {
		$pet    = $this->pet( 'Biscuit' );
		$others = array();
		foreach ( array( 'Salt', 'Pepper', 'Clementine', 'Domino' ) as $name ) {
			$others[] = $this->pet( $name );
		}
		$this->save( 'comparison', $others );
		$html = $this->pet_page( $pet );

		$compare = $this->tag( 'pet-actions__button--compare', $html );
		$this->assertMatchesRegularExpression( '/\sdisabled[\s>=]/', $compare );
		$this->assertStringContainsString( 'aria-pressed="false"', $compare );
		$this->assertStringContainsString( 'aria-label="Add Biscuit to comparison"', $compare );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.favoriteButtonText"[^>]*>\s*Favorite\s*</', $html );
		$this->assertMatchesRegularExpression( '/data-wp-text="state\.compareButtonText"[^>]*>\s*Compare\s*</', $html );
	}

	public function test_pet_cards_arrive_with_their_labels_and_pressed_state(): void {
		$pet = $this->pet( 'Biscuit' );
		$this->save( 'favorites', array( $pet ) );
		$html = $this->render( '<!-- wp:petsync/pet-card /-->', $pet );

		$favorite = $this->tag( 'pet-favorite-btn', $html );
		$this->assertStringContainsString( 'aria-pressed="true"', $favorite );
		$this->assertStringContainsString( 'aria-label="Unfavorite Biscuit"', $favorite );
		$compare = $this->tag( 'pet-compare-btn', $html );
		$this->assertStringContainsString( 'aria-pressed="false"', $compare );
		$this->assertStringContainsString( 'aria-label="Add Biscuit to comparison"', $compare );
	}

	public function test_pet_comparison_arrives_with_its_count_and_favorites(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$salt    = $this->pet( 'Salt' );
		$this->save( 'favorites', array( $biscuit ) );
		$_GET['compare'] = "$biscuit,$salt";
		$html            = $this->render( '<!-- wp:petsync/pet-comparison /-->', $biscuit );

		$this->assertMatchesRegularExpression( '/data-wp-text="petsync::state\.comparisonCount"[^>]*>2</', $html, 'not "Compare Pets ()"' );

		// Each pet's buttons follow the element that puts the pet in context.
		$pressed = array();
		foreach ( preg_split( '/(?=<[a-z]+\b[^>]*\sdata-wp-context=(?:\'[^\']*|"[^"]*)petId)/', $html ) as $chunk ) {
			if ( ! preg_match( '/^<[^>]*\sdata-wp-context=([\'"])(.*?)\1/', $chunk, $context ) ) {
				continue;
			}
			$id = (int) ( json_decode( html_entity_decode( $context[2] ), true )['petId'] ?? 0 );
			preg_match_all( '/<button\b[^>]*class="[^"]*\bpet-comparison__(?:card-btn--favorite|btn-fav)\b[^"]*"[^>]*>/', $chunk, $buttons );
			foreach ( $buttons[0] as $button ) {
				$pressed[] = ( $biscuit === $id ? 'Biscuit ' : 'Salt ' ) . ( preg_match( '/aria-pressed="(\w+)"/', $button, $m ) ? $m[1] : 'none' );
			}
		}
		sort( $pressed );
		$this->assertSame( array( 'Biscuit true', 'Biscuit true', 'Salt false', 'Salt false' ), $pressed, 'on the cards and in the table' );
	}

	public function test_the_favorites_counts_arrive_on_a_block_theme(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$salt    = $this->pet( 'Salt' );
		$this->save( 'favorites', array( $biscuit, $salt ) );

		$toggle = $this->render( '<!-- wp:petsync/pet-favorites-toggle /-->', $biscuit );
		$this->assertMatchesRegularExpression( '/class="pet-favorites-toggle__count"[^>]*>\s*2\s*</', $toggle );
		$this->assertTrue( $this->has_class( $this->tag( 'pet-favorites-toggle__btn', $toggle ), 'has-favorites' ) );

		$modal = $this->render( '<!-- wp:petsync/pet-favorites-modal /-->', $biscuit );
		$this->assertMatchesRegularExpression( '/class="pet-favorites-modal__trigger-count"[^>]*>\s*2\s*</', $modal );
	}

	public function test_pet_filters_favorites_only_arrives_unpressed(): void {
		$html = $this->render( '<!-- wp:petsync/pet-filters /-->', $this->pet( 'Biscuit' ) );
		$this->assertStringContainsString( 'aria-pressed="false"', $this->tag( 'pet-filters__favorites-toggle', $html ) );
	}

	public function test_the_compare_bar_arrives_shown_or_hidden_on_a_block_theme(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$salt    = $this->pet( 'Salt' );

		$bar = $this->tag( 'pet-compare-bar', $this->render( '<!-- wp:petsync/pet-compare-bar /-->', $biscuit ) );
		$this->assertTrue( $this->is_hidden( $bar ), 'hidden with nothing to compare' );
		$this->assertFalse( $this->has_class( $bar, 'is-visible' ) );

		$this->save( 'comparison', array( $biscuit, $salt ) );
		$bar = $this->tag( 'pet-compare-bar', $this->render( '<!-- wp:petsync/pet-compare-bar /-->', $biscuit ) );
		$this->assertFalse( $this->is_hidden( $bar ) );
		$this->assertTrue( $this->has_class( $bar, 'is-visible' ), 'shown, not waiting for the script to slide in' );
		$this->assertTrue( $this->has_class( $bar, 'is-expanded' ) );
	}

	/**
	 * Every binding in every block the server processes resolves there.
	 *
	 * Each block renders as on a block theme, for a visitor with saved lists,
	 * and each data-wp-bind, -text, -class and -style it sends must name state
	 * the server holds by then. A new block, or a binding to a getter that
	 * exists only in a script, fails here.
	 */
	public function test_every_binding_the_server_processes_resolves(): void {
		$biscuit = $this->pet( 'Biscuit' );
		$salt    = $this->pet( 'Salt' );
		$photos  = array();
		foreach ( array( 'one', 'two', 'three' ) as $name ) {
			$photos[] = self::factory()->attachment->create_object(
				array(
					'file'           => "$name.jpg",
					'post_parent'    => $biscuit,
					'post_mime_type' => 'image/jpeg',
				)
			);
		}
		update_post_meta( $biscuit, $this->prefix . 'gallery_ids', $photos );
		\Petsync\Core\Pet_Hydrator::flush_cache();
		$this->save( 'favorites', array( $biscuit ) );
		$this->save( 'comparison', array( $biscuit, $salt ) );

		$page  = '<!-- wp:petsync/pet-details --><!-- wp:petsync/pet-gallery /--><!-- wp:petsync/pet-actions /-->'
			. '<!-- wp:petsync/pet-compatibility /--><!-- wp:petsync/pet-attributes /--><!-- wp:petsync/pet-health /-->'
			. '<!-- wp:petsync/pet-adoption-cta --><!-- /wp:petsync/pet-adoption-cta --><!-- /wp:petsync/pet-details -->';
		$cases = array(
			'pet page'         => $page,
			'pet card'         => '<!-- wp:petsync/pet-card /-->',
			'hero slider'      => '<!-- wp:petsync/pet-slider {"displayMode":"hero"} /-->',
			'card slider'      => '<!-- wp:petsync/pet-slider /-->',
			'compare bar'      => '<!-- wp:petsync/pet-compare-bar /-->',
			'comparison'       => '<!-- wp:petsync/pet-comparison /-->',
			'favorites modal'  => '<!-- wp:petsync/pet-favorites-modal /-->',
			'favorites toggle' => '<!-- wp:petsync/pet-favorites-toggle /-->',
			'filters'          => '<!-- wp:petsync/pet-filters /-->',
			'toast'            => '<!-- wp:petsync/pet-toast /-->',
			'back to top'      => '<!-- wp:petsync/back-to-top /-->',
		);

		// Every block whose directives WordPress processes is in a case.
		$covered = array();
		foreach ( $cases as $markup ) {
			preg_match_all( '#<!-- wp:(petsync/[a-z-]+)#', $markup, $names );
			$covered = array_merge( $covered, $names[1] );
		}
		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
			$support = $type->supports['interactivity'] ?? null;
			if ( str_starts_with( $type->name, 'petsync/' ) && ( true === $support || ! empty( $support['interactive'] ) ) ) {
				$this->assertContains( $type->name, $covered, "{$type->name} is processed on the server; add it here" );
			}
		}

		$unresolved = array();
		$count      = 0;
		foreach ( $cases as $label => $markup ) {
			unset( $_GET['compare'] );
			if ( 'comparison' === $label ) {
				$_GET['compare'] = "$biscuit,$salt";
			}
			$bindings = self::bindings( $this->render( $markup, $biscuit ) );
			$this->assertNotEmpty( $bindings, "$label renders its bindings" );
			$count += count( $bindings );
			foreach ( $bindings as list( $ns, $directive, $value ) ) {
				if ( ! self::resolves( $ns, $value ) ) {
					$unresolved[] = "$label: $directive=\"$value\" in $ns";
				}
			}
		}
		$this->assertGreaterThan( 100, $count, 'the cases render their markup' );
		$this->assertSame( array(), array_values( array_unique( $unresolved ) ), "bindings the server can't work out" );
	}

	/**
	 * Every binding in the markup resolves on the server.
	 *
	 * A getter added to the script for a new binding, without a closure in
	 * Derived_State, would empty that element on the server again.
	 */
	public function test_every_binding_in_the_slider_and_compare_bar_resolves_on_the_server(): void {
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();
		$global = array_keys( wp_interactivity_state( 'petsync' ) );

		$blocks = array(
			'petsync/slider'      => array( array_keys( Derived_State::slider( array(), array() ) ), array( 'blocks/pet-slider/render.php', 'blocks/pet-slider/partials/card.php' ) ),
			'petsync/compare-bar' => array( array_keys( Derived_State::compare_bar( array(), array() ) ), array( 'blocks/pet-compare-bar/render.php' ) ),
		);
		foreach ( $blocks as $ns => list( $defined, $files ) ) {
			foreach ( $files as $file ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a template inside this plugin.
				preg_match_all( '/data-wp-(?:bind|text|class|style)[a-z0-9_-]*="!?(petsync::)?state\.([A-Za-z_]+)"/', (string) file_get_contents( PETSYNC_DIR . $file ), $bindings, PREG_SET_ORDER );
				$this->assertNotEmpty( $bindings, $file );
				foreach ( $bindings as $binding ) {
					$this->assertContains( $binding[2], '' !== $binding[1] ? $global : $defined, "$file binds {$binding[1]}state.{$binding[2]}, which the server can't work out" );
				}
			}
		}
	}

	/**
	 * Each closure copies a getter the script really has, under its name.
	 */
	public function test_each_server_getter_matches_one_in_the_script(): void {
		$scripts = array(
			'assets/js/interactivity/slider.js'      => Derived_State::slider( array(), array() ),
			'assets/js/interactivity/compare-bar.js' => Derived_State::compare_bar( array(), array() ),
			'assets/js/store.js'                     => Derived_State::store( array(), array() ),
			'assets/js/interactivity/comparison.js'  => Derived_State::comparison( array() ),
			'assets/js/interactivity/gallery.js'     => Derived_State::gallery(),
		);
		foreach ( $scripts as $script => $getters ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
			$source = (string) file_get_contents( PETSYNC_DIR . $script );
			foreach ( array_keys( $getters ) as $name ) {
				$this->assertMatchesRegularExpression( '/\bget ' . $name . '\(\) \{/', $source, "$script has a getter for $name" );
			}
		}
	}
	/**
	 * Each plain value the server gives a block's state is one the block's
	 * script starts with, under its name.
	 */
	public function test_each_plain_server_value_matches_the_scripts_start(): void {
		$values = array(
			'blocks/back-to-top/view.js'                 => array( 'isVisible' => 'false' ),
			'assets/js/interactivity/favorites-modal.js' => array( 'clearConfirming' => 'false' ),
			'assets/js/interactivity/grid.js'            => array( 'showFavoritesOnly' => 'false' ),
		);
		foreach ( $values as $script => $state ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
			$source = (string) file_get_contents( PETSYNC_DIR . $script );
			foreach ( $state as $name => $value ) {
				$this->assertMatchesRegularExpression( '/\b' . $name . ': ' . $value . ',/', $source, "$script starts $name at $value" );
			}
		}
	}

	/**
	 * Each directive that reads a value, with the namespace it reads in.
	 *
	 * @return list<array{0: string, 1: string, 2: string}> Namespace, directive, value.
	 */
	private static function bindings( string $html ): array {
		$void     = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' );
		$open     = array();
		$bindings = array();
		preg_match_all( '#<(/?)([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#', $html, $tags, PREG_SET_ORDER );
		foreach ( $tags as list( , $closing, $name, $attributes ) ) {
			$name = strtolower( $name );
			if ( '/' === $closing ) {
				while ( $open && array_pop( $open )[0] !== $name ) {
					continue;
				}
				continue;
			}
			$ns = $open ? end( $open )[1] : '';
			if ( preg_match( '/\sdata-wp-interactive="([^"]*)"/', $attributes, $interactive ) ) {
				$value = html_entity_decode( $interactive[1] );
				$json  = json_decode( $value, true );
				$ns    = is_array( $json ) ? (string) ( $json['namespace'] ?? '' ) : $value;
			}
			preg_match_all( '/\s(data-wp-(?:bind|text|class|style)[a-z0-9_-]*)="([^"]*)"/', $attributes, $directives, PREG_SET_ORDER );
			foreach ( $directives as $directive ) {
				$bindings[] = array( $ns, $directive[1], html_entity_decode( $directive[2] ) );
			}
			if ( ! in_array( $name, $void, true ) && ! str_ends_with( rtrim( $attributes ), '/' ) ) {
				$open[] = array( $name, $ns );
			}
		}
		return $bindings;
	}

	/**
	 * Whether the server holds the state a directive's value reads.
	 * A value read from context always resolves.
	 */
	private static function resolves( string $ns, string $value ): bool {
		$value = ltrim( $value, '!' );
		if ( str_contains( $value, '::' ) ) {
			list( $ns, $value ) = explode( '::', $value, 2 );
		}
		$path = explode( '.', $value );
		if ( 'state' !== array_shift( $path ) ) {
			return true;
		}
		$current = wp_interactivity_state( $ns );
		foreach ( $path as $key ) {
			if ( $current instanceof \Closure ) {
				return true;
			}
			if ( is_array( $current ) && array_key_exists( $key, $current ) ) {
				$current = $current[ $key ];
				continue;
			}
			return 'length' === $key && ( is_array( $current ) || is_string( $current ) );
		}
		return true;
	}
}
