<?php
/**
 * Migration 16: the "Search engines" setting moves to Shelter Details.
 *
 * Before 3.5.0 Pets described the site as an AnimalShelter itself, from a
 * checkbox it added to the Shelter Details screen, stored as
 * `animal_shelter_schema` in petsync_settings. Since profile 1.7.0 the copy of
 * Shelter Details that loads does it, from its own option, on every site with
 * a ShelterKit plugin (shelterkit-profile#13). A site that had it on must keep
 * it on, and Pets must no longer carry a copy the profile would step aside for.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Admin;
use ShelterKit_Profile_Schema;

final class StructuredDataMigrationTest extends PetTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( ShelterKit_Profile_Schema::OPTION );
		delete_option( 'petsync_settings' );
	}

	public function tear_down(): void {
		delete_option( ShelterKit_Profile_Schema::OPTION );
		delete_option( 'petsync_settings' );
		parent::tear_down();
	}

	private function had_it( $value ): void {
		update_option(
			'petsync_settings',
			array(
				'auto_sync'             => false,
				'animal_shelter_schema' => $value,
			)
		);
	}

	public function test_the_profiles_option_is_the_one_pets_carries_to(): void {
		$this->assertSame( 'shelterkit_structured_data', ShelterKit_Profile_Schema::OPTION, 'the migration writes this name directly' );
	}

	public function test_a_site_that_had_it_on_keeps_it_on(): void {
		$this->had_it( true );

		Petsync_Admin::carry_structured_data_setting_over();

		$this->assertSame( '1', get_option( ShelterKit_Profile_Schema::OPTION ) );
		$this->assertTrue( ShelterKit_Profile_Schema::is_enabled() );
		$this->assertSame( 'own', ShelterKit_Profile_Schema::mode(), 'with no SEO plugin, Shelter Details prints the description itself' );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function nothing_to_carry(): array {
		return array(
			'switched off'     => array( array( 'animal_shelter_schema' => false ) ),
			'never set'        => array( array( 'auto_sync' => true ) ),
			'no Pets settings' => array( null ),
			'not an array'     => array( 'garbage' ),
		);
	}

	/**
	 * @dataProvider nothing_to_carry
	 * @param mixed $settings What petsync_settings holds, or null for nothing.
	 */
	public function test_off_is_the_default_so_nothing_is_written( $settings ): void {
		if ( null !== $settings ) {
			update_option( 'petsync_settings', $settings );
		}

		Petsync_Admin::carry_structured_data_setting_over();

		$this->assertSame( 'absent', get_option( ShelterKit_Profile_Schema::OPTION, 'absent' ) );
	}

	public function test_a_choice_made_on_the_profiles_own_checkbox_stays(): void {
		$this->had_it( true );
		update_option( ShelterKit_Profile_Schema::OPTION, '' );

		Petsync_Admin::carry_structured_data_setting_over();

		$this->assertSame( '', get_option( ShelterKit_Profile_Schema::OPTION ) );
	}

	public function test_running_it_again_does_not_undo_a_later_choice(): void {
		$this->had_it( true );
		Petsync_Admin::carry_structured_data_setting_over();
		update_option( ShelterKit_Profile_Schema::OPTION, '' );

		Petsync_Admin::carry_structured_data_setting_over();

		$this->assertSame( '', get_option( ShelterKit_Profile_Schema::OPTION ) );
	}

	public function test_the_old_key_stays_for_a_rollback(): void {
		$this->had_it( true );

		Petsync_Admin::carry_structured_data_setting_over();

		$this->assertTrue( get_option( 'petsync_settings' )['animal_shelter_schema'] );
	}

	public function test_the_rail_runs_it_on_a_site_at_15(): void {
		update_option( 'petsync_db_version', 15, true );
		$this->had_it( true );

		$result = petsync_run_migrations();

		$this->assertSame( range( 16, PETSYNC_DB_VERSION ), $result['ran'] );
		$this->assertSame( PETSYNC_DB_VERSION, (int) get_option( 'petsync_db_version' ) );
		$this->assertSame( '1', get_option( ShelterKit_Profile_Schema::OPTION ) );
	}

	/**
	 * While Pets carried its own copy, Shelter Details stepped aside for it.
	 */
	public function test_pets_no_longer_carries_a_copy_of_its_own(): void {
		$this->assertFalse( class_exists( 'Petsync\\Schema\\Animal_Shelter' ) );
		$this->assertFalse( ShelterKit_Profile_Schema::older_copy_active() );
		$this->assertFalse( function_exists( 'petsync_render_schema_setting' ) );
	}

	public function test_the_shelter_details_screen_shows_one_search_engines_checkbox(): void {
		ob_start();
		do_action( 'shelterkit_profile_settings' );
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'Describe this site as an animal shelter in its structured data' ) );
		$this->assertStringNotContainsString( 'petsync_schema_enabled', $html, "Pets' own field is gone" );
	}
}
