<?php
/**
 * Status and species are chosen from a list, never typed.
 *
 * Quick Edit showed both as free text, and WordPress turns a name that matches
 * no term into a new term. "Adoptd" became a status none of the plugin's rules
 * recognise, so the pet silently stopped taking applications, and anyone who
 * could edit the pet could do it, Authors included (#157). These cover the
 * server side of the dropdowns that replaced the box, in Quick Edit, Bulk Edit
 * and the "Mark adopted" row action. The block editor's dropdown is
 * assets/js/term-choice.js, configured by Term_Choice::editor_config().
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Term_Choice;
use Petsync_Kennel_Cards;
use Petsync_Pet_List;
use WPDieException;

final class TermChoiceTest extends PetTestCase {

	private Petsync_Pet_List $list;

	public function set_up(): void {
		parent::set_up();
		$this->list = new Petsync_Pet_List();
	}

	public function tear_down(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['HTTP_REFERER'] );
		parent::tear_down();
	}

	// ── Which taxonomies ─────────────────────────────────────────────────────

	public function test_status_and_species_leave_quick_edits_free_text_box(): void {
		$this->assertSame( array( 'vcps_pet_status', 'vcps_pet_animal' ), array_keys( Term_Choice::taxonomies() ) );

		$this->assertFalse( get_taxonomy( 'vcps_pet_status' )->show_in_quick_edit );
		$this->assertFalse( get_taxonomy( 'vcps_pet_animal' )->show_in_quick_edit );
		$this->assertTrue( get_taxonomy( 'vcps_pet_breed' )->show_in_quick_edit, 'breeds are an open list, and stay free text' );
	}

	// ── Term_Choice::choose() ────────────────────────────────────────────────

	public function test_choosing_gives_the_pet_exactly_that_one_term(): void {
		$this->as( 'editor' );
		$pet = $this->make_manual_pet();
		wp_set_object_terms( $pet, array( 'available', 'hold' ), 'vcps_pet_status' );

		$this->assertTrue( Term_Choice::choose( $pet, 'vcps_pet_status', $this->status( 'pending' ) ) );
		$this->assertSame( array( 'pending' ), $this->slugs( $pet, 'vcps_pet_status' ) );
	}

	public function test_choosing_never_creates_a_term(): void {
		$this->as( 'editor' );
		$pet    = $this->make_manual_pet();
		$breed  = wp_insert_term( 'Beagle', 'vcps_pet_breed' );
		$before = wp_count_terms( array( 'taxonomy' => 'vcps_pet_status' ) );

		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_status', 999999 ), 'no such term' );
		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_status', (int) $breed['term_id'] ), 'a term of another taxonomy' );
		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_status', -1 * $this->status( 'adopted' ) ), 'a negative ID is not the positive one' );
		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_breed', (int) $breed['term_id'] ), 'breed is not single-choice' );

		$this->assertSame( $before, wp_count_terms( array( 'taxonomy' => 'vcps_pet_status' ) ) );
		$this->assertSame( array( 'available' ), $this->slugs( $pet, 'vcps_pet_status' ) );
	}

	public function test_none_only_where_a_pet_may_have_none(): void {
		$this->as( 'editor' );
		$pet = $this->make_manual_pet();
		wp_set_object_terms( $pet, 'Dog', 'vcps_pet_animal' );

		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_status', 0 ), 'a pet always has a status' );
		$this->assertSame( array( 'available' ), $this->slugs( $pet, 'vcps_pet_status' ) );

		$this->assertTrue( Term_Choice::choose( $pet, 'vcps_pet_animal', 0 ) );
		$this->assertSame( array(), $this->slugs( $pet, 'vcps_pet_animal' ) );
	}

	public function test_a_synced_pet_is_left_to_its_platform(): void {
		$this->as( 'administrator' );
		$pet = $this->make_synced_pet();
		wp_set_object_terms( $pet, 'available', 'vcps_pet_status' );

		$this->assertTrue( Term_Choice::is_locked( $pet ) );
		$this->assertFalse( Term_Choice::choose( $pet, 'vcps_pet_status', $this->status( 'adopted' ) ) );
		$this->assertSame( array( 'available' ), $this->slugs( $pet, 'vcps_pet_status' ), 'the next sync would put it back anyway' );
	}

	public function test_only_someone_who_may_edit_the_pet_can_choose(): void {
		$author = $this->as( 'author' );
		$own    = $this->make_manual_pet( array( 'post_author' => $author ) );
		$theirs = $this->make_manual_pet( array( 'post_author' => self::factory()->user->create( array( 'role' => 'author' ) ) ) );

		$this->assertTrue( Term_Choice::choose( $own, 'vcps_pet_status', $this->status( 'hold' ) ) );
		$this->assertFalse( Term_Choice::choose( $theirs, 'vcps_pet_status', $this->status( 'hold' ) ) );

		$this->as( 'subscriber' );
		$this->assertFalse( Term_Choice::choose( $own, 'vcps_pet_status', $this->status( 'pending' ) ) );
	}

	// ── Quick Edit ───────────────────────────────────────────────────────────

	public function test_quick_edit_offers_a_dropdown_of_existing_terms(): void {
		$this->as( 'editor' );
		wp_insert_term( 'Dog', 'vcps_pet_animal' );

		$status = get_echo( array( $this->list, 'print_quick_edit_field' ), array( 'taxonomy-vcps_pet_status', 'vcps_pet' ) );
		$this->assertStringContainsString( 'name="petsync_choice[vcps_pet_status]"', $status );
		foreach ( array( 'available', 'pending', 'adopted', 'hold' ) as $slug ) {
			$this->assertStringContainsString( 'value="' . $this->status( $slug ) . '"', $status );
		}
		$this->assertStringNotContainsString( '<textarea', $status );
		$this->assertStringNotContainsString( 'value="0"', $status, 'no None: a pet always has a status' );

		$species = get_echo( array( $this->list, 'print_quick_edit_field' ), array( 'taxonomy-vcps_pet_animal', 'vcps_pet' ) );
		$this->assertStringContainsString( '>Dog<', $species );
		$this->assertStringContainsString( 'value="0"', $species, 'a pet may have no species' );

		$this->assertSame( '', get_echo( array( $this->list, 'print_quick_edit_field' ), array( 'taxonomy-vcps_pet_breed', 'vcps_pet' ) ), 'breed keeps WordPress\'s own box' );
		$this->assertSame( '', get_echo( array( $this->list, 'print_quick_edit_field' ), array( 'taxonomy-vcps_pet_status', 'post' ) ) );

		$this->make_synced_pet();
		$bulk = get_echo( array( $this->list, 'print_bulk_edit_field' ), array( 'taxonomy-vcps_pet_status', 'vcps_pet' ) );
		$this->assertStringContainsString( '<option value="">', $bulk, 'Bulk Edit starts at no change' );
		$this->assertStringNotContainsString( 'keep what the platform sends', $bulk, 'the note about synced pets comes once, under the last dropdown' );
		$this->assertStringContainsString( 'keep what the platform sends', get_echo( array( $this->list, 'print_bulk_edit_field' ), array( 'taxonomy-vcps_pet_animal', 'vcps_pet' ) ) );

		$this->as( 'subscriber' );
		$this->assertSame( '', get_echo( array( $this->list, 'print_quick_edit_field' ), array( 'taxonomy-vcps_pet_status', 'vcps_pet' ) ) );
	}

	public function test_each_row_carries_its_terms_for_quick_edit_to_read(): void {
		$manual = get_post( $this->make_manual_pet() );
		$synced = get_post( $this->make_synced_pet() );
		wp_set_object_terms( $synced->ID, 'hold', 'vcps_pet_status' );

		$data = get_echo( array( $this->list, 'print_inline_data' ), array( $manual ) );
		$this->assertStringContainsString( '<div class="petsync-choice" data-taxonomy="vcps_pet_status">' . $this->status( 'available' ) . '</div>', $data );
		$this->assertStringContainsString( '<div class="petsync-choice" data-taxonomy="vcps_pet_animal">0</div>', $data );
		$this->assertStringNotContainsString( 'petsync-locked', $data );

		$this->assertStringContainsString( 'petsync-locked', get_echo( array( $this->list, 'print_inline_data' ), array( $synced ) ) );
	}

	public function test_quick_edit_saves_the_choice_and_nothing_typed(): void {
		$this->as( 'editor' );
		$pet = $this->make_manual_pet();
		$dog = wp_insert_term( 'Dog', 'vcps_pet_animal' );

		$this->quick_edit(
			$pet,
			array(
				'vcps_pet_status' => (string) $this->status( 'pending' ),
				'vcps_pet_animal' => (string) $dog['term_id'],
			)
		);
		$this->assertSame( array( 'pending' ), $this->slugs( $pet, 'vcps_pet_status' ) );
		$this->assertSame( array( 'dog' ), $this->slugs( $pet, 'vcps_pet_animal' ) );

		$terms = wp_count_terms( array( 'taxonomy' => 'vcps_pet_status' ) );
		$this->quick_edit( $pet, array( 'vcps_pet_status' => 'Adoptd' ) );
		$this->assertSame( array( 'pending' ), $this->slugs( $pet, 'vcps_pet_status' ), 'a name is not a choice' );
		$this->assertSame( $terms, wp_count_terms( array( 'taxonomy' => 'vcps_pet_status' ) ), 'and creates nothing' );
	}

	public function test_quick_edit_needs_its_nonce(): void {
		$this->as( 'editor' );
		$pet = $this->make_manual_pet();

		$this->quick_edit( $pet, array( 'vcps_pet_status' => (string) $this->status( 'adopted' ) ), 'not-a-nonce' );

		$this->assertSame( array( 'available' ), $this->slugs( $pet, 'vcps_pet_status' ) );
	}

	public function test_bulk_edit_changes_every_pet_it_may_and_no_more(): void {
		$this->as( 'editor' );
		$first  = $this->make_manual_pet();
		$second = $this->make_manual_pet();
		$synced = $this->make_synced_pet();
		wp_set_object_terms( $synced, 'available', 'vcps_pet_status' );
		wp_set_object_terms( $first, 'Cat', 'vcps_pet_animal' );

		$_REQUEST = array(
			'_wpnonce'       => wp_create_nonce( 'bulk-posts' ),
			'petsync_choice' => array(
				'vcps_pet_status' => (string) $this->status( 'adopted' ),
				'vcps_pet_animal' => '',
			),
		);
		$this->list->save_bulk_edit( array( $first, $second, $synced ) );

		$this->assertSame( array( 'adopted' ), $this->slugs( $first, 'vcps_pet_status' ) );
		$this->assertSame( array( 'adopted' ), $this->slugs( $second, 'vcps_pet_status' ) );
		$this->assertSame( array( 'available' ), $this->slugs( $synced, 'vcps_pet_status' ), 'the platform decides a synced pet\'s status' );
		$this->assertSame( array( 'cat' ), $this->slugs( $first, 'vcps_pet_animal' ), 'no change means no change' );
	}

	// ── Row actions ──────────────────────────────────────────────────────────

	public function test_rows_offer_mark_adopted_and_print_kennel_card(): void {
		$this->as( 'editor' );
		$available = get_post( $this->make_manual_pet() );
		$adopted   = get_post( $this->make_manual_pet() );
		$synced    = get_post( $this->make_synced_pet() );
		$draft     = get_post( $this->make_manual_pet( array( 'post_status' => 'draft' ) ) );
		wp_set_object_terms( $adopted->ID, 'adopted', 'vcps_pet_status' );

		$actions = $this->list->add_row_actions( array(), $available );
		$this->assertArrayHasKey( 'petsync_adopted', $actions );
		$this->assertArrayHasKey( 'petsync_kennel_card', $actions );

		$this->assertArrayNotHasKey( 'petsync_adopted', $this->list->add_row_actions( array(), $adopted ), 'already adopted' );
		$this->assertArrayNotHasKey( 'petsync_adopted', $this->list->add_row_actions( array(), $synced ), 'the platform says when' );
		$this->assertArrayNotHasKey( 'petsync_kennel_card', $this->list->add_row_actions( array(), $draft ), 'Kennel Cards lists published pets' );
		$this->assertSame( array( 'x' => 'y' ), $this->list->add_row_actions( array( 'x' => 'y' ), get_post( self::factory()->post->create() ) ), 'not a pet' );

		// An Author may mark their own pet adopted, but cannot print cards.
		$author = $this->as( 'author' );
		$own    = get_post( $this->make_manual_pet( array( 'post_author' => $author ) ) );
		$mine   = $this->list->add_row_actions( array(), $own );
		$this->assertArrayHasKey( 'petsync_adopted', $mine );
		$this->assertArrayNotHasKey( 'petsync_kennel_card', $mine );
	}

	public function test_mark_adopted_does_it_and_goes_back_to_the_list(): void {
		$this->as( 'editor' );
		$pet  = $this->make_manual_pet();
		$back = admin_url( 'edit.php?post_type=vcps_pet&paged=2' );

		$_GET['pet']             = (string) $pet;
		$_REQUEST['_wpnonce']    = wp_create_nonce( Petsync_Pet_List::ADOPT_ACTION . '_' . $pet );
		$_SERVER['HTTP_REFERER'] = $back;

		$to = null;
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( &$to ) {
				$to = $location;
				return false;
			}
		);

		$this->list->mark_adopted();

		$this->assertSame( array( 'adopted' ), $this->slugs( $pet, 'vcps_pet_status' ) );
		$this->assertSame( add_query_arg( 'petsync_adopted', $pet, $back ), $to );
	}

	public function test_mark_adopted_refuses_a_forged_link_and_a_synced_pet(): void {
		$this->as( 'editor' );
		$pet    = $this->make_manual_pet();
		$synced = $this->make_synced_pet();
		wp_set_object_terms( $synced, 'available', 'vcps_pet_status' );

		$_GET['pet']          = (string) $pet;
		$_REQUEST['_wpnonce'] = wp_create_nonce( Petsync_Pet_List::ADOPT_ACTION . '_' . $synced );
		$this->assert_dies( fn() => $this->list->mark_adopted(), 'a nonce for another pet' );
		$this->assertSame( array( 'available' ), $this->slugs( $pet, 'vcps_pet_status' ) );

		$_GET['pet'] = (string) $synced;
		$this->assert_dies( fn() => $this->list->mark_adopted(), 'a synced pet' );
		$this->assertSame( array( 'available' ), $this->slugs( $synced, 'vcps_pet_status' ) );
	}

	public function test_print_kennel_card_opens_kennel_cards_with_the_pet_ticked(): void {
		$this->as( 'editor' );
		$pet = $this->make_manual_pet( array( 'post_title' => 'Ticked Already' ) );
		wp_set_object_terms( $pet, 'hold', 'vcps_pet_status' );

		$url = Petsync_Kennel_Cards::url_for( get_post( $pet ) );
		$this->assertIsString( $url );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( 'hold', $query['pet_status'], 'opened on the pet\'s own status, or it would not be listed' );
		$this->assertSame( array( (string) $pet ), $query['select'] );

		$_GET = $query;
		$page = get_echo( array( new Petsync_Kennel_Cards(), 'render_page' ) );
		$this->assertMatchesRegularExpression( '/name="pets\[\]" value="' . $pet . '"\s+checked=\'checked\'/', $page );
	}

	// ── The block editor's configuration ─────────────────────────────────────

	public function test_the_editor_is_told_what_each_dropdown_allows(): void {
		$manual = Term_Choice::editor_config( get_post( $this->make_manual_pet() ) );
		$synced = Term_Choice::editor_config( get_post( $this->make_synced_pet() ) );

		$this->assertFalse( $manual['locked'] );
		$this->assertTrue( $synced['locked'] );

		$this->assertTrue( $manual['taxonomies']['vcps_pet_status']['required'] );
		$this->assertSame( 'Available', $manual['taxonomies']['vcps_pet_status']['defaultName'] );
		$this->assertFalse( $manual['taxonomies']['vcps_pet_status']['addNew'], 'statuses are a closed list' );
		$this->assertTrue( $manual['taxonomies']['vcps_pet_animal']['addNew'] );
		$this->assertFalse( $manual['taxonomies']['vcps_pet_animal']['required'] );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	private function as( string $role ): int {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user );

		return $user;
	}

	private function status( string $slug ): int {
		return (int) get_term_by( 'slug', $slug, 'vcps_pet_status' )->term_id;
	}

	/**
	 * @return string[]
	 */
	private function slugs( int $pet, string $taxonomy ): array {
		$slugs = wp_get_object_terms( $pet, $taxonomy, array( 'fields' => 'slugs' ) );
		sort( $slugs );

		return $slugs;
	}

	/**
	 * Run Quick Edit's save as admin-ajax would.
	 *
	 * @param array<string, string> $choices Taxonomy => submitted value.
	 */
	private function quick_edit( int $pet, array $choices, ?string $nonce = null ): void {
		add_filter( 'wp_doing_ajax', '__return_true' );

		$_POST    = array(
			'action'         => 'inline-save',
			'_inline_edit'   => $nonce ?? wp_create_nonce( 'inlineeditnonce' ),
			'post_ID'        => (string) $pet,
			'petsync_choice' => $choices,
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- setting up the request under test, not reading it.

		$this->list->save_quick_edit( $pet );

		remove_filter( 'wp_doing_ajax', '__return_true' );
	}

	private function assert_dies( callable $run, string $message ): void {
		try {
			$run();
		} catch ( WPDieException $e ) {
			$this->addToAssertionCount( 1 );
			return;
		}

		$this->fail( "Expected wp_die(): $message" );
	}
}
