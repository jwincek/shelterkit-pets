<?php
/**
 * Scoping a page-wide stylesheet to one element (#163).
 *
 * Kennel Cards prints the theme's global styles on an admin screen. Printed
 * page-wide, the theme's body, heading and link rules restyled the whole
 * screen. Core's own scoping could not be used instead: it rebuilds the
 * theme's layout rules from the scope's class name, and the cards lost the
 * margin resets those rules carry. So the generated CSS is scoped here, and
 * each rule must keep its meaning inside the scope: `body` becomes the scope,
 * and every other selector keeps the specificity it had, so the plugin's own
 * card styles win and lose exactly as they did.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Petsync_Scoped_CSS;

final class ScopedCssTest extends TestCase {

	private const SCOPE = '.cell';

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function selectors(): array {
		return array(
			// The page's base styles: font, colour, size.
			'body becomes the scope'                => array( 'body{color:red}', '.cell{color:red}' ),
			'html becomes the scope'                => array( 'html{color:red}', '.cell{color:red}' ),
			'a zero-specificity body stays zero'    => array( ':where(body){margin:0}', ':where(.cell){margin:0}' ),

			// Custom properties style nothing by themselves.
			'a bare :root stays page-wide'          => array( ':root{--gap:1rem}', ':root{--gap:1rem}' ),

			// Core's layout and element rules lean on :root for specificity.
			':root before more keeps its weight'    => array(
				':root :where(.is-layout-flow) > :first-child{margin-block-start:0}',
				'.cell :where(.is-layout-flow) > :first-child{margin-block-start:0}',
			),
			'body before more adds no weight'       => array( 'body .is-layout-flex{display:flex}', ':where(.cell) .is-layout-flex{display:flex}' ),
			'body before a combinator'              => array( 'body>p{margin:0}', ':where(.cell)>p{margin:0}' ),

			// Everything else.
			'an element'                            => array( 'h1{font-size:2rem}', ':where(.cell) h1{font-size:2rem}' ),
			'a class'                               => array( '.wp-block-button{x:y}', ':where(.cell) .wp-block-button{x:y}' ),
			'a name that starts with body'          => array( 'bodyguard{x:y}', ':where(.cell) bodyguard{x:y}' ),
			'a class named body'                    => array( '.body{x:y}', ':where(.cell) .body{x:y}' ),
			'a pseudo-class that starts with :root' => array( ':root-ish{x:y}', ':where(.cell) :root-ish{x:y}' ),

			// Comma lists split only between selectors.
			'each selector of a list'               => array( 'h1, h2,h3{x:y}', ':where(.cell) h1, :where(.cell) h2, :where(.cell) h3{x:y}' ),
			'not on a comma inside :where()'        => array(
				':root :where(.wp-element-button, .wp-block-button__link){x:y}',
				'.cell :where(.wp-element-button, .wp-block-button__link){x:y}',
			),
			'not on a comma inside an attribute'    => array( 'input[value="a,b"]{x:y}', ':where(.cell) input[value="a,b"]{x:y}' ),
			'a list mixing body and the rest'       => array( 'body, p{x:y}', '.cell, :where(.cell) p{x:y}' ),
			'a comment in the list is dropped'      => array( '/* the base */ p, /* and */ li{x:y}', ':where(.cell) p, :where(.cell) li{x:y}' ),
		);
	}

	/**
	 * @dataProvider selectors
	 */
	public function test_a_selector_is_scoped( string $css, string $expected ): void {
		$this->assertSame( $expected, Petsync_Scoped_CSS::scope( $css, self::SCOPE ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function at_rules(): array {
		return array(
			'@media'           => array(
				'@media (min-width: 600px){body{color:red}h1{x:y}}',
				'@media (min-width: 600px){.cell{color:red}:where(.cell) h1{x:y}}',
			),
			'@supports'        => array( '@supports (display:grid){p{x:y}}', '@supports (display:grid){:where(.cell) p{x:y}}' ),
			'@container'       => array( '@container card (min-width: 1px){p{x:y}}', '@container card (min-width: 1px){:where(.cell) p{x:y}}' ),
			'@layer block'     => array( '@layer theme{p{x:y}}', '@layer theme{:where(.cell) p{x:y}}' ),
			'nested at-rules'  => array(
				'@supports (display:grid){@media print{p{x:y}}}',
				'@supports (display:grid){@media print{:where(.cell) p{x:y}}}',
			),
			'@layer statement' => array( '@layer a, b;p{x:y}', '@layer a, b;:where(.cell) p{x:y}' ),
			'@import'          => array( '@import url("x.css");p{x:y}', '@import url("x.css");:where(.cell) p{x:y}' ),

			// Their blocks hold no selectors to scope.
			'@font-face'       => array(
				'@font-face{font-family:"Manrope";src:url("m.woff2")}',
				'@font-face{font-family:"Manrope";src:url("m.woff2")}',
			),
			'@keyframes'       => array(
				'@keyframes spin{from{rotate:0}to{rotate:1turn}}',
				'@keyframes spin{from{rotate:0}to{rotate:1turn}}',
			),
		);
	}

	/**
	 * @dataProvider at_rules
	 */
	public function test_an_at_rule( string $css, string $expected ): void {
		$this->assertSame( $expected, Petsync_Scoped_CSS::scope( $css, self::SCOPE ) );
	}

	/**
	 * A brace inside a string or a comment does not end a rule.
	 */
	public function test_braces_in_strings_and_comments(): void {
		$this->assertSame(
			':where(.cell) h1::before{content:"}{"}:where(.cell) p{x:y}',
			Petsync_Scoped_CSS::scope( 'h1::before{content:"}{"}p{x:y}', self::SCOPE )
		);
		$this->assertSame(
			":where(.cell) q::after{content:'\\'}'}",
			Petsync_Scoped_CSS::scope( "q::after{content:'\\'}'}", self::SCOPE ),
			'an escaped quote does not end the string'
		);
		$this->assertSame(
			':where(.cell) p{color:red/* } */}',
			Petsync_Scoped_CSS::scope( 'p{color:red/* } */}', self::SCOPE )
		);
	}

	/**
	 * Additional CSS may use nesting. Nested rules sit inside a scoped parent,
	 * so they are scoped already and are left as written.
	 */
	public function test_nested_rules_are_left_as_written(): void {
		$this->assertSame(
			':where(.cell) .card{color:red;& .name{color:blue}}',
			Petsync_Scoped_CSS::scope( '.card{color:red;& .name{color:blue}}', self::SCOPE )
		);
	}

	/**
	 * Fluid sizes measured against the sheet rather than the window (#155).
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function units(): array {
		return array(
			'core\'s fluid font size'   => array(
				'font-size:clamp(1.125rem, 1.125rem + ((1vw - 0.2rem) * 0.784), 1.375rem)',
				'font-size:clamp(1.125rem, 1.125rem + ((1cqw - 0.2rem) * 0.784), 1.375rem)',
			),
			'a decimal'                 => array( 'padding:0.5vw .25vw', 'padding:0.5cqw .25cqw' ),
			'a sign'                    => array( 'margin:-2vw +3vw', 'margin:-2cqw +3cqw' ),
			'any case'                  => array( 'width:50VW', 'width:50cqw' ),
			'a custom property'         => array( ':root{--wp--preset--spacing--50:clamp(30px, 5vw, 50px)}', ':root{--wp--preset--spacing--50:clamp(30px, 5cqw, 50px)}' ),

			// Not lengths.
			'a custom property\'s name' => array( '--size-1vw:1px;width:var(--size-1vw)', '--size-1vw:1px;width:var(--size-1vw)' ),
			'a url'                     => array( 'background:url(/img/2vw.png)', 'background:url(/img/2vw.png)' ),
			'a quoted url'              => array( "background:url('2vw.png')", "background:url('2vw.png')" ),
			'a string'                  => array( 'content:"3vw"', 'content:"3vw"' ),
			'a longer unit'             => array( 'width:4vwx;height:5vh;inline-size:6svw', 'width:4vwx;height:5vh;inline-size:6svw' ),
		);
	}

	/**
	 * @dataProvider units
	 */
	public function test_viewport_widths_become_container_widths( string $css, string $expected ): void {
		$this->assertSame( $expected, Petsync_Scoped_CSS::container_units( $css ) );
	}

	public function test_an_empty_stylesheet(): void {
		$this->assertSame( '', Petsync_Scoped_CSS::scope( '', self::SCOPE ) );
		$this->assertSame( ' ', Petsync_Scoped_CSS::scope( ' ', self::SCOPE ) );
	}

	/**
	 * A rule left open at the end is closed rather than dropped.
	 */
	public function test_an_unclosed_rule(): void {
		$this->assertSame( ':where(.cell) p{color:red}', Petsync_Scoped_CSS::scope( 'p{color:red', self::SCOPE ) );
	}
}
