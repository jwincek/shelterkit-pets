<?php
/**
 * Who can work with pets, separately from who can work with the rest of the site.
 *
 * Before 3.1.0 pets used the blog-post permissions. A volunteer who printed
 * kennel cards had to be an Editor, and could then edit every page on the site.
 * An Author who added pets could also publish blog posts. Pets now have a
 * capability type of their own, `vcps_pet`. WordPress derives ten capabilities
 * from it (`edit_vcps_pets`, `publish_vcps_pets` and so on), and the Pet Staff
 * role holds them without anything else.
 *
 * Every existing role keeps the pet access it had. install() gives a role
 * each pet capability whose post counterpart it holds. It runs once per site:
 * as migration 13 on a site updating from 3.0, or when a new install is
 * activated or first loaded. After that the roles are the site's to change.
 *
 * The names are permanent once released, because they are stored in every
 * site's roles. CONTRIBUTING lists them under what must not change.
 *
 * @package ShelterKit_Pets
 * @since   3.1.0
 */

declare( strict_types = 1 );

namespace Petsync\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Capabilities {

	/**
	 * The capability type, singular and plural, as register_post_type() takes it.
	 */
	public const TYPE = array( 'vcps_pet', 'vcps_pets' );

	/**
	 * Add pets, and edit one's own.
	 */
	public const EDIT_PETS = 'edit_vcps_pets';

	/**
	 * Edit everyone's pets. Kennel Cards and the pet categories (breeds,
	 * statuses and the rest) require it too.
	 */
	public const EDIT_OTHERS_PETS = 'edit_others_vcps_pets';

	/**
	 * The role for people who look after the animals and nothing else.
	 */
	public const ROLE = 'vcps_pet_staff';

	/**
	 * Each post capability, and the pet capability that takes its place.
	 *
	 * Keys are what map_meta_cap() asks of a post type with the 'post'
	 * capability type, and values are what it asks of vcps_pet. They are
	 * written out rather than read from the registered post type, because
	 * uninstall.php runs with nothing registered.
	 */
	private const FROM_POSTS = array(
		'edit_posts'             => 'edit_vcps_pets',
		'edit_others_posts'      => 'edit_others_vcps_pets',
		'edit_private_posts'     => 'edit_private_vcps_pets',
		'edit_published_posts'   => 'edit_published_vcps_pets',
		'publish_posts'          => 'publish_vcps_pets',
		'read_private_posts'     => 'read_private_vcps_pets',
		'delete_posts'           => 'delete_vcps_pets',
		'delete_private_posts'   => 'delete_private_vcps_pets',
		'delete_published_posts' => 'delete_published_vcps_pets',
		'delete_others_posts'    => 'delete_others_vcps_pets',
	);

	public static function init(): void {
		add_filter( 'woocommerce_disable_admin_bar', [ self::class, 'keep_pet_editors_in_the_admin' ] );
		add_filter( 'login_redirect', [ self::class, 'land_pet_editors_on_the_pets' ], 10, 3 );
	}

	/**
	 * After logging in, send someone who can edit pets but not posts to the
	 * pet list.
	 *
	 * WordPress sends anyone without edit_posts to their own profile, which is
	 * not what a volunteer logged in to do. A page they were on their way to,
	 * such as a pet's edit screen, is left alone.
	 *
	 * @param mixed $redirect_to Where WordPress will send them.
	 * @param mixed $requested   Where the login form was asked to send them.
	 * @param mixed $user        The user, or an error if the login failed.
	 * @return mixed
	 */
	public static function land_pet_editors_on_the_pets( $redirect_to, $requested, $user ) {
		// WordPress's own test for "nowhere in particular".
		$default = in_array( (string) $redirect_to, [ '', 'wp-admin/', admin_url() ], true );

		if ( ! $default || ! $user instanceof \WP_User || $user->has_cap( 'edit_posts' ) || ! $user->has_cap( self::EDIT_PETS ) ) {
			return $redirect_to;
		}

		return admin_url( 'edit.php?post_type=vcps_pet' );
	}

	/**
	 * Let anyone who can edit pets into the dashboard on a WooCommerce site.
	 *
	 * WooCommerce sends a user without edit_posts from wp-admin to My Account
	 * and hides their toolbar, which would shut Pet Staff out of the pets they
	 * are there to look after. This one filter decides both.
	 *
	 * @param mixed $disable Whether WooCommerce means to keep the user out.
	 */
	public static function keep_pet_editors_in_the_admin( $disable ): bool {
		return (bool) $disable && ! current_user_can( self::EDIT_PETS );
	}

	/**
	 * Every pet capability.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( self::FROM_POSTS );
	}

	/**
	 * The post capability each pet capability replaces.
	 *
	 * @return array<string, string> Post capability => pet capability.
	 */
	public static function from_posts(): array {
		return self::FROM_POSTS;
	}

	/**
	 * Give each role the pet access its post access implies, and add the
	 * Pet Staff role.
	 *
	 * A role holding edit_posts gets edit_vcps_pets, and so on down the list,
	 * so nobody's access changes. Custom roles are covered the same way as
	 * WordPress's own. Capabilities given to a single user rather than through
	 * a role are not copied.
	 *
	 * Safe to run again, as the rail requires of a migration. A role keeps what
	 * it already has, and an existing Pet Staff role is left as it is. It is
	 * not run again on purpose, though: a pet capability someone took away
	 * would come back to every role still holding the post capability it
	 * replaces.
	 *
	 * @return bool Always true, so the migration rail records it as done.
	 */
	public static function install(): bool {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::FROM_POSTS as $post_cap => $pet_cap ) {
				if ( $role->has_cap( $post_cap ) && ! $role->has_cap( $pet_cap ) ) {
					$role->add_cap( $pet_cap );
				}
			}
		}

		if ( null === get_role( self::ROLE ) ) {
			add_role(
				self::ROLE,
				__( 'Pet Staff', 'shelterkit-pets' ),
				array_fill_keys(
					array_merge(
						array(
							'read',         // The dashboard and their own profile.
							'upload_files', // Pet photos and a PDF adoption application.
						),
						self::all()
					),
					true
				)
			);
		}

		return true;
	}

	/**
	 * Remove the Pet Staff role, and every pet capability from every role.
	 *
	 * For uninstall's delete-everything tier only. A user who had the role
	 * keeps it in their user record, with no access while the role is gone,
	 * and gets the access back if the plugin is installed again.
	 */
	public static function uninstall(): void {
		remove_role( self::ROLE );

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::all() as $pet_cap ) {
				if ( $role->has_cap( $pet_cap ) ) {
					$role->remove_cap( $pet_cap );
				}
			}
		}
	}
}
