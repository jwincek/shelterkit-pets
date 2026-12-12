<?php
/**
 * Template: a pet's own page (Single Pet).
 *
 * The bound headings and description ("Pet Name", "Meet Pet Name") are
 * replaced with the pet's own text when the page renders; their text here
 * shows only in the Site Editor.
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

<!-- wp:group {"tagName":"main","metadata":{"name":"Single Pet Main"},"layout":{"type":"constrained","contentSize":"1200px"}} -->
<main class="wp-block-group">

	<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
	<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--50)">

		<!-- wp:petsync/pet-details -->

			<!-- wp:petsync/pet-breadcrumb /-->

			<!-- wp:heading {"level":1,"className":"pet-details__name","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"name"}}}}} -->
			<h1 class="wp-block-heading pet-details__name"><?php /* translators: Shown only in the Site Editor. On the page, the pet's own text replaces it. */ echo esc_html_x( 'Pet Name', 'Site Editor placeholder', 'shelterkit-pets' ); ?></h1>
			<!-- /wp:heading -->

			<!-- wp:petsync/pet-tagline /-->

			<!-- wp:columns {"className":"pet-details__columns"} -->
			<div class="wp-block-columns pet-details__columns">

				<!-- wp:column {"width":"50%","className":"pet-details__gallery-col"} -->
				<div class="wp-block-column pet-details__gallery-col" style="flex-basis:50%">

					<!-- wp:petsync/pet-gallery /-->

					<!-- wp:petsync/pet-actions {"displayMode":"overlay"} /-->

					<!-- wp:petsync/pet-compatibility {"displayStyle":"pills"} /-->

				</div>
				<!-- /wp:column -->

				<!-- wp:column {"width":"50%","className":"pet-details__info-col"} -->
				<div class="wp-block-column pet-details__info-col" style="flex-basis:50%">

					<!-- wp:group {"metadata":{"name":"About Section"},"className":"pet-details__section pet-details__about"} -->
					<div class="wp-block-group pet-details__section pet-details__about">
						<!-- wp:heading {"level":2} -->
						<h2 class="wp-block-heading"><?php esc_html_e( 'About', 'shelterkit-pets' ); ?></h2>
						<!-- /wp:heading -->

						<!-- wp:petsync/pet-attributes /-->
					</div>
					<!-- /wp:group -->

					<!-- wp:group {"metadata":{"name":"Health Section"},"className":"pet-details__section pet-details__health-section"} -->
					<div class="wp-block-group pet-details__section pet-details__health-section">
						<!-- wp:heading {"level":2} -->
						<h2 class="wp-block-heading"><?php esc_html_e( 'Health', 'shelterkit-pets' ); ?></h2>
						<!-- /wp:heading -->

						<!-- wp:petsync/pet-health /-->
					</div>
					<!-- /wp:group -->

				</div>
				<!-- /wp:column -->

			</div>
			<!-- /wp:columns -->

			<!-- wp:group {"metadata":{"name":"Story Section"},"className":"pet-details__section pet-details__story"} -->
			<div class="wp-block-group pet-details__section pet-details__story">
				<!-- wp:heading {"level":2,"metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"story_title"}}}}} -->
				<h2 class="wp-block-heading"><?php /* translators: Shown only in the Site Editor. On the page, the pet's own text replaces it. */ echo esc_html_x( 'Meet Pet Name', 'Site Editor placeholder', 'shelterkit-pets' ); ?></h2>
				<!-- /wp:heading -->

				<!-- wp:paragraph {"className":"pet-details__description","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"description"}}}}} -->
				<p class="pet-details__description"><?php /* translators: Shown only in the Site Editor. On the page, the pet's own text replaces it. */ echo esc_html_x( 'Pet description will appear here.', 'Site Editor placeholder', 'shelterkit-pets' ); ?></p>
				<!-- /wp:paragraph -->
			</div>
			<!-- /wp:group -->

			<!-- wp:petsync/pet-adoption-cta -->

			<!-- wp:group {"className":"pet-adoption-cta__card","style":{"color":{"gradient":"linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)","text":"#ffffff"}}} -->
			<div class="wp-block-group pet-adoption-cta__card has-text-color has-background" style="color:#ffffff;background:linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%)">

				<!-- wp:group {"className":"pet-adoption-cta__content","layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
				<div class="wp-block-group pet-adoption-cta__content">

					<!-- wp:heading {"level":2,"className":"pet-adoption-cta__title","metadata":{"bindings":{"content":{"source":"petsync/pet-data","args":{"key":"adoption_title"}}}}} -->
					<h2 class="wp-block-heading pet-adoption-cta__title"><?php /* translators: Shown only in the Site Editor. On the page, the pet's own text replaces it. */ echo esc_html_x( 'Adopt [Pet Name]', 'Site Editor placeholder', 'shelterkit-pets' ); ?></h2>
					<!-- /wp:heading -->

					<!-- wp:petsync/adoption-fee /-->

					<!-- wp:paragraph {"className":"pet-adoption-cta__note"} -->
					<p class="pet-adoption-cta__note"><?php esc_html_e( 'The adoption fee helps cover vaccinations, spay/neuter surgery, microchip, and initial veterinary care.', 'shelterkit-pets' ); ?></p>
					<!-- /wp:paragraph -->

				</div>
				<!-- /wp:group -->

				<!-- wp:petsync/adoption-action /-->

			</div>
			<!-- /wp:group -->

		<!-- /wp:petsync/pet-adoption-cta -->

		<!-- /wp:petsync/pet-details -->

		<!-- wp:petsync/pet-slider {"similarPetsMode":true,"count":8,"orderBy":"random","showQuickActions":true,"linkToArchive":true,"cardStyle":"default"} /-->

	</div>
	<!-- /wp:group -->


</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->

<!-- wp:template-part {"slug":"pet-floating-ui"} /-->