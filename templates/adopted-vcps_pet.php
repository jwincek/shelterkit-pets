<?php
/**
 * Template: the address of a pet that was adopted (Adopted Pet).
 *
 * Shown instead of the theme's 404 page, with 410 Gone, once an adopted pet
 * is no longer listed; see Petsync\Core\Unlisted_Pets. The heading names the
 * pet ("Biscuit found a home") when the page renders; its text here shows only
 * in the Site Editor. Then the pets still waiting.
 *
 * Block markup, printed by Petsync_Templates::markup(). Text a visitor sees
 * goes through a translation call; validator check 23 fails on any that
 * doesn't (#180).
 *
 * @package ShelterKit_Pets
 * @since   3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","metadata":{"name":"Adopted Pet Main"},"layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
	<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30)">
		<!-- wp:heading {"level":1,"metadata":{"bindings":{"content":{"source":"petsync/unlisted-pet","args":{"key":"found_home_title"}}}}} -->
		<h1 class="wp-block-heading"><?php /* translators: Shown only in the Site Editor. On the page, the adopted pet's name replaces it. */ echo esc_html_x( 'Pet Name found a home', 'Site Editor placeholder', 'shelterkit-pets' ); ?></h1>
		<!-- /wp:heading -->

		<!-- wp:paragraph -->
		<p><?php esc_html_e( 'Thank you to everyone who helped. Plenty of other pets are still looking for a home of their own.', 'shelterkit-pets' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:petsync/pet-slider {"align":"wide"} /-->

	<!-- wp:template-part {"slug":"pet-floating-ui"} /-->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
