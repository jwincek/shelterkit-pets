<?php
/**
 * Deleting the plugin, run for real.
 *
 * uninstall.php runs with the plugin NOT loaded, so neither the pet post type
 * nor any pet_* taxonomy is registered while it works. A test suite never sees
 * that on its own: the plugin registers them at init and they stay registered
 * for the whole run. run_uninstall() takes them away for the duration, or a
 * pass here would say nothing about a real uninstall.
 *
 * Before this, the only uninstall test read the file as text, and the file had
 * a defect that reading could not see: Kennel Cards wrote the editor-preview
 * option and nothing deleted it.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Capabilities;
use Petsync\Core\CPT_Registry;
use Petsync\Core\Editor_Preview;

final class UninstallTest extends PetTestCase {

	/**
	 * Everything the destructive tier promises to remove is gone, and the two
	 * things it deliberately keeps are not.
	 */
	public function test_opting_in_removes_what_it_says_and_keeps_what_it_says(): void {
		$this->opt_in( true );

		$manual = $this->make_manual_pet();
		$synced = $this->make_synced_pet();
		wp_set_object_terms( $manual, 'Uninstall Beagle', 'vcps_pet_breed' );

		// Statuses 'any' does not include. A clean-install uninstall left both.
		$trashed   = $this->make_manual_pet( array( 'post_status' => 'trash' ) );
		$abandoned = $this->make_manual_pet( array( 'post_status' => 'auto-draft' ) );
		$this->assertNotFalse( get_option( 'default_term_vcps_pet_status' ), 'vcps_pet_status declares a default term, so core has written this' );

		$photo = self::factory()->attachment->create_object(
			'uninstall-photo.jpg',
			$synced,
			array( 'post_mime_type' => 'image/jpeg' )
		);
		set_post_thumbnail( $synced, $photo );

		update_option( Editor_Preview::OPTION, $manual );
		update_option( 'petsync_last_sync', time() );
		update_option( 'petsync_db_version', PETSYNC_DB_VERSION );
		update_option( 'shelterkit_organization', array( 'name' => 'Shared Shelter' ) );
		update_option( 'shelterkit_structured_data', '1' );

		$user = self::factory()->user->create();
		update_user_meta( $user, '_pet_favorites', array( $manual ) );
		update_user_meta( $user, \Petsync_Getting_Started::DISMISSED_META, 1 );
		update_user_meta( $user, \Petsync_Whats_New::DISMISSED_META, '3.2.0' );
		\Petsync_Whats_New::record_new_install();

		// A customised kennel card.
		$parts = array(
			$this->make_customised_part( \Petsync_Templates::THEME_NAMESPACE ),
		);

		// Read while nothing is registered: re-registering vcps_pet_status afterwards
		// makes core write its default-term option all over again.
		$default_term = $this->run_uninstall( static fn() => get_option( 'default_term_vcps_pet_status' ) );

		$this->assertNull( get_post( $manual ), 'a hand-entered pet is deleted too' );
		$this->assertNull( get_post( $synced ) );
		$this->assertNull( get_post( $trashed ), 'a trashed pet is still a pet' );
		$this->assertNull( get_post( $abandoned ), 'and so is the auto-draft Add New leaves behind' );
		$this->assertFalse( $default_term, "core's default-term option outlived its taxonomy" );
		$this->assertNull( term_exists( 'Uninstall Beagle', 'vcps_pet_breed' ), 'terms are deleted although the taxonomy was unregistered' );

		$this->assertFalse( get_option( 'petsync_settings' ) );
		$this->assertFalse( get_option( 'petsync_last_sync' ) );
		$this->assertFalse( get_option( 'petsync_db_version' ) );
		$this->assertFalse( get_option( Editor_Preview::OPTION ), 'the preview pet is plugin state like any other' );

		$this->assertSame( '', get_user_meta( $user, '_pet_favorites', true ) );
		$this->assertSame( '', get_user_meta( $user, \Petsync_Getting_Started::DISMISSED_META, true ), 'the next steps dismissal' );
		$this->assertSame( '', get_user_meta( $user, \Petsync_Whats_New::DISMISSED_META, true ), "the What's new dismissal" );
		$this->assertFalse( get_option( \Petsync_Whats_New::OPTION ), 'the versions the site has run' );

		foreach ( $parts as $part ) {
			$this->assertNull( get_post( $part ), 'Site Editor customisations go' );
		}
		$this->assertFalse( get_term_by( 'name', \Petsync_Templates::THEME_NAMESPACE, 'wp_theme' ) );

		$this->assertSame(
			array( 'name' => 'Shared Shelter' ),
			get_option( 'shelterkit_organization' ),
			'the shelter profile is shared with the other ShelterKit plugins'
		);
		$this->assertSame( '1', get_option( 'shelterkit_structured_data' ), 'so is its "Search engines" setting' );

		// Core re-parents a deleted post's attachments with a raw UPDATE and
		// leaves the post cache alone, so read the row rather than the cache.
		clean_post_cache( $photo );
		$kept = get_post( $photo );
		$this->assertNotNull( $kept, 'photos stay in the Media Library, as the readme says' );
		$this->assertSame( 0, (int) $kept->post_parent, 'and are left unattached' );
	}

	/**
	 * The default keeps all data, so delete-and-reinstall loses nothing, but the
	 * schedule and transients go regardless.
	 */
	public function test_by_default_only_ephemeral_state_is_removed(): void {
		$this->opt_in( false );

		$pet = $this->make_manual_pet();
		update_option( Editor_Preview::OPTION, $pet );
		\Petsync_Whats_New::record_new_install();
		set_transient( 'petsync_sync_session', array( 'total' => 3 ), HOUR_IN_SECONDS );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'petsync_scheduled_sync' );

		$this->run_uninstall();

		$this->assertNotNull( get_post( $pet ) );
		$this->assertNotFalse( get_option( 'petsync_settings' ) );
		$this->assertSame( $pet, (int) get_option( Editor_Preview::OPTION ) );
		$this->assertNotFalse( get_option( \Petsync_Whats_New::OPTION ), 'a reinstall is not a new install' );

		$this->assertFalse( get_transient( 'petsync_sync_session' ) );
		$this->assertFalse( wp_next_scheduled( 'petsync_scheduled_sync' ) );
	}

	/**
	 * Who could work with pets goes with the pets: on the destructive tier
	 * only, so a reinstall that kept the data keeps everyone's access too.
	 */
	public function test_the_pet_permissions_go_only_with_the_data(): void {
		global $wpdb;

		// Read inside the run: run_uninstall() puts the roles back afterwards.
		$state = static function () use ( $wpdb ): array {
			$held = array();
			foreach ( wp_roles()->role_objects as $name => $role ) {
				foreach ( Capabilities::all() as $cap ) {
					if ( $role->has_cap( $cap ) ) {
						$held[] = "$name:$cap";
					}
				}
			}

			return array(
				'role'   => null !== get_role( Capabilities::ROLE ),
				'stored' => array_key_exists( Capabilities::ROLE, (array) get_option( $wpdb->prefix . 'user_roles' ) ),
				'held'   => $held,
			);
		};

		$this->opt_in( false );
		$kept = $this->run_uninstall( $state );
		$this->assertTrue( $kept['role'], 'the default keeps the Pet Staff role' );
		$this->assertContains( 'editor:' . Capabilities::EDIT_OTHERS_PETS, $kept['held'], 'and the pet permissions' );

		$this->opt_in( true );
		$gone = $this->run_uninstall( $state );
		$this->assertFalse( $gone['role'], 'opting in removes the Pet Staff role' );
		$this->assertFalse( $gone['stored'], 'from the database, not only from memory' );
		$this->assertSame( array(), $gone['held'], 'and every pet permission from every role' );
	}

	/**
	 * The pet taxonomies were named pet_* before 2.0. On any site this version
	 * runs on, a pet_* taxonomy is another plugin's, active or not, and
	 * deleting this plugin must leave its terms.
	 */
	public function test_another_plugins_pet_taxonomy_keeps_its_terms(): void {
		$this->opt_in( true );

		// An inactive plugin's: nothing registers it during the uninstall.
		register_taxonomy( 'pet_breed', 'post' );
		wp_set_object_terms( self::factory()->post->create(), 'their-beagle', 'pet_breed' );
		unregister_taxonomy( 'pet_breed' );

		update_option( 'petsync_db_version', PETSYNC_DB_VERSION );
		$this->run_uninstall();

		$this->assertSame( 1, $this->rows( 'pet_breed' ), "another plugin's terms stay" );
	}

	public function test_an_active_plugins_pet_taxonomy_keeps_its_terms(): void {
		$this->opt_in( true );
		register_taxonomy( 'pet_breed', 'post' );

		try {
			wp_set_object_terms( self::factory()->post->create(), 'their-beagle', 'pet_breed' );
			$this->run_uninstall();

			$this->assertSame( 1, $this->rows( 'pet_breed' ) );
		} finally {
			unregister_taxonomy( 'pet_breed' );
		}
	}

	private function rows( string $taxonomy ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the terms of a taxonomy nothing has registered.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) );
	}

	private function opt_in( bool $delete ): void {
		update_option(
			'petsync_settings',
			array_merge( \Petsync_Admin::get_settings(), array( 'delete_data_on_uninstall' => $delete ) )
		);
	}

	private function make_customised_part( string $theme ): int {
		$part = self::factory()->post->create(
			array(
				'post_type'   => 'wp_template_part',
				'post_name'   => 'kennel-card',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $part, $theme, 'wp_theme' );

		return $part;
	}

	/**
	 * Run uninstall.php as WordPress does: with nothing of this plugin's
	 * registered. Registrations come back from the plugin's own registry
	 * afterwards, exactly as PetTestCase::set_up() rebuilds them.
	 *
	 * @param callable|null $inspect Called after the uninstall and before
	 *                               anything is re-registered; its result is
	 *                               returned.
	 * @return mixed
	 */
	private function run_uninstall( ?callable $inspect = null ): mixed {
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'shelterkit-pets/shelterkit-pets.php' );

		$taxonomies = get_object_taxonomies( 'vcps_pet' );
		foreach ( $taxonomies as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}
		unregister_post_type( 'vcps_pet' );

		try {
			// The file calls petsync_uninstall() itself, and can only be loaded once.
			if ( function_exists( 'petsync_uninstall' ) ) {
				petsync_uninstall();
			} else {
				require PETSYNC_DIR . 'uninstall.php';
			}

			return $inspect ? $inspect() : null;
		} finally {
			CPT_Registry::register_post_types();
			CPT_Registry::register_taxonomies();
			CPT_Registry::register_meta();

			// The roles live in memory as well as in the database, and the
			// rollback after each test restores only the database. Every later
			// test would otherwise run with no pet permissions at all.
			Capabilities::install();
		}
	}
}
