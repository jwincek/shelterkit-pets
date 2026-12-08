<?php
/**
 * Keep a stylesheet written for a whole page to one part of a page.
 *
 * @package ShelterKit_Pets
 * @since 3.1.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrites the selectors of a page-wide stylesheet so they match only inside
 * one element, which stands in for the page body.
 *
 * Kennel Cards prints the theme's styles on an admin screen (#163). Core's
 * own scoping, WP_Theme_JSON::get_stylesheet() with a `scope`, cannot do it:
 * the theme's layout rules are built only for a root selector of `body`, and
 * any other root comes out as class names nothing carries. This works on the
 * generated CSS instead, the way the block editor's transformStyles() once
 * kept theme styles inside .editor-styles-wrapper:
 *
 * - `body`, `html` and `:root` followed by more of a selector become the scope
 *   element itself. They carry the page's base styles: font, colour, margins.
 * - Every other selector is put inside `:where(scope)`, which adds no
 *   specificity. A rule then wins or loses against the plugin's own CSS
 *   exactly as it did page-wide; it just no longer reaches the rest of the
 *   page.
 * - `:root` on its own declares custom properties, which style nothing by
 *   themselves, so it stays page-wide.
 * - Rules inside `@media`, `@supports`, `@container` and `@layer` are scoped
 *   the same way; other at-rules (`@font-face`, `@keyframes`) are left alone.
 *
 * container_units() does the same for sizes: what was measured against the
 * window is measured against a containing element instead (#155).
 */
final class Petsync_Scoped_CSS {

	/**
	 * Scope a stylesheet to an element.
	 *
	 * @param string $css   A stylesheet.
	 * @param string $scope A selector for the element that stands in for body.
	 * @return string The stylesheet, matching only inside $scope.
	 */
	public static function scope( string $css, string $scope ): string {
		$out    = '';
		$length = strlen( $css );
		$at     = 0;

		while ( $at < $length ) {
			$stop = self::find( $css, array( '{', ';', '}' ), $at );

			if ( null === $stop ) {
				$out .= substr( $css, $at );
				break;
			}

			// An at-statement such as @import ends at its semicolon, and a stray
			// semicolon or closing brace is copied as it is.
			if ( '{' !== $css[ $stop ] ) {
				$out .= substr( $css, $at, $stop - $at + 1 );
				$at   = $stop + 1;
				continue;
			}

			$prelude = trim( substr( $css, $at, $stop - $at ) );
			$close   = self::matching_brace( $css, $stop );
			$body    = substr( $css, $stop + 1, $close - $stop - 1 );

			if ( str_starts_with( $prelude, '@' ) ) {
				$scoped_inside = (bool) preg_match( '/^@(media|supports|container|layer)\b/i', $prelude );
				$out          .= $prelude . '{' . ( $scoped_inside ? self::scope( $body, $scope ) : $body ) . '}';
			} else {
				$out .= self::scope_selector_list( $prelude, $scope ) . '{' . $body . '}';
			}

			$at = $close + 1;
		}

		return $out;
	}

	/**
	 * Measure viewport widths against the nearest container instead: 2vw
	 * becomes 2cqw.
	 *
	 * The theme's fluid font sizes and spacing are clamp()s of vw, so on the
	 * Kennel Cards screen they followed the browser window, while on paper vw
	 * is the printable width of the page. A card previewed in a 1300px window
	 * was drawn up to 31px taller than it printed (#155). The sheet is drawn
	 * at the page's printable width and is the container its cards measure
	 * against, so the preview and the paper now agree. Outside any container,
	 * cqw is the viewport's width again.
	 *
	 * Strings and url()s are left alone.
	 *
	 * @param string $css CSS, or the value of a style attribute.
	 * @return string The same, with vw as cqw.
	 */
	public static function container_units( string $css ): string {
		return (string) preg_replace_callback(
			'/("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|url\([^)]*\))|(?<![\w.-])([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)vw\b/i',
			static fn( array $m ): string => '' !== $m[1] ? $m[1] : $m[2] . 'cqw',
			$css
		);
	}

	/**
	 * Scope each selector in a comma-separated list.
	 */
	private static function scope_selector_list( string $selectors, string $scope ): string {
		$scoped = array();

		// Hand-written custom CSS may comment inside a selector list.
		$selectors = (string) preg_replace( '#/\*.*?\*/#s', '', $selectors );

		foreach ( self::split_list( $selectors ) as $selector ) {
			$scoped[] = self::scope_selector( trim( $selector ), $scope );
		}

		return implode( ', ', $scoped );
	}

	private static function scope_selector( string $selector, string $scope ): string {
		if ( ':root' === $selector ) {
			return $selector;
		}

		if ( 'body' === $selector || 'html' === $selector ) {
			return $scope;
		}

		if ( preg_match( '/^:where\(\s*(body|html)\s*\)$/', $selector ) ) {
			return ':where(' . $scope . ')';
		}

		// `:root x` keeps the specificity `:root` gave it, from the scope.
		if ( preg_match( '/^:root(?=[\s>+~])/', $selector ) ) {
			return $scope . substr( $selector, 5 );
		}

		if ( preg_match( '/^(body|html)(?=[\s>+~])/', $selector, $m ) ) {
			return ':where(' . $scope . ')' . substr( $selector, strlen( $m[1] ) );
		}

		return ':where(' . $scope . ') ' . $selector;
	}

	/**
	 * Split on the commas that separate selectors, not those inside
	 * :where(a, b) or an attribute value.
	 *
	 * @return list<string>
	 */
	private static function split_list( string $selectors ): array {
		$parts = array();
		$depth = 0;
		$start = 0;
		$quote = '';
		$len   = strlen( $selectors );

		for ( $i = 0; $i < $len; $i++ ) {
			$c = $selectors[ $i ];

			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}

			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			} elseif ( ',' === $c && 0 === $depth ) {
				$parts[] = substr( $selectors, $start, $i - $start );
				$start   = $i + 1;
			}
		}

		$parts[] = substr( $selectors, $start );

		return $parts;
	}

	/**
	 * The position of the first of $chars outside strings and comments.
	 *
	 * @param list<string> $chars Characters to look for.
	 */
	private static function find( string $css, array $chars, int $from ): ?int {
		$len = strlen( $css );

		for ( $i = $from; $i < $len; $i++ ) {
			$c = $css[ $i ];

			if ( '/' === $c && '*' === ( $css[ $i + 1 ] ?? '' ) ) {
				$end = strpos( $css, '*/', $i + 2 );
				if ( false === $end ) {
					return null;
				}
				$i = $end + 1;
				continue;
			}

			if ( '"' === $c || "'" === $c ) {
				$i = self::string_end( $css, $i );
				continue;
			}

			if ( in_array( $c, $chars, true ) ) {
				return $i;
			}
		}

		return null;
	}

	/**
	 * The position of the brace that closes the one at $open, or the end of
	 * the stylesheet if it is never closed.
	 */
	private static function matching_brace( string $css, int $open ): int {
		$depth = 0;
		$at    = $open;

		while ( true ) {
			$next = self::find( $css, array( '{', '}' ), $at );

			if ( null === $next ) {
				return strlen( $css );
			}

			$depth += '{' === $css[ $next ] ? 1 : -1;

			if ( 0 === $depth ) {
				return $next;
			}

			$at = $next + 1;
		}
	}

	/**
	 * The position of the quote that closes the string starting at $start.
	 */
	private static function string_end( string $css, int $start ): int {
		$quote = $css[ $start ];
		$len   = strlen( $css );

		for ( $i = $start + 1; $i < $len; $i++ ) {
			if ( '\\' === $css[ $i ] ) {
				++$i;
			} elseif ( $css[ $i ] === $quote ) {
				return $i;
			}
		}

		return $len;
	}
}
