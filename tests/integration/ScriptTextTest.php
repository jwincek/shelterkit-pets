<?php
/**
 * The visitor-facing scripts show and announce only translated text (#207).
 *
 * The scripts built some text themselves, as English literals: the badges on
 * the cards the favorites window adds, the toasts after Favorite and Compare,
 * button labels and screen-reader announcements. A translated site showed
 * them in English, and translators never saw them. The scripts now read all
 * of it from get_i18n_strings(), through text() in utils.js.
 *
 * A gettext filter stands in for a translation file.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

use function Petsync\Blocks\get_i18n_strings;
use function Petsync\Blocks\register_stores;
use function Petsync\Blocks\script_modules;

final class ScriptTextTest extends PetTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once PETSYNC_DIR . 'includes/blocks/register-stores.php';
	}

	public function tear_down(): void {
		remove_all_filters( 'gettext' );
		unset( $_COOKIE['pet_favorites'] );
		parent::tear_down();
	}

	/**
	 * Each visitor-facing script, by path inside the plugin, with its source.
	 *
	 * @return array<string, string>
	 */
	private static function scripts(): array {
		$scripts = array();
		foreach ( script_modules() as $module ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a script inside this plugin.
			$scripts[ $module['src'] ] = (string) file_get_contents( PETSYNC_DIR . $module['src'] );
		}
		return $scripts;
	}

	/**
	 * The keys the scripts pass to text().
	 *
	 * @return list<string>
	 */
	private static function keys_used(): array {
		$keys = array();
		foreach ( self::scripts() as $src ) {
			preg_match_all( '/\btext\(\s*\'(\w+)\'/', $src, $matches );
			$keys = array_merge( $keys, $matches[1] );
		}
		$keys = array_values( array_unique( $keys ) );
		sort( $keys );
		return $keys;
	}

	/**
	 * English written into a script, as "file: text".
	 *
	 * Two checks. Any literal with two words in a row, such as "Comparison
	 * cleared" or `${ name } added to favorites`. And any literal, even one
	 * word, written as a label or a message: textContent, aria-label,
	 * announce(), showToast(), notify(), a notification, a share title, or a
	 * capitalized fallback after `||`. Comments, console output and thrown errors are for
	 * developers, and are skipped.
	 *
	 * @return list<string>
	 */
	private static function english_in( string $file, string $src ): array {
		$src   = (string) preg_replace( '#/\*.*?\*/#s', '', $src );
		$src   = (string) preg_replace( '#(?<![:\'"`\\\\])//[^\n]*#', '', $src );
		$lines = array_filter(
			explode( "\n", $src ),
			static fn( string $line ): bool => ! preg_match( '/\bconsole\.\w+\(|\bnew Error\(/', $line )
		);
		$src   = implode( "\n", $lines );
		$found = array();

		$literal = '\'(?:[^\'\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\n]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`';
		preg_match_all( '/' . $literal . '/', $src, $matches );
		foreach ( $matches[0] as $quoted ) {
			$value  = (string) preg_replace( '/\$\{[^}]*\}/', 'X', substr( $quoted, 1, -1 ) );
			$tokens = preg_split( '/\s+/', trim( $value ) );
			for ( $i = 1, $n = count( $tokens ); $i < $n; $i++ ) {
				$word = '/^[A-Za-z0-9]+[,.!?:]?$/';
				if (
					preg_match( $word, $tokens[ $i - 1 ] ) && preg_match( $word, $tokens[ $i ] )
					&& preg_match( '/[A-Za-z]{2}/', $tokens[ $i - 1 ] . ' ' . $tokens[ $i ] )
				) {
					$found[] = "$file: $quoted";
					break;
				}
			}
		}

		$as_text = '/(?:\.textContent\s*=|\bannounce\(|\bshowToast\(|\bnotify\(|\.notification\s*=|[\'"]aria-label[\'"]\s*[:,]|\btitle\s*:|(\|\|))\s*(' . $literal . ')/';
		preg_match_all( $as_text, $src, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			// After `||`, only text: a fallback such as '/pets/' is a path.
			$pattern = '' !== $match[1] ? '/^.[A-Z]/' : '/[A-Za-z]/';
			if ( preg_match( $pattern, $match[2] ) ) {
				$found[] = "$file: {$match[2]}";
			}
		}

		return array_values( array_unique( $found ) );
	}

	public function test_no_script_writes_english_of_its_own(): void {
		$found = array();
		foreach ( self::scripts() as $file => $src ) {
			$found = array_merge( $found, self::english_in( $file, $src ) );
		}

		$this->assertSame( array(), $found, 'Text a visitor sees or hears goes through text() in utils.js.' );
	}

	public function test_the_check_finds_english_in_a_script(): void {
		$src = <<<'JS'
			// A comment about the Favorite button is fine.
			console.error( 'Failed to toggle favorite:', error );
			badge.textContent = 'New';
			announce( `${ name } removed from comparison` );
			const label = state._i18n?.copied || 'Copied!';
			const base = config.archiveUrl || '/pets/';
			el( 'span', 'pet-favorites-modal__badge pet-favorites-modal__badge--new' );
			badge.textContent = text( 'badgeNew' );
			JS;

		$this->assertSame(
			array(
				'x.js: `${ name } removed from comparison`',
				"x.js: 'New'",
				"x.js: 'Copied!'",
			),
			self::english_in( 'x.js', $src )
		);
	}

	public function test_every_key_a_script_uses_has_its_text(): void {
		$this->assertSame( array(), array_values( array_diff( self::keys_used(), array_keys( get_i18n_strings() ) ) ) );
	}

	public function test_every_text_is_used_by_a_script(): void {
		$this->assertSame( array(), array_values( array_diff( array_keys( get_i18n_strings() ), self::keys_used() ) ) );
	}

	public function test_the_page_gets_the_translated_text(): void {
		add_filter(
			'gettext',
			static fn( string $translation, string $text, string $domain ): string => 'shelterkit-pets' === $domain ? "[pl] $text" : $translation,
			10,
			3
		);

		register_stores();
		$config = wp_interactivity_config( 'petsync' );

		$this->assertSame( '[pl] %s added to favorites', $config['i18n']['petAddedToFavorites'], 'The placeholder stays for the script to fill.' );
		$this->assertSame( '[pl] Bonded Pair', $config['i18n']['badgeBondedPair'] );
	}

	/**
	 * The server empties an element whose text directive it can't work out,
	 * so the Pet Filters block's favorites button was blank until the script
	 * ran.
	 */
	public function test_the_favorites_button_has_its_text_in_the_page_as_sent(): void {
		$button = '#<button[^>]*class="pet-filters__favorites-toggle"[^>]*>%s</button>#';

		$this->assertMatchesRegularExpression( sprintf( $button, "\u{2665} Favorites" ), do_blocks( '<!-- wp:petsync/pet-filters /-->' ) );

		$pets                     = self::factory()->post->create_many( 3, array( 'post_type' => 'vcps_pet' ) );
		$_COOKIE['pet_favorites'] = wp_slash( (string) wp_json_encode( $pets ) );

		$this->assertMatchesRegularExpression( sprintf( $button, preg_quote( "\u{2665} Favorites (3)", '#' ) ), do_blocks( '<!-- wp:petsync/pet-filters /-->' ) );
	}

	public function test_the_clear_button_has_its_text_in_the_page_as_sent(): void {
		$pet                      = self::factory()->post->create( array( 'post_type' => 'vcps_pet' ) );
		$_COOKIE['pet_favorites'] = wp_slash( (string) wp_json_encode( array( $pet ) ) );

		$html = do_blocks( '<!-- wp:petsync/pet-favorites-modal /-->' );

		$this->assertMatchesRegularExpression( '#data-wp-text="state\.clearButtonText"[^>]*>Clear all favorites</button>#', $html );
	}
}
