<?php
/**
 * The getting-started checklist on an empty Pets list, and the Help tab.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Getting_Started;
use Petsync_Kennel_Cards;
use ReflectionMethod;
use ShelterKit_Profile;

final class GettingStartedTest extends PetTestCase {

	/**
	 * The admin menu globals add_submenu_page() fills, saved in set_up.
	 *
	 * @var array<string, mixed>
	 */
	private array $menu_globals = array();

	private const MENU_GLOBALS = array( '_parent_pages', 'submenu', '_registered_pages', '_wp_submenu_nopriv', '_wp_real_parent_file' );

	public function set_up(): void {
		parent::set_up();

		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		foreach ( self::MENU_GLOBALS as $name ) {
			$this->menu_globals[ $name ] = $GLOBALS[ $name ] ?? null;
		}

		// The address the pets page is linked by on a real site. The post type
		// takes its rewrite defaults only when registered with one set.
		$this->set_permalink_structure( '/%postname%/' );
		\Petsync\Core\CPT_Registry::register_post_types();
	}

	public function tear_down(): void {
		foreach ( $this->menu_globals as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Log in as a new user with the role, and build the plugin's menu for
	 * them, as admin_menu does on a real request.
	 *
	 * @param string $role Role.
	 */
	private function log_in_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		foreach ( self::MENU_GLOBALS as $name ) {
			$GLOBALS[ $name ] = array();
		}

		( new \Petsync\Import\Admin() )->register_page();
		( new \Petsync_Admin() )->add_menu();
		( new Petsync_Kennel_Cards() )->register_page();
		ShelterKit_Profile::add_settings_page( 'edit.php?post_type=vcps_pet' );
	}

	/**
	 * The step with the title, from steps().
	 *
	 * @param string $title Step title.
	 * @return array{title: string, html: string, done: bool|null}
	 */
	private function step( string $title, bool $check = true ): array {
		foreach ( Petsync_Getting_Started::steps( $check ) as $step ) {
			if ( $title === $step['title'] ) {
				return $step;
			}
		}

		$this->fail( "No step titled {$title}" );
	}

	private function checklist( string $which = 'top' ): string {
		ob_start();
		( new Petsync_Getting_Started() )->print_checklist( $which );
		return (string) ob_get_clean();
	}

	// ── Whether there are pets ───────────────────────────────────────────────

	public function test_any_saved_pet_counts_but_an_unsaved_one_does_not(): void {
		$this->assertFalse( Petsync_Getting_Started::site_has_pets() );

		$this->make_manual_pet( array( 'post_status' => 'auto-draft' ) );
		$this->assertFalse( Petsync_Getting_Started::site_has_pets(), 'Add New makes an auto-draft whether or not anything is saved' );

		$id = $this->make_manual_pet( array( 'post_status' => 'draft' ) );
		$this->assertTrue( Petsync_Getting_Started::site_has_pets() );

		wp_trash_post( $id );
		$this->assertTrue( Petsync_Getting_Started::site_has_pets(), 'a site with pets in the trash is not new, and the trash must stay reachable' );
	}

	// ── The steps ────────────────────────────────────────────────────────────

	public function test_shelter_details_are_ticked_once_there_is_a_way_to_reach_the_shelter(): void {
		$this->log_in_as( 'administrator' );
		$this->assertFalse( $this->step( "Enter your shelter's details" )['done'] );

		ShelterKit_Profile::save( array( 'phone' => '555-0100' ) );

		$this->assertTrue( $this->step( "Enter your shelter's details" )['done'] );
	}

	public function test_an_administrator_gets_a_link_to_every_screen(): void {
		$this->log_in_as( 'administrator' );

		$html = implode( "\n", array_column( Petsync_Getting_Started::steps(), 'html' ) );

		foreach ( array( 'page=shelterkit-profile', 'post-new.php?post_type=vcps_pet', 'page=shelterkit-pets-import', 'page=shelterkit-pets#petsync-settings-petstablished"', 'page=petsync-kennel-cards', 'post-new.php?post_type=page' ) as $target ) {
			$this->assertStringContainsString( $target, str_replace( '&#038;', '&', $html ), $target );
		}
		$this->assertStringNotContainsString( 'An administrator can do this.', $html );
	}

	/**
	 * Pet Staff (#156) add pets and print cards. Shelter Details, import, sync
	 * and the site's pages are not theirs: those are named, not linked to a
	 * screen that would refuse them.
	 */
	public function test_steps_the_user_cannot_do_are_named_not_linked(): void {
		$this->log_in_as( \Petsync\Core\Capabilities::ROLE );

		$details = $this->step( "Enter your shelter's details" )['html'];
		$this->assertStringNotContainsString( '<a', $details );
		$this->assertStringContainsString( 'Shelter Details', $details );
		$this->assertStringContainsString( 'An administrator can do this.', $details );

		$add = $this->step( 'Add your animals' )['html'];
		$this->assertStringContainsString( 'post-new.php?post_type=vcps_pet', $add );
		$this->assertStringNotContainsString( 'shelterkit-pets-import', $add );
		$this->assertStringContainsString( 'Pets → Import', $add );
		$this->assertStringNotContainsString( 'An administrator can do this.', $add, 'they can do this step one way' );

		$show = $this->step( 'Show them on your site' )['html'];
		$this->assertStringNotContainsString( 'post-new.php?post_type=page', $show );
		$this->assertStringContainsString( 'An administrator can do this.', $show );
		$this->assertStringContainsString( 'href="http://example.org/adopt/pets/"', $show, 'the pets page itself is public' );

		$this->assertStringContainsString( 'page=petsync-kennel-cards', $this->step( 'Print kennel cards' )['html'] );
	}

	public function test_the_help_tab_lists_the_steps_without_checking_them(): void {
		$this->log_in_as( 'administrator' );

		foreach ( Petsync_Getting_Started::steps( false ) as $step ) {
			$this->assertNull( $step['done'], $step['title'] );
		}
	}

	// ── Whether the pets are on the site ─────────────────────────────────────

	public function test_nothing_shows_the_pets_on_a_new_site(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph --><p>Welcome</p><!-- /wp:paragraph -->',
			)
		);

		$this->assertFalse( Petsync_Getting_Started::pets_are_shown() );
	}

	public function test_the_listing_block_on_a_published_page_shows_them(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => '<!-- wp:petsync/pet-listing-grid /-->',
			)
		);
		$this->assertFalse( Petsync_Getting_Started::pets_are_shown(), 'a draft is not on the site' );

		wp_publish_post( $page );
		$this->assertTrue( Petsync_Getting_Started::pets_are_shown() );
	}

	public function test_a_navigation_block_linking_the_pets_page_shows_them(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_content' => '<!-- wp:navigation-link {"label":"Adopt","url":"http://example.org/adopt/pets","kind":"custom"} /-->',
			)
		);

		$this->assertTrue( Petsync_Getting_Started::pets_are_shown(), 'without the trailing slash, as a typed link might be' );
	}

	public function test_a_classic_menu_item_for_the_pets_page_shows_them(): void {
		$menu = wp_create_nav_menu( 'Main' );
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-type'   => 'post_type_archive',
				'menu-item-object' => 'vcps_pet',
				'menu-item-title'  => 'Adopt',
				'menu-item-status' => 'publish',
			)
		);

		$this->assertTrue( Petsync_Getting_Started::pets_are_shown() );
	}

	public function test_a_classic_custom_link_to_the_pets_page_shows_them(): void {
		$menu = wp_create_nav_menu( 'Main' );
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-type'   => 'custom',
				'menu-item-url'    => home_url( '/adopt/pets/' ),
				'menu-item-title'  => 'Adopt',
				'menu-item-status' => 'publish',
			)
		);

		$this->assertTrue( Petsync_Getting_Started::pets_are_shown() );
	}

	// ── The empty Pets list ──────────────────────────────────────────────────

	public function test_the_empty_pets_list_shows_the_checklist(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-vcps_pet' );

		$html = $this->checklist();

		$this->assertStringContainsString( 'petsync-getting-started', $html );
		$this->assertSame( 4, substr_count( $html, '<li class="petsync-getting-started__step' ) );
		$this->assertStringContainsString( Petsync_Getting_Started::FORUM_URL, $html );
		$this->assertSame( '', $this->checklist( 'bottom' ), 'once, above the table' );
	}

	public function test_a_done_step_is_marked_done(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-vcps_pet' );
		ShelterKit_Profile::save( array( 'email' => 'adopt@example.org' ) );

		$this->assertSame( 1, substr_count( $this->checklist(), ' is-done' ) );
	}

	public function test_the_checklist_goes_once_there_is_a_pet(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-vcps_pet' );
		$this->make_manual_pet( array( 'post_status' => 'draft' ) );

		$this->assertSame( '', $this->checklist() );
	}

	public function test_the_checklist_is_only_on_the_pets_list(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-post' );

		$this->assertSame( '', $this->checklist() );
	}

	// ── The Help tab ─────────────────────────────────────────────────────────

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function screens(): array {
		return array(
			'Pets list'       => array( 'edit-vcps_pet', true ),
			'a pet'           => array( 'vcps_pet', true ),
			'Kennel Cards'    => array( 'vcps_pet_page_petsync-kennel-cards', true ),
			'Shelter Details' => array( 'vcps_pet_page_shelterkit-profile', true ),
			'Posts'           => array( 'edit-post', false ),
			'the Dashboard'   => array( 'dashboard', false ),
		);
	}

	/**
	 * @dataProvider screens
	 *
	 * @param string $id       Screen ID.
	 * @param bool   $expected Whether it gets the tab.
	 */
	public function test_the_help_tab_is_on_the_plugins_screens_only( string $id, bool $expected ): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( $id );
		$screen = get_current_screen();

		( new Petsync_Getting_Started() )->add_help( $screen );

		$tab = $screen->get_help_tab( 'shelterkit-pets-getting-started' );
		if ( ! $expected ) {
			$this->assertNull( $tab );
			return;
		}

		$this->assertNotNull( $tab );
		$this->assertSame( 4, substr_count( $tab['content'], '<li>' ) );
		$this->assertStringContainsString( Petsync_Getting_Started::FORUM_URL, $screen->get_help_sidebar() );
	}

	public function test_a_help_sidebar_already_there_is_kept(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-vcps_pet' );
		$screen = get_current_screen();
		$screen->set_help_sidebar( '<p>Theirs</p>' );

		( new Petsync_Getting_Started() )->add_help( $screen );

		$this->assertSame( '<p>Theirs</p>', $screen->get_help_sidebar() );
	}

	// ── Kennel Cards' prompt for the shelter's details ───────────────────────

	private function shelter_details_notice(): string {
		ob_start();
		( new ReflectionMethod( Petsync_Kennel_Cards::class, 'render_shelter_details_notice' ) )
			->invoke( new Petsync_Kennel_Cards() );
		return (string) ob_get_clean();
	}

	public function test_the_kennel_cards_prompt_links_to_shelter_details_wherever_it_is(): void {
		$this->log_in_as( 'administrator' );

		$this->assertStringContainsString( 'page=shelterkit-profile', $this->shelter_details_notice() );
	}

	public function test_the_kennel_cards_prompt_does_not_link_pet_staff_to_a_screen_they_cannot_open(): void {
		$this->log_in_as( \Petsync\Core\Capabilities::ROLE );

		$html = $this->shelter_details_notice();

		$this->assertStringNotContainsString( '<a', $html );
		$this->assertStringContainsString( 'An administrator can add them', $html );
	}
}
