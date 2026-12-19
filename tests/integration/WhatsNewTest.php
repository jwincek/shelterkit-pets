<?php
/**
 * The "What's new" notice on the Pets screens (#191): who gets which note,
 * when, where, and that a dismissal sticks.
 *
 * The plugin under test is 3.1.0 or later and the first notes are keyed
 * 3.2.0, so most tests build the notice for 3.2.0 rather than for
 * PETSYNC_VERSION.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync\Core\Capabilities;
use Petsync_Whats_New;
use WP_User;
use WPDieException;

final class WhatsNewTest extends PetTestCase {

	private const VERSION = '3.2.0';

	public function set_up(): void {
		parent::set_up();

		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		Capabilities::install();
		delete_option( Petsync_Whats_New::OPTION );
	}

	public function tear_down(): void {
		unset( $_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER'] );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * A user with the role, registered the given number of seconds ago.
	 *
	 * @param string $role Role.
	 * @param int    $ago  Seconds.
	 */
	private function user( string $role, int $ago = DAY_IN_SECONDS ): WP_User {
		return get_userdata(
			self::factory()->user->create(
				array(
					'role'            => $role,
					'user_registered' => gmdate( 'Y-m-d H:i:s', time() - $ago ),
				)
			)
		);
	}

	/**
	 * A site updated from 3.1.0, which kept no record, now running $version.
	 *
	 * @param string $version Version.
	 */
	private function updated_site( string $version = self::VERSION ): Petsync_Whats_New {
		$notice = new Petsync_Whats_New( $version );
		$notice->note_version();

		return $notice;
	}

	/**
	 * The notice as printed for the current user on the screen.
	 *
	 * @param Petsync_Whats_New $notice The notice.
	 * @param string            $screen Screen ID.
	 */
	private function printed( Petsync_Whats_New $notice, string $screen = 'edit-vcps_pet' ): string {
		set_current_screen( $screen );
		ob_start();
		$notice->print_notice();

		return (string) ob_get_clean();
	}

	/**
	 * The notice on the Statuses screen. Its screen takes the post type from
	 * the address, edit-tags.php?taxonomy=vcps_pet_status&post_type=vcps_pet,
	 * which a screen set by its ID does not read.
	 */
	private function printed_on_statuses(): string {
		$hook_suffix = $GLOBALS['hook_suffix'] ?? null;

		$GLOBALS['hook_suffix'] = 'edit-tags.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		$_REQUEST['taxonomy']   = 'vcps_pet_status';
		$_REQUEST['post_type']  = 'vcps_pet';
		set_current_screen();
		ob_start();
		$this->updated_site()->print_notice();
		$html = (string) ob_get_clean();

		$GLOBALS['hook_suffix'] = $hook_suffix; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring.
		unset( $_REQUEST['taxonomy'], $_REQUEST['post_type'] );

		return $html;
	}

	/**
	 * The text of the notes for a version, for one capability.
	 *
	 * @param string $capability Capability.
	 */
	private static function note( string $capability ): string {
		foreach ( Petsync_Whats_New::notes() as $note ) {
			if ( self::VERSION === $note['version'] && $capability === $note['capability'] ) {
				return $note['text'];
			}
		}

		return '';
	}

	/**
	 * Of the notes given, those keyed to a version.
	 *
	 * @param list<string> $texts   Note texts, as pending() returns them.
	 * @param string       $version Version.
	 * @return list<string>
	 */
	private static function of_version( array $texts, string $version ): array {
		$keyed = wp_list_pluck( wp_list_filter( Petsync_Whats_New::notes(), array( 'version' => $version ) ), 'text' );

		return array_values( array_intersect( $texts, $keyed ) );
	}

	public function test_an_updated_site_tells_each_user_what_concerns_them(): void {
		$notice = $this->updated_site();
		$staff  = self::note( Capabilities::EDIT_PETS );
		$admin  = self::note( 'manage_options' );
		$this->assertNotSame( '', $staff );
		$this->assertNotSame( '', $admin );

		$this->assertSame( array( $staff, $admin ), $notice->pending( $this->user( 'administrator' ) ) );
		$this->assertSame( array( $staff ), $notice->pending( $this->user( Capabilities::ROLE ) ), 'Pet Staff hear only about their own work' );
		$this->assertSame( array( $staff ), $notice->pending( $this->user( 'editor' ) ) );
		$this->assertSame( array(), $notice->pending( $this->user( 'subscriber' ) ), 'nothing for someone who cannot work with pets' );
	}

	/**
	 * 3.3.0 tells administrators where Shelter Details went, and whoever
	 * builds pages about the block settings. Pet Staff do neither.
	 */
	public function test_an_update_from_3_2_0_to_3_3_0_tells_each_user_what_concerns_them(): void {
		Petsync_Whats_New::record_new_install( '3.2.0' );
		$notice = $this->updated_site( '3.3.0' );

		$admin  = self::of_version( $notice->pending( $this->user( 'administrator' ) ), '3.3.0' );
		$editor = $notice->pending( $this->user( 'editor' ) );

		$this->assertCount( 2, $admin );
		$this->assertCount( 1, $editor );
		$this->assertStringContainsString( 'Accent color', $editor[0] );
		$this->assertSame( array(), $notice->pending( $this->user( Capabilities::ROLE ) ) );
	}

	public function test_a_new_install_hears_nothing_about_the_version_it_started_with(): void {
		Petsync_Whats_New::record_new_install( self::VERSION );
		$admin = $this->user( 'administrator' );

		$notice = $this->updated_site();
		$this->assertSame( array(), $notice->pending( $admin ) );

		$later = $this->updated_site( '3.3.0' )->pending( $admin );
		$this->assertSame( array(), self::of_version( $later, self::VERSION ), 'nor later about notes older than its install' );
		$this->assertSame( $later, self::of_version( $later, '3.3.0' ), 'only about the newer version' );
		$this->assertNotEmpty( $later );
	}

	public function test_the_migration_rail_and_activation_record_a_new_install(): void {
		delete_option( 'petsync_db_version' );
		$this->assertTrue( petsync_run_migrations()['new'] );
		$this->assertSame( PETSYNC_VERSION, get_option( Petsync_Whats_New::OPTION )['installed'] ?? null, 'the rail, for a site that loads the plugin without activating it' );

		delete_option( 'petsync_db_version' );
		delete_option( Petsync_Whats_New::OPTION );
		do_action( 'activate_' . plugin_basename( PETSYNC_FILE ) );
		$this->assertSame( PETSYNC_VERSION, get_option( Petsync_Whats_New::OPTION )['installed'] ?? null, 'activation' );
		wp_clear_scheduled_hook( 'petsync_scheduled_sync' );

		// Reactivating an existing site is not a new install.
		$existing = array(
			'current' => '3.1.0',
			'updated' => 1,
		);
		update_option( Petsync_Whats_New::OPTION, $existing );
		do_action( 'activate_' . plugin_basename( PETSYNC_FILE ) );
		$this->assertSame( $existing, get_option( Petsync_Whats_New::OPTION ) );
		wp_clear_scheduled_hook( 'petsync_scheduled_sync' );
	}

	public function test_a_user_added_after_the_update_hears_nothing(): void {
		$notice = $this->updated_site();

		$this->assertSame( array(), $notice->pending( $this->user( 'administrator', 0 ) ) );
	}

	public function test_the_update_is_noted_once(): void {
		$this->updated_site();
		$first = get_option( Petsync_Whats_New::OPTION );
		$this->assertSame( self::VERSION, $first['current'] );
		$this->assertArrayNotHasKey( 'installed', $first, 'a site updated from 3.1.0 has no install record' );

		update_option( Petsync_Whats_New::OPTION, array( 'updated' => 1 ) + $first );
		$this->updated_site();
		$this->assertSame( 1, get_option( Petsync_Whats_New::OPTION )['updated'], 'loading the same version again is not an update' );
	}

	public function test_notes_for_a_later_version_wait_for_it(): void {
		$notice = $this->updated_site( '3.1.0' );

		$this->assertSame( array(), $notice->pending( $this->user( 'administrator' ) ) );
	}

	public function test_the_notice_is_on_the_pets_screens_only(): void {
		$notice = $this->updated_site();
		wp_set_current_user( $this->user( 'administrator' )->ID );

		$this->assertStringContainsString( 'petsync-whats-new', $this->printed( $notice ) );
		$this->assertStringContainsString( 'petsync-whats-new', $this->printed( $this->updated_site(), 'vcps_pet_page_petsync-kennel-cards' ) );
		$this->assertStringContainsString( 'petsync-whats-new', $this->printed_on_statuses(), 'a category screen, built as a real request builds it' );
		$this->assertSame( '', $this->printed( $this->updated_site(), 'dashboard' ) );
		$this->assertSame( '', $this->printed( $this->updated_site(), 'edit-post' ) );

		set_current_screen( 'vcps_pet' );
		get_current_screen()->is_block_editor( true );
		ob_start();
		$this->updated_site()->print_notice();
		$this->assertSame( '', ob_get_clean(), 'the block editor does not show these notices' );
	}

	public function test_the_notice_lists_the_notes_and_closes_with_a_form(): void {
		$notice = $this->updated_site();
		wp_set_current_user( $this->user( 'administrator' )->ID );

		$html = $this->printed( $notice );
		$this->assertStringContainsString( esc_html( self::note( 'manage_options' ) ), $html );
		$this->assertStringContainsString( esc_html( self::note( Capabilities::EDIT_PETS ) ), $html );
		$this->assertStringContainsString( 'https://wordpress.org/plugins/shelterkit-pets/#developers', $html );
		$this->assertStringContainsString( 'form="' . Petsync_Whats_New::DISMISS_ACTION . '"', $html );

		ob_start();
		$notice->print_form();
		$form = (string) ob_get_clean();
		$this->assertStringContainsString( 'id="' . Petsync_Whats_New::DISMISS_ACTION . '"', $form );
		$this->assertStringContainsString( 'name="_wpnonce"', $form );
		$this->assertStringNotContainsString( 'id="_wpnonce"', $form, 'no id that a list table form would repeat' );

		ob_start();
		( new Petsync_Whats_New( self::VERSION ) )->print_form();
		$this->assertSame( '', ob_get_clean(), 'no form without the notice' );
	}

	public function test_dismissing_keeps_the_notes_away_for_that_user_only(): void {
		$notice = $this->updated_site();
		$admin  = $this->user( 'administrator' );
		$other  = $this->user( 'administrator' );
		wp_set_current_user( $admin->ID );

		$back                    = admin_url( 'edit.php?post_type=vcps_pet' );
		$_REQUEST['_wpnonce']    = wp_create_nonce( Petsync_Whats_New::DISMISS_ACTION );
		$_SERVER['HTTP_REFERER'] = $back;
		$to                      = new \stdClass();
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( $to ) {
				$to->location = $location;
				return false;
			}
		);

		$notice->dismiss();

		$this->assertSame( $back, $to->location );
		$this->assertSame( self::VERSION, get_user_meta( $admin->ID, Petsync_Whats_New::DISMISSED_META, true ) );
		$this->assertSame( array(), $notice->pending( $admin ) );
		$later = $this->updated_site( '3.3.0' )->pending( $admin );
		$this->assertSame( array(), self::of_version( $later, self::VERSION ), 'a dismissed note never comes back' );
		$this->assertNotEmpty( self::of_version( $later, '3.3.0' ), 'a newer version\'s notes still come' );
		$this->assertCount( 2, $this->updated_site()->pending( $other ), 'another administrator still has them' );
	}

	public function test_dismissing_needs_the_nonce(): void {
		wp_set_current_user( $this->user( 'administrator' )->ID );

		$this->expectException( WPDieException::class );
		$this->updated_site()->dismiss();
	}

	public function test_every_note_names_a_version_a_capability_and_a_sentence(): void {
		$previous = null;
		foreach ( Petsync_Whats_New::notes() as $note ) {
			$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $note['version'] );
			$this->assertNotSame( '', $note['capability'] );
			$this->assertNotSame( '', trim( $note['text'] ) );
			$this->assertLessThanOrEqual( 2, preg_match_all( '/[.!?](\s|$)/', $note['text'] ), 'one or two sentences' );
			if ( null !== $previous ) {
				$this->assertTrue( version_compare( $note['version'], $previous, '<=' ), 'newest version first' );
			}
			$previous = $note['version'];
		}
	}
}
