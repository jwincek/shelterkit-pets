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
}
