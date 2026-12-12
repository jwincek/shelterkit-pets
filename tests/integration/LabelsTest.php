<?php
/**
 * Names the config declares reach translators (#193).
 *
 * The Pets menu, the category screens, the pet editor's fields and the
 * abilities used to take their names from the JSON config, which
 * `wp i18n make-pot` never reads, so they were English on every translated
 * site. Petsync\Core\Labels now holds them as literal translation calls.
 * A gettext filter stands in for a translation file.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Config;
use Petsync\Core\CPT_Registry;
use Petsync\Core\Labels;
use Petsync_Pet_Fields;
use ReflectionMethod;

final class LabelsTest extends PetTestCase {

	public function set_up(): void {
		parent::set_up();

		add_filter( 'gettext', array( $this, 'translate' ), 10, 3 );
		add_filter( 'gettext_with_context', array( $this, 'translate_with_context' ), 10, 4 );
	}

	public function tear_down(): void {
		remove_filter( 'gettext', array( $this, 'translate' ), 10 );
		remove_filter( 'gettext_with_context', array( $this, 'translate_with_context' ), 10 );

		// Put the untranslated registrations back for the tests after this one.
		CPT_Registry::register_post_types();
		CPT_Registry::register_taxonomies();

		parent::tear_down();
	}

	/**
	 * Every one of the plugin's strings, "translated" by marking it.
	 */
	public function translate( string $translation, string $text, string $domain ): string {
		return 'shelterkit-pets' === $domain ? "«{$text}»" : $translation;
	}

	public function translate_with_context( string $translation, string $text, string $context, string $domain ): string {
		return 'shelterkit-pets' === $domain ? "«{$text}»" : $translation;
	}

	public function test_the_pets_menu_and_its_screens_are_translated(): void {
		CPT_Registry::register_post_types();
		$labels = get_post_type_object( 'vcps_pet' )->labels;

		$this->assertSame( '«Pets»', $labels->menu_name );
		$this->assertSame( '«All Pets»', $labels->all_items );
		$this->assertSame( '«Add New Pet»', $labels->add_new_item );
		$this->assertSame( '«No Pets found»', $labels->not_found );
	}

	public function test_every_category_screen_is_translated(): void {
		CPT_Registry::register_taxonomies();

		foreach ( array_keys( (array) Config::get_item( 'taxonomies', 'taxonomies', array() ) ) as $taxonomy ) {
			$labels = get_taxonomy( $taxonomy )->labels;

			$this->assertMatchesRegularExpression( '/^«.+»$/u', $labels->name, $taxonomy );
			$this->assertMatchesRegularExpression( '/^«Add New .+»$/u', $labels->add_new_item, $taxonomy );
			$this->assertMatchesRegularExpression( '/^«Search .+»$/u', $labels->search_items, $taxonomy );
		}

		$this->assertSame( '«Statuses»', get_taxonomy( 'vcps_pet_status' )->labels->name );
	}

	public function test_the_pet_editors_fields_and_panels_are_translated(): void {
		$method = new ReflectionMethod( Petsync_Pet_Fields::class, 'get_panel_config' );
		$method->setAccessible( true );
		$config = $method->invoke( new Petsync_Pet_Fields() );

		$groups = array_column( $config['groups'], 'label', 'slug' );
		$fields = array_column( $config['fields'], 'label', 'name' );

		$this->assertSame( array( 'basics', 'health', 'compatibility', 'adoption', 'media' ), array_keys( $groups ), 'panels keep their order' );
		$this->assertSame( '«Good with»', $groups['compatibility'] );
		$this->assertSame( '«Microchip ID»', $fields['microchip_id'] );
		$this->assertSame( '«Shots up to date»', $fields['shots_current'] );

		foreach ( $fields + $groups as $name => $label ) {
			$this->assertMatchesRegularExpression( '/^«.+»$/u', $label, "$name has no translated name" );
		}
	}

	public function test_the_editor_fields_registered_meta_is_described_in_words(): void {
		$this->assertSame( 'Microchip ID', get_registered_meta_keys( 'post', 'vcps_pet' )['_pet_microchip_id']['description'] ?? null );
	}

	/**
	 * Abilities register once per run, whichever test touches the registry
	 * first, so this compares in English.
	 */
	public function test_abilities_take_their_label_and_description_from_labels(): void {
		$this->assertSame( '«Get Pet»', Labels::ability( 'petsync/get-pet' )['label'] );

		remove_filter( 'gettext', array( $this, 'translate' ), 10 );
		$ability = wp_get_ability( 'petsync/get-pet' );

		$this->assertNotNull( $ability );
		$this->assertSame(
			Labels::ability( 'petsync/get-pet' ),
			array(
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
			)
		);
		$this->assertSame( 'Get Pet', $ability->get_label() );
	}

	public function test_a_name_with_no_words_falls_back_to_itself(): void {
		$this->assertSame( 'not_a_field', Labels::field( 'not_a_field' ) );
		$this->assertSame( 'not_a_group', Labels::group( 'not_a_group' ) );
		$this->assertSame( array(), Labels::taxonomy( 'not_a_taxonomy' ) );
		$this->assertSame( 'petsync/nope', Labels::ability( 'petsync/nope' )['label'] );
	}

	/**
	 * The validator (check 22) holds this too; this catches it in a run of
	 * the test suite alone.
	 */
	public function test_every_declared_name_has_words(): void {
		$entity = (array) Config::get_path( 'entities', 'entities.vcps_pet', array() );

		foreach ( array_keys( (array) Config::get_item( 'post-types', 'post_types', array() ) ) as $type ) {
			$this->assertNotEmpty( Labels::post_type( $type ), $type );
		}
		foreach ( array_keys( (array) ( $entity['editable_fields'] ?? array() ) ) as $field ) {
			$this->assertNotSame( $field, Labels::field( $field ), $field );
		}
		foreach ( (array) ( $entity['editable_field_groups'] ?? array() ) as $group ) {
			$this->assertNotSame( $group, Labels::group( $group ), $group );
		}
		foreach ( array_keys( (array) Config::get_item( 'abilities', 'abilities', array() ) ) as $name ) {
			$this->assertNotSame( '', Labels::ability( $name )['description'], $name );
		}
	}
}
