<?php
/**
 * The slider and the compare bar arrive filled in, before their scripts run
 * (#261).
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
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Blocks\Derived_State;

final class DerivedStateTest extends PetTestCase {

	public function tear_down(): void {
		unset( $_COOKIE['pet_comparison'], $_COOKIE['pet_favorites'] );
		parent::tear_down();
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

	/**
	 * Every binding in the markup resolves on the server.
	 *
	 * A getter added to the script for a new binding, without a closure in
	 * Derived_State, would empty that element on the server again.
	 */
	public function test_every_binding_in_the_slider_and_compare_bar_resolves_on_the_server(): void {
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();
		$global = array_merge( array_keys( wp_interactivity_state( 'petsync' ) ), array_keys( Derived_State::comparison_count( array() ) ) );

		$blocks = array(
			'petsync/slider'      => array( array_keys( Derived_State::slider( array(), array() ) ), array( 'blocks/pet-slider/render.php', 'blocks/pet-slider/partials/card.php' ) ),
			'petsync/compare-bar' => array( array_keys( Derived_State::compare_bar( array(), array() ) ), array( 'blocks/pet-compare-bar/render.php' ) ),
		);
		foreach ( $blocks as $namespace => list( $defined, $files ) ) {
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
			'assets/js/store.js'                     => Derived_State::comparison_count( array() ),
		);
		foreach ( $scripts as $script => $getters ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
			$source = (string) file_get_contents( PETSYNC_DIR . $script );
			foreach ( array_keys( $getters ) as $name ) {
				$this->assertMatchesRegularExpression( '/\bget ' . $name . '\(\) \{/', $source, "$script has a getter for $name" );
			}
		}
	}
}
