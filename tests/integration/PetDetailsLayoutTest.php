<?php
/**
 * Every Pet Details is laid out the same way on the site, whatever its
 * markup saved (#174).
 *
 * Pet Details used to keep a Layout Style, Sidebar or Stacked, in an attribute
 * named `layout`, the name WordPress's layout support uses. The plugin's
 * template saved `{"layout":"sidebar"}`, which WordPress read as a layout
 * with no type, so the block rendered as flow. A Pet Details inserted from the
 * inserter saved no `layout`, so it got the support's default, constrained,
 * while the editor showed flow. The setting is gone and the default is flow,
 * so all of them now render alike, and markup saved before keeps working.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use WP_Block;

final class PetDetailsLayoutTest extends PetTestCase {

	/**
	 * Pet Details' opening tag, rendered for a pet from the given markup.
	 */
	private function article( string $attrs, int $pet ): string {
		$blocks = parse_blocks( "<!-- wp:petsync/pet-details {$attrs}--><!-- wp:paragraph --><p>About</p><!-- /wp:paragraph --><!-- /wp:petsync/pet-details -->" );
		$html   = ( new WP_Block(
			$blocks[0],
			array(
				'postId'   => $pet,
				'postType' => 'vcps_pet',
			)
		) )->render();

		$this->assertSame( 1, preg_match( '/<article\b[^>]*>/', $html, $tag ), 'Pet Details renders its <article>' );
		$this->assertStringContainsString( '>About</p>', $html, 'and its inner blocks' );

		return $tag[0];
	}

	public function test_every_pet_details_renders_with_the_flow_layout_whatever_it_saved(): void {
		$pet = $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) );

		$saved = array(
			'the template before 3.1.0' => '{"layout":"sidebar"} ',
			'a Stacked block'           => '{"layout":"stacked"} ',
			'the inserter'              => '',
		);

		foreach ( $saved as $from => $attrs ) {
			$article = $this->article( $attrs, $pet );

			$this->assertMatchesRegularExpression( '/class="[^"]*\bis-layout-flow\b/', $article, $from );
			$this->assertStringNotContainsString( 'is-layout-constrained', $article, $from );
			$this->assertStringNotContainsString( 'has-global-padding', $article, $from );
			$this->assertStringNotContainsString( 'pet-details--', $article, "$from: the Layout Style class is gone" );
		}
	}

	public function test_the_plugins_template_saves_no_layout_for_pet_details(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a template inside this plugin.
		$template = (string) file_get_contents( PETSYNC_DIR . 'templates/single-vcps_pet.html' );

		$this->assertStringContainsString( '<!-- wp:petsync/pet-details -->', $template );
	}
}
