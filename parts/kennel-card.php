<?php
/**
 * Template part: the Kennel Card.
 *
 * The printed card for a kennel or cage. Kennel Cards fingerprints its
 * English output to tell whether an edited design is behind the shipped one
 * (Petsync_Kennel_Cards::shipped_design_hash()).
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
<!-- wp:group {"className":"kennel-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group kennel-card">

	<!-- wp:columns {"isStackedOnMobile":false,"className":"kennel-card__top","verticalAlignment":"top"} -->
	<div class="wp-block-columns is-not-stacked-on-mobile kennel-card__top are-vertically-aligned-top">

		<!-- wp:column {"width":"71%","verticalAlignment":"top"} -->
		<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:71%">

			<!-- wp:heading {"level":1,"className":"kennel-card__name","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"name"}}}}} -->
			<h1 class="wp-block-heading kennel-card__name"></h1>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"className":"kennel-card__banner"} -->
			<p class="kennel-card__banner"><?php /* translators: The banner across the top of a printed kennel card. */ esc_html_e( 'Adopt me!', 'shelterkit-pets' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"className":"kennel-card__bonded","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"bonded_pair_summary"}}}}} -->
			<p class="kennel-card__bonded"></p>
			<!-- /wp:paragraph -->

		</div>
		<!-- /wp:column -->

		<!-- wp:column {"width":"29%","verticalAlignment":"top"} -->
		<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:29%">

			<!-- wp:image {"className":"kennel-card__photo","metadata":{"bindings":{"url":{"source":"petsync/pet-data","args":{"key":"image"}},"alt":{"source":"petsync/pet-data","args":{"key":"name"}}}}} -->
			<figure class="wp-block-image kennel-card__photo"><img alt=""/></figure>
			<!-- /wp:image -->

		</div>
		<!-- /wp:column -->

	</div>
	<!-- /wp:columns -->

		<!-- wp:petsync/pet-attributes {"className":"kennel-card__attributes","showCoat":false} /-->

			<!-- wp:petsync/pet-health {"className":"kennel-card__health"} /-->

	<!-- wp:group {"className":"kennel-card__footer"} -->
	<div class="wp-block-group kennel-card__footer">

		<!-- wp:columns {"isStackedOnMobile":false,"verticalAlignment":"center"} -->
		<div class="wp-block-columns is-not-stacked-on-mobile are-vertically-aligned-center">

			<!-- wp:column {"width":"60%","verticalAlignment":"center"} -->
			<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:60%">

				<!-- wp:site-title {"level":0,"className":"kennel-card__org"} /-->

				<!-- wp:paragraph {"className":"kennel-card__contact","metadata":{"bindings":{"content":{"source":"shelterkit/profile","args":{"key":"address_phone"}}}}} -->
				<p class="kennel-card__contact"></p>
				<!-- /wp:paragraph -->

			</div>
			<!-- /wp:column -->

			<!-- wp:column {"width":"40%","verticalAlignment":"center"} -->
			<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:40%">

				<!-- wp:paragraph {"className":"kennel-card__more"} -->
				<p class="kennel-card__more"><?php /* translators: On a printed kennel card, before the pet's web address. */ esc_html_e( 'See more photos and apply online:', 'shelterkit-pets' ); ?></p>
				<!-- /wp:paragraph -->

				<!-- wp:paragraph {"className":"kennel-card__url","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"url"}}}}} -->
				<p class="kennel-card__url"></p>
				<!-- /wp:paragraph -->

			</div>
			<!-- /wp:column -->

		</div>
		<!-- /wp:columns -->

	</div>
	<!-- /wp:group -->

</div>
<!-- /wp:group -->
