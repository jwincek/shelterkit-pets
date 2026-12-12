<?php
/**
 * Pages made for one logged-out visitor stay out of page caches, and carry
 * nothing that goes stale in one (#206).
 *
 * A page cache stored a page with the lists of the visitor it was rendered
 * for, and served it to everyone after them. The page's start-up code saved
 * those lists as each later visitor's own: a new visitor took on someone
 * else's favorites, and a returning one lost theirs. The browser side is in
 * store.js; this is the server's part:
 *
 * - a page asked for by a logged-out visitor with saved lists is marked not
 *   to be stored;
 * - only a logged-in visitor's page carries a REST nonce. A cached page's
 *   nonce dies within a day, and WordPress refuses a dead one even from a
 *   visitor who isn't logged in.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class PageCacheVisitorListsTest extends PetTestCase {

	public function tear_down(): void {
		unset( $_COOKIE['pet_favorites'], $_COOKIE['pet_comparison'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The plugin's own send_headers callback, which also shows it is hooked.
	 */
	private function marker(): callable {
		global $wp_filter;

		foreach ( $wp_filter['send_headers']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) && $function[0] instanceof \Petsync_Blocks && 'keep_visitor_lists_out_of_page_caches' === $function[1] ) {
					return $function;
				}
			}
		}

		$this->fail( 'the page-cache marking is hooked to send_headers' );
	}

	public function test_a_logged_out_visitor_with_saved_lists_is_not_cached(): void {
		$_COOKIE['pet_favorites'] = '[]';
		$_COOKIE['pet_comparison'] = '[12]';

		$this->assertTrue( call_user_func( $this->marker() ) );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );

		unset( $_COOKIE['pet_comparison'] );
		$_COOKIE['pet_favorites'] = '[34,31]';
		$this->assertTrue( call_user_func( $this->marker() ), 'favorites alone are enough' );
	}

	/**
	 * Everyone else's pages hold nothing of the visitor's, so caches keep them.
	 */
	public function test_other_visitors_are_cached(): void {
		$this->assertFalse( call_user_func( $this->marker() ), 'no cookies' );

		$_COOKIE['pet_favorites']  = '[]';
		$_COOKIE['pet_comparison'] = 'not json';
		$this->assertFalse( call_user_func( $this->marker() ), 'empty or unreadable lists' );

		$_COOKIE['pet_favorites'] = '[34]';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( call_user_func( $this->marker() ), 'a logged-in visitor: page caches do not serve them' );
	}

	/**
	 * The page's shared config, as register_stores() leaves it.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();

		return wp_interactivity_config( 'petsync' );
	}

	public function test_only_a_logged_in_visitor_gets_a_rest_nonce(): void {
		$config = $this->config();
		$this->assertSame( '', $config['nonce'] );
		$this->assertFalse( $config['loggedIn'] );

		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user );
		$config = $this->config();
		$this->assertSame( 1, wp_verify_nonce( $config['nonce'], 'wp_rest' ) );
		$this->assertTrue( $config['loggedIn'] );
	}

	/**
	 * Nothing saves the page's lists as the visitor's at start-up any more.
	 * The two callbacks that did were each block's `init`.
	 */
	public function test_no_start_up_code_saves_the_page_lists(): void {
		$dir = dirname( __DIR__, 2 ) . '/assets/js/';

		$modal = (string) file_get_contents( $dir . 'interactivity/favorites-modal.js' );
		$this->assertStringNotContainsString( "storage.set( 'favorites', getGlobalState().favorites );\n\t\t},", $modal );

		$bar = (string) file_get_contents( $dir . 'interactivity/compare-bar.js' );
		preg_match( '/\binit\(\) \{(.*?)\n\t\t\},/s', $bar, $init );
		$this->assertNotEmpty( $init, 'compare-bar.js still has its init' );
		$this->assertStringNotContainsString( "storage.set( 'comparison'", $init[1] );

		$store = (string) file_get_contents( $dir . 'store.js' );
		$this->assertStringContainsString( 'storage.own( list )', $store, 'store.js settles the lists from the visitor\'s own cookies' );
		$this->assertStringNotContainsString( 'initGlobalState', $store );
	}
}
