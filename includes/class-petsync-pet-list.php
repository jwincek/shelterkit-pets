<?php
/**
 * The Pets list: Quick Edit, Bulk Edit and row actions.
 *
 * Quick Edit and Bulk Edit get a dropdown for each single-choice taxonomy
 * (see Petsync\Core\Term_Choice), in place of the free-text box WordPress
 * gives them, which created a new term from any typo. Each row also offers
 * the two things done to a pet most days: marking it adopted, and printing
 * its kennel card.
 *
 * @package ShelterKit_Pets
 * @since   3.1.0
 */

declare( strict_types = 1 );

use Petsync\Core\Pet_Visibility;
use Petsync\Core\Term_Choice;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Pet_List {

	private const HANDLE = 'petsync-pet-list';

	/**
	 * The admin-post action, and the stem of its per-pet nonce.
	 */
	public const ADOPT_ACTION = 'petsync_mark_adopted';

	/**
	 * The query arg that carries "this pet was marked adopted" back to the list.
	 */
	private const ADOPTED_ARG = 'petsync_adopted';

	/**
	 * The form field holding the dropdowns' choices, by taxonomy.
	 */
	private const FIELD = 'petsync_choice';

	public function __construct() {
		add_action( 'add_inline_data', array( $this, 'print_inline_data' ) );
		add_action( 'quick_edit_custom_box', array( $this, 'print_quick_edit_field' ), 10, 2 );
		add_action( 'bulk_edit_custom_box', array( $this, 'print_bulk_edit_field' ), 10, 2 );
		add_action( 'save_post_vcps_pet', array( $this, 'save_quick_edit' ) );
		add_action( 'bulk_edit_posts', array( $this, 'save_bulk_edit' ) );
		add_filter( 'post_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::ADOPT_ACTION, array( $this, 'mark_adopted' ) );
		add_action( 'admin_notices', array( $this, 'print_adopted_notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( 'edit.php' !== $hook || ! $screen || 'vcps_pet' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script( self::HANDLE, PETSYNC_URL . 'assets/js/pet-list.js', array( 'jquery', 'inline-edit-post' ), PETSYNC_VERSION, true );
	}

	// ── Quick Edit and Bulk Edit ─────────────────────────────────────────────

	/**
	 * Each pet's single-choice terms, and whether they are locked, in the hidden
	 * data WordPress fills Quick Edit from. pet-list.js reads them.
	 *
	 * @param WP_Post $post The row's post.
	 */
	public function print_inline_data( $post ): void {
		if ( ! $post instanceof WP_Post || 'vcps_pet' !== $post->post_type ) {
			return;
		}

		foreach ( array_keys( Term_Choice::taxonomies() ) as $taxonomy ) {
			printf(
				'<div class="petsync-choice" data-taxonomy="%s">%d</div>',
				esc_attr( $taxonomy ),
				(int) Term_Choice::current( $post->ID, $taxonomy )
			);
		}

		if ( Term_Choice::is_locked( $post->ID ) ) {
			echo '<div class="petsync-locked">1</div>';
		}
	}

	/**
	 * WordPress calls this once per column. A single-choice taxonomy's column
	 * is the cue for its dropdown.
	 *
	 * @param string $column    Column name; taxonomy columns are `taxonomy-{slug}`.
	 * @param string $post_type The list's post type.
	 */
	public function print_quick_edit_field( $column, $post_type ): void {
		$this->print_field( (string) $column, (string) $post_type, false );
	}

	/**
	 * @param string $column    Column name.
	 * @param string $post_type The list's post type.
	 */
	public function print_bulk_edit_field( $column, $post_type ): void {
		$this->print_field( (string) $column, (string) $post_type, true );
	}

	private function print_field( string $column, string $post_type, bool $bulk ): void {
		$taxonomy = str_starts_with( $column, 'taxonomy-' ) ? substr( $column, strlen( 'taxonomy-' ) ) : '';
		$choice   = Term_Choice::taxonomies()[ $taxonomy ] ?? null;
		$object   = get_taxonomy( $taxonomy );

		if ( 'vcps_pet' !== $post_type || null === $choice || ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
			return;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$terms = is_array( $terms ) ? $terms : array();
		$id    = ( $bulk ? 'petsync-bulk-' : 'petsync-quick-' ) . $taxonomy;
		?>
		<fieldset class="inline-edit-col-right petsync-choice-field">
			<div class="inline-edit-col">
				<label class="inline-edit-group" for="<?php echo esc_attr( $id ); ?>">
					<?php // The plural, as WordPress labels its own taxonomy boxes here: "Status" is already the post's. ?>
					<span class="title"><?php echo esc_html( $object->labels->name ); ?></span>
					<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::FIELD . '[' . $taxonomy . ']' ); ?>" data-petsync-choice="<?php echo esc_attr( $taxonomy ); ?>">
						<?php if ( $bulk ) : ?>
							<option value=""><?php esc_html_e( '— No Change —', 'shelterkit-pets' ); ?></option>
						<?php endif; ?>
						<?php if ( ! $choice['required'] ) : ?>
							<option value="0"><?php esc_html_e( '— None —', 'shelterkit-pets' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $terms as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php if ( $bulk ) : ?>
					<?php // Once, under the last dropdown. ?>
					<?php if ( array_key_last( Term_Choice::taxonomies() ) === $taxonomy && self::has_synced_pets() ) : ?>
						<p class="description"><?php esc_html_e( 'Pets imported from a shelter platform keep what the platform sends.', 'shelterkit-pets' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<p class="description petsync-choice-locked" hidden><?php esc_html_e( 'Set by the shelter platform this pet was imported from.', 'shelterkit-pets' ); ?></p>
				<?php endif; ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Apply Quick Edit's dropdowns.
	 *
	 * Quick Edit saves through admin-ajax's inline-save, which has checked
	 * the nonce and that the user may edit this pet before the pet is saved.
	 * Both are checked again here, because this reads the same request.
	 *
	 * @param int $post_id The pet being saved.
	 */
	public function save_quick_edit( $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line before anything else is read.
		if ( ! wp_doing_ajax() || ! isset( $_POST['action'], $_POST[ self::FIELD ] ) || 'inline-save' !== $_POST['action'] ) {
			return;
		}

		if ( false === check_ajax_referer( 'inlineeditnonce', '_inline_edit', false ) ) {
			return;
		}

		// Only the pet the form was for: saving it may save other posts too.
		$form_post = isset( $_POST['post_ID'] ) ? (int) $_POST['post_ID'] : 0;
		if ( $form_post !== (int) $post_id ) {
			return;
		}

		$this->apply( (int) $post_id, (array) wp_unslash( $_POST[ self::FIELD ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated as an integer in apply().
	}

	/**
	 * Apply Bulk Edit's dropdowns to the pets WordPress updated.
	 *
	 * @param int[] $updated IDs of the posts bulk edit saved.
	 */
	public function save_bulk_edit( $updated ): void {
		if ( ! isset( $_REQUEST[ self::FIELD ], $_REQUEST['_wpnonce'] ) ) {
			return;
		}

		// edit.php checked this before bulk editing; checked again because this reads the same request.
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-posts' ) ) {
			return;
		}

		$choices = (array) wp_unslash( $_REQUEST[ self::FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated as an integer in apply().

		foreach ( (array) $updated as $post_id ) {
			$this->apply( (int) $post_id, $choices );
		}
	}

	/**
	 * @param array<mixed> $choices Taxonomy => term ID, '' for no change.
	 */
	private function apply( int $post_id, array $choices ): void {
		foreach ( array_keys( Term_Choice::taxonomies() ) as $taxonomy ) {
			$term_id = filter_var( $choices[ $taxonomy ] ?? '', FILTER_VALIDATE_INT );

			// Not given, '' for no change, or not a number: leave it alone.
			// Term_Choice::choose() checks the rest.
			if ( false !== $term_id ) {
				Term_Choice::choose( $post_id, $taxonomy, $term_id );
			}
		}
	}

	/**
	 * Whether any pet came from a shelter platform, in any status.
	 *
	 * Petsync_Help asks it too, to say what a sync does to such a pet only on
	 * a site that has one.
	 */
	public static function has_synced_pets(): bool {
		$synced = get_posts(
			array(
				'post_type'      => 'vcps_pet',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, once per admin screen.
				'meta_key'       => \Petsync\Core\Config::get_path( 'entities', 'entities.vcps_pet.meta_prefix', '_pet_' ) . 'provider',
			)
		);

		return (bool) $synced;
	}

	// ── Row actions ──────────────────────────────────────────────────────────

	/**
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    The row's post.
	 * @return array<string, string>
	 */
	public function add_row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'vcps_pet' !== $post->post_type || ! is_array( $actions ) ) {
			return $actions;
		}

		$adopted = $this->adopted_term();
		if ( $adopted && $this->can_mark_adopted( $post, $adopted ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::ADOPT_ACTION,
						'pet'    => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				self::ADOPT_ACTION . '_' . $post->ID
			);

			$actions['petsync_adopted'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( $url ),
				/* translators: %s: pet name. */
				esc_attr( sprintf( __( 'Mark %s adopted', 'shelterkit-pets' ), get_the_title( $post ) ) ),
				esc_html__( 'Mark adopted', 'shelterkit-pets' )
			);
		}

		$print = Petsync_Kennel_Cards::url_for( $post );
		if ( null !== $print ) {
			$actions['petsync_kennel_card'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( $print ),
				/* translators: %s: pet name. */
				esc_attr( sprintf( __( 'Print a kennel card for %s', 'shelterkit-pets' ), get_the_title( $post ) ) ),
				esc_html__( 'Print kennel card', 'shelterkit-pets' )
			);
		}

		return $actions;
	}

	/**
	 * The status "Mark adopted" gives: the first adopted status that exists.
	 */
	private function adopted_term(): ?WP_Term {
		foreach ( Pet_Visibility::adopted_statuses() as $slug ) {
			$term = get_term_by( 'slug', $slug, Pet_Visibility::taxonomy() );
			if ( $term instanceof WP_Term ) {
				return $term;
			}
		}

		return null;
	}

	/**
	 * Not for a pet a platform manages, nor one already adopted.
	 */
	private function can_mark_adopted( WP_Post $post, WP_Term $adopted ): bool {
		if ( Term_Choice::is_locked( $post->ID ) || ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( 'assign_term', $adopted->term_id ) ) {
			return false;
		}

		$current = get_term( Term_Choice::current( $post->ID, Pet_Visibility::taxonomy() ) );

		return ! ( $current instanceof WP_Term && in_array( $current->slug, Pet_Visibility::adopted_statuses(), true ) );
	}

	/**
	 * admin-post handler for "Mark adopted".
	 */
	public function mark_adopted(): void {
		$pet_id = isset( $_GET['pet'] ) ? (int) $_GET['pet'] : 0;

		check_admin_referer( self::ADOPT_ACTION . '_' . $pet_id );

		$adopted = $this->adopted_term();
		$post    = get_post( $pet_id );

		if ( ! $adopted || ! $post instanceof WP_Post || ! $this->can_mark_adopted( $post, $adopted )
			|| ! Term_Choice::choose( $pet_id, Pet_Visibility::taxonomy(), $adopted->term_id )
		) {
			wp_die( esc_html__( 'This pet cannot be marked adopted.', 'shelterkit-pets' ), '', array( 'response' => 403 ) );
		}

		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'edit.php?post_type=vcps_pet' );

		// wp_safe_redirect() returns false when a wp_redirect filter cancels it,
		// which is how a test watches this without the request ending.
		if ( wp_safe_redirect( add_query_arg( self::ADOPTED_ARG, $pet_id, $back ) ) ) {
			exit;
		}
	}

	public function print_adopted_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice saying what just happened; nothing is written.
		$pet_id = isset( $_GET[ self::ADOPTED_ARG ] ) ? (int) $_GET[ self::ADOPTED_ARG ] : 0;

		if ( ! $screen || 'edit-vcps_pet' !== $screen->id || $pet_id <= 0 || ! current_user_can( 'edit_post', $pet_id ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: pet name. */
					__( '%s is marked adopted.', 'shelterkit-pets' ),
					get_the_title( $pet_id )
				)
			)
		);
	}

	/**
	 * Take the notice's query arg out of the address bar once it has shown.
	 *
	 * @param string[] $args Query args WordPress removes.
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		$args   = is_array( $args ) ? $args : array();
		$args[] = self::ADOPTED_ARG;

		return $args;
	}
}
