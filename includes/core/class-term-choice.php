<?php
/**
 * Taxonomies a pet has one term of, chosen from a list rather than typed.
 *
 * WordPress edits a non-hierarchical taxonomy with a free-text box, in Quick
 * Edit and in the block editor, and turns any name that matches no term into
 * a new term. That suits tags. For a pet's status it means "Adoptd" becomes a
 * status no rule in this plugin recognises: the pet stops taking
 * applications, or partner sites never hear it was adopted, and nothing on
 * screen says so. In Quick Edit anyone who could edit the pet could do it,
 * Authors included.
 *
 * A taxonomy with `single_choice` in taxonomies.json is edited with a
 * dropdown of the terms that exist instead: in Quick Edit and Bulk Edit
 * (Petsync_Pet_List), and in the block editor (assets/js/term-choice.js).
 * New terms come from the sync, from the taxonomy's own screen, or, where
 * `add_new_in_editor` allows it, from a deliberate Add new in the editor.
 *
 * A synced pet's terms are the platform's, and the next sync writes them back,
 * so they are not offered for change.
 *
 * @package ShelterKit_Pets
 * @since   3.1.0
 */

declare( strict_types = 1 );

namespace Petsync\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Term_Choice {

	/**
	 * The single-choice taxonomies, and what each allows.
	 *
	 * `required` is true for a taxonomy with a default term: a pet always has
	 * one, so there is no "None" to choose.
	 *
	 * @return array<string, array{add_new: bool, required: bool, default: string}>
	 */
	public static function taxonomies(): array {
		$choices = [];

		foreach ( (array) Config::get_item( 'taxonomies', 'taxonomies', [] ) as $slug => $config ) {
			if ( empty( $config['single_choice'] ) ) {
				continue;
			}

			$choices[ (string) $slug ] = [
				'add_new'  => ! empty( $config['add_new_in_editor'] ),
				'required' => ! empty( $config['default_term'] ),
				'default'  => (string) ( $config['default_term'] ?? '' ),
			];
		}

		return $choices;
	}

	/**
	 * Whether a pet's single-choice terms are set somewhere else: by the
	 * platform it was imported from.
	 */
	public static function is_locked( int $post_id ): bool {
		return '' !== Provider_Map::for_pet( $post_id );
	}

	/**
	 * The pet's term in a single-choice taxonomy, or 0 if it has none.
	 */
	public static function current( int $post_id, string $taxonomy ): int {
		$terms = get_the_terms( $post_id, $taxonomy );

		return is_array( $terms ) && $terms ? (int) $terms[0]->term_id : 0;
	}

	/**
	 * Give a pet the one term chosen in a single-choice taxonomy.
	 *
	 * Everything is checked here, so a caller can pass request input straight
	 * in: the taxonomy must be single-choice, the post a pet the current user
	 * may edit and not one a platform manages, and the term an existing one
	 * of that taxonomy the user may assign. 0 means none, where the taxonomy
	 * allows none. Nothing is created.
	 *
	 * @return bool Whether the pet now has exactly that term.
	 */
	public static function choose( int $post_id, string $taxonomy, int $term_id ): bool {
		$choice = self::taxonomies()[ $taxonomy ] ?? null;

		if ( null === $choice
			|| 'vcps_pet' !== get_post_type( $post_id )
			|| self::is_locked( $post_id )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return false;
		}

		if ( 0 === $term_id ) {
			$object = get_taxonomy( $taxonomy );
			if ( $choice['required'] || ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
				return false;
			}

			return ! is_wp_error( wp_set_object_terms( $post_id, [], $taxonomy ) );
		}

		// Null for an ID that is not a term of this taxonomy, negative ones included.
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof \WP_Term || ! current_user_can( 'assign_term', $term->term_id ) ) {
			return false;
		}

		return ! is_wp_error( wp_set_object_terms( $post_id, [ $term->term_id ], $taxonomy ) );
	}

	/**
	 * What the block editor's dropdowns need for the pet being edited.
	 *
	 * @return array{taxonomies: array<string, array{addNew: bool, required: bool, defaultName: string}>, locked: bool}
	 */
	public static function editor_config( ?\WP_Post $post ): array {
		$taxonomies = [];

		foreach ( self::taxonomies() as $slug => $choice ) {
			$default = '' !== $choice['default'] ? get_term_by( 'slug', $choice['default'], $slug ) : false;

			$taxonomies[ $slug ] = [
				'addNew'      => $choice['add_new'],
				'required'    => $choice['required'],
				'defaultName' => $default instanceof \WP_Term ? $default->name : '',
			];
		}

		return [
			'taxonomies' => $taxonomies,
			'locked'     => $post instanceof \WP_Post && self::is_locked( $post->ID ),
		];
	}
}
