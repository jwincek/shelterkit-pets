<?php
/**
 * Migration 14: stored Petstablished records cut down to what the plugin reads.
 *
 * Until 1.0.0 the sync stored Petstablished's whole record for each pet, about
 * 250 fields: internal notes, euthanasia data, and the adopter's name, email
 * address and phone number. The sync trims a snapshot only when it rewrites
 * the pet, which a pet no longer in the feed does not get. So on a site that
 * upgraded without the 1.0.0 guide's purge script, which 3.0.0 removed, those
 * records stay in the database for every pet that has left the feed.
 *
 * These tests hold the migration to five things:
 *
 * - a full record comes out holding only the retained keys, with their values
 *   unchanged, and the pet displays exactly as before;
 * - `_pet_api_hash` is not touched, so the next sync still skips an unchanged
 *   pet;
 * - a second run writes nothing;
 * - a hand-entered pet, and a snapshot from another platform, are left alone;
 * - a snapshot it cannot save is tried again, and one it cannot read does not
 *   hold up the rail.
 *
 * Nothing is requested from Petstablished or anywhere else; any request fails
 * the test.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Pet_Hydrator;
use Petsync_Sync;
use WP_Error;

final class SnapshotTrimMigrationTest extends PetTestCase {

	/**
	 * Pets whose snapshot was written, in order.
	 *
	 * @var int[]
	 */
	private array $writes = array();

	/**
	 * Every request anything tried to make.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'update_post_metadata', array( $this, 'record_write' ), 10, 3 );
		add_filter( 'pre_http_request', array( $this, 'refuse_request' ), PHP_INT_MAX, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'update_post_metadata', array( $this, 'record_write' ), 10 );
		remove_filter( 'pre_http_request', array( $this, 'refuse_request' ), PHP_INT_MAX );

		$this->assertSame( array(), $this->requests, 'nothing is requested from anywhere' );

		parent::tear_down();
	}

	/**
	 * @param mixed  $check     Null to let the write go ahead.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @return mixed
	 */
	public function record_write( $check, $object_id, $meta_key ) {
		if ( '_pet_api_response' === $meta_key ) {
			$this->writes[] = (int) $object_id;
		}

		return $check;
	}

	/**
	 * @param mixed  $preempt Whether to short-circuit the request.
	 * @param array  $args    Request arguments.
	 * @param string $url     Request URL.
	 */
	public function refuse_request( $preempt, $args, $url ): WP_Error {
		$this->requests[] = (string) $url;

		return new WP_Error( 'http_request_refused', 'No request leaves this test.' );
	}

	// ─── Fixtures ───────────────────────────────────────────────────────────

	/**
	 * A record as Petstablished sends it, written by hand: some fields the
	 * plugin reads, then a sample of the ones it never does. The name and
	 * special needs hold a quote and a newline, which JSON escapes.
	 *
	 * @param int $id Record ID.
	 * @return array<string, mixed>
	 */
	private function full_record( int $id ): array {
		return array(
			'id'                         => $id,
			'name'                       => 'Biscuit "Bis" Jr.',
			'images'                     => array( array( 'image' => array( 'url' => "https://example.test/pets/{$id}.jpg" ) ) ),
			'weight'                     => '42',
			'adoption_fee'               => '150',
			'numerical_age'              => '3',
			'microchip_id'               => '985112000000001',
			'special_needs'              => "Daily pill.\nNo stairs.",
			'has_special_need'           => 'Yes',
			'is_ok_with_other_dogs'      => 'Yes',
			'is_ok_with_other_cats'      => 'No',
			'shots_up_to_date'           => 'Yes',
			'public_url'                 => "https://petstablished.com/adopt/{$id}",
			'date_aquired'               => '2026-11-02',
			'status'                     => 'Available',
			'animal'                     => 'Dog',
			'description'                => '<p>Loves "squeaky" toys.</p>',
			'dont_show_in_public_search' => false,
			'internal_id'                => "K-{$id}",
			'internal_notes'             => "SECRET-NOTE-{$id}",
			'euthanasia_date'            => '',
			'euthanasia_reason'          => 'SECRET-REASON',
			'petlover_name'              => 'SECRET-ADOPTER',
			'petlover_email'             => 'secret-adopter@example.test',
			'petlover_phone'             => '814-555-0100',
			'owner_address'              => '12 Hidden Lane',
			'latitude'                   => '40.1',
			'longitude'                  => '-80.2',
			'admin_url'                  => "https://petstablished.com/admin/pets/{$id}",
		);
	}

	/**
	 * What the migration should leave of full_record().
	 *
	 * @param int $id Record ID.
	 * @return array<string, mixed>
	 */
	private function retained( int $id ): array {
		return array_intersect_key( $this->full_record( $id ), array_flip( Petsync_Sync::get_retained_api_keys() ) );
	}

	/**
	 * A pet holding a whole record, as builds before 1.0.0 stored it.
	 *
	 * @param int         $record_id Record ID.
	 * @param array       $args      Overrides for wp_insert_post.
	 * @param string|null $provider  Its `_pet_provider`; null for none, as
	 *                               builds before 1.1.0 left it.
	 * @return int Post ID.
	 */
	private function pet_with_full_record( int $record_id, array $args = array(), ?string $provider = Petsync_Sync::PROVIDER ): int {
		$id = $this->make_manual_pet( array_merge( array( 'post_title' => 'Biscuit' ), $args ) );

		update_post_meta( $id, '_pet_ps_id', (string) $record_id );
		if ( null !== $provider ) {
			update_post_meta( $id, '_pet_provider', $provider );
		}
		update_post_meta( $id, '_pet_api_response', wp_slash( wp_json_encode( $this->full_record( $record_id ) ) ) );
		update_post_meta( $id, '_pet_api_hash', hash( 'sha256', "record {$record_id}" ) );

		Pet_Hydrator::flush_cache();

		return $id;
	}

	/**
	 * @param int $post_id Pet.
	 * @return mixed The stored snapshot, decoded.
	 */
	private function snapshot( int $post_id ) {
		return json_decode( (string) get_post_meta( $post_id, '_pet_api_response', true ), true );
	}

	// ─── Tests ──────────────────────────────────────────────────────────────

	/**
	 * Through the rail, from 3.2.0's data version, for a listed pet, a draft
	 * and a trashed pet alike.
	 */
	public function test_a_full_record_keeps_only_the_keys_the_plugin_reads(): void {
		update_option( 'petsync_db_version', 13, true );
		$pets   = array(
			1400001 => $this->pet_with_full_record( 1400001 ),
			1400002 => $this->pet_with_full_record( 1400002, array( 'post_status' => 'draft' ) ),
			1400003 => $this->pet_with_full_record( 1400003, array( 'post_status' => 'trash' ) ),
		);
		$hashes = array_map( static fn( int $id ) => get_post_meta( $id, '_pet_api_hash', true ), $pets );
		$shown  = array_map( static fn( int $id ) => Pet_Hydrator::get( $id ), $pets );

		$result = petsync_run_migrations();

		$this->assertSame( range( 14, PETSYNC_DB_VERSION ), $result['ran'] );
		$this->assertSame( PETSYNC_DB_VERSION, (int) get_option( 'petsync_db_version' ) );

		foreach ( $pets as $record_id => $id ) {
			$this->assertGreaterThan( 10, count( $this->retained( $record_id ) ), 'the fixture keeps enough to show a pet' );
			$this->assertSame( $this->retained( $record_id ), $this->snapshot( $id ), 'only the retained keys, values and order unchanged' );
			$this->assertStringNotContainsString( 'SECRET', (string) get_post_meta( $id, '_pet_api_response', true ) );
			$this->assertSame( $hashes[ $record_id ], get_post_meta( $id, '_pet_api_hash', true ), 'the change-detection hash is left alone' );
		}

		Pet_Hydrator::flush_cache();
		$this->assertSame( $shown, array_map( static fn( int $id ) => Pet_Hydrator::get( $id ), $pets ), 'every pet displays as it did' );
	}

	public function test_running_it_again_changes_nothing(): void {
		$first = $this->pet_with_full_record( 1400011 );
		$this->assertTrue( Petsync_Sync::trim_stored_snapshots() );

		$second       = $this->pet_with_full_record( 1400012 );
		$this->writes = array();
		$this->assertTrue( Petsync_Sync::trim_stored_snapshots() );
		$this->assertSame( array( $second ), $this->writes, 'a snapshot already trimmed is not written again' );

		$stored       = array_map( static fn( int $id ) => get_post_meta( $id, '_pet_api_response', true ), array( $first, $second ) );
		$this->writes = array();
		$this->assertTrue( Petsync_Sync::trim_stored_snapshots() );

		$this->assertSame( array(), $this->writes );
		$this->assertSame( $stored, array_map( static fn( int $id ) => get_post_meta( $id, '_pet_api_response', true ), array( $first, $second ) ) );
	}

	public function test_a_hand_entered_pet_is_untouched(): void {
		update_option( 'petsync_db_version', 13, true );
		$synced = $this->pet_with_full_record( 1400021 );
		$manual = $this->make_manual_pet( array( 'post_title' => 'Clover' ) );
		update_post_meta( $manual, '_pet_weight', '12' );
		update_post_meta( $manual, '_pet_microchip_id', '985112000000099' );
		update_post_meta( $manual, '_pet_ok_with_cats', 'yes' );
		update_post_meta( $manual, '_pet_special_needs_detail', wp_slash( "Needs a \"quiet\" home.\nNo cats." ) );
		Pet_Hydrator::flush_cache();
		$shown        = Pet_Hydrator::get( $manual );
		$meta         = get_post_meta( $manual );
		$modified     = get_post( $manual )->post_modified_gmt;
		$this->writes = array();

		$this->assertSame( range( 14, PETSYNC_DB_VERSION ), petsync_run_migrations()['ran'] );

		$this->assertSame( array( $synced ), $this->writes, 'the synced pet is trimmed, and nothing is written for the other' );
		$this->assertSame( $meta, get_post_meta( $manual ) );
		$this->assertSame( $modified, get_post( $manual )->post_modified_gmt );
		Pet_Hydrator::flush_cache();
		$this->assertSame( $shown, Pet_Hydrator::get( $manual ) );
	}

	/**
	 * The retained keys are Petstablished's spellings. A pet with no provider
	 * recorded is one of its pets from before 1.1.0, since only its sync ever
	 * stored a snapshot; another platform's snapshot would lose every field.
	 */
	public function test_only_petstablished_snapshots_are_trimmed(): void {
		$legacy  = $this->pet_with_full_record( 1400031, array(), null );
		$foreign = $this->make_manual_pet();
		update_post_meta( $foreign, '_pet_provider', 'rescuegroups' );
		update_post_meta(
			$foreign,
			'_pet_api_response',
			wp_slash(
				wp_json_encode(
					array(
						'animalID'         => 'RG-7',
						'animalName'       => 'Pepper',
						'animalOKWithCats' => 'Yes',
					)
				)
			)
		);
		$theirs = get_post_meta( $foreign, '_pet_api_response', true );

		$this->assertTrue( Petsync_Sync::trim_stored_snapshots() );

		$this->assertSame( $this->retained( 1400031 ), $this->snapshot( $legacy ) );
		$this->assertSame( $theirs, get_post_meta( $foreign, '_pet_api_response', true ) );
	}

	/**
	 * A snapshot that is not JSON is read by nothing, and the next rewrite
	 * replaces it. Failing the rail on it would run the migration again on
	 * every page load, for good.
	 */
	public function test_a_snapshot_that_does_not_decode_is_left_alone(): void {
		$pet = $this->make_synced_pet();
		update_post_meta( $pet, '_pet_api_response', '{"id": 900001, "name": "Bo' );
		$this->writes = array();

		$this->assertTrue( Petsync_Sync::trim_stored_snapshots() );

		$this->assertSame( array(), $this->writes );
		$this->assertSame( '{"id": 900001, "name": "Bo', get_post_meta( $pet, '_pet_api_response', true ) );
	}

	public function test_a_snapshot_it_cannot_save_is_tried_again(): void {
		update_option( 'petsync_db_version', 13, true );
		$pet    = $this->pet_with_full_record( 1400041 );
		$refuse = static fn( $check, $object_id, $meta_key ) => '_pet_api_response' === $meta_key ? false : $check;

		add_filter( 'update_post_metadata', $refuse, 20, 3 );
		$result = petsync_run_migrations();
		remove_filter( 'update_post_metadata', $refuse, 20 );

		$this->assertSame( 14, $result['failed'] );
		$this->assertSame( 13, (int) get_option( 'petsync_db_version' ), 'recorded as done, it would never run again' );
		$this->assertArrayHasKey( 'internal_notes', $this->snapshot( $pet ) );

		$this->assertSame( range( 14, PETSYNC_DB_VERSION ), petsync_run_migrations()['ran'] );
		$this->assertSame( $this->retained( 1400041 ), $this->snapshot( $pet ) );
	}
}
