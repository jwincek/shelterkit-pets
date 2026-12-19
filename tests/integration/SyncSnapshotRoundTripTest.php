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
	 * @param int $pet Post ID.
	 */
	private function assert_kept_intact( int $pet ): void {
		$stored = json_decode( (string) get_post_meta( $pet, '_pet_api_response', true ), true );

		$this->assertIsArray( $stored, 'the stored record decodes' );
		$this->assertSame( self::NAME, $stored['name'] ?? null );
		$this->assertSame( self::SPECIAL_NEEDS, $stored['special_needs'] ?? null );

		Pet_Hydrator::flush_cache();
		$this->assertSame( self::SPECIAL_NEEDS, Pet_Hydrator::get( $pet, 'full' )['special_needs_detail'] ?? null, 'the pet shows what Petstablished sent' );
	}

	public function test_a_new_pet_keeps_a_quote_and_a_newline(): void {
		$this->feed = array( $this->quoted_record() );

		$this->sync();

		$this->assert_kept_intact( $this->pet() );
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
		$this->assert_kept_intact( $pet );
	}
}
