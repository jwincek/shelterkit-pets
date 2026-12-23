<?php
/**
 * Migration 15: the old default colors come off saved Adopt cards.
 *
 * Every release before 3.5.0 wrote the Adopt card's navy gradient and white
 * text into its markup, in the pet template and from the editor's Adopt
 * block. Since 3.5.0 the card takes the shared accent, but colors written
 * into it win, so a saved copy stayed navy (#233).
 *
 * These tests hold the migration to five things:
 *
 * - a saved card comes out exactly as the bundled template now writes it,
 *   with everything else in the post unchanged byte for byte;
 * - colors staff picked stay, and only Adopt cards are touched;
 * - templates, patterns and posts are fixed, and revisions are not, with no
 *   revision added and no modified date changed;
 * - a second run writes nothing;
 * - a post it cannot save is tried again.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Templates;

final class AdoptCardMigrationTest extends PetTestCase {

	/**
	 * The Adopt card's comment and opening tag as releases before 3.5.0 wrote them.
	 */
	private const OLD_CARD = '<!-- wp:group {"className":"pet-adoption-cta__card","style":{"color":{"gradient":"linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)","text":"#ffffff"}}} -->' . "\n\t\t\t"
		. '<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)">';

	/**
	 * The same as the bundled template writes them now.
	 */
	private const NEW_CARD = '<!-- wp:group {"className":"pet-adoption-cta__card"} -->' . "\n\t\t\t"
		. '<div class="wp-block-group pet-adoption-cta__card">';

	/**
	 * UPDATE statements run against the posts table.
	 *
	 * @var string[]
	 */
	private array $updates = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'query', array( $this, 'record_update' ) );
	}

	public function tear_down(): void {
		remove_filter( 'query', array( $this, 'record_update' ) );
		parent::tear_down();
	}

	/**
	 * @param string $query SQL.
	 * @return string The same.
	 */
	public function record_update( $query ) {
		global $wpdb;
		if ( is_string( $query ) && str_starts_with( ltrim( $query ), "UPDATE `{$wpdb->posts}`" ) ) {
			$this->updates[] = $query;
		}
		return $query;
	}

	/**
	 * A pet template's markup around an Adopt card, with something KSES
	 * would strip from it for a visitor who cannot post unfiltered HTML.
	 *
	 * @param string $card The card's comment and opening tag.
	 */
	private function template( string $card ): string {
		return "<!-- wp:template-part {\"slug\":\"header\",\"tagName\":\"header\"} /-->\n\n"
			. "<!-- wp:html -->\n<iframe src=\"https://example.org/map\" title=\"Map\"></iframe>\n<!-- /wp:html -->\n\n"
			. "\t\t<!-- wp:petsync/pet-adoption-cta -->\n\n\t\t\t"
			. $card
			. "\n\n\t\t\t\t<!-- wp:group {\"className\":\"pet-adoption-cta__content\",\"layout\":{\"type\":\"flex\",\"orientation\":\"vertical\",\"flexWrap\":\"nowrap\"}} -->\n"
			. "\t\t\t\t<div class=\"wp-block-group pet-adoption-cta__content\">\n"
			. "\t\t\t\t\t<!-- wp:heading {\"level\":2,\"className\":\"pet-adoption-cta__title\",\"metadata\":{\"bindings\":{\"content\":{\"source\":\"petsync/pet-data\",\"args\":{\"key\":\"adoption_title\"}}}}} -->\n"
			. "\t\t\t\t\t<h2 class=\"wp-block-heading pet-adoption-cta__title\">Adopt [Pet Name]</h2>\n"
			. "\t\t\t\t\t<!-- /wp:heading -->\n"
			. "\t\t\t\t\t<!-- wp:petsync/adoption-fee /-->\n"
			. "\t\t\t\t</div>\n\t\t\t\t<!-- /wp:group -->\n\n"
			. "\t\t\t\t<!-- wp:petsync/adoption-action /-->\n\n"
			. "\t\t\t</div>\n\t\t\t<!-- /wp:group -->\n\n"
			. "\t\t<!-- /wp:petsync/pet-adoption-cta -->\n\n"
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * A pet template saved in the Site Editor.
	 *
	 * @param string $content Its markup.
	 */
	private function saved_template( string $content ): int {
		$id = $this->post(
			array(
				'post_type'   => 'wp_template',
				'post_name'   => 'single-vcps_pet',
				'post_status' => 'publish',
			),
			$content
		);
		wp_set_post_terms( $id, array( Petsync_Templates::THEME_NAMESPACE ), 'wp_theme' );

		return $id;
	}

	/**
	 * A post holding exactly this markup.
	 *
	 * Written to the table directly, as the editor's own save leaves it.
	 * wp_insert_post() would run it through KSES for a user who cannot post
	 * unfiltered HTML, which re-serializes every block and strips the iframe.
	 *
	 * @param array<string, mixed> $args    Post fields.
	 * @param string               $content Its markup.
	 */
	private function post( array $args, string $content ): int {
		global $wpdb;
		$id = self::factory()->post->create( $args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- writes the row as the editor leaves it; the cache is cleared below.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		return $id;
	}

	private function content( int $id ): string {
		global $wpdb;
		// Read the table, not the cache, so a stale cache cannot pass the test.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the raw row the migration rewrites.
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $id ) );
	}

	/**
	 * An Adopt card's group, with its own attributes and opening tag.
	 *
	 * @param string $attrs Its comment's attributes.
	 * @param string $tag   Its opening tag.
	 */
	private function card( string $attrs, string $tag ): string {
		return "<!-- wp:group {$attrs} -->\n\t\t\t{$tag}";
	}

	public function test_a_saved_pet_template_comes_out_as_the_bundled_one_writes_the_card(): void {
		$id            = $this->saved_template( $this->template( self::OLD_CARD ) );
		$this->updates = array();

		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		$this->assertSame( $this->template( self::NEW_CARD ), $this->content( $id ), 'only the card changes, and the iframe KSES would strip stays' );
		$this->assertCount( 1, $this->updates );
	}

	public function test_the_card_it_leaves_is_the_one_the_plugin_ships(): void {
		$bundled = Petsync_Templates::markup( 'templates', 'single-vcps_pet' );

		$this->assertStringContainsString( '<!-- wp:group {"className":"pet-adoption-cta__card"} -->', $bundled );
		$this->assertStringContainsString( '<div class="wp-block-group pet-adoption-cta__card">', $bundled );
		$this->assertStringNotContainsString( Petsync_Templates::OLD_ADOPT_CARD_GRADIENT, $bundled );
		$this->assertSame( $bundled, Petsync_Templates::without_old_adopt_card_colors( $bundled ) );
	}

	public function test_the_card_then_renders_without_colors_of_its_own(): void {
		$id = $this->saved_template( $this->template( self::OLD_CARD ) );
		Petsync_Templates::drop_old_adopt_card_colors();

		$card = null;
		foreach ( parse_blocks( $this->content( $id ) ) as $block ) {
			if ( 'petsync/pet-adoption-cta' === $block['blockName'] ) {
				$card = $block['innerBlocks'][0];
			}
		}

		$this->assertNotNull( $card );
		$this->assertSame( array( 'className' => 'pet-adoption-cta__card' ), $card['attrs'] );

		$html = render_block( $card );
		$this->assertStringNotContainsString( '1e3a5f', $html );
		$this->assertStringNotContainsString( 'has-background', $html );
		$this->assertStringNotContainsString( 'has-text-color', $html );
	}

	public function test_running_it_again_writes_nothing(): void {
		$id = $this->saved_template( $this->template( self::OLD_CARD ) );
		Petsync_Templates::drop_old_adopt_card_colors();
		$after         = $this->content( $id );
		$this->updates = array();

		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		$this->assertSame( array(), $this->updates );
		$this->assertSame( $after, $this->content( $id ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}> A recolored card's attributes and
	 *                                                                         opening tag, then both as the
	 *                                                                         migration should leave them.
	 */
	public static function staff_colors(): array {
		$old = 'linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)';

		return array(
			'their own gradient'                => array(
				'{"className":"pet-adoption-cta__card","style":{"color":{"gradient":"linear-gradient(135deg, #7b2cbf 0%, #9d4edd 100%)","text":"#ffffff"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:linear-gradient(135deg, #7b2cbf 0%, #9d4edd 100%)">',
				'{"className":"pet-adoption-cta__card","style":{"color":{"gradient":"linear-gradient(135deg, #7b2cbf 0%, #9d4edd 100%)","text":"#ffffff"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:linear-gradient(135deg, #7b2cbf 0%, #9d4edd 100%)">',
			),
			'their own text color'              => array(
				'{"className":"pet-adoption-cta__card","style":{"color":{"gradient":"' . $old . '","text":"#fff8e1"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#fff8e1;background:' . $old . '">',
				'{"className":"pet-adoption-cta__card","style":{"color":{"text":"#fff8e1"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color" style="color:#fff8e1">',
			),
			'a text color from the palette'     => array(
				'{"className":"pet-adoption-cta__card","textColor":"base","style":{"color":{"gradient":"' . $old . '"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-base-color has-text-color has-background" style="background:' . $old . '">',
				'{"className":"pet-adoption-cta__card","textColor":"base"}',
				'<div class="wp-block-group pet-adoption-cta__card has-base-color has-text-color">',
			),
			'padding and a layout'              => array(
				'{"className":"pet-adoption-cta__card","style":{"color":{"gradient":"' . $old . '","text":"#ffffff"},"spacing":{"padding":{"top":"var:preset|spacing|40"}}},"layout":{"type":"constrained"}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:' . $old . ';padding-top:var(--wp--preset--spacing--40)">',
				'{"className":"pet-adoption-cta__card","style":{"spacing":{"padding":{"top":"var:preset|spacing|40"}}},"layout":{"type":"constrained"}}',
				'<div class="wp-block-group pet-adoption-cta__card" style="padding-top:var(--wp--preset--spacing--40)">',
			),
			'another class and an empty object' => array(
				'{"className":"is-style-rounded pet-adoption-cta__card","style":{"color":{"gradient":"' . $old . '","text":"#FFFFFF"}},"metadata":{"bindings":{}}}',
				'<div class="wp-block-group is-style-rounded pet-adoption-cta__card has-text-color has-background" style="color:#FFFFFF;background:' . $old . '">',
				'{"className":"is-style-rounded pet-adoption-cta__card","metadata":{"bindings":{}}}',
				'<div class="wp-block-group is-style-rounded pet-adoption-cta__card">',
			),
		);
	}

	/**
	 * @dataProvider staff_colors
	 */
	public function test_colors_staff_picked_stay( string $attrs, string $tag, string $want_attrs, string $want_tag ): void {
		$id = $this->saved_template( $this->template( $this->card( $attrs, $tag ) ) );

		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		$this->assertSame( $this->template( $this->card( $want_attrs, $want_tag ) ), $this->content( $id ) );
	}

	public function test_only_adopt_cards_are_touched(): void {
		$gradient = Petsync_Templates::OLD_ADOPT_CARD_GRADIENT;
		$other    = $this->card(
			'{"className":"donate-banner","style":{"color":{"gradient":"' . $gradient . '","text":"#ffffff"}}}',
			'<div class="wp-block-group donate-banner has-text-color has-background" style="color:#ffffff;background:' . $gradient . '">'
		);
		$content  = $this->template( self::NEW_CARD ) . "\n" . $other . "</div>\n<!-- /wp:group -->";
		$id       = $this->saved_template( $content );

		$this->updates = array();
		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		$this->assertSame( $content, $this->content( $id ) );
		$this->assertSame( array(), $this->updates );
	}

	/**
	 * @return array<string, array{0: string, 1: string}> A group's attributes and opening tag that disagree
	 *                                                    about whether it is an Adopt card.
	 */
	public static function hand_edited(): array {
		$old = 'linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)';

		return array(
			'the class only in the wrapper' => array(
				'{"className":"donate-banner","style":{"color":{"gradient":"' . $old . '","text":"#ffffff"}}}',
				'<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:' . $old . '">',
			),
			'the class only in the comment' => array(
				'{"className":"pet-adoption-cta__card","style":{"color":{"gradient":"' . $old . '","text":"#ffffff"}}}',
				'<div class="wp-block-group donate-banner has-text-color has-background" style="color:#ffffff;background:' . $old . '">',
			),
		);
	}

	/**
	 * Markup edited by hand, where the comment and the wrapper disagree, is
	 * not the editor's, so it is not rewritten either.
	 *
	 * @dataProvider hand_edited
	 */
	public function test_a_group_is_a_card_only_if_its_comment_and_wrapper_agree( string $attrs, string $tag ): void {
		$content = $this->template( self::NEW_CARD ) . "\n" . $this->card( $attrs, $tag ) . "</div>\n<!-- /wp:group -->";
		$id      = $this->saved_template( $content );

		$this->updates = array();
		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		$this->assertSame( $content, $this->content( $id ) );
		$this->assertSame( array(), $this->updates );
	}

	public function test_patterns_and_posts_are_fixed_and_revisions_are_not(): void {
		$old     = $this->template( self::OLD_CARD );
		$page    = $this->post( array( 'post_type' => 'page' ), $old );
		$pattern = $this->post( array( 'post_type' => 'wp_block' ), $old );
		$part    = $this->post( array( 'post_type' => 'wp_template_part' ), $old );
		$draft   = $this->post(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
			),
			$old
		);
		$history = $this->post(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $page,
				'post_name'   => "{$page}-revision-v1",
			),
			$old
		);

		$modified  = get_post( $page )->post_modified_gmt;
		$revisions = count( wp_get_post_revisions( $page ) );

		$this->assertTrue( Petsync_Templates::drop_old_adopt_card_colors() );

		foreach ( array( $page, $pattern, $part, $draft ) as $id ) {
			$this->assertSame( $this->template( self::NEW_CARD ), $this->content( $id ), get_post_type( $id ) . ' is fixed' );
		}
		$this->assertSame( $old, $this->content( $history ), 'a revision is history, and is left as it was' );
		$this->assertSame( $modified, get_post( $page )->post_modified_gmt );
		$this->assertCount( $revisions, wp_get_post_revisions( $page ), 'no revision is added' );
	}

	public function test_the_cache_shows_the_change(): void {
		$id = $this->saved_template( $this->template( self::OLD_CARD ) );
		get_post( $id );

		Petsync_Templates::drop_old_adopt_card_colors();

		$this->assertSame( $this->template( self::NEW_CARD ), get_post( $id )->post_content );
	}

	public function test_the_rail_runs_it_on_a_site_at_14(): void {
		update_option( 'petsync_db_version', 14, true );
		$id = $this->saved_template( $this->template( self::OLD_CARD ) );

		$result = petsync_run_migrations();

		$this->assertSame( range( 15, PETSYNC_DB_VERSION ), $result['ran'] );
		$this->assertSame( PETSYNC_DB_VERSION, (int) get_option( 'petsync_db_version' ) );
		$this->assertSame( $this->template( self::NEW_CARD ), $this->content( $id ) );
	}

	public function test_a_post_it_cannot_save_is_tried_again(): void {
		global $wpdb;
		update_option( 'petsync_db_version', 14, true );
		$id   = $this->saved_template( $this->template( self::OLD_CARD ) );
		$fail = static fn( $query ) => is_string( $query ) && str_starts_with( ltrim( $query ), "UPDATE `{$wpdb->posts}`" )
			? 'UPDATE petsync_no_such_table SET a = 1'
			: $query;

		add_filter( 'query', $fail );
		$errors = $wpdb->suppress_errors( true );
		$result = petsync_run_migrations();
		$wpdb->suppress_errors( $errors );
		remove_filter( 'query', $fail );

		$this->assertSame( 15, $result['failed'] );
		$this->assertSame( 14, (int) get_option( 'petsync_db_version' ), 'recorded as done, it would never run again' );
		$this->assertSame( $this->template( self::OLD_CARD ), $this->content( $id ) );

		$this->assertSame( range( 15, PETSYNC_DB_VERSION ), petsync_run_migrations()['ran'] );
		$this->assertSame( $this->template( self::NEW_CARD ), $this->content( $id ) );
	}
}
