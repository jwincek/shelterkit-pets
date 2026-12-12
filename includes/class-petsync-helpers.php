<?php
/**
 * ShelterKit Pets Shared Helpers
 *
 * Single source of truth for data formatting, storage, and utilities.
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Helpers {

	/** Taxonomy mapping. */
	public const TAXONOMIES = array(
		'status' => 'vcps_pet_status',
		'animal' => 'vcps_pet_animal',
		'breed'  => 'vcps_pet_breed',
		'age'    => 'vcps_pet_age',
		'sex'    => 'vcps_pet_sex',
		'size'   => 'vcps_pet_size',
		'color'  => 'vcps_pet_color',
		'coat'   => 'vcps_pet_coat',
	);

	// === Query string ===

	/**
	 * A parameter from the current page's query string, sanitized, or '' when
	 * it is absent or not a single value.
	 *
	 * Every read of the query string on the front end goes through here. They
	 * are all public, read-only display parameters: the pet archive's filters,
	 * search, sort and page number, and the pets being compared. Each one
	 * chooses what a page shows and none changes stored data, so there is no
	 * action for a nonce to protect. They are also links visitors bookmark and
	 * share, and pages a page cache serves to everyone, where a nonce would
	 * expire and break the link.
	 *
	 * The caller still validates the value for its purpose: an ID is looked
	 * up, a filter is matched against known terms, and nothing read here is
	 * printed back unescaped.
	 *
	 * @since 3.0.0
	 *
	 * @param string $key Parameter name.
	 */
	public static function query_param( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public, read-only display parameter; see above.
		if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public, read-only display parameter; see above.
		return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
	}

	/**
	 * Whether the current page's query string has this parameter at all, even
	 * empty. See query_param().
	 *
	 * @since 3.0.0
	 *
	 * @param string $key Parameter name.
	 */
	public static function has_query_param( string $key ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public, read-only display parameter; see query_param().
		return isset( $_GET[ $key ] );
	}

	/** Registered meta fields (only essential sync keys). */
	public const META_FIELDS = array(
		'ps_id',
		'api_response',
		'api_hash',
	);

	// === Pet Data Formatting ===

	// === Pet Data Formatting ===

	public static function get_image( int $id, string $size = 'medium_large' ): string {
		// Delegates rather than duplicating: where the provider keeps photo URLs
		// is declared once, in entities.json api_shapes, and resolved once, in
		// Pet_Hydrator. This method existed as a near-copy that differed only in
		// taking a size.
		return \Petsync\Core\Pet_Hydrator::image_url( $id, $size );
	}

	// === Taxonomy Queries ===

	public static function get_filter_options(): array {
		$options = array();

		foreach ( self::TAXONOMIES as $key => $taxonomy ) {
			$terms           = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
				)
			);
			$options[ $key ] = array();

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$options[ $key ][] = array(
						'value' => $term->slug,
						'label' => $term->name,
						'count' => $term->count,
					);
				}
			}
		}

		return $options;
	}

	// === Cursor Pagination ===

	public static function encode_cursor( int $id, string $date ): string {
		$data = wp_json_encode( compact( 'id', 'date' ) );
		return base64_encode( $data . '|' . wp_hash( $data ) );
	}

	public static function decode_cursor( string $cursor ): ?array {
		$decoded = base64_decode( $cursor, true );
		if ( ! $decoded || ! str_contains( $decoded, '|' ) ) {
			return null;
		}

		list( $data, $hash ) = explode( '|', $decoded, 2 );
		if ( ! hash_equals( wp_hash( $data ), $hash ) ) {
			return null;
		}

		$parsed = json_decode( $data, true );
		return isset( $parsed['id'], $parsed['date'] ) ? $parsed : null;
	}

	// === Favorites Storage ===

	/**
	 * Whether the comparison list came from the URL rather than from the
	 * visitor's own saved state.
	 *
	 * get_comparison() ranks the URL above user meta above the cookie. Only the
	 * request that carries `?compare=` can see it, so anything asking the server
	 * again — a REST call from the browser, say — gets a strictly worse answer
	 * and must not be allowed to overwrite what was already seeded.
	 *
	 * @since 1.2.0
	 */
	public static function comparison_is_from_url(): bool {
		return '' !== trim( self::query_param( 'compare' ) );
	}

	/**
	 * Whether a logged-out visitor's cookies hold any favorites or comparison.
	 * Only whether the lists are empty: no lookups, as it runs on every page.
	 *
	 * @since 3.2.0
	 */
	public static function visitor_has_saved_lists(): bool {
		foreach ( array( 'pet_favorites', 'pet_comparison' ) as $cookie ) {
			if ( ! isset( $_COOKIE[ $cookie ] ) || ! is_string( $_COOKIE[ $cookie ] ) ) {
				continue;
			}
			$data = json_decode( wp_unslash( $_COOKIE[ $cookie ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-decoded, and only counted.
			if ( is_array( $data ) && array() !== $data ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The visitor's favorites: pets that are still published, in the order
	 * they were added.
	 *
	 * Checked on every read, not only on save (#203). A pet trashed, deleted
	 * or drafted since it was saved would otherwise stay in every count and
	 * leave a gap where its card should be, until the list was next saved.
	 * An adopted pet stays published, so it stays on the list.
	 *
	 * @return int[]
	 */
	public static function get_favorites(): array {
		if ( is_user_logged_in() ) {
			$data = get_user_meta( get_current_user_id(), '_pet_favorites', true );
		} else {
			$data = isset( $_COOKIE['pet_favorites'] ) ? json_decode( wp_unslash( $_COOKIE['pet_favorites'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-decoded, then reduced to pet IDs below.
		}
		return self::validate_pet_ids( is_array( $data ) ? $data : array() );
	}

	/**
	 * Save the favorites, keeping only pets that are still published.
	 *
	 * @param array<mixed> $ids Pet IDs.
	 * @return int[] What was saved, for a reply to send back.
	 */
	public static function save_favorites( array $ids ): array {
		$ids = self::validate_pet_ids( $ids );

		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), '_pet_favorites', $ids );
		}

		// Always set cookie for cross-session persistence.
		//
		// Guarded on headers_sent(): the call cannot succeed once output has
		// begun, and unguarded it emits a PHP warning into the response — which
		// happens for real whenever a theme or another plugin prints early, not
		// only under test.
		if ( ! headers_sent() ) {
			$expires = time() + ( 30 * DAY_IN_SECONDS );
			setcookie( 'pet_favorites', wp_json_encode( $ids ), $expires, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );
		}

		return $ids;
	}

	// === Comparison Storage ===

	/**
	 * The pets being compared: published pets only, checked on every read
	 * like the favorites (#203).
	 *
	 * @return int[]
	 */
	public static function get_comparison(): array {
		// Priority: URL > User Meta > Cookie.
		if ( self::has_query_param( 'compare' ) ) {
			return self::validate_pet_ids( explode( ',', self::query_param( 'compare' ) ) );
		}

		if ( is_user_logged_in() ) {
			$data = get_user_meta( get_current_user_id(), '_pet_comparison', true );
			if ( is_array( $data ) && ! empty( $data ) ) {
				return self::validate_pet_ids( $data );
			}
		}

		if ( isset( $_COOKIE['pet_comparison'] ) ) {
			$data = json_decode( wp_unslash( $_COOKIE['pet_comparison'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-decoded, then reduced to pet IDs below.
			return self::validate_pet_ids( is_array( $data ) ? $data : array() );
		}

		return array();
	}

	/**
	 * Save the comparison, keeping only pets that are still published.
	 *
	 * @param array<mixed> $ids Pet IDs.
	 * @return int[] What was saved, for a reply to send back.
	 */
	public static function save_comparison( array $ids ): array {
		$ids = self::validate_pet_ids( $ids );

		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), '_pet_comparison', $ids );
		}

		// See the note on the favorites cookie above.
		if ( ! headers_sent() ) {
			$expires = time() + ( 30 * DAY_IN_SECONDS );
			setcookie( 'pet_comparison', wp_json_encode( $ids ), $expires, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );
		}

		return $ids;
	}

	/**
	 * Lists already checked in this request, keyed by the IDs asked about
	 * and the posts' last-changed time, so trashing or drafting a pet
	 * mid-request is seen. A page asks many times: every pet's `favorited`
	 * field reads the favorites.
	 *
	 * @var array<string, int[]>
	 */
	private static array $checked_ids = array();

	/**
	 * The IDs that belong to published pets, once each, in their order.
	 *
	 * Anything else in the list is dropped: a non-numeric value, zero, a
	 * negative number (absint() would turn -5 into a real pet 5), a post
	 * that is not a pet, and a pet that is not published.
	 *
	 * @param array<mixed> $ids Values from a cookie, user meta or a URL.
	 * @return int[]
	 */
	public static function validate_pet_ids( array $ids ): array {
		$clean = array();
		foreach ( $ids as $id ) {
			if ( is_int( $id ) || ( is_string( $id ) && ctype_digit( trim( $id ) ) ) ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$clean[ $id ] = $id;
				}
			}
		}

		if ( ! $clean ) {
			return array();
		}

		$clean = array_values( $clean );
		$key   = implode( ',', $clean ) . '|' . wp_cache_get_last_changed( 'posts' );

		if ( ! isset( self::$checked_ids[ $key ] ) ) {
			$valid = array_map(
				'intval',
				get_posts(
					array(
						'post_type'      => 'vcps_pet',
						'post_status'    => 'publish',
						'post__in'       => $clean,
						'posts_per_page' => count( $clean ),
						'fields'         => 'ids',
					)
				)
			);

			// Preserve original order.
			self::$checked_ids[ $key ] = array_values( array_intersect( $clean, $valid ) );
		}

		return self::$checked_ids[ $key ];
	}

	// === Interactivity State ===
}
