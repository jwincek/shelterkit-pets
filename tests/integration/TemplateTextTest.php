<?php
/**
 * The plugin's templates and template parts print their text in the site's
 * language (#180).
 *
 * They were .html files, read as they were, so a translated site showed the
 * pets page's heading and introduction, a pet page's "About" and "Health"
 * headings and fee note, and the kennel card's "Adopt me!" in English, and
 * translators never saw any of it. They are PHP files now, printing their
 * text through esc_html_e(). A gettext filter stands in for a translation.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Kennel_Cards;
use Petsync_Templates;

final class TemplateTextTest extends PetTestCase {

	private const FRENCH = array(
		'Adoptable Pets'                    => 'Animaux à adopter',
		'Find your new best friend! Browse our available pets below.' => 'Trouvez votre compagnon parmi nos animaux.',
		'About'                             => 'À propos',
		'Health'                            => 'Santé',
		'Pet Name'                          => 'Nom de l’animal',
		'The adoption fee helps cover vaccinations, spay/neuter surgery, microchip, and initial veterinary care.' => 'Les frais d’adoption couvrent les vaccins et les premiers soins.',
		'Adopt me!'                         => 'Adoptez-moi !',
		'See more photos and apply online:' => 'Plus de photos et demande en ligne :',
		'Pet Name found a home'             => 'Nom de l’animal a trouvé une famille',
		'Thank you to everyone who helped. Plenty of other pets are still looking for a home of their own.' => 'Merci à tous. D’autres animaux attendent encore une famille.',
		'This pet is no longer listed'      => 'Cet animal n’est plus proposé',
		'The pet at this address is no longer up for adoption. Plenty of others are still looking for a home of their own.' => 'Cet animal n’est plus à l’adoption. D’autres attendent encore une famille.',
	);

	public function tear_down(): void {
		remove_all_filters( 'gettext' );
		remove_all_filters( 'gettext_with_context' );
		parent::tear_down();
	}

	private function in_french(): void {
		add_filter(
			'gettext',
			static fn( string $translation, string $text, string $domain ): string => 'shelterkit-pets' === $domain && isset( self::FRENCH[ $text ] ) ? self::FRENCH[ $text ] : $translation,
			10,
			3
		);
		add_filter(
			'gettext_with_context',
			static fn( string $translation, string $text, string $context, string $domain ): string => 'shelterkit-pets' === $domain && isset( self::FRENCH[ $text ] ) ? self::FRENCH[ $text ] : $translation,
			10,
			4
		);
	}

	/**
	 * Each shipped template or part, and text it shows.
	 *
	 * @return array<string, array{string, string, list<string>}>
	 */
	public static function templates(): array {
		return array(
			'pets page'   => array( 'wp_template', 'archive-vcps_pet', array( 'Adoptable Pets', 'Find your new best friend! Browse our available pets below.' ) ),
			'pet page'    => array( 'wp_template', 'single-vcps_pet', array( 'About', 'Health', 'Pet Name', 'The adoption fee helps cover vaccinations, spay/neuter surgery, microchip, and initial veterinary care.' ) ),
			'kennel card' => array( 'wp_template_part', 'kennel-card', array( 'Adopt me!', 'See more photos and apply online:' ) ),
			'adopted pet' => array( 'wp_template', 'adopted-vcps_pet', array( 'Pet Name found a home', 'Thank you to everyone who helped. Plenty of other pets are still looking for a home of their own.' ) ),
			'not adopted' => array( 'wp_template', 'unlisted-vcps_pet', array( 'This pet is no longer listed', 'The pet at this address is no longer up for adoption. Plenty of others are still looking for a home of their own.' ) ),
		);
	}

	/**
	 * Through WordPress's own lookup, as the front end and the Site Editor get it.
	 *
	 * @dataProvider templates
	 *
	 * @param list<string> $english Text the template shows.
	 */
	public function test_a_template_prints_its_text_in_the_sites_language( string $type, string $slug, array $english ): void {
		$this->in_french();

		$template = get_block_template( Petsync_Templates::THEME_NAMESPACE . '//' . $slug, $type );

		$this->assertNotNull( $template );
		foreach ( $english as $text ) {
			$this->assertStringContainsString( '>' . esc_html( self::FRENCH[ $text ] ) . '<', $template->content );
			$this->assertStringNotContainsString( '>' . $text . '<', $template->content );
		}
	}

	public function test_a_translation_is_escaped(): void {
		add_filter(
			'gettext',
			static fn( string $translation, string $text ): string => 'Adopt me!' === $text ? 'Adopt <b>me</b> & go' : $translation,
			10,
			2
		);

		$this->assertStringContainsString( 'Adopt &lt;b&gt;me&lt;/b&gt; &amp; go', Petsync_Templates::markup( 'parts', 'kennel-card' ) );
	}

	public function test_every_shipped_template_is_a_php_file(): void {
		$this->assertSame( array(), array_merge( glob( PETSYNC_DIR . 'templates/*.html' ) ?: array(), glob( PETSYNC_DIR . 'parts/*.html' ) ?: array() ) );
		$this->assertSame( '', Petsync_Templates::markup( 'templates', 'no-such-template' ) );
		$this->assertSame( '', Petsync_Templates::markup( '../includes', 'class-petsync-templates' ), 'only the two template folders' );
	}

	/**
	 * Kennel Cards compares the design an edit started from with the shipped
	 * one (#189). The design is the same in every language, so a change of
	 * language must not make an edited design look behind.
	 */
	public function test_the_shipped_card_fingerprint_is_the_same_in_every_language(): void {
		$english = Petsync_Kennel_Cards::shipped_design_hash();

		$this->in_french();

		$this->assertStringContainsString( 'Adoptez-moi', Petsync_Templates::markup( 'parts', 'kennel-card' ) );
		$this->assertSame( $english, Petsync_Kennel_Cards::shipped_design_hash() );
		$this->assertStringContainsString( 'Adoptez-moi', Petsync_Templates::markup( 'parts', 'kennel-card' ), 'translation is back on afterwards' );
	}

	/**
	 * The single-pet template's slider no longer types its title, so it
	 * comes from the block's own default, which can be translated.
	 */
	public function test_the_pet_pages_slider_types_no_title(): void {
		$blocks = parse_blocks( Petsync_Templates::markup( 'templates', 'single-vcps_pet' ) );
		$slider = null;
		$find   = static function ( array $blocks ) use ( &$find, &$slider ): void {
			foreach ( $blocks as $block ) {
				if ( 'petsync/pet-slider' === $block['blockName'] ) {
					$slider = $block;
				}
				$find( $block['innerBlocks'] );
			}
		};
		$find( $blocks );

		$this->assertNotNull( $slider );
		$this->assertTrue( $slider['attrs']['similarPetsMode'] );
		$this->assertArrayNotHasKey( 'title', $slider['attrs'] );
	}
}
