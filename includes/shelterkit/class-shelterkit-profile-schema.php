<?php
/**
 * The shelter in structured data: an AnimalShelter, for search engines.
 *
 * SHARED FILE. The source is https://github.com/jwincek/shelterkit-profile,
 * and every ShelterKit plugin carries a copy that its
 * bin/sync-shelter-profile.sh makes from a tagged release. Never edit a copy:
 * change the source, tag a release, and sync. Loaded by the copy of
 * class-shelterkit-profile.php that wins, from beside itself, so only the
 * winning copy's version of this file runs. Do not namespace it and do not
 * rename it.
 *
 * schema.org's AnimalShelter is Thing > Organization > LocalBusiness >
 * AnimalShelter and defines no properties of its own: it is an address-and-
 * hours type. So this is a type refinement on an organization, and nothing
 * about the animals. There is no schema.org type for an adoptable animal,
 * and Google has no pet-adoption rich result.
 *
 * The hard part is not building the node. It is not printing a second one.
 * Yoast, Rank Math, SEOPress, Slim SEO and The SEO Framework all already
 * print an Organization, and two competing descriptions of the same entity
 * are worse than none. So where a plugin offers a way in, this refines what
 * it already prints and adds nothing of its own; where a plugin offers none
 * that this knows, it stays silent. The adapters were read from each
 * plugin's installed source, not from documentation.
 *
 * Until 1.7.0 this lived in ShelterKit Pets, which only sites with Pets
 * have, although everything it says comes from Shelter Details (#13). While
 * an older Pets with its own copy is active, this does nothing at all, so a
 * page never gets two nodes and the screen never shows two checkboxes.
 *
 * @package ShelterKit
 * @since   1.7.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ShelterKit_Profile_Schema' ) ) {

	/**
	 * The AnimalShelter description of the site, its setting, and the SEO
	 * plugins it works with.
	 */
	class ShelterKit_Profile_Schema {

		/**
		 * Whether it is switched on: '1', or '' or absent. Its own option, not
		 * a field of the profile, because it is a setting rather than a detail
		 * of the shelter, and the profile's save() only writes fields that are
		 * posted, which an unticked checkbox isn't. No plugin may delete it on
		 * uninstall (README, rule 7), and the name is permanent: ShelterKit
		 * Pets writes it once, to carry its own setting over.
		 *
		 * Off by default: this changes what search engines are told about a
		 * site, and a plugin should not do that unasked.
		 */
		public const OPTION = 'shelterkit_structured_data';

		/**
		 * Classes that printed this before it moved here: ShelterKit Pets
		 * 1.3.0 to 3.4.0 carried their own. While one is active it keeps
		 * the job, with its own checkbox and its own setting.
		 */
		private const OLDER_COPIES = array( 'Petsync\\Schema\\Animal_Shelter' );

		/**
		 * The checkbox's name on the Shelter Details screen, and the hidden
		 * field that says it was shown.
		 */
		private const FIELD = 'shelterkit_structured_data';
		private const SHOWN = 'shelterkit_structured_data_shown';

		/**
		 * How each SEO plugin lets us in.
		 *
		 * `constant` detects it: a version constant is defined before
		 * `wp_head` and needs no admin includes, unlike is_plugin_active().
		 *
		 * `shape` says what its filter hands over:
		 *   'type'  - the @type string itself (SEOPress). One filter, one word.
		 *   'graph' - a list of nodes (Slim SEO, The SEO Framework), so the
		 *             Organization node has to be found and refined in place.
		 *
		 * @return array<string, array{label: string, constant: string, hook: string, shape: string}>
		 */
		public static function adapters(): array {
			return array(
				'seopress'      => array(
					'label'    => 'SEOPress',
					'constant' => 'SEOPRESS_VERSION',
					'hook'     => 'seopress_get_tag_schema_knowledge_type',
					'shape'    => 'type',
				),
				'slim-seo'      => array(
					'label'    => 'Slim SEO',
					'constant' => 'SLIM_SEO_VER',
					'hook'     => 'slim_seo_schema_graph',
					'shape'    => 'graph',
				),
				'seo-framework' => array(
					'label'    => 'The SEO Framework',
					'constant' => 'THE_SEO_FRAMEWORK_VERSION',
					'hook'     => 'the_seo_framework_schema_graph_data',
					'shape'    => 'graph',
				),
			);
		}

		/**
		 * The adapter for whichever SEO plugin is active, or null.
		 *
		 * @return array{label: string, constant: string, hook: string, shape: string}|null
		 */
		public static function active_adapter(): ?array {
			foreach ( self::adapters() as $adapter ) {
				if ( defined( $adapter['constant'] ) ) {
					return $adapter;
				}
			}
			return null;
		}

		/**
		 * Whether an SEO plugin is active that there is no adapter for.
		 *
		 * Printing our own node beside one we cannot see would make the
		 * duplicate this design exists to avoid, so that case stays silent.
		 */
		public static function unknown_seo_plugin_active(): bool {
			if ( null !== self::active_adapter() ) {
				return false;
			}

			foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_PRO_VERSION' ) as $constant ) {
				if ( defined( $constant ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Whether it is switched on.
		 */
		public static function is_enabled(): bool {
			return ! empty( get_option( self::OPTION, '' ) );
		}

		/**
		 * Whether a plugin's own copy from before the move is active.
		 */
		public static function older_copy_active(): bool {
			foreach ( self::OLDER_COPIES as $class ) {
				if ( class_exists( $class ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * What happens on this site, for the screen and Site Health.
		 *
		 * @return string 'older' (a plugin's own copy has the job), 'off',
		 *                'refine' (an SEO plugin's node is refined), 'silent'
		 *                (an SEO plugin without an adapter is active) or
		 *                'own' (this prints its own node).
		 */
		public static function mode(): string {
			if ( self::older_copy_active() ) {
				return 'older';
			}
			if ( ! self::is_enabled() ) {
				return 'off';
			}
			if ( null !== self::active_adapter() ) {
				return 'refine';
			}
			return self::unknown_seo_plugin_active() ? 'silent' : 'own';
		}

		/**
		 * Hook the setting and, when it is on, the node in. On `init`, after
		 * every plugin has loaded and defined its constants, and before
		 * `wp_head`, where the SEO plugins' filters run.
		 */
		public static function register(): void {
			if ( self::older_copy_active() ) {
				return;
			}

			add_action( 'shelterkit_profile_settings', array( self::class, 'render_setting' ) );
			add_action( 'shelterkit_profile_saved', array( self::class, 'save_setting' ) );

			if ( ! self::is_enabled() ) {
				return;
			}

			$adapter = self::active_adapter();

			if ( null === $adapter ) {
				// Nothing to refine. Print our own only when no SEO plugin at
				// all is present: an unknown one means staying quiet.
				if ( ! self::unknown_seo_plugin_active() ) {
					add_action( 'wp_head', array( self::class, 'print_own_node' ), 20 );
				}
				return;
			}

			if ( 'type' === $adapter['shape'] ) {
				add_filter( $adapter['hook'], array( self::class, 'refine_type' ), 20 );
				return;
			}

			add_filter( $adapter['hook'], array( self::class, 'refine_graph' ), 20 );
		}

		// ─── Adapters ───────────────────────────────────────────────────────

		/**
		 * SEOPress hands over the @type string itself, 'Organization' by
		 * default.
		 *
		 * Left alone if the shelter has already chosen something else: that
		 * is their setting, not ours to override.
		 *
		 * @param mixed $type Current @type.
		 * @return mixed
		 */
		public static function refine_type( $type ) {
			return ( 'Organization' === $type ) ? 'AnimalShelter' : $type;
		}

		/**
		 * Refine the Organization node in a graph, in place.
		 *
		 * AnimalShelter is a subtype of Organization, so this narrows the
		 * claim rather than contradicting it: nothing already stated becomes
		 * untrue.
		 *
		 * @param mixed $graph A list of nodes.
		 * @return mixed
		 */
		public static function refine_graph( $graph ) {
			if ( ! is_array( $graph ) ) {
				return $graph;
			}

			foreach ( $graph as $i => $node ) {
				if ( ! is_array( $node ) || ! isset( $node['@type'] ) ) {
					continue;
				}

				$type = $node['@type'];

				if ( 'Organization' === $type ) {
					$graph[ $i ]['@type'] = 'AnimalShelter';
					return $graph;
				}

				// Some plugins give @type as a list.
				if ( is_array( $type ) && in_array( 'Organization', $type, true ) ) {
					$graph[ $i ]['@type'] = array_values(
						array_unique(
							array_map(
								static fn( $t ) => 'Organization' === $t ? 'AnimalShelter' : $t,
								$type
							)
						)
					);
					return $graph;
				}
			}

			return $graph;
		}

		// ─── Our own node, when nothing else prints one ─────────────────────

		/**
		 * The AnimalShelter node, or null when there is not enough to say.
		 *
		 * A half-populated entity is worse than none: it tells a search
		 * engine this is a local business while withholding how to reach it.
		 * The name alone does not count, because it falls back to the site
		 * title and is never empty.
		 *
		 * @return array<string, mixed>|null
		 */
		public static function data(): ?array {
			if ( ! ShelterKit_Profile::has_contact_details() ) {
				return null;
			}

			$profile = ShelterKit_Profile::all();

			$address = array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $profile['street_address'],
					'addressLocality' => $profile['locality'],
					'addressRegion'   => $profile['region'],
					'postalCode'      => $profile['postal_code'],
					'addressCountry'  => $profile['country'],
				),
				static fn( string $v ): bool => '' !== trim( $v )
			);

			$node = array(
				'@context'  => 'https://schema.org',
				'@type'     => 'AnimalShelter',
				'name'      => $profile['name'],
				'url'       => '' !== $profile['url'] ? $profile['url'] : home_url( '/' ),
				'telephone' => $profile['phone'],
				'email'     => $profile['email'],
				'taxID'     => $profile['tax_id'],
			);

			// Only an address with more than its own @type.
			if ( count( $address ) > 1 ) {
				$node['address'] = $address;
			}

			// The shelter's own profiles elsewhere, which schema.org calls
			// sameAs.
			$same_as = array_values( ShelterKit_Profile::social_profiles() );
			if ( $same_as ) {
				$node['sameAs'] = $same_as;
			}

			return array_filter(
				$node,
				static fn( $v ): bool => is_array( $v ) ? ! empty( $v ) : '' !== trim( (string) $v )
			);
		}

		/**
		 * Print the node. JSON-LD is a script context, so it is encoded, never
		 * concatenated: JSON_HEX_TAG, so a stray "</script>" in a shelter's
		 * name cannot close the block.
		 */
		public static function print_own_node(): void {
			$data = self::data();

			if ( null === $data ) {
				return;
			}

			wp_print_inline_script_tag(
				(string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ),
				array( 'type' => 'application/ld+json' )
			);
		}

		// ─── The setting ────────────────────────────────────────────────────

		/**
		 * The "Search engines" checkbox, below the Shelter Details fields.
		 *
		 * Hooked to `shelterkit_profile_settings`, as ShelterKit Pets' was.
		 * The words are Pets', so translations carry over, apart from the
		 * last description, which said the details went on pet pages: the
		 * node is printed on every page, and an email alone is enough.
		 */
		public static function render_setting(): void {
			$adapter = self::active_adapter();
			?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Search engines', 'shelterkit-pets' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( self::SHOWN ); ?>" value="1">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::FIELD ); ?>" value="1" <?php checked( self::is_enabled() ); ?>>
							<?php esc_html_e( 'Describe this site as an animal shelter in its structured data', 'shelterkit-pets' ); ?>
						</label>
						<p class="description">
							<?php
							if ( null !== $adapter ) {
								printf(
									/* translators: %s: the SEO plugin's name. */
									esc_html__( '%s is active, so this refines the organisation it already describes. Nothing extra is added to your pages.', 'shelterkit-pets' ),
									esc_html( $adapter['label'] )
								);
							} elseif ( self::unknown_seo_plugin_active() ) {
								esc_html_e( 'An SEO plugin is active that this cannot work with, so nothing will be added — two descriptions of the same organisation are worse than one.', 'shelterkit-pets' );
							} else {
								esc_html_e( 'No SEO plugin was detected, so your shelter details will be described on every page. Requires an address, phone number or email above.', 'shelterkit-pets' );
							}
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php
		}

		/**
		 * Save the checkbox. Hooked to `shelterkit_profile_saved`, which
		 * render_page() fires after checking the nonce. Only when the
		 * checkbox was on the form, so a save from anywhere else leaves the
		 * setting alone.
		 */
		public static function save_setting(): void {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by ShelterKit_Profile::render_page() before this action fires.
			if ( ! isset( $_POST[ self::SHOWN ] ) ) {
				return;
			}

			update_option( self::OPTION, empty( $_POST[ self::FIELD ] ) ? '' : '1', true );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}

		// ─── Site Health ────────────────────────────────────────────────────

		/**
		 * A row for the profile's section in Site Health's Info tab.
		 *
		 * @return array{label: string, value: string, debug: string}
		 */
		public static function site_health_row(): array {
			$mode = self::mode();

			switch ( $mode ) {
				case 'older':
					$value = __( 'Handled by ShelterKit Pets, which has its own copy', 'shelterkit-pets' );
					$debug = 'older copy in ShelterKit Pets';
					break;

				case 'off':
					$value = __( 'Off', 'shelterkit-pets' );
					$debug = 'off';
					break;

				case 'refine':
					$label = (string) ( self::active_adapter()['label'] ?? '' );
					/* translators: %s: the SEO plugin's name. */
					$value = sprintf( __( 'On: refines what %s already describes', 'shelterkit-pets' ), $label );
					$debug = 'refines ' . $label;
					break;

				case 'silent':
					$value = __( 'On, but nothing is printed: an SEO plugin it cannot work with is active', 'shelterkit-pets' );
					$debug = 'silent, SEO plugin without an adapter';
					break;

				default:
					if ( ShelterKit_Profile::has_contact_details() ) {
						$value = __( 'On: printed on every page', 'shelterkit-pets' );
						$debug = 'own node';
					} else {
						$value = __( 'On, but nothing is printed until an address, phone number or email is filled in', 'shelterkit-pets' );
						$debug = 'own node, no contact details';
					}
			}

			return array(
				'label' => __( 'Structured data', 'shelterkit-pets' ),
				'value' => $value,
				'debug' => $debug,
			);
		}
	}

	add_action( 'init', array( 'ShelterKit_Profile_Schema', 'register' ) );
}
