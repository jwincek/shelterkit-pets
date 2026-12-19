<?php
/**
 * A synced pet's stored Petstablished record reads back as it was sent.
 *
 * The sync stores each pet's record as JSON in `_pet_api_response`, and the
 * hydrator reads every provider field from it. update_post_meta() unslashes
 * what it is given, and the sync handed it wp_json_encode()'s output as it
 * was, so every backslash in the JSON went missing. An escaped quote (a pet
 * named Biscuit "Bis") left JSON that no longer decoded, and the pet showed
 * none of Petstablished's data. An escaped newline came back as the letter n.
 *
 * Petstablished is never contacted. pre_http_request answers in its place, and
 * any other request fails the test.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\CPT_Registry;
use Petsync\Core\Pet_Hydrator;
use Petsync_Sync;

final class SyncSnapshotRoundTripTest extends PetTestCase {

	private const RECORD_ID = 8101;

	private const NAME = "Biscuit \"Bis\"\nthe Second";

	private const SPECIAL_NEEDS = "Takes \"Rimadyl\" twice a day.\nNo stairs.";

	/**
	 * Available pets, as the feed lists them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $feed = array();

	/**
	 * Requests to anywhere else.
	 *
	 * @var string[]
	 */
	private array $stray = array();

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

		$this->assertSame( array(), $this->stray, 'nothing but the stand-in Petstablished is contacted' );

		parent::tear_down();
	}

	public function answer_as_petstablished( $preempt, $args, $url ) {
		if ( ! str_starts_with( (string) $url, 'https://petstablished.com/api/v2/public/pets' ) ) {
			return $preempt;
		}

		// No pet here has left the feed, so the adopted list has nothing to
		// offer. Answer it anyway, in case the sync asks.
		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$adopted = 'Adopted' === ( $query['search']['status'] ?? null );

		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode(
				array(
					'collection' => $adopted ? array() : $this->feed,
					'pagination' => array( 'total_pages' => 1 ),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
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
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed> The pet as the feed lists it.
	 */
	private function record( array $changes = array() ): array {
		return array_merge(
			array(
				'id'          => self::RECORD_ID,
				'name'        => 'Biscuit',
				'animal'      => 'Dog',
				'status'      => 'Available',
				'description' => '<p>Hello.</p>',
			),
			$changes
		);
	}

	/**
	 * @return array<string, mixed> The record, with a quote and a newline in two of its fields.
	 */
	private function quoted_record(): array {
		return $this->record(
			array(
				'name'          => self::NAME,
				'special_needs' => self::SPECIAL_NEEDS,
			)
		);
	}

	private function sync(): void {
		$this->assertTrue( ( new Petsync_Sync() )->run_sync( 'manual' ), 'the sync ran' );
	}

	private function pet(): int {
		$ids = get_posts(
			array(
				'post_type'   => 'vcps_pet',
				'post_status' => 'any',
				'fields'      => 'ids',
				'meta_key'    => '_pet_ps_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a test fixture lookup.
				'meta_value'  => (string) self::RECORD_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a test fixture lookup.
			)
		);

		$this->assertCount( 1, $ids );

		return (int) $ids[0];
	}

	/**
	 * The stored record holds the name and special needs exactly as sent, and
	 * the pet shows them.
	 *
	 * @param int                  $pet    Post ID.
	 * @param array<string, mixed> $record The record as the feed lists it.
	 */
	private function assert_kept_intact( int $pet, array $record ): void {
		$stored = json_decode( (string) get_post_meta( $pet, '_pet_api_response', true ), true );

		$this->assertIsArray( $stored, 'the stored record decodes' );
		$this->assertSame( $record['name'], $stored['name'] ?? null );
		$this->assertSame( $record['special_needs'], $stored['special_needs'] ?? null );

		Pet_Hydrator::flush_cache();
		$this->assertSame( $record['special_needs'], Pet_Hydrator::get( $pet, 'full' )['special_needs_detail'] ?? null, 'the pet shows what Petstablished sent' );
	}

	/**
	 * Store the record as the sync did before the fix, and give the pet the
	 * attribute terms the sync then derived from it.
	 *
	 * @param int                  $pet    Post ID.
	 * @param array<string, mixed> $record The record as the feed lists it.
	 */
	private function store_as_before_the_fix( int $pet, array $record ): void {
		// The JSON handed to update_post_meta() as it was, which unslashes it.
		update_post_meta(
			$pet,
			'_pet_api_response',
			wp_json_encode( Petsync_Sync::normalize_api_response( $record ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		);
		CPT_Registry::sync_attribute_terms( $pet );
	}

	/**
	 * @return int The `updated` or `unchanged` count from the last sync.
	 *
	 * @param string $outcome Which count.
	 */
	private function last_sync_count( string $outcome ): int {
		return (int) ( get_option( 'petsync_last_sync_stats' )[ $outcome ] ?? -1 );
	}

	public function test_a_new_pet_keeps_a_quote_and_a_newline(): void {
		$this->feed = array( $this->quoted_record() );

		$this->sync();

		$this->assert_kept_intact( $this->pet(), $this->quoted_record() );
	}

	/**
	 * The record changes on Petstablished: the sync rewrites the snapshot of a
	 * pet it already has, by the same route.
	 */
	public function test_an_updated_pet_keeps_a_quote_and_a_newline(): void {
		$this->feed = array( $this->record() );
		$this->sync();
		$pet = $this->pet();

		$this->feed = array( $this->quoted_record() );
		$this->sync();

		$this->assertSame( $pet, $this->pet(), 'the same pet was updated' );
		$this->assert_kept_intact( $pet, $this->quoted_record() );
	}

	/**
	 * Two ways the fix's bug damaged a record.
	 *
	 * @return array<string, array{0: array<string, string>, 1: bool}>
	 */
	public function damaging_fields(): array {
		return array(
			'a quote, which leaves a record that does not decode' => array(
				array(
					'name'          => self::NAME,
					'special_needs' => self::SPECIAL_NEEDS,
				),
				false,
			),
			'a line break alone, which leaves one that decodes with an n' => array(
				array( 'special_needs' => "No stairs.\nShort walks only." ),
				true,
			),
		);
	}

	/**
	 * A record stored before the fix is put right by the next sync, though
	 * Petstablished's record has not changed since.
	 *
	 * The sync skips a pet whose record hashes as it did last time. The hash
	 * is taken from what Petstablished sends, not from what was stored, so it
	 * still matched, and the skip kept the damaged record until the pet's data
	 * changed on Petstablished. A pet listed for months never got it.
	 *
	 * A line break alone leaves a record that still decodes, so a repair that
	 * only looked for records that do not decode would miss it.
	 *
	 * @dataProvider damaging_fields
	 *
	 * @param array<string, string> $fields  Fields to give the record.
	 * @param bool                  $decodes Whether the damaged record still decodes.
	 */
	public function test_a_record_stored_before_the_fix_is_put_right_by_the_next_sync( array $fields, bool $decodes ): void {
		$record     = $this->record( $fields + array( 'has_special_need' => 'Yes' ) );
		$this->feed = array( $record );
		$this->sync();
		$pet  = $this->pet();
		$hash = get_post_meta( $pet, '_pet_api_hash', true );

		$this->store_as_before_the_fix( $pet, $record );

		$damaged = json_decode( (string) get_post_meta( $pet, '_pet_api_response', true ), true );
		$this->assertSame( $decodes, is_array( $damaged ), 'the fixture damages the record as the bug did' );
		$this->assertNotSame( $record['special_needs'], $damaged['special_needs'] ?? null, 'the fixture damages the record as the bug did' );
		$this->assertSame( $decodes, has_term( 'special-needs', 'vcps_pet_attribute', $pet ), 'a record that does not decode took the pet out of the filters' );

		$this->sync();

		$this->assertSame( $hash, get_post_meta( $pet, '_pet_api_hash', true ), 'the record on Petstablished is unchanged' );
		$this->assertSame( 1, $this->last_sync_count( 'updated' ), 'the pet was rewritten' );
		$this->assert_kept_intact( $pet, $record );
		$this->assertTrue( has_term( 'special-needs', 'vcps_pet_attribute', $pet ), 'the pet is back in the special-needs filter' );

		// Put right once: the sync after that skips it again.
		$this->sync();

		$this->assertSame( 1, $this->last_sync_count( 'unchanged' ), 'a repaired pet is skipped again' );
	}
}
