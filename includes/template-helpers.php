<?php
/**
 * Template helper functions for block render callbacks.
 *
 * These are thin convenience wrappers that eliminate boilerplate
 * repeated across every block's render.php. They are intentionally
 * global-namespaced for ergonomic use in templates.
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retrieve a hydrated pet entity by post ID.
 *
 * Uses the Abilities API when available (preferred path), falling
 * back to the Pet_Hydrator for environments where abilities have
 * not yet initialized (e.g. early template rendering, unit tests).
 *
 * Returns null when the pet cannot be found or the ability errors.
 *
 * @since 1.0.0
 *
 * @param int    $post_id Post ID.
 * @param string $profile Hydration profile: 'full', 'summary', 'grid'.
 * @return array|null Hydrated pet entity or null.
 */
function petsync_get_pet( int $post_id, string $profile = 'full' ): ?array {
	// Abilities API path — validates permissions, fires hooks.
	if ( function_exists( 'wp_get_ability' ) ) {
		$ability = wp_get_ability( 'petsync/get-pet' );
		if ( $ability ) {
			$result = $ability->execute( [ 'id' => $post_id ] );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
		}
	}

	// Fallback — direct hydration.
	return \Petsync\Core\Pet_Hydrator::get( $post_id, $profile );
}

/**
 * A block's text setting, or its default when the setting is empty.
 *
 * A default in block.json cannot be translated, and WordPress fills it in
 * before render.php runs, so a translated fallback behind it never runs. Text
 * settings therefore declare no default in block.json and pass their
 * translated default here; the editor shows it as the field's placeholder.
 * An empty or blank setting counts as unset, so clearing a field brings the
 * default back rather than an empty heading, link or button (#172).
 *
 * @since 3.1.0
 *
 * @param array  $attributes Block attributes.
 * @param string $key        Attribute name.
 * @param string $fallback   Translated default.
 * @return string The setting, trimmed, or $fallback.
 */
function petsync_block_text( array $attributes, string $key, string $fallback ): string {
	$value = $attributes[ $key ] ?? '';
	$value = is_string( $value ) ? trim( $value ) : '';

	return '' === $value ? $fallback : $value;
}
