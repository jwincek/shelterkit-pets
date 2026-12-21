<?php
/**
 * What the sync learns about the pets that left Petstablished's feed.
 *
 * The feed sends only Available pets, so an adopted pet drops out of it exactly
 * as a returned, transferred or euthanized one does. On one shelter's site
 * every draft therefore still said Available, and the found-a-home page never
 * appeared. Petstablished does answer, for the same endpoint, with every pet it
 * has marked Adopted: thousands of them, sorted by ID, each carrying the
 * adopters' names, email addresses and phone numbers.
 *
 * These tests hold the sync to four things:
 *
 * - a draft is marked adopted only on Petstablished's word, never for leaving
 *   the feed;
 * - nothing from those records survives but the pet's ID, status and adoption
 *   date, and only the status and date are stored;
 * - a sync reads a few pages of the list, not all of them, and none at all
 *   when no draft needs looking for;
 * - the feed's own status still wins whenever it lists the pet.
 *
 * Petstablished is never contacted. pre_http_request answers in its place, and
 * any other request fails the test.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Pet_Visibility;
use Petsync_Sync;
use Petsync_Sync_Log;
use ReflectionMethod;
use WPAjaxDieContinueException;
use WPAjaxDieStopException;

final class SyncAdoptionsTest extends PetTestCase {

	/**
	 * Available pets, as the feed lists them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $feed = array();

	/**
	 * The pets Petstablished reports adopted, any order: answered sorted by ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $adopted = array();

	/**
	 * Every request made to the stand-in, as its parsed query.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requests = array();

	/**
	 * Requests to anywhere else.
	 *
	 * @var string[]
	 */
	private array $stray = array();

	/**
	 * Pages of the adopted list to answer with this HTTP status instead.
	 *
	 * @var array<int, int>
	 */
	private array $failing = array();

	/**
	 * How many pages the feed claims to have. A second page answers 404.
	 */
	private int $feed_pages = 1;

	/**
	 * Answer the adopted list as if Petstablished ignored the status filter:
	 * adopted and feed pets alike, sorted by ID.
	 */
	private bool $ignore_status = false;

	/**
	 * Shuffle each page of the adopted list.
	 */
	private bool $unsorted = false;

	public function set_up(): void {
		parent::set_up();
		update_option( 'petsync_settings', array( 'public_key' => 'pk_test' ) );
		add_filter( 'pre_http_request', array( $this, 'answer_as_petstablished' ), 10, 3 );
		add_filter( 'pre_http_request', array( $this, 'refuse_the_rest' ), PHP_INT_MAX, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer_as_petstablished' ), 10 );
		remove_filter( 'pre_http_request', array( $this, 'refuse_the_rest' ), PHP_INT_MAX );
		delete_option( 'petsync_settings' );
		update_option( 'timezone_string', '' );

		$this->assertSame( array(), $this->stray, 'nothing but the stand-in Petstablished is contacted' );

		parent::tear_down();
	}

	// ─── The stand-in ───────────────────────────────────────────────────────

	public function answer_as_petstablished( $preempt, $args, $url ) {
		if ( ! str_starts_with( (string) $url, 'https://petstablished.com/api/v2/public/pets' ) ) {
			return $preempt;
		}

		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$this->requests[] = $query;

		$page  = (int) ( $query['pagination']['page'] ?? 1 );
		$limit = (int) ( $query['pagination']['limit'] ?? 100 );

		if ( 'Adopted' !== ( $query['search']['status'] ?? null ) ) {
			if ( $page > 1 ) {
				return $this->response( 404, array() );
			}

			return $this->response(
				200,
				array(
					'collection' => $this->species( $this->feed, $query ),
					'pagination' => array( 'total_pages' => $this->feed_pages ),
				)
			);
		}

		if ( isset( $this->failing[ $page ] ) ) {
			return $this->response( $this->failing[ $page ], array() );
		}

		$list = $this->ignore_status ? array_merge( $this->adopted, $this->feed ) : $this->adopted;
		$list = $this->species( $list, $query );
		usort( $list, static fn( array $a, array $b ): int => $a['id'] <=> $b['id'] );

		$slice = array_slice( $list, ( $page - 1 ) * $limit, $limit );
		if ( $this->unsorted ) {
			$slice = array_reverse( $slice );
		}

		return $this->response(
			200,
			array(
				'collection' => $slice,
				'pagination' => array( 'total_pages' => max( 1, (int) ceil( count( $list ) / $limit ) ) ),
			)
		);
	}

	public function refuse_the_rest( $preempt, $args, $url ) {
		if ( false !== $preempt ) {
			return $preempt;
		}

		$this->stray[] = (string) $url;

		return new \WP_Error( 'http_request_blocked', 'Blocked in tests.' );
	}

	/**
	 * @param array<int, array<string, mixed>> $pets  Records.
	 * @param array<string, mixed>             $query Request query.
	 * @return array<int, array<string, mixed>>
	 */
	private function species( array $pets, array $query ): array {
		if ( ! isset( $query['search']['animal'] ) ) {
			return array_values( $pets );
		}

		$wanted = explode( ',', (string) $query['search']['animal'] );

		return array_values( array_filter( $pets, static fn( array $pet ): bool => in_array( $pet['animal'], $wanted, true ) ) );
	}

	/**
	 * @param int                  $code HTTP status.
	 * @param array<string, mixed> $body Decoded body.
	 */
	private function response( int $code, array $body ): array {
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * @return array<int, array<string, mixed>> The requests for the adopted list.
	 */
	private function adoption_requests(): array {
		return array_values( array_filter( $this->requests, static fn( array $q ): bool => 'Adopted' === ( $q['search']['status'] ?? null ) ) );
	}

	/**
	 * @return int[] The adopted list's pages requested, in order.
	 */
	private function adoption_pages(): array {
		return array_map( static fn( array $q ): int => (int) $q['pagination']['page'], $this->adoption_requests() );
	}

	// ─── Records and pets ───────────────────────────────────────────────────

	/**
	 * A pet as the feed lists it.
	 *
	 * @param int                  $id      Record ID.
	 * @param array<string, mixed> $changes Fields to change.
	 */
	private function listed( int $id, array $changes = array() ): array {
		return array_merge(
			array(
				'id'          => $id,
				'name'        => "Pet {$id}",
				'animal'      => 'Dog',
				'status'      => 'Available',
				'description' => '<p>Hello.</p>',
			),
			$changes
		);
	}

	/**
	 * A pet as the adopted list has it: the adopters' details included, and
	 * the date written out, as Petstablished sends them.
	 *
	 * @param int                  $id      Record ID.
	 * @param array<string, mixed> $changes Fields to change.
	 */
	private function adoption( int $id, array $changes = array() ): array {
		return array_merge(
			array(
				'id'                => $id,
				'name'              => "Pet {$id}",
				'animal'            => 'Dog',
				'status'            => 'Adopted',
				'app_adoption_date' => 'December 03, 2026',
				'petlover_name'     => "Adopter Person {$id}",
				'petlover_email'    => "adopter{$id}@example.test",
				'petlover_phone'    => '814-555-0100',
				'petlover_address'  => '12 Hidden Lane',
				'internal_notes'    => "SECRET-NOTE-{$id}",
			),
			$changes
		);
	}

	private function sync(): void {
		( new Petsync_Sync() )->run_sync( 'manual' );
	}

	private function pet( int $record_id ): int {
		$ids = get_posts(
			array(
				'post_type'   => 'vcps_pet',
				'post_status' => 'any',
				'fields'      => 'ids',
				'meta_key'    => '_pet_ps_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a test fixture lookup.
				'meta_value'  => (string) $record_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a test fixture lookup.
			)
		);

		$this->assertCount( 1, $ids );

		return (int) $ids[0];
	}

	private function status_slug( int $post_id ): string {
		$slugs = wp_get_object_terms( $post_id, Pet_Visibility::taxonomy(), array( 'fields' => 'slugs' ) );

		return is_array( $slugs ) && $slugs ? (string) $slugs[0] : '';
	}

	/**
	 * A pet the site listed, which left the feed some days ago, as the sync
	 * leaves it: a draft, still Available.
	 *
	 * @param int    $record_id Record ID.
	 * @param int    $days_ago  When the feed last listed it.
	 * @param string $animal    Species.
	 */
	private function left_draft( int $record_id, int $days_ago = 1, string $animal = 'Dog' ): int {
		$post_id = $this->make_synced_pet(
			array(
				'id'     => $record_id,
				'name'   => "Pet {$record_id}",
				'status' => 'Available',
			)
		);
		wp_set_object_terms( $post_id, 'Available', Pet_Visibility::taxonomy() );
		wp_set_object_terms( $post_id, $animal, Pet_Visibility::animal_taxonomy() );
		update_post_meta( $post_id, '_pet_api_hash', 'hash' );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		Pet_Visibility::record( $post_id, Pet_Visibility::LEFT_FEED );
		update_post_meta( $post_id, '_pet_last_seen', (string) ( time() - $days_ago * DAY_IN_SECONDS ) );

		$this->assertNotSame( '', get_post_meta( $post_id, Pet_Visibility::LISTED_META, true ), 'the site listed it' );

		return $post_id;
	}

	/**
	 * Call one of the sync's private steps.
	 *
	 * @param string $step    Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	private function sync_step( string $step, ...$args ) {
		$method = new ReflectionMethod( Petsync_Sync::class, $step );
		// PHP 8.6 deprecates passing an object for a static method.
		return $method->invoke( $method->isStatic() ? null : new Petsync_Sync(), ...$args );
	}

	/**
	 * @param int[] $ids Pet post IDs.
	 * @return int[] Those check-adoptions reports adopted.
	 */
	private function reported_adopted( array $ids ): array {
		wp_set_current_user( 0 );

		return wp_get_ability( 'petsync/check-adoptions' )->execute( array( 'ids' => $ids ) )['adopted'];
	}

	private function post_state( int $post_id ): string {
		return implode( ' ', (array) apply_filters( 'display_post_states', array(), get_post( $post_id ) ) );
	}

	/**
	 * @return array<string, mixed> The newest sync log entry.
	 */
	private function last_log(): array {
		return Petsync_Sync_Log::all()[0] ?? array();
	}

	// ─── Adopted on Petstablished's word, and only on it ────────────────────

	public function test_a_pet_petstablished_reports_adopted_is_marked_adopted(): void {
		$this->feed = array( $this->listed( 101 ), $this->listed( 102 ), $this->listed( 103 ) );
		$this->sync();
		$luna  = $this->pet( 101 );
		$rocco = $this->pet( 102 );

		// Both leave the feed. Only Luna was adopted.
		$this->feed    = array( $this->listed( 103 ) );
		$this->adopted = array( $this->adoption( 50 ), $this->adoption( 101 ), $this->adoption( 140 ) );
		$this->sync();

		$this->assertSame( 'draft', get_post_status( $luna ), 'it stays a draft' );
		$this->assertSame( 'adopted', $this->status_slug( $luna ) );
		$this->assertSame( '2026-12-03', get_post_meta( $luna, Pet_Visibility::ADOPTED_ON_META, true ) );
		$this->assertSame( Pet_Visibility::STATUS_NOT_SHOWN, get_post_meta( $luna, Pet_Visibility::META, true )['reason'] );

		$this->assertSame( 'available', $this->status_slug( $rocco ), 'a pet that only left the feed keeps its status' );
		$this->assertSame( '', get_post_meta( $rocco, Pet_Visibility::ADOPTED_ON_META, true ) );

		$this->assertSame( array( $luna ), $this->reported_adopted( array( $luna, $rocco ) ), 'partner sites hear of the adoption, and of nothing else' );

		$log = $this->last_log();
		$this->assertSame( 'success', $log['outcome'] );
		$this->assertSame( 1, $log['stats']['adopted'] );
		$this->assertSame( 2, $log['stats']['removed'] );
	}

	/**
	 * The rule this whole feature must not break: a pet leaving the feed is
	 * not news of an adoption. It may have died.
	 */
	public function test_leaving_the_feed_is_never_taken_for_an_adoption(): void {
		$this->feed = array( $this->listed( 201 ) );
		$this->sync();
		$pet = $this->pet( 201 );

		$this->feed    = array();
		$this->adopted = array( $this->adoption( 150 ), $this->adoption( 250 ) );
		$this->sync();

		$this->assertSame( 'draft', get_post_status( $pet ) );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
		$this->assertSame( array(), $this->reported_adopted( array( $pet ) ) );
		$this->assertStringContainsString( 'No longer listed on Petstablished', $this->post_state( $pet ), 'staff are told only what was already known' );
		$this->assertSame( 0, $this->last_log()['stats']['adopted'] );
	}

	public function test_a_shelter_with_no_adoptions_marks_nothing(): void {
		$pet = $this->left_draft( 301 );

		$this->sync();

		$this->assertSame( array( 1 ), $this->adoption_pages() );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	/**
	 * Asked for adopted pets, a Petstablished that ignored the filter would
	 * send every pet. Only the adopted status counts.
	 */
	public function test_a_record_without_the_adopted_status_is_not_taken_for_adopted(): void {
		$pending  = $this->left_draft( 401 );
		$returned = $this->left_draft( 402 );
		$adopted  = $this->left_draft( 403 );

		$this->ignore_status = true;
		$this->feed          = array( $this->listed( 400 ) );
		$this->adopted       = array(
			$this->adoption( 401, array( 'status' => 'Adoption Pending' ) ),
			$this->adoption( 402, array( 'status' => 'Returned' ) ),
			$this->adoption( 403 ),
		);
		$this->sync();

		$this->assertSame( 'available', $this->status_slug( $pending ) );
		$this->assertSame( 'available', $this->status_slug( $returned ) );
		$this->assertSame( 'adopted', $this->status_slug( $adopted ) );
	}

	/**
	 * A pet the feed lists has the feed's status. Petstablished contradicting
	 * itself is no reason to change it.
	 */
	public function test_a_pet_the_feed_lists_is_left_to_the_feed(): void {
		$this->feed = array( $this->listed( 501 ) );
		$this->sync();
		$pet = $this->pet( 501 );

		// Now hidden on Petstablished, so a draft, but still in the feed.
		$this->feed    = array( $this->listed( 501, array( 'dont_show_in_public_search' => true ) ) );
		$this->adopted = array( $this->adoption( 501 ) );
		$this->sync();

		$this->assertSame( 'draft', get_post_status( $pet ) );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
		$this->assertSame( array(), $this->adoption_requests(), 'no draft needed looking for' );
	}

	public function test_a_pet_listed_again_after_its_adoption_takes_the_feeds_status(): void {
		$this->feed = array( $this->listed( 601 ), $this->listed( 602 ) );
		$this->sync();
		$pet = $this->pet( 601 );

		$this->feed    = array( $this->listed( 602 ) );
		$this->adopted = array( $this->adoption( 601 ) );
		$this->sync();
		$this->assertSame( 'adopted', $this->status_slug( $pet ) );

		// Returned to the shelter and listed again, with the same details.
		$this->feed    = array( $this->listed( 601 ), $this->listed( 602 ) );
		$this->adopted = array();
		$this->sync();

		$this->assertSame( 'publish', get_post_status( $pet ) );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
		$this->assertSame( '', get_post_meta( $pet, Pet_Visibility::ADOPTED_ON_META, true ) );
	}

	/**
	 * A pet hidden on Petstablished is a draft while still in the feed. If it
	 * leaves, is marked adopted, and comes back exactly as it was, its data
	 * matches what the sync stored, and the sync would skip it as unchanged,
	 * Adopted for good, unless marking it adopted made it look changed.
	 */
	public function test_a_hidden_pet_back_in_the_feed_takes_the_feeds_status(): void {
		$hidden     = $this->listed( 651, array( 'dont_show_in_public_search' => true ) );
		$this->feed = array( $this->listed( 651 ), $this->listed( 652 ) );
		$this->sync();
		$pet        = $this->pet( 651 );
		$this->feed = array( $hidden, $this->listed( 652 ) );
		$this->sync();
		$this->assertSame( 'draft', get_post_status( $pet ) );

		$this->feed    = array( $this->listed( 652 ) );
		$this->adopted = array( $this->adoption( 651 ) );
		$this->sync();
		$this->assertSame( 'adopted', $this->status_slug( $pet ) );

		$this->feed    = array( $hidden, $this->listed( 652 ) );
		$this->adopted = array();
		$this->sync();

		$this->assertSame( 'draft', get_post_status( $pet ) );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	/**
	 * Its address shows only "page not found", and check-adoptions never
	 * answers for it, so knowing it was adopted would serve nothing.
	 */
	public function test_a_pet_the_site_never_showed_is_not_looked_for(): void {
		$this->feed = array( $this->listed( 701, array( 'dont_show_in_public_search' => true ) ) );
		$this->sync();
		$pet = $this->pet( 701 );
		$this->assertSame( '', get_post_meta( $pet, Pet_Visibility::LISTED_META, true ) );

		$this->feed    = array();
		$this->adopted = array( $this->adoption( 701 ) );
		$this->sync();

		$this->assertSame( array(), $this->adoption_requests() );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	/**
	 * A shelter that shares no adoptions has no use for the answer, so the
	 * adopters' records are not fetched at all.
	 */
	public function test_a_shelter_that_shares_no_adoptions_fetches_none(): void {
		add_filter( 'petsync_adopted_statuses', '__return_empty_array' );
		$pet           = $this->left_draft( 801 );
		$this->adopted = array( $this->adoption( 801 ) );

		$this->sync();

		remove_filter( 'petsync_adopted_statuses', '__return_empty_array' );
		$this->assertSame( array(), $this->adoption_requests() );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	/**
	 * Without the whole feed the sync cannot tell which pets left it, so it
	 * does not ask.
	 */
	public function test_an_incomplete_feed_skips_the_check(): void {
		$pet              = $this->left_draft( 901 );
		$this->feed       = array( $this->listed( 900 ) );
		$this->feed_pages = 2;
		$this->adopted    = array( $this->adoption( 901 ) );

		$this->sync();

		$this->assertSame( array(), $this->adoption_requests() );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	public function test_the_check_asks_only_for_the_species_the_sync_asks_for(): void {
		update_option(
			'petsync_settings',
			array(
				'public_key'   => 'pk_test',
				'sync_species' => array( 'Dog' ),
			)
		);
		$cat           = $this->left_draft( 1001, 1, 'Cat' );
		$dog           = $this->left_draft( 1002, 1, 'Dog' );
		$this->adopted = array( $this->adoption( 1001, array( 'animal' => 'Cat' ) ), $this->adoption( 1002 ) );

		$this->sync();

		foreach ( $this->adoption_requests() as $query ) {
			$this->assertSame( 'Dog', $query['search']['animal'] );
		}
		$this->assertSame( 'adopted', $this->status_slug( $dog ) );
		$this->assertSame( 'available', $this->status_slug( $cat ) );
		$this->assertSame( '', get_post_meta( $cat, Petsync_Sync::ADOPTION_CHECKED_META, true ), 'a cat is not settled from a list of dogs' );
	}

	// ─── Only the ID, status and date ───────────────────────────────────────

	/**
	 * The adopters' details arrive with every record. None of them may be
	 * stored anywhere: not in a pet's meta, a transient, the sync log or a term.
	 */
	public function test_nothing_but_the_status_and_date_is_kept(): void {
		global $wpdb;

		$this->feed = array( $this->listed( 1101 ), $this->listed( 1102 ) );
		$this->sync();
		$this->feed    = array( $this->listed( 1102 ) );
		$this->adopted = array( $this->adoption( 1100 ), $this->adoption( 1101 ), $this->adoption( 1103 ) );
		$this->sync();
		$this->assertSame( 'adopted', $this->status_slug( $this->pet( 1101 ) ) );

		foreach ( array( 'example.test', 'Adopter Person', 'SECRET-NOTE', 'Hidden Lane', '555-0100' ) as $marker ) {
			$like = '%' . $wpdb->esc_like( $marker ) . '%';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- scanning every place a value could have been stored.
			$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s", $like, $like, $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE name LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_value LIKE %s", $like ) );
			// phpcs:enable

			$this->assertSame( 0, $found, "'{$marker}' from an adopter's record was stored" );
		}
	}

	/**
	 * The cut happens where the response is read, so a record never leaves
	 * fetch_page() whole.
	 */
	public function test_the_records_are_cut_down_as_they_are_read(): void {
		$this->adopted = array( $this->adoption( 1201 ) );

		$page = $this->sync_step( 'fetch_page', 'pk_test', 1, array( 'status' => 'Adopted' ), array( 'id', 'status', 'app_adoption_date' ) );

		$this->assertSame(
			array(
				array(
					'id'                => 1201,
					'status'            => 'Adopted',
					'app_adoption_date' => 'December 03, 2026',
				),
			),
			$page['collection']
		);
	}

	/**
	 * The feed's records are cut down in the same place, to the keys the sync
	 * consumes, as they were before.
	 */
	public function test_the_feed_records_are_cut_down_as_before(): void {
		$this->feed = array( $this->listed( 1301, array( 'petlover_email' => 'owner@example.test' ) ) );

		$page = $this->sync_step( 'fetch_page', 'pk_test', 1 );

		$this->assertArrayNotHasKey( 'petlover_email', $page['collection'][0] );
		$this->assertSame( array(), array_diff( array_keys( $page['collection'][0] ), Petsync_Sync::get_consumed_api_keys() ) );
	}

	public function test_a_failed_page_keeps_what_was_found_and_logs_no_record_data(): void {
		$early = $this->left_draft( 150 );
		$late  = $this->left_draft( 250 );

		$this->adopted = array();
		for ( $id = 101; $id <= 300; $id++ ) {
			$this->adopted[] = $this->adoption( $id );
		}
		$this->failing = array( 2 => 404 );

		$this->sync();

		$this->assertSame( array( 1, 2 ), $this->adoption_pages() );
		$this->assertSame( 'adopted', $this->status_slug( $early ), 'the page that was read counts' );
		$this->assertSame( 'available', $this->status_slug( $late ) );
		$this->assertSame( '', get_post_meta( $late, Petsync_Sync::ADOPTION_CHECKED_META, true ), 'nothing is concluded about a pet on a page not read' );

		$log = $this->last_log();
		$this->assertSame( 'partial', $log['outcome'] );
		$this->assertSame( array( 'Adoptions: Page 2: API returned status 404' ), $log['errors'] );
	}

	/**
	 * Absence means something only on a list in ID order.
	 */
	public function test_a_list_out_of_id_order_concludes_nothing_from_what_is_missing(): void {
		$missing = $this->left_draft( 1402 );
		$present = $this->left_draft( 1403 );

		$this->unsorted = true;
		$this->adopted  = array( $this->adoption( 1401 ), $this->adoption( 1403 ), $this->adoption( 1404 ) );
		$this->sync();

		$this->assertSame( 'available', $this->status_slug( $present ) );
		$this->assertSame( '', get_post_meta( $missing, Petsync_Sync::ADOPTION_CHECKED_META, true ) );
		$this->assertStringContainsString( 'not in ID order', implode( ' ', $this->last_log()['errors'] ) );
	}

	// ─── A few pages, not all of them ───────────────────────────────────────

	/**
	 * One shelter's list in December 2026: 3,739 adopted pets, 38 pages. The
	 * pets that just left the feed are among the newest records.
	 */
	public function test_pets_that_just_left_are_found_in_a_few_pages(): void {
		$this->adopted = array();
		for ( $i = 0; $i < 3739; $i++ ) {
			$this->adopted[] = $this->adoption( 100000 + 7 * $i );
		}

		$adopted_last_week = $this->left_draft( 100000 + 7 * 3700, 7 );
		$adopted_yesterday = $this->left_draft( 100000 + 7 * 3735, 1 );
		$adopted_earlier   = $this->left_draft( 100000 + 7 * 3580, 20 );
		$euthanized        = $this->left_draft( 100000 + 7 * 3650 + 3, 3 );

		$this->sync();

		$pages = $this->adoption_pages();
		$this->assertLessThanOrEqual( 5, count( $pages ), 'pages read: ' . implode( ', ', $pages ) );
		$this->assertSame( $pages, array_unique( $pages ), 'no page is read twice' );

		$this->assertSame( 'adopted', $this->status_slug( $adopted_last_week ) );
		$this->assertSame( 'adopted', $this->status_slug( $adopted_yesterday ) );
		$this->assertSame( 'adopted', $this->status_slug( $adopted_earlier ) );
		$this->assertSame( 'available', $this->status_slug( $euthanized ) );
		$this->assertNotSame( '', get_post_meta( $euthanized, Petsync_Sync::ADOPTION_CHECKED_META, true ), 'settled: not on the list' );
	}

	/**
	 * A dog that waited two years left with an old ID, far from the newest
	 * pages. It is found by jumping to its page, not by reading towards it.
	 */
	public function test_a_long_stay_pet_is_found_without_reading_every_page(): void {
		$this->adopted = array();
		for ( $i = 0; $i < 3739; $i++ ) {
			$this->adopted[] = $this->adoption( 100000 + 7 * $i );
		}

		$long_stay = $this->left_draft( 100000 + 7 * 1520, 2 );
		$recent    = $this->left_draft( 100000 + 7 * 3720, 2 );

		$this->sync();

		$pages = $this->adoption_pages();
		$this->assertLessThanOrEqual( 6, count( $pages ), 'pages read: ' . implode( ', ', $pages ) );
		$this->assertSame( 'adopted', $this->status_slug( $long_stay ) );
		$this->assertSame( 'adopted', $this->status_slug( $recent ) );
	}

	public function test_nothing_is_requested_when_no_draft_needs_looking_for(): void {
		// Listed, already adopted, and settled long ago.
		$this->feed = array( $this->listed( 1501 ) );
		$adopted    = $this->left_draft( 1502 );
		wp_set_object_terms( $adopted, 'Adopted', Pet_Visibility::taxonomy() );
		$settled = $this->left_draft( 1503, 90 );
		update_post_meta( $settled, Petsync_Sync::ADOPTION_CHECKED_META, (string) ( time() - 30 * DAY_IN_SECONDS ) );

		$this->adopted = array( $this->adoption( 1503 ) );
		$this->sync();

		$this->assertSame( array(), $this->adoption_requests() );
		$this->assertSame( 'available', $this->status_slug( $settled ) );
	}

	/**
	 * An adoption is usually recorded days after the pet left the feed as
	 * Adoption Pending, so a pet that recently left is asked about again.
	 */
	public function test_a_pet_that_left_recently_is_looked_for_on_each_sync(): void {
		$pet = $this->left_draft( 1601, 10 );

		$this->sync();
		$this->assertSame( array( 1 ), $this->adoption_pages() );
		$this->assertNotSame( '', get_post_meta( $pet, Petsync_Sync::ADOPTION_CHECKED_META, true ) );
		$this->assertSame( 'available', $this->status_slug( $pet ) );

		// Petstablished records the adoption.
		$this->requests = array();
		$this->adopted  = array( $this->adoption( 1601 ) );
		$this->sync();

		$this->assertSame( array( 1 ), $this->adoption_pages() );
		$this->assertSame( 'adopted', $this->status_slug( $pet ) );
	}

	/**
	 * A pet that left months ago and was looked for once is not looked for on
	 * every sync forever.
	 */
	public function test_a_pet_that_left_long_ago_is_looked_for_once(): void {
		$pet = $this->left_draft( 1701, 120 );

		$this->sync();
		$this->assertSame( array( 1 ), $this->adoption_pages(), 'looked for once' );

		$this->requests = array();
		$this->sync();
		$this->assertSame( array(), $this->adoption_requests(), 'and not again' );
		$this->assertSame( 'available', $this->status_slug( $pet ) );
	}

	/**
	 * The search, against many lists and sets of pets. Whatever the shape, it
	 * finds exactly the adopted pets among those looked for, settles every
	 * other one, reads no page twice and stays within its page limit.
	 */
	public function test_the_search_finds_exactly_the_adopted_ones(): void {
		// Seeded, so a failure can be run again exactly.
		$seed = 20261218;
		$rand = static function ( int $min, int $max ) use ( &$seed ): int {
			$seed = ( $seed * 1103515245 + 12345 ) % 2147483648;

			return $min + intdiv( $seed, 65536 ) % ( $max - $min + 1 );
		};

		for ( $round = 0; $round < 40; $round++ ) {
			$size       = 0 === $round ? 0 : $rand( 1, 1500 );
			$id         = $rand( 1, 1000 );
			$listed_ids = array();
			for ( $i = 0; $i < $size; $i++ ) {
				$id          += $rand( 1, 0 === $round % 3 ? 4 : 400 );
				$listed_ids[] = $id;
			}
			$top = $id + 500;

			$this->adopted = array_map( fn( int $i ): array => $this->adoption( $i ), $listed_ids );

			$wanted = array();
			for ( $i = 0, $n = $rand( 1, 30 ); $i < $n; $i++ ) {
				$wanted[] = ( $listed_ids && $rand( 0, 1 ) ) ? $listed_ids[ $rand( 0, count( $listed_ids ) - 1 ) ] : $rand( 1, $top );
			}
			$wanted = array_values( array_unique( $wanted ) );
			sort( $wanted );

			$found          = array();
			$absent         = array();
			$this->requests = array();
			$errors         = $this->sync_step(
				'search_adopted',
				'pk_test',
				'Adopted',
				array( 'id', 'status', 'app_adoption_date' ),
				$wanted,
				function ( array $f, array $a ) use ( &$found, &$absent ): void {
					$found  = array_merge( $found, array_keys( $f ) );
					$absent = array_merge( $absent, $a );
				}
			);

			$truth = array_values( array_intersect( $wanted, $listed_ids ) );
			sort( $found );
			$pages = $this->adoption_pages();

			$this->assertSame( array(), $errors, "round {$round}" );
			$this->assertSame( $truth, $found, "round {$round}: found exactly the adopted" );
			$this->assertSame( array(), array_intersect( $absent, $listed_ids ), "round {$round}: none adopted called absent" );
			$this->assertCount( count( $wanted ), array_unique( array_merge( $found, $absent ) ), "round {$round}: every one settled" );
			$this->assertSame( count( $pages ), count( array_unique( $pages ) ), "round {$round}: no page read twice" );
			$this->assertLessThanOrEqual( max( 1, (int) ceil( $size / 100 ) ), count( $pages ), "round {$round}: never more pages than the list has" );
		}
	}

	/**
	 * At the page limit the search stops, and says so. Only the pets on the
	 * pages it read are settled; the next sync takes the rest.
	 */
	public function test_the_search_stops_at_its_page_limit(): void {
		$this->adopted = array();
		for ( $i = 1; $i <= 6000; $i++ ) {
			$this->adopted[] = $this->adoption( $i );
		}
		// One pet on each of 30 pages.
		$wanted = range( 50, 3000, 100 );

		$settled = array();
		$errors  = $this->sync_step(
			'search_adopted',
			'pk_test',
			'Adopted',
			array( 'id', 'status' ),
			$wanted,
			function ( array $f, array $a ) use ( &$settled ): void {
				$this->assertSame( array(), $a );
				$settled = array_merge( $settled, array_keys( $f ) );
			}
		);

		$this->assertCount( 20, $this->adoption_requests() );
		$this->assertSame( array( 'Adoptions: stopped after reading 20 pages; the next sync goes on.' ), $errors );
		$this->assertNotEmpty( $settled );
		$this->assertLessThan( count( $wanted ), count( $settled ) );
	}

	// ─── What staff see ─────────────────────────────────────────────────────

	/**
	 * The date is the shelter's calendar date, in a time zone far from UTC.
	 */
	public function test_staff_see_the_date_petstablished_recorded(): void {
		update_option( 'timezone_string', 'America/Los_Angeles' );
		$pet           = $this->left_draft( 1801 );
		$this->adopted = array( $this->adoption( 1801, array( 'app_adoption_date' => '2026-12-03T23:30:00.000-08:00' ) ) );

		$this->sync();

		$this->assertSame( '2026-12-03', get_post_meta( $pet, Pet_Visibility::ADOPTED_ON_META, true ) );
		$this->assertStringContainsString( 'Adopted on December 3, 2026, according to Petstablished', $this->post_state( $pet ) );

		// Only while it has the adopted status.
		wp_set_object_terms( $pet, 'Available', Pet_Visibility::taxonomy() );
		$this->assertStringNotContainsString( 'Adopted on', $this->post_state( $pet ) );
	}

	/**
	 * The date as Petstablished writes it, "February 16, 2023", seen in a
	 * request on December 18, 2026. It was first assumed to be ISO, and not
	 * one date would have been stored.
	 *
	 * @dataProvider adoption_dates
	 *
	 * @param mixed  $sent   What Petstablished sends.
	 * @param string $stored What is stored.
	 */
	public function test_the_adoption_date_is_read_as_petstablished_writes_it( $sent, string $stored ): void {
		$this->assertSame( $stored, $this->sync_step( 'adoption_date', $sent ) );
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function adoption_dates(): array {
		return array(
			'written out'              => array( 'February 16, 2023', '2023-02-16' ),
			'with a leading zero'      => array( 'April 04, 2022', '2022-04-04' ),
			'without one'              => array( 'May 4, 2022', '2022-05-04' ),
			'any case'                 => array( 'DECEMBER 31, 2026', '2026-12-31' ),
			'ISO'                      => array( '2026-12-03', '2026-12-03' ),
			'ISO with a time and zone' => array( '2026-12-03T23:30:00.000-08:00', '2026-12-03' ),
			'no such day'              => array( 'February 30, 2023', '' ),
			'no such month'            => array( 'Febtober 3, 2023', '' ),
			'no such ISO day'          => array( '2023-02-30', '' ),
			'words'                    => array( 'last Tuesday', '' ),
			'trailing text'            => array( 'February 16, 2023 maybe', '' ),
			'none'                     => array( null, '' ),
			'a number'                 => array( 20230216, '' ),
		);
	}

	/**
	 * A date in a form not recognised is left out. The status is what counts.
	 */
	public function test_a_date_not_recognised_still_marks_the_pet_adopted(): void {
		$pet           = $this->left_draft( 1901 );
		$this->adopted = array( $this->adoption( 1901, array( 'app_adoption_date' => 'last Tuesday' ) ) );

		$this->sync();

		$this->assertSame( 'adopted', $this->status_slug( $pet ) );
		$this->assertSame( '', get_post_meta( $pet, Pet_Visibility::ADOPTED_ON_META, true ) );
		$this->assertStringContainsString( 'Adopted: not shown on this site', $this->post_state( $pet ) );
	}

	// ─── Sync Now ───────────────────────────────────────────────────────────

	/**
	 * Sync Now finishes in its own request, which runs the check as well.
	 */
	public function test_sync_now_marks_adoptions_too(): void {
		$pet           = $this->left_draft( 2001 );
		$this->feed    = array( $this->listed( 2000 ) );
		$this->adopted = array( $this->adoption( 2001 ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_transient( 'petsync_sync_pets', $this->feed, HOUR_IN_SECONDS );
		set_transient(
			'petsync_sync_session',
			array(
				'started'       => time(),
				'trigger'       => 'manual',
				'running_stats' => array(),
				'errors'        => array(),
			),
			HOUR_IN_SECONDS
		);
		$_REQUEST['nonce'] = wp_create_nonce( 'petsync_sync' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$die = static function (): callable {
			return static function (): void {
				throw new WPAjaxDieContinueException( '' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $die );

		ob_start();
		try {
			( new Petsync_Sync() )->ajax_finish_sync();
		} catch ( WPAjaxDieContinueException | WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$output = (string) ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $die );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_REQUEST['nonce'] );

		$reply = json_decode( $output, true );
		$this->assertTrue( $reply['success'] ?? false, $output );
		$this->assertSame( 1, $reply['data']['adopted'] );
		$this->assertSame( 'adopted', $this->status_slug( $pet ) );
		$this->assertSame( 1, $this->last_log()['stats']['adopted'] );
	}
}
