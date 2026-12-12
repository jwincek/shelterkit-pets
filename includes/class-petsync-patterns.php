<?php
/**
 * Block patterns: a finished adoptable pets page and a "Meet our pets" section.
 *
 * Getting the pets onto a page meant knowing which blocks to add, and that the
 * favorite and compare buttons need the floating controls beside them. The
 * plugin's own templates include those controls; a page someone builds does
 * not, so its compare buttons led nowhere. A pattern inserts the whole thing
 * from the inserter's Patterns tab, under ShelterKit Pets.
 *
 * Plugins cannot use the patterns/ folder the way themes do: WordPress
 * registers patterns from it automatically only for the active theme. Each is
 * registered here with filePath, so WordPress reads the file only when the
 * pattern is needed, and its text goes through esc_html__() like any other.
 *
 * The patterns use no colour, spacing or font presets. Themes do not share
 * them, so the blocks keep their own defaults.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Patterns {

	public const CATEGORY = 'shelterkit-pets';

	/**
	 * Prefix of every pattern name. Inserting a pattern copies its blocks, so
	 * nothing stores these names: they can change.
	 */
	public const PREFIX = 'shelterkit-pets/';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register(): void {
		register_block_pattern_category(
			self::CATEGORY,
			array(
				'label'       => __( 'ShelterKit Pets', 'shelterkit-pets' ),
				'description' => __( 'Your adoptable pets, ready to place on a page.', 'shelterkit-pets' ),
			)
		);

		foreach ( self::patterns() as $slug => $pattern ) {
			register_block_pattern(
				self::PREFIX . $slug,
				$pattern + array(
					'categories' => array( self::CATEGORY ),
					'filePath'   => PETSYNC_DIR . 'patterns/' . $slug . '.php',
				)
			);
		}
	}

	/**
	 * Each pattern's file slug and how the inserter describes it.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function patterns(): array {
		return array(
			'adoptable-pets-page' => array(
				'title'         => __( 'Adoptable pets page', 'shelterkit-pets' ),
				'description'   => __( 'Every available pet, with filters, favorites and comparison. Offered when you create a page.', 'shelterkit-pets' ),
				'keywords'      => array( __( 'adopt', 'shelterkit-pets' ), __( 'animals', 'shelterkit-pets' ), __( 'listing', 'shelterkit-pets' ) ),
				// Offered in the "Choose a pattern" window for a new page.
				'blockTypes'    => array( 'core/post-content' ),
				'postTypes'     => array( 'page' ),
				'viewportWidth' => 1200,
			),
			'meet-our-pets'       => array(
				'title'         => __( 'Meet our pets', 'shelterkit-pets' ),
				'description'   => __( 'A carousel of available pets with a link to all of them, for a home page or anywhere else.', 'shelterkit-pets' ),
				'keywords'      => array( __( 'adopt', 'shelterkit-pets' ), __( 'animals', 'shelterkit-pets' ), __( 'home', 'shelterkit-pets' ), __( 'carousel', 'shelterkit-pets' ) ),
				'viewportWidth' => 1200,
			),
		);
	}
}
