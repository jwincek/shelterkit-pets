<?php
/**
 * A Help tab for each of the plugin's screens.
 *
 * The Getting started tab (Petsync_Getting_Started) is the same on every
 * screen. These say what the screen in front of the reader is for, and what
 * on it is not obvious, in a few sentences each.
 *
 * Each tab describes only what its reader can do. A screen they cannot open
 * is named, not linked, as the checklist does. A part of a screen they do not
 * get, such as the card design for Pet Staff, is not explained to them, and a
 * sentence about Petstablished appears only on a site that uses it.
 *
 * Names a shelter can change are read from the site: a status renamed from
 * Available is called by its new name here.
 *
 * The block editor shows no Help tabs, so the pet editor has none here. Its
 * guidance belongs in the sidebar panels' own labels and help text.
 *
 * HelpTest fails when a screen is added under Pets without a tab here.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

declare( strict_types = 1 );

use Petsync\Core\Capabilities;
use Petsync\Core\Pet_Visibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Help {

	/**
	 * Screen ID => the method that builds its tabs.
	 */
	private const SCREENS = array(
		'edit-vcps_pet'                        => 'pets_list',
		'edit-vcps_pet_status'                 => 'statuses',
		'vcps_pet_page_petsync-kennel-cards'   => 'kennel_cards',
		'vcps_pet_page_shelterkit-pets-import' => 'import',
		'vcps_pet_page_shelterkit-pets-export' => 'export',
		'vcps_pet_page_shelterkit-pets'        => 'settings',
		'vcps_pet_page_shelterkit-pets-log'    => 'sync_log',
	);

	/**
	 * WordPress sorts Help tabs by priority, 10 unless given. The tab about
	 * the screen in front of the reader goes before Getting started, which is
	 * the same everywhere.
	 */
	private const PRIORITY = 5;

	public function __construct() {
		add_action( 'current_screen', array( $this, 'add_tabs' ) );
	}

	/**
	 * The screens that have a tab of their own.
	 *
	 * @return string[]
	 */
	public static function screen_ids(): array {
		return array_keys( self::SCREENS );
	}

	/**
	 * @param WP_Screen $screen The screen being loaded.
	 */
	public function add_tabs( $screen ): void {
		if ( ! $screen instanceof WP_Screen || ! isset( self::SCREENS[ $screen->id ] ) ) {
			return;
		}

		$method = self::SCREENS[ $screen->id ];

		foreach ( self::$method() as $id => $tab ) {
			$screen->add_help_tab(
				array(
					'id'       => 'shelterkit-pets-' . $id,
					'title'    => $tab['title'],
					'content'  => '<p>' . implode( '</p><p>', array_filter( $tab['paragraphs'] ) ) . '</p>',
					'priority' => self::PRIORITY,
				)
			);
		}
	}

	// ── The tabs ─────────────────────────────────────────────────────────────
	//
	// Each returns tab ID => title and paragraphs. A paragraph is escaped HTML,
	// or '' when it does not apply to this reader.

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function pets_list(): array {
		$adopted  = self::adopted_name();
		$statuses = get_taxonomy( Pet_Visibility::taxonomy() );
		$manage   = $statuses && current_user_can( $statuses->cap->manage_terms );

		return array(
			'pets' => array(
				'title'      => __( 'Managing pets', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: %s: the status of pets that can be adopted, usually "Available". It appears twice. */
						esc_html__( 'Your site\'s pet listings show the published pets whose status is %1$s. A published pet\'s own page stays up whatever its status, but only %1$s pets offer the adoption application.', 'shelterkit-pets' ),
						self::strong( self::available_name() )
					),
					'' === $adopted ? '' : sprintf(
						/* translators: 1: "Mark adopted", the link under a pet's name; 2: the adopted status, usually "Adopted". */
						esc_html__( '%1$s, under a pet\'s name, sets its status to %2$s in one click. The pet leaves the listings, and its page stays at the same address without the application, so links people have shared still work. Make the pet a draft as well, and its address shows only that it found a home, with the pets still waiting.', 'shelterkit-pets' ),
						self::strong( __( 'Mark adopted', 'shelterkit-pets' ) ),
						self::strong( $adopted )
					),
					! current_user_can( Capabilities::EDIT_OTHERS_PETS ) ? '' : sprintf(
						/* translators: %s: "Print kennel card", the link under a pet's name. */
						esc_html__( '%s opens Kennel Cards with that pet already ticked.', 'shelterkit-pets' ),
						self::strong( __( 'Print kennel card', 'shelterkit-pets' ) )
					),
					sprintf(
						/* translators: %s: "Quick Edit", the link under a pet's name. */
						esc_html__( '%s changes a pet\'s details without opening it. Status and species are chosen from a list, so a typo cannot create a new one.', 'shelterkit-pets' ),
						self::strong( __( 'Quick Edit', 'shelterkit-pets' ) )
					) . ( ! $manage ? '' : ' ' . sprintf(
						/* translators: %s: "Pets → Statuses", linked. */
						esc_html__( 'Add a status under %s.', 'shelterkit-pets' ),
						Petsync_Getting_Started::link( __( 'Pets → Statuses', 'shelterkit-pets' ), self::statuses_url() )
					) ),
					! Petsync_Pet_List::has_synced_pets() ? '' : esc_html__( 'Pets synced from Petstablished keep the details Petstablished sends, so change those on Petstablished: the next sync would undo a change made here. A synced pet that is a draft says why beside its name.', 'shelterkit-pets' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function statuses(): array {
		$adopted = self::adopted_name();

		$slugs = array_unique(
			array_merge(
				array( Pet_Visibility::adoptable_status() ),
				Pet_Visibility::DEFAULT_PUBLIC_STATUSES,
				Pet_Visibility::adopted_statuses()
			)
		);

		return array(
			'statuses' => array(
				'title'      => __( 'What statuses do', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: %s: the status of pets that can be adopted, usually "Available". */
						esc_html__( 'Only pets whose status is %s appear in your site\'s pet listings and offer the adoption application.', 'shelterkit-pets' ),
						self::strong( self::available_name() )
					) . ( '' === $adopted ? '' : ' ' . sprintf(
						/* translators: %s: the adopted status, usually "Adopted". */
						esc_html__( '%s is the status Mark adopted gives, and the one that tells partner sites a pet found a home.', 'shelterkit-pets' ),
						self::strong( $adopted )
					) ),
					sprintf(
						/* translators: %s: a list of status slugs, such as "available, pending, hold and adopted". */
						esc_html__( 'You can rename any status, but do not delete the ones with the slugs %s or change those slugs: the plugin recognises them by slug, not by name.', 'shelterkit-pets' ),
						wp_sprintf( '%l', array_map( static fn( string $slug ): string => '<code>' . esc_html( $slug ) . '</code>', $slugs ) )
					),
					! self::uses_petstablished() ? '' : sprintf(
						/* translators: %s: "Pets → Settings", a link when the user can open it. */
						esc_html__( 'For pets synced from Petstablished, %s decides which statuses are published. A synced pet with any other status is kept as a draft.', 'shelterkit-pets' ),
						Petsync_Getting_Started::link( __( 'Pets → Settings', 'shelterkit-pets' ), self::settings_url() )
					),
				),
			),
		);
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function kennel_cards(): array {
		$blocks = WP_Block_Type_Registry::get_instance();
		$titles = static function ( array $names ) use ( $blocks ): string {
			$found = array();
			foreach ( $names as $name ) {
				$type = $blocks->get_registered( $name );
				if ( $type && '' !== (string) $type->title ) {
					$found[] = self::strong( (string) $type->title );
				}
			}
			return wp_sprintf( '%l', $found );
		};

		$tabs = array(
			'kennel-cards' => array(
				'title'      => __( 'Printing cards', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: 1: "Show", the status filter; 2: "Print selected"; 3: "Print". All are on this screen. */
						esc_html__( 'Use %1$s to list pets by status, tick the ones to print, choose a card size and select %2$s. The next screen shows the sheets as they will print. Use its %3$s button, or your browser\'s own print command.', 'shelterkit-pets' ),
						self::strong( __( 'Show', 'shelterkit-pets' ) ),
						self::strong( __( 'Print selected', 'shelterkit-pets' ) ),
						self::strong( __( 'Print', 'shelterkit-pets' ) )
					),
					sprintf(
						/* translators: %s: "Shortened to fit", the label on such a card. */
						esc_html__( 'An index card with more details than fit leaves off its last rows, so the shelter\'s contact details still print. The sheet marks it %s on screen, never on paper. A larger size prints it in full.', 'shelterkit-pets' ),
						self::strong( __( 'Shortened to fit', 'shelterkit-pets' ) )
					),
					Petsync_Kennel_Cards::can_edit_design() ? '' : esc_html__( 'Every card uses the same design. An administrator can change it, for example to leave off details an index card does not need.', 'shelterkit-pets' ),
				),
			),
		);

		if ( ! Petsync_Kennel_Cards::can_edit_design() ) {
			return $tabs;
		}

		$tabs['kennel-card-design'] = array(
			'title'      => __( 'Card design', 'shelterkit-pets' ),
			'paragraphs' => array(
				sprintf(
					/* translators: 1: "Edit card design", the button at the top; 2: "Design the card using", the pet picker on this screen. */
					esc_html__( '%1$s opens the design in the Site Editor, filled in with the pet chosen under %2$s. Every card printed afterwards follows your changes.', 'shelterkit-pets' ),
					self::strong( __( 'Edit card design', 'shelterkit-pets' ) ),
					self::strong( __( 'Design the card using', 'shelterkit-pets' ) )
				),
				sprintf(
					/* translators: 1: a list of block names; 2: a list of block names. */
					esc_html__( 'Blocks that show one pet\'s details work on a card: %1$s, and WordPress\'s own text and image blocks. Blocks that list pets or wait for a click, such as %2$s, do nothing on paper.', 'shelterkit-pets' ),
					$titles( array( 'petsync/pet-attributes', 'petsync/pet-health', 'petsync/pet-compatibility', 'petsync/adoption-fee', 'petsync/pet-tagline' ) ),
					$titles( array( 'petsync/pet-listing-grid', 'petsync/pet-slider', 'petsync/pet-comparison', 'petsync/pet-actions' ) )
				),
				sprintf(
					/* translators: 1 and 2: block names. */
					esc_html__( 'If cards are often shortened, switch off the details they do not need in the %1$s and %2$s blocks.', 'shelterkit-pets' ),
					$titles( array( 'petsync/pet-attributes' ) ),
					$titles( array( 'petsync/pet-health' ) )
				),
				sprintf(
					/* translators: 1: "Restore the shipped design", 2: "Keep my design"; both buttons on this screen. */
					esc_html__( 'Once you change the design, it is yours, and card fixes in later updates do not reach it. If an update changes the shipped design, this screen and Site Health say so. %1$s puts the shipped design back and moves yours to the trash; %2$s stops the reminder until the shipped design changes again. Your shelter\'s details are stored separately and are kept either way.', 'shelterkit-pets' ),
					self::strong( __( 'Restore the shipped design', 'shelterkit-pets' ) ),
					self::strong( __( 'Keep my design', 'shelterkit-pets' ) )
				),
			),
		);

		return $tabs;
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function import(): array {
		return array(
			'import' => array(
				'title'      => __( 'Importing a spreadsheet', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: %s: "CSV UTF-8", the name of a file format in Excel. */
						esc_html__( 'Save your spreadsheet as CSV. In Excel, choose %s. Only a name column is required, and headings are matched loosely, so you rarely need to rename any.', 'shelterkit-pets' ),
						'<strong>CSV UTF-8</strong>'
					),
					sprintf(
						/* translators: %s: "Preview import", the button on this screen. */
						esc_html__( '%s shows how each column will be read, with an example from your first row, and what will be added, updated or skipped. Nothing is saved until you import.', 'shelterkit-pets' ),
						self::strong( __( 'Preview import', 'shelterkit-pets' ) )
					),
					sprintf(
						/* translators: 1: "image", a column name; 2: "gallery", a column name. */
						esc_html__( 'To bring photos in, put each pet\'s photo address in an %1$s column, and more addresses in a %2$s column, separated by |. They download in the background after the import.', 'shelterkit-pets' ),
						'<code>image</code>',
						'<code>gallery</code>'
					),
					sprintf(
						/* translators: %s: "Pets → Export", a link when the user can open it. */
						esc_html__( 'To correct pets that are already here, export them from %s, fix the file and import it back. Its id column matches each row to its pet, so nothing is added twice.', 'shelterkit-pets' ),
						Petsync_Getting_Started::link( __( 'Pets → Export', 'shelterkit-pets' ), Petsync_Getting_Started::page_url( \Petsync\Export\Admin::PAGE_SLUG ) )
					),
				),
			),
		);
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function export(): array {
		return array(
			'export' => array(
				'title'      => __( 'Backups', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: %s: "Everything you can edit", an option on this screen. */
						esc_html__( 'For a backup, choose %s and include unpublished pets. The file imports straight back into an empty site.', 'shelterkit-pets' ),
						self::strong( __( 'Everything you can edit', 'shelterkit-pets' ) )
					),
					esc_html__( 'Each pet\'s main photo is recorded by its address, so a new site can download it again only while this one is still online. Gallery images are not in the file. Back up your database and your uploads folder (wp-content/uploads) as well.', 'shelterkit-pets' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function settings(): array {
		return array(
			'petstablished' => array(
				'title'      => __( 'Petstablished sync', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: 1: "Petstablished", the section on this screen; 2: "Sync Now"; 3: "Auto Sync". */
						esc_html__( 'The %1$s section is only for shelters with a Petstablished account. Enter your public key and use %2$s to bring your animals in. Turn on %3$s to keep them up to date.', 'shelterkit-pets' ),
						self::strong( __( 'Petstablished', 'shelterkit-pets' ) ),
						self::strong( __( 'Sync Now', 'shelterkit-pets' ) ),
						self::strong( __( 'Auto Sync', 'shelterkit-pets' ) )
					),
					esc_html__( 'A sync changes only the pets it brought in. Pets added by hand or from a spreadsheet are never touched.', 'shelterkit-pets' ),
					esc_html__( 'A pet that leaves Petstablished, or whose status is not one you publish, becomes a draft on the next sync, and the pets list says why. Nothing is deleted, and the pet is published again if it comes back.', 'shelterkit-pets' ),
					esc_html__( 'Anyone who follows a link to a pet that became a draft is told it is no longer listed, and never why. Only if Petstablished reported the pet adopted are they told it found a home.', 'shelterkit-pets' ),
					sprintf(
						/* translators: %s: "Sync Log", linked. */
						esc_html__( 'Every sync is recorded in the %s.', 'shelterkit-pets' ),
						Petsync_Getting_Started::link( __( 'Sync Log', 'shelterkit-pets' ), Petsync_Getting_Started::page_url( Petsync_Admin::LOG_PAGE_SLUG ) )
					),
				),
			),
		);
	}

	/**
	 * @return array<string, array{title: string, paragraphs: string[]}>
	 */
	private static function sync_log(): array {
		$days = (int) ( Petsync_Admin::get_settings()['stale_notice_days'] ?? 0 );

		return array(
			'sync-log' => array(
				'title'      => __( 'Reading the log', 'shelterkit-pets' ),
				'paragraphs' => array(
					sprintf(
						/* translators: 1: "Sync Now"; 2: "Complete"; 3: "Partial"; 4: "Show details"; 5: "Failed". 2, 3 and 5 are outcomes in the log. */
						esc_html__( 'Each row is one sync, from %1$s or the schedule. %2$s means every pet was checked. %3$s means some pets were not updated: %4$s lists why, and the next sync tries them again. %5$s means nothing was updated.', 'shelterkit-pets' ),
						self::strong( __( 'Sync Now', 'shelterkit-pets' ) ),
						self::strong( __( 'Complete', 'shelterkit-pets' ) ),
						self::strong( __( 'Partial', 'shelterkit-pets' ) ),
						self::strong( __( 'Show details', 'shelterkit-pets' ) ),
						self::strong( __( 'Failed', 'shelterkit-pets' ) )
					),
					sprintf(
						/* translators: %s: "Removed", a count in the log. */
						esc_html__( '%s counts pets that were made drafts. Nothing is deleted.', 'shelterkit-pets' ),
						self::strong( __( 'Removed', 'shelterkit-pets' ) )
					),
					sprintf(
						/* translators: %s: "Pets → Settings", linked. */
						esc_html__( 'If syncs fail, check the public key in %s. If Sync Now stops partway through, lower Batch Size there.', 'shelterkit-pets' ),
						Petsync_Getting_Started::link( __( 'Pets → Settings', 'shelterkit-pets' ), self::settings_url() )
					),
					$days < 1 ? '' : esc_html(
						sprintf(
							/* translators: %d: number of days. */
							_n(
								'If syncs stop, a published pet that has not appeared in one for over %d day is flagged at the top of the Pets screens.',
								'If syncs stop, a published pet that has not appeared in one for over %d days is flagged at the top of the Pets screens.',
								$days,
								'shelterkit-pets'
							),
							$days
						)
					),
				),
			),
		);
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Text in bold, escaped: the name of something on the screen.
	 *
	 * @param string $text The name.
	 */
	private static function strong( string $text ): string {
		return '<strong>' . esc_html( $text ) . '</strong>';
	}

	/**
	 * What this site calls the status of pets that can be adopted.
	 */
	private static function available_name(): string {
		$term = get_term_by( 'slug', Pet_Visibility::adoptable_status(), Pet_Visibility::taxonomy() );

		return $term instanceof WP_Term ? $term->name : __( 'Available', 'shelterkit-pets' );
	}

	/**
	 * What this site calls the status Mark adopted gives, or '' when a site
	 * has none (the petsync_adopted_statuses filter can empty the list).
	 */
	private static function adopted_name(): string {
		foreach ( Pet_Visibility::adopted_statuses() as $slug ) {
			$term = get_term_by( 'slug', $slug, Pet_Visibility::taxonomy() );
			if ( $term instanceof WP_Term ) {
				return $term->name;
			}
		}

		return '';
	}

	/**
	 * Whether the site syncs from Petstablished, or once did.
	 */
	private static function uses_petstablished(): bool {
		return '' !== (string) ( Petsync_Admin::get_settings()['public_key'] ?? '' ) || Petsync_Pet_List::has_synced_pets();
	}

	/**
	 * The Statuses screen. The caller checks the user may open it.
	 */
	private static function statuses_url(): string {
		return admin_url( 'edit-tags.php?taxonomy=' . Pet_Visibility::taxonomy() . '&post_type=vcps_pet' );
	}

	/**
	 * The Petstablished section of Settings, or '' when the user cannot open it.
	 */
	private static function settings_url(): string {
		$url = Petsync_Getting_Started::page_url( Petsync_Admin::PAGE_SLUG );

		return '' === $url ? '' : $url . '#' . Petsync_Admin::PETSTABLISHED_SECTION;
	}
}
