<?php
/**
 * Terms given to a pet by name, with every backslash in the name kept.
 *
 * wp_set_object_terms() unslashes a name it is given, through term_exists()
 * and wp_insert_term(), so a name handed over as it is loses its
 * backslashes: a colour typed as `Black\White` became `BlackWhite`. The
 * sync and the spreadsheet import both did that before 3.3.0.
 *
 * Slashing the name is not enough on a site where that already happened.
 * The slug drops a backslash anyway, so term_exists() finds the damaged term
 * by its slug, and the pet would be given it again. set() renames that term
 * first, which puts right every pet that has it. The slug is kept, so links
 * and filters built on it are unchanged.
 *
 * @package ShelterKit_Pets
 * @since   3.3.0
 */

declare( strict_types = 1 );

namespace Petsync\Core;

use WP_Error;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Term_Names {

	/**
	 * Give a pet terms by name, creating any that do not exist.
	 *
	 * @param int             $post_id  Pet.
	 * @param string|string[] $names    Term names, unslashed.
	 * @param string          $taxonomy Taxonomy.
	 * @param bool            $append   Add to the pet's terms rather than replace them.
	 * @return array|WP_Error What wp_set_object_terms() returns.
	 */
	public static function set( int $post_id, string|array $names, string $taxonomy, bool $append = false ): array|WP_Error {
		$names = (array) $names;

		foreach ( $names as $name ) {
			self::repair( (string) $name, $taxonomy );
		}

		return wp_set_object_terms( $post_id, wp_slash( $names ), $taxonomy, $append );
	}

	/**
	 * Give back the backslashes a term's name lost when it was created from
	 * this name unslashed.
	 *
	 * Only the term that would be reused for the name is looked at, and it is
	 * renamed only if its name is exactly what that left, so a term staff
	 * have renamed since is left alone. A name with no backslash costs
	 * nothing.
	 *
	 * @param string $name     Term name, unslashed.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function repair( string $name, string $taxonomy ): void {
		if ( ! str_contains( $name, '\\' ) ) {
			return;
		}

		$found = term_exists( wp_slash( $name ), $taxonomy );
		if ( ! is_array( $found ) ) {
			return;
		}

		// What wp_insert_term() stored when given the name unslashed: the
		// pre_term_name filters, then wp_unslash().
		$damaged = wp_unslash( sanitize_term_field( 'name', $name, 0, $taxonomy, 'db' ) );
		$term    = get_term( (int) $found['term_id'], $taxonomy );

		if ( $term instanceof WP_Term && $damaged === $term->name ) {
			wp_update_term( $term->term_id, $taxonomy, array( 'name' => wp_slash( $name ) ) );
		}
	}
}
