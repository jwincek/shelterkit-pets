<?php
/**
 * Setup problems in Tools → Site Health, and a section in its Info tab.
 *
 * Some problems show up only later, on paper or on the website: cards that
 * print without the shelter's address, a sync that stopped weeks ago, an
 * edited card design that update fixes no longer reach. WordPress shows Site
 * Health to the people who can act on it, so each test says what is wrong
 * and links to the screen that fixes it. Each reports "recommended" at most.
 *
 * The Info section answers what a support question would otherwise ask, so
 * a forum reply can ask for "Copy site info to clipboard". It never includes
 * the Petstablished key, not even marked private.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

declare( strict_types = 1 );

use Petsync\Core\Pet_Visibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Site_Health {

	/**
	 * The contact details test's ID. The shelter profile is shared by every
	 * ShelterKit plugin, so they all use this ID and two of them on one site
	 * show the test once.
	 */
	public const PROFILE_TEST = 'shelterkit_profile_contact_details';

	public const SYNC_TEST = 'petsync_petstablished_sync';

	public const DESIGN_TEST = 'petsync_kennel_card_design';

	public const THEME_TEST = 'petsync_block_theme';

	/**
	 * The Info tab section's key.
	 */
	public const INFO_SECTION = 'shelterkit-pets';

	/**
	 * Days without a finished sync, while scheduled sync is on, before the
	 * sync counts as stopped. The default schedule skips Sundays, and WP-Cron
	 * runs late on a quiet site, so two days can pass normally.
	 */
	public const STALE_DAYS = 3;

	public function __construct() {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
		add_filter( 'debug_information', array( $this, 'add_info' ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $tests Site Health tests.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_tests( $tests ): array {
		$tests = is_array( $tests ) ? $tests : array();

		if ( Petsync_Getting_Started::site_has_pets() ) {
			$tests['direct'][ self::PROFILE_TEST ] = array(
				'label' => __( 'Shelter contact details', 'shelterkit-pets' ),
				'test'  => array( $this, 'test_contact_details' ),
			);
		}

		if ( self::uses_petstablished() ) {
			$tests['direct'][ self::SYNC_TEST ] = array(
				'label' => __( 'Petstablished sync', 'shelterkit-pets' ),
				'test'  => array( $this, 'test_sync' ),
			);
		}

		$tests['direct'][ self::DESIGN_TEST ] = array(
			'label' => __( 'Kennel card design', 'shelterkit-pets' ),
			'test'  => array( $this, 'test_card_design' ),
		);

		$tests['direct'][ self::THEME_TEST ] = array(
			'label' => __( 'Theme for pet pages', 'shelterkit-pets' ),
			'test'  => array( $this, 'test_block_theme' ),
		);

		return $tests;
	}

	// ── Tests ────────────────────────────────────────────────────────────────

	/**
	 * The shelter's address, phone or email, which go on every kennel card.
	 *
	 * @return array<string, mixed> A Site Health result.
	 */
	public function test_contact_details(): array {
		$url = Petsync_Getting_Started::page_url( Petsync_Getting_Started::SHELTER_DETAILS_PAGE );

		if ( class_exists( 'ShelterKit_Profile' ) && ShelterKit_Profile::has_contact_details() ) {
			return self::result(
				self::PROFILE_TEST,
				'good',
				__( 'Your shelter\'s contact details are filled in', 'shelterkit-pets' ),
				__( 'Kennel cards and your pet pages show how to reach the shelter.', 'shelterkit-pets' ),
				'',
				__( 'ShelterKit', 'shelterkit-pets' )
			);
		}

		return self::result(
			self::PROFILE_TEST,
			'recommended',
			__( 'Your shelter\'s contact details are missing', 'shelterkit-pets' ),
			__( 'Kennel cards print without an address, phone number or email, and search engines are not told where your animals are.', 'shelterkit-pets' ),
			self::action( __( 'Enter your shelter\'s details', 'shelterkit-pets' ), $url ),
			__( 'ShelterKit', 'shelterkit-pets' )
		);
	}

	/**
	 * A classic theme, which can't show the plugin's pet pages.
	 *
	 * The pet page, the pets archive and the comparison are block templates,
	 * which only a block theme uses. On a classic theme a pet's page falls
	 * back to the theme's single post template and shows only the
	 * description, and the compare bar sends visitors to an archive that
	 * holds no comparison. Pet blocks on a page and kennel cards still work.
	 *
	 * @return array<string, mixed> A Site Health result.
	 */
	public function test_block_theme(): array {
		$theme = wp_get_theme()->get( 'Name' );
		$theme = is_string( $theme ) && '' !== $theme ? $theme : get_stylesheet();

		if ( wp_is_block_theme() ) {
			return self::result(
				self::THEME_TEST,
				'good',
				__( 'Your theme can show pet pages', 'shelterkit-pets' ),
				sprintf(
					/* translators: %s: the active theme's name. */
					__( '%s is a block theme, so each pet has a page of its own and visitors can compare pets.', 'shelterkit-pets' ),
					$theme
				),
				''
			);
		}

		$actions = current_user_can( 'switch_themes' )
			? self::action( __( 'Choose a block theme', 'shelterkit-pets' ), admin_url( 'themes.php' ) )
			: '';

		return self::result(
			self::THEME_TEST,
			'recommended',
			__( 'Your theme can\'t show pet pages', 'shelterkit-pets' ),
			sprintf(
				/* translators: %s: the active theme's name. */
				__( 'ShelterKit Pets needs a block theme for its pet pages, and %s is a classic theme. On it, a pet\'s own page shows only its description, the pets page is a plain list of posts, and Compare leads to that list instead of a comparison. Pet blocks placed on a page still work, and so does printing kennel cards.', 'shelterkit-pets' ),
				$theme
			),
			$actions
		);
	}

	/**
	 * A sync whose last run failed, or that has stopped running.
	 *
	 * The notice on the Pets screens covers pets missing from a sync, not a
	 * sync that no longer runs.
	 *
	 * @return array<string, mixed> A Site Health result.
	 */
	public function test_sync(): array {
		$url    = Petsync_Getting_Started::page_url( Petsync_Admin::LOG_PAGE_SLUG );
		$action = self::action( __( 'Open the Sync Log', 'shelterkit-pets' ), $url );
		$latest = Petsync_Sync_Log::all()[0] ?? null;

		if ( is_array( $latest ) && 'error' === ( $latest['outcome'] ?? '' ) ) {
			$message = (string) ( $latest['errors'][0] ?? '' );

			return self::result(
				self::SYNC_TEST,
				'recommended',
				__( 'The last Petstablished sync failed', 'shelterkit-pets' ),
				sprintf(
					/* translators: %s: when the sync ran, as a date and time. */
					__( 'The sync that ran %s did not update your pets, so your listings may be out of date.', 'shelterkit-pets' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $latest['started'] ?? 0 ) )
				) . ( '' === $message ? '' : ' ' . sprintf(
					/* translators: %s: the error the sync reported. */
					__( 'It reported: %s', 'shelterkit-pets' ),
					$message
				) ),
				$action
			);
		}

		$settings = Petsync_Admin::get_settings();
		$last     = (int) get_option( 'petsync_last_sync', 0 );

		if ( ! empty( $settings['auto_sync'] ) && $last > 0 && time() - $last > self::STALE_DAYS * DAY_IN_SECONDS ) {
			return self::result(
				self::SYNC_TEST,
				'recommended',
				__( 'Petstablished syncs have stopped', 'shelterkit-pets' ),
				sprintf(
					/* translators: %s: how long ago, such as "5 days". */
					__( 'Scheduled sync is on, but the last sync finished %s ago, so your listings may be out of date. Scheduled syncs run through WP-Cron, which runs only when the site has visitors, or not at all if it has been turned off.', 'shelterkit-pets' ),
					human_time_diff( $last )
				),
				$action
			);
		}

		return self::result(
			self::SYNC_TEST,
			'good',
			__( 'Petstablished sync is working', 'shelterkit-pets' ),
			$last > 0
				? sprintf(
					/* translators: %s: how long ago, such as "3 hours". */
					__( 'The last sync finished %s ago.', 'shelterkit-pets' ),
					human_time_diff( $last )
				)
				: __( 'No sync has finished yet.', 'shelterkit-pets' ),
			''
		);
	}

	/**
	 * An edited card design that is missing changes made to the shipped one.
	 * A deliberate edit of today's design passes.
	 *
	 * @return array<string, mixed> A Site Health result.
	 */
	public function test_card_design(): array {
		$state  = Petsync_Kennel_Cards::design_state();
		$action = self::action( __( 'Open Kennel Cards', 'shelterkit-pets' ), Petsync_Getting_Started::page_url( Petsync_Kennel_Cards::PAGE_SLUG ) );

		if ( 'behind' === $state || 'unknown' === $state ) {
			return self::result(
				self::DESIGN_TEST,
				'recommended',
				'behind' === $state
					? __( 'Your kennel card design is missing changes', 'shelterkit-pets' )
					: __( 'Your kennel card design may be missing changes', 'shelterkit-pets' ),
				( 'behind' === $state
					? __( 'The shipped kennel card design has changed since yours was edited in the Site Editor. Changes to the shipped design do not reach an edited one.', 'shelterkit-pets' )
					: __( 'Your kennel card design was edited in the Site Editor before ShelterKit Pets recorded which version it started from. Changes to the shipped design do not reach an edited one.', 'shelterkit-pets' ) )
				. ' ' . __( 'Kennel Cards can restore the shipped design, or keep yours.', 'shelterkit-pets' ),
				$action
			);
		}

		return self::result(
			self::DESIGN_TEST,
			'good',
			'current' === $state
				? __( 'Your kennel card design is up to date', 'shelterkit-pets' )
				: __( 'Kennel cards use the shipped design', 'shelterkit-pets' ),
			'current' === $state
				? __( 'It is edited in the Site Editor, starting from the shipped design in this version.', 'shelterkit-pets' )
				: __( 'Fixes to the card in updates reach your cards.', 'shelterkit-pets' ),
			''
		);
	}

	// ── Info ─────────────────────────────────────────────────────────────────

	/**
	 * The ShelterKit Pets section of Site Health → Info.
	 *
	 * `debug` is the English value "Copy site info to clipboard" uses, so a
	 * pasted report reads the same in every language.
	 *
	 * @param array<string, array<string, mixed>> $info Site Health info.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_info( $info ): array {
		$info = is_array( $info ) ? $info : array();

		$settings = Petsync_Admin::get_settings();
		$key_set  = '' !== (string) ( $settings['public_key'] ?? '' );
		$latest   = Petsync_Sync_Log::all()[0] ?? null;
		$last     = (int) get_option( 'petsync_last_sync', 0 );
		$design   = Petsync_Kennel_Cards::design_state();
		$counts   = (array) wp_count_posts( 'vcps_pet' );
		unset( $counts['auto-draft'] );
		$total  = array_sum( array_map( 'intval', $counts ) );
		$synced = self::synced_pet_count();

		$designs = array(
			'shipped' => array( __( 'Shipped design', 'shelterkit-pets' ), 'shipped' ),
			'current' => array( __( 'Edited, from this version\'s design', 'shelterkit-pets' ), 'edited, current' ),
			'behind'  => array( __( 'Edited, missing changes to the shipped design', 'shelterkit-pets' ), 'edited, behind' ),
			'unknown' => array( __( 'Edited, version not recorded', 'shelterkit-pets' ), 'edited, unknown' ),
		);

		$fields = array(
			'version'         => array(
				'label' => __( 'Version', 'shelterkit-pets' ),
				'value' => PETSYNC_VERSION,
			),
			'schema'          => array(
				'label' => __( 'Database schema', 'shelterkit-pets' ),
				'value' => sprintf( '%s / %s', (string) get_option( 'petsync_db_version', '0' ), (string) PETSYNC_DB_VERSION ),
				'debug' => sprintf( 'stored %s, expected %s', (string) get_option( 'petsync_db_version', '0' ), (string) PETSYNC_DB_VERSION ),
			),
			'pets'            => array(
				'label' => __( 'Pets', 'shelterkit-pets' ),
				'value' => sprintf(
					/* translators: 1: number of pets; 2: how many of them came from Petstablished. */
					__( '%1$d, of which %2$d synced from Petstablished', 'shelterkit-pets' ),
					$total,
					$synced
				),
				'debug' => sprintf( '%d total, %d synced', $total, $synced ),
			),
			'pet_statuses'    => array(
				'label' => __( 'Published pets by status', 'shelterkit-pets' ),
				'value' => self::status_counts(),
			),
			'petstablished'   => array(
				'label' => __( 'Petstablished', 'shelterkit-pets' ),
				'value' => $key_set ? __( 'Connected', 'shelterkit-pets' ) : __( 'Not set up', 'shelterkit-pets' ),
				'debug' => $key_set ? 'connected' : 'not set up',
			),
			'scheduled_sync'  => array(
				'label' => __( 'Scheduled sync', 'shelterkit-pets' ),
				'value' => ! empty( $settings['auto_sync'] ) && $key_set ? (string) $settings['sync_interval'] : __( 'Off', 'shelterkit-pets' ),
				'debug' => ! empty( $settings['auto_sync'] ) && $key_set ? (string) $settings['sync_interval'] : 'off',
			),
			'last_sync'       => array(
				'label' => __( 'Last sync', 'shelterkit-pets' ),
				'value' => $last > 0 ? wp_date( 'Y-m-d H:i', $last ) : __( 'Never', 'shelterkit-pets' ),
				'debug' => $last > 0 ? gmdate( 'Y-m-d H:i', $last ) . ' UTC' : 'never',
			),
			'last_sync_log'   => array(
				'label' => __( 'Newest Sync Log entry', 'shelterkit-pets' ),
				'value' => is_array( $latest )
					? sprintf( '%s, %s, %s', wp_date( 'Y-m-d H:i', (int) ( $latest['started'] ?? 0 ) ), (string) ( $latest['trigger'] ?? '' ), (string) ( $latest['outcome'] ?? '' ) )
					: __( 'None', 'shelterkit-pets' ),
				'debug' => is_array( $latest )
					? sprintf( '%s UTC, %s, %s', gmdate( 'Y-m-d H:i', (int) ( $latest['started'] ?? 0 ) ), (string) ( $latest['trigger'] ?? '' ), (string) ( $latest['outcome'] ?? '' ) )
					: 'none',
			),
			'card_design'     => array(
				'label' => __( 'Kennel card design', 'shelterkit-pets' ),
				'value' => $designs[ $design ][0],
				'debug' => $designs[ $design ][1],
			),
			'shelter_contact' => array(
				'label' => __( 'Shelter contact details', 'shelterkit-pets' ),
				'value' => class_exists( 'ShelterKit_Profile' ) && ShelterKit_Profile::has_contact_details() ? __( 'Filled in', 'shelterkit-pets' ) : __( 'Missing', 'shelterkit-pets' ),
				'debug' => class_exists( 'ShelterKit_Profile' ) && ShelterKit_Profile::has_contact_details() ? 'filled in' : 'missing',
			),
			'block_theme'     => array(
				'label' => __( 'Block theme', 'shelterkit-pets' ),
				'value' => wp_is_block_theme() ? __( 'Yes', 'shelterkit-pets' ) : __( 'No', 'shelterkit-pets' ),
				'debug' => wp_is_block_theme() ? 'yes' : 'no',
			),
		);

		$info[ self::INFO_SECTION ] = array(
			'label'  => __( 'ShelterKit Pets', 'shelterkit-pets' ),
			'fields' => $fields,
		);

		return $info;
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Whether the site syncs from Petstablished: a key is saved.
	 */
	private static function uses_petstablished(): bool {
		return '' !== (string) ( Petsync_Admin::get_settings()['public_key'] ?? '' );
	}

	/**
	 * Pets that came from a provider, in any status.
	 */
	private static function synced_pet_count(): int {
		$query = new WP_Query(
			array(
				'post_type'              => 'vcps_pet',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one count, on the Site Health screen only.
				'meta_key'               => \Petsync\Core\Config::get_path( 'entities', 'entities.vcps_pet.meta_prefix', '_pet_' ) . 'provider',
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Each status with its number of published pets.
	 */
	private static function status_counts(): string {
		$terms = get_terms(
			array(
				'taxonomy'   => Pet_Visibility::taxonomy(),
				'hide_empty' => false,
			)
		);

		if ( ! is_array( $terms ) || ! $terms ) {
			return '—';
		}

		return implode(
			', ',
			array_map(
				static fn( WP_Term $term ): string => sprintf( '%s: %d', $term->slug, $term->count ),
				$terms
			)
		);
	}

	/**
	 * A link to the screen that fixes the problem, or nothing when the user
	 * cannot open it.
	 *
	 * @param string $text Link text.
	 * @param string $url  Address, or ''.
	 * @return string Escaped HTML.
	 */
	private static function action( string $text, string $url ): string {
		return '' === $url ? '' : sprintf( '<p><a href="%s">%s</a></p>', esc_url( $url ), esc_html( $text ) );
	}

	/**
	 * A Site Health test result.
	 *
	 * @param string $test        Test ID.
	 * @param string $status      'good' or 'recommended'.
	 * @param string $label       Heading.
	 * @param string $description Plain text.
	 * @param string $actions     Escaped HTML.
	 * @param string $badge       Badge text; ShelterKit Pets when ''.
	 * @return array<string, mixed>
	 */
	private static function result( string $test, string $status, string $label, string $description, string $actions, string $badge = '' ): array {
		return array(
			'test'        => $test,
			'status'      => $status,
			'label'       => $label,
			'badge'       => array(
				'label' => '' === $badge ? __( 'ShelterKit Pets', 'shelterkit-pets' ) : $badge,
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => $actions,
		);
	}
}
