<?php
/**
 * \Petsync_Blocks::NAMESPACE stays an alias of BLOCK_NAMESPACE until it goes.
 *
 * PHP 8.6 deprecates a class constant called "namespace" (#240). Pets now uses
 * BLOCK_NAMESPACE, and keeps NAMESPACE, marked deprecated, for code outside
 * Pets until the next major release. Delete this test with the constant.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class BlockNamespaceTest extends PetTestCase {

	public function test_the_deprecated_name_still_gives_the_block_namespace(): void {
		$this->assertSame( 'petsync', \Petsync_Blocks::BLOCK_NAMESPACE );
		$this->assertSame( \Petsync_Blocks::BLOCK_NAMESPACE, \Petsync_Blocks::NAMESPACE );
	}

	public function test_only_the_deprecated_constant_still_uses_the_old_name(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-petsync-blocks.php' );

		$this->assertSame( 0, substr_count( $source, 'self::NAMESPACE' ), 'Pets reads BLOCK_NAMESPACE.' );
		$this->assertSame( 1, substr_count( $source, 'const NAMESPACE' ) );
	}
}
