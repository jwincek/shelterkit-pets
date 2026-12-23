<?php
/**
 * Site Health tests and Info section (#189), and the kennel card design state
 * they report: shipped, edited from today's design, behind it, or unknown,
 * with Kennel Cards' Restore and Keep.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Admin;
use Petsync_Kennel_Cards;
use Petsync_Site_Health;
use Petsync_Sync_Log;
use ReflectionMethod;
use ShelterKit_Profile;
use WPDieException;

final class SiteHealthTest extends PetTestCase {

	public function tear_down(): void {
		unset( $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function health(): Petsync_Site_Health {
		return new Petsync_Site_Health();
	}

	/**
	 * An edited card design, as the Site Editor files it: a template part
	 * under the plugin's wp_theme term.
	 */
	private function edit_design(): int {
		$part = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'kennel-card',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Our card</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_object_terms( $part, \Petsync_Templates::THEME_NAMESPACE, 'wp_theme' );

		return $part;
	}

	private function save_settings( array $settings ): void {
		update_option( Petsync_Admin::OPTION_NAME, array_merge( Petsync_Admin::get_defaults(), $settings ) );
	}

	/**
	 * @param array<string, mixed> $tests From add_tests().
	 */
	private function direct_ids( array $tests ): array {
		return array_keys( $tests['direct'] ?? array() );
	}

	// ── The design state ─────────────────────────────────────────────────────

	public function test_the_shipped_design_is_shipped(): void {
		$this->assertSame( 'shipped', Petsync_Kennel_Cards::design_state() );
		$this->assertSame( 0, Petsync_Kennel_Cards::edited_design_id() );
	}

	public function test_a_new_edit_records_the_design_it_started_from(): void {
		$part = $this->edit_design();

		$this->assertSame( $part, Petsync_Kennel_Cards::edited_design_id() );
		$this->assertSame( Petsync_Kennel_Cards::shipped_design_hash(), get_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, true ) );
		$this->assertSame( 'current', Petsync_Kennel_Cards::design_state() );
	}

	public function test_saving_again_keeps_what_the_edit_started_from(): void {
		$part = $this->edit_design();
		update_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, 'an-older-design' );

		wp_update_post(
			array(
				'ID'           => $part,
				'post_content' => '<!-- wp:paragraph --><p>Changed again</p><!-- /wp:paragraph -->',
			)
		);

		$this->assertSame( 'an-older-design', get_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, true ), 'a later save does not make an old edit current' );
		$this->assertSame( 'behind', Petsync_Kennel_Cards::design_state() );
	}

	public function test_an_edit_made_before_the_record_is_unknown(): void {
		$part = $this->edit_design();
		delete_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META );

		$this->assertSame( 'unknown', Petsync_Kennel_Cards::design_state() );
	}

	public function test_another_template_part_is_not_recorded(): void {
		$part = self::factory()->post->create(
			array(
				'post_type'   => 'wp_template_part',
				'post_name'   => 'header',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( '', get_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, true ) );
	}

	// ── Restore and Keep ─────────────────────────────────────────────────────

	private function capture_redirect(): \stdClass {
		$to = new \stdClass();
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( $to ) {
				$to->location = $location;
				return false;
			}
		);

		return $to;
	}

	private function design_notice(): string {
		ob_start();
		( new ReflectionMethod( Petsync_Kennel_Cards::class, 'render_design_notice' ) )->invoke( new Petsync_Kennel_Cards() );
		return (string) ob_get_clean();
	}

	public function test_restoring_trashes_the_edit_and_brings_back_the_shipped_design(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$part = $this->edit_design();

		$_REQUEST['_wpnonce'] = wp_create_nonce( Petsync_Kennel_Cards::RESTORE_ACTION );
		$to                   = $this->capture_redirect();
		( new Petsync_Kennel_Cards() )->restore_design();

		$this->assertSame( 'trash', get_post_status( $part ), 'trashed, not deleted for good' );
		$this->assertSame( 'shipped', Petsync_Kennel_Cards::design_state() );
		$this->assertStringContainsString( 'petsync_design=restored', $to->location );
	}

	public function test_restoring_needs_the_design_permission_and_the_nonce(): void {
		$part = $this->edit_design();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Petsync_Kennel_Cards::RESTORE_ACTION );
		try {
			( new Petsync_Kennel_Cards() )->restore_design();
			$this->fail( 'an editor restored the design' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'publish', get_post_status( $part ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		unset( $_REQUEST['_wpnonce'] );
		$this->expectException( WPDieException::class );
		( new Petsync_Kennel_Cards() )->restore_design();
	}

	public function test_keeping_marks_the_edit_current(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$part = $this->edit_design();
		delete_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META );

		$_REQUEST['_wpnonce'] = wp_create_nonce( Petsync_Kennel_Cards::KEEP_ACTION );
		$to                   = $this->capture_redirect();
		( new Petsync_Kennel_Cards() )->keep_design();

		$this->assertSame( 'current', Petsync_Kennel_Cards::design_state() );
		$this->assertSame( 'publish', get_post_status( $part ) );
		$this->assertStringContainsString( 'petsync_design=kept', $to->location );
	}

	public function test_kennel_cards_offers_restore_and_keep_to_who_can_edit_the_design(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $this->design_notice(), 'nothing to say about the shipped design' );

		$part = $this->edit_design();
		$html = $this->design_notice();
		$this->assertStringContainsString( 'Restore the shipped design', $html );
		$this->assertStringNotContainsString( 'Keep my design', $html, 'an edit of today\'s design needs no keeping' );

		update_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, 'an-older-design' );
		$html = $this->design_notice();
		$this->assertStringContainsString( 'missing those changes', $html );
		$this->assertStringContainsString( 'Keep my design', $html );
		$this->assertStringContainsString( 'window.confirm(', $html, 'restoring asks first' );
		$this->assertStringNotContainsString( 'id="_wpnonce"', $html );
		preg_match( '/name="action" value="' . Petsync_Kennel_Cards::RESTORE_ACTION . '" \/>\s*<input type="hidden" name="_wpnonce" value="([^"]+)"/', $html, $nonce );
		$this->assertSame( 1, wp_verify_nonce( $nonce[1] ?? '', Petsync_Kennel_Cards::RESTORE_ACTION ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => \Petsync\Core\Capabilities::ROLE ) ) );
		$this->assertSame( '', $this->design_notice(), 'Pet Staff print cards but cannot change them' );
	}

	// ── Which tests run ──────────────────────────────────────────────────────

	public function test_the_contact_test_is_the_profiles(): void {
		$this->make_manual_pet();
		$this->assertNotContains( ShelterKit_Profile::SITE_HEALTH_TEST, $this->direct_ids( $this->health()->add_tests( array() ) ), 'Shelter Details adds it since 1.7.0' );

		$tests = apply_filters( 'site_status_tests', array() );
		$this->assertArrayHasKey( ShelterKit_Profile::SITE_HEALTH_TEST, $tests['direct'] );
		$this->assertSame( ShelterKit_Profile::class, $tests['direct'][ ShelterKit_Profile::SITE_HEALTH_TEST ]['test'][0] ?? null, "the profile's test, not one of Pets'" );
	}

	/**
	 * Code written for 3.4.0 that reads the old ID or calls the old method
	 * gets Shelter Details' test.
	 */
	public function test_the_old_contact_test_hands_over(): void {
		$this->assertSame( ShelterKit_Profile::SITE_HEALTH_TEST, Petsync_Site_Health::PROFILE_TEST );

		ShelterKit_Profile::save( array( 'phone' => '202-555-0142' ) );
		$this->assertSame( ShelterKit_Profile::site_health_contact_details(), $this->health()->test_contact_details() );
		$this->assertSame( 'good', $this->health()->test_contact_details()['status'] );
	}

	public function test_the_sync_test_runs_only_with_a_key(): void {
		$this->assertNotContains( Petsync_Site_Health::SYNC_TEST, $this->direct_ids( $this->health()->add_tests( array() ) ) );

		$this->save_settings( array( 'public_key' => 'abc' ) );
		$this->assertContains( Petsync_Site_Health::SYNC_TEST, $this->direct_ids( $this->health()->add_tests( array() ) ) );
	}

	public function test_the_theme_test_runs_on_every_site(): void {
		$this->assertContains( Petsync_Site_Health::THEME_TEST, $this->direct_ids( $this->health()->add_tests( array() ) ), 'the theme matters before the first pet too' );
	}

	public function test_other_tests_are_kept(): void {
		$tests = $this->health()->add_tests( array( 'direct' => array( 'theirs' => array( 'label' => 'Theirs' ) ) ) );

		$this->assertContains( 'theirs', $this->direct_ids( $tests ) );
		$this->assertContains( Petsync_Site_Health::DESIGN_TEST, $this->direct_ids( $tests ) );
	}

	// ── Results ──────────────────────────────────────────────────────────────

	public function test_a_failed_sync_is_reported_with_its_error(): void {
		$this->save_settings( array( 'public_key' => 'abc' ) );
		update_option( 'petsync_last_sync', time() - HOUR_IN_SECONDS );
		Petsync_Sync_Log::record( Petsync_Sync_Log::build_entry( time() - 60, time(), 'cron', 'error', array(), array( 'API returned <b>401</b>' ) ) );

		$result = $this->health()->test_sync();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'API returned &lt;b&gt;401&lt;/b&gt;', $result['description'], 'the error, escaped' );
	}

	public function test_a_sync_that_stopped_is_reported_while_scheduled_sync_is_on(): void {
		$this->save_settings(
			array(
				'public_key' => 'abc',
				'auto_sync'  => true,
			)
		);
		Petsync_Sync_Log::record( Petsync_Sync_Log::build_entry( time() - 5 * DAY_IN_SECONDS, time() - 5 * DAY_IN_SECONDS, 'cron', 'success', array() ) );
		update_option( 'petsync_last_sync', time() - 5 * DAY_IN_SECONDS );

		$this->assertSame( 'recommended', $this->health()->test_sync()['status'] );

		$this->save_settings(
			array(
				'public_key' => 'abc',
				'auto_sync'  => false,
			)
		);
		$this->assertSame( 'good', $this->health()->test_sync()['status'], 'with scheduled sync off, an old sync is expected' );
	}

	public function test_a_recent_or_first_sync_is_good(): void {
		$this->save_settings( array( 'public_key' => 'abc' ) );
		$this->assertSame( 'good', $this->health()->test_sync()['status'], 'no sync yet is not a failure' );

		update_option( 'petsync_last_sync', time() - 2 * DAY_IN_SECONDS );
		$this->assertSame( 'good', $this->health()->test_sync()['status'], 'a skipped Sunday leaves two days' );
	}

	public function test_the_design_test_follows_the_design_state(): void {
		$this->assertSame( 'good', $this->health()->test_card_design()['status'] );

		$part = $this->edit_design();
		$this->assertSame( 'good', $this->health()->test_card_design()['status'], 'a deliberate edit of today\'s design is not a problem' );

		update_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META, 'an-older-design' );
		$this->assertSame( 'recommended', $this->health()->test_card_design()['status'] );

		delete_post_meta( $part, Petsync_Kennel_Cards::SHIPPED_DESIGN_META );
		$this->assertSame( 'recommended', $this->health()->test_card_design()['status'] );
	}

	public function test_a_classic_theme_is_reported_with_what_still_works(): void {
		$this->assertFalse( wp_is_block_theme(), 'the suite runs on a classic theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$result = $this->health()->test_block_theme();
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( esc_html( (string) wp_get_theme()->get( 'Name' ) ) . ' is a classic theme', $result['description'] );
		$this->assertStringContainsString( 'Pet blocks placed on a page still work', $result['description'] );
		$this->assertStringContainsString( 'themes.php', $result['actions'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->health()->test_block_theme()['actions'], 'only someone who can switch themes is sent to Themes' );
	}

	public function test_a_block_theme_is_good(): void {
		$this->use_block_theme();

		$result = $this->health()->test_block_theme();
		$this->assertSame( 'good', $result['status'] );
		$this->assertSame( Petsync_Site_Health::THEME_TEST, $result['test'] );
	}

	public function test_no_result_is_critical(): void {
		$this->save_settings( array( 'public_key' => 'abc' ) );
		Petsync_Sync_Log::record( Petsync_Sync_Log::build_entry( time(), time(), 'cron', 'error', array(), array( 'x' ) ) );
		update_post_meta( $this->edit_design(), Petsync_Kennel_Cards::SHIPPED_DESIGN_META, 'old' );

		foreach ( array( 'test_sync', 'test_card_design', 'test_block_theme' ) as $test ) {
			$this->assertNotSame( 'critical', $this->health()->{$test}()['status'], $test );
		}
	}

	// ── Info ─────────────────────────────────────────────────────────────────

	public function test_the_info_section_never_includes_the_petstablished_key(): void {
		$this->save_settings( array( 'public_key' => 'pk-do-not-print-7f3a9c' ) );
		$this->make_manual_pet();

		$info = $this->health()->add_info( array() );

		$this->assertArrayHasKey( Petsync_Site_Health::INFO_SECTION, $info );
		$this->assertStringNotContainsString( 'pk-do-not-print-7f3a9c', (string) wp_json_encode( $info ) );
		$this->assertSame( 'connected', $info[ Petsync_Site_Health::INFO_SECTION ]['fields']['petstablished']['debug'] );
	}

	public function test_the_info_section_answers_the_usual_questions(): void {
		$fields = $this->health()->add_info( array( 'wp-core' => array( 'label' => 'WordPress' ) ) );
		$this->assertArrayHasKey( 'wp-core', $fields, 'core\'s sections are kept' );

		$fields = $fields[ Petsync_Site_Health::INFO_SECTION ]['fields'];
		foreach ( array( 'version', 'schema', 'pets', 'pet_statuses', 'petstablished', 'scheduled_sync', 'last_sync', 'card_design', 'block_theme' ) as $key ) {
			$this->assertArrayHasKey( $key, $fields );
		}
		$this->assertArrayNotHasKey( 'shelter_contact', $fields, "Shelter Details' own section says which details are filled in" );
		$this->assertSame( PETSYNC_VERSION, $fields['version']['value'] );
		$this->assertSame( 'shipped', $fields['card_design']['debug'] );
	}
}
