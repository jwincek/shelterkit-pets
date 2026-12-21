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
 * One option, shared, and one screen to edit it: Settings → Shelter Details,
 * which the copy that loads registers itself. Until 1.5.0 the plugin carrying
 * the newest copy put the screen in its own menu, so it moved from Pets to
 * Donations and back as their copies leapfrogged. Any one plugin works
 * installed alone.
 *
 * Since 1.5.0 the details also reach blocks: a bindings source lets core
 * blocks show them, and three patterns are built from those blocks. The copy
 * that loads registers both, and shelterkit-profile-bindings.js beside this
 * file gives the editor the values.
 *
 * Since 1.6.0 the Brand color is one accent for every plugin and the theme.
 * The copy that loads prints it as custom properties, with a text color that
 * reads on it, and falls back to the theme's own button colors.
 *
 * @package ShelterKit
 * @version 1.6.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ShelterKit_Profile' ) ) {

	/**
	 * The shelter's own name, address and contact details, stored once for
	 * every ShelterKit plugin, and the screen that edits them.
	 */
	class ShelterKit_Profile {

		public const VERSION = '1.6.0';

		/**
		 * The block bindings source. Stored in post content by every block
		 * bound to it, so it is permanent.
		 *
		 * @since 1.5.0
		 */
		public const BINDING_SOURCE = 'shelterkit/profile';

		/**
		 * The editor script's handle.
		 *
		 * @since 1.5.0
		 */
		public const EDITOR_SCRIPT = 'shelterkit-profile-bindings';

		/**
		 * The style handle that prints the accent's custom properties. It has
		 * no file: the properties are its inline style, printed only when
		 * there is an accent. A plugin's stylesheet needs no dependency on it,
		 * because custom properties apply whichever stylesheet prints first.
		 *
		 * @since 1.6.0
		 */
		public const ACCENT_STYLE = 'shelterkit-accent';

		/**
		 * How far the hover shade moves from the accent: the other color's
		 * share, as in color-mix().
		 *
		 * @since 1.6.0
		 */
		private const HOVER_MIX = 0.15;

		/**
		 * The WCAG contrast that text on the accent must reach: the guideline
		 * for ordinary text.
		 *
		 * @since 1.6.0
		 */
		private const TEXT_CONTRAST = 4.5;

		/**
		 * The blocks a link field fills in: the attribute is their url.
		 *
		 * @since 1.5.0
		 */
		private const LINK_BLOCKS = array( 'core/button', 'core/navigation-link', 'core/navigation-submenu' );

		/**
		 * The attributes a text field fills in. Others that WordPress lets a
		 * source bind, such as an image's id or a button's rel, are left alone.
		 *
		 * @since 1.5.0
		 */
		private const TEXT_ATTRIBUTES = array( 'content', 'text', 'alt', 'title', 'caption' );

		/**
		 * What a link field may become.
		 *
		 * @since 1.5.0
		 */
		private const LINK_PROTOCOLS = array( 'http', 'https', 'tel', 'mailto' );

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
		 * The Shelter Details screen's slug. Plugins link to the screen with
		 * menu_page_url( ShelterKit_Profile::PAGE, false ), and people
		 * bookmark it, so it is permanent.
		 *
		 * @since 1.5.0
		 */
		public const PAGE = 'shelterkit-profile';

		/**
		 * Where the screen lives, whichever plugin carries the copy that loads.
		 * Its screen ID is therefore settings_page_shelterkit-profile.
		 *
		 * @since 1.5.0
		 */
		private const PARENT = 'options-general.php';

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
			$color = self::parse_hex( $hex );
			return 1.05 / ( ( null === $color ? 0.0 : self::luminance( $color ) ) + 0.05 );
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
		 * Put Shelter Details under Settings, once however often it is called.
		 *
		 * Hooked to admin_menu by boot(), so a plugin carrying 1.5.0 or later
		 * registers nothing itself. A user who cannot manage options gets no
		 * menu entry, and WordPress refuses them the screen.
		 *
		 * @since 1.5.0
		 */
		public static function register_settings_page(): void {
			global $_registered_pages;

			// add_submenu_page() appends: a second call would show the screen
			// twice in the menu.
			if ( isset( $_registered_pages[ get_plugin_page_hookname( self::PAGE, self::PARENT ) ] ) ) {
				return;
			}

			$hook = add_submenu_page(
				self::PARENT,
				__( 'Shelter Details', 'shelterkit-pets' ),
				__( 'Shelter Details', 'shelterkit-pets' ),
				self::CAPABILITY,
				self::PAGE,
				array( self::class, 'render_page' )
			);

			if ( is_string( $hook ) && '' !== $hook ) {
				add_action( 'load-' . $hook, array( self::class, 'load_page' ) );
			}
		}

		/**
		 * Register the screen. Kept for plugins written for 1.4.0 and earlier,
		 * which call it from admin_menu when their own copy won.
		 *
		 * @since 1.5.0 The parent is ignored: the screen is always under
		 *              Settings, and registered once, by the copy itself.
		 *
		 * @param string $parent_slug Ignored since 1.5.0.
		 */
		public static function add_settings_page( string $parent_slug = '' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- kept so older plugins' calls still work.
			self::register_settings_page();
		}

		/**
		 * Where a request for the screen at an old address should go, or null.
		 *
		 * Before 1.5.0 the screen sat in the menu of the plugin that hosted it.
		 * WordPress still finds admin.php?page=shelterkit-profile wherever the
		 * screen is, but not another menu's file: the Pets address,
		 * edit.php?post_type=vcps_pet&page=shelterkit-profile, would end in
		 * "The requested page does not exist" (WordPress 7.2) or "Sorry, you
		 * are not allowed to access this page" (earlier).
		 *
		 * @since 1.5.0
		 */
		public static function moved_page_url(): ?string {
			global $plugin_page, $pagenow;

			if ( self::PAGE !== $plugin_page || self::PARENT === $pagenow ) {
				return null;
			}

			return admin_url( self::PARENT . '?page=' . self::PAGE );
		}

		/**
		 * Send an old address to the screen. Runs only when WordPress has
		 * already refused the request, so it never replaces a page that exists.
		 *
		 * @since 1.5.0
		 */
		public static function redirect_moved_page(): void {
			$url = self::moved_page_url();

			if ( null !== $url && wp_safe_redirect( $url ) ) {
				exit;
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
										<p class="description" id="shelterkit_brand_color_help"><?php esc_html_e( 'Buttons, links and highlights in ShelterKit blocks. A block\'s own Accent color, under Styles, wins over it. Leave blank to use the theme\'s button colors, or the blocks\' own colors where the theme has none.', 'shelterkit-pets' ); ?></p>
										<?php if ( '' !== $profile[ $field ] && self::white_text_contrast( $profile[ $field ] ) < self::TEXT_CONTRAST ) : ?>
											<p class="description">
												<?php
												printf(
													/* translators: %s: contrast ratio, such as 3.2 */
													esc_html__( 'White text on this color is %s:1, below the 4.5:1 guideline, so ShelterKit blocks put black text on it.', 'shelterkit-pets' ),
													esc_html( number_format_i18n( self::white_text_contrast( $profile[ $field ] ), 1 ) )
												);
												?>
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

		// ─── Blocks ─────────────────────────────────────────────────────────

		/**
		 * Hook the Shelter Details screen, the bindings source, the editor
		 * script, the patterns and the accent in.
		 *
		 * Runs when this file is loaded. The registry loads only the winning
		 * copy, so whichever plugin carries the newest profile registers them,
		 * and no other does.
		 *
		 * @since 1.5.0
		 */
		public static function boot(): void {
			add_action( 'init', array( self::class, 'register_block_bindings' ) );
			add_action( 'init', array( self::class, 'register_patterns' ) );
			add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_script' ) );
			// The front end and, since WordPress 6.3, the editor's canvas.
			add_action( 'enqueue_block_assets', array( self::class, 'enqueue_accent_style' ) );
			add_filter( 'render_block', array( self::class, 'hide_blocks_bound_to_blank_fields' ), 10, 2 );
			add_action( 'admin_menu', array( self::class, 'register_settings_page' ) );
			// Old addresses: 7.2 reports a page that does not exist under the
			// requested menu; earlier versions refuse access to it.
			add_action( 'wp_admin_page_not_found', array( self::class, 'redirect_moved_page' ) );
			add_action( 'admin_page_access_denied', array( self::class, 'redirect_moved_page' ) );
		}

		/**
		 * The fields a block can show, key => label.
		 *
		 * Each bound block stores its key in the post, so the keys are as
		 * permanent as the option's field names: never rename or remove one.
		 * The Brand color is not here: it is a color, not text.
		 *
		 * @since 1.5.0
		 *
		 * @return array<string, string>
		 */
		public static function binding_fields(): array {
			$labels = self::labels();

			return array(
				'name'           => $labels['name'],
				'address'        => __( 'Address, on one line', 'shelterkit-pets' ),
				'street_address' => $labels['street_address'],
				'locality'       => $labels['locality'],
				'region'         => $labels['region'],
				'postal_code'    => $labels['postal_code'],
				'country'        => $labels['country'],
				'phone'          => $labels['phone'],
				'email'          => $labels['email'],
				'url'            => $labels['url'],
				'tax_id'         => $labels['tax_id'],
				'tax_id_line'    => __( 'Tax ID, with its label', 'shelterkit-pets' ),
				'copyright'      => __( 'Copyright line: the year and the shelter name', 'shelterkit-pets' ),
			);
		}

		/**
		 * A field as text, unescaped: '' when the shelter has not filled it in,
		 * null for a key that is not a field.
		 *
		 * @since 1.5.0
		 *
		 * @param string $key Field key, from binding_fields().
		 */
		public static function binding_text( string $key ): ?string {
			if ( ! array_key_exists( $key, self::binding_fields() ) ) {
				return null;
			}

			$profile = self::all();

			if ( 'address' === $key ) {
				return self::address_line();
			}

			if ( 'copyright' === $key ) {
				return sprintf(
					/* translators: 1: the current year, 2: the shelter's name. */
					__( '© %1$s %2$s', 'shelterkit-pets' ),
					wp_date( 'Y' ),
					$profile['name']
				);
			}

			if ( 'tax_id_line' === $key ) {
				if ( '' === $profile['tax_id'] ) {
					return '';
				}
				return sprintf(
					/* translators: %s: the shelter's tax ID, such as an EIN. */
					__( 'Tax ID: %s', 'shelterkit-pets' ),
					$profile['tax_id']
				);
			}

			return $profile[ $key ];
		}

		/**
		 * A field as a link, unescaped: '' when the shelter has not filled it
		 * in, null for a field that is not a link.
		 *
		 * The phone calls, the email writes, the website opens, and the
		 * address searches a map for itself.
		 *
		 * @since 1.5.0
		 *
		 * @param string $key Field key, from binding_fields().
		 */
		public static function binding_link( string $key ): ?string {
			$profile = self::all();

			switch ( $key ) {
				case 'phone':
					// Up to the first letter, so "814-555-0100 ext. 2" does not
					// dial the extension as part of the number.
					$number = (string) preg_split( '/[a-z]/i', $profile['phone'] )[0];
					$digits = (string) preg_replace( '/[^0-9]/', '', $number );
					if ( '' === $digits ) {
						return '';
					}
					return 'tel:' . ( str_starts_with( ltrim( $number ), '+' ) ? '+' : '' ) . $digits;

				case 'email':
					return '' === $profile['email'] ? '' : 'mailto:' . $profile['email'];

				case 'url':
					return $profile['url'];

				case 'address':
					$address = self::address_line();
					if ( '' === $address ) {
						return '';
					}

					/**
					 * Filters the link a block bound to the address opens.
					 *
					 * A Google Maps search, which phones open in their maps app.
					 * Return another service's search URL to use that instead.
					 *
					 * @since 1.5.0
					 *
					 * @param string $url     The Google Maps search URL.
					 * @param string $address The address, on one line.
					 */
					return (string) apply_filters(
						'shelterkit_profile_directions_url',
						'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ),
						$address
					);
			}

			return null;
		}

		/**
		 * Whether a binding asks for the main location, the only one this
		 * version knows.
		 *
		 * A binding may name a location: `{"key":"phone","location":"main"}`.
		 * Without one it means the main location, whose details are the
		 * fields above. A later version adds other locations; where this
		 * version is the copy that loads, a block bound to one of them must
		 * keep its saved text rather than show the main location's details as
		 * if they were its own.
		 *
		 * @since 1.5.0
		 *
		 * @param mixed $source_args The binding's args.
		 */
		public static function binds_main_location( $source_args ): bool {
			return ! is_array( $source_args ) || ! array_key_exists( 'location', $source_args ) || 'main' === $source_args['location'];
		}

		/**
		 * The bindings source's value for one attribute of one block.
		 *
		 * A link field fills in a button's or a navigation link's url; any
		 * field fills in text. Null leaves the block's own value, which is what
		 * WordPress does for a binding it cannot resolve: a key that is not a
		 * field, an attribute a field does not fill, or a location other than
		 * the main one.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string, mixed> $source_args    The binding's args: its key, and optionally its location.
		 * @param WP_Block|null        $block_instance The bound block.
		 * @param string               $attribute_name The bound attribute.
		 */
		public static function binding_value( array $source_args, $block_instance, string $attribute_name ): ?string {
			if ( ! self::binds_main_location( $source_args ) ) {
				return null;
			}

			$key  = isset( $source_args['key'] ) && is_string( $source_args['key'] ) ? $source_args['key'] : '';
			$name = $block_instance instanceof WP_Block ? $block_instance->name : '';

			if ( 'url' === $attribute_name ) {
				if ( ! in_array( $name, self::LINK_BLOCKS, true ) ) {
					return null;
				}
				$link = self::binding_link( $key );
				return null === $link ? null : esc_url_raw( $link, self::LINK_PROTOCOLS );
			}

			if ( ! in_array( $attribute_name, self::TEXT_ATTRIBUTES, true ) ) {
				return null;
			}

			$text = self::binding_text( $key );
			if ( null === $text ) {
				return null;
			}

			// Rich text is HTML, so the text is escaped for it. An HTML
			// attribute such as an image's alt is escaped by WordPress.
			$source = '';
			if ( $block_instance instanceof WP_Block && isset( $block_instance->block_type->attributes[ $attribute_name ]['source'] ) ) {
				$source = $block_instance->block_type->attributes[ $attribute_name ]['source'];
			}
			return in_array( $source, array( 'html', 'rich-text' ), true ) ? esc_html( $text ) : $text;
		}

		/**
		 * Register the bindings source.
		 *
		 * @since 1.5.0
		 */
		public static function register_block_bindings(): void {
			if ( null !== get_block_bindings_source( self::BINDING_SOURCE ) ) {
				return;
			}

			register_block_bindings_source(
				self::BINDING_SOURCE,
				array(
					'label'              => __( 'Shelter Details', 'shelterkit-pets' ),
					'get_value_callback' => array( self::class, 'binding_value' ),
				)
			);
		}

		/**
		 * Leave out a block bound to a field the shelter has not filled in.
		 *
		 * Otherwise a blank phone would print an empty paragraph, or a Call us
		 * button that goes nowhere. A binding to another location is not
		 * judged here: its block keeps its saved text, as binding_value()
		 * leaves it.
		 *
		 * @since 1.5.0
		 *
		 * @param string|mixed         $block_content The block's HTML.
		 * @param array<string, mixed> $block         The parsed block.
		 * @return string|mixed
		 */
		public static function hide_blocks_bound_to_blank_fields( $block_content, $block ) {
			$bindings = $block['attrs']['metadata']['bindings'] ?? null;
			if ( ! is_array( $bindings ) ) {
				return $block_content;
			}

			foreach ( $bindings as $attribute => $binding ) {
				if ( ! is_array( $binding ) || self::BINDING_SOURCE !== ( $binding['source'] ?? '' ) ) {
					continue;
				}
				if ( ! self::binds_main_location( $binding['args'] ?? array() ) ) {
					continue;
				}
				$key   = isset( $binding['args']['key'] ) && is_string( $binding['args']['key'] ) ? $binding['args']['key'] : '';
				$value = 'url' === $attribute ? self::binding_link( $key ) : self::binding_text( $key );
				if ( '' === $value ) {
					return '';
				}
			}

			return $block_content;
		}

		/**
		 * What the editor script needs: the fields, and each one's text and
		 * link, with every string already translated.
		 *
		 * @since 1.5.0
		 *
		 * @return array<string, mixed>
		 */
		public static function editor_data(): array {
			$fields = array();
			$text   = array();
			$links  = array();

			foreach ( self::binding_fields() as $key => $label ) {
				$fields[]     = array(
					'key'   => $key,
					'label' => $label,
				);
				$text[ $key ] = (string) self::binding_text( $key );

				$link = self::binding_link( $key );
				if ( null !== $link ) {
					$links[ $key ] = esc_url_raw( $link, self::LINK_PROTOCOLS );
				}
			}

			return array(
				'source'     => self::BINDING_SOURCE,
				'label'      => __( 'Shelter Details', 'shelterkit-pets' ),
				'linkBlocks' => self::LINK_BLOCKS,
				'fields'     => $fields,
				'text'       => (object) $text,
				'links'      => (object) $links,
			);
		}

		/**
		 * Give the editor the values, so a bound block shows the shelter's
		 * details rather than the source's name.
		 *
		 * @since 1.5.0
		 */
		public static function enqueue_editor_script(): void {
			wp_enqueue_script(
				self::EDITOR_SCRIPT,
				plugins_url( 'shelterkit-profile-bindings.js', __FILE__ ),
				array( 'wp-blocks' ),
				self::VERSION,
				false
			);
			wp_add_inline_script(
				self::EDITOR_SCRIPT,
				'var shelterkitProfile = ' . wp_json_encode( self::editor_data(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';',
				'before'
			);
		}

		/**
		 * The patterns: contact details, contact buttons, and a copyright and
		 * tax ID line.
		 *
		 * @since 1.5.0
		 */
		public static function register_patterns(): void {
			register_block_pattern_category(
				'shelterkit-profile',
				array( 'label' => __( 'Shelter', 'shelterkit-pets' ) )
			);

			foreach ( self::patterns() as $name => $pattern ) {
				register_block_pattern( $name, $pattern );
			}
		}

		/**
		 * The patterns, name => properties.
		 *
		 * Each is built from the shelter's details as they are now. WordPress
		 * renders a bound block from its source, but saves the text it was
		 * inserted with, and shows that text when the source is missing: so a
		 * page keeps reading correctly with every ShelterKit plugin turned off.
		 *
		 * @since 1.5.0
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public static function patterns(): array {
			$footer = array( 'core/template-part/footer' );

			return array(
				'shelterkit/contact-details' => array(
					'title'       => __( 'Shelter contact details', 'shelterkit-pets' ),
					'description' => __( 'The shelter name, address, phone and email from Shelter Details, with a button for directions.', 'shelterkit-pets' ),
					'categories'  => array( 'shelterkit-profile' ),
					'blockTypes'  => $footer,
					'content'     => serialize_block(
						self::block(
							'core/group',
							array( 'layout' => array( 'type' => 'constrained' ) ),
							'<div class="wp-block-group">',
							array(
								self::text_block( 'core/heading', 'name', array( 'level' => 3 ), 'h3', ' class="wp-block-heading"' ),
								self::text_block( 'core/paragraph', 'address' ),
								self::text_block( 'core/paragraph', 'phone' ),
								self::text_block( 'core/paragraph', 'email' ),
								self::buttons( array( 'address' => __( 'Get directions', 'shelterkit-pets' ) ) ),
							),
							'</div>'
						)
					),
				),
				'shelterkit/contact-buttons' => array(
					'title'       => __( 'Shelter contact buttons', 'shelterkit-pets' ),
					'description' => __( 'Call, email and directions buttons that use Shelter Details.', 'shelterkit-pets' ),
					'categories'  => array( 'shelterkit-profile' ),
					'content'     => serialize_block(
						self::buttons(
							array(
								'phone'   => __( 'Call us', 'shelterkit-pets' ),
								'email'   => __( 'Email us', 'shelterkit-pets' ),
								'address' => __( 'Get directions', 'shelterkit-pets' ),
							)
						)
					),
				),
				'shelterkit/legal-line'      => array(
					'title'       => __( 'Shelter copyright and tax ID', 'shelterkit-pets' ),
					'description' => __( 'A copyright line with the shelter name and the tax ID from Shelter Details.', 'shelterkit-pets' ),
					'categories'  => array( 'shelterkit-profile' ),
					'blockTypes'  => $footer,
					'content'     => serialize_block(
						self::block(
							'core/group',
							array(
								'layout' => array(
									'type'     => 'flex',
									'flexWrap' => 'wrap',
								),
							),
							'<div class="wp-block-group">',
							array(
								self::text_block( 'core/paragraph', 'copyright', array( 'fontSize' => 'small' ), 'p', ' class="has-small-font-size"' ),
								self::text_block( 'core/paragraph', 'tax_id_line', array( 'fontSize' => 'small' ), 'p', ' class="has-small-font-size"' ),
							),
							'</div>'
						)
					),
				),
			);
		}

		/**
		 * A parsed block, as serialize_block() takes it.
		 *
		 * @since 1.5.0
		 *
		 * @param string                           $name   Block name.
		 * @param array<string, mixed>             $attrs  Attributes stored in the comment.
		 * @param string                           $open   HTML before the inner blocks.
		 * @param array<int, array<string, mixed>> $inner  Inner blocks.
		 * @param string                           $close  HTML after them.
		 * @return array<string, mixed>
		 */
		private static function block( string $name, array $attrs, string $open, array $inner = array(), string $close = '' ): array {
			// serialize_block() prints each null in innerContent as the next
			// inner block.
			return array(
				'blockName'    => $name,
				'attrs'        => $attrs,
				'innerBlocks'  => $inner,
				'innerHTML'    => $open . $close,
				'innerContent' => $inner ? array_merge( array( $open ), array_fill( 0, count( $inner ), null ), array( $close ) ) : array( $open . $close ),
			);
		}

		/**
		 * The metadata that binds attributes to fields.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string, string> $fields Attribute => field key.
		 * @return array<string, mixed>
		 */
		private static function bindings( array $fields ): array {
			$bindings = array();
			foreach ( $fields as $attribute => $key ) {
				$bindings[ $attribute ] = array(
					'source' => self::BINDING_SOURCE,
					'args'   => array( 'key' => $key ),
				);
			}
			return array( 'bindings' => $bindings );
		}

		/**
		 * A paragraph or heading whose text is bound to a field.
		 *
		 * @since 1.5.0
		 *
		 * @param string               $name       Block name.
		 * @param string               $key        Field key.
		 * @param array<string, mixed> $attrs      Other attributes.
		 * @param string               $tag        The block's element.
		 * @param string               $attributes The element's HTML attributes, with a leading space.
		 * @return array<string, mixed>
		 */
		private static function text_block( string $name, string $key, array $attrs = array(), string $tag = 'p', string $attributes = '' ): array {
			$html = '<' . $tag . $attributes . '>' . esc_html( (string) self::binding_text( $key ) ) . '</' . $tag . '>';
			return self::block( $name, array( 'metadata' => self::bindings( array( 'content' => $key ) ) ) + $attrs, $html );
		}

		/**
		 * Buttons whose links are bound to fields, with fixed labels.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string, string> $buttons Field key => button label.
		 * @return array<string, mixed>
		 */
		private static function buttons( array $buttons ): array {
			$inner = array();
			foreach ( $buttons as $key => $label ) {
				$link    = (string) self::binding_link( $key );
				$href    = '' === $link ? '' : ' href="' . esc_url( $link, self::LINK_PROTOCOLS ) . '"';
				$inner[] = self::block(
					'core/button',
					array( 'metadata' => self::bindings( array( 'url' => $key ) ) ),
					'<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"' . $href . '>' . esc_html( $label ) . '</a></div>'
				);
			}
			return self::block( 'core/buttons', array(), '<div class="wp-block-buttons">', $inner, '</div>' );
		}

		// ─── The accent ─────────────────────────────────────────────────────

		/**
		 * The shelter's Brand color, or ''.
		 *
		 * Checked again here, not only when saved: the option can be written
		 * by other means, and the value is printed into stylesheets.
		 *
		 * @since 1.6.0
		 *
		 * @return string A lowercase hex color, or '' when none is set.
		 */
		public static function brand_color(): string {
			return self::sanitize_color( self::get( 'brand_color' ) );
		}

		/**
		 * The accent every ShelterKit block uses, the text on it, and its hover
		 * shade.
		 *
		 * The accent is the Brand color. Without one, it is the theme's own
		 * button background, with the theme's button text when that reads on
		 * it. Palette colors such as primary or accent-1 are often too light
		 * to carry text, but a theme's button colors are chosen as a pair, and
		 * they include changes made in the Site Editor. Only a theme with a
		 * theme.json counts: a classic theme styles its buttons in its own CSS,
		 * and global styles would give WordPress's default button color.
		 *
		 * The text is white when it reaches 4.5:1 on the accent, and black
		 * otherwise: black always does when white does not. The hover shade is
		 * the accent moved 15% toward the text, or 15% away from it when that
		 * would take the text below 4.5:1, so the text reads on both.
		 *
		 * @since 1.6.0
		 *
		 * @return array<string, string> `accent`, `on_accent` and `accent_hover`
		 *                               as lowercase six-digit hex colors, and
		 *                               `source`, 'brand' or 'theme'. Empty when
		 *                               there is neither.
		 */
		public static function accent_colors(): array {
			$brand = self::parse_hex( self::brand_color() );
			if ( null !== $brand ) {
				return self::accent_set( $brand, null, 'brand' );
			}
			return self::theme_accent();
		}

		/**
		 * A color chosen in a block attribute, as a CSS value.
		 *
		 * A palette color is stored as its slug and written as the palette's
		 * custom property, so the block follows the theme when the palette
		 * changes. A custom color must be a hex color, with or without alpha,
		 * since the editor's color picker can store either. The value goes
		 * into a style attribute, where a `;` would add declarations of its own.
		 *
		 * @since 1.6.0
		 *
		 * @param mixed $slug   Palette slug, as withColors() stores it.
		 * @param mixed $custom Custom color.
		 * @return string A CSS color, or '' when neither is one.
		 */
		public static function block_color( $slug, $custom ): string {
			if ( is_string( $slug ) && '' !== $slug ) {
				$slug = _wp_to_kebab_case( $slug );
				if ( 1 === preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
					return 'var(--wp--preset--color--' . $slug . ')';
				}
			}
			return is_string( $custom ) && 1 === preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $custom ) ? $custom : '';
		}

		/**
		 * Print the accent's custom properties, when there is an accent.
		 *
		 * @since 1.6.0
		 */
		public static function enqueue_accent_style(): void {
			$colors = self::accent_colors();
			if ( ! $colors ) {
				return;
			}
			wp_register_style( self::ACCENT_STYLE, false, array(), self::VERSION );
			wp_enqueue_style( self::ACCENT_STYLE );
			wp_add_inline_style(
				self::ACCENT_STYLE,
				':root{--shelterkit-accent:' . $colors['accent'] . ';--shelterkit-on-accent:' . $colors['on_accent'] . ';--shelterkit-accent-hover:' . $colors['accent_hover'] . ';}'
			);
		}

		/**
		 * The accent from the theme's button colors, or nothing.
		 *
		 * A background with transparency is flattened onto the page's, and
		 * text with transparency onto the background. With no background, a
		 * fully transparent one, or one that is not a hex color (a gradient,
		 * currentColor), there is no accent and each plugin keeps its own.
		 *
		 * @since 1.6.0
		 *
		 * @return array<string, string>
		 */
		private static function theme_accent(): array {
			if ( ! wp_theme_has_theme_json() ) {
				return array();
			}

			$resolve    = array( 'transforms' => array( 'resolve-variables' ) );
			$button     = wp_get_global_styles( array( 'elements', 'button', 'color' ), $resolve );
			$button     = is_array( $button ) ? $button : array();
			$background = self::parse_hex( $button['background'] ?? null );
			if ( null === $background || 0.0 === $background[3] ) {
				return array();
			}
			if ( $background[3] < 1.0 ) {
				$page = self::parse_hex( wp_get_global_styles( array( 'color', 'background' ), $resolve ) );
				if ( null === $page || $page[3] < 1.0 ) {
					return array();
				}
				$background = self::mix( $page, $background, $background[3] );
			}

			$text = self::parse_hex( $button['text'] ?? null );
			if ( null !== $text ) {
				$text = self::mix( $background, $text, $text[3] );
			}

			return self::accent_set( $background, $text, 'theme' );
		}

		/**
		 * The accent, its text and its hover shade, as accent_colors() returns
		 * them.
		 *
		 * @since 1.6.0
		 *
		 * @param array<int, float|int>      $accent Opaque accent.
		 * @param array<int, float|int>|null $text   Opaque text to keep if it
		 *                                           reads on the accent.
		 * @param string                     $source 'brand' or 'theme'.
		 * @return array<string, string>
		 */
		private static function accent_set( array $accent, ?array $text, string $source ): array {
			$white = array( 255, 255, 255, 1.0 );
			$black = array( 0, 0, 0, 1.0 );

			if ( null === $text || self::contrast( $text, $accent ) < self::TEXT_CONTRAST ) {
				$text = self::contrast( $white, $accent ) >= self::TEXT_CONTRAST ? $white : $black;
			}

			$hover = self::mix( $accent, $text, self::HOVER_MIX );
			if ( self::contrast( $text, $hover ) < self::TEXT_CONTRAST ) {
				$away  = self::luminance( $accent ) < self::luminance( $text ) ? $black : $white;
				$hover = self::mix( $accent, $away, self::HOVER_MIX );
			}

			return array(
				'accent'       => self::hex( $accent ),
				'on_accent'    => self::hex( $text ),
				'accent_hover' => self::hex( $hover ),
				'source'       => $source,
			);
		}

		/**
		 * A 3-, 4-, 6- or 8-digit hex color as red, green, blue (0–255) and
		 * alpha (0–1), or null.
		 *
		 * @since 1.6.0
		 *
		 * @param mixed $value Candidate.
		 * @return array<int, float|int>|null
		 */
		private static function parse_hex( $value ): ?array {
			if ( ! is_string( $value ) || 1 !== preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', trim( $value ), $match ) ) {
				return null;
			}
			$hex = $match[1];
			if ( strlen( $hex ) <= 4 ) {
				$hex = implode( '', array_map( static fn( string $digit ): string => $digit . $digit, str_split( $hex ) ) );
			}
			$alpha = 8 === strlen( $hex ) ? hexdec( substr( $hex, 6, 2 ) ) / 255 : 1.0;
			return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), (float) $alpha );
		}

		/**
		 * Two colors mixed in sRGB, as color-mix() does, rounded to whole
		 * channels so that what is measured is what is printed.
		 *
		 * @since 1.6.0
		 *
		 * @param array<int, float|int> $base  The first color.
		 * @param array<int, float|int> $other The second color.
		 * @param float                 $share The second color's share, 0–1.
		 * @return array<int, float|int> An opaque color.
		 */
		private static function mix( array $base, array $other, float $share ): array {
			$out = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$out[] = (int) round( $base[ $i ] * ( 1 - $share ) + $other[ $i ] * $share );
			}
			$out[] = 1.0;
			return $out;
		}

		/**
		 * A color's relative luminance, by the WCAG formula.
		 *
		 * @since 1.6.0
		 *
		 * @param array<int, float|int> $color Opaque color.
		 */
		private static function luminance( array $color ): float {
			$luminance = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c          = $color[ $i ] / 255;
				$luminance += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
			}
			return $luminance;
		}

		/**
		 * The WCAG contrast ratio of two opaque colors.
		 *
		 * @since 1.6.0
		 *
		 * @param array<int, float|int> $first  A color.
		 * @param array<int, float|int> $second Another.
		 */
		private static function contrast( array $first, array $second ): float {
			$a = self::luminance( $first );
			$b = self::luminance( $second );
			return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
		}

		/**
		 * An opaque color as a lowercase six-digit hex color.
		 *
		 * @since 1.6.0
		 *
		 * @param array<int, float|int> $color Opaque color.
		 */
		private static function hex( array $color ): string {
			return sprintf( '#%02x%02x%02x', (int) round( $color[0] ), (int) round( $color[1] ), (int) round( $color[2] ) );
		}
	}

	ShelterKit_Profile::boot();
}
