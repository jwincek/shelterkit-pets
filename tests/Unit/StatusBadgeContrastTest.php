<?php
/**
 * Status and species badges are readable on every theme (#217).
 *
 * Their colors are fixed on purpose: "available" is green whatever the
 * theme. Several were too light for their text: white on the theme's
 * vivid-green-cyan measured 2.0:1, and the gallery's translucent badges
 * depended on the photo underneath. Each badge's text must reach 4.5:1
 * against its own background, which the stylesheet states, so this reads
 * both colors from the CSS.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StatusBadgeContrastTest extends TestCase {

	/**
	 * File, selector, and the text color when the rule inherits it.
	 *
	 * @return array<string, array{string, string, ?string}>
	 */
	public static function badges(): array {
		$card    = 'blocks/pet-card/style.css';
		$grid    = 'blocks/pet-listing-grid/style.css';
		$gallery = 'blocks/pet-gallery/style.css';

		return array(
			'card: any other status'    => array( $card, '.pet-card__status', null ),
			'card: available'           => array( $card, '.pet-card__status--available', null ),
			'card: adopted'             => array( $card, '.pet-card__status--adopted', null ),
			'grid: new'                 => array( $grid, '.pet-listing-grid__card-badge.badge--new', '#fff' ),
			'grid: age'                 => array( $grid, '.pet-listing-grid__card-badge.badge--age', '#fff' ),
			'grid: cat'                 => array( $grid, '.pet-listing-grid__card-badge.badge--cat', '#fff' ),
			'grid: dog'                 => array( $grid, '.pet-listing-grid__card-badge.badge--dog', '#fff' ),
			'grid: rabbit'              => array( $grid, '.pet-listing-grid__card-badge.badge--rabbit', '#fff' ),
			'grid: bird'                => array( $grid, '.pet-listing-grid__card-badge.badge--bird', null ),
			'grid: special needs pill'  => array( $grid, '.pet-listing-grid__badge--special', null ),
			'favorites: special needs'  => array( 'blocks/pet-favorites-modal/style.css', '.pet-favorites-modal__badge--special', null ),
			'gallery: bonded'           => array( $gallery, '.pet-gallery__badge--bonded', '#fff' ),
			'gallery: any other status' => array( $gallery, '.pet-gallery__badge--status', '#fff' ),
			'gallery: available'        => array( $gallery, '.pet-gallery__badge--status-available', '#fff' ),
			'gallery: pending'          => array( $gallery, '.pet-gallery__badge--status-pending', '#fff' ),
			'gallery: adopted'          => array( $gallery, '.pet-gallery__badge--status-adopted', '#fff' ),
		);
	}

	/**
	 * @dataProvider badges
	 */
	public function test_a_badge_reaches_4_5_to_1( string $file, string $selector, ?string $inherited ): void {
		$rule       = self::rule( $file, $selector );
		$background = $rule['background'] ?? '';
		$text       = $rule['color'] ?? $inherited;

		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $background, "$selector needs an opaque, fixed background" );
		$this->assertNotNull( $text, "$selector states no text color" );
		$this->assertGreaterThanOrEqual( 4.5, round( self::contrast( (string) $text, $background ), 2 ), "$selector: $text on $background" );
	}

	/**
	 * Every default status gets a color in both blocks that reaches 4.5:1: its
	 * own, or the default one, which covers On Hold and any status a shelter
	 * adds (#267). The blocks print the status's slug, so these are the
	 * classes a pet's page carries.
	 */
	public function test_every_default_status_has_a_readable_color(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a config file inside this plugin.
		$config = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/config/taxonomies.json' ), true );
		$slugs  = array_column( $config['taxonomies']['vcps_pet_status']['default_terms'] ?? array(), 'slug' );
		$this->assertContains( 'hold', $slugs );

		$blocks = array(
			'Pet Card'    => array( 'blocks/pet-card/style.css', '.pet-card__status', '.pet-card__status--', null ),
			'Pet Gallery' => array( 'blocks/pet-gallery/style.css', '.pet-gallery__badge--status', '.pet-gallery__badge--status-', '#fff' ),
		);
		foreach ( $blocks as $block => list( $file, $default, $prefix, $inherited ) ) {
			foreach ( $slugs as $slug ) {
				$own  = self::rule( $file, $prefix . $slug, false );
				$rule = array_merge( self::rule( $file, $default ), $own );

				// The two rules weigh the same, so the status's own must come later
				// or the default would paint over it.
				if ( $own ) {
					$this->assertGreaterThan( self::offset( $file, $default ), self::offset( $file, $prefix . $slug ), "$block: $slug's own color comes after the default" );
				}

				// A theme color with a fixed fallback is judged by its fallback.
				$background = (string) preg_replace( '/^var\(\s*--[a-z0-9-]+\s*,\s*(#[0-9a-f]{3,6})\s*\)$/i', '$1', $rule['background'] ?? '' );
				$text       = $rule['color'] ?? $inherited;

				$this->assertMatchesRegularExpression( '/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $background, "$block: $slug has a fixed background" );
				$this->assertNotNull( $text, "$block: $slug states a text color" );
				$this->assertGreaterThanOrEqual( 4.5, round( self::contrast( (string) $text, $background ), 2 ), "$block: $slug, $text on $background" );
			}
		}
	}

	/**
	 * Pet Health's status text sits on the theme's background, so it is mixed
	 * toward the text color instead of fixed.
	 */
	public function test_pet_health_status_text_follows_the_text_color(): void {
		foreach ( array( 'yes', 'no' ) as $state ) {
			$rule = self::rule( 'blocks/pet-health/style.css', ".pet-health__item--$state .pet-health__status" );
			$this->assertStringContainsString( 'currentcolor', $rule['color'] ?? '', "the $state status" );
		}
	}

	/**
	 * The declarations of the one rule with exactly this selector.
	 *
	 * @param bool $required Whether the rule must exist; when not, a missing
	 *                       rule gives no declarations.
	 * @return array<string, string>
	 */
	private static function rule( string $file, string $selector, bool $required = true ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $file ) );

		$found = preg_match_all( '/(?:^|\})\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', $css, $rules );
		if ( ! $required && 0 === $found ) {
			return array();
		}
		self::assertSame( 1, $found, "one rule for $selector in $file" );

		preg_match_all( '/([a-z-]+)\s*:\s*([^;]+);/', $rules[1][0], $declarations, PREG_SET_ORDER );

		$out = array();
		foreach ( $declarations as $declaration ) {
			$out[ $declaration[1] ] = trim( $declaration[2] );
		}
		return $out;
	}

	/**
	 * Where the rule with exactly this selector starts in the stylesheet.
	 */
	private static function offset( string $file, string $selector ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a stylesheet inside this plugin.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $file ) );
		preg_match( '/(?:^|\})\s*' . preg_quote( $selector, '/' ) . '\s*\{/', $css, $match, PREG_OFFSET_CAPTURE );

		return (int) ( $match[0][1] ?? -1 );
	}

	private static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$channel = static function ( string $pair ): float {
			$c = hexdec( $pair ) / 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};

		return 0.2126 * $channel( substr( $hex, 0, 2 ) )
			+ 0.7152 * $channel( substr( $hex, 2, 2 ) )
			+ 0.0722 * $channel( substr( $hex, 4, 2 ) );
	}
}
