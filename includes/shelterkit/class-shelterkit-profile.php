<?php
/**
 * Who the shelter is.
 *
 * SHARED FILE. The source is https://github.com/jwincek/shelterkit-profile,
 * and every ShelterKit plugin carries a copy that its
 * bin/sync-shelter-profile.sh makes from a tagged release. The copy differs
 * from the source in one way: the text domain, which the script rewrites to
 * the host plugin's own slug. WordPress.org's Plugin Check treats a foreign
 * domain as an error, and `wp i18n make-pot` extracts by domain, so a copy
 * carrying any other domain fails review and leaves these labels
 * untranslatable. Never edit a copy: change the source, tag a release, and
 * sync. Each plugin's CI re-makes its copy from the release it claims to carry
 * and fails on any difference. Loaded by ShelterKit_Profile_Versions, which
 * picks the highest copy present; do not namespace it and do not rename it.
 *
 * Until this existed, nothing in the family stored a shelter's own name, phone
 * or address. The kennel card carried the contact line as literal text in its
 * design, which is why the shipped placeholder — "Add your shelter's phone,
 * email and address here" — reached production and printed on real cards handed
 * to the public. The card's org name never had that problem, because it came
 * from wp:site-title: it was data, not a string in a layout.
 *
 * One option, shared. Pets renders the screen if it is the newest copy; Events
 * or Donations do the same if they are. Any one of them works installed alone.
 *
 * @package ShelterKit
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ShelterKit_Profile' ) ) {

	/**
	 * The shelter's own name, address and contact details, stored once for
	 * every ShelterKit plugin, and the screen that edits them.
	 */
	class ShelterKit_Profile {

		public const VERSION = '1.4.0';

		/**
		 * Deliberately not prefixed with any one plugin's name. The profile
		 * belongs to the shelter, not to Pets — and an option name is stored
		 * data, so this cannot be changed later without a migration in every
		 * plugin that reads it.
		 */
		public const OPTION = 'shelterkit_organization';

		private const CAPABILITY = 'manage_options';
		private const NONCE      = 'shelterkit_profile_save';

		/**
		 * Field => sanitiser. The list IS the schema: everything else here
		 * iterates it, so adding a field is one line.
		 *
		 * The tax_id field is the organisation's registration number (an EIN in the US).
		 * It reads as a Donations concern because a receipt is where people
		 * see it, but it identifies the shelter, not the donation: schema.org
		 * carries it as Organization.taxID, which the AnimalShelter emitter in
		 * Pets can use, and a theme footer is the other obvious consumer.
		 * Storing it per-plugin is what produced two disagreeing copies in
		 * Donations before this existed.
		 *
		 * brand_color is the shelter's own color, which blocks use for buttons,
		 * links and highlights in place of the theme's. It is printed into
		 * stylesheets, so its sanitiser keeps a hex color and nothing else.
		 *
		 * Deliberately omitted for now: opening hours and geo coordinates.
		 * Both want a structured shape rather than a string — schema.org's
		 * openingHoursSpecification is a list of day/time objects — and
		 * inventing that shape before the consumer exists risks storing
		 * something #67 then has to migrate. A text field would be worse than
		 * nothing: it would look answered.
		 *
		 * @return array<string, callable>
		 */
		public static function fields(): array {
			return array(
				'name'           => 'sanitize_text_field',
				'street_address' => 'sanitize_text_field',
				'locality'       => 'sanitize_text_field',
				'region'         => 'sanitize_text_field',
				'postal_code'    => 'sanitize_text_field',
				'country'        => 'sanitize_text_field',
				'phone'          => 'sanitize_text_field',
				'email'          => 'sanitize_email',
				'url'            => 'esc_url_raw',
				'tax_id'         => 'sanitize_text_field',
				'brand_color'    => array( self::class, 'sanitize_color' ),
			);
		}

		/**
		 * Human labels, kept beside the schema so a new field cannot be added
		 * without one.
		 *
		 * @return array<string, string>
		 */
		public static function labels(): array {
			return array(
				'name'           => __( 'Shelter name', 'shelterkit-pets' ),
				'street_address' => __( 'Street address', 'shelterkit-pets' ),
				'locality'       => __( 'Town or city', 'shelterkit-pets' ),
				'region'         => __( 'State or county', 'shelterkit-pets' ),
				'postal_code'    => __( 'Postal code', 'shelterkit-pets' ),
				'country'        => __( 'Country', 'shelterkit-pets' ),
				'phone'          => __( 'Phone', 'shelterkit-pets' ),
				'email'          => __( 'Email', 'shelterkit-pets' ),
				'url'            => __( 'Website', 'shelterkit-pets' ),
				'tax_id'         => __( 'Tax ID (EIN)', 'shelterkit-pets' ),
				'brand_color'    => __( 'Brand color', 'shelterkit-pets' ),
			);
		}

		/**
		 * A hex color, or '' for anything else.
		 *
		 * The Brand color is printed into stylesheets, so nothing but a hex
		 * color is kept. Arrays come back as '', not as "Array".
		 *
		 * @since 1.4.0
		 *
		 * @param mixed $value Posted value.
		 */
		public static function sanitize_color( $value ): string {
			$value = is_string( $value ) ? trim( $value ) : '';
			return 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ? strtolower( $value ) : '';
		}

		/**
		 * The contrast of white text on a hex color, as the WCAG ratio.
		 *
		 * Blocks print white text on the Brand color (buttons, badges), so a
		 * light color gets a warning on the screen. 4.5 is the guideline for
		 * ordinary text.
		 *
		 * @since 1.4.0
		 *
		 * @param string $hex A color sanitize_color() accepted.
		 */
		public static function white_text_contrast( string $hex ): float {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$luminance = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c          = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
				$luminance += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
			}
			return 1.05 / ( $luminance + 0.05 );
		}

		/**
		 * The whole profile, every declared field present as a string.
		 *
		 * Never returns a partial array: a caller reading ['phone'] on a shelter
		 * that has not filled it in gets '' rather than a notice.
		 *
		 * @return array<string, string>
		 */
		public static function all(): array {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			$out = array();
			foreach ( array_keys( self::fields() ) as $field ) {
				$out[ $field ] = isset( $stored[ $field ] ) ? (string) $stored[ $field ] : '';
			}

			// The shelter's name falls back to the site title, which is what the
			// kennel card already used and is right far more often than blank.
			if ( '' === $out['name'] ) {
				$out['name'] = (string) get_bloginfo( 'name' );
			}

			return $out;
		}

		/**
		 * One field.
		 *
		 * @param string $field Field name.
		 */
		public static function get( string $field ): string {
			return self::all()[ $field ] ?? '';
		}

		/**
		 * Whether enough is filled in to be worth showing.
		 *
		 * The name alone does not count — it falls back to the site title, so it
		 * is never empty and would make this always true.
		 */
		public static function has_contact_details(): bool {
			foreach ( array( 'street_address', 'phone', 'email' ) as $field ) {
				if ( '' !== self::get( $field ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * A one-line address, skipping whatever is missing.
		 *
		 * Built here rather than in each consumer so a shelter that fills in
		 * only a town does not get stray commas on its kennel cards.
		 */
		public static function address_line(): string {
			$profile = self::all();
			$parts   = array_filter(
				array(
					$profile['street_address'],
					$profile['locality'],
					trim( $profile['region'] . ' ' . $profile['postal_code'] ),
					$profile['country'],
				),
				static fn( string $p ): bool => '' !== trim( $p )
			);

			return implode( ', ', $parts );
		}

		/**
		 * Save, sanitising per field. Unknown keys are dropped rather than
		 * stored, so a stray form field cannot accumulate in the option.
		 *
		 * Expects ALREADY-UNSLASHED input: superglobals are unslashed where they
		 * are read, so this takes ordinary data and can be called from a CLI
		 * command or an importer without double-processing.
		 *
		 * @param array<string, mixed> $input Unslashed input.
		 */
		public static function save( array $input ): void {
			$clean = array();

			foreach ( self::fields() as $field => $sanitiser ) {
				if ( ! isset( $input[ $field ] ) ) {
					continue;
				}
				$clean[ $field ] = call_user_func( $sanitiser, $input[ $field ] );
			}

			// Merge rather than replace. A copy only knows the fields IT
			// declares, so replacing drops anything a newer copy stored: with
			// Donations deactivated, saving from an older Pets would silently
			// lose tax_id. Merging makes the option forward-compatible in both
			// directions and removes any need to keep copies in lockstep.
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			update_option( self::OPTION, array_merge( $stored, $clean ) );
		}

		// ─── Admin screen ───────────────────────────────────────────────────

		/**
		 * Register the screen under a parent menu the host plugin provides.
		 *
		 * @param string $parent_slug Parent menu slug.
		 */
		public static function add_settings_page( string $parent_slug ): void {
			$hook = add_submenu_page(
				$parent_slug,
				__( 'Shelter Details', 'shelterkit-pets' ),
				__( 'Shelter Details', 'shelterkit-pets' ),
				self::CAPABILITY,
				'shelterkit-profile',
				array( self::class, 'render_page' )
			);

			if ( is_string( $hook ) && '' !== $hook ) {
				add_action( 'load-' . $hook, array( self::class, 'load_page' ) );
			}
		}

		/**
		 * The screen's color picker, WordPress's own.
		 *
		 * @since 1.4.0
		 */
		public static function load_page(): void {
			add_action(
				'admin_enqueue_scripts',
				static function (): void {
					wp_enqueue_style( 'wp-color-picker' );
					wp_enqueue_script( 'wp-color-picker' );
					wp_add_inline_script( 'wp-color-picker', 'jQuery( function ( $ ) { $( ".shelterkit-color-field" ).wpColorPicker(); } );' );
				}
			);
		}

		/**
		 * The Shelter Details screen. Saves first when the form was posted.
		 */
		public static function render_page(): void {
			if ( ! current_user_can( self::CAPABILITY ) ) {
				wp_die( esc_html__( 'You are not allowed to edit the shelter details.', 'shelterkit-pets' ) );
			}

			$saved = false;

			if ( ! empty( $_POST['shelterkit_profile_submit'] ) ) {
				check_admin_referer( self::NONCE );

				// Unslashed here, at the point the superglobal is read, rather
				// than inside save() — which therefore takes ordinary data and
				// can be called from anywhere.
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() sanitises per field against its own schema.
				$posted = isset( $_POST['shelterkit_profile'] ) ? (array) wp_unslash( $_POST['shelterkit_profile'] ) : array();

				self::save( $posted );

				/**
				 * Save anything the host plugin added to this form. The nonce has
				 * already been verified above.
				 *
				 * @since 1.1.0
				 */
				do_action( 'shelterkit_profile_saved' );

				$saved = true;
			}

			$profile = self::all();
			$labels  = self::labels();
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Shelter Details', 'shelterkit-pets' ); ?></h1>

				<p class="description">
					<?php esc_html_e( 'Entered once and used everywhere the shelter identifies itself — printed kennel cards, and anything else in the ShelterKit family that needs an address.', 'shelterkit-pets' ); ?>
				</p>

				<?php if ( $saved ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Shelter details saved.', 'shelterkit-pets' ); ?></p></div>
				<?php endif; ?>

				<form method="post" action="">
					<?php wp_nonce_field( self::NONCE ); ?>
					<table class="form-table" role="presentation">
						<?php foreach ( $labels as $field => $label ) : ?>
							<tr>
								<th scope="row">
									<label for="shelterkit_<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
								</th>
								<td>
									<input
										type="<?php echo 'email' === $field ? 'email' : ( 'url' === $field ? 'url' : 'text' ); ?>"
										id="shelterkit_<?php echo esc_attr( $field ); ?>"
										name="shelterkit_profile[<?php echo esc_attr( $field ); ?>]"
										value="<?php echo esc_attr( $profile[ $field ] ); ?>"
										class="<?php echo 'brand_color' === $field ? 'shelterkit-color-field' : 'regular-text'; ?>"
										<?php if ( 'brand_color' === $field ) : ?>
											aria-describedby="shelterkit_brand_color_help"
										<?php endif; ?>
									>
									<?php if ( 'name' === $field ) : ?>
										<p class="description"><?php esc_html_e( 'Leave blank to use the site title.', 'shelterkit-pets' ); ?></p>
									<?php elseif ( 'brand_color' === $field ) : ?>
										<p class="description" id="shelterkit_brand_color_help"><?php esc_html_e( 'Buttons, links and highlights in ShelterKit blocks. A block\'s own Accent color, under Styles, wins over it. Leave blank to keep the colors the blocks have now.', 'shelterkit-pets' ); ?></p>
										<?php if ( '' !== $profile[ $field ] && self::white_text_contrast( $profile[ $field ] ) < 4.5 ) : ?>
											<p class="description">
												<strong>
													<?php
													printf(
														/* translators: %s: contrast ratio, such as 3.2 */
														esc_html__( 'White text on this color is %s:1, below the 4.5:1 guideline, so text on buttons may be hard to read. A darker shade is easier.', 'shelterkit-pets' ),
														esc_html( number_format_i18n( self::white_text_contrast( $profile[ $field ] ), 1 ) )
													);
													?>
												</strong>
											</p>
										<?php endif; ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>

					<?php
					/**
					 * Room for the host plugin to add settings that belong beside
					 * the shelter's identity rather than in its own screen.
					 *
					 * Fires inside the form and before the submit button, so a
					 * listener's fields post with the profile and are saved by the
					 * same nonce check.
					 *
					 * @since 1.1.0
					 */
					do_action( 'shelterkit_profile_settings' );
					?>

					<?php submit_button( __( 'Save shelter details', 'shelterkit-pets' ), 'primary', 'shelterkit_profile_submit' ); ?>
				</form>
			</div>
			<?php
		}
	}
}
