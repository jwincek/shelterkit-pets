<?php
/**
 * A short "What's new" notice on the Pets screens after an update that
 * changes how people work (#191).
 *
 * Most releases add no note, and then nothing is shown. A note names the
 * version that brought the change and who it concerns, by capability, so
 * Pet Staff hear only about their own work. The notice appears:
 *
 *  - only on the Pets screens, never site-wide, and not in the block editor,
 *    which does not show these notices;
 *  - only after an update: a new install records its first version, and
 *    notes from that version or earlier are never shown there, so the
 *    getting-started checklist has a new site to itself;
 *  - only to users who were registered before the site took the update; a
 *    volunteer added later starts with the Help tabs, not with news;
 *  - until the user dismisses it, which is kept per user as the version they
 *    dismissed, so a note never comes back.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

class Petsync_Whats_New {

	/**
	 * Site option: which version the site first ran, if it was installed new
	 * from 3.2.0 on (`installed`), the version it runs now (`current`), and
	 * when it first ran that one (`updated`, a Unix time).
	 */
	public const OPTION = 'petsync_versions';

	/**
	 * User meta: the plugin version that was current when the user last
	 * dismissed the notice.
	 */
	public const DISMISSED_META = 'petsync_whats_new_dismissed';

	/**
	 * The admin-post action of the notice's close button.
	 */
	public const DISMISS_ACTION = 'petsync_dismiss_whats_new';

	/**
	 * Where "Read the changelog" goes until the guide has release pages (#185).
	 */
	private const CHANGELOG_URL = 'https://wordpress.org/plugins/shelterkit-pets/#developers';

	/**
	 * The version this instance treats as current. PETSYNC_VERSION, except in
	 * tests, which need a version that has notes.
	 */
	private string $version;

	/**
	 * The notes for this request's user and screen, once worked out.
	 *
	 * @var list<string>|null
	 */
	private ?array $texts = null;

	/**
	 * Whether the notice was printed, so the footer prints its form.
	 */
	private bool $printed = false;

	public function __construct( ?string $version = null ) {
		$this->version = $version ?? PETSYNC_VERSION;

		add_action( 'admin_init', array( $this, 'note_version' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'print_notice' ) );
		add_action( 'admin_footer', array( $this, 'print_form' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'dismiss' ) );
	}

	/**
	 * The notes, newest version first. Add one only when a release changes how
	 * someone works or adds something they would not find by themselves.
	 * One or two sentences, in the words of the screens they name.
	 *
	 * A note keyed to a version newer than the plugin's is not shown, so a
	 * note can land with its feature, before the release is numbered.
	 *
	 * @return list<array{version: string, capability: string, text: string}>
	 */
	public static function notes(): array {
		return array(
			array(
				'version'    => '3.5.0',
				'capability' => 'manage_options',
				'text'       => __( 'The search engines setting has moved to Settings → Shelter Details, and stays on if it was. Shelter Details also takes your shelter\'s social media profiles now, for the Social Icons block.', 'shelterkit-pets' ),
			),
			array(
				'version'    => '3.3.0',
				'capability' => 'manage_options',
				'text'       => __( 'Shelter Details has moved to Settings → Shelter Details, where every ShelterKit plugin finds it. It now has a Brand color for the buttons and highlights in pet blocks.', 'shelterkit-pets' ),
			),
			array(
				'version'    => '3.3.0',
				'capability' => 'edit_pages',
				'text'       => __( 'Pet blocks now have an Accent color and a font size on their Styles tab, and the new Shelter patterns show your shelter\'s address and phone anywhere on the site.', 'shelterkit-pets' ),
			),
			array(
				'version'    => '3.2.0',
				'capability' => \Petsync\Core\Capabilities::EDIT_PETS,
				'text'       => __( 'Every Pets screen now has its own Help tab, at the top right, explaining what the screen is for and what on it is easy to miss.', 'shelterkit-pets' ),
			),
			array(
				'version'    => '3.2.0',
				'capability' => 'manage_options',
				'text'       => __( 'Tools → Site Health now checks your shelter\'s contact details and the Petstablished sync, and Kennel Cards can put back the shipped card design in one click.', 'shelterkit-pets' ),
			),
		);
	}

	/**
	 * Record a new install's first version, so it is never told what is new
	 * in the version it started with. Called where a new install is recorded:
	 * at activation, and by the migration rail for a site that loads the
	 * plugin without activating it.
	 *
	 * @param string|null $version The version installed; PETSYNC_VERSION.
	 */
	public static function record_new_install( ?string $version = null ): void {
		$version = $version ?? PETSYNC_VERSION;

		update_option(
			self::OPTION,
			array(
				'installed' => $version,
				'current'   => $version,
				'updated'   => time(),
			),
			true
		);
	}

	/**
	 * Note when the site starts running a new version. A site updated from
	 * 3.1.0 or earlier has no record at all, and so no `installed` version:
	 * every note up to the current version may apply to it.
	 */
	public function note_version(): void {
		$state = self::state();
		if ( ( $state['current'] ?? '' ) === $this->version ) {
			return;
		}

		$state['current'] = $this->version;
		$state['updated'] = time();
		update_option( self::OPTION, $state, true );
	}

	/**
	 * The notes this user has not seen yet.
	 *
	 * @param WP_User $user The user.
	 * @return list<string> The notes' text.
	 */
	public function pending( WP_User $user ): array {
		$state = self::state();

		// Registered on or after the update: a new user, not an existing one
		// whose work changed.
		$registered = strtotime( $user->user_registered . ' UTC' );
		if ( ! isset( $state['updated'] ) || false === $registered || $registered >= (int) $state['updated'] ) {
			return array();
		}

		$installed = (string) ( $state['installed'] ?? '0' );
		$dismissed = (string) get_user_meta( $user->ID, self::DISMISSED_META, true );
		$dismissed = '' === $dismissed ? '0' : $dismissed;

		$texts = array();
		foreach ( self::notes() as $note ) {
			if ( version_compare( $note['version'], $installed, '>' )
				&& version_compare( $note['version'], $dismissed, '>' )
				&& version_compare( $note['version'], $this->version, '<=' )
				&& user_can( $user, $note['capability'] )
			) {
				$texts[] = $note['text'];
			}
		}

		return $texts;
	}

	/**
	 * The notes to show on this request: none off the Pets screens.
	 *
	 * @return list<string>
	 */
	private function texts(): array {
		if ( null === $this->texts ) {
			$this->texts = self::is_pets_screen() ? $this->pending( wp_get_current_user() ) : array();
		}

		return $this->texts;
	}

	public function enqueue(): void {
		if ( $this->texts() ) {
			wp_enqueue_style( 'petsync-whats-new', PETSYNC_URL . 'assets/css/whats-new.css', array(), PETSYNC_VERSION );
		}
	}

	/**
	 * The notice, on the Pets screens.
	 */
	public function print_notice(): void {
		$texts = $this->texts();
		if ( ! $texts ) {
			return;
		}

		$this->printed = true;
		?>
		<div class="notice notice-info petsync-whats-new">
			<p><strong><?php esc_html_e( 'New in ShelterKit Pets', 'shelterkit-pets' ); ?></strong></p>
			<?php if ( 1 === count( $texts ) ) : ?>
				<p><?php echo esc_html( $texts[0] ); ?></p>
			<?php else : ?>
				<ul>
					<?php foreach ( $texts as $text ) : ?>
						<li><?php echo esc_html( $text ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( self::CHANGELOG_URL ); ?>"><?php esc_html_e( 'Read the changelog', 'shelterkit-pets' ); ?></a></p>
			<button type="submit" class="notice-dismiss" form="<?php echo esc_attr( self::DISMISS_ACTION ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'Dismiss what is new', 'shelterkit-pets' ); ?></span>
			</button>
		</div>
		<?php
	}

	/**
	 * The form the close button submits. In the footer, because WordPress
	 * moves notices below the heading, which can put them inside a screen's
	 * own form.
	 */
	public function print_form(): void {
		if ( ! $this->printed ) {
			return;
		}
		?>
		<form id="<?php echo esc_attr( self::DISMISS_ACTION ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_ACTION ); ?>" />
			<?php // By hand, not wp_nonce_field(): its ids would repeat a list table form's. ?>
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::DISMISS_ACTION ) ); ?>" />
			<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( remove_query_arg( '_wp_http_referer' ) ); ?>" />
		</form>
		<?php
	}

	/**
	 * admin-post handler for the close button: the user has seen every note
	 * up to this version.
	 */
	public function dismiss(): void {
		check_admin_referer( self::DISMISS_ACTION );

		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		update_user_meta( get_current_user_id(), self::DISMISSED_META, $this->version );

		$back = wp_get_referer();
		if ( wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=vcps_pet' ) ) ) {
			exit;
		}
	}

	/**
	 * The stored record, or an empty one for a site updated from 3.1.0 or
	 * earlier.
	 *
	 * @return array{installed?: string, current?: string, updated?: int}
	 */
	private static function state(): array {
		$state = get_option( self::OPTION );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * The Pets list, a pet's screens, the category screens and the plugin's
	 * own pages under Pets; not the block editor, which hides these notices.
	 */
	private static function is_pets_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen instanceof WP_Screen
			&& ! $screen->is_block_editor()
			&& ( 'vcps_pet' === $screen->post_type || str_starts_with( (string) $screen->id, 'vcps_pet_page_' ) );
	}
}
