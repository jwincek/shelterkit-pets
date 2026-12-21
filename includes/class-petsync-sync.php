<?php
/**
 * ShelterKit Pets Sync Handler
 *
 * Handles synchronization of pets from Petstablished API.
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Sync {

	private const API_BASE = 'https://petstablished.com/api/v2/public/pets';

	/**
	 * Slug identifying the shelter platform this sync imports from.
	 *
	 * Stamped onto every imported pet as `_pet_provider` so the identity lookup
	 * and stale-pet pruning below stay scoped to this provider's records. Record
	 * IDs are only unique within a provider, so without this scoping a second
	 * provider's pets could collide on ID or be drafted as "stale" by a sync
	 * that never saw them.
	 */
	public const PROVIDER = 'petstablished';

	private const SESSION_TRANSIENT = 'petsync_sync_session';

	/**
	 * How a snapshot is encoded, by the sync and by trim_stored_snapshots().
	 */
	private const SNAPSHOT_JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	private array $stats = array(
		'created'   => 0,
		'updated'   => 0,
		'unchanged' => 0,
		'removed'   => 0,
		'adopted'   => 0,
		'errors'    => array(),
	);

	public function __construct() {
		// Register with accepted_args=0 so do_action's default empty-string arg
		// doesn't override our $trigger default of 'cron'.
		add_action( 'petsync_scheduled_sync', array( $this, 'run_sync' ), 10, 0 );
		add_action( 'wp_ajax_petsync_start_sync', array( $this, 'ajax_start_sync' ) );
		add_action( 'wp_ajax_petsync_process_batch', array( $this, 'ajax_process_batch' ) );
		add_action( 'wp_ajax_petsync_finish_sync', array( $this, 'ajax_finish_sync' ) );
	}

	// === AJAX Handlers for JS-based sync ===

	public function ajax_start_sync(): void {
		check_ajax_referer( 'petsync_sync', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$settings = Petsync_Admin::get_settings();

		if ( empty( $settings['public_key'] ) ) {
			$this->record_error_run( 'manual', 'Public key not configured' );
			wp_send_json_error( 'Public key not configured' );
		}

		// Fetch all pets from API.
		$result = $this->fetch_pets( $settings['public_key'] );

		if ( is_wp_error( $result ) ) {
			$this->record_error_run( 'manual', $result->get_error_message() );
			wp_send_json_error( $result->get_error_message() );
		}

		$pets = $result['pets'];

		// Store pets in transient for batch processing.
		set_transient( 'petsync_sync_pets', $pets, HOUR_IN_SECONDS );
		set_transient( 'petsync_sync_in_progress', true, 10 * MINUTE_IN_SECONDS );

		// When the fetch was incomplete, flag it so ajax_finish_sync skips
		// stale-pet pruning — pets on the unfetched pages must not be drafted.
		if ( ! $result['complete'] ) {
			set_transient( 'petsync_sync_incomplete', true, HOUR_IN_SECONDS );
		}

		// Initialize the server-side session aggregator. Stats accumulate here
		// across batch calls so the final log entry doesn't depend on the
		// browser POSTing back honest numbers. Seed with any page-fetch errors.
		set_transient(
			self::SESSION_TRANSIENT,
			array(
				'started'       => time(),
				'trigger'       => 'manual',
				'running_stats' => array(
					'created'   => 0,
					'updated'   => 0,
					'unchanged' => 0,
					'errors'    => 0,
				),
				'errors'        => $result['errors'],
			),
			HOUR_IN_SECONDS
		);

		wp_send_json_success(
			array(
				'total'      => count( $pets ),
				'batchSize'  => $settings['batch_size'],
				'incomplete' => ! $result['complete'],
			)
		);
	}

	public function ajax_process_batch(): void {
		check_ajax_referer( 'petsync_sync', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$offset = absint( $_POST['offset'] ?? 0 );
		$limit  = absint( $_POST['limit'] ?? 10 );

		$pets = get_transient( 'petsync_sync_pets' );

		if ( ! $pets ) {
			wp_send_json_error( 'Sync session expired. Please start again.' );
		}

		$batch        = array_slice( $pets, $offset, $limit );
		$stats        = array(
			'created'   => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'errors'    => 0,
		);
		$batch_errors = array();

		foreach ( $batch as $pet_data ) {
			$result = $this->process_single_pet( $pet_data );
			if ( $result === 'errors' ) {
				++$stats['errors'];
				$batch_errors[] = 'Pet ID ' . ( $pet_data['id'] ?? 'unknown' );
			} else {
				++$stats[ $result ];
			}
		}

		// Accumulate into the session aggregator so ajax_finish_sync can
		// build the audit log entry from server-side state.
		$session = get_transient( self::SESSION_TRANSIENT );
		if ( is_array( $session ) ) {
			foreach ( $stats as $key => $count ) {
				$session['running_stats'][ $key ] = ( $session['running_stats'][ $key ] ?? 0 ) + $count;
			}
			$session['errors'] = array_merge( $session['errors'] ?? array(), $batch_errors );
			set_transient( self::SESSION_TRANSIENT, $session, HOUR_IN_SECONDS );
		}

		wp_send_json_success(
			array(
				'processed' => count( $batch ),
				'stats'     => $stats,
			)
		);
	}

	public function ajax_finish_sync(): void {
		check_ajax_referer( 'petsync_sync', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$pets            = get_transient( 'petsync_sync_pets' );
		$incomplete      = (bool) get_transient( 'petsync_sync_incomplete' );
		$removed         = 0;
		$adopted         = 0;
		$adoption_errors = array();

		// Only prune stale pets when the fetch was complete — otherwise pets on
		// the unfetched pages would be wrongly drafted. The adoption check
		// needs the complete feed too, to leave alone every pet it lists.
		if ( $pets && ! $incomplete ) {
			$removed         = $this->remove_stale_pets( $pets );
			$adoptions       = $this->record_adoptions( (string) ( Petsync_Admin::get_settings()['public_key'] ?? '' ), $pets );
			$adopted         = $adoptions['adopted'];
			$adoption_errors = $adoptions['errors'];
		}

		// Time-based, so it runs whether or not THIS fetch completed. That is
		// deliberate: the case it exists for is a provider that has gone away,
		// where every fetch is incomplete and the completeness guard above
		// would mean it never fires. The evidence here is weeks of absence, not
		// one bad response.
		$draft_days = (int) ( Petsync_Admin::get_settings()['stale_draft_days'] ?? 0 );
		if ( $draft_days > 0 ) {
			self::draft_stale_pets( $draft_days );
		}

		// Build the log entry from the server-side session aggregator.
		$session = get_transient( self::SESSION_TRANSIENT );
		if ( is_array( $session ) ) {
			$running = $session['running_stats'] ?? array();
			$errors  = array_merge( $session['errors'] ?? array(), $adoption_errors );
			$stats   = array(
				'created'   => (int) ( $running['created'] ?? 0 ),
				'updated'   => (int) ( $running['updated'] ?? 0 ),
				'unchanged' => (int) ( $running['unchanged'] ?? 0 ),
				'removed'   => $removed,
				'adopted'   => $adopted,
				'errors'    => (int) ( $running['errors'] ?? 0 ) + count( $adoption_errors ),
			);
			$outcome = ( $stats['errors'] > 0 || $incomplete || ! empty( $errors ) ) ? 'partial' : 'success';
			$started = (int) ( $session['started'] ?? time() );
			$ended   = time();

			Petsync_Sync_Log::record(
				Petsync_Sync_Log::build_entry(
					$started,
					$ended,
					'manual',
					$outcome,
					$stats,
					$errors
				)
			);

			// Preserve back-compat: keep writing last_sync_stats in its legacy shape.
			update_option(
				'petsync_last_sync_stats',
				array(
					'created'   => $stats['created'],
					'updated'   => $stats['updated'],
					'unchanged' => $stats['unchanged'],
					'removed'   => $stats['removed'],
					'adopted'   => $stats['adopted'],
					'errors'    => $errors,
				)
			);
		}

		// Clean up.
		delete_transient( 'petsync_sync_pets' );
		delete_transient( 'petsync_sync_in_progress' );
		delete_transient( 'petsync_sync_incomplete' );
		delete_transient( self::SESSION_TRANSIENT );

		update_option( 'petsync_last_sync', time() );

		wp_send_json_success(
			array(
				'removed' => $removed,
				'adopted' => $adopted,
			)
		);
	}

	/**
	 * Record an immediate error-outcome entry for sync attempts that fail before
	 * any pets are processed (missing key, API fetch error, fatal exception).
	 */
	private function record_error_run( string $trigger, string $message, ?int $started = null ): void {
		$ended   = time();
		$started = $started ?? $ended;
		Petsync_Sync_Log::record(
			Petsync_Sync_Log::build_entry(
				$started,
				$ended,
				$trigger,
				'error',
				array(),
				array( $message )
			)
		);
	}

	// === Background sync for cron ===

	public function run_sync( string $trigger = 'cron' ): bool {
		$started  = time();
		$settings = Petsync_Admin::get_settings();

		// No key, nothing to sync. A scheduled run without one was scheduled
		// by a version that did so regardless, on every install, so it stops
		// the schedule instead of logging a failure every evening. Checked
		// before the Sunday skip, which would otherwise log an entry first.
		if ( 'cron' === $trigger && empty( $settings['public_key'] ) ) {
			wp_clear_scheduled_hook( 'petsync_scheduled_sync' );
			return false;
		}

		// Sunday skip: when the user has chosen the 6pm-skip-Sunday schedule
		// and this cron run lands on a Sunday in the site timezone, record
		// the skip and bail. Recording it is intentional — proves to the
		// user that cron fired and made a deliberate decision.
		if ( $trigger === 'cron'
			&& $settings['sync_interval'] === Petsync_Admin::SCHEDULE_6PM_SKIP_SUNDAY
			&& wp_date( 'w' ) === '0'
		) {
			Petsync_Sync_Log::record(
				Petsync_Sync_Log::build_entry(
					$started,
					time(),
					$trigger,
					'success',
					array(),
					array(),
					'Skipped: Sunday'
				)
			);
			return true;
		}

		if ( empty( $settings['public_key'] ) ) {
			$this->record_error_run( $trigger, 'Public key not configured' );
			return false;
		}

		set_transient( 'petsync_sync_in_progress', true, 10 * MINUTE_IN_SECONDS );

		try {
			$result = $this->fetch_pets( $settings['public_key'] );

			if ( is_wp_error( $result ) ) {
				$message = $result->get_error_message();
				delete_transient( 'petsync_sync_in_progress' );
				$this->record_error_run( $trigger, $message, $started );
				return false;
			}

			$pets = $result['pets'];

			foreach ( $pets as $pet_data ) {
				$status = $this->process_single_pet( $pet_data );
				if ( $status === 'errors' ) {
					$this->stats['errors'][] = 'Pet ID ' . ( $pet_data['id'] ?? 'unknown' );
				} else {
					++$this->stats[ $status ];
				}
			}

			// Only prune stale pets when the fetch was complete — otherwise pets
			// on the unfetched pages would be wrongly drafted. The adoption
			// check needs the complete feed too, to leave alone every pet it
			// lists.
			if ( $result['complete'] ) {
				$this->stats['removed'] = $this->remove_stale_pets( $pets );

				$adoptions              = $this->record_adoptions( (string) $settings['public_key'], $pets );
				$this->stats['adopted'] = $adoptions['adopted'];
				$this->stats['errors']  = array_merge( $this->stats['errors'], $adoptions['errors'] );
			}

			// Time-based, so it runs whether or not THIS fetch completed. That is
			// deliberate: the case it exists for is a provider that has gone away,
			// where every fetch is incomplete and the completeness guard above
			// would mean it never fires. The evidence here is weeks of absence, not
			// one bad response.
			$draft_days = (int) ( Petsync_Admin::get_settings()['stale_draft_days'] ?? 0 );
			if ( $draft_days > 0 ) {
				self::draft_stale_pets( $draft_days );
			}

			// Surface page-level fetch errors in the log.
			$this->stats['errors'] = array_merge( $this->stats['errors'], $result['errors'] );

			$ended   = time();
			$outcome = ( empty( $this->stats['errors'] ) && $result['complete'] ) ? 'success' : 'partial';

			Petsync_Sync_Log::record(
				Petsync_Sync_Log::build_entry(
					$started,
					$ended,
					$trigger,
					$outcome,
					array(
						'created'   => $this->stats['created'],
						'updated'   => $this->stats['updated'],
						'unchanged' => $this->stats['unchanged'],
						'removed'   => $this->stats['removed'],
						'adopted'   => $this->stats['adopted'],
						'errors'    => count( $this->stats['errors'] ),
					),
					$this->stats['errors']
				)
			);

			update_option( 'petsync_last_sync', $ended );
			update_option( 'petsync_last_sync_stats', $this->stats );
			delete_transient( 'petsync_sync_in_progress' );

			return true;
		} catch ( \Throwable $e ) {
			delete_transient( 'petsync_sync_in_progress' );
			$this->record_error_run( $trigger, 'Fatal: ' . $e->getMessage(), $started );
			return false;
		}
	}

	// === Core Methods ===

	/**
	 * Maximum number of pages to fetch (safety valve against infinite loops).
	 */
	private const MAX_PAGES = 50;

	/**
	 * Attempts per page before a page is considered failed (transient errors).
	 */
	private const FETCH_RETRIES = 3;

	/**
	 * Fetch all pets from the Petstablished API, paginating automatically.
	 *
	 * Resilient to transient failures: each page is retried (FETCH_RETRIES) with
	 * linear backoff, and if a later page still fails the run keeps the pets it
	 * already collected and reports itself INCOMPLETE rather than discarding
	 * everything. Callers MUST skip stale-pet pruning on an incomplete run —
	 * otherwise pets that merely live on an unfetched page would be wrongly
	 * drafted. fetch_page() reduces each record to the consumed-key subset, so
	 * the batch transient stays small and free of upstream PII.
	 *
	 * @param string $public_key Petstablished public API key.
	 * @return array|WP_Error { pets: array[], complete: bool, errors: string[] }
	 *                        on any progress; WP_Error only if even page 1 fails.
	 */
	private function fetch_pets( string $public_key ): array|WP_Error {
		$all_pets     = array();
		$page_errors  = array();
		$current_page = 1;
		$total_pages  = 1; // Updated after the first successful response.
		$complete     = true;

		while ( $current_page <= $total_pages ) {
			if ( $current_page > self::MAX_PAGES ) {
				$complete      = false;
				$page_errors[] = sprintf( 'Stopped at the %d-page safety limit before fetching all %d pages.', self::MAX_PAGES, $total_pages );
				break;
			}

			$page = $this->fetch_page( $public_key, $current_page );

			if ( is_wp_error( $page ) ) {
				// Couldn't fetch even the first page — nothing to sync at all.
				if ( empty( $all_pets ) ) {
					return $page;
				}
				// A later page failed after retries: keep what we have and mark
				// the run incomplete so the caller skips stale-pet pruning.
				$complete      = false;
				$page_errors[] = $page->get_error_message();
				break;
			}

			array_push( $all_pets, ...$page['collection'] );

			$total_pages = max( 1, $page['total_pages'] );
			++$current_page;
		}

		return array(
			'pets'     => $all_pets,
			'complete' => $complete,
			'errors'   => $page_errors,
		);
	}

	/**
	 * Fetch a single page with retry/backoff on transient failures.
	 *
	 * Retries network errors, 429 (rate limit), 5xx, and malformed bodies;
	 * fails fast on 4xx client errors (e.g. a bad public key) where retrying
	 * cannot help.
	 *
	 * Each record is cut down to $keep here, before it leaves this method. A
	 * record carries the shelter's whole file on the pet: owner and adopter
	 * contact details, internal notes, euthanasia data. None of that may reach
	 * a transient, the database or a log.
	 *
	 * @param string        $public_key Petstablished public API key.
	 * @param int           $page       1-based page number.
	 * @param array         $search     Further search filters, by name: `status` asks for `search[status]`.
	 * @param string[]|null $keep       The record keys to keep. Null keeps those the sync consumes.
	 * @return array|WP_Error { collection: array[], total_pages: int } or error.
	 */
	private function fetch_page( string $public_key, int $page, array $search = array(), ?array $keep = null ): array|WP_Error {
		$keep  = array_flip( $keep ?? self::get_consumed_api_keys() );
		$query = array(
			'public_key'        => $public_key,
			'pagination[limit]' => 100,
			'pagination[page]'  => $page,
		);

		foreach ( $search as $name => $value ) {
			$query[ 'search[' . $name . ']' ] = (string) $value;
		}

		// Every species unless the shelter chose some. This was hard-coded to
		// cats and dogs, so a shelter's rabbits and birds never arrived.
		$species = self::synced_species();
		if ( $species ) {
			$query['search[animal]'] = implode( ',', $species );
		}

		$url = add_query_arg( $query, self::API_BASE );

		$error = new WP_Error( 'fetch_failed', sprintf( 'Page %d: fetch failed', $page ) );

		for ( $attempt = 1; $attempt <= self::FETCH_RETRIES; $attempt++ ) {
			$response = wp_remote_get( $url, array( 'timeout' => 30 ) );

			if ( is_wp_error( $response ) ) {
				$error = new WP_Error( 'http_error', sprintf( 'Page %d: %s', $page, $response->get_error_message() ) );
			} else {
				$code = (int) wp_remote_retrieve_response_code( $response );

				if ( 200 === $code ) {
					$data = json_decode( wp_remote_retrieve_body( $response ), true );
					if ( isset( $data['collection'] ) && is_array( $data['collection'] ) ) {
						return array(
							'collection'  => array_map(
								static fn( $pet ): array => is_array( $pet ) ? array_intersect_key( $pet, $keep ) : array(),
								array_values( $data['collection'] )
							),
							'total_pages' => (int) ( $data['pagination']['total_pages'] ?? 1 ),
						);
					}
					$error = new WP_Error( 'invalid_response', sprintf( 'Page %d: malformed API response', $page ) );
				} elseif ( 429 !== $code && $code < 500 ) {
					// Client error (bad key/params) — retrying will not help.
					return new WP_Error( 'api_error', sprintf( 'Page %d: API returned status %d', $page, $code ) );
				} else {
					$error = new WP_Error( 'api_error', sprintf( 'Page %d: API returned status %d', $page, $code ) );
				}
			}

			// Linear backoff (1s, 2s, …) between attempts; none after the last.
			if ( $attempt < self::FETCH_RETRIES ) {
				sleep( $attempt );
			}
		}

		return $error;
	}

	private function process_single_pet( array $data ): string {
		$ps_id = $data[ \Petsync\Core\Provider_Map::identity_key( self::PROVIDER ) ] ?? null;

		if ( ! $ps_id ) {
			return 'errors';
		}

		// Compute a hash of the incoming API payload for change detection.
		// We use a stable JSON encoding (keys sorted) so that identical data
		// always produces the same hash regardless of key ordering.
		$api_hash = $this->compute_api_hash( $data );

		// Find the existing pet by provider + record ID. Both halves matter:
		// record IDs are unique only within a provider, so matching on the ID
		// alone could bind this record to another platform's pet.
		$existing = get_posts(
			array(
				'post_type'   => 'vcps_pet',
				'post_status' => 'any',
				'numberposts' => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- identity lookup; both keys are indexed in postmeta.
				'meta_query'  => array(
					array(
						'key'   => '_pet_ps_id',
						'value' => (string) $ps_id,
					),
					array(
						'key'   => '_pet_provider',
						'value' => self::PROVIDER,
					),
				),
			)
		);

		$post_id = $existing ? $existing[0]->ID : 0;

		// Honor Petstablished's "don't show in public search" flag: such pets
		// are imported as drafts so they never surface on the public wall, in
		// the publish-only abilities, or in feeds. They re-publish automatically
		// if the flag is later cleared (it is part of the change-detection hash).
		$post_keys  = \Petsync\Core\Provider_Map::post_keys( self::PROVIDER );
		$private_at = $post_keys['private_when'] ?? '';
		$is_private = '' !== $private_at && ! empty( $data[ $private_at ] );

		// Nor does a pet whose status the site does not show. The feed is not
		// filtered by status, so an adopted, returned or euthanized pet used to
		// get a public page offering an adoption application. See
		// Pet_Visibility for which statuses are shown.
		$status = $this->status_of( $data );
		$reason = $is_private
			? \Petsync\Core\Pet_Visibility::HIDDEN_UPSTREAM
			: ( \Petsync\Core\Pet_Visibility::is_shown( $status ) ? '' : \Petsync\Core\Pet_Visibility::STATUS_NOT_SHOWN );

		// Prepare post data.
		$post_data = array(
			'post_type'    => 'vcps_pet',
			'post_status'  => '' === $reason ? 'publish' : 'draft',
			'post_title'   => sanitize_text_field( $data[ $post_keys['title'] ?? '' ] ?? 'Unnamed Pet' ),
			'post_content' => wp_kses_post( $data[ $post_keys['content'] ?? '' ] ?? '' ),
		);

		if ( $post_id ) {
			// The provider lists this pet, whatever else happens below. The
			// skip that follows used to return before this was recorded, so a
			// listed pet whose data had not changed looked stale after a week.
			$this->mark_seen( $post_id );
			\Petsync\Core\Pet_Visibility::record( $post_id, $reason );

			// A term whose name lost a backslash before 3.3.0 is shared by every
			// pet with that value, and most of them are skipped below, so it is
			// put right here rather than by rewriting a pet.
			foreach ( self::terms_of( $data ) as [ $taxonomy, $name ] ) {
				\Petsync\Core\Term_Names::repair( $name, $taxonomy );
			}

			// Skip a pet whose data has not changed, but only if it is already
			// published or drafted as this sync would leave it, and its stored
			// record is the one this sync would store. A pet drafted for leaving
			// the feed comes back with the same data, and the skip used to keep
			// it a draft for good. Records, names and descriptions stored
			// before 3.3.0 lost their backslashes, and the hash, taken from
			// what Petstablished sends, cannot tell: the skip kept them damaged
			// until the pet changed.
			$stored_hash = get_post_meta( $post_id, '_pet_api_hash', true );
			if ( $stored_hash === $api_hash
				&& get_post_status( $post_id ) === $post_data['post_status']
				&& $this->snapshot_is_current( $post_id, $data )
				&& self::post_text_is_whole( $post_id, $post_data )
			) {
				// Unchanged data can still mean a photo needs fetching: its file
				// went missing (a database restored without uploads/), or its
				// download failed on an earlier sync. Either way the shortcut
				// used to leave the pet without a photo for good.
				if ( self::photo_wanted( $post_id, $data ) ) {
					$this->maybe_set_featured_image( $post_id, $data );
					return 'updated';
				}

				return 'unchanged';
			}

			// Something changed — full update. A pet the feed lists has the
			// feed's status, so an adoption learned while it was gone no longer
			// applies.
			$post_data['ID'] = $post_id;
			// wp_update_post() and wp_insert_post() unslash what they are
			// given, which would take every backslash out of the name and
			// description.
			wp_update_post( wp_slash( $post_data ) );
			delete_post_meta( $post_id, \Petsync\Core\Pet_Visibility::ADOPTED_ON_META );
			$this->update_pet_meta( $post_id, $data );
			$this->update_pet_taxonomies( $post_id, $data );
			$this->maybe_set_featured_image( $post_id, $data );
			$this->store_api_snapshot( $post_id, $data, $api_hash );
			$this->update_attribute_terms( $post_id );
			return 'updated';
		}

		$post_id = wp_insert_post( wp_slash( $post_data ) );
		if ( is_wp_error( $post_id ) ) {
			return 'errors';
		}

		\Petsync\Core\Pet_Visibility::record( $post_id, $reason );

		$this->update_pet_meta( $post_id, $data );
		$this->update_pet_taxonomies( $post_id, $data );
		$this->maybe_set_featured_image( $post_id, $data );
		$this->store_api_snapshot( $post_id, $data, $api_hash );
		$this->update_attribute_terms( $post_id );
		return 'created';
	}

	/**
	 * The status a record gives its pet, as the provider names it, after the
	 * provider's own value map. Empty if the provider sends none.
	 *
	 * @param array $data Raw API response for a single pet.
	 */
	private function status_of( array $data ): string {
		$key = self::status_key();

		if ( '' === $key || empty( $data[ $key ] ) ) {
			return '';
		}

		return trim(
			(string) \Petsync\Core\Provider_Map::apply_values(
				\Petsync\Core\Provider_Map::values( self::PROVIDER, (string) $key ),
				$data[ $key ]
			)
		);
	}

	/**
	 * The provider's key for a pet's status, or '' if it maps none.
	 */
	private static function status_key(): string {
		$key = array_search(
			\Petsync\Core\Pet_Visibility::taxonomy(),
			\Petsync\Core\Provider_Map::taxonomies( self::PROVIDER ),
			true
		);

		return false === $key ? '' : (string) $key;
	}

	/**
	 * Compute a deterministic change-detection hash for a pet.
	 *
	 * Hashes ONLY the fields the sync consumes (get_consumed_api_keys) — what we
	 * store, display, or map onto the post/taxonomies — so churn in the ~210
	 * fields we ignore (owner PII, internal notes, euthanasia data, admin links,
	 * UI chrome) never triggers a needless re-process, while any change that
	 * actually affects the pet still does. Keys are sorted recursively so an
	 * identical payload always hashes identically.
	 *
	 * @param array $data Raw API response for a single pet.
	 * @return string SHA-256 hex hash.
	 */
	private function compute_api_hash( array $data ): string {
		$relevant   = array_intersect_key( $data, array_flip( self::get_consumed_api_keys() ) );
		$normalized = $this->ksort_recursive( $relevant );
		return hash( 'sha256', wp_json_encode( $normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Recursively sort array keys for deterministic hashing.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed Normalized value.
	 */
	private function ksort_recursive( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		// Only sort associative arrays (objects); leave indexed arrays in order.
		if ( array_is_list( $value ) ) {
			return array_map( [ $this, 'ksort_recursive' ], $value );
		}

		ksort( $value );
		return array_map( [ $this, 'ksort_recursive' ], $value );
	}

	/**
	 * The raw Petstablished API keys worth persisting in the stored snapshot.
	 *
	 * The /public/pets endpoint returns the full internal record — owner PII,
	 * euthanasia data, internal notes, GPS coordinates, admin links. We persist
	 * ONLY the keys the display layer actually reads, so none of that PII is
	 * retained at rest or reachable through hydration. Derived from config:
	 *   - every api_field api_key (read by Pet_Hydrator into entity fields),
	 *   - every attribute_map source key (read by update_attribute_terms()),
	 * plus the few keys read directly by Pet_Hydrator computed fields.
	 *
	 * @return string[] Whitelisted API keys.
	 */
	public static function get_retained_api_keys(): array {
		$config = \Petsync\Core\Config::get_path( 'entities', 'entities.vcps_pet', [] );

		// This provider's spellings, from its map. The sync only ever talks to
		// its own provider, so the slug is a constant here.
		$keys = array_values( \Petsync\Core\Provider_Map::field_keys( self::PROVIDER ) );
		// Keys read straight from the snapshot by Pet_Hydrator compute_* methods.
		// Every one is derived from the provider map rather than listed, so a
		// provider that spells them differently needs no PHP change:
		//   identity          → compute_bonded_pair_names() (own provider id)
		//   post.title        → compute_gallery() (image alt text)
		//   shapes.images     → compute_image() / compute_gallery()
		//   shapes.intake_date→ compute_is_new()
		// (group_id, grouped_pet_ids, siblings_names are already mapped fields.)
		$map    = \Petsync\Core\Provider_Map::class;
		$shapes = $map::shapes( self::PROVIDER );

		$computed_sources = array_filter(
			array_merge(
				array( $map::identity_key( self::PROVIDER ), $map::post_keys( self::PROVIDER )['title'] ?? '' ),
				// Only the ROOT of each path: the snapshot keeps whole values,
				// so retaining 'images' keeps the nesting beneath it.
				array( (string) ( $shapes['images']['list'][0] ?? '' ) ),
				array_map(
					static fn( $path ): string => (string) ( ( (array) $path )[0] ?? '' ),
					(array) ( $shapes['intake_date']['paths'] ?? array() )
				)
			),
			static fn( string $key ): bool => '' !== $key
		);

		return array_values( array_unique( array_merge( $keys, $computed_sources ) ) );
	}

	/**
	 * Reduce a raw API response to the PII-free subset worth storing.
	 *
	 * @param array $data Raw API response for a single pet.
	 * @return array Whitelisted subset.
	 */
	public static function normalize_api_response( array $data ): array {
		return array_intersect_key( $data, array_flip( self::get_retained_api_keys() ) );
	}

	/**
	 * Every raw API key the sync actually consumes — for storage/display OR to
	 * build the post object and taxonomy terms.
	 *
	 * This is the change-detection set: the hash is computed over exactly these
	 * keys, so churn in fields we never use (owner PII, internal notes, admin
	 * links, euthanasia data, …) cannot trigger a needless re-process, while any
	 * change to a field that affects the post still does. Superset of the stored
	 * whitelist; the extras drive post_content / post_status / taxonomy terms but
	 * aren't persisted. Guarded by the config validator against drift.
	 *
	 * @return string[] Consumed API keys.
	 */
	public static function get_consumed_api_keys(): array {
		return array_values(
			array_unique(
				array_merge(
					self::get_retained_api_keys(),                    // stored + displayed
					array_keys( self::get_taxonomy_source_map() ),    // taxonomy term sources
					array_values( \Petsync\Core\Provider_Map::post_keys( self::PROVIDER ) ), // → post_title / post_content / post_status
					array_keys( \Petsync\Core\Provider_Map::appends( self::PROVIDER ) )      // → appended taxonomy terms
				)
			)
		);
	}

	/**
	 * Store the normalized API snapshot and its change-detection hash.
	 *
	 * Only the display-relevant subset is persisted (see normalize_api_response);
	 * the third-party PII in the raw response is never stored. The hash is still
	 * computed over the full response upstream, so any upstream change — even to
	 * a field we don't store — still triggers a re-sync.
	 *
	 * @param int    $post_id Post ID.
	 * @param array  $data    Raw API response for this pet.
	 * @param string $hash    Pre-computed SHA-256 hash (of the full response).
	 */
	private function store_api_snapshot( int $post_id, array $data, string $hash ): void {
		$snapshot = self::normalize_api_response( $data );
		// update_post_meta() unslashes what it is given, which would take the
		// backslash out of every escaped quote and newline in the JSON.
		update_post_meta( $post_id, '_pet_api_response', wp_slash( wp_json_encode( $snapshot, self::SNAPSHOT_JSON_FLAGS ) ) );
		update_post_meta( $post_id, '_pet_api_hash', $hash );
	}

	/**
	 * Whether a pet's stored snapshot is what store_api_snapshot() would store
	 * for this record now.
	 *
	 * Before 3.3.0 the snapshot lost its backslashes on the way into the
	 * database: a quote left JSON that does not decode, and a line break came
	 * back as the letter n, which still decodes. Comparing with the record is
	 * the only test that catches both, since the stored bytes cannot say
	 * which n was a line break. It also catches a snapshot from before 1.0.0
	 * that migration 14 has not yet trimmed.
	 *
	 * Both sides are compared as the hash compares them, keys sorted at every
	 * level and encoded the same way, so a record sent with its fields in
	 * another order still matches, and so does a value the encoding does not
	 * carry over exactly. Either difference would otherwise rewrite the pet
	 * on every sync.
	 *
	 * @since 3.3.0
	 *
	 * @param int                  $post_id Pet.
	 * @param array<string, mixed> $data    The provider's record.
	 */
	private function snapshot_is_current( int $post_id, array $data ): bool {
		$stored = json_decode( (string) get_post_meta( $post_id, '_pet_api_response', true ), true );
		if ( ! is_array( $stored ) ) {
			return false;
		}

		$canonical = fn( array $snapshot ) => wp_json_encode( $this->ksort_recursive( $snapshot ), self::SNAPSHOT_JSON_FLAGS );

		return $canonical( $stored ) === $canonical( self::normalize_api_response( $data ) );
	}

	/**
	 * Whether a pet's title and content still have every backslash the sync
	 * would give them now.
	 *
	 * Before 3.3.0 the sync handed the name and description to
	 * wp_insert_post() unslashed, which unslashes them again, so each lost its
	 * backslashes. The name is in the snapshot too, so snapshot_is_current()
	 * catches a name damaged along with its record; the description is not.
	 *
	 * Only backslashes are counted, not the whole text. Filters may rewrite
	 * text as it is saved (kses, emoji encoded for a utf8 table, other
	 * plugins), and a pet whose saved text never matched would be rewritten on
	 * every sync. Core's filters keep every backslash, and the damage did
	 * nothing but remove them.
	 *
	 * @since 3.3.0
	 *
	 * @param int                   $post_id   Pet.
	 * @param array<string, string> $post_data The title and content this sync would save.
	 */
	private static function post_text_is_whole( int $post_id, array $post_data ): bool {
		foreach ( array( 'post_title', 'post_content' ) as $field ) {
			$saved = (string) get_post_field( $field, $post_id, 'raw' );
			if ( substr_count( $saved, '\\' ) < substr_count( (string) $post_data[ $field ], '\\' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Cut every snapshot already stored down to normalize_api_response().
	 *
	 * Migration 14. Snapshots written before 1.0.0, the release from which the
	 * sync stores only get_retained_api_keys(), hold Petstablished's whole
	 * record: internal notes, euthanasia data, and once a pet is adopted, the
	 * adopter's name, email address and phone number. The sync trims a snapshot only when it
	 * rewrites the pet, which a pet no longer in the feed does not get, and the
	 * 1.0.0 upgrade guide's script that purged them was removed in 3.0.0.
	 *
	 * What a pet displays does not change, because the retained keys are every
	 * key the plugin reads. `_pet_api_hash` is left as it is, so the next sync
	 * still knows an unchanged pet and does not rewrite it.
	 *
	 * Only this provider's snapshots are trimmed, since the retained keys are
	 * its spellings. That includes a pet with no provider recorded: only this
	 * sync ever wrote a snapshot, and builds before 1.1.0 recorded none. A
	 * hand-entered pet has no snapshot, so nothing here reaches it.
	 *
	 * Idempotent. A snapshot already trimmed is not written again, and one that
	 * does not decode to a record is left as it is: the hydrator reads nothing
	 * from it, and the next rewrite replaces it.
	 *
	 * @since 3.3.0
	 *
	 * @return bool False if a snapshot could not be saved, so the migration
	 *              rail runs this again.
	 */
	public static function trim_stored_snapshots(): bool {
		// Trashed pets keep their snapshot too, so they are included.
		$post_ids = get_posts(
			array(
				'post_type'     => 'vcps_pet',
				'post_status'   => array( 'any', 'trash', 'auto-draft' ),
				'numberposts'   => -1,
				'fields'        => 'ids',
				'orderby'       => 'ID',
				'order'         => 'ASC',
				'no_found_rows' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a one-time migration, not a request-path query.
				'meta_key'      => '_pet_api_response',
			)
		);

		$saved = true;

		foreach ( $post_ids as $post_id ) {
			$post_id  = (int) $post_id;
			$provider = (string) get_post_meta( $post_id, '_pet_provider', true );
			if ( '' !== $provider && self::PROVIDER !== $provider ) {
				continue;
			}

			$stored = json_decode( (string) get_post_meta( $post_id, '_pet_api_response', true ), true );
			if ( ! is_array( $stored ) || array() === $stored || array_is_list( $stored ) ) {
				continue;
			}

			$trimmed = self::normalize_api_response( $stored );
			if ( count( $trimmed ) === count( $stored ) ) {
				continue;
			}

			$json = wp_json_encode( $trimmed, self::SNAPSHOT_JSON_FLAGS );
			if ( false === $json ) {
				continue;
			}

			// update_post_meta() unslashes what it is given, which would take
			// the backslash out of every escaped quote and newline in the JSON.
			if ( ! update_post_meta( $post_id, '_pet_api_response', wp_slash( $json ) ) ) {
				$saved = false;
			}
		}

		return $saved;
	}

	/**
	 * Write only the essential meta fields.
	 *
	 * Display-only data is read from _pet_api_response at hydration time.
	 * Only the identity pair is stored as individual meta — the provider slug
	 * and that provider's record ID — because together they are the lookup key
	 * the sync uses to match API records to local posts (see the meta_query in
	 * process_single_pet) and to scope stale-pet pruning.
	 */
	private function update_pet_meta( int $post_id, array $data ): void {
		$ps_id = $data[ \Petsync\Core\Provider_Map::identity_key( self::PROVIDER ) ] ?? null;
		if ( $ps_id ) {
			update_post_meta( $post_id, '_pet_ps_id', sanitize_text_field( (string) $ps_id ) );
			update_post_meta( $post_id, '_pet_provider', self::PROVIDER );
		}

		$this->mark_seen( $post_id );
	}

	/**
	 * Record that the provider listed this pet in this sync.
	 *
	 * Written whether or not the wider fetch completed: this records that the
	 * provider still knows about THIS pet, which is a different fact from
	 * whether the whole feed came back. Staleness is measured from it.
	 *
	 * @param int $post_id Post ID.
	 */
	private function mark_seen( int $post_id ): void {
		update_post_meta( $post_id, '_pet_last_seen', (string) time() );
	}

	/**
	 * Sync all taxonomy terms from the API response.
	 *
	 * Handles:
	 * 1. Standard faceted taxonomies (animal, breed, age, etc.) for filtering.
	 * 2. Secondary breed / secondary color as additional terms.
	 *
	 * Not the attribute terms: they come from the stored snapshot, so
	 * update_attribute_terms() runs after it is written.
	 */
	/**
	 * Single-value taxonomy mappings: raw API key → taxonomy.
	 *
	 * Lives in entities.json alongside attribute_terms, its direct sibling, so a
	 * future provider remaps which of its fields feed the standard taxonomies
	 * in its own provider map, without touching PHP. Also consumed by
	 * get_consumed_api_keys() so the
	 * change-detection hash covers every key listed here.
	 *
	 * @return array<string, string> API key => taxonomy slug.
	 */
	private static function get_taxonomy_source_map(): array {
		return \Petsync\Core\Provider_Map::taxonomies( self::PROVIDER );
	}

	private function update_pet_taxonomies( int $post_id, array $data ): void {
		foreach ( self::terms_of( $data ) as [ $taxonomy, $name, $append ] ) {
			\Petsync\Core\Term_Names::set( $post_id, $name, $taxonomy, $append );
		}
	}

	/**
	 * The terms a record gives its pet, in the order they are set.
	 *
	 * @param array $data Raw API response for a single pet.
	 * @return array<int, array{0: string, 1: string, 2: bool}> Taxonomy, term name, and whether it is added to the pet's terms rather than replacing them.
	 */
	private static function terms_of( array $data ): array {
		$terms = array();

		foreach ( self::get_taxonomy_source_map() as $api_key => $taxonomy ) {
			$value = $data[ $api_key ] ?? '';

			// A provider's own vocabulary becomes a term name verbatim, so a
			// platform sending 'f' would create a vcps_pet_sex term called "f". Its
			// map translates first.
			$value = \Petsync\Core\Provider_Map::apply_values(
				\Petsync\Core\Provider_Map::values( self::PROVIDER, $api_key ),
				$value
			);

			if ( $value ) {
				$terms[] = array( $taxonomy, sanitize_text_field( (string) $value ), false );
			}
		}

		// Values appended alongside the primary source — Petstablished sends a
		// secondary breed and colour. A provider with only one of each declares
		// no appends and this loop does nothing.
		foreach ( \Petsync\Core\Provider_Map::appends( self::PROVIDER ) as $api_key => $taxonomy ) {
			if ( ! empty( $data[ $api_key ] ) ) {
				$value   = \Petsync\Core\Provider_Map::apply_values(
					\Petsync\Core\Provider_Map::values( self::PROVIDER, $api_key ),
					$data[ $api_key ]
				);
				$terms[] = array( $taxonomy, sanitize_text_field( (string) $value ), true );
			}
		}

		return $terms;
	}

	/**
	 * Compatibility attributes → vcps_pet_attribute terms.
	 *
	 * Derived from the hydrated entity rather than from $data, so the term and
	 * the canonical field cannot disagree; see
	 * CPT_Registry::sync_attribute_terms(). A synced pet hydrates from its
	 * snapshot, so this must run after store_api_snapshot(). It used to run
	 * before, from update_pet_taxonomies(): a new pet got no terms, and since
	 * later syncs skip an unchanged pet, kept none, while a changed pet got
	 * terms from its previous snapshot.
	 *
	 * @param int $post_id Post ID.
	 */
	private function update_attribute_terms( int $post_id ): void {
		\Petsync\Core\CPT_Registry::sync_attribute_terms( $post_id );
	}


	/**
	 * Set or update the featured image from the API's primary photo.
	 *
	 * On first sync: downloads and attaches the image.
	 * On subsequent syncs: compares the incoming API image URL against
	 * the stored URL. If the shelter updated the photo in Petstablished,
	 * the old attachment is deleted and replaced.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Raw API response for this pet.
	 */
	/**
	 * Whether the provider sends a photo this pet has no working copy of.
	 *
	 * @param int                  $post_id Pet.
	 * @param array<string, mixed> $data    The provider's record.
	 */
	private static function photo_wanted( int $post_id, array $data ): bool {
		if ( '' === \Petsync\Core\Provider_Map::first_image_url( $data, self::PROVIDER ) ) {
			return false;
		}

		$thumbnail = (int) get_post_thumbnail_id( $post_id );

		return ! $thumbnail || self::attachment_file_missing( $thumbnail );
	}

	/**
	 * Whether an attachment's file is missing from this site.
	 *
	 * A database restored without wp-content/uploads/ brings back every
	 * attachment record and none of the files, so a record is not proof of a
	 * photo. Missing means WordPress would serve the photo from this site's
	 * uploads folder and the file is not there: what a visitor sees as a broken
	 * image. A media-offload plugin deletes local copies on purpose and points
	 * the attachment's address at its own storage, so those count as present,
	 * or every sync would download them all again.
	 *
	 * Also used by the spreadsheet import, so a re-import does not reuse a
	 * download whose file has gone.
	 *
	 * @param int $attachment_id Attachment.
	 */
	public static function attachment_file_missing( int $attachment_id ): bool {
		if ( $attachment_id <= 0 || ! get_post( $attachment_id ) ) {
			return true;
		}

		$file = get_attached_file( $attachment_id );
		if ( $file && file_exists( $file ) ) {
			return false;
		}

		$url     = set_url_scheme( (string) wp_get_attachment_url( $attachment_id ), 'http' );
		$uploads = set_url_scheme( trailingslashit( (string) ( wp_get_upload_dir()['baseurl'] ?? '' ) ), 'http' );

		return '' !== $url && str_starts_with( $url, $uploads );
	}

	private function maybe_set_featured_image( int $post_id, array $data ): void {
		// Via the provider's declared images shape, not a second copy of its
		// nesting — the hydrator already reads the same declaration.
		$new_image_url = \Petsync\Core\Provider_Map::first_image_url( $data, self::PROVIDER );

		if ( ! $new_image_url ) {
			return;
		}

		// Check if the image has changed by comparing against the stored source URL.
		$stored_source_url = get_post_meta( $post_id, '_pet_source_image_url', true );
		$has_thumbnail     = has_post_thumbnail( $post_id );

		if ( $has_thumbnail
			&& $stored_source_url === $new_image_url
			&& ! self::attachment_file_missing( (int) get_post_thumbnail_id( $post_id ) )
		) {
			// Same photo, and its file is there — nothing to do.
			return;
		}

		// Image is new or changed — download it.
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// The pet's name becomes the attachment's alt text, so it comes from the
		// provider map like every other provider key. A provider spelling it
		// 'pet_name' would otherwise sideload every photo with an empty alt.
		$name_key      = \Petsync\Core\Provider_Map::post_keys( self::PROVIDER )['title'] ?? '';
		$attachment_id = self::sideload_within_budget( $new_image_url, $post_id, (string) ( $data[ $name_key ] ?? '' ) );

		if ( is_wp_error( $attachment_id ) ) {
			return;
		}

		// If replacing an existing image, clean up the old attachment.
		if ( $has_thumbnail ) {
			$old_attachment_id = get_post_thumbnail_id( $post_id );
			if ( $old_attachment_id ) {
				wp_delete_attachment( (int) $old_attachment_id, true );
			}
		}

		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $post_id, '_pet_source_image_url', $new_image_url );
	}

	/**
	 * The species the sync asks for, as the provider names them. Empty means
	 * every species.
	 *
	 * @return string[]
	 */
	public static function synced_species(): array {
		return array_values( array_filter( array_map( 'strval', (array) ( Petsync_Admin::get_settings()['sync_species'] ?? array() ) ), 'strlen' ) );
	}

	/**
	 * Whether a pet's species is one the sync asks for.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function is_synced_species( int $post_id ): bool {
		$species = array_map( 'strtolower', self::synced_species() );
		if ( ! $species ) {
			return true;
		}

		$animals = wp_get_object_terms( $post_id, \Petsync\Core\Pet_Visibility::animal_taxonomy(), array( 'fields' => 'names' ) );

		return is_array( $animals ) && (bool) array_intersect( array_map( 'strtolower', $animals ), $species );
	}

	private function remove_stale_pets( array $api_pets ): int {
		$api_ids = array_column( $api_pets, 'id' );
		$removed = 0;

		// Scope to this provider's pets. A sync only knows which of its OWN
		// records disappeared upstream; pets imported from another platform are
		// legitimately absent from this response and must not be drafted.
		$local_pets = get_posts(
			array(
				'post_type'   => 'vcps_pet',
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- provider scoping is required for correctness here.
				'meta_query'  => array(
					array(
						'key'   => '_pet_provider',
						'value' => self::PROVIDER,
					),
				),
			)
		);

		foreach ( $local_pets as $post_id ) {
			$ps_id = get_post_meta( $post_id, '_pet_ps_id', true );
			if ( $ps_id && ! in_array( (int) $ps_id, $api_ids, true ) ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
				// A species the sync no longer asks for leaves the feed too, and
				// staff should be told that rather than that Petstablished
				// stopped listing it.
				\Petsync\Core\Pet_Visibility::record(
					$post_id,
					self::is_synced_species( $post_id ) ? \Petsync\Core\Pet_Visibility::LEFT_FEED : \Petsync\Core\Pet_Visibility::SPECIES_NOT_SYNCED
				);
				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * Provider pets that have not appeared in a sync for a while.
	 *
	 * The gap this closes: remove_stale_pets() only prunes when a fetch came
	 * back COMPLETE, which is right — pruning on a partial feed would draft
	 * live pets sitting on an unfetched page. But it means a provider that goes
	 * away entirely, or an account that lapses, leaves every pet published
	 * against a frozen snapshot with nothing raising a hand. The site-wide
	 * petsync_last_sync option does not help: cron keeps running and keeps
	 * failing, so "last sync" stays recent while the data rots.
	 *
	 * Pets with no _pet_last_seen at all are ignored rather than counted stale.
	 * They predate this field (a 1.x upgrade backfilled it), and treating an
	 * absent timestamp as infinitely old would flag an entire catalogue at
	 * once.
	 *
	 * @param int $days Age in days beyond which a pet counts as stale.
	 * @return int[] Post IDs.
	 */
	public static function get_stale_pets( int $days ): array {
		if ( $days < 1 ) {
			return array();
		}

		$cutoff = time() - ( $days * DAY_IN_SECONDS );

		return get_posts(
			array(
				'post_type'        => 'vcps_pet',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only staleness check, not a request-path query.
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'     => '_pet_provider',
						'value'   => self::PROVIDER,
						'compare' => '=',
					),
					array(
						'key'     => '_pet_last_seen',
						'value'   => (string) $cutoff,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
	}

	/**
	 * Draft pets the provider has stopped listing.
	 *
	 * Opt-in and off by default. It partially reverses the incomplete-fetch
	 * protection above — deliberately, but only when an admin has said so,
	 * because the failure mode of getting it wrong is a live animal
	 * disappearing from the site.
	 *
	 * @param int $days Threshold in days.
	 * @return int Number drafted.
	 */
	public static function draft_stale_pets( int $days ): int {
		$drafted = 0;

		foreach ( self::get_stale_pets( $days ) as $post_id ) {
			$result = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				),
				true
			);

			if ( ! is_wp_error( $result ) ) {
				\Petsync\Core\Pet_Visibility::record( $post_id, \Petsync\Core\Pet_Visibility::NOT_SEEN );
				++$drafted;
			}
		}

		return $drafted;
	}

	// === Adoptions ===

	/**
	 * Most pages of adopted pets one sync reads.
	 *
	 * Petstablished lists every pet a shelter has ever placed, 100 to a page:
	 * 3,739 for one shelter in December 2026. A sync reads a handful of them,
	 * and this caps the rest. A sync that stops here has still settled every
	 * pet on the pages it read, so the next sync picks up where it left off.
	 */
	private const ADOPTION_PAGES = 20;

	/**
	 * How long after a pet leaves the feed the sync keeps asking whether it
	 * was adopted, in days.
	 *
	 * A pet leaves the feed as soon as its status stops being Available,
	 * which for an adoption is usually Adoption Pending, days or weeks before
	 * Petstablished records it Adopted. Past this, a pet that was never
	 * reported adopted went somewhere else, and asking again on every sync
	 * would only cost requests.
	 */
	private const ADOPTION_CHECK_DAYS = 60;

	/**
	 * When the sync last looked for a pet among the adopted and did not find
	 * it, as a Unix time. A pet that has one and left the feed longer ago than
	 * ADOPTION_CHECK_DAYS is not looked for again.
	 *
	 * @since 3.3.0
	 */
	public const ADOPTION_CHECKED_META = '_pet_adoption_checked';

	/**
	 * Mark adopted the drafts that Petstablished reports adopted.
	 *
	 * The feed sends only Available pets, so a pet that is adopted simply
	 * drops out of it, exactly as one that is returned, transferred, put on
	 * hold or euthanized does. Leaving the feed therefore says nothing about
	 * why, and is never taken to mean adopted: that would celebrate animals
	 * that died. Instead the sync asks Petstablished for its pets with the
	 * adopted status, and a draft gets that status only if its own record is
	 * on that list with that status. Every other pet that left keeps the
	 * neutral page, and nothing here records why it left.
	 *
	 * Those records hold the adopters' names, email addresses and phone
	 * numbers. Each is cut down to the pet's ID, status and adoption date
	 * inside fetch_page(), and only the status and date are stored. Nothing
	 * from them reaches a log: errors name a page number and an HTTP status.
	 *
	 * The list is sorted by record ID, so a pet can only be on the page whose
	 * IDs span its own, and search_adopted() reads just those pages rather
	 * than all of them. Only pets the site showed, whose address can show a
	 * found-a-home page, are looked for, and only for a while after they left
	 * (ADOPTION_CHECK_DAYS). With none to look for, nothing is requested.
	 *
	 * A shelter that shares no adoptions (petsync_adopted_statuses returning
	 * an empty list) has no use for the answer, so the records are not fetched.
	 *
	 * @param string                           $public_key Petstablished public API key.
	 * @param array<int, array<string, mixed>> $feed       Every pet this sync fetched. Must be complete.
	 * @return array{adopted: int, errors: string[]}
	 */
	private function record_adoptions( string $public_key, array $feed ): array {
		$none = array(
			'adopted' => 0,
			'errors'  => array(),
		);

		$spec   = \Petsync\Core\Provider_Map::adoptions( self::PROVIDER );
		$status = self::status_key();
		if ( ! $spec || '' === $status || '' === $public_key || ! \Petsync\Core\Pet_Visibility::adopted_statuses() ) {
			return $none;
		}

		$identity = \Petsync\Core\Provider_Map::identity_key( self::PROVIDER );
		$wanted   = self::adoption_candidates( $spec['status'], array_column( $feed, $identity ) );
		if ( ! $wanted ) {
			return $none;
		}

		$adopted = 0;
		$errors  = $this->search_adopted(
			$public_key,
			$spec['status'],
			array_values( array_filter( array_unique( array( $identity, $status, $spec['date'] ) ), 'strlen' ) ),
			array_keys( $wanted ),
			function ( array $found, array $absent ) use ( $wanted, $spec, &$adopted ): void {
				foreach ( $found as $record_id => $record ) {
					foreach ( $wanted[ $record_id ] as $post_id ) {
						$this->mark_adopted( $post_id, $this->status_of( $record ), self::adoption_date( '' === $spec['date'] ? null : ( $record[ $spec['date'] ] ?? null ) ) );
						++$adopted;
					}
				}

				foreach ( $absent as $record_id ) {
					foreach ( $wanted[ $record_id ] as $post_id ) {
						update_post_meta( $post_id, self::ADOPTION_CHECKED_META, (string) time() );
					}
				}
			}
		);

		return array(
			'adopted' => $adopted,
			'errors'  => $errors,
		);
	}

	/**
	 * The synced drafts worth looking for among the adopted.
	 *
	 * A draft the site showed at some point, as the found-a-home page and
	 * check-adoptions require, that the feed no longer lists and that is not
	 * adopted already. Each is looked for once, and then on every sync for
	 * ADOPTION_CHECK_DAYS after it was last in the feed. When species are
	 * chosen, only those, as the adopted list is asked for those alone.
	 *
	 * @param string $adopted_status The adopted status, as the provider spells it.
	 * @param array  $listed         Record IDs the feed lists now.
	 * @return array<int, int[]> Record ID => pet post IDs, ascending by record ID.
	 */
	private static function adoption_candidates( string $adopted_status, array $listed ): array {
		$adopted = array_values(
			array_unique(
				array_merge(
					\Petsync\Core\Pet_Visibility::adopted_statuses(),
					array( \Petsync\Core\Pet_Visibility::slug_for( $adopted_status ) )
				)
			)
		);

		$drafts = get_posts(
			array(
				'post_type'     => 'vcps_pet',
				'post_status'   => 'draft',
				'numberposts'   => -1,
				'fields'        => 'ids',
				'no_found_rows' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once per sync, over this provider's drafts.
				'meta_query'    => array(
					'relation' => 'AND',
					array(
						'key'   => '_pet_provider',
						'value' => self::PROVIDER,
					),
					array(
						'key'     => \Petsync\Core\Pet_Visibility::LISTED_META,
						'compare' => 'EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => self::ADOPTION_CHECKED_META,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_pet_last_seen',
							'value'   => (string) ( time() - self::ADOPTION_CHECK_DAYS * DAY_IN_SECONDS ),
							'compare' => '>=',
							'type'    => 'NUMERIC',
						),
					),
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- once per sync, over this provider's drafts.
				'tax_query'     => array(
					array(
						'taxonomy' => \Petsync\Core\Pet_Visibility::taxonomy(),
						'field'    => 'slug',
						'terms'    => $adopted,
						'operator' => 'NOT IN',
					),
				),
			)
		);

		$listed = array_flip( array_map( 'intval', $listed ) );
		$out    = array();

		foreach ( $drafts as $post_id ) {
			$record_id = intval( get_post_meta( (int) $post_id, '_pet_ps_id', true ) );
			if ( $record_id <= 0 || isset( $listed[ $record_id ] ) || ! self::is_synced_species( (int) $post_id ) ) {
				continue;
			}

			$out[ $record_id ][] = (int) $post_id;
		}

		ksort( $out );

		return $out;
	}

	/**
	 * Find the wanted records among the pets Petstablished reports adopted,
	 * reading as few of its pages as it can.
	 *
	 * The adopted list comes sorted by record ID, ascending, 100 to a page,
	 * so each page covers one run of IDs and a pet can be on only one page.
	 * Page 1 says how many pages there are. The last page holds the newest
	 * records, where pets that just left the feed would be, so it is read
	 * next. From then on the next page read is the one a wanted ID should be
	 * on, estimated from the IDs of the pages either side of it. Each page
	 * settles every wanted ID within its range: found, or not on the list. An
	 * ID between two pages already read is not on it either. No page is read
	 * twice.
	 *
	 * Only a record with the adopted status counts, whatever was asked for: a
	 * Petstablished that ignored the filter would otherwise mark Available
	 * pets adopted. A list out of ID order stops the search before anything
	 * is concluded from what was missing.
	 *
	 * Petstablished can change the list during the search. That can make a
	 * pet look absent when it is not, never present when it is not, and a pet
	 * still within ADOPTION_CHECK_DAYS is asked about again next time.
	 *
	 * @param string   $public_key Petstablished public API key.
	 * @param string   $status     The adopted status, as the provider spells it.
	 * @param string[] $keep       Record keys to keep: identity, status, date.
	 * @param int[]    $wanted     Record IDs, ascending.
	 * @param callable $settle     Called after each page with the wanted records it
	 *                             found adopted (record ID => record) and the wanted
	 *                             IDs it showed are not on the list.
	 * @return string[] Errors, for the sync log.
	 */
	private function search_adopted( string $public_key, string $status, array $keep, array $wanted, callable $settle ): array {
		$identity = \Petsync\Core\Provider_Map::identity_key( self::PROVIDER );
		$ranges   = array(); // Page => [ first ID, last ID ].
		$total    = 0;       // Pages, once page 1 says.
		$read     = 0;
		$segments = array( array( 1, 1, $wanted ) ); // [ first page, last page, wanted IDs that can only be there ].

		while ( $segments ) {
			[ $lo, $hi, $ids ] = array_pop( $segments );

			if ( $lo > $hi ) {
				// Past the last page, or between two pages already read.
				$settle( array(), $ids );
				continue;
			}

			if ( $read >= self::ADOPTION_PAGES ) {
				return array( sprintf( 'Adoptions: stopped after reading %d pages; the next sync goes on.', self::ADOPTION_PAGES ) );
			}

			$page     = 0 === $total ? 1 : self::adoption_probe( $lo, $hi, $ids, $ranges );
			$response = $this->fetch_page( $public_key, $page, array( 'status' => $status ), $keep );
			++$read;

			if ( is_wp_error( $response ) ) {
				return array( 'Adoptions: ' . $response->get_error_message() );
			}

			if ( 0 === $total ) {
				$total = max( 1, (int) $response['total_pages'] );
				$hi    = $total;
			}

			$on_page = array();
			foreach ( $response['collection'] as $record ) {
				$id = intval( $record[ $identity ] ?? 0 );
				if ( $id <= 0 ) {
					continue;
				}
				if ( $on_page && $id <= array_key_last( $on_page ) ) {
					return array( sprintf( 'Adoptions: page %d is not in ID order, so the search stopped.', $page ) );
				}
				$on_page[ $id ] = $record;
			}

			if ( ! $on_page ) {
				if ( 1 === $page ) {
					// No adopted pets at all.
					$settle( array(), $ids );
					continue;
				}
				return array( sprintf( 'Adoptions: page %d was empty, so the list changed during the search.', $page ) );
			}

			$first = (int) array_key_first( $on_page );
			$last  = (int) array_key_last( $on_page );
			if ( ( isset( $ranges[ $page - 1 ] ) && $ranges[ $page - 1 ][1] >= $first )
				|| ( isset( $ranges[ $page + 1 ] ) && $ranges[ $page + 1 ][0] <= $last )
			) {
				return array( sprintf( 'Adoptions: page %d is not in ID order with the pages beside it, so the search stopped.', $page ) );
			}
			$ranges[ $page ] = array( $first, $last );

			$below  = array();
			$above  = array();
			$found  = array();
			$absent = array();
			foreach ( $ids as $id ) {
				if ( $id < $first ) {
					$below[] = $id;
				} elseif ( $id > $last ) {
					$above[] = $id;
				} elseif ( isset( $on_page[ $id ] ) && 0 === strcasecmp( $this->status_of( $on_page[ $id ] ), $status ) ) {
					$found[ $id ] = $on_page[ $id ];
				} else {
					$absent[] = $id;
				}
			}

			$settle( $found, $absent );

			if ( $below ) {
				$segments[] = array( $lo, $page - 1, $below );
			}
			if ( $above ) {
				$segments[] = array( $page + 1, $hi, $above );
			}
		}

		return array();
	}

	/**
	 * The page to read next for a run of wanted IDs that can only be on pages
	 * $lo to $hi.
	 *
	 * With no page read after them, the last page. Otherwise the page the
	 * middle ID would be on if IDs were spread evenly between the pages read
	 * either side.
	 *
	 * @param int                     $lo     First page.
	 * @param int                     $hi     Last page.
	 * @param int[]                   $ids    Wanted IDs, ascending.
	 * @param array<int, array{int, int}> $ranges First and last ID of each page read.
	 */
	private static function adoption_probe( int $lo, int $hi, array $ids, array $ranges ): int {
		$before = $ranges[ $lo - 1 ][1] ?? null;
		$after  = $ranges[ $hi + 1 ][0] ?? null;

		if ( null === $before || null === $after || $after <= $before ) {
			return $hi;
		}

		$target = $ids[ intdiv( count( $ids ), 2 ) ];
		$page   = $lo + (int) floor( ( $target - $before ) / ( $after - $before ) * ( $hi - $lo + 1 ) );

		return max( $lo, min( $hi, $page ) );
	}

	/**
	 * Give a draft the adopted status Petstablished reported, as the feed
	 * would have: the status term, and the reason staff see for the draft.
	 *
	 * The pet stays a draft. The date goes with it, for staff, when
	 * Petstablished sent one. Its stored hash goes, so that if the feed lists
	 * the pet again, the next sync rewrites it, status included, instead of
	 * skipping it as unchanged.
	 *
	 * @param int    $post_id Pet.
	 * @param string $status  The adopted status, after the provider's value map.
	 * @param string $date    Adoption date as Y-m-d, or ''.
	 */
	private function mark_adopted( int $post_id, string $status, string $date ): void {
		\Petsync\Core\Term_Names::set( $post_id, sanitize_text_field( $status ), \Petsync\Core\Pet_Visibility::taxonomy() );

		if ( ! \Petsync\Core\Pet_Visibility::is_shown( $status ) ) {
			\Petsync\Core\Pet_Visibility::record( $post_id, \Petsync\Core\Pet_Visibility::STATUS_NOT_SHOWN );
		}

		if ( '' !== $date ) {
			update_post_meta( $post_id, \Petsync\Core\Pet_Visibility::ADOPTED_ON_META, $date );
		} else {
			delete_post_meta( $post_id, \Petsync\Core\Pet_Visibility::ADOPTED_ON_META );
		}

		delete_post_meta( $post_id, '_pet_api_hash' );
	}

	/**
	 * A provider's adoption date as Y-m-d, or '' when it has none or one in a
	 * form not recognised.
	 *
	 * Petstablished writes it out in English, "February 16, 2023", as a
	 * request on December 18, 2026 showed; the date was first assumed to be
	 * ISO, which would have stored none at all. A date that starts with
	 * Y-m-d is read too.
	 *
	 * Read from the text, not converted to a time: the date is the shelter's,
	 * and "2026-12-03T20:00:00-05:00" read through UTC would become the 4th.
	 *
	 * @param mixed $value The provider's value.
	 */
	private static function adoption_date( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
		}

		// "February 16, 2023", or "April 04, 2022" with a leading zero.
		if ( ! preg_match( '/^([A-Za-z]+) (\d{1,2}), (\d{4})$/', $value, $m ) ) {
			return '';
		}

		$months = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );
		$index  = array_search( strtolower( $m[1] ), $months, true );

		if ( false === $index || ! checkdate( $index + 1, (int) $m[2], (int) $m[3] ) ) {
			return '';
		}

		return sprintf( '%04d-%02d-%02d', (int) $m[3], $index + 1, (int) $m[2] );
	}

	/**
	 * The image sizes this plugin actually renders.
	 *
	 * Measured on a real install, 39% of the pet-image footprint was size
	 * variants nothing ever requested — WooCommerce alone generating 32MB of
	 * product-shaped derivatives of dog photos, plus Sensei course thumbnails,
	 * plus core's 1536 and 2048 sizes. 257 attachments had become 1768 files.
	 *
	 * A plugin that knows which sizes it renders should not leave the answer to
	 * whatever else happens to be installed.
	 *
	 * @var string[]
	 */
	private const RENDERED_SIZES = array( 'thumbnail', 'medium_large', 'large' );

	/**
	 * Longest edge kept for a sideloaded photo.
	 *
	 * WordPress defaults to 2560. A provider photo is a display image, not an
	 * archival master, and the largest thing the plugin does with one is fill a
	 * lightbox. Unlike the size budget above — which only skips derivatives that
	 * can be regenerated — this DISCARDS pixels: a scaled photo cannot be scaled
	 * back up, and if the provider drops the original there is nothing to return
	 * to. Hence 1600 rather than something aggressive.
	 */
	private const MAX_EDGE = 1600;

	/**
	 * Sideload an image, generating only the sizes the plugin renders.
	 *
	 * The filters are added and removed around this one call, so every other
	 * upload on the site keeps WordPress's behaviour. Both are filterable, so a
	 * theme rendering pets at another size can ask for it rather than patching
	 * the plugin.
	 *
	 * @param string $url     Remote image URL.
	 * @param int    $post_id Pet post ID.
	 * @param string $desc    Attachment description.
	 * @return int|\WP_Error Attachment ID.
	 */
	public static function sideload_within_budget( string $url, int $post_id, string $desc ) {
		$limit_sizes = static function ( array $sizes ): array {
			/**
			 * Image sizes generated for sideloaded pet photos.
			 *
			 * @since 1.1.0
			 *
			 * @param string[] $keep Size names to generate.
			 */
			$keep = (array) apply_filters( 'petsync_rendered_image_sizes', self::RENDERED_SIZES );

			return array_intersect_key( $sizes, array_flip( $keep ) );
		};

		$limit_edge = static function (): int {
			/**
			 * Longest edge kept for a sideloaded pet photo.
			 *
			 * @since 1.1.0
			 *
			 * @param int $max_edge Pixels.
			 */
			return (int) apply_filters( 'petsync_max_image_edge', self::MAX_EDGE );
		};

		// A name another attachment still claims is not free, even when its
		// file is gone. media_handle_sideload() files the photo under the pet
		// post's date and the address's file name, so downloading a photo
		// again after a database restore without uploads/ chose exactly the
		// path the stale record names. Deleting that record then deleted the
		// new photo with it.
		$unclaimed = static fn( string $filename, string $ext, string $dir ): string => self::unclaimed_filename( $filename, $ext, $dir );

		add_filter( 'intermediate_image_sizes_advanced', $limit_sizes, 10, 1 );
		add_filter( 'big_image_size_threshold', $limit_edge, 10, 1 );
		add_filter( 'wp_unique_filename', $unclaimed, 10, 3 );

		try {
			return media_sideload_image( $url, $post_id, $desc, 'id' );
		} finally {
			// finally, not after the return: a sideload that throws must not
			// leave these filters applied to every subsequent upload on the site.
			remove_filter( 'intermediate_image_sizes_advanced', $limit_sizes, 10 );
			remove_filter( 'big_image_size_threshold', $limit_edge, 10 );
			remove_filter( 'wp_unique_filename', $unclaimed, 10 );
		}
	}

	/**
	 * $filename, or the first "name-N" after it that no file and no
	 * attachment record claims.
	 *
	 * A record claims its file's name even when the file is missing, and a
	 * photo over the size limit is stored as name-scaled.jpg, so a record
	 * naming that claims "name.jpg" too.
	 *
	 * @param string $filename File name WordPress chose, free on disk.
	 * @param string $ext      Its extension, with the dot.
	 * @param string $dir      Absolute directory.
	 */
	private static function unclaimed_filename( string $filename, string $ext, string $dir ): string {
		$base = trailingslashit( wp_normalize_path( (string) ( wp_get_upload_dir()['basedir'] ?? '' ) ) );
		$dir  = trailingslashit( wp_normalize_path( $dir ) );
		if ( ! str_starts_with( $dir, $base ) ) {
			return $filename;
		}

		$subdir    = substr( $dir, strlen( $base ) );
		$stem      = '' !== $ext && str_ends_with( $filename, $ext ) ? substr( $filename, 0, -strlen( $ext ) ) : $filename;
		$candidate = $filename;

		for ( $n = 1; $n < 100; $n++ ) {
			$candidate_stem = '' !== $ext ? substr( $candidate, 0, -strlen( $ext ) ) : $candidate;
			$claimed        = file_exists( $dir . $candidate )
				|| self::attachment_claims( $subdir . $candidate )
				|| self::attachment_claims( $subdir . $candidate_stem . '-scaled' . $ext );

			if ( ! $claimed ) {
				return $candidate;
			}

			$candidate = $stem . '-' . $n . $ext;
		}

		return $candidate;
	}

	/**
	 * Whether an attachment record names this file, relative to uploads/.
	 *
	 * @param string $relative For example "2026/11/photo.jpg".
	 */
	private static function attachment_claims( string $relative ): bool {
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only while a photo is being saved, once per candidate name.
				'meta_query'  => array(
					array(
						'key'   => '_wp_attached_file',
						'value' => $relative,
					),
				),
			)
		);

		return (bool) $ids;
	}
}
