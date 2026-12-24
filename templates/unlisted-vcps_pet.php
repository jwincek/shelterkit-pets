<?php
/**
 * Template: the address of a pet that is no longer listed (Unlisted Pet).
 *
 * Shown instead of the theme's 404 page, with 410 Gone, for every pet the
 * site has shown and no longer lists, unless it was adopted; see
 * Petsync\Core\Unlisted_Pets. It is the same page for all of them, so it must
 * not name the pet or say why it left: a pet that was returned, transferred or
 * euthanized looks exactly like one that left the feed. Then the pets still
 * waiting.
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

<!-- wp:group {"tagName":"main","metadata":{"name":"Unlisted Pet Main"},"layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
	<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30)">
		<!-- wp:heading {"level":1} -->
		<h1 class="wp-block-heading"><?php esc_html_e( 'This pet is no longer listed', 'shelterkit-pets' ); ?></h1>
		<!-- /wp:heading -->

		<!-- wp:paragraph -->
		<p><?php esc_html_e( 'The pet at this address is no longer up for adoption. Plenty of others are still looking for a home of their own.', 'shelterkit-pets' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:petsync/pet-slider {"align":"wide"} /-->

	<!-- wp:template-part {"slug":"pet-floating-ui"} /-->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
