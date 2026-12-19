<?php
/**
 * A synced pet's name and description keep their backslashes.
 *
 * The sync saves a pet's name as its title and its description as its
 * content. wp_insert_post() and wp_update_post() unslash what they are given,
 * and the sync handed them its text as it was, so every backslash was lost:
 * a description signed off with ¯\_(ツ)_/¯ showed ¯_(ツ)_/¯.
 *
 * A pet saved that way before the fix is put right by the next sync, though
 * the sync skips a pet whose record has not changed on Petstablished. The
 * name is also in the stored record, so #228 rewrites a pet whose record lost
 * the same backslash; the description is not, and only this catches it.
 *
 * Petstablished is never contacted. pre_http_request answers in its place, and
 * any other request fails the test.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Sync;

final class SyncPostTextTest extends PetTestCase {

	private const RECORD_ID = 8201;

	private const NAME = 'Biscuit \o/';

	private const DESCRIPTION = '<p>Loves a nap. ¯\_(ツ)_/¯</p>';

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
				'name'        => self::NAME,
				'animal'      => 'Dog',
				'status'      => 'Available',
				'description' => self::DESCRIPTION,
			),
			$changes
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
	 * @param string $outcome `updated` or `unchanged`.
	 * @return int That count from the last sync.
	 */
	private function last_sync_count( string $outcome ): int {
		return (int) ( get_option( 'petsync_last_sync_stats' )[ $outcome ] ?? -1 );
	}

	/**
	 * @param int $pet Post ID.
	 */
	private function assert_kept_intact( int $pet ): void {
		clean_post_cache( $pet );

		$this->assertSame( self::NAME, get_post_field( 'post_title', $pet, 'raw' ), 'the name keeps its backslash' );
		$this->assertSame( self::DESCRIPTION, get_post_field( 'post_content', $pet, 'raw' ), 'the description keeps its backslash' );
	}

	public function test_a_new_pet_keeps_the_backslashes(): void {
		$this->feed = array( $this->record() );

		$this->sync();

		$this->assert_kept_intact( $this->pet() );
	}

	/**
	 * The record changes on Petstablished: the sync updates a pet it already
	 * has, by the other route.
	 */
	public function test_an_updated_pet_keeps_the_backslashes(): void {
		$this->feed = array(
			$this->record(
				array(
					'name'        => 'Biscuit',
					'description' => '<p>Loves a nap.</p>',
				)
			),
		);
		$this->sync();
		$pet = $this->pet();

		$this->feed = array( $this->record() );
		$this->sync();

		$this->assertSame( $pet, $this->pet(), 'the same pet was updated' );
		$this->assert_kept_intact( $pet );
	}

	/**
	 * The check that puts right a pet saved before the fix must not stop an
	 * intact one from being skipped, or every sync would rewrite it.
	 */
	public function test_an_unchanged_pet_with_backslashes_is_still_skipped(): void {
		$this->feed = array( $this->record() );
		$this->sync();

		$this->sync();

		$this->assertSame( 1, $this->last_sync_count( 'unchanged' ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function damaged_fields(): array {
		return array(
			'the name'        => array( 'post_title', self::NAME ),
			'the description' => array( 'post_content', self::DESCRIPTION ),
		);
	}

	/**
	 * A pet saved before the fix is put right by the next sync, though its
	 * record on Petstablished has not changed, and then skipped again.
	 *
	 * Each field is damaged alone, so that a check of only one of them fails.
	 *
	 * @dataProvider damaged_fields
	 *
	 * @param string $field The post field.
	 * @param string $sent  What Petstablished sends for it.
	 */
	public function test_text_saved_before_the_fix_is_put_right_by_the_next_sync( string $field, string $sent ): void {
		$this->feed = array( $this->record() );
		$this->sync();
		$pet      = $this->pet();
		$hash     = get_post_meta( $pet, '_pet_api_hash', true );
		$snapshot = get_post_meta( $pet, '_pet_api_response', true );

		// Saved as the sync did before the fix: handed over as it was, and
		// unslashed on the way in.
		wp_update_post(
			array(
				'ID'   => $pet,
				$field => $sent,
			)
		);
		clean_post_cache( $pet );
		$this->assertSame( stripslashes( $sent ), get_post_field( $field, $pet, 'raw' ), 'the fixture loses the backslash as the bug did' );

		$this->sync();

		$this->assertSame( $hash, get_post_meta( $pet, '_pet_api_hash', true ), 'the record on Petstablished is unchanged' );
		$this->assertSame( $snapshot, get_post_meta( $pet, '_pet_api_response', true ), 'the stored record was intact, so #228 had no cause to rewrite the pet' );
		$this->assertSame( 1, $this->last_sync_count( 'updated' ), 'the pet was rewritten' );
		$this->assert_kept_intact( $pet );

		$this->sync();

		$this->assertSame( 1, $this->last_sync_count( 'unchanged' ), 'a repaired pet is skipped again' );
	}
}
