<?php
/**
 * Kennel cards — pick pets, print cards.
 *
 * SPIKE. Enough to put a real printed card in front of shelter staff and find
 * out what is actually wanted. Deliberately missing: saved selections, per-card
 * field toggles, QR codes, and any card size beyond the three below.
 *
 * The card's design is a `kennel-card` template part, not markup in this file,
 * so it is edited in the Site Editor with the blocks and bindings the plugin
 * already has. This screen only chooses pets and lays the rendered cards out
 * for a printer.
 *
 * @package ShelterKit_Pets
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Kennel_Cards {

	/**
	 * Nonce action for the one write on this otherwise read-only screen.
	 */
	private const PREVIEW_NONCE = 'petsync_preview_pet';

	public const PAGE_SLUG  = 'petsync-kennel-cards';
	private const PART_SLUG = 'kennel-card';

	/**
	 * Post meta on an edited card design: a hash of the shipped design it
	 * started from, recorded when the edit is first saved (#189).
	 */
	public const SHIPPED_DESIGN_META = '_petsync_shipped_design';

	/**
	 * The admin-post action that restores the shipped design.
	 */
	public const RESTORE_ACTION = 'petsync_restore_card_design';

	/**
	 * The admin-post action that keeps an edited design as it is.
	 */
	public const KEEP_ACTION = 'petsync_keep_card_design';

	/**
	 * Printing kennel cards is a staff function, not a contributor one.
	 *
	 * This was `edit_posts`, which includes Contributors and Authors. The print
	 * sheet renders whatever pet IDs arrive in the query string, and while it
	 * guards the post TYPE it does not check post status — so a pet drafted by
	 * the sync (a withdrawn or adopted listing; see remove_stale_pets() and the
	 * dont_show_in_public_search mapping) could be rendered by someone with no
	 * right to read it. Editing everyone's pets is Editor and up, plus the Pet
	 * Staff role, and every one of those also holds read_private_vcps_pets, so
	 * the status question resolves itself rather than needing a second
	 * per-post check on every card.
	 *
	 * Until 3.1.0 this was `edit_others_posts`, when pets used the blog-post
	 * permissions. The pet permission is held by the same roles (see
	 * Capabilities::install()), plus Pet Staff, without opening the rest of
	 * the site to a volunteer who prints cards.
	 */
	private const CAPABILITY = \Petsync\Core\Capabilities::EDIT_OTHERS_PETS;

	/**
	 * Whether the current user can change the card design.
	 *
	 * The design is a template part, edited in the Site Editor, which WordPress
	 * opens only to users with edit_theme_options. Printing needs less, so Pet
	 * Staff print cards without being able to change them. They used to be
	 * shown Edit card design anyway, which led to WordPress's "not allowed"
	 * page, and the pet picker for the editor beside it.
	 *
	 * @since 3.2.0
	 */
	public static function can_edit_design(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * Card sizes, as CSS class plus how many fit a Letter/A4 sheet.
	 *
	 * @return array<string, array{label: string, per_sheet: int}>
	 */
	private function get_sizes(): array {
		return array(
			'index' => array(
				'label'     => __( 'Index card (4×6) — 4 per sheet', 'shelterkit-pets' ),
				'per_sheet' => 4,
			),
			'half'  => array(
				'label'     => __( 'Half page — 2 per sheet', 'shelterkit-pets' ),
				'per_sheet' => 2,
			),
			'full'  => array(
				'label'     => __( 'Full page — 1 per sheet', 'shelterkit-pets' ),
				'per_sheet' => 1,
			),
		);
	}

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . self::RESTORE_ACTION, array( $this, 'restore_design' ) );
		add_action( 'admin_post_' . self::KEEP_ACTION, array( $this, 'keep_design' ) );
	}

	// ── Whether the design is edited, and behind the shipped one (#189) ──────

	/**
	 * A fingerprint of the shipped card design, parts/kennel-card.php.
	 *
	 * Taken from the card's English markup, with translation switched off for
	 * this plugin's text. The design an edit started from is the same in every
	 * language, so changing the site's language must not make an edited
	 * design look behind.
	 *
	 * @since 3.2.0
	 */
	public static function shipped_design_hash(): string {
		$english = static fn( $translation, $text ) => $text;
		add_filter( 'gettext_shelterkit-pets', $english, PHP_INT_MAX, 2 );
		add_filter( 'gettext_with_context_shelterkit-pets', $english, PHP_INT_MAX, 2 );

		$markup = Petsync_Templates::markup( 'parts', self::PART_SLUG );

		remove_filter( 'gettext_shelterkit-pets', $english, PHP_INT_MAX );
		remove_filter( 'gettext_with_context_shelterkit-pets', $english, PHP_INT_MAX );

		return md5( str_replace( "\r\n", "\n", $markup ) );
	}

	/**
	 * Record which shipped design an edit started from, when the Site Editor
	 * first saves it. Later saves keep the record, so it says what the edit
	 * was based on, not when it was last touched.
	 *
	 * Hooked in shelterkit-pets.php, outside wp-admin: the Site Editor saves
	 * over REST.
	 *
	 * @param int     $post_id The template part's post.
	 * @param WP_Post $post    The post.
	 * @param bool    $update  Whether this updates an existing post.
	 */
	public static function note_design_origin( $post_id, $post, $update ): void {
		if ( $update || ! $post instanceof WP_Post || self::PART_SLUG !== $post->post_name ) {
			return;
		}

		update_post_meta( (int) $post_id, self::SHIPPED_DESIGN_META, self::shipped_design_hash() );
	}

	/**
	 * The edited design's post, or 0 when the shipped design is in use.
	 *
	 * @since 3.2.0
	 */
	public static function edited_design_id(): int {
		$template = self::get_card_template();

		return $template && 'custom' === $template->source ? (int) $template->wp_id : 0;
	}

	/**
	 * Where the card design stands.
	 *
	 * @since 3.2.0
	 *
	 * @return string 'shipped' when not edited; for an edited design,
	 *                'current' when it started from today's shipped design,
	 *                'behind' when the shipped design has changed since, and
	 *                'unknown' when it was edited before this was recorded.
	 */
	public static function design_state(): string {
		$id = self::edited_design_id();
		if ( ! $id ) {
			return 'shipped';
		}

		$origin = (string) get_post_meta( $id, self::SHIPPED_DESIGN_META, true );
		if ( '' === $origin ) {
			return 'unknown';
		}

		return hash_equals( self::shipped_design_hash(), $origin ) ? 'current' : 'behind';
	}

	/**
	 * Restore, or keep, for an edited design, on the pet picker: only for
	 * users who can edit the design.
	 */
	private function render_design_notice(): void {
		$state = self::can_edit_design() ? self::design_state() : 'shipped';
		if ( 'shipped' === $state ) {
			return;
		}

		$messages = array(
			'behind'  => __( 'The shipped Kennel Card design has changed since yours was edited, so your design is missing those changes.', 'shelterkit-pets' ),
			'unknown' => __( 'Your Kennel Card design was edited in the Site Editor before ShelterKit Pets recorded which version it started from, so it may be missing changes made to the shipped design since.', 'shelterkit-pets' ),
			'current' => __( 'Your Kennel Card design is edited in the Site Editor. If an update changes the shipped design, this screen and Site Health will say so.', 'shelterkit-pets' ),
		);

		$confirm = __( 'Restore the shipped Kennel Card design? Your edited design moves to the trash, and every card prints with the shipped design.', 'shelterkit-pets' );
		$action  = admin_url( 'admin-post.php' );
		?>
		<div class="<?php echo esc_attr( 'current' === $state ? 'petsync-kennel__design' : 'notice notice-warning inline petsync-kennel__design' ); ?>">
			<p><?php echo esc_html( $messages[ $state ] ); ?></p>
			<div class="petsync-kennel__design-actions">
				<form method="post" action="<?php echo esc_url( $action ); ?>" onsubmit="return window.confirm( '<?php echo esc_js( $confirm ); ?>' );">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::RESTORE_ACTION ); ?>" />
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::RESTORE_ACTION ) ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Restore the shipped design', 'shelterkit-pets' ); ?></button>
				</form>
				<?php if ( 'current' !== $state ) : ?>
					<form method="post" action="<?php echo esc_url( $action ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::KEEP_ACTION ); ?>" />
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::KEEP_ACTION ) ); ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Keep my design', 'shelterkit-pets' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * admin-post handler for "Restore the shipped design": the edited design
	 * goes to the trash, not away for good, and the shipped one is used again.
	 */
	public function restore_design(): void {
		check_admin_referer( self::RESTORE_ACTION );

		if ( ! self::can_edit_design() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the card design.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		// An edit can exist under the plugin's name and under the theme's;
		// trash each in turn until the shipped design is the one in use.
		for ( $i = 0; $i < 3; $i++ ) {
			$id = self::edited_design_id();
			if ( ! $id || ! wp_trash_post( $id ) ) {
				break;
			}
		}

		$this->back_to_kennel_cards( 'restored' );
	}

	/**
	 * admin-post handler for "Keep my design": record that the edit is
	 * meant, as of today's shipped design, so it is not flagged again until
	 * the shipped design changes.
	 */
	public function keep_design(): void {
		check_admin_referer( self::KEEP_ACTION );

		if ( ! self::can_edit_design() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the card design.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		$id = self::edited_design_id();
		if ( $id ) {
			update_post_meta( $id, self::SHIPPED_DESIGN_META, self::shipped_design_hash() );
		}

		$this->back_to_kennel_cards( 'kept' );
	}

	private function back_to_kennel_cards( string $done ): void {
		$url = add_query_arg(
			array(
				'post_type'      => 'vcps_pet',
				'page'           => self::PAGE_SLUG,
				'petsync_design' => $done,
			),
			admin_url( 'edit.php' )
		);

		// wp_safe_redirect() returns false when a wp_redirect filter cancels it,
		// which is how a test watches this without the request ending.
		if ( wp_safe_redirect( $url ) ) {
			exit;
		}
	}

	public function register_page(): void {
		add_submenu_page(
			'edit.php?post_type=vcps_pet',
			__( 'Kennel Cards', 'shelterkit-pets' ),
			__( 'Kennel Cards', 'shelterkit-pets' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function enqueue( string $hook ): void {
		if ( ! str_contains( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		// The card design is built from core blocks — wp:columns, wp:image,
		// wp:group — and their layout CSS is not loaded on an admin screen.
		// Without this the two-column card collapses into a single stack and
		// the printed sheet looks nothing like the design in the Site Editor.
		// Nothing catches this but looking: the markup is correct either way.
		wp_enqueue_style( 'wp-block-library' );

		// The accent the "Adopt me!" banner takes. Shelter Details prints it on
		// the front end and in the editor, but this is an admin screen. Not a
		// dependency of the card styles: with no accent nothing is registered.
		\ShelterKit_Profile::enqueue_accent_style();

		// The theme's styles, so a card prints the way it previewed in the Site
		// Editor (#30), kept to the cards (#163).
		wp_register_style( 'petsync-kennel-cards-theme', false, array( 'wp-block-library' ), PETSYNC_VERSION );
		wp_add_inline_style( 'petsync-kennel-cards-theme', self::theme_styles() );

		// After the theme's styles, so the card cell's own padding and
		// background win the tie with the theme's root rules.
		wp_enqueue_style(
			'petsync-kennel-cards',
			PETSYNC_URL . 'assets/css/kennel-cards.css',
			array( 'wp-block-library', 'petsync-kennel-cards-theme' ),
			PETSYNC_VERSION
		);

		wp_enqueue_script(
			'petsync-kennel-cards',
			PETSYNC_URL . 'assets/js/kennel-cards.js',
			array(),
			PETSYNC_VERSION,
			true
		);
	}

	/**
	 * The theme's global styles, kept to the card cells.
	 *
	 * The cards are drawn on an admin screen. wp_enqueue_global_styles(),
	 * used until #163, printed the theme's body, heading and link rules for the
	 * whole page, so the screen's title, form labels and Help tab took the
	 * theme's fonts and sizes.
	 *
	 * This is the CSS wp_enqueue_global_styles() printed on this screen, made
	 * by the same core calls in the same order, with every rule scoped to the
	 * card cell. The cell stands in for the page body, as the Site Editor's
	 * canvas does for a template part. Only custom properties on :root, which
	 * style nothing on their own, stay page-wide.
	 *
	 * - The same calls, not a reassembly of their parts, because what they
	 *   print differs between WordPress versions: for a classic theme without
	 *   theme.json, 6.9 prints only the base layout styles and 7.1 more.
	 * - The same order, because order decides ties: each block's theme.json
	 *   styles come after the custom CSS, on the site too, and win a tie
	 *   with it.
	 * - Each rule keeps the specificity it had page-wide, so it ties with this
	 *   plugin's card styles as before. Petsync_Scoped_CSS explains how, and
	 *   why core's own scoping does not do here.
	 * - Fluid sizes are measured against the sheet rather than the browser
	 *   window, as on paper (#155).
	 *
	 * @since 3.1.0
	 */
	public static function theme_styles(): string {
		$filter_added = ! has_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
		add_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );

		$css = wp_get_global_stylesheet();

		if ( wp_is_block_theme() ) {
			$customizer = trim( wp_get_custom_css() );
			if ( '' !== $customizer ) {
				$css .= "\n" . $customizer;
			}
			$css .= wp_get_global_stylesheet( array( 'custom-css' ) );
		}

		if ( $filter_added ) {
			remove_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
		}

		// As wp_add_global_styles_for_blocks() adds them on an admin screen.
		$tree = WP_Theme_JSON_Resolver::resolve_theme_file_uris( WP_Theme_JSON_Resolver::get_merged_data() );
		foreach ( $tree->get_styles_block_nodes() as $metadata ) {
			$css .= $tree->get_styles_for_block( $metadata );
		}

		return Petsync_Scoped_CSS::container_units( Petsync_Scoped_CSS::scope( $css, '.petsync-cards__cell' ) );
	}

	// === Screens ===

	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to print kennel cards.', 'shelterkit-pets' ) );
		}

		// Read-only screen driven by a GET form: nothing is written, so there is
		// no state for a nonce to protect. The capability check above is what
		// matters, and every value read below is sanitised at the point of use.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

		$printing = 'print' === $view;

		if ( $printing ) {
			$this->render_print_sheet();
			return;
		}

		$this->maybe_save_preview_pet();
		$this->render_selection();
	}

	/**
	 * Store which pet stands in while the card design is edited.
	 *
	 * The rest of this screen is deliberately read-only and GET-driven, so this
	 * is the one place on it that writes — and therefore the one place that
	 * needs a nonce.
	 */
	private function maybe_save_preview_pet(): void {
		// The pet stands in only in the Site Editor, so only someone who can
		// open it may choose one.
		if ( empty( $_POST['petsync_set_preview_pet'] ) || ! self::can_edit_design() ) {
			return;
		}

		check_admin_referer( self::PREVIEW_NONCE );

		// intval, not absint: absint( -17 ) is 17, a real and unrelated pet.
		// The same trap this codebase has already fixed three times.
		$pet_id = isset( $_POST['petsync_preview_pet'] )
			? (int) sanitize_text_field( wp_unslash( $_POST['petsync_preview_pet'] ) )
			: 0;

		if ( $pet_id > 0 && 'vcps_pet' === get_post_type( $pet_id ) ) {
			update_option( \Petsync\Core\Editor_Preview::OPTION, $pet_id );
		} else {
			delete_option( \Petsync\Core\Editor_Preview::OPTION );
		}
	}

	/**
	 * Prompt for the shelter's contact details, if the cards would print without.
	 *
	 * The card used to carry "Add your shelter's phone, email and address here"
	 * as its own text, so the instruction printed on every card until someone
	 * noticed — and on the live site, nobody did. A prompt belongs where the
	 * person who can act on it is standing, not on a card handed to the public.
	 *
	 * Pet Staff print cards but cannot open Shelter Details, and the screen
	 * belongs to the shared ShelterKit profile (Settings → Shelter Details
	 * since 1.5.0), so the link is to wherever it is registered, and only for
	 * someone who can open it.
	 */
	private function render_shelter_details_notice(): void {
		if ( ! class_exists( 'ShelterKit_Profile' ) || \ShelterKit_Profile::has_contact_details() ) {
			return;
		}

		$url = Petsync_Getting_Started::page_url( Petsync_Getting_Started::SHELTER_DETAILS_PAGE );
		?>
		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'These cards will print without your shelter\'s address or phone number.', 'shelterkit-pets' ); ?>
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Add your shelter details', 'shelterkit-pets' ); ?></a>
					<?php esc_html_e( '— entered once, and they appear on every card.', 'shelterkit-pets' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'An administrator can add them under Shelter Details, once, and they appear on every card.', 'shelterkit-pets' ); ?>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Choose the pet the Site Editor previews the card with.
	 *
	 * Worth being on this screen rather than in Settings: the pet you preview
	 * and the pets you print are the same list, and the reason to change it is
	 * always something you noticed on a card — a name that wraps, an animal
	 * with no photo, a fee that is blank.
	 *
	 * @param \WP_Post[] $pets Pets currently listed for printing.
	 */
	private function render_preview_picker( array $pets ): void {
		$current = \Petsync\Core\Editor_Preview::preview_pet();
		$stored  = (int) get_option( \Petsync\Core\Editor_Preview::OPTION, 0 );
		?>
		<form method="post" action="" class="petsync-kennel__preview">
			<?php wp_nonce_field( self::PREVIEW_NONCE ); ?>
			<label for="petsync_preview_pet">
				<?php esc_html_e( 'Design the card using:', 'shelterkit-pets' ); ?>
			</label>
			<select name="petsync_preview_pet" id="petsync_preview_pet">
				<option value="0">
					<?php
					printf(
						/* translators: %s: the pet chosen automatically. */
						esc_html__( 'First available pet (%s)', 'shelterkit-pets' ),
						esc_html( $current ? $current->post_title : __( 'none yet', 'shelterkit-pets' ) )
					);
					?>
				</option>
				<?php foreach ( $pets as $pet ) : ?>
					<option value="<?php echo (int) $pet->ID; ?>" <?php selected( $stored, $pet->ID ); ?>>
						<?php echo esc_html( $pet->post_title ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" name="petsync_set_preview_pet" value="1" class="button">
				<?php esc_html_e( 'Use this pet', 'shelterkit-pets' ); ?>
			</button>
			<p class="description">
				<?php esc_html_e( 'Editing the card design shows this pet\'s details, so you can see what a real card looks like. It changes nothing about what gets printed.', 'shelterkit-pets' ); ?>
				<?php esc_html_e( 'Pick an animal with a photo, a fee and health details if you want to see every field filled in.', 'shelterkit-pets' ); ?>
			</p>
		</form>
		<?php
	}

	/**
	 * Pet picker.
	 */
	private function render_selection(): void {
		// A form field named after the taxonomy's old name, not the taxonomy. Kept
		// as pet_status so bookmarked screens still work, and so WordPress does not
		// read it as the vcps_pet_status query var on this admin request.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter on a read-only screen.
		$status = isset( $_GET['pet_status'] ) ? sanitize_key( wp_unslash( $_GET['pet_status'] ) ) : 'available';

		$statuses = $this->get_status_options();
		$status   = isset( $statuses[ $status ] ) ? $status : 'available';

		$pets  = $this->get_printable_pets( $status );
		$sizes = $this->get_sizes();

		// Pets to tick already: the pet list's "Print kennel card" sends one.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen; nothing is written.
		$ticked = isset( $_GET['select'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['select'] ) ) : array();
		?>
		<div class="wrap petsync-kennel">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Kennel Cards', 'shelterkit-pets' ); ?></h1>
			<?php if ( self::can_edit_design() ) : ?>
				<a href="<?php echo esc_url( $this->get_design_edit_url() ); ?>" class="page-title-action">
					<?php esc_html_e( 'Edit card design', 'shelterkit-pets' ); ?>
				</a>
			<?php endif; ?>

			<p class="description">
				<?php
				if ( self::can_edit_design() ) {
					esc_html_e( 'Choose the pets to print. Every card uses the Kennel Card design — edit that once and all cards follow it.', 'shelterkit-pets' );
				} else {
					esc_html_e( 'Choose the pets to print. Every card uses the same design, which an administrator can change.', 'shelterkit-pets' );
				}
				?>
			</p>

			<?php
			$done = \Petsync_Helpers::query_param( 'petsync_design' );
			if ( 'restored' === $done ) {
				echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The shipped card design is back. Your edited design is in the trash.', 'shelterkit-pets' ) . '</p></div>';
			} elseif ( 'kept' === $done ) {
				echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Your card design is kept. If an update changes the shipped design, this screen and Site Health will say so.', 'shelterkit-pets' ) . '</p></div>';
			}
			?>

			<?php $this->render_shelter_details_notice(); ?>

			<?php $this->render_design_notice(); ?>

			<?php
			if ( self::can_edit_design() ) {
				$this->render_preview_picker( $pets );
			}
			?>

			<?php if ( ! self::get_card_template() ) : ?>
				<div class="notice notice-error">
					<p><?php esc_html_e( 'The Kennel Card design could not be loaded, so cards cannot be printed.', 'shelterkit-pets' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="get" action="" class="petsync-kennel__filter">
				<input type="hidden" name="post_type" value="vcps_pet" />
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<label for="petsync-status"><?php esc_html_e( 'Show', 'shelterkit-pets' ); ?></label>
				<select name="pet_status" id="petsync-status">
					<?php foreach ( $statuses as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $status ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'shelterkit-pets' ); ?></button>
			</form>

			<?php if ( ! $pets ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'No pets match that status.', 'shelterkit-pets' ); ?></p>
				</div>
				<?php return; ?>
			<?php endif; ?>

			<p class="petsync-kennel__count">
				<?php
				printf(
					/* translators: %d: number of pets available to print. */
					esc_html( _n( '%d pet', '%d pets', count( $pets ), 'shelterkit-pets' ) ),
					count( $pets )
				);
				?>
			</p>

			<form method="get" action="">
				<input type="hidden" name="post_type" value="vcps_pet" />
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<input type="hidden" name="view" value="print" />

				<p>
					<label for="petsync-card-size"><strong><?php esc_html_e( 'Card size', 'shelterkit-pets' ); ?></strong></label><br />
					<select name="size" id="petsync-card-size">
						<?php foreach ( $sizes as $key => $size ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $size['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>

				<p>
					<button type="button" class="button" data-petsync-toggle-all>
						<?php esc_html_e( 'Select all / none', 'shelterkit-pets' ); ?>
					</button>
				</p>

				<ul class="petsync-kennel__picker">
					<?php foreach ( $pets as $pet ) : ?>
						<li>
							<label>
								<input type="checkbox" name="pets[]" value="<?php echo esc_attr( (string) $pet->ID ); ?>" <?php checked( in_array( $pet->ID, $ticked, true ) ); ?> />
								<?php if ( has_post_thumbnail( $pet->ID ) ) : ?>
									<?php echo get_the_post_thumbnail( $pet->ID, array( 48, 48 ) ); ?>
								<?php else : ?>
									<span class="petsync-kennel__nophoto" aria-hidden="true"></span>
								<?php endif; ?>
								<span><?php echo esc_html( get_the_title( $pet->ID ) ); ?></span>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>

				<p class="submit">
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Print selected', 'shelterkit-pets' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Kennel Cards with one pet already ticked, for the pet list's "Print
	 * kennel card" link. Null for a user who cannot print cards, or a pet the
	 * selection does not list: it offers published pets only.
	 *
	 * @since 3.1.0
	 */
	public static function url_for( WP_Post $pet ): ?string {
		if ( 'vcps_pet' !== $pet->post_type || 'publish' !== $pet->post_status || ! current_user_can( self::CAPABILITY ) ) {
			return null;
		}

		$statuses = get_the_terms( $pet, 'vcps_pet_status' );

		return add_query_arg(
			array(
				'post_type'  => 'vcps_pet',
				'page'       => self::PAGE_SLUG,
				// The selection lists one status at a time, so open it on this pet's.
				'pet_status' => is_array( $statuses ) && $statuses ? $statuses[0]->slug : 'all',
				'select'     => array( $pet->ID ),
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * The printable sheet.
	 */
	private function render_print_sheet(): void {
		// intval rather than absint: absint takes the absolute value, so ?pets[]=-5
		// would silently resolve to pet 5 — a real, unrelated animal — instead of
		// being rejected. Same reasoning as the gallery ability's ID handling.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen; no state is changed.
		$ids = isset( $_GET['pets'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['pets'] ) ) : array();
		$ids = array_values( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen; no state is changed.
		$size  = isset( $_GET['size'] ) ? sanitize_key( wp_unslash( $_GET['size'] ) ) : 'index';
		$sizes = $this->get_sizes();
		$size  = isset( $sizes[ $size ] ) ? $size : 'index';

		$back = add_query_arg(
			array(
				'post_type' => 'vcps_pet',
				'page'      => self::PAGE_SLUG,
			),
			admin_url( 'edit.php' )
		);

		// Marks a card whose last details were left off to fit its cell; see
		// assets/js/kennel-cards.js (#155).
		$shortened = __( 'Shortened to fit', 'shelterkit-pets' );
		?>
		<div class="wrap petsync-kennel petsync-kennel--print" data-petsync-shortened="<?php echo esc_attr( $shortened ); ?>">
			<p class="petsync-kennel__toolbar">
				<a href="<?php echo esc_url( $back ); ?>" class="button"><?php esc_html_e( '← Choose different pets', 'shelterkit-pets' ); ?></a>
				<button type="button" class="button button-primary" onclick="window.print()"><?php esc_html_e( 'Print', 'shelterkit-pets' ); ?></button>
			</p>

			<?php
			/*
			 * Admin notices are moved by wp-admin/js/common.js, which looks for
			 * `.wp-header-end` and falls back to the first heading inside `.wrap`.
			 * This screen has no <h1>, so the first heading it found was a PET'S
			 * NAME — and the shelter's "some pets may no longer be available"
			 * notice was inserted inside that pet's card, pushing the card's own
			 * content past the bottom of the cell where it was clipped.
			 *
			 * The marker gives the notices somewhere to land. They are hidden in
			 * @media print regardless; this is about the on-screen preview, which
			 * is only useful while it shows what will actually print.
			 */
			?>
			<hr class="wp-header-end" />

			<?php if ( ! $ids ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'No pets were selected.', 'shelterkit-pets' ); ?></p></div>
				<?php return; ?>
			<?php endif; ?>

			<?php // Shown by assets/js/kennel-cards.js when a card is shortened. ?>
			<div class="notice notice-warning petsync-kennel__shortened" hidden>
				<p>
					<?php
					printf(
						/* translators: %s: the label on a kennel card that was shortened to fit, "Shortened to fit". */
						esc_html__( 'Some cards have more details than fit at this size, so their last rows are left off. They are marked “%s” below. A larger size prints them in full.', 'shelterkit-pets' ),
						esc_html( $shortened )
					);
					?>
				</p>
			</div>

			<?php
			// Guard the post type here rather than trusting the query string —
			// the IDs arrive from a GET parameter.
			$printable = array_values(
				array_filter( $ids, static fn( int $id ): bool => 'vcps_pet' === get_post_type( $id ) )
			);

			$per_sheet = max( 1, (int) ( $sizes[ $size ]['per_sheet'] ?? 4 ) );

			// Chunked into explicit pages rather than left as one long grid.
			// On screen each chunk is drawn at real paper size, so the preview
			// shows exactly where the sheets divide and how much room a card
			// actually has — the difference between the two was what hid the
			// clipped photos and footers until someone opened the print dialog.
			// In print each chunk simply breaks after itself, which makes
			// pagination deterministic instead of something the browser infers.
			foreach ( array_chunk( $printable, $per_sheet ) as $sheet ) :
				?>
				<div class="petsync-cards__page">
					<div class="petsync-cards petsync-cards--<?php echo esc_attr( $size ); ?>">
						<?php
						foreach ( $sheet as $id ) {
							echo '<div class="petsync-cards__cell">';
							// The card template's blocks, rendered by do_blocks(), each
							// escaping its own output, as a page's content is.
							echo $this->render_card( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks; see above.
							echo '</div>';
						}
						?>
					</div>
				</div>
				<?php
			endforeach;
			?>
		</div>
		<?php
	}

	// === Rendering ===

	/**
	 * Render one pet through the kennel-card template part.
	 *
	 * The bindings source falls back to get_the_ID(), so establishing the post
	 * context is all that is needed for every bound field to resolve.
	 *
	 * @param int $pet_id Pet post ID.
	 * @return string Rendered HTML.
	 */
	private function render_card( int $pet_id ): string {
		$template = self::get_card_template();

		if ( ! $template || '' === trim( (string) $template->content ) ) {
			return '';
		}

		global $post;
		$original = $post;

		$post = get_post( $pet_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		setup_postdata( $post );

		$html = self::container_units( do_blocks( $template->content ) );

		// Restore whatever the caller had, rather than whatever the main query
		// holds. wp_reset_postdata() re-reads $wp_query, so calling it after
		// putting $post back would discard the restore any time the two differ
		// — which is exactly the situation inside a secondary loop.
		$post = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring.

		if ( $original instanceof WP_Post ) {
			// Also restores $authordata, $pages and friends, which
			// setup_postdata() set on the way in.
			setup_postdata( $original );
		} else {
			wp_reset_postdata();
		}

		return $html;
	}

	/**
	 * The card's inline styles, with fluid sizes measured against the sheet
	 * rather than the browser window, as theme_styles() does for the theme's
	 * (#155). A font size set on a block in the Site Editor is a clamp() of vw,
	 * printed in the block's style attribute.
	 */
	private static function container_units( string $html ): string {
		if ( ! str_contains( $html, 'vw' ) ) {
			return $html;
		}

		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$style = $tags->get_attribute( 'style' );
			if ( is_string( $style ) && str_contains( $style, 'vw' ) ) {
				$tags->set_attribute( 'style', Petsync_Scoped_CSS::container_units( $style ) );
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * The kennel-card part, preferring a Site Editor customization.
	 *
	 * Uses the plural API because that is what Petsync_Templates filters,
	 * and its handler already resolves a user's edit before falling back to the
	 * file shipped with the plugin.
	 *
	 * @return WP_Block_Template|null
	 */
	private static function get_card_template(): ?WP_Block_Template {
		$found = get_block_templates( array( 'slug__in' => array( self::PART_SLUG ) ), 'wp_template_part' );

		foreach ( $found as $template ) {
			if ( self::PART_SLUG === $template->slug ) {
				return $template;
			}
		}

		return null;
	}

	/**
	 * Deep link into the Site Editor, on the card design itself.
	 *
	 * Drops the user straight into the editing canvas rather than the Site
	 * Editor's browsing UI, which is the whole reason a dedicated screen can
	 * use template parts without the Site Editor being in the way.
	 *
	 * @return string Admin URL.
	 */
	private function get_design_edit_url(): string {
		$template = self::get_card_template();
		$id       = $template->id ?? ( get_stylesheet() . '//' . self::PART_SLUG );

		return add_query_arg(
			array(
				'postType' => 'wp_template_part',
				'postId'   => rawurlencode( $id ),
				'canvas'   => 'edit',
			),
			admin_url( 'site-editor.php' )
		);
	}

	/**
	 * Pets worth offering to print.
	 *
	 * Defaults to whatever the archive considers current, because a kennel card
	 * is for an animal presently in a kennel — printing the whole history is
	 * never what anyone wants, and with a few hundred pets an unfiltered list
	 * is unusable.
	 *
	 * @param string $status Status term slug, or 'all'.
	 * @return WP_Post[]
	 */
	private function get_printable_pets( string $status = 'available' ): array {
		$args = array(
			'post_type'      => 'vcps_pet',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( 'all' !== $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- an admin screen filtering by status.
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'vcps_pet_status',
					'field'    => 'slug',
					'terms'    => array( $status ),
				),
			);
		}

		return get_posts( $args );
	}

	/**
	 * Status terms actually in use, for the filter.
	 *
	 * @return array<string, string> Slug => label.
	 */
	private function get_status_options(): array {
		$options = array( 'all' => __( 'All statuses', 'shelterkit-pets' ) );

		$terms = get_terms(
			array(
				'taxonomy'   => 'vcps_pet_status',
				'hide_empty' => true,
			)
		);

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->slug ] = sprintf( '%s (%d)', $term->name, $term->count );
			}
		}

		return $options;
	}
}
