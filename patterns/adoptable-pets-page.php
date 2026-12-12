<?php
/**
 * Pattern: an adoptable pets page.
 *
 * The same listing the pets archive shows, for a page of the shelter's own:
 * an introduction, the Pet Listing Grid with its filters, and the floating
 * controls the grid's favorite and compare buttons need. Without the compare
 * bar a visitor can tick pets to compare and has no way to open the
 * comparison; without the favorites button, nowhere to see what they saved.
 * The archive gets them from the Pet Floating UI template part, which a page
 * does not have.
 *
 * No heading: the page's own title is its heading. No Pet Comparison block:
 * the compare bar opens the comparison on the pets archive.
 *
 * Petsync_Patterns registers this file, and WordPress reads it only when the
 * pattern is needed, so the text is translated for the person inserting it.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:paragraph -->
<p><?php echo esc_html__( 'Find your new best friend! Browse our available pets below, save your favorites, or pick a few to compare.', 'shelterkit-pets' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:petsync/pet-listing-grid {"columns":3,"showFilters":true,"align":"wide","badgeType":"age"} /-->

<!-- wp:petsync/pet-compare-bar {"position":"bottom"} /-->

<!-- wp:petsync/pet-favorites-modal {"position":"bottom-right"} /-->

<!-- wp:petsync/pet-toast /-->

<!-- wp:petsync/back-to-top {"position":"bottom-left"} /-->
