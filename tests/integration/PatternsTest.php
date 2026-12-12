<?php
/**
 * The block patterns: registered, built from blocks that exist, carrying the
 * controls their buttons need, and translatable.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Patterns;
use WP_Block_Pattern_Categories_Registry;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

final class PatternsTest extends PetTestCase {

	/**
	 * The registered pattern, its content read from its file now.
	 *
	 * WordPress keeps a pattern's content once it has read the file, so the
	 * pattern is registered again first: otherwise a filter a test adds would
	 * not reach text an earlier test already loaded.
	 *
	 * @param string $slug Pattern file slug.
	 * @return array<string, mixed>
	 */
	private function pattern( string $slug ): array {
		( new Petsync_Patterns() )->register();

		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( Petsync_Patterns::PREFIX . $slug );
		$this->assertIsArray( $pattern, "{$slug} is registered" );

		return $pattern;
	}

	/**
	 * Every block in the pattern, nested ones included.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>> Blocks, flattened. Text outside
	 *         any block is kept, with a blockName of null.
	 */
	private function flatten( array $blocks ): array {
		$flat = array();
		foreach ( $blocks as $block ) {
			if ( null !== $block['blockName'] || '' !== trim( (string) $block['innerHTML'] ) ) {
				$flat[] = $block;
			}
			$flat = array_merge( $flat, $this->flatten( $block['innerBlocks'] ) );
		}
		return $flat;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return string[] Block names; '' for text outside any block.
	 */
	private function block_names( array $blocks ): array {
		return array_map( static fn( array $block ): string => (string) $block['blockName'], $this->flatten( $blocks ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function slugs(): array {
		return array(
			'Adoptable pets page' => array( 'adoptable-pets-page' ),
			'Meet our pets'       => array( 'meet-our-pets' ),
		);
	}

	/**
	 * @dataProvider slugs
	 *
	 * @param string $slug Pattern file slug.
	 */
	public function test_each_pattern_is_in_the_shelterkit_pets_category( string $slug ): void {
		$this->assertContains( Petsync_Patterns::CATEGORY, $this->pattern( $slug )['categories'] );
		$this->assertTrue( WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( Petsync_Patterns::CATEGORY ) );
	}

	/**
	 * A block that is not registered inserts as "This block is not supported",
	 * and text outside a block as a Classic block.
	 *
	 * @dataProvider slugs
	 *
	 * @param string $slug Pattern file slug.
	 */
	public function test_each_pattern_is_made_only_of_registered_blocks( string $slug ): void {
		$blocks = $this->flatten( parse_blocks( $this->pattern( $slug )['content'] ) );

		$this->assertNotEmpty( $blocks );
		foreach ( $blocks as $block ) {
			$name = (string) $block['blockName'];
			$this->assertNotSame( '', $name, 'no text outside a block' );

			$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
			$this->assertNotNull( $type, "{$name} is registered" );

			// WordPress drops an attribute the block does not declare, silently.
			foreach ( array_keys( $block['attrs'] ) as $attribute ) {
				$this->assertArrayHasKey( $attribute, (array) $type->attributes, "{$name} declares {$attribute}" );
			}
		}
	}

	/**
	 * Without the compare bar, a visitor can tick pets to compare and has no
	 * way to open the comparison. Each of these can appear once on a page.
	 *
	 * @dataProvider slugs
	 *
	 * @param string $slug Pattern file slug.
	 */
	public function test_each_pattern_brings_the_controls_its_buttons_need( string $slug ): void {
		$names = $this->block_names( parse_blocks( $this->pattern( $slug )['content'] ) );

		foreach ( array( 'petsync/pet-compare-bar', 'petsync/pet-favorites-modal', 'petsync/pet-toast' ) as $control ) {
			$this->assertSame( 1, count( array_keys( $names, $control, true ) ), "{$control}, once" );
		}
	}

	/**
	 * Themes share almost no preset names, so a preset one theme has prints
	 * nothing in another.
	 *
	 * @dataProvider slugs
	 *
	 * @param string $slug Pattern file slug.
	 */
	public function test_no_pattern_depends_on_a_theme_preset( string $slug ): void {
		$this->assertDoesNotMatchRegularExpression(
			'/var:preset\||--wp--preset--|has-[a-z0-9-]+-(color|background-color|font-size|font-family)\b/',
			$this->pattern( $slug )['content']
		);
	}

	/**
	 * @dataProvider slugs
	 *
	 * @param string $slug Pattern file slug.
	 */
	public function test_each_pattern_renders_the_pets( string $slug ): void {
		$this->make_manual_pet( array( 'post_title' => 'Clementine' ) );

		$html = do_blocks( $this->pattern( $slug )['content'] );

		$this->assertStringContainsString( 'Clementine', $html );
		$this->assertStringContainsString( 'pet-compare-bar', $html );
	}

	public function test_the_pets_page_is_offered_when_a_page_is_created(): void {
		$pattern = $this->pattern( 'adoptable-pets-page' );

		$this->assertContains( 'core/post-content', $pattern['blockTypes'] );
		$this->assertContains( 'page', $pattern['postTypes'] );
	}

	public function test_the_text_is_translated(): void {
		$translate = static fn( $translation, $text, $domain ) => 'shelterkit-pets' === $domain && str_starts_with( (string) $text, 'Find your new best friend!' )
			? 'Trouvez votre nouveau meilleur ami !'
			: $translation;
		add_filter( 'gettext', $translate, 10, 3 );

		$content = $this->pattern( 'adoptable-pets-page' )['content'];

		remove_filter( 'gettext', $translate, 10 );
		$this->assertStringContainsString( '<p>Trouvez votre nouveau meilleur ami !</p>', $content );
	}

	/**
	 * A file in patterns/ that nothing registers ships and is never offered.
	 */
	public function test_every_pattern_file_is_registered(): void {
		$files = array_map(
			static fn( string $file ): string => basename( $file, '.php' ),
			(array) glob( PETSYNC_DIR . 'patterns/*.php' )
		);

		$this->assertEqualsCanonicalizing( array_keys( Petsync_Patterns::patterns() ), $files );
	}
}
