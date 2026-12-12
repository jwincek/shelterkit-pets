<?php
/**
 * A visitor's favorites and comparison once a saved pet is gone (#203).
 *
 * A pet that is trashed, deleted or drafted leaves both lists the next time
 * they are read, so every count and every slot agrees with the cards. A
 * reply never hands a removed pet back to the browser, which writes replies
 * into its own copy of the list. An adopted pet stays published, so it stays
 * on both lists, labeled with the status name the shelter uses.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Pet_Visibility;
use Petsync_Helpers;

final class GonePetsInListsTest extends PetTestCase {

	public function set_up(): void {
		parent::set_up();

		// The callbacks are called directly; see VisitorStateSecurityTest.
		foreach ( array( 'favorites', 'comparison' ) as $group ) {
			require_once PETSYNC_DIR . "includes/abilities/{$group}.php";
		}
	}

	public function tear_down(): void {
		unset( $_COOKIE['pet_favorites'], $_COOKIE['pet_comparison'], $_GET['compare'] );
		remove_all_filters( 'petsync_adopted_statuses' );
		parent::tear_down();
	}

	/**
	 * A pet with the shelter's adopted status, named as the shelter names it.
	 */
	private function adopted_pet( string $title = 'Rocco' ): int {
		$term = term_exists( 'adopted', 'vcps_pet_status' );
		if ( ! $term ) {
			$term = wp_insert_term( 'Adopted', 'vcps_pet_status', array( 'slug' => 'adopted' ) );
		}
		wp_update_term( (int) $term['term_id'], 'vcps_pet_status', array( 'name' => 'Found a home' ) );

		$id = $this->make_manual_pet( array( 'post_title' => $title ) );
		wp_set_object_terms( $id, 'adopted', 'vcps_pet_status' );

		return $id;
	}

	/**
	 * Pets in each state a saved pet can end up in.
	 *
	 * @return array{available: int, adopted: int, trashed: int, draft: int, deleted: int}
	 */
	private function pets(): array {
		$pets = array(
			'available' => $this->make_manual_pet( array( 'post_title' => 'Oreo' ) ),
			'adopted'   => $this->adopted_pet(),
			'trashed'   => $this->make_manual_pet( array( 'post_title' => 'Willow' ) ),
			'draft'     => $this->make_manual_pet( array( 'post_title' => 'Pepper' ) ),
			'deleted'   => $this->make_manual_pet( array( 'post_title' => 'Biscuit' ) ),
		);

		wp_trash_post( $pets['trashed'] );
		wp_update_post(
			array(
				'ID'          => $pets['draft'],
				'post_status' => 'draft',
			)
		);
		wp_delete_post( $pets['deleted'], true );

		return $pets;
	}

	private function cookie( string $which, array $ids ): void {
		$_COOKIE[ 'pet_' . $which ] = wp_slash( (string) wp_json_encode( $ids ) );
	}

	// ── Reading ──────────────────────────────────────────────────────────────

	public function test_a_visitors_lists_drop_removed_pets_and_keep_adopted_ones(): void {
		$pets = $this->pets();
		$ids  = array_values( $pets );
		wp_set_current_user( 0 );

		$this->cookie( 'favorites', $ids );
		$this->cookie( 'comparison', array_slice( $ids, 0, 4 ) );

		$this->assertSame( array( $pets['available'], $pets['adopted'] ), Petsync_Helpers::get_favorites() );
		$this->assertSame( array( $pets['available'], $pets['adopted'] ), Petsync_Helpers::get_comparison() );
	}

	public function test_a_signed_in_users_lists_drop_removed_pets_too(): void {
		$pets = $this->pets();
		$user = self::factory()->user->create();
		wp_set_current_user( $user );

		update_user_meta( $user, '_pet_favorites', array( $pets['trashed'], $pets['adopted'], $pets['draft'] ) );
		update_user_meta( $user, '_pet_comparison', array( $pets['deleted'], $pets['available'] ) );

		$this->assertSame( array( $pets['adopted'] ), Petsync_Helpers::get_favorites() );
		$this->assertSame( array( $pets['available'] ), Petsync_Helpers::get_comparison() );
	}

	public function test_a_pet_removed_during_the_request_leaves_the_list(): void {
		$a = $this->make_manual_pet();
		$b = $this->make_manual_pet();
		wp_set_current_user( 0 );
		$this->cookie( 'favorites', array( $a, $b ) );

		$this->assertSame( array( $a, $b ), Petsync_Helpers::get_favorites() );

		wp_trash_post( $b );
		$this->assertSame( array( $a ), Petsync_Helpers::get_favorites(), 'the per-request memo must notice a change' );
	}

	/**
	 * absint() would turn -5 into pet 5, and an array into 1.
	 */
	public function test_values_that_are_not_pet_ids_are_dropped(): void {
		$pet   = $this->make_manual_pet();
		$other = $this->make_manual_pet();
		$post  = self::factory()->post->create();
		wp_set_current_user( 0 );

		$this->cookie( 'favorites', array( -$other, 0, 'x', array( $other ), (string) $pet, $post, $pet ) );

		$this->assertSame( array( $pet ), Petsync_Helpers::get_favorites() );
	}

	public function test_the_page_state_counts_only_pets_still_there(): void {
		$pets = $this->pets();
		wp_set_current_user( 0 );
		$this->cookie( 'favorites', array_values( $pets ) );
		$this->cookie( 'comparison', array( $pets['trashed'], $pets['adopted'], $pets['draft'] ) );

		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();
		$state = wp_interactivity_state( 'petsync' );

		$this->assertSame( array( $pets['available'], $pets['adopted'] ), $state['favorites'] );
		$this->assertSame( array( $pets['adopted'] ), $state['comparison'] );
		$this->assertSame( 1, $state['_compareBarPrevCount'] );
	}

	// ── Replies ──────────────────────────────────────────────────────────────

	public function test_the_comparison_reply_leaves_out_a_removed_pet(): void {
		$pets = $this->pets();
		$new  = $this->make_manual_pet();
		wp_set_current_user( 0 );
		$this->cookie( 'comparison', array( $pets['adopted'], $pets['trashed'], $pets['draft'] ) );

		$reply = \Petsync\Abilities\Comparison\update(
			array(
				'action' => 'add',
				'id'     => $new,
			)
		);

		$this->assertSame( array( $pets['adopted'], $new ), $reply['ids'] );
		$this->assertSame( 2, $reply['count'] );
		$this->assertSame( array( $pets['adopted'], $new ), array_column( $reply['pets'], 'id' ) );
		wp_parse_str( (string) wp_parse_url( $reply['shareUrl'], PHP_URL_QUERY ), $query );
		$this->assertSame( $pets['adopted'] . ',' . $new, $query['compare'] ?? '' );
	}

	/**
	 * Three removed pets in a list of four used to leave room for one more.
	 */
	public function test_removed_pets_no_longer_fill_the_comparison(): void {
		$pets  = $this->pets();
		$extra = array( $this->make_manual_pet(), $this->make_manual_pet(), $this->make_manual_pet() );
		wp_set_current_user( 0 );
		$this->cookie( 'comparison', array( $pets['trashed'], $pets['draft'], $pets['deleted'], $pets['available'] ) );

		foreach ( $extra as $id ) {
			$reply = \Petsync\Abilities\Comparison\update(
				array(
					'action' => 'add',
					'id'     => $id,
				)
			);
			$this->cookie( 'comparison', $reply['ids'] );
		}

		$this->assertSame( array_merge( array( $pets['available'] ), $extra ), $reply['ids'] );
	}

	public function test_the_favorites_reply_leaves_out_a_removed_pet(): void {
		$pets = $this->pets();
		$new  = $this->make_manual_pet();
		wp_set_current_user( 0 );
		$this->cookie( 'favorites', array( $pets['trashed'], $pets['adopted'] ) );

		$reply = \Petsync\Abilities\Favorites\toggle( array( 'id' => $new ) );

		$this->assertTrue( $reply['favorited'] );
		$this->assertSame( array( $pets['adopted'], $new ), $reply['favorites'] );
	}

	public function test_favoriting_a_removed_pet_does_not_report_it_favorited(): void {
		$pets = $this->pets();
		wp_set_current_user( 0 );

		$reply = \Petsync\Abilities\Favorites\toggle( array( 'id' => $pets['trashed'] ) );

		$this->assertFalse( $reply['favorited'] );
		$this->assertSame( array(), $reply['favorites'] );
	}

	public function test_saving_cleans_a_signed_in_users_meta(): void {
		$pets = $this->pets();
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		update_user_meta( $user, '_pet_favorites', array( $pets['trashed'], $pets['available'] ) );

		\Petsync\Abilities\Favorites\toggle( array( 'id' => $pets['adopted'] ) );

		$this->assertSame( array( $pets['available'], $pets['adopted'] ), get_user_meta( $user, '_pet_favorites', true ) );
	}

	// ── Labels ───────────────────────────────────────────────────────────────

	public function test_an_adopted_pet_is_labeled_with_the_shelters_status_name(): void {
		$adopted   = \Petsync\Core\Pet_Hydrator::get( $this->adopted_pet(), 'summary' );
		$available = \Petsync\Core\Pet_Hydrator::get( $this->make_manual_pet(), 'summary' );

		$this->assertSame( 'Found a home', Pet_Visibility::adopted_label( (array) $adopted ) );
		$this->assertSame( '', Pet_Visibility::adopted_label( (array) $available ) );
		$this->assertContains( 'Found a home', Pet_Visibility::adopted_status_names() );
	}

	public function test_the_adopted_statuses_filter_decides_what_is_labeled(): void {
		$adopted = \Petsync\Core\Pet_Hydrator::get( $this->adopted_pet(), 'summary' );

		add_filter( 'petsync_adopted_statuses', '__return_empty_array' );

		$this->assertSame( '', Pet_Visibility::adopted_label( (array) $adopted ) );
		$this->assertSame( array(), Pet_Visibility::adopted_status_names() );
	}

	public function test_the_browser_gets_the_adopted_status_names(): void {
		$this->adopted_pet();

		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();

		$this->assertContains( 'Found a home', wp_interactivity_config( 'petsync' )['adoptedStatuses'] );
	}

	public function test_the_favorites_window_labels_an_adopted_pet(): void {
		$adopted   = $this->adopted_pet();
		$available = $this->make_manual_pet( array( 'post_title' => 'Oreo' ) );
		wp_set_current_user( 0 );
		$this->cookie( 'favorites', array( $adopted, $available ) );

		$html = do_blocks( '<!-- wp:petsync/pet-favorites-modal /-->' );

		$this->assertSame( 1, substr_count( $html, 'pet-favorites-modal__badge--adopted' ) );
		$this->assertStringContainsString( '>Found a home</span>', $html );
	}

	/**
	 * The slots are filled in the browser: the server's directive processing
	 * empties their text, the name's included. What the browser needs is the
	 * status in the pets state, which the compare bar adds for its pets.
	 */
	public function test_the_compare_bar_gives_the_browser_an_adopted_pets_status(): void {
		$adopted   = $this->adopted_pet();
		$available = $this->make_manual_pet( array( 'post_title' => 'Oreo' ) );
		wp_set_current_user( 0 );
		$this->cookie( 'comparison', array( $adopted, $available ) );

		$html = do_blocks( '<!-- wp:petsync/pet-compare-bar /-->' );
		$pets = wp_interactivity_state( 'petsync' )['pets'] ?? array();

		$this->assertSame( 4, substr_count( $html, 'data-wp-text="state.slotStatus"' ), 'every slot has the label, for the browser to fill' );
		$this->assertSame( 'Found a home', $pets[ (string) $adopted ]['status'] ?? null );
		$this->assertSame( '', Pet_Visibility::adopted_label( $pets[ (string) $available ] ?? array() ) );
	}

	public function test_the_comparison_labels_an_adopted_pet(): void {
		$adopted         = $this->adopted_pet();
		$available       = $this->make_manual_pet( array( 'post_title' => 'Oreo' ) );
		$_GET['compare'] = "$adopted,$available";

		$html = do_blocks( '<!-- wp:petsync/pet-comparison /-->' );

		// Once in the table, once on the small-screen card.
		$this->assertSame( 2, substr_count( $html, '<span class="pet-comparison__status">Found a home</span>' ) );
	}

	public function test_the_browser_labels_cards_it_builds(): void {
		$utils = (string) file_get_contents( PETSYNC_DIR . 'assets/js/utils.js' );
		$modal = (string) file_get_contents( PETSYNC_DIR . 'assets/js/interactivity/favorites-modal.js' );
		$bar   = (string) file_get_contents( PETSYNC_DIR . 'assets/js/interactivity/compare-bar.js' );

		$this->assertStringContainsString( 'adoptedStatuses', $utils );
		$this->assertStringContainsString( 'pet-favorites-modal__badge--adopted', $modal, 'cards built after a favorite is added' );
		$this->assertMatchesRegularExpression( '/status:\s*p\.status,/', $modal, 'the window copies each pet\'s status into the card it builds' );
		$this->assertStringContainsString( 'get slotStatus()', $bar );
	}
}
