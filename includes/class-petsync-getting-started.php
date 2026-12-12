<?php
/**
 * What to do first, on the plugin's own screens.
 *
 * A new site's Pets list is an empty table that says "No pets found", and
 * nothing says what comes next: that the shelter's details belong on the
 * cards, that a spreadsheet or Petstablished can fill the list, that the pets
 * need a link from the site before anyone sees them. Until the first pet
 * exists, the empty table is replaced with those steps, each linked to its
 * screen and ticked once it is done. Every plugin screen also gets them as a
 * Help tab, with the support forum alongside.
 *
 * Once there is a pet, the steps still to do move to a "Next steps" box above
 * the list, so an admin who tries the plugin with one pet does not lose them
 * at that moment. It goes away by itself once the shelter's details are in
 * and visitors can find the pets, or when the user dismisses it (#188).
 *
 * A step is ticked from what the site already holds. Only two things here
 * write anything, and only when asked: "Create an Adoptable Pets page" makes a
 * draft page from the pattern (#187), and dismissing the box is saved for
 * that user. Nothing shows outside the plugin's screens.
 *
 * A step whose screen the current user cannot open is named, not linked.
 *
 * @package ShelterKit_Pets
 * @since   3.1.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Getting_Started {

	private const HANDLE = 'petsync-getting-started';

	private const HELP_TAB = 'shelterkit-pets-getting-started';

	public const FORUM_URL = 'https://wordpress.org/support/plugin/shelterkit-pets/';

	/**
	 * The Shelter Details screen's slug. The screen belongs to the shared
	 * ShelterKit_Profile, and whichever ShelterKit plugin carries the newest
	 * copy hosts it, so it is not always under Pets: menu_page_url() finds it
	 * wherever it is.
	 */
	public const SHELTER_DETAILS_PAGE = 'shelterkit-profile';

	private const LISTING_BLOCK = 'petsync/pet-listing-grid';

	/**
	 * The admin-post action that makes a draft pets page.
	 */
	public const CREATE_PAGE_ACTION = 'petsync_create_pets_page';

	/**
	 * The admin-post action that dismisses the next-steps box.
	 */
	public const DISMISS_ACTION = 'petsync_dismiss_next_steps';

	/**
	 * User meta: set once the user has dismissed the next-steps box.
	 * uninstall.php deletes it.
	 */
	public const DISMISSED_META = 'petsync_next_steps_dismissed';

	/**
	 * The pattern the pets page is made from (#187).
	 */
	private const PETS_PAGE_PATTERN = 'adoptable-pets-page';

	/**
	 * The forms the printed buttons submit, printed once in the admin footer.
	 *
	 * The checklist sits inside the list table's own form, and a form cannot
	 * hold another, so each button names its form with the form attribute.
	 *
	 * @var array<string, true>
	 */
	private array $forms = array();

	/**
	 * The next-steps box's steps for this request, once worked out: an empty
	 * list when the box is not shown.
	 *
	 * @var list<array<string, mixed>>|null
	 */
	private ?array $next_steps = null;

	public function __construct() {
		add_action( 'current_screen', array( $this, 'add_help' ) );
		add_action( 'manage_posts_extra_tablenav', array( $this, 'print_checklist' ) );
		add_action( 'admin_notices', array( $this, 'print_next_steps' ) );
		add_action( 'admin_footer', array( $this, 'print_forms' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_post_' . self::CREATE_PAGE_ACTION, array( $this, 'create_pets_page' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'dismiss_next_steps' ) );
	}

	/**
	 * Whether the site has a pet in any status, trashed ones included.
	 *
	 * An auto-draft is not a pet: WordPress makes one whenever Add New is
	 * opened, and discards it unsaved.
	 */
	public static function site_has_pets(): bool {
		$counts = (array) wp_count_posts( 'vcps_pet' );
		unset( $counts['auto-draft'] );

		return array_sum( array_map( 'intval', $counts ) ) > 0;
	}

	/**
	 * The screen a user can open, or '' if they cannot.
	 *
	 * menu_page_url() knows a page only once it is registered for the current
	 * user, which WordPress does only when they have its capability: so a
	 * page someone may not open has no address to link to.
	 *
	 * @param string $slug A page added with add_submenu_page().
	 */
	public static function page_url( string $slug ): string {
		return function_exists( 'menu_page_url' ) ? html_entity_decode( menu_page_url( $slug, false ) ) : '';
	}

	/**
	 * The steps, in order.
	 *
	 * `done` is null when not asked for: the Help tab lists the steps without
	 * checking them, since it is on every plugin screen and checking whether
	 * the pets are shown on the site searches published content.
	 *
	 * `action` is a button that does the step, or '' for none, and is offered
	 * only when checking. `can` says whether the user can open any screen the
	 * step needs.
	 *
	 * @param bool $check Whether to check which steps are done.
	 * @return list<array{id: string, title: string, html: string, done: bool|null, action: string, can: bool}>
	 *         `html` and `action` are escaped, ready to print.
	 */
	public static function steps( bool $check = true ): array {
		return array(
			self::shelter_details_step( $check ),
			self::add_pets_step( $check ),
			self::show_pets_step( $check ),
			self::kennel_cards_step( $check ),
		);
	}

	private static function shelter_details_step( bool $check ): array {
		$url = self::page_url( self::SHELTER_DETAILS_PAGE );

		$html = sprintf(
			/* translators: %s: "Shelter Details", the screen they are entered on; a link when the user can open it. */
			esc_html__( 'Your address, phone number and email go on every kennel card, and tell search engines where your animals are. Enter them once, in %s.', 'shelterkit-pets' ),
			self::link( __( 'Shelter Details', 'shelterkit-pets' ), $url )
		);

		return array(
			'id'     => 'shelter-details',
			'title'  => __( 'Enter your shelter\'s details', 'shelterkit-pets' ),
			'html'   => $html . self::ask_an_administrator( '' === $url ),
			'done'   => $check ? class_exists( 'ShelterKit_Profile' ) && ShelterKit_Profile::has_contact_details() : null,
			'action' => '',
			'can'    => '' !== $url,
		);
	}

	private static function add_pets_step( bool $check ): array {
		$type    = get_post_type_object( 'vcps_pet' );
		$add_new = $type && current_user_can( $type->cap->create_posts ) ? admin_url( 'post-new.php?post_type=vcps_pet' ) : '';
		$import  = self::page_url( \Petsync\Import\Admin::PAGE_SLUG );
		$sync    = self::page_url( Petsync_Admin::PAGE_SLUG );
		$sync    = '' === $sync ? '' : $sync . '#' . Petsync_Admin::PETSTABLISHED_SECTION;

		$html = sprintf(
			/* translators: 1: "Pets → Add New Pet", 2: "Pets → Import", 3: "Pets → Settings"; each a link when the user can open it. */
			esc_html__( 'Enter them one at a time (%1$s), from a spreadsheet (%2$s), or from Petstablished (%3$s), which then keeps them up to date.', 'shelterkit-pets' ),
			self::link( __( 'Pets → Add New Pet', 'shelterkit-pets' ), $add_new ),
			self::link( __( 'Pets → Import', 'shelterkit-pets' ), $import ),
			self::link( __( 'Pets → Settings', 'shelterkit-pets' ), $sync )
		);

		return array(
			'id'     => 'add-pets',
			'title'  => __( 'Add your animals', 'shelterkit-pets' ),
			'html'   => $html . self::ask_an_administrator( '' === $add_new . $import . $sync ),
			'done'   => $check ? self::site_has_pets() : null,
			'action' => '',
			'can'    => '' !== $add_new . $import . $sync,
		);
	}

	private static function show_pets_step( bool $check ): array {
		$archive = get_post_type_archive_link( 'vcps_pet' );
		$page    = current_user_can( 'edit_pages' ) ? admin_url( 'post-new.php?post_type=page' ) : '';

		if ( wp_is_block_theme() ) {
			$navigation = current_user_can( 'edit_theme_options' ) ? admin_url( 'site-editor.php?p=%2Fnavigation' ) : '';
			$where      = __( 'Appearance → Editor → Navigation', 'shelterkit-pets' );
		} else {
			$navigation = current_user_can( 'edit_theme_options' ) && current_theme_supports( 'menus' ) ? admin_url( 'nav-menus.php' ) : '';
			$where      = __( 'Appearance → Menus', 'shelterkit-pets' );
		}

		$block = self::link( __( 'Pages → Add New Page', 'shelterkit-pets' ), $page );

		if ( $archive && wp_is_block_theme() ) {
			$html = sprintf(
				/* translators: 1: the address of the pets page, linked; 2: where the site's navigation is edited; 3: "Pages → Add New Page". 2 and 3 are links when the user can open them. */
				esc_html__( 'Your pets have a page of their own, at %1$s. Link it from your site\'s navigation (%2$s), or add the Pet Listing Grid block to a page (%3$s).', 'shelterkit-pets' ),
				self::link( wp_make_link_relative( $archive ), $archive ),
				self::link( $where, $navigation ),
				$block
			);
		} elseif ( $archive ) {
			// A classic theme shows the pets archive as a plain list of posts,
			// so it is not offered; the grid on a page works on any theme.
			$html = sprintf(
				/* translators: 1: "Pages → Add New Page"; 2: where the site's menus are edited. Both are links when the user can open them. */
				esc_html__( 'Add the Pet Listing Grid block to a page (%1$s), then link that page from your site\'s menu (%2$s).', 'shelterkit-pets' ),
				$block,
				self::link( $where, $navigation )
			) . ' ' . esc_html__( 'Your theme is a classic theme, so a pet\'s own page shows only its description. A block theme shows the full pet page.', 'shelterkit-pets' );
		} else {
			$html = sprintf(
				/* translators: %s: "Pages → Add New Page", a link when the user can open it. */
				esc_html__( 'Add the Pet Listing Grid block to a page (%s).', 'shelterkit-pets' ),
				$block
			);
		}

		$done = $check ? self::pets_are_shown() : null;

		return array(
			'id'     => 'show-pets',
			'title'  => __( 'Show them on your site', 'shelterkit-pets' ),
			'html'   => $html . self::ask_an_administrator( '' === $navigation . $page ),
			'done'   => $done,
			'action' => false === $done && '' !== $page ? self::pets_page_action() : '',
			'can'    => '' !== $navigation . $page,
		);
	}

	/**
	 * The button that makes the pets page, or a link to the draft one already
	 * made, so a second click does not make a second page.
	 *
	 * @return string Escaped HTML.
	 */
	private static function pets_page_action(): string {
		$draft = self::draft_pets_page();
		if ( $draft ) {
			return sprintf(
				'<a class="button" href="%s">%s</a>',
				esc_url( (string) get_edit_post_link( $draft, 'raw' ) ),
				esc_html__( 'Continue your draft pets page', 'shelterkit-pets' )
			);
		}

		return sprintf(
			'<button type="submit" class="button button-primary" form="%s">%s</button> <span class="description">%s</span>',
			esc_attr( self::CREATE_PAGE_ACTION ),
			esc_html__( 'Create an Adoptable Pets page', 'shelterkit-pets' ),
			wp_is_block_theme()
				? esc_html__( 'A draft page with your pets, their filters, favorites and comparison, ready to publish.', 'shelterkit-pets' )
				// The comparison opens on the pets archive, which a classic theme shows as a plain list.
				: esc_html__( 'A draft page with your pets, their filters and favorites, ready to publish.', 'shelterkit-pets' )
		);
	}

	/**
	 * A draft page holding the Pet Listing Grid that the user can edit, or 0.
	 */
	public static function draft_pets_page(): int {
		$drafts = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'draft',
				's'                      => '<!-- wp:' . self::LISTING_BLOCK,
				'sentence'               => true,
				'search_columns'         => array( 'post_content' ),
				'fields'                 => 'ids',
				'posts_per_page'         => 5,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $drafts as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Never ticked: printing happens in the browser, so the site cannot know
	 * it happened. Once a pet is published, the step offers a test card: Kennel
	 * Cards with the newest pet ticked, as the pet list's own link opens it.
	 */
	private static function kennel_cards_step( bool $check ): array {
		$url = self::page_url( Petsync_Kennel_Cards::PAGE_SLUG );

		$html = sprintf(
			/* translators: %s: "Pets → Kennel Cards", a link when the user can open it. */
			esc_html__( 'Choose the animals and a size, and print cards for their kennels from the same records as the website (%s).', 'shelterkit-pets' ),
			self::link( __( 'Pets → Kennel Cards', 'shelterkit-pets' ), $url )
		);

		$action = '';
		if ( $check && '' !== $url ) {
			$newest = get_posts(
				array(
					'post_type'              => 'vcps_pet',
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'update_post_meta_cache' => false,
				)
			);
			$print  = $newest ? Petsync_Kennel_Cards::url_for( $newest[0] ) : null;
			if ( null !== $print ) {
				$action = sprintf(
					'<a class="button" href="%s">%s</a>',
					esc_url( $print ),
					esc_html__( 'Print a test card', 'shelterkit-pets' )
				);
			}
		}

		return array(
			'id'     => 'kennel-cards',
			'title'  => __( 'Print kennel cards', 'shelterkit-pets' ),
			'html'   => $html . self::ask_an_administrator( '' === $url ),
			'done'   => $check ? false : null,
			'action' => $action,
			'can'    => '' !== $url,
		);
	}

	/**
	 * Whether visitors can find the pets: the Pet Listing Grid block on
	 * something published, or a link to the pets page in the navigation.
	 *
	 * Read-only. Run on the Pets list only: while the site has no pets, and
	 * then until this and the shelter's details are done or the user dismisses
	 * the next steps. Templates of every installed theme are searched, not
	 * only the active one's; a link left in a theme switched away from is rare
	 * enough not to be worth a join.
	 */
	public static function pets_are_shown(): bool {
		$viewable = array_values(
			array_diff(
				get_post_types( array( 'public' => true ) ),
				array( 'vcps_pet', 'attachment' )
			)
		);

		if ( self::published_content_contains( '<!-- wp:' . self::LISTING_BLOCK, $viewable ) ) {
			return true;
		}

		$archive = get_post_type_archive_link( 'vcps_pet' );
		if ( ! $archive ) {
			return false;
		}

		// Relative, so an absolute link and a relative one both match, and
		// without the trailing slash, which a typed link may leave off.
		$link = untrailingslashit( wp_make_link_relative( $archive ) );
		if ( '' === $link ) {
			return false;
		}

		// A navigation block keeps its links in a wp_navigation post, or in the
		// template part or template it sits in once that is edited.
		if ( self::published_content_contains( $link, array_merge( $viewable, array( 'wp_navigation', 'wp_template_part', 'wp_template' ) ) ) ) {
			return true;
		}

		// A classic menu: the pets page picked from the Pets box in
		// Appearance → Menus, or a custom link to it.
		$items = get_posts(
			array(
				'post_type'              => 'nav_menu_item',
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed lookup, on an empty Pets list only.
					'relation' => 'OR',
					array(
						'relation' => 'AND',
						array(
							'key'   => '_menu_item_type',
							'value' => 'post_type_archive',
						),
						array(
							'key'   => '_menu_item_object',
							'value' => 'vcps_pet',
						),
					),
					array(
						'key'     => '_menu_item_url',
						'value'   => $link,
						'compare' => 'LIKE',
					),
				),
			)
		);

		return (bool) $items;
	}

	/**
	 * Whether anything published, of the given types, contains the text.
	 *
	 * @param string   $text       Text to find.
	 * @param string[] $post_types Post types to search.
	 */
	private static function published_content_contains( string $text, array $post_types ): bool {
		if ( ! $post_types ) {
			return false;
		}

		$found = get_posts(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				's'                      => $text,
				'sentence'               => true,
				'search_columns'         => array( 'post_content' ),
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return (bool) $found;
	}

	/**
	 * A link to a screen, or its name when the user cannot open it.
	 *
	 * Petsync_Help builds its tabs with it too.
	 *
	 * @param string $text Link text.
	 * @param string $url  Address, or '' for none.
	 * @return string Escaped HTML.
	 */
	public static function link( string $text, string $url ): string {
		if ( '' === $url ) {
			return esc_html( $text );
		}

		return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $text ) );
	}

	private static function ask_an_administrator( bool $cannot ): string {
		return $cannot ? ' ' . esc_html__( 'An administrator can do this.', 'shelterkit-pets' ) : '';
	}

	/**
	 * What the step markup may contain, for wp_kses() where it is printed.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_html(): array {
		return array(
			'a' => array( 'href' => true ),
		);
	}

	/**
	 * What a step's action may contain.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_action_html(): array {
		return array(
			'a'      => array(
				'href'  => true,
				'class' => true,
			),
			'button' => array(
				'type'  => true,
				'class' => true,
				'form'  => true,
			),
			'span'   => array( 'class' => true ),
		);
	}

	/**
	 * The steps as a list, each with its tick and its action.
	 *
	 * @param list<array<string, mixed>> $steps From steps().
	 */
	private function print_steps( array $steps ): void {
		?>
		<ol class="petsync-getting-started__steps">
			<?php foreach ( $steps as $step ) : ?>
				<li class="petsync-getting-started__step<?php echo $step['done'] ? ' is-done' : ''; ?>">
					<h3 class="petsync-getting-started__title">
						<?php echo esc_html( $step['title'] ); ?>
						<?php if ( $step['done'] ) : ?>
							<span class="petsync-getting-started__done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Done', 'shelterkit-pets' ); ?></span>
						<?php endif; ?>
					</h3>
					<p><?php echo wp_kses( $step['html'], self::allowed_html() ); ?></p>
					<?php if ( '' !== $step['action'] ) : ?>
						<p class="petsync-getting-started__action"><?php echo wp_kses( $step['action'], self::allowed_action_html() ); ?></p>
						<?php
						if ( str_contains( $step['action'], 'form="' . self::CREATE_PAGE_ACTION . '"' ) ) {
							$this->forms[ self::CREATE_PAGE_ACTION ] = true;
						}
						?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	// ── The empty Pets list ──────────────────────────────────────────────────

	/**
	 * Whether this request is the Pets list on a site without pets.
	 */
	private static function is_empty_pets_list(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'edit-vcps_pet' === $screen->id && ! self::site_has_pets();
	}

	/**
	 * The checklist, in the navigation above the list table. getting-started.css
	 * hides the rest of that navigation and the table: an empty table says
	 * nothing the checklist does not.
	 *
	 * Above, not below, because WordPress leaves out the navigation below an
	 * empty table altogether.
	 *
	 * @param string $which Which table navigation: 'top' or 'bottom'.
	 */
	public function print_checklist( $which ): void {
		if ( 'top' !== $which || ! self::is_empty_pets_list() ) {
			return;
		}

		?>
		<div class="petsync-getting-started">
			<h2><?php esc_html_e( 'Get started with ShelterKit Pets', 'shelterkit-pets' ); ?></h2>
			<p><?php esc_html_e( 'There are no pets here yet. These steps get your animals onto your website. Once the first pet is added, the steps still to do stay above the list until they are done.', 'shelterkit-pets' ); ?></p>
			<?php $this->print_steps( self::steps() ); ?>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: "support forum", linked. */
						esc_html__( 'Questions? Ask in the %s.', 'shelterkit-pets' ),
						self::link( __( 'support forum', 'shelterkit-pets' ), self::FORUM_URL )
					),
					self::allowed_html()
				);
				?>
			</p>
		</div>
		<?php
	}

	// ── Next steps, once there are pets ──────────────────────────────────────

	/**
	 * The steps for the next-steps box, or an empty list when it is not shown.
	 *
	 * Shown on the Pets list once the site has a pet, to a user who has not
	 * dismissed it and who can still do one of the two steps that matter
	 * before visitors see the pets: the shelter's details, and a way to find
	 * the pets. Kennel cards alone do not keep it: that step is never ticked.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function next_steps(): array {
		if ( null !== $this->next_steps ) {
			return $this->next_steps;
		}

		$this->next_steps = array();

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-vcps_pet' !== $screen->id
			|| get_user_meta( get_current_user_id(), self::DISMISSED_META, true )
			|| ! self::site_has_pets()
		) {
			return $this->next_steps;
		}

		$steps = self::steps();
		foreach ( $steps as $step ) {
			if ( in_array( $step['id'], array( 'shelter-details', 'show-pets' ), true ) && ! $step['done'] && $step['can'] ) {
				$this->next_steps = $steps;
				break;
			}
		}

		return $this->next_steps;
	}

	/**
	 * The next-steps box, as a notice, which WordPress places below the
	 * screen's heading. Its close button is a form, so the choice is kept.
	 */
	public function print_next_steps(): void {
		$steps = $this->next_steps();
		if ( ! $steps ) {
			return;
		}

		$this->forms[ self::DISMISS_ACTION ] = true;
		?>
		<div class="notice petsync-getting-started petsync-next-steps">
			<h2><?php esc_html_e( 'Next steps', 'shelterkit-pets' ); ?></h2>
			<p><?php esc_html_e( 'Your pets are in. These steps get them in front of adopters. This box goes away once your shelter\'s details are in and visitors can find your pets. The steps are also in the Help tab at the top of each Pets screen.', 'shelterkit-pets' ); ?></p>
			<?php $this->print_steps( $steps ); ?>
			<button type="submit" class="notice-dismiss" form="<?php echo esc_attr( self::DISMISS_ACTION ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'Dismiss the next steps', 'shelterkit-pets' ); ?></span>
			</button>
		</div>
		<?php
	}

	/**
	 * The forms the printed buttons submit, outside the list table's form.
	 */
	public function print_forms(): void {
		foreach ( array_keys( $this->forms ) as $action ) {
			?>
			<form id="<?php echo esc_attr( $action ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
				<?php // By hand, not wp_nonce_field(): its ids would repeat the list table form's. ?>
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>" />
				<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( remove_query_arg( '_wp_http_referer' ) ); ?>" />
			</form>
			<?php
		}
	}

	/**
	 * admin-post handler for "Create an Adoptable Pets page": a draft page
	 * from the pattern, opened in the editor.
	 */
	public function create_pets_page(): void {
		check_admin_referer( self::CREATE_PAGE_ACTION );

		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to create pages.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Adoptable Pets', 'shelterkit-pets' ),
				// wp_insert_post() unslashes what it is given.
				'post_content' => wp_slash( self::pets_page_content() ),
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			wp_die( esc_html( $page_id->get_error_message() ), '', array( 'response' => 500 ) );
		}

		// wp_safe_redirect() returns false when a wp_redirect filter cancels it,
		// which is how a test watches this without the request ending.
		if ( wp_safe_redirect( (string) get_edit_post_link( $page_id, 'raw' ) ) ) {
			exit;
		}
	}

	/**
	 * The pets page's blocks: the pattern's, or the grid alone if something
	 * has unregistered the pattern.
	 */
	public static function pets_page_content(): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( Petsync_Patterns::PREFIX . self::PETS_PAGE_PATTERN );

		return is_array( $pattern ) && ! empty( $pattern['content'] )
			? (string) $pattern['content']
			: '<!-- wp:' . self::LISTING_BLOCK . ' /-->';
	}

	/**
	 * admin-post handler for the next-steps box's close button.
	 */
	public function dismiss_next_steps(): void {
		check_admin_referer( self::DISMISS_ACTION );

		$type = get_post_type_object( 'vcps_pet' );
		if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );

		$back = wp_get_referer();
		if ( wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=vcps_pet' ) ) ) {
			exit;
		}
	}

	/**
	 * Marks the empty Pets list, which getting-started.css replaces with the
	 * checklist.
	 *
	 * @param string $classes Space-separated classes.
	 */
	public function body_class( $classes ): string {
		return self::is_empty_pets_list() ? $classes . ' petsync-no-pets' : (string) $classes;
	}

	public function enqueue( string $hook ): void {
		if ( 'edit.php' !== $hook || ! ( self::is_empty_pets_list() || $this->next_steps() ) ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, PETSYNC_URL . 'assets/css/getting-started.css', array(), PETSYNC_VERSION );
	}

	// ── Help tab ─────────────────────────────────────────────────────────────

	/**
	 * The steps as a Help tab, and the support forum beside it, on every screen
	 * of the plugin: the Pets list, the pet and taxonomy screens, and its own
	 * pages under Pets.
	 *
	 * @param WP_Screen $screen The screen being loaded.
	 */
	public function add_help( $screen ): void {
		if ( ! $screen instanceof WP_Screen
			|| ! ( 'vcps_pet' === $screen->post_type || str_starts_with( (string) $screen->id, 'vcps_pet_page_' ) )
		) {
			return;
		}

		$items = '';
		foreach ( self::steps( false ) as $step ) {
			$items .= sprintf( '<li><strong>%s.</strong> %s</li>', esc_html( $step['title'] ), $step['html'] );
		}

		$screen->add_help_tab(
			array(
				'id'      => self::HELP_TAB,
				'title'   => __( 'Getting started', 'shelterkit-pets' ),
				'content' => '<p>' . esc_html__( 'Four steps get your animals from here onto your website and their kennels:', 'shelterkit-pets' ) . '</p><ol>' . $items . '</ol>',
			)
		);

		// A screen another plugin has already given a sidebar keeps it.
		if ( '' === $screen->get_help_sidebar() ) {
			$screen->set_help_sidebar(
				'<p><strong>' . esc_html__( 'For more help:', 'shelterkit-pets' ) . '</strong></p>'
				. '<p>' . self::link( __( 'Support forum', 'shelterkit-pets' ), self::FORUM_URL ) . '</p>'
			);
		}
	}
}
