<?php
/**
 * Pattern: a "Meet our pets" section, for a home page or anywhere else.
 *
 * A carousel of available pets with a link to all of them, plus the floating
 * controls its favorite and compare buttons need. Those come from the Pet
 * Floating UI template part on the plugin's own templates, which a home page
 * does not have. See adoptable-pets-page.php.
 *
 * The slider prints its own "Meet Our Pets" heading and "View All Pets" link,
 * translated, so neither is written here.
 *
 * @package ShelterKit_Pets
 * @since   3.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:petsync/pet-slider {"align":"wide"} /-->

<!-- wp:petsync/pet-compare-bar {"position":"bottom"} /-->

<!-- wp:petsync/pet-favorites-modal {"position":"bottom-right"} /-->

<!-- wp:petsync/pet-toast /-->
