<?php
/**
 * Pets have permissions of their own, and the Pet Staff role holds them.
 *
 * Two promises are tested here. Nobody's access changes on upgrade: each role
 * gets the pet permissions matching the post permissions it holds. And the
 * Pet Staff role can do all the pet work without being able to touch the rest
 * of the site, which is the point of it.
 *
 * The roles live in memory as well as in the database, and the rollback after
 * each test restores only the database. A test that changes a role puts it
 * back itself.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Capabilities;
use WP_REST_Request;

final class CapabilitiesTest extends PetTestCase {

	public function tear_down(): void {
		// Whatever a test took away, back as it was.
		Capabilities::install();
		parent::tear_down();
	}

	// ── The post type ────────────────────────────────────────────────────────

	public function test_pets_ask_for_pet_permissions_not_post_permissions(): void {
		$type = get_post_type_object( 'vcps_pet' );

		$this->assertTrue( $type->map_meta_cap, 'without it, edit_post on a pet would be checked against no one' );

		foreach ( Capabilities::from_posts() as $post_cap => $pet_cap ) {
			$this->assertSame( $pet_cap, $type->cap->{$post_cap} );
		}

		$this->assertSame( 'edit_' . Capabilities::TYPE[0], $type->cap->edit_post, 'config/post-types.json must match Capabilities::TYPE' );
		$this->assertSame( Capabilities::EDIT_PETS, $type->cap->create_posts );
	}

	public function test_the_pet_categories_follow_the_pet_permissions(): void {
		foreach ( get_object_taxonomies( 'vcps_pet', 'objects' ) as $taxonomy ) {
			$this->assertSame( Capabilities::EDIT_OTHERS_PETS, $taxonomy->cap->manage_terms, $taxonomy->name );
			$this->assertSame( Capabilities::EDIT_OTHERS_PETS, $taxonomy->cap->edit_terms, $taxonomy->name );
			$this->assertSame( Capabilities::EDIT_OTHERS_PETS, $taxonomy->cap->delete_terms, $taxonomy->name );
			$this->assertSame( Capabilities::EDIT_PETS, $taxonomy->cap->assign_terms, $taxonomy->name );
		}
	}

	// ── Nobody's access changes ──────────────────────────────────────────────

	public function test_every_role_has_the_pet_access_its_post_access_gave(): void {
		foreach ( wp_roles()->role_objects as $name => $role ) {
			if ( Capabilities::ROLE === $name ) {
				continue;
			}
			foreach ( Capabilities::from_posts() as $post_cap => $pet_cap ) {
				$this->assertSame( $role->has_cap( $post_cap ), $role->has_cap( $pet_cap ), "$name: $pet_cap" );
			}
		}

		// The same, spelled out for the roles people know.
		$this->assertSame( Capabilities::all(), $this->pet_caps( 'administrator' ) );
		$this->assertSame( Capabilities::all(), $this->pet_caps( 'editor' ) );
		$this->assertSame(
			array( 'edit_vcps_pets', 'edit_published_vcps_pets', 'publish_vcps_pets', 'delete_vcps_pets', 'delete_published_vcps_pets' ),
			$this->pet_caps( 'author' )
		);
		$this->assertSame( array( 'edit_vcps_pets', 'delete_vcps_pets' ), $this->pet_caps( 'contributor' ) );
		$this->assertSame( array(), $this->pet_caps( 'subscriber' ) );
	}

	/**
	 * Migration 13 on a site updating from 3.0, whose roles have post
	 * permissions only. A role another plugin or a role editor added is
	 * covered the same way as WordPress's own.
	 */
	public function test_updating_from_3_0_gives_every_role_its_pet_access(): void {
		Capabilities::uninstall();
		add_role(
			'shelter_volunteer',
			'Shelter Volunteer',
			array(
				'read'       => true,
				'edit_posts' => true,
			)
		);

		try {
			update_option( 'petsync_db_version', 12, true );
			$this->make_manual_pet();

			$result = petsync_run_migrations();

			$this->assertContains( 13, $result['ran'] );
			$this->assertSame( PETSYNC_DB_VERSION, (int) get_option( 'petsync_db_version' ) );
			$this->assertSame( Capabilities::all(), $this->pet_caps( 'editor' ) );
			$this->assertSame( array( 'edit_vcps_pets' ), $this->pet_caps( 'shelter_volunteer' ) );
			$this->assertNotNull( get_role( Capabilities::ROLE ), 'the Pet Staff role is added on update too' );
		} finally {
			remove_role( 'shelter_volunteer' );
		}
	}

	public function test_running_it_again_changes_nothing(): void {
		Capabilities::install();
		$before = wp_roles()->roles;

		Capabilities::install();
		$this->assertSame( $before, wp_roles()->roles );

		// A Pet Staff role someone changed in a role editor stays changed.
		get_role( Capabilities::ROLE )->remove_cap( 'upload_files' );
		try {
			Capabilities::install();
			$this->assertFalse( get_role( Capabilities::ROLE )->has_cap( 'upload_files' ) );
		} finally {
			get_role( Capabilities::ROLE )->add_cap( 'upload_files' );
		}
	}

	/**
	 * A new site gets the permissions when the plugin is activated, which is
	 * the only time it gets them: a site that took a pet permission away from
	 * a role must not see it come back when the plugin is reactivated.
	 */
	public function test_activation_gives_a_new_site_its_permissions_once(): void {
		$activate = 'activate_' . plugin_basename( PETSYNC_FILE );

		Capabilities::uninstall();
		delete_option( 'petsync_db_version' );
		do_action( $activate );

		$this->assertNotNull( get_role( Capabilities::ROLE ) );
		$this->assertSame( Capabilities::all(), $this->pet_caps( 'administrator' ) );

		get_role( 'author' )->remove_cap( 'publish_vcps_pets' );
		do_action( $activate );
		$this->assertFalse( get_role( 'author' )->has_cap( 'publish_vcps_pets' ), 'reactivating gave back what the site took away' );

		wp_clear_scheduled_hook( 'petsync_scheduled_sync' );
	}

	// ── Pet Staff ────────────────────────────────────────────────────────────

	public function test_pet_staff_hold_the_pet_permissions_and_nothing_else(): void {
		$expected = array_merge( array( 'read', 'upload_files' ), Capabilities::all() );
		$held     = array_keys( array_filter( get_role( Capabilities::ROLE )->capabilities ) );

		sort( $expected );
		sort( $held );
		$this->assertSame( $expected, $held );
	}

	/**
	 * Everything the pet screens do, as Pet Staff, on a pet someone else added.
	 */
	public function test_pet_staff_can_do_the_pet_work(): void {
		$pet = $this->make_manual_pet( array( 'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Capabilities::ROLE ) ) );

		$this->assertTrue( current_user_can( 'edit_post', $pet ) );
		$this->assertTrue( current_user_can( 'delete_post', $pet ) );
		$this->assertTrue( current_user_can( Capabilities::EDIT_PETS ), 'the Pets menu and Add New' );
		$this->assertTrue( current_user_can( 'publish_vcps_pets' ) );
		$this->assertTrue( current_user_can( $this->kennel_cards_capability() ), 'Kennel Cards' );

		// The editor saves through REST: fields, and a breed new to the site.
		$breeds = get_taxonomy( 'vcps_pet_breed' )->rest_base;
		$term   = rest_do_request( $this->request( 'POST', "/wp/v2/$breeds", array( 'name' => 'Staff Beagle' ) ) );
		$this->assertSame( 201, $term->get_status(), 'adding a breed' );

		$saved = rest_do_request(
			$this->request(
				'POST',
				$this->pet_route( $pet ),
				array(
					'title' => 'Renamed by Staff',
					'meta'  => array(
						$this->prefix . 'weight'       => '41 lbs',
						$this->prefix . 'microchip_id' => '985141000777777',
					),
					$breeds => array( $term->get_data()['id'] ),
				)
			)
		);
		$this->assertSame( 200, $saved->get_status(), 'saving the pet: ' . wp_json_encode( $saved->get_data() ) );
		$this->assertSame( 'Renamed by Staff', get_the_title( $pet ) );
		$this->assertSame( '41 lbs', get_post_meta( $pet, $this->prefix . 'weight', true ) );
		$this->assertSame( '985141000777777', get_post_meta( $pet, $this->prefix . 'microchip_id', true ), 'staff-only fields are for staff' );
		$this->assertSame( array( 'Staff Beagle' ), wp_get_object_terms( $pet, 'vcps_pet_breed', array( 'fields' => 'names' ) ) );

		// The gallery panel goes through an ability.
		$gallery = wp_get_ability( 'petsync/set-pet-gallery' )->execute(
			array(
				'id'             => $pet,
				'attachment_ids' => array(),
			)
		);
		$this->assertIsArray( $gallery, 'the gallery: ' . ( is_wp_error( $gallery ) ? $gallery->get_error_message() : '' ) );
	}

	public function test_pet_staff_cannot_touch_the_rest_of_the_site(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$post = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Capabilities::ROLE ) ) );

		$this->assertFalse( current_user_can( 'edit_post', $post ) );
		$this->assertFalse( current_user_can( 'edit_post', $page ) );

		$caps = array( 'edit_posts', 'edit_pages', 'manage_categories', 'moderate_comments', 'edit_theme_options', 'list_users', 'import', 'export', 'manage_options' );
		foreach ( $caps as $cap ) {
			$this->assertFalse( current_user_can( $cap ), $cap );
		}
	}

	/**
	 * A status the site keeps off its public pages is still one staff set.
	 */
	public function test_pet_staff_see_every_status(): void {
		wp_insert_term( 'Euthanized', 'vcps_pet_status' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Capabilities::ROLE ) ) );

		$names = wp_list_pluck( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pet_status' ) )->get_data(), 'name' );
		$this->assertContains( 'Euthanized', $names );
	}

	/**
	 * Unchanged from before 3.1.0: an Author works on their own pets only.
	 */
	public function test_an_author_works_on_their_own_pets_only(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$own    = $this->make_manual_pet( array( 'post_author' => $author ) );
		$theirs = $this->make_manual_pet( array( 'post_author' => self::factory()->user->create( array( 'role' => 'author' ) ) ) );
		wp_set_current_user( $author );

		$this->assertTrue( current_user_can( 'edit_post', $own ) );
		$this->assertFalse( current_user_can( 'edit_post', $theirs ) );
		$this->assertFalse( current_user_can( $this->kennel_cards_capability() ) );
		$this->assertTrue( current_user_can( get_taxonomy( 'vcps_pet_breed' )->cap->assign_terms ) );
		$this->assertFalse( current_user_can( get_taxonomy( 'vcps_pet_breed' )->cap->manage_terms ), 'adding breeds was for Editors before, too' );

		$this->assertWPError(
			wp_get_ability( 'petsync/set-pet-gallery' )->execute(
				array(
					'id'             => $theirs,
					'attachment_ids' => array(),
				)
			)
		);
	}

	/**
	 * WooCommerce keeps anyone without edit_posts out of wp-admin, and Pet
	 * Staff have no edit_posts. The filter it asks lets them in.
	 */
	public function test_woocommerce_lets_pet_staff_into_the_admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => Capabilities::ROLE ) ) );
		$this->assertFalse( apply_filters( 'woocommerce_disable_admin_bar', true ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertTrue( apply_filters( 'woocommerce_disable_admin_bar', true ), 'customers stay out' );
	}

	/**
	 * WordPress sends anyone without edit_posts to their profile after
	 * logging in. Pet Staff came for the pets.
	 */
	public function test_pet_staff_land_on_the_pets_after_logging_in(): void {
		$staff  = get_user_by( 'id', self::factory()->user->create( array( 'role' => Capabilities::ROLE ) ) );
		$editor = get_user_by( 'id', self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$pets   = admin_url( 'edit.php?post_type=vcps_pet' );
		$edit   = admin_url( 'post.php?post=5&action=edit' );

		$this->assertSame( $pets, apply_filters( 'login_redirect', admin_url(), '', $staff ) );
		$this->assertSame( $edit, apply_filters( 'login_redirect', $edit, $edit, $staff ), 'a page they were on their way to is kept' );
		$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', $editor ), 'anyone with edit_posts is left to WordPress' );
		$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', new \WP_Error( 'incorrect_password' ) ) );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * The pet capabilities a role holds, in Capabilities::all() order.
	 *
	 * @return string[]
	 */
	private function pet_caps( string $role ): array {
		$object = get_role( $role );

		return array_values( array_filter( Capabilities::all(), static fn( string $cap ): bool => (bool) $object?->has_cap( $cap ) ) );
	}

	private function kennel_cards_capability(): string {
		return ( new \ReflectionClass( \Petsync_Kennel_Cards::class ) )->getConstant( 'CAPABILITY' );
	}

	private function pet_route( int $pet ): string {
		return '/wp/v2/' . ( get_post_type_object( 'vcps_pet' )->rest_base ?: 'vcps_pet' ) . '/' . $pet;
	}

	/**
	 * @param array<string, mixed> $params Body parameters.
	 */
	private function request( string $method, string $route, array $params ): WP_REST_Request {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}
}
