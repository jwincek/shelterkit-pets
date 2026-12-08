<?php
/**
 * The plugin's script modules load once each, and resolve wherever a block
 * renders (#175).
 *
 * Each block's view.js imported the shared modules by relative path, while
 * PHP enqueued the same files by ID, with ?ver=. The browser treats the two
 * URLs as two modules, so store.js, utils.js, grid.js and favorites-modal.js
 * loaded and ran twice. And the shared modules were registered only by the
 * front end's wp_enqueue_scripts. In the block editor, which also renders
 * blocks, nothing put @wordpress/interactivity in the import map, so the
 * grid's script failed to load.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block_Type_Registry;

use function Petsync\Blocks\script_modules;

final class ScriptModulesTest extends PetTestCase {

	/**
	 * The modules a file imports, statically and dynamically.
	 *
	 * @return array{static: list<string>, dynamic: list<string>}
	 */
	private static function imports( string $file ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
		$src = (string) file_get_contents( $file );
		// Comments mention imports in prose; strings never do here.
		$src = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $src );

		preg_match_all( '/\bimport\s+(?:[\w$\s{},*]+?\s+from\s+)?[\'"]([^\'"]+)[\'"]/', $src, $static );
		preg_match_all( '/\bimport\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $src, $dynamic );

		$static  = array_values( array_unique( $static[1] ) );
		$dynamic = array_values( array_unique( $dynamic[1] ) );
		sort( $static );
		sort( $dynamic );

		return array(
			'static'  => $static,
			'dynamic' => $dynamic,
		);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function modules(): array {
		require_once dirname( __DIR__, 2 ) . '/includes/blocks/register-stores.php';

		$cases = array();
		foreach ( array_keys( script_modules() ) as $id ) {
			$cases[ $id ] = array( $id );
		}

		return $cases;
	}

	/**
	 * @dataProvider modules
	 */
	public function test_a_module_declares_exactly_what_it_imports( string $id ): void {
		$module = script_modules()[ $id ];
		$file   = PETSYNC_DIR . $module['src'];
		$this->assertFileExists( $file );

		$declared = array(
			'static'  => array(),
			'dynamic' => array(),
		);
		foreach ( $module['deps'] as $dep ) {
			if ( is_array( $dep ) ) {
				$declared[ 'dynamic' === ( $dep['import'] ?? 'static' ) ? 'dynamic' : 'static' ][] = $dep['id'];
			} else {
				$declared['static'][] = $dep;
			}
		}
		sort( $declared['static'] );
		sort( $declared['dynamic'] );

		$imports = self::imports( $file );

		foreach ( array_merge( $imports['static'], $imports['dynamic'] ) as $specifier ) {
			$this->assertDoesNotMatchRegularExpression( '#^(\.|/|https?:)#', $specifier, "$id imports $specifier by path. Import it by ID, or the browser loads a second copy." );
		}

		$this->assertSame( $declared['static'], $imports['static'], "$id: its static imports and its declared dependencies differ. The import map lists only what is declared." );
		$this->assertSame( $declared['dynamic'], $imports['dynamic'], "$id: its dynamic imports and its declared dynamic dependencies differ." );
	}

	public function test_every_import_names_a_registered_module(): void {
		$known = array_merge( array_keys( script_modules() ), array( '@wordpress/interactivity', '@wordpress/interactivity-router' ) );

		foreach ( script_modules() as $id => $module ) {
			$imports = self::imports( PETSYNC_DIR . $module['src'] );
			foreach ( array_merge( $imports['static'], $imports['dynamic'] ) as $specifier ) {
				$this->assertContains( $specifier, $known, "$id imports $specifier, which nothing registers." );
			}
		}
	}

	public function test_every_view_script_module_is_one_the_plugin_registers(): void {
		$blocks = 0;

		foreach ( glob( PETSYNC_DIR . 'blocks/*/block.json' ) as $block_json ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a block.json inside this plugin.
			$json = json_decode( (string) file_get_contents( $block_json ), true );
			if ( empty( $json['viewScriptModule'] ) ) {
				continue;
			}
			++$blocks;

			$this->assertIsString( $json['viewScriptModule'], $json['name'] );
			$this->assertArrayHasKey( $json['viewScriptModule'], script_modules(), "{$json['name']}'s viewScriptModule must be a module ID from script_modules(), not a file: a file imported its shared modules by path." );

			$type = WP_Block_Type_Registry::get_instance()->get_registered( $json['name'] );
			$this->assertSame( array( $json['viewScriptModule'] ), $type->view_script_module_ids, $json['name'] );
		}

		$this->assertSame( 8, $blocks, 'the blocks with a script of their own' );
	}

	public function test_a_module_enqueued_outside_the_front_end_resolves_its_imports(): void {
		// No wp_enqueue_scripts here, as in the block editor, which renders the
		// post being edited and so enqueues its blocks' modules.
		$this->assertSame( 0, did_action( 'wp_enqueue_scripts' ) );

		wp_enqueue_script_module( 'petsync-grid' );
		$import_map = get_echo( array( wp_script_modules(), 'print_import_map' ) );
		wp_dequeue_script_module( 'petsync-grid' );

		foreach ( array( '@wordpress/interactivity', 'petsync-store', 'petsync-utils', '@wordpress/interactivity-router' ) as $id ) {
			$this->assertStringContainsString( '"' . $id . '":', $import_map, "$id in the import map" );
		}
		$this->assertStringContainsString( 'assets/js/store.js?ver=' . PETSYNC_VERSION, $import_map, 'one URL per module, with its version' );
	}
}
