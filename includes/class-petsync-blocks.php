<?php
/**
 * ShelterKit Pets Blocks - Block Bindings + Interactivity API
 *
 * Handles block bindings source registration, interactivity state,
 * and no-build block registration.
 *
 * Architecture (v2.1.0):
 * - Global store (petstablished): Favorites, comparison, pets cache
 * - Block stores (petsync/gallery, etc.): Block-specific UI state
 * - viewScriptModule in block.json: Automatic loading when block renders
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Blocks {

	/**
	 * The prefix of every block name, script handle and style handle Pets
	 * registers.
	 *
	 * @since 3.4.0
	 */
	public const BLOCK_NAMESPACE = 'petsync';

	/**
	 * The old name for BLOCK_NAMESPACE, kept for code outside Pets.
	 *
	 * PHP 8.6 deprecates a class constant called "namespace", so on PHP 8.6
	 * declaring this one prints a deprecation notice. It goes in the next
	 * major release (#240).
	 *
	 * @deprecated 3.4.0 Use Petsync_Blocks::BLOCK_NAMESPACE.
	 */
	public const NAMESPACE = self::BLOCK_NAMESPACE;

	/**
	 * The shared greys, borders and surfaces every block stylesheet uses (#170).
	 */
	public const TOKENS_STYLE = 'petsync-tokens';

	private const BLOCKS = array(
		'pet-card',
		'pet-listing-grid',
		'pet-details',
		'pet-gallery',
		'pet-compare-bar',
		'pet-comparison',
		'pet-slider',
		'pet-filters',
		'pet-favorites-toggle',
		'pet-favorites-modal',
		// Inner blocks for pet-details (InnerBlocks + Block Bindings)
		'pet-actions',
		'pet-attributes',
		'pet-compatibility',
		'pet-health',
		'pet-adoption-cta',
		'adoption-action',
		'adoption-fee',
		'pet-tagline',
		'pet-breadcrumb',
		'back-to-top',
		'pet-toast',
	);

	/**
	 * Classes of the pet page sections left out when only their heading
	 * would show (#258): About, Health and Story.
	 *
	 * @var string[]
	 */
	private const DROPPABLE_SECTIONS = array(
		'pet-details__about',
		'pet-details__health-section',
		'pet-details__story',
	);

	/**
	 * Whether a pet block has rendered during this request.
	 *
	 * @var bool
	 */
	private bool $rendered_pet_block = false;

	/**
	 * Whether the global store, its state and frontend.css are loaded.
	 *
	 * @var bool
	 */
	private bool $interactivity_loaded = false;

	public function __construct() {
		add_action( 'init', array( $this, 'register_block_bindings' ) );
		add_action( 'init', array( $this, 'register_script_modules' ) );
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_interactivity' ) );
		add_action( 'send_headers', array( $this, 'keep_visitor_lists_out_of_page_caches' ) );
		add_filter( 'render_block_data', array( $this, 'note_pet_block' ) );
		add_filter( 'render_block_core/group', array( $this, 'drop_empty_pet_section' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_canvas_styles' ) );
	}

	// === Page caches ===

	/**
	 * Tell page caches not to store this page when a logged-out visitor with
	 * saved favorites or a comparison asks for it (#206).
	 *
	 * The page's state carries the visitor's lists, from their cookies, which
	 * a page cache ignores. A stored copy served them to every later visitor,
	 * and its start-up code saved them as each one's own. The common page
	 * cache plugins skip a page that defines DONOTCACHEPAGE; caches in front
	 * of WordPress read the headers.
	 *
	 * Every such page, not only pages with pets: whether this one shows any
	 * is not known yet. A cache still serves this visitor the copies it has;
	 * it only does not store the ones made for them.
	 *
	 * @since 3.2.0
	 *
	 * @return bool Whether the page was marked, for tests.
	 */
	public function keep_visitor_lists_out_of_page_caches(): bool {
		if ( is_user_logged_in() || ! Petsync_Helpers::visitor_has_saved_lists() ) {
			return false;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant page cache plugins read.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}

		return true;
	}

	// === Block Bindings ===

	public function register_block_bindings(): void {
		// Pet entity data — reads from hydrated pet fields.
		register_block_bindings_source(
			'petsync/pet-data',
			array(
				'label'              => __( 'Pet Data', 'shelterkit-pets' ),
				'get_value_callback' => array( $this, 'get_binding_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);

		// The shelter's own details, from before Shelter Details had a binding
		// source of its own. The shipped card uses that one now, but edited
		// card designs and content bound by hand still name this one, so it
		// stays registered for good and hands each binding over.
		register_block_bindings_source(
			'petsync/shelter',
			array(
				/* translators: In the block editor: an older source of the shelter's details, kept for designs that still use it. */
				'label'              => __( 'Shelter Details (older)', 'shelterkit-pets' ),
				'get_value_callback' => array( $this, 'get_shelter_binding_value' ),
				'uses_context'       => array(),
			)
		);

		// Adoption statistics — aggregate data for archive/landing pages.
		register_block_bindings_source(
			'petsync/adoption-stats',
			array(
				'label'              => __( 'Adoption Statistics', 'shelterkit-pets' ),
				'get_value_callback' => array( $this, 'get_stats_binding_value' ),
				'uses_context'       => array(),
			)
		);

		// The pet whose address was asked for, once it is no longer listed. It
		// says only that an adopted pet found a home, and nothing about any
		// other pet: see Unlisted_Pets.
		register_block_bindings_source(
			\Petsync\Core\Unlisted_Pets::BINDING_SOURCE,
			array(
				'label'              => __( 'Unlisted Pet', 'shelterkit-pets' ),
				'get_value_callback' => array( \Petsync\Core\Unlisted_Pets::class, 'binding_value' ),
				'uses_context'       => array(),
			)
		);
	}

	/**
	 * Resolve a binding to the older `petsync/shelter` source.
	 *
	 * Shelter Details has done this itself since 1.5.0, so each binding goes
	 * to ShelterKit_Profile::binding_value(), whose signature never changes.
	 * The one key Pets named differently, `contact`, is the profile's
	 * `address_phone`: the address and phone on one line, or whichever is
	 * filled in, and '' when neither is. The profile's is translatable.
	 *
	 * What changed in 3.5.0: a key the profile doesn't know keeps the block's
	 * saved text, as WordPress does for any binding it can't resolve, rather
	 * than printing nothing. And a button's link bound to the phone, email or
	 * website calls, writes or opens it, as the profile's source does.
	 *
	 * A blank field still prints an empty block here. Only the profile's own
	 * source leaves the block out, which is why the shipped card uses it.
	 *
	 * @since 3.5.0 Hands every binding to Shelter Details.
	 *
	 * @param array<string, mixed> $args           Binding args; `key` selects the field.
	 * @param WP_Block|null        $block_instance The bound block.
	 * @param string               $attribute_name The bound attribute.
	 * @return string|null The value, or null to keep the block's saved value.
	 */
	public function get_shelter_binding_value( array $args, $block_instance = null, string $attribute_name = 'content' ): ?string {
		if ( ! class_exists( 'ShelterKit_Profile' ) ) {
			return '';
		}

		if ( 'contact' === ( $args['key'] ?? null ) ) {
			$args['key'] = 'address_phone';
		}

		return \ShelterKit_Profile::binding_value( $args, $block_instance, $attribute_name );
	}

	/**
	 * Map a binding key that a previous version of the plugin wrote into post
	 * content onto its current canonical field name.
	 *
	 * A block binding serialises its field name INTO the post:
	 *
	 *   <!-- wp:paragraph {"metadata":{"bindings":{"content":{
	 *        "source":"petsync/pet-data","args":{"key":"special_needs"}}}}} -->
	 *
	 * So a binding key is stored data in the same way a block name or an enum
	 * value is, and renaming a canonical field silently empties every block
	 * already bound to it. A meta migration does not help — the stale name is
	 * in the user's content, not in a meta row.
	 *
	 * Aliasing rather than rewriting content: rewriting posts to repair our own
	 * rename is a far worse trade than carrying a few lines forever.
	 *
	 * Cumulative. Never remove an entry. The keys here are, by definition,
	 * names that no longer exist anywhere else in the codebase — so a
	 * search-and-replace during a future rename will not match them, and must
	 * not be allowed to.
	 *
	 * @param string $key Key as written in post content.
	 * @return string Current canonical field name.
	 */
	private static function resolve_legacy_binding_key( string $key ): string {
		$aliases = array(
			// Renamed 2026-08-09 (#42). Ours collided in spelling with the
			// provider's `special_needs`, which maps to our
			// `special_needs_detail` — the same word meaning different things
			// on either side of the boundary.
			'special_needs' => 'has_special_needs',
		);

		return $aliases[ $key ] ?? $key;
	}

	public function get_binding_value( array $args, WP_Block $block ): ?string {
		$post_id = $block->context['postId'] ?? get_the_ID();

		if ( ! $post_id || 'vcps_pet' !== get_post_type( $post_id ) ) {
			return $this->get_placeholder( $args['key'] ?? '' );
		}

		$key = self::resolve_legacy_binding_key( $args['key'] ?? '' );

		// Route through the get-pet ability so bindings and REST share
		// the same code path, respecting permission callbacks and hooks.
		// The ability uses Pet_Hydrator internally with per-request caching,
		// so repeated calls for the same post ID are effectively free.
		$ability = function_exists( 'wp_get_ability' )
			? wp_get_ability( 'petsync/get-pet' )
			: null;

		if ( $ability ) {
			$pet = $ability->execute( [ 'id' => (int) $post_id ] );

			if ( is_wp_error( $pet ) ) {
				return $this->get_placeholder( $key );
			}
		} else {
			// Fallback if Abilities API not available (e.g. WP < 6.9).
			$pet = \Petsync\Core\Pet_Hydrator::get( $post_id );
			if ( ! $pet ) {
				return $this->get_placeholder( $key );
			}
		}

		return self::format_binding_value( $key, $pet[ $key ] ?? null );
	}

	/**
	 * A hydrated value as the text a binding writes into a block.
	 *
	 * Shared by the front end and the editor preview, so the two cannot
	 * disagree about what a key shows.
	 *
	 * Null means "nothing to bind", and the block keeps its saved content.
	 * Lists other than bonded partners have no sensible single string, so they
	 * stay null. bonded_pair_names was listed among the binding keys while
	 * returning null too (#137), so a block bound to it showed whatever it had
	 * been saved with.
	 *
	 * @param string $key   Binding key, already resolved from any legacy alias.
	 * @param mixed  $value Hydrated value.
	 * @return string|null
	 */
	private static function format_binding_value( string $key, mixed $value ): ?string {
		if ( is_bool( $value ) ) {
			return $value ? __( 'Yes', 'shelterkit-pets' ) : __( 'No', 'shelterkit-pets' );
		}

		if ( 'bonded_pair_names' === $key && is_array( $value ) ) {
			$names = array_filter(
				array_map(
					static fn( $partner ): string => is_array( $partner ) ? (string) ( $partner['name'] ?? '' ) : '',
					$value
				),
				static fn( string $name ): bool => '' !== $name
			);

			return wp_sprintf( '%l', array_values( $names ) );
		}

		return is_scalar( $value ) ? (string) $value : null;
	}

	/**
	 * The preview pet's fields, for the editor's binding source.
	 *
	 * Localised rather than fetched so getValues() can stay synchronous — a
	 * binding source that resolves asynchronously renders empty and then pops,
	 * which on a design surface reads as a bug.
	 *
	 * Text only, as format_binding_value() renders it on the front end. A
	 * binding writes into a block attribute, so anything that is not a string
	 * has nowhere to go, and shipping the arrays would put a pet's whole gallery
	 * into an inline script for no benefit.
	 *
	 * @return array{label: string, id: int, fields: array<string, string>}
	 */
	private function get_preview_binding_data(): array {
		$pet = \Petsync\Core\Editor_Preview::preview_pet();

		$data = array(
			'label'  => __( 'Pet Data', 'shelterkit-pets' ),
			'id'     => $pet ? $pet->ID : 0,
			'fields' => array(),
		);

		if ( ! $pet ) {
			return $data;
		}

		foreach ( (array) \Petsync\Core\Pet_Hydrator::get( $pet->ID, 'full' ) as $key => $value ) {
			$text = self::format_binding_value( (string) $key, $value );
			if ( null !== $text ) {
				$data['fields'][ $key ] = $text;
			}
		}

		return $data;
	}

	private function get_placeholder( string $key ): string {
		$placeholders = array(
			'status' => __( '[Status]', 'shelterkit-pets' ),
			'animal' => __( '[Animal]', 'shelterkit-pets' ),
			'breed'  => __( '[Breed]', 'shelterkit-pets' ),
			'age'    => __( '[Age]', 'shelterkit-pets' ),
			'sex'    => __( '[Sex]', 'shelterkit-pets' ),
			'size'   => __( '[Size]', 'shelterkit-pets' ),
		);
		return $placeholders[ $key ] ?? '[' . ucfirst( str_replace( '_', ' ', $key ) ) . ']';
	}

	/**
	 * Get adoption stats value for block bindings.
	 *
	 * Routes through the Abilities API so bindings and REST share
	 * the same code path, following the shelter plugin pattern.
	 *
	 * Supports keys:
	 *   available_count, available_by_species, species_count,
	 *   newest_pet_name, total_pets, last_sync
	 *
	 * @param array    $args  Binding args including 'key'.
	 * @param WP_Block $block Block instance.
	 * @return string|null
	 */
	public function get_stats_binding_value( array $args, WP_Block $block ): ?string {
		$key    = $args['key'] ?? '';
		$status = $args['status'] ?? 'available';

		if ( ! $key ) {
			return null;
		}

		// Route through Abilities API if available.
		$ability = wp_get_ability( 'petsync/get-adoption-stats' );
		if ( $ability ) {
			// Cache the stats result per-request to avoid duplicate calls
			// when multiple stats bindings are on the same page.
			static $stats_cache = [];
			$cache_key          = $status;

			if ( ! isset( $stats_cache[ $cache_key ] ) ) {
				$result                    = $ability->execute( [ 'status' => $status ] );
				$stats_cache[ $cache_key ] = is_wp_error( $result ) ? [] : $result;
			}

			$stats = $stats_cache[ $cache_key ];

			if ( isset( $stats[ $key ] ) ) {
				$value = $stats[ $key ];

				// Format arrays/objects for display.
				if ( 'species_counts' === $key && is_array( $value ) ) {
					// For a specific species, check for 'species' arg.
					$species = $args['species'] ?? null;
					if ( $species ) {
						return isset( $value[ $species ] ) ? (string) $value[ $species ] : '0';
					}
					// Otherwise format as "Dogs: 23, Cats: 8".
					$parts = [];
					foreach ( $value as $name => $count ) {
						$parts[] = $name . ': ' . $count;
					}
					return implode( ', ', $parts );
				}

				return is_scalar( $value ) ? (string) $value : null;
			}
		}

		// Placeholder for editor preview.
		$placeholders = [
			'available_count'      => '42',
			'available_by_species' => '23 Dogs, 12 Cats, 7 Rabbits',
			'species_counts'       => '23',
			'newest_pet_name'      => 'Buddy',
			'total_pets'           => '58',
			'last_sync'            => '',
		];
		return $placeholders[ $key ] ?? '[' . ucfirst( str_replace( '_', ' ', $key ) ) . ']';
	}

	// === Block Registration ===

	public function register_blocks(): void {
		$blocks_dir = PETSYNC_DIR . 'blocks/';

		// Registered before the blocks, and made a dependency of each block's
		// stylesheet below, so it loads wherever a block's styles do: the page,
		// the editor canvas and the kennel card sheet.
		wp_register_style( self::TOKENS_STYLE, PETSYNC_URL . 'assets/css/tokens.css', array(), PETSYNC_VERSION );

		// A block with no Accent of its own takes the accent every ShelterKit
		// block shares, which Shelter Details prints on :root: the Brand
		// color, else the theme's button colors (shelterkit-profile#12).
		// tokens.css reads it; nothing is added here.

		// Each block's own Accent, written on its wrapper by
		// get_block_wrapper_attributes(), as core writes a block's colors.
		WP_Block_Supports::get_instance()->register(
			'petsync-accent',
			array( 'apply' => array( self::class, 'apply_accent_support' ) )
		);

		// The class that lets a block's chosen Size reach its inner text.
		WP_Block_Supports::get_instance()->register(
			'petsync-size',
			array( 'apply' => array( self::class, 'apply_size_support' ) )
		);

		foreach ( self::BLOCKS as $block_name ) {
			$block_path = $blocks_dir . $block_name;

			if ( ! file_exists( $block_path . '/block.json' ) ) {
				continue;
			}

			// Register with render callback for server-side rendering.
			$block_type = register_block_type( $block_path );

			// Core loads translations for a block.json editor script only when
			// its .asset.php lists wp-i18n, and with no build step there is no
			// .asset.php. Without this, pet-details' editor strings would stay
			// English however completely translate.wordpress.org translated them.
			if ( $block_type ) {
				foreach ( $block_type->editor_script_handles as $handle ) {
					wp_set_script_translations( $handle, 'shelterkit-pets' );
				}
				foreach ( $block_type->style_handles as $handle ) {
					$style = wp_styles()->query( $handle );
					if ( $style && ! in_array( self::TOKENS_STYLE, $style->deps, true ) ) {
						$style->deps[] = self::TOKENS_STYLE;
					}
				}
			}
		}
	}

	// === Accent (#168) ===

	/**
	 * A color chosen in a block attribute, as a CSS value.
	 *
	 * @deprecated 3.5.0 Use ShelterKit_Profile::block_color(), the same
	 *                   function, shared by every ShelterKit plugin. Kept
	 *                   until the next major release.
	 *
	 * @param mixed $slug   Palette slug, as withColors() stores it.
	 * @param mixed $custom Custom color.
	 * @return string A CSS color, or '' when neither is one.
	 */
	public static function block_color( $slug, $custom ): string {
		return \ShelterKit_Profile::block_color( $slug, $custom );
	}

	/**
	 * A hex color, or '' for anything else.
	 *
	 * @deprecated 3.5.0 Use ShelterKit_Profile::block_color( null, $color ).
	 *                   Kept until the next major release.
	 *
	 * @param mixed $color Candidate.
	 */
	public static function hex_color( $color ): string {
		return is_string( $color ) && 1 === preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color ) ? $color : '';
	}

	/**
	 * The style that gives a block the accent chosen under Styles → Accent.
	 *
	 * With it, the accent's color as text on the page, which Shelter Details
	 * works out for this accent (ShelterKit_Profile::accent_text()), so the
	 * block's links and selected states follow its own accent, not the shared
	 * one. Where it can't be worked out, tokens.css mixes 70% of the accent
	 * with the text color around it.
	 *
	 * @since 3.5.0 Adds --petsync-accent-text.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string Declarations, each ending in `;`, since wrapper styles
	 *                are joined with a bare space, or '' when none is chosen.
	 */
	public static function accent_style( array $attributes ): string {
		$color = \ShelterKit_Profile::block_color( $attributes['accentColor'] ?? null, $attributes['customAccentColor'] ?? null );
		if ( '' === $color ) {
			return '';
		}

		$text = \ShelterKit_Profile::accent_text( $color );
		return '--petsync-accent:' . $color . ';' . ( '' === $text ? '' : '--petsync-accent-text:' . $text . ';' );
	}

	/**
	 * The block support that writes a pet block's Accent on its wrapper.
	 *
	 * Core calls this for every block that builds its wrapper with
	 * get_block_wrapper_attributes(), so it answers only for the plugin's
	 * blocks that have the setting.
	 *
	 * @param WP_Block_Type        $block_type Block type.
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array<string, string>
	 */
	public static function apply_accent_support( $block_type, $attributes ): array {
		if (
			! $block_type instanceof WP_Block_Type
			|| ! str_starts_with( (string) $block_type->name, self::BLOCK_NAMESPACE . '/' )
			|| ! isset( $block_type->attributes['accentColor'] )
			|| ! is_array( $attributes )
		) {
			return array();
		}

		$style = self::accent_style( $attributes );
		return '' === $style ? array() : array( 'style' => $style );
	}

	/**
	 * The shelter's Brand color from Shelter Details, or ''.
	 *
	 * @deprecated 3.5.0 Use ShelterKit_Profile::brand_color(). Kept until the
	 *                   next major release.
	 */
	public static function brand_color(): string {
		return \ShelterKit_Profile::brand_color();
	}

	/**
	 * The stylesheet that made the Brand color the accent, or ''.
	 *
	 * @deprecated 3.5.0 Nothing prints it any more: Shelter Details prints the
	 *                   accent every ShelterKit block shares, which tokens.css
	 *                   reads. Kept, unchanged, until the next major release.
	 */
	public static function brand_color_css(): string {
		$brand = self::brand_color();
		if ( '' === $brand ) {
			return '';
		}
		return ':root{--petsync-accent:' . $brand . ';--petsync-accent-dark:color-mix(in srgb,' . $brand . ' 85%,#000);}';
	}

	// === Text size (#169) ===

	/**
	 * Class name a block's wrapper gets when it has a Size chosen.
	 *
	 * tokens.css keys the switch to the chosen size on it. Core's own marks
	 * (a has-*-font-size class, an inline font-size) are not enough: Pet
	 * Slider's name and meta size settings add both a class and a style
	 * containing "font-size".
	 */
	public const SIZED_CLASS = 'petsync-sized';

	/**
	 * Whether the block has a Size chosen: a theme size or a custom one.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function has_chosen_size( array $attributes ): bool {
		$custom = $attributes['style']['typography']['fontSize'] ?? '';

		return ( is_string( $attributes['fontSize'] ?? null ) && '' !== $attributes['fontSize'] )
			|| ( is_scalar( $custom ) && '' !== (string) $custom );
	}

	/**
	 * Block support: the SIZED_CLASS on a pet block with a Size chosen.
	 *
	 * Only this plugin's blocks that offer Typography → Size get it.
	 *
	 * @param WP_Block_Type|mixed $block_type Block type being rendered.
	 * @param array|mixed         $attributes Its attributes.
	 * @return array<string, string>
	 */
	public static function apply_size_support( $block_type, $attributes ): array {
		if (
			! $block_type instanceof WP_Block_Type
			|| ! str_starts_with( (string) $block_type->name, self::BLOCK_NAMESPACE . '/' )
			|| ! block_has_support( $block_type, array( 'typography', 'fontSize' ) )
			|| ! is_array( $attributes )
			|| ! self::has_chosen_size( $attributes )
		) {
			return array();
		}

		return array( 'class' => self::SIZED_CLASS );
	}

	// === Pet Slider card gap and corners (#171) ===

	/**
	 * What every slider wrote before the standard controls, when nothing
	 * else sets these, so an untouched slider looks exactly as it did.
	 */
	private const SLIDER_DEFAULT_GAP    = '16px';
	private const SLIDER_DEFAULT_RADIUS = '12px';

	/**
	 * Card gap and corner radius for a Pet Slider.
	 *
	 * Each comes from the first of these that sets it:
	 *  1. the block's own Block spacing and Radius;
	 *  2. cardGap / cardBorderRadius, which a slider saved before these were
	 *     the standard controls still carries until it is next saved;
	 *  3. Styles → Blocks → Pet Slider. Core prints neither value from there
	 *     for this block — the gap needs layout support, and the radius
	 *     would land on the wrapper, not the cards;
	 *  4. the defaults.
	 *
	 * 'radius' is a full border-radius value. When the corners differ, the
	 * image's top edge needs its own pair, 'radius_top'; otherwise that is ''.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array{gap: string, radius: string, radius_top: string, flush_cards: bool, flush_radius: bool}
	 */
	public static function slider_card_styling( array $attributes ): array {
		$global      = null;
		$from_global = static function ( array $path ) use ( &$global ) {
			if ( null === $global ) {
				$styles = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();
				$node   = is_array( $styles ) ? ( $styles['blocks']['petsync/pet-slider'] ?? null ) : null;
				$global = is_array( $node ) ? $node : array();
			}

			return _wp_array_get( $global, $path );
		};

		$gap = self::slider_css_value( $attributes['style']['spacing']['blockGap'] ?? null )
			?? self::slider_legacy_px( $attributes['cardGap'] ?? null )
			?? self::slider_css_value( self::slider_horizontal_gap( $from_global( array( 'spacing', 'blockGap' ) ) ) )
			?? self::SLIDER_DEFAULT_GAP;

		$fallback = self::slider_legacy_px( $attributes['cardBorderRadius'] ?? null );
		$corners  = self::slider_corners( $attributes['style']['border']['radius'] ?? null, $fallback );

		if ( null === $corners && null !== $fallback ) {
			$corners = array_fill( 0, 4, $fallback );
		}

		$corners ??= self::slider_corners( $from_global( array( 'border', 'radius' ) ), null )
			?? array_fill( 0, 4, self::SLIDER_DEFAULT_RADIUS );

		$same = 1 === count( array_unique( $corners ) );

		return array(
			'gap'          => $gap,
			'radius'       => $same ? $corners[0] : implode( ' ', $corners ),
			'radius_top'   => $same ? '' : $corners[0] . ' ' . $corners[1],
			'flush_cards'  => self::slider_is_zero( $gap ),
			'flush_radius' => 4 === count( array_filter( $corners, static fn( string $corner ): bool => self::slider_is_zero( $corner ) ) ),
		);
	}

	/**
	 * A saved style value as CSS: a preset reference becomes its custom
	 * property, anything that could end the declaration is refused.
	 *
	 * @param mixed $value Value from a block's or Global Styles' style object.
	 */
	private static function slider_css_value( mixed $value ): ?string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}

		$value = trim( (string) $value );

		if ( preg_match( '/^var:preset\|([a-z0-9-]+)\|([a-z0-9-]+)$/', $value, $preset ) ) {
			return 'var(--wp--preset--' . $preset[1] . '--' . $preset[2] . ')';
		}

		// A unit-less number is how a control's raw value can arrive.
		if ( is_numeric( $value ) ) {
			return 0.0 === (float) $value ? '0' : $value . 'px';
		}

		return preg_match( '/^[a-z0-9.%\s,+*\/()-]+$/i', $value ) ? $value : null;
	}

	/**
	 * A pre-3.3.0 cardGap / cardBorderRadius number, in pixels, as the
	 * slider always read it (absint).
	 *
	 * @param mixed $value Saved attribute.
	 */
	private static function slider_legacy_px( mixed $value ): ?string {
		return is_numeric( $value ) ? absint( $value ) . 'px' : null;
	}

	/**
	 * A gap saved per axis ({ top, left }) applies its horizontal part: the
	 * cards sit side by side.
	 *
	 * @param mixed $value Block spacing value.
	 */
	private static function slider_horizontal_gap( mixed $value ): mixed {
		return is_array( $value ) ? ( $value['left'] ?? $value['top'] ?? null ) : $value;
	}

	/**
	 * Four corners (top left, top right, bottom right, bottom left) from a
	 * radius that is one value or one per corner. A corner left unset in the
	 * per-corner form takes $missing, else the default.
	 *
	 * @param mixed       $radius  Radius from a style object.
	 * @param string|null $missing Value for a corner the object leaves out.
	 * @return list<string>|null Null when the radius sets nothing usable.
	 */
	private static function slider_corners( mixed $radius, ?string $missing ): ?array {
		if ( ! is_array( $radius ) ) {
			$value = self::slider_css_value( $radius );

			return null === $value ? null : array_fill( 0, 4, $value );
		}

		$corners = array();
		$set     = false;

		foreach ( array( 'topLeft', 'topRight', 'bottomRight', 'bottomLeft' ) as $corner ) {
			$value     = self::slider_css_value( $radius[ $corner ] ?? null );
			$set       = $set || null !== $value;
			$corners[] = $value ?? $missing ?? self::SLIDER_DEFAULT_RADIUS;
		}

		return $set ? $corners : null;
	}

	/**
	 * Whether a CSS length is zero: 0, 0px, 0rem, 0.0em and the like.
	 *
	 * @param string $value CSS value.
	 */
	private static function slider_is_zero( string $value ): bool {
		return 1 === preg_match( '/^0*\.?0+(?:[a-z]+|%)?$/i', $value );
	}

	// === Interactivity API ===

	/**
	 * Register the script modules on every request, the editor's included,
	 * so a block's viewScriptModule resolves wherever the block renders (#175).
	 */
	public function register_script_modules(): void {
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';

		\Petsync\Blocks\register_script_modules();
	}

	public function enqueue_interactivity(): void {
		if ( $this->rendered_pet_block || $this->should_enqueue() ) {
			$this->load_interactivity();
		}
	}

	/**
	 * Load the global store for a pet block should_enqueue() did not foresee.
	 *
	 * should_enqueue() decides from the request and the queried post, so it
	 * cannot see a pet block in a template part on a post or an archive, in a
	 * synced pattern or in a widget. Without the global store's state every
	 * favorite and compare button on the page throws, and the grid's filters
	 * stop with them.
	 *
	 * A block theme renders its whole template before wp_head, so the flag is
	 * set by the time enqueue_interactivity() runs and the load happens there,
	 * as it always has for pages. A classic theme renders content after
	 * wp_head; it also prints the import map and script modules in the
	 * footer, so loading while the block renders is still in time.
	 *
	 * The store's state is registered at once either way. WordPress works out
	 * each block's directives as the block renders, from the state registered
	 * by then, and it prints the state only in the footer. Before #264, a block
	 * theme's blocks rendered without it, so the favorites count, the compare
	 * bar's visibility and every shared favorite and compare value came out
	 * empty until the scripts ran.
	 *
	 * @param mixed $parsed_block The block about to render.
	 * @return mixed The block, unchanged.
	 */
	public function note_pet_block( mixed $parsed_block ): mixed {
		if ( is_array( $parsed_block ) && str_starts_with( (string) ( $parsed_block['blockName'] ?? '' ), self::BLOCK_NAMESPACE . '/' ) ) {
			$this->rendered_pet_block = true;

			if ( did_action( 'wp_enqueue_scripts' ) ) {
				$this->load_interactivity();
			} else {
				self::register_store_state();
			}
		}

		return $parsed_block;
	}

	/**
	 * Leave out a pet page section that has nothing under its heading (#258).
	 *
	 * The pet page's About, Health and Story sections are groups holding a
	 * heading and a block that prints the pet's details. The heading is a
	 * block of its own, so it printed even when the block beside it printed
	 * nothing: a pet with no health details showed "Health" over empty space,
	 * and one with no description showed "Meet Biscuit". This reads the group
	 * as rendered, so it also covers a site that edited the template or Pet
	 * Details' inner blocks, and a section someone added text to stays.
	 *
	 * @since 3.5.1
	 *
	 * @param mixed $block_content The group's HTML.
	 * @param mixed $block         The parsed group.
	 * @return mixed The HTML, or '' for a section with only headings.
	 */
	public function drop_empty_pet_section( mixed $block_content, mixed $block ): mixed {
		if ( ! is_string( $block_content ) || ! is_array( $block ) ) {
			return $block_content;
		}
		$classes = preg_split( '/\s+/', (string) ( $block['attrs']['className'] ?? '' ) );
		if ( ! array_intersect( self::DROPPABLE_SECTIONS, (array) $classes ) ) {
			return $block_content;
		}

		$body = (string) preg_replace( '#<h[1-6]\b[^>]*>.*?</h[1-6]>#is', '', $block_content );
		if ( preg_match( '#<(img|picture|video|audio|iframe|embed|object|svg|input|select|textarea)\b#i', $body ) ) {
			return $block_content;
		}

		// Spaces, including the non-breaking ones an emptied paragraph keeps.
		$text = html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return '' === (string) preg_replace( '/[\s\x{00A0}]+/u', '', $text ) ? '' : $block_content;
	}

	private function load_interactivity(): void {
		if ( $this->interactivity_loaded ) {
			return;
		}
		$this->interactivity_loaded = true;

		// The global store serves blocks with no script of their own, such
		// as Pet Actions' favorite and compare buttons.
		wp_enqueue_script_module( 'petsync-store' );
		self::register_store_state();

		// Enqueue minimal styles.
		wp_enqueue_style(
			self::BLOCK_NAMESPACE . '-frontend',
			PETSYNC_URL . 'assets/css/frontend.css',
			array( self::TOKENS_STYLE ),
			PETSYNC_VERSION
		);
	}

	/**
	 * Register the global store's state and config, once per request.
	 *
	 * Whether it ran is read from the config itself rather than a flag, so a
	 * fresh WP_Interactivity_API, as the tests make, gets it again.
	 *
	 * @since 3.5.1
	 */
	private static function register_store_state(): void {
		if ( isset( wp_interactivity_config( 'petsync' )['restUrl'] ) ) {
			return;
		}
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
		\Petsync\Blocks\register_stores();
	}

	private function should_enqueue(): bool {
		// Always enqueue on pet-related archives/singles.
		if ( is_singular( 'vcps_pet' ) || is_post_type_archive( 'vcps_pet' ) ) {
			return true;
		}

		// Check pet taxonomy archives.
		foreach ( Petsync_Helpers::TAXONOMIES as $taxonomy ) {
			if ( is_tax( $taxonomy ) ) {
				return true;
			}
		}

		// Check if viewing a comparison URL.
		if ( Petsync_Helpers::has_query_param( 'compare' ) ) {
			return true;
		}

		// Check for pet blocks in current post content. has_block() needs a
		// full block name followed by a space, so has_block( 'petsync/' )
		// never matched: a pet block in a post or on a classic theme's page
		// went without the global store.
		$post = get_post();
		if ( $post && str_contains( $post->post_content, '<!-- wp:' . self::BLOCK_NAMESPACE . '/' ) ) {
			return true;
		}

		// For FSE themes: check if any registered pet block will render.
		// This hooks earlier than template rendering, so we check broadly.
		if ( wp_is_block_theme() ) {
			// On front page, home, or any page that might have our blocks in templates.
			if ( is_front_page() || is_home() || is_page() ) {
				return true;
			}
		}

		// Fallback: check if this is the front page (static or otherwise).
		if ( is_front_page() ) {
			return true;
		}

		// 404 pages may have pet blocks in the template (e.g. slider).
		if ( is_404() ) {
			return true;
		}

		return false;
	}

	// === Editor Assets ===

	public function enqueue_editor_assets(): void {
		// Main blocks registration script.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-blocks-editor',
			PETSYNC_URL . 'assets/js/blocks-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', 'wp-data', 'wp-core-data' ),
			PETSYNC_VERSION,
			true
		);

		// Editor-side resolution for petsync/pet-data bindings. Without this the
		// editor shows a bound block's saved content, which on the kennel card
		// is empty — see Editor_Preview for why the server cannot cover this.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-bindings-editor',
			PETSYNC_URL . 'assets/js/bindings-editor.js',
			array( 'wp-blocks' ),
			PETSYNC_VERSION,
			true
		);

		wp_add_inline_script(
			self::BLOCK_NAMESPACE . '-bindings-editor',
			'window.petsyncPreviewPet = ' . wp_json_encode( $this->get_preview_binding_data() ) . ';',
			'before'
		);

		// Slider block editor controls.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-slider-editor',
			PETSYNC_URL . 'blocks/pet-slider/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-hooks', 'wp-compose', 'wp-data' ),
			PETSYNC_VERSION,
			true
		);

		// Listing grid block editor controls.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-listing-grid-editor',
			PETSYNC_URL . 'blocks/pet-listing-grid/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-hooks', 'wp-compose' ),
			PETSYNC_VERSION,
			true
		);

		// The Accent panel under Styles, for every pet block that has the
		// setting (#168).
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-accent-editor',
			PETSYNC_URL . 'assets/js/accent-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n', 'wp-hooks', 'wp-compose' ),
			PETSYNC_VERSION,
			true
		);

		// The class that lets a chosen Size reach the text inside a pet block
		// while editing (#169). No strings, so no translations.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-size-editor',
			PETSYNC_URL . 'assets/js/size-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-hooks', 'wp-compose' ),
			PETSYNC_VERSION,
			true
		);

		// A script's __() strings load from the WordPress.org language packs
		// only once its handle is tied to the text domain. Without this the
		// editor stays in English however much of it has been translated.
		foreach ( array( '-blocks-editor', '-slider-editor', '-listing-grid-editor', '-accent-editor' ) as $suffix ) {
			wp_set_script_translations( self::BLOCK_NAMESPACE . $suffix, 'shelterkit-pets' );
		}

		// Binding helper sidebar script.
		wp_enqueue_script(
			self::BLOCK_NAMESPACE . '-binding-helper',
			PETSYNC_URL . 'assets/js/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ),
			PETSYNC_VERSION,
			true
		);

		wp_localize_script(
			self::BLOCK_NAMESPACE . '-binding-helper',
			'petsyncEditor',
			array(
				'bindingKeys' => $this->get_binding_keys(),
			)
		);
	}

	/**
	 * Styles for block previews in the editor canvas.
	 *
	 * On enqueue_block_assets rather than enqueue_block_editor_assets: the
	 * canvas is an iframe, and WordPress copies outer-frame styles into it only
	 * as a fallback, logging "was added to the iframe incorrectly" on every
	 * editor load. This hook also fires on the front end, where preview styles
	 * do not belong, hence the admin check.
	 */
	public function enqueue_canvas_styles(): void {
		if ( ! is_admin() ) {
			return;
		}

		wp_enqueue_style(
			self::BLOCK_NAMESPACE . '-editor',
			PETSYNC_URL . 'assets/css/editor.css',
			array( self::TOKENS_STYLE ),
			PETSYNC_VERSION
		);
	}

	private function get_binding_keys(): array {
		$keys = array();

		// Taxonomy keys.
		foreach ( array_keys( Petsync_Helpers::TAXONOMIES ) as $key ) {
			$keys[] = array(
				'key'    => $key,
				'type'   => 'taxonomy',
				'source' => 'petsync/pet-data',
				'desc'   => sprintf( /* translators: %s: pet field name */ __( 'Pet %s', 'shelterkit-pets' ), ucfirst( $key ) ),
			);
		}

		// API-sourced display fields (read from stored JSON).
		$api_fields = array(
			'weight'               => 'Weight',
			'adoption_fee'         => 'Adoption Fee (raw)',
			'numerical_age'        => 'Age (human readable)',
			'youtube_url'          => 'YouTube URL',
			'adoption_form_url'    => 'Adoption Application URL',
			'special_needs_detail' => 'Special Needs Description',
			'coat_pattern'         => 'Coat Pattern',
			'secondary_color'      => 'Secondary Color',
			'tertiary_color'       => 'Tertiary Color',
			'ok_with_dogs'         => 'Good with Dogs (tristate)',
			'ok_with_cats'         => 'Good with Cats (tristate)',
			'ok_with_kids'         => 'Good with Kids (tristate)',
			'shots_current'        => 'Shots Current (tristate)',
			'spayed_neutered'      => 'Spayed/Neutered (tristate)',
			'housebroken'          => 'Housebroken (tristate)',
			'has_special_needs'    => 'Has Special Needs (tristate)',
			'hypoallergenic'       => 'Hypoallergenic (tristate)',
			'declawed'             => 'Declawed (tristate)',
		);

		// Not offered for binding: a staff-only field renders empty for every
		// visitor, so a template that used one would look broken rather than
		// private.
		$api_fields = array_diff_key( $api_fields, array_flip( \Petsync\Core\Pet_Hydrator::staff_only_fields() ) );

		foreach ( $api_fields as $key => $desc ) {
			$keys[] = array(
				'key'    => $key,
				'type'   => 'api_field',
				'source' => 'petsync/pet-data',
				'desc'   => $desc,
			);
		}

		// Computed keys.
		$computed = array(
			'name'                   => 'Pet Name',
			'image'                  => 'Pet Photo URL',
			'url'                    => 'Pet Details URL',
			'tagline'                => 'Quick Facts Tagline',
			'compatibility'          => 'Compatibility Summary',
			'description'            => 'Pet Description/Story',
			'story_title'            => '"Meet [Name]" Title',
			'adoption_title'         => '"Adopt [Name]" Title',
			'adoption_fee_formatted' => 'Formatted Adoption Fee',
			'has_adoption_info'      => 'Has Adoption Info (boolean)',
			'archive_url'            => 'Pet Archive URL',
			'gallery_count'          => 'Gallery Photo Count',
			'is_new'                 => 'New Pet Badge (last 7 days)',
			'favorited'              => 'Is Favorited (boolean)',
			'is_bonded_pair'         => 'Is Bonded Pair (boolean)',
			'bonded_pair_names'      => 'Bonded Pair Partner Names',
			'bonded_pair_summary'    => 'Bonded Pair Sentence (empty when not bonded)',
			'special_needs_summary'  => 'Special Needs Summary Label',
		);

		foreach ( $computed as $key => $desc ) {
			$keys[] = array(
				'key'    => $key,
				'type'   => 'computed',
				'source' => 'petsync/pet-data',
				'desc'   => $desc,
			);
		}

		// Adoption stats keys (petsync/adoption-stats source).
		$stats = array(
			'available_count'      => 'Total Available Pets',
			'available_by_species' => 'Available by Species (formatted)',
			'species_counts'       => 'Species Count (use with species arg)',
			'newest_pet_name'      => 'Newest Pet Name',
			'total_pets'           => 'Total Pets (all statuses)',
			'last_sync'            => 'Last Sync Timestamp',
		);

		foreach ( $stats as $key => $desc ) {
			$keys[] = array(
				'key'    => $key,
				'type'   => 'stats',
				'source' => 'petsync/adoption-stats',
				'desc'   => $desc,
			);
		}

		return $keys;
	}
}
