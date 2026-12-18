<?php
/**
 * What a visitor gets at the address of a pet the site no longer lists.
 *
 * A pet that leaves the listings becomes a draft, so its page answered with
 * the theme's "page not found". Its address lives on in search results and in
 * links people shared, so search engines kept asking for it, and visitors who
 * followed a friend's link learned nothing.
 *
 * Now the address answers 410 Gone, and the page says what the site is willing
 * to say:
 *
 * - A pet that was adopted gets the Adopted Pet template: its name, that it
 *   found a home, and the pets still waiting.
 * - Every other pet the site has shown gets the Unlisted Pet template, the
 *   same for every one of them: no name, and nothing about why. A pet that was
 *   returned, transferred or euthanized must look exactly like one that merely
 *   left the provider's feed.
 * - Anything else stays an ordinary 404: a pet never published (a caller
 *   trying addresses must not learn that it exists), a private or trashed pet
 *   (staff put it there), or no pet at all.
 *
 * These are the rules check-adoptions applies for other sites, through the same
 * two definitions in Pet_Visibility, so a pet's page and a partner site cannot
 * disagree about whether it was adopted.
 *
 * Why 410 and not a redirect to the pets page: search engines treat a removed
 * page that redirects to a listing as a soft 404, and a visitor who lands on
 * the listing is not told why. A 410 drops the address from search results
 * quickly, and its page still explains. Should the pet be listed again, its
 * page answers 200 once more and its sitemap entry returns.
 *
 * Signed-in staff who can edit a pet see the draft itself, as WordPress shows
 * them any draft, so this applies to visitors only.
 *
 * @package ShelterKit_Pets
 * @since   3.3.0
 */

declare( strict_types = 1 );

namespace Petsync\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Unlisted_Pets {

	/**
	 * The template for an adopted pet, and the one for every other unlisted
	 * pet. Site Editor customizations are filed under these slugs: never
	 * rename them.
	 */
	public const ADOPTED_TEMPLATE  = 'adopted-vcps_pet';
	public const UNLISTED_TEMPLATE = 'unlisted-vcps_pet';

	/**
	 * The block-binding source the Adopted Pet template's heading uses. Saved
	 * in block markup: never rename it or its key.
	 */
	public const BINDING_SOURCE = 'petsync/unlisted-pet';

	/**
	 * The pet whose address this request asked for, once respond() found one
	 * the site has shown and no longer lists.
	 */
	private static ?\WP_Post $pet = null;

	/**
	 * Whether that pet was adopted.
	 */
	private static bool $adopted = false;

	public static function init(): void {
		// Ahead of core's redirect_canonical() and wp_old_slug_redirect(), both
		// at 10, which would otherwise answer first; see the filters below.
		add_action( 'template_redirect', array( self::class, 'respond' ), 9 );
		add_filter( '404_template_hierarchy', array( self::class, 'template_hierarchy' ) );
		add_filter( 'document_title_parts', array( self::class, 'document_title' ) );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
		add_filter( 'do_redirect_guess_404_permalink', array( self::class, 'allow_guess' ) );
		add_filter( 'old_slug_redirect_url', array( self::class, 'old_slug_redirect' ) );
	}

	/**
	 * Answer a visitor's request for a pet the site has shown and no longer
	 * lists: 410 Gone, kept out of search results, with the template for its
	 * outcome. Anything else is left as it was.
	 */
	public static function respond(): void {
		self::$pet     = null;
		self::$adopted = false;

		$pet = self::requested_pet();
		if ( ! $pet ) {
			return;
		}

		self::$pet     = $pet;
		self::$adopted = self::was_adopted( $pet );

		// WordPress already sent 404 and no-cache headers. A pet listed again
		// answers 200 at once, with nothing cached in the way.
		status_header( 410 );
	}

	/**
	 * The unlisted pet this request is for, or null.
	 *
	 * Only a visitor's 404 for a single pet's address qualifies: WordPress
	 * shows staff who can edit a pet its draft instead.
	 */
	private static function requested_pet(): ?\WP_Post {
		// A feed is left alone, as Term_Links leaves it: a feed reader has no use
		// for the page.
		if ( ! is_404() || is_feed() || ! self::is_pet_request() ) {
			return null;
		}

		$slug = (string) get_query_var( 'name' );
		if ( '' === $slug ) {
			return null;
		}

		$pet = self::listed_draft(
			array(
				'name' => $slug,
			)
		);

		// An address the pet had before staff changed its slug. WordPress would
		// redirect it to the draft's ?p= address, which is a 404 for visitors.
		// The sync never changes a slug, so this is rare and cheap.
		return $pet ?? self::listed_draft(
			array(
				// Few rows: the meta value is a slug, on drafts of one post type.
				'meta_key'   => '_wp_old_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * The most recently changed draft pet matching the query that the site has
	 * shown. Drafts need not have unique slugs, so a draft never shown may
	 * share one; it must not hide the pet that was shown.
	 *
	 * @param array<string, mixed> $query get_posts() arguments to add.
	 */
	private static function listed_draft( array $query ): ?\WP_Post {
		$drafts = get_posts(
			$query + array(
				'post_type'              => 'vcps_pet',
				'post_status'            => 'draft',
				'posts_per_page'         => 5,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $drafts as $draft ) {
			if ( Pet_Visibility::was_listed( $draft ) ) {
				return $draft;
			}
		}

		return null;
	}

	/**
	 * Whether a pet has a status that counts as adopted. Respects the
	 * petsync_adopted_statuses filter, so a shelter that shares nothing gets
	 * the Unlisted Pet page for every pet.
	 */
	private static function was_adopted( \WP_Post $pet ): bool {
		$statuses = Pet_Visibility::adopted_statuses();
		if ( ! $statuses ) {
			return false;
		}

		$slugs = wp_get_object_terms( $pet->ID, Pet_Visibility::taxonomy(), array( 'fields' => 'slugs' ) );

		return is_array( $slugs ) && array() !== array_intersect( $slugs, $statuses );
	}

	/**
	 * Whether this request is for a single pet's address.
	 */
	private static function is_pet_request(): bool {
		return 'vcps_pet' === get_query_var( 'post_type' );
	}

	/**
	 * "Biscuit found a home", for the adopted pet; '' otherwise. The name of
	 * any other unlisted pet is never shown.
	 *
	 * Plain text: escape it for where it goes.
	 */
	private static function found_home_title(): string {
		if ( ! self::$pet || ! self::$adopted ) {
			return '';
		}

		$name = trim( wp_strip_all_tags( self::$pet->post_title ) );
		if ( '' === $name ) {
			return __( 'This pet found a home', 'shelterkit-pets' );
		}

		/* translators: %s: the adopted pet's name. */
		return sprintf( __( '%s found a home', 'shelterkit-pets' ), $name );
	}

	// ─── The page ───────────────────────────────────────────────────────────

	/**
	 * Put the outcome's template first in the 404 hierarchy. A block theme
	 * finds the plugin's template, or the shelter's edited copy of it; a
	 * classic theme has neither and shows its own 404 page, still with 410.
	 *
	 * @param string[] $templates Template slugs, most specific first.
	 * @return string[]
	 */
	public static function template_hierarchy( $templates ) {
		if ( ! self::$pet || ! is_array( $templates ) ) {
			return $templates;
		}

		array_unshift( $templates, self::$adopted ? self::ADOPTED_TEMPLATE : self::UNLISTED_TEMPLATE );

		return $templates;
	}

	/**
	 * The browser tab: "Biscuit found a home", or "This pet is no longer
	 * listed", in place of "Page not found".
	 *
	 * @param array<string, string> $parts Title parts.
	 * @return array<string, string>
	 */
	public static function document_title( $parts ) {
		if ( ! self::$pet || ! is_array( $parts ) ) {
			return $parts;
		}

		$parts['title'] = self::$adopted ? self::found_home_title() : __( 'This pet is no longer listed', 'shelterkit-pets' );

		return $parts;
	}

	/**
	 * Keep the page out of search results. The 410 says so already; this is for
	 * a cache or proxy that stores the page and serves it again as a 200.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( $robots ) {
		return self::$pet ? wp_robots_no_robots( (array) $robots ) : $robots;
	}

	/**
	 * Keep WordPress from guessing which pet a 404'd pet address meant.
	 *
	 * For a missing address, core redirects permanently to any published post
	 * of the same type whose slug starts with the one asked for. Shelters
	 * reuse names, so the link a friend shared for Luna, adopted last month,
	 * led to luna-2, a different dog, with nothing to say so. That covers a
	 * pet moved to the trash or deleted, too. Other post types keep guessing.
	 *
	 * @param bool $guess Whether core may guess.
	 */
	public static function allow_guess( $guess ) {
		return self::is_pet_request() ? false : $guess;
	}

	/**
	 * Keep core from redirecting an unlisted pet's old address, which it would
	 * send to the draft's ?p= address, a 404 for visitors. respond() has
	 * already answered it.
	 *
	 * @param string $link Where core would redirect.
	 * @return string|false
	 */
	public static function old_slug_redirect( $link ) {
		return self::$pet ? false : $link;
	}

	/**
	 * The petsync/unlisted-pet binding source.
	 *
	 * `found_home_title` is "Biscuit found a home" for an adopted pet's address,
	 * and empty anywhere else, never the saved placeholder: that would claim an
	 * adoption on a page about another pet, or about none.
	 *
	 * @param array<string, mixed> $args Binding args; `key` selects the value.
	 */
	public static function binding_value( array $args ): ?string {
		if ( 'found_home_title' !== ( $args['key'] ?? '' ) ) {
			return null;
		}

		// The value goes into the heading's HTML.
		return esc_html( self::found_home_title() );
	}
}
