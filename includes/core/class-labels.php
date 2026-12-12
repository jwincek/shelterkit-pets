<?php
/**
 * The words for everything the JSON config declares (#193).
 *
 * The config files hold structure only: post types, taxonomies, editor
 * fields and abilities, keyed by name. Their visible names live here, as
 * literal translation calls, because `wp i18n make-pot` extracts only
 * literals and a translation call on a variable never reaches translators.
 *
 * Each label is a whole translated string. "Add New Pet" is not built from
 * "Add New" and "Pet": word order and grammatical gender differ between
 * languages, so a translator needs the whole phrase.
 *
 * The config validator (check 22) fails when the config declares something
 * this class has no words for, or when the config carries words itself.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

declare( strict_types = 1 );

namespace Petsync\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Labels {

	/**
	 * Labels for a post type from config/post-types.json.
	 *
	 * @param string $post_type Post type name.
	 * @return array<string, string> Empty for a post type with no words here.
	 */
	public static function post_type( string $post_type ): array {
		return match ( $post_type ) {
			'vcps_pet' => array(
				'name'               => _x( 'Pets', 'post type general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Pet', 'post type singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Pets', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Pets', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Pet', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Pet', 'shelterkit-pets' ),
				'new_item'           => __( 'New Pet', 'shelterkit-pets' ),
				'view_item'          => __( 'View Pet', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Pets', 'shelterkit-pets' ),
				'not_found'          => __( 'No Pets found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Pets found in Trash', 'shelterkit-pets' ),
			),
			default => array(),
		};
	}

	/**
	 * Labels for a taxonomy from config/taxonomies.json.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<string, string> Empty for a taxonomy with no words here.
	 */
	public static function taxonomy( string $taxonomy ): array {
		return match ( $taxonomy ) {
			'vcps_pet_status' => array(
				'name'               => _x( 'Statuses', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Status', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Statuses', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Statuses', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Status', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Status', 'shelterkit-pets' ),
				'new_item'           => __( 'New Status', 'shelterkit-pets' ),
				'view_item'          => __( 'View Status', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Statuses', 'shelterkit-pets' ),
				'not_found'          => __( 'No Statuses found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Statuses found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_animal' => array(
				'name'               => _x( 'Animals', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Animal', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Animals', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Animals', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Animal', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Animal', 'shelterkit-pets' ),
				'new_item'           => __( 'New Animal', 'shelterkit-pets' ),
				'view_item'          => __( 'View Animal', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Animals', 'shelterkit-pets' ),
				'not_found'          => __( 'No Animals found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Animals found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_breed' => array(
				'name'               => _x( 'Breeds', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Breed', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Breeds', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Breeds', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Breed', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Breed', 'shelterkit-pets' ),
				'new_item'           => __( 'New Breed', 'shelterkit-pets' ),
				'view_item'          => __( 'View Breed', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Breeds', 'shelterkit-pets' ),
				'not_found'          => __( 'No Breeds found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Breeds found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_age' => array(
				'name'               => _x( 'Ages', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Age', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Ages', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Ages', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Age', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Age', 'shelterkit-pets' ),
				'new_item'           => __( 'New Age', 'shelterkit-pets' ),
				'view_item'          => __( 'View Age', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Ages', 'shelterkit-pets' ),
				'not_found'          => __( 'No Ages found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Ages found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_sex' => array(
				'name'               => _x( 'Sexes', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Sex', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Sexes', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Sexes', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Sex', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Sex', 'shelterkit-pets' ),
				'new_item'           => __( 'New Sex', 'shelterkit-pets' ),
				'view_item'          => __( 'View Sex', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Sexes', 'shelterkit-pets' ),
				'not_found'          => __( 'No Sexes found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Sexes found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_size' => array(
				'name'               => _x( 'Sizes', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Size', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Sizes', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Sizes', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Size', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Size', 'shelterkit-pets' ),
				'new_item'           => __( 'New Size', 'shelterkit-pets' ),
				'view_item'          => __( 'View Size', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Sizes', 'shelterkit-pets' ),
				'not_found'          => __( 'No Sizes found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Sizes found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_color' => array(
				'name'               => _x( 'Colors', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Color', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Colors', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Colors', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Color', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Color', 'shelterkit-pets' ),
				'new_item'           => __( 'New Color', 'shelterkit-pets' ),
				'view_item'          => __( 'View Color', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Colors', 'shelterkit-pets' ),
				'not_found'          => __( 'No Colors found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Colors found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_coat' => array(
				'name'               => _x( 'Coats', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Coat', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Coats', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Coats', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Coat', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Coat', 'shelterkit-pets' ),
				'new_item'           => __( 'New Coat', 'shelterkit-pets' ),
				'view_item'          => __( 'View Coat', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Coats', 'shelterkit-pets' ),
				'not_found'          => __( 'No Coats found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Coats found in Trash', 'shelterkit-pets' ),
			),
			'vcps_pet_attribute' => array(
				'name'               => _x( 'Attributes', 'taxonomy general name', 'shelterkit-pets' ),
				'singular_name'      => _x( 'Attribute', 'taxonomy singular name', 'shelterkit-pets' ),
				'menu_name'          => _x( 'Attributes', 'admin menu', 'shelterkit-pets' ),
				'all_items'          => __( 'All Attributes', 'shelterkit-pets' ),
				'add_new'            => __( 'Add New', 'shelterkit-pets' ),
				'add_new_item'       => __( 'Add New Attribute', 'shelterkit-pets' ),
				'edit_item'          => __( 'Edit Attribute', 'shelterkit-pets' ),
				'new_item'           => __( 'New Attribute', 'shelterkit-pets' ),
				'view_item'          => __( 'View Attribute', 'shelterkit-pets' ),
				'search_items'       => __( 'Search Attributes', 'shelterkit-pets' ),
				'not_found'          => __( 'No Attributes found', 'shelterkit-pets' ),
				'not_found_in_trash' => __( 'No Attributes found in Trash', 'shelterkit-pets' ),
			),
			default => array(),
		};
	}

	/**
	 * The pet editor's label for an editable field (entities.json
	 * `editable_fields`).
	 *
	 * @param string $field Field name.
	 * @return string The field name itself when there are no words for it.
	 */
	public static function field( string $field ): string {
		return match ( $field ) {
			'weight'               => __( 'Weight', 'shelterkit-pets' ),
			'numerical_age'        => __( 'Age (numeric)', 'shelterkit-pets' ),
			'coat_pattern'         => __( 'Coat pattern', 'shelterkit-pets' ),
			'secondary_color'      => __( 'Secondary colour', 'shelterkit-pets' ),
			'tertiary_color'       => __( 'Tertiary colour', 'shelterkit-pets' ),
			'microchip_id'         => __( 'Microchip ID', 'shelterkit-pets' ),
			'bonded_names'         => __( 'Bonded with (names, comma-separated)', 'shelterkit-pets' ),
			'shots_current'        => __( 'Shots up to date', 'shelterkit-pets' ),
			'spayed_neutered'      => __( 'Spayed / neutered', 'shelterkit-pets' ),
			'housebroken'          => __( 'House-trained', 'shelterkit-pets' ),
			'declawed'             => __( 'Declawed', 'shelterkit-pets' ),
			'hypoallergenic'       => __( 'Hypoallergenic', 'shelterkit-pets' ),
			'has_special_needs'    => __( 'Has special needs', 'shelterkit-pets' ),
			'special_needs_detail' => __( 'Special needs detail', 'shelterkit-pets' ),
			'ok_with_dogs'         => __( 'Dogs', 'shelterkit-pets' ),
			'ok_with_cats'         => __( 'Cats', 'shelterkit-pets' ),
			'ok_with_kids'         => __( 'Kids', 'shelterkit-pets' ),
			'adoption_fee'         => __( 'Adoption fee', 'shelterkit-pets' ),
			'adoption_form_url'    => __( 'Adoption form URL', 'shelterkit-pets' ),
			'youtube_url'          => __( 'YouTube URL', 'shelterkit-pets' ),
			'gallery_ids'          => __( 'Gallery images', 'shelterkit-pets' ),
			'yard_required'        => __( 'Yard required', 'shelterkit-pets' ),
			'fence_required'       => __( 'Fenced yard required', 'shelterkit-pets' ),
			'apartment_ok'         => __( 'Apartment suitable', 'shelterkit-pets' ),
			default => $field,
		};
	}

	/**
	 * The heading of a group of fields in the pet editor (entities.json
	 * `editable_field_groups`).
	 *
	 * @param string $group Group slug.
	 * @return string The slug itself when there are no words for it.
	 */
	public static function group( string $group ): string {
		return match ( $group ) {
			'basics'        => _x( 'Basics', 'pet editor panel', 'shelterkit-pets' ),
			'health'        => _x( 'Health', 'pet editor panel', 'shelterkit-pets' ),
			'compatibility' => _x( 'Good with', 'pet editor panel', 'shelterkit-pets' ),
			'adoption'      => _x( 'Adoption', 'pet editor panel', 'shelterkit-pets' ),
			'media'         => _x( 'Media', 'pet editor panel', 'shelterkit-pets' ),
			default => $group,
		};
	}

	/**
	 * An ability's label and description (config/abilities.json).
	 *
	 * @param string $ability Ability name.
	 * @return array{label: string, description: string} The name itself as
	 *         the label, and no description, when there are no words for it.
	 */
	public static function ability( string $ability ): array {
		return match ( $ability ) {
			'petsync/get-pet' => array(
				'label'       => __( 'Get Pet', 'shelterkit-pets' ),
				'description' => __( 'Retrieves a single pet by post ID with full hydrated data.', 'shelterkit-pets' ),
			),
			'petsync/list-pets' => array(
				'label'       => __( 'List Pets', 'shelterkit-pets' ),
				'description' => __( 'Retrieves a paginated list of pets with taxonomy and compatibility filters.', 'shelterkit-pets' ),
			),
			'petsync/filter-pets' => array(
				'label'       => __( 'Filter Pets', 'shelterkit-pets' ),
				'description' => __( 'Retrieves filtered, paginated pets with live filter counts for each taxonomy value.', 'shelterkit-pets' ),
			),
			'petsync/batch-get-pets' => array(
				'label'       => __( 'Batch Get Pets', 'shelterkit-pets' ),
				'description' => __( 'Retrieves multiple pets by their post IDs in one request.', 'shelterkit-pets' ),
			),
			'petsync/get-filter-options' => array(
				'label'       => __( 'Get Filter Options', 'shelterkit-pets' ),
				'description' => __( 'Retrieves all available filter values from pet taxonomies with term counts.', 'shelterkit-pets' ),
			),
			'petsync/toggle-favorite' => array(
				'label'       => __( 'Toggle Favorite', 'shelterkit-pets' ),
				'description' => __( 'Adds or removes a pet from the current user\'s favorites list.', 'shelterkit-pets' ),
			),
			'petsync/get-favorites' => array(
				'label'       => __( 'Get Favorites', 'shelterkit-pets' ),
				'description' => __( 'Retrieves the current user\'s favorite pet IDs and hydrated pet data.', 'shelterkit-pets' ),
			),
			'petsync/clear-favorites' => array(
				'label'       => __( 'Clear All Favorites', 'shelterkit-pets' ),
				'description' => __( 'Removes all pets from the current user\'s favorites list in a single operation.', 'shelterkit-pets' ),
			),
			'petsync/update-comparison' => array(
				'label'       => __( 'Update Comparison', 'shelterkit-pets' ),
				'description' => __( 'Manages the pet comparison list: add, remove, clear, or set pets.', 'shelterkit-pets' ),
			),
			'petsync/get-comparison' => array(
				'label'       => __( 'Get Comparison', 'shelterkit-pets' ),
				'description' => __( 'Retrieves the current comparison list with hydrated pet data and share URL.', 'shelterkit-pets' ),
			),
			'petsync/get-adoption-stats' => array(
				'label'       => __( 'Get Adoption Stats', 'shelterkit-pets' ),
				'description' => __( 'Retrieves aggregate adoption statistics for use in block bindings and archive pages.', 'shelterkit-pets' ),
			),
			'petsync/check-adoptions' => array(
				'label'       => __( 'Check Adoptions', 'shelterkit-pets' ),
				'description' => __( 'Says which of the given pets were adopted, including pets the site no longer shows, so a site that featured one can say it found a home. Answers only for pets the site has published at some point, and says nothing else about an unlisted pet. Also gives the address of the page listing the pets still waiting.', 'shelterkit-pets' ),
			),
			'petsync/set-pet-gallery' => array(
				'label'       => __( 'Set Pet Gallery', 'shelterkit-pets' ),
				'description' => __( 'Replaces a pet\'s hand-curated gallery with the given attachments. An empty list clears it, which for an imported pet restores its provider images.', 'shelterkit-pets' ),
			),
			default => array(
				'label'       => $ability,
				'description' => '',
			),
		};
	}
}
