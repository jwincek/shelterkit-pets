<?php
/**
 * Block text settings fall back to their default in the site's language,
 * and the breadcrumb and tagline separators can be set (#172).
 *
 * block.json gave Pet Breadcrumb's labels, and eight button and heading
 * texts in other blocks, an English default. WordPress fills those in before
 * render.php runs, so the translated fallbacks behind them never ran, and a
 * site in another language showed "Home", "Adoptable Pets" and "Start
 * Adoption Application" in English. Translations are simulated here with a
 * gettext filter.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class BlockTextDefaultsTest extends PetTestCase {

	private const FRENCH = array(
		'Home'                          => 'Accueil',
		'Adoptable Pets'                => 'Animaux à adopter',
		'Meet Our Pets'                 => 'Nos animaux',
		'Similar Pets'                  => 'Animaux semblables',
		'Find Your New Best Friend'     => 'Trouvez votre compagnon',
		'View All Pets'                 => 'Voir tous les animaux',
		'Good with'                     => 'S’entend avec',
		'Plays nicely with'             => 'Joue bien avec',
		'Start Adoption Application'    => 'Demande d’adoption',
		'View Adoption Resources'       => 'Ressources pour adopter',
		'Download Adoption Application' => 'Télécharger la demande',
	);

	public function set_up(): void {
		parent::set_up();

		add_filter( 'gettext', array( $this, 'translate' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'gettext', array( $this, 'translate' ), 10 );

		parent::tear_down();
	}

	public function translate( string $translation, string $text, string $domain ): string {
		return 'shelterkit-pets' === $domain && isset( self::FRENCH[ $text ] ) ? self::FRENCH[ $text ] : $translation;
	}

	/**
	 * Blocks rendered on a pet's page, as the single-pet template renders them.
	 */
	private function render_for( int $pet, string $markup ): string {
		$GLOBALS['post'] = get_post( $pet ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		setup_postdata( $GLOBALS['post'] );

		return do_blocks( $markup );
	}

	/**
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	private function breadcrumb( array $attributes = array() ): string {
		$markup = '<!-- wp:petsync/pet-breadcrumb ' . ( $attributes ? wp_json_encode( $attributes ) . ' ' : '' ) . '/-->';

		return $this->render_for( $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) ), $markup );
	}

	/**
	 * The text of each breadcrumb part, in order, separators included.
	 *
	 * @return list<string>
	 */
	private static function parts( string $html ): array {
		preg_match_all( '#<(?:a|span)\b[^>]*class="pet-details__breadcrumb-[^"]*"[^>]*>\s*(.*?)\s*</(?:a|span)>#s', $html, $m );

		return array_map( 'html_entity_decode', $m[1] );
	}

	public function test_the_breadcrumb_is_in_the_sites_language_until_labels_are_typed(): void {
		$this->assertSame( array( 'Accueil', '›', 'Animaux à adopter', '›', 'Biscuit' ), self::parts( $this->breadcrumb() ) );
	}

	public function test_typed_labels_and_separator_replace_the_defaults(): void {
		$html = $this->breadcrumb(
			array(
				'homeLabel'    => 'Start',
				'archiveLabel' => 'Our animals',
				'separator'    => '/',
			)
		);

		$this->assertSame( array( 'Start', '/', 'Our animals', '/', 'Biscuit' ), self::parts( $html ) );
	}

	public function test_a_cleared_field_brings_the_default_back(): void {
		$html = $this->breadcrumb(
			array(
				'homeLabel'    => '  ',
				'archiveLabel' => '',
				'separator'    => '',
			)
		);

		$this->assertSame( array( 'Accueil', '›', 'Animaux à adopter', '›', 'Biscuit' ), self::parts( $html ), 'not an empty link' );
	}

	public function test_the_tagline_puts_spaces_around_its_separator(): void {
		$pet = $this->make_manual_pet();
		wp_set_object_terms( $pet, 'Dog', 'vcps_pet_animal' );
		wp_set_object_terms( $pet, 'Labrador', 'vcps_pet_breed' );

		$separators = array(
			'<!-- wp:petsync/pet-tagline /-->' => ' · ',
			'<!-- wp:petsync/pet-tagline {"separator":"|"} /-->' => ' | ',
			'<!-- wp:petsync/pet-tagline {"separator":" / "} /-->' => ' / ',
		);

		foreach ( $separators as $markup => $expected ) {
			\Petsync\Core\Pet_Hydrator::flush_cache();
			$html = $this->render_for( $pet, $markup );

			$this->assertMatchesRegularExpression( '#>Dog</a><span class="pet-details__tagline-sep" aria-hidden="true">' . preg_quote( $expected, '#' ) . '</span><a [^>]*>Labrador<#', $html, $markup );
		}
	}

	/**
	 * Each text setting with a default, and markup that shows it.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function other_text_settings(): array {
		return array(
			'slider title'          => array( '<!-- wp:petsync/pet-slider /-->', 'Nos animaux' ),
			'slider archive link'   => array( '<!-- wp:petsync/pet-slider /-->', 'Voir tous les animaux' ),
			'slider hero subtitle'  => array( '<!-- wp:petsync/pet-slider {"displayMode":"hero","showCta":true} /-->', 'Trouvez votre compagnon' ),
			'adoption form button'  => array( '<!-- wp:petsync/adoption-action /-->', 'Demande d’adoption' ),
			'adoption page button'  => array( '<!-- wp:petsync/adoption-action {"formMode":"page","pageId":PAGE} /-->', 'Ressources pour adopter' ),
			'adoption PDF button'   => array( '<!-- wp:petsync/adoption-action {"formMode":"pdf","pdfAttachmentId":PDF} /-->', 'Télécharger la demande' ),
			'compatibility heading' => array( '<!-- wp:petsync/pet-compatibility /-->', 'S’entend avec' ),
		);
	}

	/**
	 * @dataProvider other_text_settings
	 */
	public function test_other_text_settings_are_in_the_sites_language_too( string $markup, string $expected ): void {
		$pet = $this->make_manual_pet();
		wp_set_object_terms( $pet, 'Available', 'vcps_pet_status' );
		update_post_meta( $pet, $this->prefix . 'adoption_form_url', 'https://forms.example.org/apply' );
		update_post_meta( $pet, $this->prefix . 'ok_with_dogs', 'yes' );
		update_post_meta( $pet, $this->prefix . 'ok_with_cats', 'no' );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$pdf  = self::factory()->attachment->create_object(
			array(
				'file'           => 'application.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);

		$html = $this->render_for( $pet, str_replace( array( 'PAGE', 'PDF' ), array( (string) $page, (string) $pdf ), $markup ) );

		$this->assertStringContainsString( esc_html( $expected ), $html );
	}

	/**
	 * The pet page's slider used to type "Similar Pets" in the template, in
	 * English (#180). In Similar Pets mode the default says so instead.
	 */
	public function test_a_similar_pets_slider_says_so_in_the_sites_language(): void {
		$pet   = $this->make_manual_pet();
		$other = $this->make_manual_pet();
		wp_set_object_terms( $pet, 'Available', 'vcps_pet_status' );
		wp_set_object_terms( $other, 'Available', 'vcps_pet_status' );

		$html = $this->render_for( $pet, '<!-- wp:petsync/pet-slider {"similarPetsMode":true} /-->' );

		$this->assertStringContainsString( '>Animaux semblables</h2>', $html );
		$this->assertStringNotContainsString( 'Nos animaux', $html );
		$this->assertStringContainsString( '>Our friends</h2>', $this->render_for( $pet, '<!-- wp:petsync/pet-slider {"similarPetsMode":true,"title":"Our friends"} /-->' ) );
	}

	public function test_the_compatibility_heading_switches_in_the_sites_language(): void {
		$pet = $this->make_manual_pet();
		update_post_meta( $pet, $this->prefix . 'ok_with_dogs', 'yes' );

		$this->assertStringContainsString( 'Joue bien avec', $this->render_for( $pet, '<!-- wp:petsync/pet-compatibility /-->' ), 'every item is a yes' );
	}
}
