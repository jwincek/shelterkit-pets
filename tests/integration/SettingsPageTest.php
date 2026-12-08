<?php
/**
 * Pets → Settings: what is on it, and where (#159).
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Admin;

final class SettingsPageTest extends PetTestCase {

	/**
	 * The Settings API globals, saved in set_up.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved = array();

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/options.php';

		foreach ( array( 'wp_settings_sections', 'wp_settings_fields', 'wp_settings_errors' ) as $name ) {
			$this->saved[ $name ] = $GLOBALS[ $name ] ?? null;
			$GLOBALS[ $name ]     = array();
		}

		delete_option( Petsync_Admin::OPTION_NAME );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		( new Petsync_Admin() )->register_settings();
	}

	public function tear_down(): void {
		foreach ( $this->saved as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		delete_option( Petsync_Admin::OPTION_NAME );

		parent::tear_down();
	}

	private function page(): string {
		ob_start();
		( new Petsync_Admin() )->render_settings_page();
		return (string) ob_get_clean();
	}

	public function test_general_comes_first_then_petstablished(): void {
		global $wp_settings_sections;

		$this->assertSame( array( 'general', 'petstablished' ), array_keys( $wp_settings_sections[ Petsync_Admin::PAGE_SLUG ] ) );
	}

	/**
	 * A shelter that adds its own pets finds the data-removal switch without
	 * going through a platform's settings.
	 */
	public function test_each_setting_is_in_its_section(): void {
		global $wp_settings_fields;

		$fields = $wp_settings_fields[ Petsync_Admin::PAGE_SLUG ];

		$this->assertSame( array( 'delete_data_on_uninstall' ), array_keys( $fields['general'] ) );
		$this->assertSame(
			array( 'public_key', 'auto_sync', 'sync_interval', 'batch_size', 'sync_species', 'public_statuses' ),
			array_keys( $fields['petstablished'] )
		);
		$this->assertSame( 'Publish synced pets with these statuses', $fields['petstablished']['public_statuses']['title'], 'it never governed pets added by hand' );
	}

	public function test_each_section_can_be_linked_to(): void {
		$html = $this->page();

		$this->assertStringContainsString( '<h1>Settings</h1>', $html );
		$this->assertStringContainsString( 'id="petsync-settings-general"', $html );
		$this->assertStringContainsString( 'id="' . Petsync_Admin::PETSTABLISHED_SECTION . '"', $html );
		$this->assertLessThan(
			strpos( $html, 'name="petsync_settings[public_key]"' ),
			strpos( $html, 'id="' . Petsync_Admin::PETSTABLISHED_SECTION . '"' ),
			'the key is inside the Petstablished section'
		);
	}

	public function test_a_save_says_so(): void {
		add_settings_error( 'general', 'settings_updated', 'Settings saved.', 'success' );

		$this->assertStringContainsString( 'Settings saved.', $this->page() );
	}

	/**
	 * Without a key there is nothing to sync, and on the only Settings screen
	 * a red "enter your key" read as an error to every shelter without one.
	 */
	public function test_sync_status_waits_for_a_key(): void {
		$html = $this->page();

		$this->assertStringNotContainsString( 'id="sync-button"', $html );
		$this->assertStringNotContainsString( 'Please enter your Public Key', $html );
	}

	public function test_sync_status_and_sync_now_once_there_is_a_key(): void {
		update_option( Petsync_Admin::OPTION_NAME, array( 'public_key' => 'pk_test' ) );

		$html = $this->page();

		$this->assertStringContainsString( 'id="sync-button"', $html );
		$this->assertStringNotContainsString( 'disabled', substr( $html, (int) strpos( $html, 'id="sync-button"' ), 80 ) );
	}
}
