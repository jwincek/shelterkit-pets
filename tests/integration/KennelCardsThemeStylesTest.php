<?php
/**
 * The theme's styles reach the kennel cards and nothing else on the screen
 * (#163).
 *
 * Kennel Cards printed the theme's global styles with
 * wp_enqueue_global_styles(), page-wide, so the admin screen's title, form
 * labels and Help tab took the theme's fonts and sizes. The cards need those
 * styles to print as they previewed in the Site Editor (#30), so they are now
 * scoped to the card cell.
 *
 * The first attempt used core's own scoping, which rebuilt the theme's layout
 * rules from the scope's class name, `.petsync-cards__cell-is-layout-flow`,
 * that nothing carries. The cards lost the margin resets those rules hold, so
 * that output is checked for here too.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use Petsync_Kennel_Cards;
use WP_Theme_JSON_Data;

final class KennelCardsThemeStylesTest extends PetTestCase {

	private const SCOPE = '.petsync-cards__cell';

	// The Site Editor's Additional CSS, and the Customizer's.
	private const CUSTOM_CSS = '.kennel-card__banner{letter-spacing:3px}';

	private const CUSTOMIZER_CSS = '.kennel-card__name{text-decoration:underline}';

	public function set_up(): void {
		parent::set_up();

		// As the user's global styles carry it.
		add_filter(
			'wp_theme_json_data_user',
			static fn( WP_Theme_JSON_Data $data ): WP_Theme_JSON_Data => $data->update_with(
				array(
					'version' => 3,
					'styles'  => array( 'css' => self::CUSTOM_CSS ),
				)
			)
		);
		add_filter( 'wp_get_custom_css', static fn(): string => self::CUSTOMIZER_CSS );
		wp_clean_theme_json_cache();

		// So the screen tests see only what the screen adds.
		$this->forget_assets();
	}

	public function tear_down(): void {
		$this->forget_assets();
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	private function forget_assets(): void {
		foreach ( array( 'petsync-kennel-cards', 'petsync-kennel-cards-theme', 'global-styles' ) as $handle ) {
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}
		wp_dequeue_script( 'petsync-kennel-cards' );
		wp_deregister_script( 'petsync-kennel-cards' );
	}

	/**
	 * Run as if $stylesheet were the active theme.
	 */
	private function use_theme( string $stylesheet ): void {
		if ( ! wp_get_theme( $stylesheet )->exists() ) {
			$this->markTestSkipped( "{$stylesheet} is not installed" );
		}

		$theme = static fn(): string => $stylesheet;
		add_filter( 'pre_option_stylesheet', $theme );
		add_filter( 'pre_option_template', $theme );
		wp_clean_theme_json_cache();
	}

	/**
	 * The rules of a minified stylesheet, at any depth of at-rule: each one's
	 * selectors and declarations. At-rules' own blocks (@font-face) are left
	 * out.
	 *
	 * @return list<array{selectors: list<string>, body: string}>
	 */
	private static function rules( string $css ): array {
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER );

		$rules = array();
		foreach ( $m as $match ) {
			$prelude = trim( $match[1] );
			if ( str_starts_with( $prelude, '@' ) ) {
				continue;
			}
			$rules[] = array(
				'selectors' => self::split_selectors( $prelude ),
				'body'      => $match[2],
			);
		}

		return $rules;
	}

	/**
	 * Split a selector list on the commas outside parentheses and brackets.
	 *
	 * @return list<string>
	 */
	private static function split_selectors( string $selectors ): array {
		$parts = array( '' );
		$depth = 0;

		foreach ( str_split( $selectors ) as $c ) {
			$depth += (int) in_array( $c, array( '(', '[' ), true ) - (int) in_array( $c, array( ')', ']' ), true );

			if ( ',' === $c && 0 === $depth ) {
				$parts[] = '';
			} else {
				$parts[ count( $parts ) - 1 ] .= $c;
			}
		}

		return array_map( 'trim', $parts );
	}

	/**
	 * The selectors in $css that can match outside a card cell.
	 *
	 * @return list<string>
	 */
	private static function unscoped( string $css ): array {
		$scoped = '/^(' . preg_quote( self::SCOPE, '/' ) . '|:where\(' . preg_quote( self::SCOPE, '/' ) . '\))([\s>+~]|$)/';
		$found  = array();

		foreach ( self::rules( $css ) as $rule ) {
			// Custom properties style nothing on their own.
			$only_properties = (bool) preg_match( '/^\s*(--[\w-]+\s*:[^;]*;?\s*)*$/', $rule['body'] );

			foreach ( $rule['selectors'] as $selector ) {
				if ( ! preg_match( $scoped, $selector ) && ! ( ':root' === $selector && $only_properties ) ) {
					$found[] = $selector;
				}
			}
		}

		return $found;
	}

	/**
	 * @return array<string, array{?string}>
	 */
	public static function themes(): array {
		return array(
			'a theme without theme.json' => array( null ),
			'a block theme'              => array( 'twentytwentyfive' ),
		);
	}

	/**
	 * @dataProvider themes
	 */
	public function test_only_custom_properties_and_presets_reach_past_the_cards( ?string $theme ): void {
		if ( null !== $theme ) {
			$this->use_theme( $theme );
		}

		$variables = wp_get_global_stylesheet( array( 'variables' ) );
		$presets   = wp_get_global_stylesheet( array( 'presets' ) );
		$css       = Petsync_Kennel_Cards::theme_styles();

		$this->assertStringStartsWith( $variables, $css );
		$this->assertStringContainsString( $presets, $css );
		$this->assertSame( array(), self::unscoped( str_replace( array( $variables, $presets ), '', $css ) ) );

		// The presets are classes a block has to carry, so they may stay as
		// they are on the site.
		foreach ( self::rules( $variables . $presets ) as $rule ) {
			foreach ( $rule['selectors'] as $selector ) {
				$this->assertMatchesRegularExpression( '/^(:root|\.has-[\w-]+|\.wp-block-[\w-]+)$/', $selector, 'nothing in the page-wide part styles an element' );
			}
		}
	}

	/**
	 * The cards get exactly the rules wp_enqueue_global_styles() printed on
	 * this screen before #163, in its order, which decides ties: same
	 * declarations, same number of selectors, rule for rule. Only where the
	 * selectors reach has changed, which the test above checks.
	 *
	 * The order is easy to get wrong. On an admin screen core prints each
	 * block's theme.json styles last, after the custom CSS, as the site
	 * does, so a block's letter-spacing from theme.json beats Additional CSS
	 * aimed at the same element.
	 *
	 * @dataProvider themes
	 */
	public function test_the_cards_get_the_rules_core_printed_in_its_order( ?string $theme ): void {
		if ( null !== $theme ) {
			$this->use_theme( $theme );
		}
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'vcps_pet_page_' . Petsync_Kennel_Cards::PAGE_SLUG );

		wp_enqueue_global_styles();
		$core = implode( "\n", (array) wp_styles()->get_data( 'global-styles', 'after' ) );

		$shape = static fn( string $css ): array => array_map(
			static fn( array $rule ): string => count( $rule['selectors'] ) . ' ' . trim( $rule['body'] ),
			self::rules( $css )
		);

		$this->assertNotEmpty( $shape( $core ) );
		$this->assertSame( $shape( $core ), $shape( Petsync_Kennel_Cards::theme_styles() ) );
	}

	/**
	 * A block theme's custom CSS, from the Site Editor and the Customizer, is
	 * printed after the presets, as on the site, and inside :where() so it
	 * ties with the card styles as it did page-wide.
	 */
	public function test_a_block_themes_custom_css_is_scoped_too(): void {
		$this->use_theme( 'twentytwentyfive' );

		$css = Petsync_Kennel_Cards::theme_styles();

		$this->assertStringContainsString( ':where(' . self::SCOPE . ') ' . self::CUSTOM_CSS, $css );
		$this->assertStringContainsString( ':where(' . self::SCOPE . ') ' . self::CUSTOMIZER_CSS, $css );
		$this->assertGreaterThan(
			strpos( $css, wp_get_global_stylesheet( array( 'presets' ) ) ),
			strpos( $css, self::CUSTOMIZER_CSS ),
			'after the presets'
		);
		$this->assertGreaterThan( strpos( $css, self::CUSTOMIZER_CSS ), strpos( $css, self::CUSTOM_CSS ), "the Site Editor's last" );
	}

	/**
	 * WordPress prints a classic theme's custom CSS on the site only, so the
	 * cards never had it.
	 */
	public function test_a_classic_themes_custom_css_stays_off_the_screen(): void {
		$css = Petsync_Kennel_Cards::theme_styles();

		$this->assertStringNotContainsString( self::CUSTOM_CSS, $css );
		$this->assertStringNotContainsString( self::CUSTOMIZER_CSS, $css );
	}

	public function test_a_block_themes_page_styles_land_on_the_card_cell(): void {
		$this->use_theme( 'twentytwentyfive' );

		$css = Petsync_Kennel_Cards::theme_styles();

		$this->assertMatchesRegularExpression(
			'/(^|\})' . preg_quote( self::SCOPE, '/' ) . '\{[^}]*font-family:/',
			$css,
			"the theme's body font, colour and size apply to the cell"
		);
		$this->assertStringContainsString(
			self::SCOPE . ' :where(.is-layout-flow) > :first-child{',
			$css,
			'the layout rules keep their reset of the first child, at the weight :root gave them'
		);
		$this->assertStringNotContainsString( self::SCOPE . '-', $css, 'no layout class rebuilt from the scope' );
	}

	public function test_the_screen_loads_the_scoped_styles_instead_of_the_global_ones(): void {
		( new Petsync_Kennel_Cards() )->enqueue( 'vcps_pet_page_' . Petsync_Kennel_Cards::PAGE_SLUG );

		$styles = wp_styles();

		$this->assertTrue( wp_style_is( 'petsync-kennel-cards', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'global-styles', 'enqueued' ), 'the page-wide theme styles restyle the whole admin screen' );
		$this->assertContains(
			'petsync-kennel-cards-theme',
			$styles->registered['petsync-kennel-cards']->deps,
			'before the card styles, so the cell keeps its own padding and background'
		);
		$this->assertSame(
			array( Petsync_Kennel_Cards::theme_styles() ),
			$styles->get_data( 'petsync-kennel-cards-theme', 'after' )
		);
	}

	public function test_other_screens_load_nothing(): void {
		( new Petsync_Kennel_Cards() )->enqueue( 'edit.php' );

		$this->assertFalse( wp_style_is( 'petsync-kennel-cards-theme', 'registered' ) );
		$this->assertFalse( wp_style_is( 'petsync-kennel-cards', 'enqueued' ) );
	}
}
