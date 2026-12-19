<?php
/**
 * A term the sync or the spreadsheet import gives a pet keeps the backslashes
 * in its name.
 *
 * wp_set_object_terms() unslashes a name it is given, and both handed theirs
 * over as they were, so a colour typed as `Black\White` made a term called
 * `BlackWhite`. The slug drops the backslash either way, so once that term
 * existed, a correctly slashed name still found it by slug and was given it.
 *
 * A term damaged that way is renamed the next time the sync sees its value,
 * on a pet it skips as unchanged as well, and only if its name is exactly
 * what the bug made, so a term staff renamed since is left alone.
 *
 * Petstablished is never contacted. pre_http_request answers in its place, and
 * any other request fails the test.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Import\Importer;
use Petsync_Sync;
use ReflectionMethod;

final class TermNamesTest extends PetTestCase {

	private const COLOR = 'Black\White';

	private const DAMAGED = 'BlackWhite';

	private const SECONDARY_BREED = 'Collie\Mix';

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

		// The adopted list has nothing to offer here. Answer it anyway, in
		// case the sync asks.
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
	 * @param int                  $id      Record ID.
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed> The pet as the feed lists it.
	 */
	private function record( int $id, array $changes = array() ): array {
		return array_merge(
			array(
				'id'              => $id,
				'name'            => "Pet {$id}",
				'animal'          => 'Dog',
				'status'          => 'Available',
				'primary_color'   => self::COLOR,
				'secondary_breed' => self::SECONDARY_BREED,
			),
			$changes
		);
	}

	private function sync(): void {
		$this->assertTrue( ( new Petsync_Sync() )->run_sync( 'manual' ), 'the sync ran' );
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

	/**
	 * @param int    $post_id  Pet.
	 * @param string $taxonomy Taxonomy.
	 * @return string[] The names of the pet's terms in it.
	 */
	private function names( int $post_id, string $taxonomy ): array {
		clean_object_term_cache( $post_id, 'vcps_pet' );

		return wp_list_pluck( (array) get_the_terms( $post_id, $taxonomy ), 'name' );
	}

	/**
	 * @return \WP_Term[] Every colour term.
	 */
	private function colors(): array {
		return get_terms(
			array(
				'taxonomy'   => 'vcps_pet_color',
				'hide_empty' => false,
			)
		);
	}

	/**
	 * Rename the colour term to what the sync made of it before the fix, the
	 * way the bug did: handed over unslashed.
	 *
	 * @return int The term's ID.
	 */
	private function damage_the_color(): int {
		$term = get_term_by( 'slug', sanitize_title( self::COLOR ), 'vcps_pet_color' );
		$this->assertInstanceOf( \WP_Term::class, $term );

		wp_update_term( $term->term_id, 'vcps_pet_color', array( 'name' => self::COLOR ) );
		$this->assertSame( self::DAMAGED, get_term( $term->term_id, 'vcps_pet_color' )->name, 'the fixture damages the name as the bug did' );

		return $term->term_id;
	}

	/**
	 * @param string $outcome `updated` or `unchanged`.
	 * @return int That count from the last sync.
	 */
	private function last_sync_count( string $outcome ): int {
		return (int) ( get_option( 'petsync_last_sync_stats' )[ $outcome ] ?? -1 );
	}

	/**
	 * Both kinds of term the sync sets: one that replaces the pet's terms,
	 * and one added alongside. A second sync adds no term.
	 */
	public function test_a_synced_pet_keeps_the_backslash_in_its_terms(): void {
		$this->feed = array( $this->record( 9101 ) );
		$this->sync();
		$this->sync();
		$pet = $this->pet( 9101 );

		$this->assertSame( array( self::COLOR ), $this->names( $pet, 'vcps_pet_color' ) );
		$this->assertContains( self::SECONDARY_BREED, $this->names( $pet, 'vcps_pet_breed' ) );
		$this->assertCount( 1, $this->colors(), 'no second term for the same colour' );
		$this->assertSame( 1, $this->last_sync_count( 'unchanged' ), 'an unchanged pet is still skipped' );
	}

	/**
	 * Every pet with the colour is put right by renaming the one term, and
	 * the pet is not rewritten for it.
	 */
	public function test_a_term_damaged_before_the_fix_is_put_right_by_the_next_sync(): void {
		$this->feed = array( $this->record( 9102 ) );
		$this->sync();
		$pet     = $this->pet( 9102 );
		$term_id = $this->damage_the_color();
		$slug    = get_term( $term_id, 'vcps_pet_color' )->slug;

		$this->sync();

		$this->assertSame( 1, $this->last_sync_count( 'unchanged' ), 'the pet itself is skipped' );
		$term = get_term( $term_id, 'vcps_pet_color' );
		$this->assertSame( self::COLOR, $term->name, 'the term has its backslash back' );
		$this->assertSame( $slug, $term->slug, 'the slug, which links and filters use, is unchanged' );
		$this->assertSame( array( self::COLOR ), $this->names( $pet, 'vcps_pet_color' ) );
		$this->assertCount( 1, $this->colors() );
	}

	/**
	 * Slashing alone would give the new pet the damaged term, found by its
	 * slug. No other pet with the colour is in the feed to put it right first.
	 */
	public function test_a_new_pet_is_not_given_a_damaged_term(): void {
		$this->feed = array( $this->record( 9103 ) );
		$this->sync();
		$term_id = $this->damage_the_color();

		$this->feed = array( $this->record( 9104 ) );
		$this->sync();

		$this->assertSame( array( self::COLOR ), $this->names( $this->pet( 9104 ), 'vcps_pet_color' ) );
		$this->assertSame( $term_id, (int) get_the_terms( $this->pet( 9104 ), 'vcps_pet_color' )[0]->term_id, 'the same term, put right' );
		$this->assertCount( 1, $this->colors() );
	}

	/**
	 * Only a name exactly as the bug left it is changed. Staff who renamed
	 * the term keep their name, and the pet keeps the term.
	 */
	public function test_a_term_staff_renamed_is_left_alone(): void {
		$this->feed = array( $this->record( 9105 ) );
		$this->sync();
		$pet  = $this->pet( 9105 );
		$term = get_term_by( 'slug', sanitize_title( self::COLOR ), 'vcps_pet_color' );
		wp_update_term( $term->term_id, 'vcps_pet_color', array( 'name' => 'Black and white' ) );

		$this->sync();

		$this->assertSame( 'Black and white', get_term( $term->term_id, 'vcps_pet_color' )->name );
		$this->assertSame( array( 'Black and white' ), $this->names( $pet, 'vcps_pet_color' ) );
	}

	/**
	 * The adopted status the sync records for a pet that left the feed goes
	 * through the same route.
	 */
	public function test_an_adopted_status_keeps_its_backslash(): void {
		$this->feed = array( $this->record( 9106 ) );
		$this->sync();
		$pet = $this->pet( 9106 );

		( new ReflectionMethod( Petsync_Sync::class, 'mark_adopted' ) )->invoke( new Petsync_Sync(), $pet, 'Adopted\Home', '' );

		$this->assertSame( array( 'Adopted\Home' ), $this->names( $pet, 'vcps_pet_status' ) );
	}

	public function test_an_imported_pet_keeps_the_backslash_in_its_terms(): void {
		Importer::run( "Name,Species,Color\nLuna,Dog," . self::COLOR . "\n", array( 'commit' => true ) );

		$pets = get_posts(
			array(
				'post_type'   => 'vcps_pet',
				'title'       => 'Luna',
				'numberposts' => 1,
			)
		);
		$this->assertNotEmpty( $pets );

		$this->assertSame( array( self::COLOR ), $this->names( $pets[0]->ID, 'vcps_pet_color' ) );
	}
}
