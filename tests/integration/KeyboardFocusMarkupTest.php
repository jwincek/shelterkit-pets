<?php
/**
 * The markup the keyboard focus fixes rely on (#269).
 *
 * The favorites modal is a native <dialog>, so showModal() can keep focus
 * inside it and make the page behind inert. The share menu's Escape handler
 * finds the Share button in the same wrapper. The grid finds a filter chip
 * again by its filter after every update, and falls back to the results
 * count. KeyboardFocusTest covers the scripts' side.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class KeyboardFocusMarkupTest extends PetTestCase {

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
		unset( $_GET['filter_animal'], $_GET['filter_sex'], $_GET['compat_goodWithDogs'], $_GET['pet_search'], $_COOKIE['pet_favorites'] );
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		parent::tear_down();
	}

	private function render( string $markup ): string {
		$GLOBALS['wp_interactivity'] = null;

		return render_block( parse_blocks( $markup )[0] );
	}

	/**
	 * The opening tag of the first element with this class.
	 */
	private static function tag( string $class, string $html ): string {
		$found = preg_match( '/<[a-z]+\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>/', $html, $m );
		self::assertSame( 1, $found, "the markup has .$class" );

		return $m[0];
	}

	public function test_the_favorites_modal_is_a_closed_native_dialog(): void {
		$pet = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		wp_set_current_user( 0 );
		$_COOKIE['pet_favorites'] = wp_slash( (string) wp_json_encode( array( $pet ) ) );

		$html = $this->render( '<!-- wp:petsync/pet-favorites-modal /-->' );
		$tag  = self::tag( 'pet-favorites-modal__overlay', $html );

		$this->assertStringStartsWith( '<dialog', $tag );
		$this->assertStringContainsString( 'data-wp-watch="callbacks.syncDialog"', $tag, 'the script opens it with showModal()' );
		$this->assertStringContainsString( 'data-wp-on--close="actions.handleDialogClose"', $tag, 'Escape keeps the store in step' );
		$this->assertMatchesRegularExpression( '/\saria-label="[^"]+"/', $tag, 'it has a name' );
		foreach ( array( 'role', 'aria-modal', 'hidden', 'open' ) as $attribute ) {
			$this->assertDoesNotMatchRegularExpression( '/\s' . $attribute . '(?:=|[\s>])/', $tag, "no $attribute: the dialog provides it, or opens only from the script" );
		}

		$this->assertSame( 1, substr_count( $html, '</dialog>' ), 'one dialog, closed where it opened' );
		$inside = substr( $html, (int) strpos( $html, $tag ), (int) strpos( $html, '</dialog>' ) - (int) strpos( $html, $tag ) );
		$this->assertStringContainsString( 'pet-favorites-modal__close', $inside, 'Close is inside the dialog' );
		$this->assertStringNotContainsString( 'pet-favorites-modal__trigger', $inside, 'the trigger stays outside, where focus returns' );
	}

	public function test_the_share_button_and_its_menu_share_a_wrapper(): void {
		$pet             = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		$GLOBALS['post'] = get_post( $pet ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the pet page being rendered.

		$html = $this->render( '<!-- wp:petsync/pet-details --><!-- wp:petsync/pet-actions /--><!-- /wp:petsync/pet-details -->' );

		$this->assertSame( 1, preg_match( '/<div class="pet-actions__share-wrapper">(.*?)<\/div>\s*<\/div>/s', $html, $wrapper ), 'the share wrapper' );
		$this->assertStringContainsString( 'pet-actions__button--share', $wrapper[1] );
		$this->assertStringContainsString( 'data-wp-on-document--keydown="actions.closeShareMenuOnEscape"', $wrapper[1] );
	}

	public function test_each_chip_names_its_filter_and_the_results_count_is_there(): void {
		wp_insert_term( 'Dog', 'vcps_pet_animal', array( 'slug' => 'dog' ) );
		$pet = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		wp_set_object_terms( $pet, 'dog', 'vcps_pet_animal' );

		$_GET['filter_animal']       = 'dog';
		$_GET['compat_goodWithDogs'] = '1';
		$_GET['pet_search']          = 'Bis';
		$html                        = $this->render( '<!-- wp:petsync/pet-listing-grid /-->' );

		$this->assertSame( 1, preg_match( '/<div class="pet-listing-grid__active-filters"[^>]*>(.*?)<\/div>/s', $html, $list ), 'the chips' );
		preg_match_all( '/<button\b[^>]*\bdata-wp-on--click="actions\.removeFilter"[^>]*>/', $list[1], $chips );
		$this->assertCount( 3, $chips[0], 'a chip for each filter' );

		$named = array();
		foreach ( $chips[0] as $chip ) {
			$this->assertStringContainsString( 'pet-listing-grid__filter-chip', $chip );
			$this->assertSame( 1, preg_match( '/data-filter-type="([^"]+)"/', $chip, $type ) );
			$this->assertSame( 1, preg_match( '/data-filter-key="([^"]+)"/', $chip, $key ) );
			$named[] = $type[1] . ':' . $key[1];
		}
		$this->assertSame( array( 'filter:animal', 'compat:goodWithDogs', 'search:search' ), $named, 'found again by filter after the grid updates' );

		$this->assertMatchesRegularExpression( '/data-wp-router-region="pet-grid"/', $html, 'the region the script looks in' );
		$this->assertStringContainsString( 'class="pet-listing-grid__results-info"', $html, 'where focus goes when no chip is left' );
		$this->assertStringContainsString( 'class="pet-listing-grid__favorites-toggle"', $html, 'and the fallback after it' );
	}
}
