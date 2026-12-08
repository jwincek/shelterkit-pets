<?php
/**
 * Each block's block.json is the one source of what the editor and the
 * WordPress.org listing say about it (#165).
 *
 * The listing ignores a block.json with no editor script, so 20 blocks named
 * the shared editor script by its handle. A handle is a plain string, though,
 * and nothing in WordPress checks that it names a script. If it stopped
 * matching, the editor would just stop loading it. The title, description
 * and icon were taken out of blocks-editor.js at the same time, so the editor
 * now gets them from the server alone.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block_Type_Registry;

final class BlockMetadataTest extends PetTestCase {

	/**
	 * The plugin's registered block types, by name.
	 *
	 * @return array<string, \WP_Block_Type>
	 */
	private function blocks(): array {
		return array_filter(
			WP_Block_Type_Registry::get_instance()->get_all_registered(),
			static fn( string $name ): bool => str_starts_with( $name, 'petsync/' ),
			ARRAY_FILTER_USE_KEY
		);
	}

	public function test_every_block_names_an_editor_script_the_editor_loads(): void {
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'vcps_pet' );
		( new \Petsync_Blocks() )->enqueue_editor_assets();

		$blocks = $this->blocks();
		$this->assertCount( count( glob( PETSYNC_DIR . 'blocks/*/block.json' ) ?: array() ), $blocks, 'every block.json is registered' );

		foreach ( $blocks as $name => $block ) {
			$this->assertNotEmpty( $block->editor_script_handles, "$name has no editor script, so the WordPress.org listing ignores its block.json" );

			foreach ( $block->editor_script_handles as $handle ) {
				$this->assertTrue( wp_script_is( $handle, 'registered' ), "$name names the editor script '$handle', which nothing registers" );
			}
		}
	}

	/**
	 * What WordPress passes to the editor before blocks-editor.js registers the
	 * blocks. Without these the editor would show a block named after its slug.
	 */
	public function test_the_editor_gets_each_title_description_and_icon_from_block_json(): void {
		$settings = get_block_editor_server_block_settings();

		foreach ( array_keys( $this->blocks() ) as $name ) {
			foreach ( array( 'title', 'description', 'icon' ) as $key ) {
				$this->assertIsString( $settings[ $name ][ $key ] ?? null, "$name: no $key reaches the editor" );
				$this->assertNotSame( '', $settings[ $name ][ $key ], "$name: empty $key" );
			}
		}

		$this->assertSame( 'Pet Filters (deprecated)', $settings['petsync/pet-filters']['title'] );
		$this->assertStringStartsWith( 'Goes inside Pet Details.', $settings['petsync/pet-gallery']['description'] );
	}

	/**
	 * The editor files main blocks and sub-blocks together under Pet Blocks,
	 * the category the plugin adds to the top of the inserter (#167).
	 */
	public function test_every_block_is_in_the_pet_blocks_category(): void {
		foreach ( $this->blocks() as $name => $block ) {
			$this->assertSame( 'petsync', $block->category, $name );
		}
	}

	public function test_deprecated_blocks_stay_out_of_the_inserter(): void {
		$blocks = $this->blocks();

		foreach ( array( 'petsync/pet-filters', 'petsync/pet-favorites-toggle' ) as $name ) {
			$this->assertFalse( $blocks[ $name ]->supports['inserter'] ?? true, "$name is offered in the inserter" );
		}
	}

	/**
	 * A block's own attribute must not share a name with one WordPress adds,
	 * for a support the block declares or for every block (lock, metadata).
	 * WordPress adds its attribute only when the block has none of that name,
	 * so the two end up sharing one value. Pet Details kept its Layout Style in
	 * `layout`, the layout support's attribute. Core's Justify control turned a
	 * Stacked block's value into {"0":"s","1":"t",...}, and a Pet Details saved
	 * without the attribute got a different layout on the site from the one
	 * the editor showed (#174).
	 */
	public function test_no_block_attribute_shares_a_name_with_one_wordpress_adds(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		$supports = new \ReflectionMethod( \WP_Block_Supports::class, 'register_attributes' );
		$checked  = 0;

		foreach ( glob( PETSYNC_DIR . 'blocks/*/block.json' ) ?: array() as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a block.json inside this plugin.
			$json = json_decode( (string) file_get_contents( $file ), true );
			$own  = array_keys( $json['attributes'] ?? array() );

			// A block with the same supports and no attributes of its own shows
			// what WordPress adds. It adds support attributes at `init`, to the
			// blocks registered by then, so the probe asks for them directly.
			$probe = 'petsync-probe/' . basename( dirname( $file ) );
			register_block_type( $probe, array( 'supports' => $json['supports'] ?? array() ) );
			$supports->invoke( \WP_Block_Supports::get_instance() );
			$added = array_keys( $registry->get_registered( $probe )->attributes );
			unregister_block_type( $probe );

			$this->assertContains( 'metadata', $added, 'the probe has the attributes WordPress adds' );
			$this->assertSame( array(), array_values( array_intersect( $own, $added ) ), "{$json['name']} declares an attribute WordPress also adds" );
			++$checked;
		}

		$this->assertSame( count( $this->blocks() ), $checked );
	}

	/**
	 * The plugin's own templates must be ones the editor lets someone rebuild.
	 * In 3.0.0 the single-pet template put Pet Gallery, Actions, Attributes,
	 * Compatibility and Health inside Columns, while the editor allowed them only
	 * directly in Pet Details. It put Breadcrumb and Tagline directly in Pet
	 * Details, which its allowedBlocks did not list. A block deleted from either
	 * place could not be put back (#167).
	 */
	public function test_the_plugins_templates_place_every_block_where_the_editor_allows(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		$checked  = 0;

		$walk = function ( array $blocks, array $ancestors, string $file ) use ( &$walk, $registry, &$checked ): void {
			foreach ( $blocks as $block ) {
				$name = $block['blockName'] ?? null;
				if ( ! $name ) {
					continue;
				}

				$type   = $registry->get_registered( $name );
				$parent = end( $ancestors ) ?: null;

				if ( $type && str_starts_with( $name, 'petsync/' ) ) {
					++$checked;
					if ( $type->parent ) {
						$this->assertContains( $parent, $type->parent, "$file: $name must sit directly in " . implode( ' or ', $type->parent ) );
					}
					if ( $type->ancestor ) {
						$this->assertNotEmpty( array_intersect( $ancestors, $type->ancestor ), "$file: $name must sit inside " . implode( ' or ', $type->ancestor ) );
					}
				}

				$parent_type = $parent ? $registry->get_registered( $parent ) : null;
				if ( $parent_type && is_array( $parent_type->allowed_blocks ) ) {
					$this->assertContains( $name, $parent_type->allowed_blocks, "$file: $parent does not allow $name directly inside it" );
				}

				$walk( $block['innerBlocks'] ?? array(), array_merge( $ancestors, array( $name ) ), $file );
			}
		};

		foreach ( array_merge( glob( PETSYNC_DIR . 'templates/*.html' ) ?: array(), glob( PETSYNC_DIR . 'parts/*.html' ) ?: array() ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a template inside this plugin.
			$walk( parse_blocks( (string) file_get_contents( $file ) ), array(), basename( $file ) );
		}

		$this->assertGreaterThanOrEqual( 10, $checked, 'the templates were found and walked' );
	}
}
