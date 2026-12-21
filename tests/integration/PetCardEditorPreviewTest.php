<?php
/**
 * Pet Card previews the pet it is placed with, in the post editor too (#219).
 *
 * The editor previews a server-rendered block through core's block-renderer
 * endpoint. Inside a post or page, ServerSideRender sends that post's ID, so
 * a Pet Card in a Query Loop of pets on a page asked for a preview of the
 * page, found no pet, and showed "Block rendered as empty." Blocks that show
 * "this pet" now pass the pet from their context as `post_id`, and Pet Card
 * shows a placeholder when there is none.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_REST_Request;

final class PetCardEditorPreviewTest extends PetTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function render_card( int $post_id ): string {
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/petsync/pet-card' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array() );
		$request->set_param( 'post_id', $post_id );

		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error(), 'the preview request must succeed' );

		return trim( wp_strip_all_tags( (string) ( $response->get_data()['rendered'] ?? '' ) ) );
	}

	public function test_a_preview_given_the_pet_shows_that_pet(): void {
		$pet = $this->make_manual_pet( array( 'post_title' => 'Marigold' ) );
		wp_set_object_terms( $pet, 'Available', 'vcps_pet_status' );

		$this->assertStringContainsString( 'Marigold', $this->render_card( $pet ) );
	}

	public function test_a_preview_given_the_page_it_sits_on_shows_nothing(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertSame( '', $this->render_card( $page ), 'what the editor sent before #219' );
	}

	/**
	 * Every block whose block.json reads postId from its context, and that the
	 * editor previews from the server, must send that post with the preview.
	 */
	public function test_previews_of_blocks_that_read_the_post_send_it(): void {
		$root = dirname( __DIR__, 2 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file inside this plugin.
		$script = (string) file_get_contents( $root . '/assets/js/blocks-editor.js' );

		preg_match_all( '/el\(\s*ServerSideRender,\s*\{(.*?)\}\s*\)/s', $script, $calls );
		$previews = array();
		foreach ( $calls[1] as $call ) {
			if ( preg_match( "/block:\s*'petsync\/([a-z-]+)'/", $call, $name ) ) {
				$previews[ $name[1] ] = $call;
			}
		}

		$checked = array();
		foreach ( glob( $root . '/blocks/*/block.json' ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a block.json inside this plugin.
			$json = json_decode( (string) file_get_contents( $file ), true );
			$name = basename( dirname( $file ) );
			if ( ! in_array( 'postId', (array) ( $json['usesContext'] ?? array() ), true ) || ! isset( $previews[ $name ] ) ) {
				continue;
			}
			$checked[] = $name;
			$this->assertStringContainsString( 'urlQueryArgs', $previews[ $name ], "petsync/$name must send its post with the preview" );
		}

		$this->assertContains( 'pet-card', $checked );
		$this->assertContains( 'pet-slider', $checked );
	}
}
