<?php
/**
 * Template: the pets page (Pet Archive).
 *
 * The Adoptable Pets heading and introduction, the comparison, and the
 * pet grid with its filters.
 *
 * Block markup, printed by Petsync_Templates::markup(). Text a visitor sees
 * goes through a translation call; validator check 23 fails on any that
 * doesn't (#180).
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
	<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30)">
		<!-- wp:heading {"level":1} -->
		<h1 class="wp-block-heading"><?php esc_html_e( 'Adoptable Pets', 'shelterkit-pets' ); ?></h1>
		<!-- /wp:heading -->
		
		<!-- wp:paragraph -->
		<p><?php esc_html_e( 'Find your new best friend! Browse our available pets below.', 'shelterkit-pets' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:petsync/pet-comparison {"align":"wide"} /-->

	<!-- wp:petsync/pet-listing-grid {"columns":3,"showFilters":true,"align":"wide","badgeType":"age"} /-->


</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->

<!-- wp:template-part {"slug":"pet-floating-ui"} /-->
