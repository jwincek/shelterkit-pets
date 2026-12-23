<?php
/**
 * Every page with a pet block gets the global store and its state.
 *
 * The favorite and compare buttons read the `petsync` store's state. Where it
 * is missing, each of them throws "Cannot read properties of undefined
 * (reading 'includes')" and the buttons do nothing. Two gaps let that happen:
 *
 *   1. should_enqueue() tested the queried post with has_block( 'petsync/' ).
 *      has_block() needs a full block name followed by a space, so it never
 *      matched. Block themes hid it, because every page passes the is_page()
 *      check that follows; a post on any theme, and a page on a classic theme,
 *      went without.
 *   2. should_enqueue() decides from the request, so it cannot see a pet block
 *      in a template part on a post or an archive, in a synced pattern or in
 *      a widget, wherever "Meet our pets" (#187) can go.
 *
 * Found in a browser on Twenty Twenty-One with the "Adoptable pets page"
 * pattern: Compare did nothing and the console showed the error above.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class GlobalStoreLoadTest extends PetTestCase {

	/** @var mixed */
	private $saved_interactivity;

	/** @var int|null */
	private $saved_enqueue_count;

	public function set_up(): void {
		parent::set_up();

		// One WP_Interactivity_API serves the whole run; start each test with
		// an empty one and put the original back afterwards.
		$this->saved_interactivity   = $GLOBALS['wp_interactivity'] ?? null;
		$GLOBALS['wp_interactivity'] = null;
		$this->saved_enqueue_count   = $GLOBALS['wp_actions']['wp_enqueue_scripts'] ?? null;
		$this->set_enqueue_count( null );
	}

	public function tear_down(): void {
		$GLOBALS['wp_interactivity'] = $this->saved_interactivity;
		$this->set_enqueue_count( $this->saved_enqueue_count );
		wp_dequeue_style( \Petsync_Blocks::BLOCK_NAMESPACE . '-frontend' );
		wp_dequeue_script_module( 'petsync-store' );
		parent::tear_down();
	}

	/**
	 * Set what did_action( 'wp_enqueue_scripts' ) returns: null for never.
	 */
	private function set_enqueue_count( ?int $count ): void {
		if ( null === $count ) {
			unset( $GLOBALS['wp_actions']['wp_enqueue_scripts'] );
		} else {
			$GLOBALS['wp_actions']['wp_enqueue_scripts'] = $count; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored in tear_down().
		}
	}

	/**
	 * A fresh instance, without the hooks the plugin's own one already added.
	 */
	private function blocks(): \Petsync_Blocks {
		return ( new \ReflectionClass( \Petsync_Blocks::class ) )->newInstanceWithoutConstructor();
	}

	private function loaded(): bool {
		$state = wp_interactivity_state( 'petsync' );

		return isset( $state['comparisonMax'] ) && wp_style_is( \Petsync_Blocks::BLOCK_NAMESPACE . '-frontend', 'enqueued' );
	}

	private function view_post( string $content ): void {
		$post_id = self::factory()->post->create(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		$this->assertTrue( is_single(), 'the test needs a single post, which is not a page' );
	}

	public function test_a_post_with_a_pet_block_loads_the_store(): void {
		$this->view_post( '<!-- wp:petsync/pet-slider {"align":"wide"} /-->' );

		$this->blocks()->enqueue_interactivity();

		$this->assertTrue( $this->loaded() );
	}

	public function test_a_post_without_one_loads_nothing(): void {
		$this->view_post( "<!-- wp:paragraph -->\n<p>petsync/ is mentioned, not used.</p>\n<!-- /wp:paragraph -->" );

		$this->blocks()->enqueue_interactivity();

		$this->assertFalse( $this->loaded() );
	}

	/**
	 * A block theme renders its template before wp_head: the block is noted,
	 * and the load waits for wp_enqueue_scripts, as it does for pages.
	 *
	 * The store's state is registered at once, though: WordPress works out
	 * the block's directives as it renders, from the state there by then
	 * (#264).
	 */
	public function test_a_block_rendered_before_wp_head_loads_at_enqueue(): void {
		$this->go_to( get_tag_link( self::factory()->tag->create() ) );
		$blocks = $this->blocks();

		$blocks->note_pet_block( array( 'blockName' => 'petsync/pet-slider' ) );
		$this->assertFalse( $this->loaded(), 'too early: a block theme prints styles and modules in wp_head' );
		$this->assertArrayHasKey( 'comparisonMax', wp_interactivity_state( 'petsync' ), 'the state is there for the block' );
		$this->assertArrayHasKey( 'isFavorited', wp_interactivity_state( 'petsync' ), 'with the store getters' );
		$this->assertArrayHasKey( 'restUrl', wp_interactivity_config( 'petsync' ) );

		$blocks->enqueue_interactivity();
		$this->assertTrue( $this->loaded() );
	}

	/**
	 * The state is registered once, whichever comes first, so a later block
	 * or the load at wp_enqueue_scripts doesn't merge it in a second time.
	 */
	public function test_the_state_is_registered_once(): void {
		$this->go_to( get_tag_link( self::factory()->tag->create() ) );
		$blocks = $this->blocks();

		$blocks->note_pet_block( array( 'blockName' => 'petsync/pet-slider' ) );
		wp_interactivity_state( 'petsync', array( 'comparisonMax' => 99 ) );
		$blocks->note_pet_block( array( 'blockName' => 'petsync/pet-card' ) );
		$blocks->enqueue_interactivity();

		$this->assertSame( 99, wp_interactivity_state( 'petsync' )['comparisonMax'] );
	}

	/**
	 * A classic theme renders content after wp_head and prints script modules
	 * in the footer, so the block loads the store itself.
	 */
	public function test_a_block_rendered_after_wp_head_loads_at_once(): void {
		$this->go_to( get_tag_link( self::factory()->tag->create() ) );
		$this->set_enqueue_count( 1 );

		$this->blocks()->note_pet_block( array( 'blockName' => 'petsync/pet-listing-grid' ) );

		$this->assertTrue( $this->loaded() );
	}

	public function test_other_blocks_load_nothing(): void {
		$this->go_to( get_tag_link( self::factory()->tag->create() ) );
		$this->set_enqueue_count( 1 );
		$blocks = $this->blocks();

		$block = array( 'blockName' => 'core/paragraph' );
		$this->assertSame( $block, $blocks->note_pet_block( $block ) );
		$blocks->note_pet_block( array( 'blockName' => null ) );
		$blocks->note_pet_block( '' );

		$this->assertFalse( $this->loaded() );
	}

	/**
	 * The plugin's own instance keeps its once-per-request flags for the whole
	 * run, so look for the hook rather than render through it.
	 */
	public function test_the_filter_is_hooked(): void {
		$hooked = false;
		foreach ( $GLOBALS['wp_filter']['render_block_data']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) && $function[0] instanceof \Petsync_Blocks && 'note_pet_block' === $function[1] ) {
					$hooked = true;
				}
			}
		}

		$this->assertTrue( $hooked, 'render_block_data must reach note_pet_block()' );
	}
}
