<?php
/**
 * What a visitor gets at the address of a pet the site no longer lists.
 *
 * A pet that leaves the listings becomes a draft, and its address answered with
 * the theme's "page not found". One shelter's access logs, over about two and a
 * half months, show some 390 such addresses requested about 930 times by search
 * engines and about 150 times by people, many from shared links.
 *
 * Now an adopted pet's address says it found a home, every other pet the site
 * has shown gets one neutral page that says nothing about why it left, and
 * both answer 410 Gone, kept out of search results. A pet the site never
 * showed, a private or trashed one, and an address with no pet stay ordinary
 * 404s. WordPress no longer redirects a pet's address to a different pet
 * whose slug starts the same way.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\CPT_Registry;
use Petsync\Core\Pet_Visibility;
use Petsync\Core\Unlisted_Pets;

final class UnlistedPetPageTest extends PetTestCase {

	/**
	 * The last status WordPress sent.
	 */
	private ?int $status = null;

	private int $next_record = 810001;

	public function set_up(): void {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		CPT_Registry::register_post_types();
		CPT_Registry::register_taxonomies();
		flush_rewrite_rules();

		add_filter( 'status_header', array( $this, 'capture_status' ), 10, 2 );
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		remove_filter( 'status_header', array( $this, 'capture_status' ), 10 );
		remove_all_filters( 'petsync_adopted_statuses' );

		// Forget the pet this test asked for: respond() keeps it for the request.
		$this->go_to( home_url( '/' ) );
		Unlisted_Pets::respond();

		parent::tear_down();
	}

	/**
	 * @param string $header Status header.
	 * @param int    $code   Status code.
	 */
	public function capture_status( $header, $code ) {
		$this->status = (int) $code;
		return $header;
	}

	/**
	 * A pet the site listed, then unlisted with this status, as the sync leaves
	 * a pet whose status it stops showing.
	 *
	 * @param string $name   Pet name.
	 * @param string $status Status name.
	 * @param string $reason Why the sync drafted it, as Pet_Visibility records.
	 */
	private function unlisted_pet( string $name, string $status, string $reason = Pet_Visibility::STATUS_NOT_SHOWN ): int {
		$id = $this->make_synced_pet(
			array(
				'id'     => $this->next_record++,
				'name'   => $name,
				'status' => $status,
			)
		);
		wp_set_object_terms( $id, $status, 'vcps_pet_status' );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		Pet_Visibility::record( $id, $reason );

		return $id;
	}

	/**
	 * Ask for an address as a visitor's browser would, up to the point where
	 * the plugin answers.
	 *
	 * @param string $path Path on the site.
	 */
	private function visit( string $path ): void {
		$this->go_to( home_url( $path ) );
		$this->status = null;
		Unlisted_Pets::respond();
	}

	/**
	 * A pet's address.
	 *
	 * @param int $id Pet ID.
	 */
	private function address( int $id ): string {
		return '/adopt/pets/' . get_post_field( 'post_name', $id ) . '/';
	}

	/**
	 * The page WordPress would render now, through its own template lookup.
	 *
	 * @return array{template: string, html: string}
	 */
	private function page(): array {
		// As wp-includes/template-loader.php does, from a clean slate: the
		// globals hold whatever template the last lookup found.
		$GLOBALS['_wp_current_template_id']      = null;
		$GLOBALS['_wp_current_template_content'] = null;
		if ( ! get_404_template() ) {
			get_index_template();
		}

		return array(
			'template' => (string) $GLOBALS['_wp_current_template_id'],
			'html'     => get_the_block_template_html(),
		);
	}

	/**
	 * The robots directives WordPress would print.
	 *
	 * @return array<string, bool|string>
	 */
	private function robots(): array {
		return (array) apply_filters( 'wp_robots', array() );
	}

	public function test_an_adopted_pets_address_says_it_found_a_home(): void {
		$this->use_block_theme();
		$waiting = $this->make_manual_pet( array( 'post_title' => 'Pepper' ) );
		$biscuit = $this->unlisted_pet( 'Biscuit', 'Adopted' );

		$this->visit( $this->address( $biscuit ) );
		$page = $this->page();

		$this->assertTrue( is_404(), 'a visitor still cannot see the draft' );
		$this->assertSame( 410, $this->status );
		$this->assertSame( 'shelterkit-pets//' . Unlisted_Pets::ADOPTED_TEMPLATE, $page['template'] );
		$this->assertStringContainsString( '>Biscuit found a home</h1>', $page['html'] );
		$this->assertStringContainsString( 'Pepper', $page['html'], 'the pets still waiting' );
		$this->assertStringContainsString( get_permalink( $waiting ), $page['html'] );
		$this->assertStringContainsString( 'href="' . get_post_type_archive_link( 'vcps_pet' ) . '"', $page['html'], 'and all of them' );
		$this->assertStringContainsString( 'Biscuit found a home', wp_get_document_title() );
		$this->assertTrue( $this->robots()['noindex'] ?? false );
	}

	/**
	 * Plain permalinks reach a pet as ?vcps_pet=slug.
	 */
	public function test_plain_permalinks_get_the_same_answer(): void {
		$this->set_permalink_structure( '' );
		$biscuit = $this->unlisted_pet( 'Biscuit', 'Adopted' );

		$this->visit( '/?vcps_pet=' . get_post_field( 'post_name', $biscuit ) );

		$this->assertSame( 410, $this->status );
		$this->assertContains( Unlisted_Pets::ADOPTED_TEMPLATE, Unlisted_Pets::template_hierarchy( array( '404' ) ) );
	}

	/**
	 * The page must not let anyone tell a pet that died from one that went
	 * back to its owner, was transferred, or simply left the feed. So it is the
	 * same page, byte for byte, with no name and no status on it.
	 */
	public function test_every_other_pet_gets_one_page_that_says_nothing_about_it(): void {
		$this->use_block_theme();

		$pets = array(
			'Callie' => $this->unlisted_pet( 'Callie', 'Euthanized' ),
			'Nila'   => $this->unlisted_pet( 'Nila', 'Returned to Owner' ),
			'Rex'    => $this->unlisted_pet( 'Rex', 'Transferred' ),
			'Mabel'  => $this->unlisted_pet( 'Mabel', 'On Hold' ),
			'Toby'   => $this->unlisted_pet( 'Toby', 'Available', Pet_Visibility::LEFT_FEED ),
			'Ziggy'  => $this->unlisted_pet( 'Ziggy', 'Available', Pet_Visibility::HIDDEN_UPSTREAM ),
		);

		// Entered by hand, then unpublished by staff rather than the sync.
		$hand_entered = $this->make_manual_pet( array( 'post_title' => 'Juniper' ) );
		wp_update_post(
			array(
				'ID'          => $hand_entered,
				'post_status' => 'draft',
			)
		);
		$pets['Juniper'] = $hand_entered;

		$pages  = array();
		$titles = array();
		foreach ( $pets as $name => $id ) {
			$this->visit( $this->address( $id ) );
			$page = $this->page();

			$this->assertSame( 410, $this->status, $name );
			$this->assertSame( 'shelterkit-pets//' . Unlisted_Pets::UNLISTED_TEMPLATE, $page['template'], $name );
			$this->assertStringContainsString( '>This pet is no longer listed</h1>', $page['html'], $name );
			$this->assertStringNotContainsString( $name, $page['html'] );
			$this->assertTrue( $this->robots()['noindex'] ?? false, $name );

			$pages[ $name ]  = $page['html'];
			$titles[ $name ] = wp_get_document_title();
		}

		$this->assertCount( 1, array_unique( $pages ), 'one page for all of them' );
		$this->assertCount( 1, array_unique( $titles ) );
		$this->assertStringNotContainsString( 'Callie', reset( $titles ) );

		foreach ( array( 'euthanized', 'returned', 'transferred', 'on hold', 'found a home', 'adopted' ) as $words ) {
			$this->assertDoesNotMatchRegularExpression( '/\\b' . $words . '\\b/i', reset( $pages ) );
		}
	}

	/**
	 * An address for a pet the site never showed must look like an address
	 * for no pet at all, or anyone trying addresses could find the shelter's
	 * private records.
	 */
	public function test_an_address_the_site_never_showed_is_an_ordinary_404(): void {
		$this->use_block_theme();
		$never_listed = $this->make_manual_pet(
			array(
				'post_title'  => 'Secret',
				'post_name'   => 'secret',
				'post_status' => 'draft',
			)
		);
		wp_set_object_terms( $never_listed, 'Adopted', 'vcps_pet_status' );

		$this->visit( '/adopt/pets/secret/' );
		$never = $this->page();

		$this->assertSame( 'secret', get_post_field( 'post_name', $never_listed ), 'the draft does hold this address' );
		$this->assertNull( $this->status, 'left as WordPress answered it' );
		$this->assertStringNotContainsString( 'shelterkit-pets//', $never['template'] );
		$this->assertArrayNotHasKey( 'noindex', $this->robots() );

		$this->visit( '/adopt/pets/nobody/' );
		$nobody = $this->page();

		$this->assertNull( $this->status );
		$this->assertSame( $nobody['html'], $never['html'] );
	}

	public function test_private_and_trashed_pets_are_ordinary_404s(): void {
		$private = $this->unlisted_pet( 'Private', 'Adopted' );
		wp_update_post(
			array(
				'ID'          => $private,
				'post_status' => 'private',
			)
		);
		$trashed      = $this->unlisted_pet( 'Trashed', 'Adopted' );
		$trashed_path = $this->address( $trashed );
		wp_trash_post( $trashed );

		foreach ( array( $this->address( $private ), $trashed_path ) as $path ) {
			$this->visit( $path );

			$this->assertTrue( is_404(), $path );
			$this->assertNull( $this->status, $path );
			$this->assertSame( array( '404' ), Unlisted_Pets::template_hierarchy( array( '404' ) ), $path );
		}
	}

	/**
	 * Staff who can edit the pet see the draft itself, as WordPress shows any
	 * draft, and a listed pet's page is the pet's page.
	 */
	public function test_staff_and_listed_pets_are_left_alone(): void {
		$biscuit = $this->unlisted_pet( 'Biscuit', 'Adopted' );
		$listed  = $this->make_manual_pet( array( 'post_title' => 'Pepper' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->visit( $this->address( $biscuit ) );

		$this->assertFalse( is_404() );
		$this->assertTrue( is_singular( 'vcps_pet' ) );
		$this->assertNull( $this->status );

		wp_set_current_user( 0 );
		$this->visit( $this->address( $listed ) );

		$this->assertTrue( is_singular( 'vcps_pet' ) );
		$this->assertNull( $this->status );
		$this->assertSame( array( '404' ), Unlisted_Pets::template_hierarchy( array( '404' ) ) );
	}

	public function test_a_shelter_that_shares_no_adoptions_gets_the_neutral_page(): void {
		$this->use_block_theme();
		$biscuit = $this->unlisted_pet( 'Biscuit', 'Adopted' );
		add_filter( 'petsync_adopted_statuses', '__return_empty_array' );

		$this->visit( $this->address( $biscuit ) );
		$page = $this->page();

		$this->assertSame( 410, $this->status );
		$this->assertSame( 'shelterkit-pets//' . Unlisted_Pets::UNLISTED_TEMPLATE, $page['template'] );
		$this->assertStringNotContainsString( 'Biscuit', $page['html'] );
	}

	public function test_a_shelter_can_name_its_own_adopted_status(): void {
		$foster = $this->unlisted_pet( 'Clover', 'Foster to Adopt' );
		add_filter( 'petsync_adopted_statuses', static fn(): array => array( 'adopted', 'foster-to-adopt' ) );

		$this->visit( $this->address( $foster ) );

		$this->assertSame( array( Unlisted_Pets::ADOPTED_TEMPLATE, '404' ), Unlisted_Pets::template_hierarchy( array( '404' ) ) );
	}

	/**
	 * For a missing address, WordPress redirects permanently to a published
	 * post of the same type whose slug starts the same way. Shelters reuse
	 * names, so a shared link for one Luna led to another, with nothing to say
	 * so. That must not happen to an unlisted pet, nor to a trashed one; other
	 * post types keep the guess.
	 */
	public function test_wordpress_does_not_send_the_visitor_to_a_different_pet(): void {
		$luna = $this->unlisted_pet( 'Luna', 'Adopted' );
		$this->make_manual_pet( array( 'post_title' => 'Luna' ) );
		$max      = $this->unlisted_pet( 'Max', 'Available' );
		$max_path = $this->address( $max );
		wp_trash_post( $max );
		$this->make_manual_pet( array( 'post_title' => 'Maxwell' ) );

		$this->assertSame( 'luna', get_post_field( 'post_name', $luna ) );
		$this->assertNotNull( get_page_by_path( 'luna-2', OBJECT, 'vcps_pet' ), 'the other Luna is listed' );

		foreach ( array( $this->address( $luna ), $max_path ) as $path ) {
			$this->visit( $path );

			$this->assertTrue( is_404(), $path );
			$this->assertNull( redirect_canonical( home_url( $path ), false ), $path );
		}

		self::factory()->post->create(
			array(
				'post_title' => 'Hello there',
				'post_name'  => 'hello-there',
			)
		);
		$this->visit( '/hello/' );
		$this->assertSame( home_url( '/hello-there/' ), redirect_canonical( home_url( '/hello/' ), false ), 'posts keep the guess' );
	}

	/**
	 * Staff changed the slug while the pet was listed, so WordPress recorded the
	 * old one. Core would redirect it to the draft's ?p= address, a 404.
	 */
	public function test_an_address_from_before_a_slug_change_still_finds_the_pet(): void {
		$this->use_block_theme();
		$biscuit = $this->make_manual_pet(
			array(
				'post_title' => 'Biscuit',
				'post_name'  => 'biscuit',
			)
		);
		wp_update_post(
			array(
				'ID'        => $biscuit,
				'post_name' => 'biscuit-the-beagle',
			)
		);
		wp_set_object_terms( $biscuit, 'Adopted', 'vcps_pet_status' );
		wp_update_post(
			array(
				'ID'          => $biscuit,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( array( 'biscuit' ), get_post_meta( $biscuit, '_wp_old_slug', false ) );

		$this->visit( '/adopt/pets/biscuit/' );

		$this->assertSame( 410, $this->status );
		$this->assertStringContainsString( '>Biscuit found a home</h1>', $this->page()['html'] );
		$this->assertFalse( apply_filters( 'old_slug_redirect_url', home_url( '/?post_type=vcps_pet&p=' . $biscuit ) ) );

		$this->visit( '/adopt/pets/nobody/' );
		$this->assertSame( 'http://example.org/elsewhere/', apply_filters( 'old_slug_redirect_url', 'http://example.org/elsewhere/' ), 'other old addresses are core\'s' );
	}

	/**
	 * respond(), and the guess it turns off, both answer before core's own
	 * redirects run. Those exit, so a test cannot run the whole action and
	 * watch: the order decides it.
	 */
	public function test_it_answers_before_core_redirects(): void {
		$ours = has_action( 'template_redirect', array( Unlisted_Pets::class, 'respond' ) );

		foreach ( array( 'redirect_canonical', 'wp_old_slug_redirect' ) as $core ) {
			$theirs = has_action( 'template_redirect', $core );
			$this->assertIsInt( $theirs, "core hooks $core() by default" );
			$this->assertLessThan( $theirs, $ours, $core );
		}
	}

	/**
	 * The heading's binding names the adopted pet, safely, and nothing else.
	 */
	public function test_the_binding_names_only_an_adopted_pet(): void {
		$source = get_block_bindings_source( Unlisted_Pets::BINDING_SOURCE );
		$this->assertNotNull( $source );
		$block = new \WP_Block( array( 'blockName' => 'core/heading' ) );
		$value = static fn(): ?string => $source->get_value( array( 'key' => 'found_home_title' ), $block, 'content' );

		// Saved as an administrator saves it: unfiltered, so the title is raw.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$tom = $this->unlisted_pet( 'Tom & <b>Jerry</b>', 'Adopted' );
		wp_set_current_user( 0 );
		$this->assertSame( 'Tom & <b>Jerry</b>', get_post_field( 'post_title', $tom, 'raw' ) );

		$this->visit( $this->address( $tom ) );
		$this->assertSame( 'Tom &amp; Jerry found a home', $value() );
		$this->assertNull( $source->get_value( array( 'key' => 'name' ), $block, 'content' ), 'no other key' );

		$this->visit( $this->address( $this->unlisted_pet( 'Callie', 'Euthanized' ) ) );
		$this->assertSame( '', $value(), 'never the placeholder, which claims an adoption' );

		$this->visit( '/adopt/pets/nobody/' );
		$this->assertSame( '', $value() );
	}
}
