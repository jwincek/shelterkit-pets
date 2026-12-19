<?php
/**
 * A Help tab for each of the plugin's screens, and the screen fixes found
 * while writing them.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Capabilities;
use Petsync_Help;
use Petsync_Kennel_Cards;
use Petsync_Sync_Log;
use ReflectionMethod;
use ShelterKit_Profile;
use WP_Screen;

final class HelpTest extends PetTestCase {

	/**
	 * The admin menu globals add_submenu_page() fills, saved in set_up.
	 *
	 * @var array<string, mixed>
	 */
	private array $menu_globals = array();

	private const MENU_GLOBALS = array( '_parent_pages', 'submenu', '_registered_pages', '_wp_submenu_nopriv', '_wp_real_parent_file' );

	private const PARENT = 'edit.php?post_type=vcps_pet';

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
	}

	public function tear_down(): void {
		foreach ( $this->menu_globals as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		set_current_screen( 'front' );
		unset( $_POST['petsync_set_preview_pet'], $_POST['petsync_preview_pet'], $_REQUEST['_wpnonce'] );
		delete_option( \Petsync\Core\Editor_Preview::OPTION );
		Petsync_Sync_Log::clear();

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
		( new \Petsync\Export\Admin() )->register_page();
		( new \Petsync_Admin() )->add_menu();
		( new Petsync_Kennel_Cards() )->register_page();
		ShelterKit_Profile::register_settings_page();
	}

	/**
	 * The screen's Help tabs, as the screen would show them.
	 *
	 * @param string $id Screen ID.
	 * @return array<string, array<string, mixed>> Tab ID => tab, in order.
	 */
	private function tabs_on( string $id ): array {
		set_current_screen( $id );
		$screen = get_current_screen();
		// WP_Screen::get() keeps one object per screen ID for the whole run,
		// tabs included, so an earlier test's tabs would still be on it.
		$screen->remove_help_tabs();

		( new Petsync_Help() )->add_tabs( $screen );

		return $screen->get_help_tabs();
	}

	private function tab( string $screen, string $tab ): string {
		$tabs = $this->tabs_on( $screen );
		$this->assertArrayHasKey( 'shelterkit-pets-' . $tab, $tabs, "{$screen} has the {$tab} tab" );

		return (string) $tabs[ 'shelterkit-pets-' . $tab ]['content'];
	}

	// ── Which screens ────────────────────────────────────────────────────────

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function screens(): array {
		return array(
			'Pets list'    => array( 'edit-vcps_pet', 'pets' ),
			'Statuses'     => array( 'edit-vcps_pet_status', 'statuses' ),
			'Kennel Cards' => array( 'vcps_pet_page_petsync-kennel-cards', 'kennel-cards' ),
			'Import'       => array( 'vcps_pet_page_shelterkit-pets-import', 'import' ),
			'Export'       => array( 'vcps_pet_page_shelterkit-pets-export', 'export' ),
			'Settings'     => array( 'vcps_pet_page_shelterkit-pets', 'petstablished' ),
			'Sync Log'     => array( 'vcps_pet_page_shelterkit-pets-log', 'sync-log' ),
		);
	}

	/**
	 * @dataProvider screens
	 *
	 * @param string $id  Screen ID.
	 * @param string $tab Tab ID, without the prefix.
	 */
	public function test_each_screen_has_its_own_tab( string $id, string $tab ): void {
		$this->log_in_as( 'administrator' );

		$content = $this->tab( $id, $tab );

		$this->assertStringStartsWith( '<p>', $content );
		$this->assertStringNotContainsString( '<p></p>', $content, 'a paragraph that does not apply is left out' );
	}

	/**
	 * The block editor shows no Help tabs, so the pet editor gets none.
	 *
	 * @return array<string, array{string}>
	 */
	public static function other_screens(): array {
		return array(
			'a pet'         => array( 'vcps_pet' ),
			'Posts'         => array( 'edit-post' ),
			'the Dashboard' => array( 'dashboard' ),
		);
	}

	/**
	 * @dataProvider other_screens
	 *
	 * @param string $id Screen ID.
	 */
	public function test_other_screens_get_no_tab( string $id ): void {
		$this->log_in_as( 'administrator' );

		$this->assertSame( array(), $this->tabs_on( $id ) );
	}

	/**
	 * The guard on this class: a screen added under Pets without a tab here
	 * fails. Shelter Details is not one of them: since profile 1.5.0 it sits
	 * at Settings → Shelter Details, shared by every ShelterKit plugin.
	 */
	public function test_every_screen_under_pets_has_a_tab(): void {
		$this->log_in_as( 'administrator' );

		$pages = wp_list_pluck( $GLOBALS['submenu'][ self::PARENT ] ?? array(), 2 );
		$this->assertNotContains( \Petsync_Getting_Started::SHELTER_DETAILS_PAGE, $pages, 'Shelter Details belongs under Settings' );

		$this->assertNotEmpty( $pages );
		foreach ( $pages as $slug ) {
			$this->assertContains( 'vcps_pet_page_' . $slug, Petsync_Help::screen_ids(), "Pets → {$slug} has no Help tab" );
		}
	}

	public function test_the_screens_tab_comes_before_getting_started(): void {
		$this->log_in_as( 'administrator' );
		set_current_screen( 'edit-vcps_pet' );
		$screen = get_current_screen();
		$screen->remove_help_tabs();

		( new \Petsync_Getting_Started() )->add_help( $screen );
		( new Petsync_Help() )->add_tabs( $screen );

		$this->assertSame(
			array( 'shelterkit-pets-pets', 'shelterkit-pets-getting-started' ),
			array_keys( $screen->get_help_tabs() )
		);
	}

	// ── What each reader is told ─────────────────────────────────────────────

	public function test_a_renamed_status_is_called_by_its_new_name(): void {
		$this->log_in_as( 'administrator' );
		$term = get_term_by( 'slug', 'available', 'vcps_pet_status' );
		wp_update_term( $term->term_id, 'vcps_pet_status', array( 'name' => 'Ready for a home' ) );

		$this->assertStringContainsString( '<strong>Ready for a home</strong>', $this->tab( 'edit-vcps_pet', 'pets' ) );
	}

	public function test_the_statuses_tab_names_the_slugs_the_plugin_relies_on(): void {
		$this->log_in_as( 'administrator' );

		$content = $this->tab( 'edit-vcps_pet_status', 'statuses' );

		foreach ( array( 'available', 'pending', 'hold', 'adopted' ) as $slug ) {
			$this->assertStringContainsString( "<code>{$slug}</code>", $content );
		}
	}

	public function test_petstablished_is_mentioned_only_on_a_site_that_syncs(): void {
		$this->log_in_as( 'administrator' );

		$this->assertStringNotContainsString( 'Petstablished', $this->tab( 'edit-vcps_pet', 'pets' ) );
		$this->assertStringNotContainsString( 'Petstablished', $this->tab( 'edit-vcps_pet_status', 'statuses' ) );

		$this->make_synced_pet();

		$this->assertStringContainsString( 'Petstablished', $this->tab( 'edit-vcps_pet', 'pets' ) );
		$this->assertStringContainsString( 'Petstablished', $this->tab( 'edit-vcps_pet_status', 'statuses' ) );
	}

	public function test_an_administrator_gets_links_to_the_screens_named(): void {
		$this->log_in_as( 'administrator' );
		$this->make_synced_pet();

		$this->assertStringContainsString( 'edit-tags.php?taxonomy=vcps_pet_status', $this->tab( 'edit-vcps_pet', 'pets' ) );
		$this->assertStringContainsString( 'page=shelterkit-pets#', $this->tab( 'edit-vcps_pet_status', 'statuses' ) );
		$this->assertStringContainsString( 'page=shelterkit-pets-export', $this->tab( 'vcps_pet_page_shelterkit-pets-import', 'import' ) );
		$this->assertStringContainsString( 'page=shelterkit-pets-log', $this->tab( 'vcps_pet_page_shelterkit-pets', 'petstablished' ) );
	}

	public function test_pet_staff_are_not_linked_to_settings(): void {
		$this->log_in_as( Capabilities::ROLE );
		$this->make_synced_pet();

		$content = $this->tab( 'edit-vcps_pet_status', 'statuses' );

		$this->assertStringContainsString( 'Pets → Settings', $content, 'named' );
		$this->assertStringNotContainsString( 'page=shelterkit-pets', $content, 'not linked' );
	}

	public function test_pet_staff_get_no_card_design_tab(): void {
		$this->log_in_as( Capabilities::ROLE );

		$tabs = $this->tabs_on( 'vcps_pet_page_petsync-kennel-cards' );

		$this->assertArrayHasKey( 'shelterkit-pets-kennel-cards', $tabs );
		$this->assertArrayNotHasKey( 'shelterkit-pets-kennel-card-design', $tabs );
		$this->assertStringContainsString( 'An administrator can change it', $tabs['shelterkit-pets-kennel-cards']['content'] );
	}

	public function test_an_administrator_gets_the_card_design_tab_naming_the_blocks(): void {
		$this->log_in_as( 'administrator' );

		$content = $this->tab( 'vcps_pet_page_petsync-kennel-cards', 'kennel-card-design' );

		$this->assertStringContainsString( '<strong>Pet Health</strong>', $content );
		$this->assertStringContainsString( '<strong>Pet Listing Grid</strong>', $content );
		$this->assertStringNotContainsString( 'An administrator can change it', $this->tab( 'vcps_pet_page_petsync-kennel-cards', 'kennel-cards' ) );
	}

	public function test_the_sync_log_tab_gives_the_stale_pet_threshold(): void {
		$this->log_in_as( 'administrator' );

		$this->assertStringContainsString( 'for over 7 days', $this->tab( 'vcps_pet_page_shelterkit-pets-log', 'sync-log' ) );
	}

	// ── Kennel Cards: the design controls ────────────────────────────────────

	private function kennel_cards_screen(): string {
		$this->make_manual_pet( array( 'post_title' => 'Clementine' ) );

		ob_start();
		( new Petsync_Kennel_Cards() )->render_page();
		return (string) ob_get_clean();
	}

	public function test_pet_staff_are_not_offered_the_card_design(): void {
		$this->log_in_as( Capabilities::ROLE );

		$html = $this->kennel_cards_screen();

		$this->assertStringNotContainsString( 'Edit card design', $html );
		$this->assertStringNotContainsString( 'site-editor.php', $html );
		$this->assertStringNotContainsString( 'petsync_preview_pet', $html );
		$this->assertStringContainsString( 'which an administrator can change', $html );
	}

	public function test_an_administrator_is_offered_the_card_design(): void {
		$this->log_in_as( 'administrator' );

		$html = $this->kennel_cards_screen();

		$this->assertStringContainsString( 'Edit card design', $html );
		$this->assertStringContainsString( 'petsync_preview_pet', $html );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function preview_choosers(): array {
		return array(
			'an administrator' => array( 'administrator', true ),
			'Pet Staff'        => array( Capabilities::ROLE, false ),
		);
	}

	/**
	 * @dataProvider preview_choosers
	 *
	 * @param string $role  Role.
	 * @param bool   $saved Whether the choice is stored.
	 */
	public function test_only_someone_who_can_edit_the_design_chooses_its_pet( string $role, bool $saved ): void {
		$this->log_in_as( $role );
		$pet = $this->make_manual_pet();

		$_POST['petsync_set_preview_pet'] = '1';
		$_POST['petsync_preview_pet']     = (string) $pet;
		$_REQUEST['_wpnonce']             = wp_create_nonce( 'petsync_preview_pet' );

		( new ReflectionMethod( Petsync_Kennel_Cards::class, 'maybe_save_preview_pet' ) )->invoke( new Petsync_Kennel_Cards() );

		$this->assertSame( $saved ? $pet : 0, (int) get_option( \Petsync\Core\Editor_Preview::OPTION, 0 ) );
	}

	// ── Sync Log: words, not stored values ───────────────────────────────────

	public function test_the_sync_log_names_triggers_and_outcomes_in_words(): void {
		$this->log_in_as( 'administrator' );
		Petsync_Sync_Log::record(
			Petsync_Sync_Log::build_entry(
				time() - 60,
				time(),
				'cron',
				'partial',
				array(
					'created'   => 2,
					'updated'   => 3,
					'unchanged' => 4,
					'removed'   => 1,
					'errors'    => 1,
				),
				array( 'Photo for Biscuit could not be downloaded.' )
			)
		);

		ob_start();
		( new \Petsync_Admin() )->render_sync_log_page();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/>\s*Scheduled\s*</', $html );
		$this->assertMatchesRegularExpression( '/>\s*Partial\s*</', $html );
		$this->assertStringContainsString( 'Created 2 · Updated 3 · Unchanged 4 · Removed 1 · Errors 1', $html );
		$this->assertDoesNotMatchRegularExpression( '/>\s*(cron|partial)\s*</', $html, 'not the stored value' );
	}
}
