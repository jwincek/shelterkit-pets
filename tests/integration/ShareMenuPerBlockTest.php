<?php
/**
 * Each Pet Actions block opens and closes its own share menu (#281).
 *
 * The share menu's state was written to the nearest context, Pet Details'
 * context for the pet, so every Pet Actions on the page shared it. With two,
 * a click on one block's Share button opened the menu, and the other block's
 * outside-click handler closed it again straight away: neither menu opened.
 * The Interactivity API writes a key to the context that declares it, so
 * each block now declares the keys in a context of its own, and still reads
 * the pet from Pet Details'.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class ShareMenuPerBlockTest extends PetTestCase {

	/** @var mixed */
	private $saved_interactivity;

	public function set_up(): void {
		parent::set_up();
		$this->saved_interactivity   = $GLOBALS['wp_interactivity'] ?? null;
		$GLOBALS['wp_interactivity'] = null;
	}

	public function tear_down(): void {
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		parent::tear_down();
	}

	/**
	 * A pet with a photo, so Pet Actions' overlay mode stays an overlay.
	 */
	private function pet(): int {
		$pet        = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => 'biscuit.jpg',
				'post_parent'    => $pet,
				'post_mime_type' => 'image/jpeg',
			)
		);
		set_post_thumbnail( $pet, $attachment );
		\Petsync\Core\Pet_Hydrator::flush_cache();

		return $pet;
	}

	/**
	 * Pet Details with these blocks inside, rendered on the pet's page.
	 */
	private function pet_page( string $inner, int $pet ): string {
		$GLOBALS['wp_interactivity'] = null;
		$GLOBALS['post']             = get_post( $pet ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the pet page being rendered.

		return render_block( parse_blocks( "<!-- wp:petsync/pet-details -->$inner<!-- /wp:petsync/pet-details -->" )[0] );
	}

	/**
	 * Each Pet Actions block's wrapper tag and its own context.
	 *
	 * @return list<array{string, array<string, mixed>}>
	 */
	private function blocks( string $html ): array {
		preg_match_all( '/<div\b[^>]*\bclass="pet-actions pet-actions--[^"]*"[^>]*>/', $html, $tags );
		$found = array();
		foreach ( $tags[0] as $tag ) {
			$this->assertSame( 1, preg_match( '/\sdata-wp-context="([^"]*)"/', $tag, $m ), 'Pet Actions has a context of its own' );
			$found[] = array( $tag, (array) json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) );
		}

		return $found;
	}

	public function test_two_blocks_each_have_their_own_closed_share_menu(): void {
		$pet  = $this->pet();
		$html = $this->pet_page( '<!-- wp:petsync/pet-actions {"displayMode":"overlay"} /--><!-- wp:petsync/pet-actions /-->', $pet );

		$blocks = $this->blocks( $html );
		$this->assertCount( 2, $blocks );
		$this->assertStringContainsString( ' pet-actions--overlay', $blocks[0][0], 'the one on the photo, as the shipped template places it' );
		$this->assertStringContainsString( ' pet-actions--inline', $blocks[1][0] );
		foreach ( $blocks as [ , $context ] ) {
			$this->assertSame(
				array(
					'_shareMenuOpen' => false,
					'_linkCopied'    => false,
				),
				$context
			);
		}

		preg_match_all( '/<button\b[^>]*\bclass="pet-actions__button pet-actions__button--share"[^>]*>/', $html, $buttons );
		preg_match_all( '/<div\b[^>]*\bclass="pet-actions__share-dropdown"[^>]*>/', $html, $menus );
		$this->assertCount( 2, $buttons[0] );
		$this->assertCount( 2, $menus[0] );
		foreach ( $buttons[0] as $button ) {
			$this->assertStringContainsString( 'aria-expanded="false"', $button, 'the server works the state out from the block\'s own context' );
		}
		foreach ( $menus[0] as $menu ) {
			$this->assertMatchesRegularExpression( '/\shidden[\s>=]/', $menu );
		}

		$this->assertSame( 1, preg_match( '/<article\b[^>]*\bclass="[^"]*\bpet-details\b[^"]*"[^>]*\sdata-wp-context="([^"]*)"/', $html, $details ) );
		$this->assertSame( $pet, json_decode( html_entity_decode( $details[1], ENT_QUOTES ), true )['petId'] ?? null, 'the pet still comes from Pet Details' );
	}

	public function test_every_key_the_store_writes_is_declared_by_pet_actions(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		$store = (string) preg_replace( array( '#/\*.*?\*/#s', '#(?<![:\'"])//[^\n]*#' ), '', (string) file_get_contents( PETSYNC_DIR . 'assets/js/store.js' ) );
		preg_match_all( '/\bctx\.(_[A-Za-z]+)\s*=(?!=)/', $store, $writes );
		$written = array_values( array_unique( $writes[1] ) );
		$this->assertContains( '_shareMenuOpen', $written, 'the store still writes the share menu\'s state' );

		$pet      = $this->pet();
		$declared = $this->blocks( $this->pet_page( '<!-- wp:petsync/pet-actions /-->', $pet ) )[0][1];
		foreach ( $written as $key ) {
			$this->assertArrayHasKey( $key, $declared, "the store writes $key; undeclared, it lands on Pet Details' context and every Pet Actions shares it" );
		}
	}
}
