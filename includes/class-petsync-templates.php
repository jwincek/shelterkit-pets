<?php
/**
 * ShelterKit Pets Templates
 *
 * Registers block templates for pet archive and single views.
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Templates {

	/**
	 * The `wp_theme` term this plugin's templates are filed under.
	 *
	 * The Site Editor stores a customized plugin template as a wp_template or
	 * wp_template_part post assigned to a wp_theme term named after the plugin
	 * — not after the active theme. That term name is therefore a STORAGE KEY,
	 * not a label: change it and every existing customization stops being
	 * found, silently, and the front end quietly falls back to the bundled
	 * file.
	 *
	 * That happened twice before 2.0, because the name was written out in
	 * three separate places and only some of them were updated. It lives here
	 * now so a rename is one edit. Renaming it also needs a migration that
	 * re-files existing customizations under the new name, as migrations 4 and
	 * 5 did until 3.0.0 removed them.
	 */
	public const THEME_NAMESPACE = 'shelterkit-pets';

	/**
	 * The gradient every release before 3.5.0 gave the Adopt card.
	 *
	 * The pet template and the editor's Adopt block both wrote it, with white
	 * text, into the card's group as colors of its own. Migration 15 removes
	 * it from saved copies. It names what was written, so never change it.
	 */
	public const OLD_ADOPT_CARD_GRADIENT = 'linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)';

	/**
	 * The text color written with it.
	 */
	private const OLD_ADOPT_CARD_TEXT = '#ffffff';

	public function __construct() {
		add_filter( 'get_block_templates', array( $this, 'add_templates' ), 10, 3 );
		add_filter( 'pre_get_block_file_template', array( $this, 'get_template' ), 10, 3 );
	}

	public function add_templates( array $templates, array $query, string $template_type ): array {
		if ( 'wp_template' === $template_type ) {
			$plugin_items = $this->get_plugin_templates();
		} elseif ( 'wp_template_part' === $template_type ) {
			$plugin_items = $this->get_plugin_template_parts();
		} else {
			return $templates;
		}

		foreach ( $plugin_items as $slug => $data ) {
			// Skip if specific template requested and this isn't it.
			if ( ! empty( $query['slug__in'] ) && ! in_array( $slug, $query['slug__in'], true ) ) {
				continue;
			}

			// Skip if already exists in theme.
			$exists = false;
			foreach ( $templates as $template ) {
				if ( $template->slug === $slug ) {
					$exists = true;
					break;
				}
			}

			if ( ! $exists ) {
				$templates[] = $this->get_customized_template( $slug, $template_type )
					?? $this->build_template_object( $slug, $data, $template_type );
			}
		}

		return $templates;
	}

	public function get_template( $template, string $id, string $template_type ) {
		if ( $template ) {
			return $template;
		}

		$parts = explode( '//', $id );
		$slug  = $parts[1] ?? $parts[0];

		if ( 'wp_template' === $template_type ) {
			$plugin_items = $this->get_plugin_templates();
		} elseif ( 'wp_template_part' === $template_type ) {
			$plugin_items = $this->get_plugin_template_parts();
		} else {
			return $template;
		}

		if ( ! isset( $plugin_items[ $slug ] ) ) {
			return $template;
		}

		$result = $this->build_template_object( $slug, $plugin_items[ $slug ], $template_type );

		// Echo back the requested theme namespace. The Site Editor injects
		// the ACTIVE theme into template-part blocks on save (and core only
		// renders parts whose theme matches the active theme), so lookups
		// for our parts arrive as e.g. `{active-theme}//pet-floating-ui`.
		// Answering with our own namespace would make the editor treat the
		// part as missing because the returned ID differs from the request.
		$requested_theme = count( $parts ) > 1 ? $parts[0] : null;
		if ( $requested_theme && $requested_theme !== $result->theme ) {
			$result->id    = $id;
			$result->theme = $requested_theme;
		}

		return $result;
	}

	/**
	 * Find a user-customized version of a plugin template.
	 *
	 * The Site Editor saves customizations as wp_template/wp_template_part
	 * posts filed under this plugin's wp_theme term — not the active
	 * theme's — so the default front-end template query never sees them.
	 * Without this lookup the front end always renders the bundled file
	 * and silently ignores editor customizations.
	 */
	private function get_customized_template( string $slug, string $type ): ?WP_Block_Template {
		$posts = get_posts(
			array(
				'post_type'      => $type,
				'name'           => $slug,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => self::THEME_NAMESPACE,
				),
				),
			)
		);

		if ( ! $posts ) {
			return null;
		}

		$template = _build_block_template_result_from_post( $posts[0] );

		return $template instanceof WP_Block_Template ? $template : null;
	}

	private function get_plugin_templates(): array {
		return array(
			'archive-vcps_pet'  => array(
				'title'       => __( 'Pet Archive', 'shelterkit-pets' ),
				'description' => __( 'Displays the pet adoption listings.', 'shelterkit-pets' ),
				'post_types'  => array( 'vcps_pet' ),
			),
			'single-vcps_pet'   => array(
				'title'       => __( 'Single Pet', 'shelterkit-pets' ),
				'description' => __( 'Displays a single adoptable pet.', 'shelterkit-pets' ),
				'post_types'  => array( 'vcps_pet' ),
			),
			// Shown at an unlisted pet's address instead of the theme's 404
			// page, so not offered for any post. Unlisted_Pets::ADOPTED_TEMPLATE
			// and UNLISTED_TEMPLATE name them.
			'adopted-vcps_pet'  => array(
				'title'       => __( 'Adopted Pet', 'shelterkit-pets' ),
				'description' => __( 'Shown at the address of a pet that was adopted and is no longer listed. The heading names the pet.', 'shelterkit-pets' ),
			),
			'unlisted-vcps_pet' => array(
				'title'       => __( 'Unlisted Pet', 'shelterkit-pets' ),
				'description' => __( 'Shown at the address of a pet that is no longer listed for any reason other than adoption. It does not name the pet or say why it left.', 'shelterkit-pets' ),
			),
		);
	}

	private function get_plugin_template_parts(): array {
		return array(
			'pet-floating-ui' => array(
				'title'       => __( 'Pet Floating UI', 'shelterkit-pets' ),
				'description' => __( 'Favorites modal and compare bar — shared across pet templates.', 'shelterkit-pets' ),
				'area'        => 'uncategorized',
			),
			'kennel-card'     => array(
				'title'       => __( 'Kennel Card', 'shelterkit-pets' ),
				'description' => __( 'The printed card for a kennel or cage. Edit it here and every card printed from Pets → Kennel Cards follows this layout.', 'shelterkit-pets' ),
				'area'        => 'uncategorized',
			),
		);
	}

	/**
	 * A shipped template's or template part's block markup, its text in the
	 * site's language.
	 *
	 * Each is a PHP file that prints its markup with the text passed through
	 * esc_html_e(), the way WordPress's own themes write patterns. They were
	 * .html files read as they were, so their text stayed in English on a
	 * translated site and never reached translators (#180).
	 *
	 * @since 3.2.0
	 *
	 * @param string $dir  'templates' or 'parts'.
	 * @param string $slug The file's name, without .php.
	 * @return string The markup, or '' if there is no such file.
	 */
	public static function markup( string $dir, string $slug ): string {
		$file = PETSYNC_DIR . $dir . '/' . $slug . '.php';
		if ( ! in_array( $dir, array( 'templates', 'parts' ), true ) || ! is_file( $file ) ) {
			return '';
		}

		ob_start();
		( static function () use ( $file ): void {
			include $file;
		} )();

		return (string) ob_get_clean();
	}

	private function build_template_object( string $slug, array $data, string $type = 'wp_template' ): WP_Block_Template {
		$content = self::markup( 'wp_template_part' === $type ? 'parts' : 'templates', $slug );

		$template                 = new WP_Block_Template();
		$template->id             = self::THEME_NAMESPACE . '//' . $slug;
		$template->theme          = self::THEME_NAMESPACE;
		$template->slug           = $slug;
		$template->source         = 'plugin';
		$template->type           = $type;
		$template->title          = $data['title'];
		$template->description    = $data['description'] ?? '';
		$template->status         = 'publish';
		$template->has_theme_file = true;
		$template->is_custom      = false;
		$template->content        = $content;

		if ( 'wp_template' === $type ) {
			$template->post_types = $data['post_types'] ?? array();
		}

		if ( 'wp_template_part' === $type ) {
			$template->area = $data['area'] ?? 'uncategorized';
		}

		return $template;
	}

	/**
	 * Take the old default colors off every saved Adopt card.
	 *
	 * Migration 15. Before 3.5.0, the pet template and the editor's Adopt block
	 * wrote the card's navy gradient and white text into its markup, as colors
	 * of the card's own. Since 3.5.0 the card takes the shared accent (#233),
	 * but colors staff picked for it win, and a saved copy of the old default
	 * looks just like a pick. So a pet template saved in the Site Editor, or an
	 * Adopt block in a post, stayed navy.
	 *
	 * Only that exact default goes: the gradient, and the text color if it is
	 * still white. A card whose colors staff changed keeps them. Where there is
	 * no accent the card falls back to the same navy, so nothing changes there.
	 *
	 * Writes the posts table directly. wp_update_post() would add a revision,
	 * fire save hooks, change the modified date, and filter the whole post
	 * through KSES whenever the visitor who sets off the rail cannot post
	 * unfiltered HTML. Revisions are left as they are.
	 *
	 * Idempotent: a card without the old default is not written again.
	 *
	 * @since 3.5.0
	 *
	 * @return bool False if a post could not be saved, so the migration rail
	 *              runs this again.
	 */
	public static function drop_old_adopt_card_colors(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time migration, not a request-path query.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s AND post_content LIKE %s ORDER BY ID",
				'%' . $wpdb->esc_like( 'pet-adoption-cta__card' ) . '%',
				'%' . $wpdb->esc_like( self::OLD_ADOPT_CARD_GRADIENT ) . '%'
			)
		);

		$saved = true;

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
			$updated = self::without_old_adopt_card_colors( $content );

			if ( $updated === $content ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time migration; the post's cache is cleared below.
			if ( false === $wpdb->update( $wpdb->posts, array( 'post_content' => $updated ), array( 'ID' => $post_id ) ) ) {
				$saved = false;
				continue;
			}

			clean_post_cache( $post_id );
		}

		return $saved;
	}

	/**
	 * Block markup with the old default colors taken off each Adopt card in it.
	 *
	 * An Adopt card is a group block whose classes include
	 * pet-adoption-cta__card. Where its own gradient is the old default, that
	 * gradient goes from the block's comment, and so does its text color if it
	 * is still white. The matching classes and inline declarations go from its
	 * opening tag, so the block still matches what the editor saves for it.
	 * Everything else stays byte for byte.
	 *
	 * @since 3.5.0
	 *
	 * @param string $content Block markup.
	 * @return string The markup, changed only where an Adopt card had the old colors.
	 */
	public static function without_old_adopt_card_colors( string $content ): string {
		if ( ! str_contains( $content, self::OLD_ADOPT_CARD_GRADIENT ) ) {
			return $content;
		}

		// A group's comment, the whitespace after it, and the opening tag of
		// its wrapper. A comment's attributes cannot contain "-->": the editor
		// writes "--" as --.
		return (string) preg_replace_callback(
			'/(<!--\s+wp:group\s+)(\{(?:[^}]|\}(?!\s+\/?-->))*+\})(\s+-->\s*)(<[a-z][a-z0-9-]*\b[^>]*>)/',
			array( self::class, 'drop_old_colors_from_card' ),
			$content
		);
	}

	/**
	 * One group block, with the old default colors taken off if it is an
	 * Adopt card that has them.
	 *
	 * @param array<int, string> $matches The comment's opening, its attributes,
	 *                                    the text up to the wrapper, and the
	 *                                    wrapper's opening tag.
	 * @return string The same four, changed or not.
	 */
	private static function drop_old_colors_from_card( array $matches ): string {
		// Objects, not arrays, so an empty {} in the attributes is written
		// back as {} and not as [].
		$attrs = json_decode( $matches[2] );
		if ( ! $attrs instanceof stdClass ) {
			return $matches[0];
		}

		// Block attributes are camelCase. Read them by name.
		$named   = get_object_vars( $attrs );
		$classes = isset( $named['className'] ) && is_string( $named['className'] ) ? preg_split( '/\s+/', $named['className'] ) : array();

		if ( ! in_array( 'pet-adoption-cta__card', $classes, true )
			|| ! isset( $attrs->style->color ) || ! $attrs->style->color instanceof stdClass
			|| self::OLD_ADOPT_CARD_GRADIENT !== ( $attrs->style->color->gradient ?? null ) ) {
			return $matches[0];
		}

		$tag = new WP_HTML_Tag_Processor( $matches[4] );
		if ( ! $tag->next_tag() || ! $tag->has_class( 'pet-adoption-cta__card' ) ) {
			return $matches[0];
		}

		$color     = $attrs->style->color;
		$drop_text = isset( $color->text ) && is_string( $color->text )
			&& self::OLD_ADOPT_CARD_TEXT === strtolower( $color->text );

		unset( $color->gradient );
		if ( $drop_text ) {
			unset( $color->text );
		}
		if ( ! get_object_vars( $color ) ) {
			unset( $attrs->style->color );
		}
		if ( ! get_object_vars( $attrs->style ) ) {
			unset( $attrs->style );
		}

		// has-background stays for any other background the card has: a
		// preset color or gradient, or a custom color. has-text-color stays
		// for a text color staff picked.
		if ( ! isset( $named['backgroundColor'] ) && ! isset( $named['gradient'] ) && ! isset( $attrs->style->color->background ) ) {
			$tag->remove_class( 'has-background' );
		}
		if ( $drop_text && ! isset( $named['textColor'] ) ) {
			$tag->remove_class( 'has-text-color' );
		}

		$gone = array( self::squeeze( 'background:' . self::OLD_ADOPT_CARD_GRADIENT ) );
		if ( $drop_text ) {
			$gone[] = self::squeeze( 'color:' . self::OLD_ADOPT_CARD_TEXT );
		}

		$style = $tag->get_attribute( 'style' );
		if ( is_string( $style ) ) {
			$kept = array();
			foreach ( explode( ';', $style ) as $declaration ) {
				$declaration = trim( $declaration );
				if ( '' !== $declaration && ! in_array( self::squeeze( $declaration ), $gone, true ) ) {
					$kept[] = $declaration;
				}
			}

			if ( $kept ) {
				$tag->set_attribute( 'style', implode( ';', $kept ) );
			} else {
				$tag->remove_attribute( 'style' );
			}
		}

		// Removing the last attribute leaves the space before it behind.
		$opening = (string) preg_replace( '/\s+(\/?>)$/', '$1', $tag->get_updated_html() );

		return $matches[1] . serialize_block_attributes( $attrs ) . $matches[3] . $opening;
	}

	/**
	 * A CSS declaration in lower case without whitespace, for comparing.
	 *
	 * @param string $declaration A declaration such as "color: #FFF".
	 * @return string The same, such as "color:#fff".
	 */
	private static function squeeze( string $declaration ): string {
		return strtolower( (string) preg_replace( '/\s+/', '', $declaration ) );
	}
}
