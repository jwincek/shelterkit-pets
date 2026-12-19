<?php
/**
 * The shelter's own identity, shared across the ShelterKit plugins.
 *
 * Until this existed nothing in the family stored a shelter's name, phone or
 * address. The kennel card carried its contact line as literal text in the
 * design, which is how the shipped placeholder — "Add your shelter's phone,
 * email and address here" — reached production and printed on real cards.
 *
 * The card's org name never had that problem, because it came from
 * wp:site-title: it was data, not a string in a layout. This makes the rest of
 * it data too.
 *
 * @package ShelterKit_Pets
 */

declare( strict_types = 1 );

namespace Petsync\Tests\Integration;

final class ShelterProfileTest extends PetTestCase {

	public function tear_down(): void {
		delete_option( \ShelterKit_Profile::OPTION );
		parent::tear_down();
	}

	// ─── The shared-file contract ───────────────────────────────────────────

	/**
	 * Every ShelterKit plugin carries a copy of both files. A namespace
	 * would make each copy a different class, and the class_exists() guard that
	 * the whole mechanism rests on would never fire.
	 */
	public function test_the_shared_files_carry_no_plugin_namespace(): void {
		foreach ( array( 'class-shelterkit-profile.php', 'class-shelterkit-profile-versions.php' ) as $file ) {
			$src = (string) file_get_contents( PETSYNC_DIR . 'includes/shelterkit/' . $file );

			$this->assertDoesNotMatchRegularExpression( '/^\s*namespace\s+/m', $src, "$file must not be namespaced" );
			$this->assertStringNotContainsString( 'Petsync', $src, "$file must not reference this plugin's own naming" );
			$this->assertMatchesRegularExpression( '/if\s*\(\s*!\s*class_exists\(/', $src, "$file must guard its own definition" );
		}
	}

	public function test_the_highest_registered_version_wins(): void {
		// Far above any real copy. The registry keeps one path per version,
		// so a fake that reused a real version would replace that copy's
		// registration for the rest of the run.
		\ShelterKit_Profile_Versions::register( '90.0.0', '/a/one.php' );
		\ShelterKit_Profile_Versions::register( '90.10.0', '/a/ten.php' );
		\ShelterKit_Profile_Versions::register( '90.2.0', '/a/two.php' );

		$this->assertSame(
			'/a/ten.php',
			\ShelterKit_Profile_Versions::winner(),
			'90.10.0 beats 90.2.0 — a string sort would get this backwards'
		);
	}

	public function test_this_plugin_registers_a_copy(): void {
		$this->assertNotEmpty( \ShelterKit_Profile_Versions::registered() );
		$this->assertTrue( class_exists( 'ShelterKit_Profile' ) );
	}

	// ─── Reading ────────────────────────────────────────────────────────────

	/**
	 * A consumer reading ['phone'] on an unfilled profile must get '' rather
	 * than a notice — the kennel card renders for every pet, filled in or not.
	 */
	public function test_every_field_is_present_even_when_nothing_is_saved(): void {
		delete_option( \ShelterKit_Profile::OPTION );

		$all = \ShelterKit_Profile::all();

		foreach ( array_keys( \ShelterKit_Profile::fields() ) as $field ) {
			$this->assertArrayHasKey( $field, $all );
			$this->assertIsString( $all[ $field ] );
		}
	}

	public function test_the_name_falls_back_to_the_site_title(): void {
		delete_option( \ShelterKit_Profile::OPTION );

		$this->assertSame( get_bloginfo( 'name' ), \ShelterKit_Profile::get( 'name' ) );
	}

	public function test_an_explicit_name_wins_over_the_site_title(): void {
		\ShelterKit_Profile::save( array( 'name' => 'Venango County Humane Society' ) );

		$this->assertSame( 'Venango County Humane Society', \ShelterKit_Profile::get( 'name' ) );
	}

	/**
	 * The name falls back and so is never empty. Counting it would make this
	 * always true, and the kennel card would print an empty contact block
	 * believing it had something to show.
	 */
	public function test_has_contact_details_ignores_the_name(): void {
		delete_option( \ShelterKit_Profile::OPTION );
		$this->assertFalse( \ShelterKit_Profile::has_contact_details() );

		\ShelterKit_Profile::save( array( 'name' => 'Somewhere' ) );
		$this->assertFalse( \ShelterKit_Profile::has_contact_details(), 'a name alone is not contact details' );

		\ShelterKit_Profile::save( array( 'phone' => '814-677-4040' ) );
		$this->assertTrue( \ShelterKit_Profile::has_contact_details() );
	}

	/**
	 * A shelter that fills in only some of the address must not get stray
	 * commas on a printed card.
	 */
	public function test_the_address_line_skips_what_is_missing(): void {
		\ShelterKit_Profile::save(
			array(
				'street_address' => '286 South Main Street',
				'locality'       => 'Seneca',
				'region'         => 'PA',
				'postal_code'    => '16346',
			)
		);
		$this->assertSame( '286 South Main Street, Seneca, PA 16346', \ShelterKit_Profile::address_line() );

		// Since 1.3.0 a save keeps whatever it was not given, so start over.
		delete_option( \ShelterKit_Profile::OPTION );
		\ShelterKit_Profile::save( array( 'locality' => 'Seneca' ) );
		$this->assertSame( 'Seneca', \ShelterKit_Profile::address_line() );

		delete_option( \ShelterKit_Profile::OPTION );
		$this->assertSame( '', \ShelterKit_Profile::address_line() );
	}

	// ─── Writing ────────────────────────────────────────────────────────────

	public function test_unknown_keys_are_dropped_rather_than_stored(): void {
		\ShelterKit_Profile::save(
			array(
				'phone' => '814-677-4040',
				'evil'  => 'anything',
			)
		);

		$this->assertArrayNotHasKey( 'evil', (array) get_option( \ShelterKit_Profile::OPTION ) );
	}

	/**
	 * A copy saves only the fields it declares, and keeps the rest. Otherwise
	 * an older copy, left running when the plugin with the newer one is
	 * deactivated, would erase what the newer copy stored (the Tax ID, the
	 * Brand color) the first time anyone saved Shelter Details.
	 */
	public function test_saving_keeps_fields_this_copy_does_not_declare(): void {
		update_option(
			\ShelterKit_Profile::OPTION,
			array(
				'phone'        => '814-677-4040',
				'future_field' => 'kept',
			)
		);

		\ShelterKit_Profile::save( array( 'phone' => '814-000-0000' ) );

		$stored = (array) get_option( \ShelterKit_Profile::OPTION );
		$this->assertSame( '814-000-0000', $stored['phone'] );
		$this->assertSame( 'kept', $stored['future_field'] ?? null, 'a field from a newer copy must survive a save' );
	}

	/**
	 * Clearing a field on the screen posts it empty, so it is cleared rather
	 * than kept by the merge.
	 */
	public function test_a_field_posted_empty_is_cleared(): void {
		\ShelterKit_Profile::save( array( 'phone' => '814-677-4040' ) );
		\ShelterKit_Profile::save( array( 'phone' => '' ) );

		$this->assertSame( '', \ShelterKit_Profile::get( 'phone' ) );
	}

	public function test_each_field_is_sanitised_by_its_own_rule(): void {
		\ShelterKit_Profile::save(
			array(
				'name'  => '<script>alert(1)</script>Shelter',
				'email' => 'not an email',
				'url'   => 'javascript:alert(1)',
			)
		);

		$this->assertStringNotContainsString( '<script>', \ShelterKit_Profile::get( 'name' ) );
		$this->assertSame( '', \ShelterKit_Profile::get( 'email' ), 'sanitize_email rejects a non-address' );
		$this->assertStringNotContainsString( 'javascript:', \ShelterKit_Profile::get( 'url' ) );
	}

	/**
	 * The option is shared. Removing Pets must not blank the contact details on
	 * another ShelterKit plugin's output.
	 */
	public function test_uninstall_does_not_delete_the_shared_option(): void {
		$uninstall = (string) file_get_contents( PETSYNC_DIR . 'uninstall.php' );

		$this->assertStringNotContainsString(
			"delete_option( 'shelterkit_organization' )",
			$uninstall,
			'the shelter profile is shared with sibling plugins and must survive uninstalling this one'
		);
		$this->assertStringContainsString( 'shelterkit_organization', $uninstall, 'and the reason should be written down' );
	}

	// ─── The Brand color (1.4.0, #168) ─────────────────────────────────────

	/**
	 * The newest copy wins, so a site with this plugin gets the Brand color
	 * field and Settings → Shelter Details even beside an older copy in
	 * another ShelterKit plugin. That only holds while this copy is the
	 * newest: ShelterKit Donations carries 1.4.0, so this copy must be above
	 * it and keep the fields 1.3.0 (Tax ID) and 1.4.0 (Brand color) added.
	 */
	public function test_this_plugin_carries_the_copy_with_the_brand_color(): void {
		$this->assertSame( '1.5.0', \ShelterKit_Profile::VERSION );
		$this->assertTrue( version_compare( \ShelterKit_Profile::VERSION, '1.4.0', '>' ), 'must outrank the copy in ShelterKit Donations' );
		$this->assertArrayHasKey( 'tax_id', \ShelterKit_Profile::fields(), "1.3.0's Tax ID must not be lost" );
		$this->assertSame(
			PETSYNC_DIR . 'includes/shelterkit/class-shelterkit-profile.php',
			\ShelterKit_Profile_Versions::registered()[ \ShelterKit_Profile::VERSION ] ?? null,
			'the registered version must match the copy it points to'
		);
		$this->assertArrayHasKey( 'brand_color', \ShelterKit_Profile::fields() );
		$this->assertArrayHasKey( 'brand_color', \ShelterKit_Profile::labels() );
	}

	/**
	 * It is printed into stylesheets, so nothing but a hex color is kept.
	 */
	public function test_the_brand_color_keeps_only_a_hex_color(): void {
		$cases = array(
			'#7B2CBF'                 => '#7b2cbf',
			' #abc '                  => '#abc',
			''                        => '',
			'purple'                  => '',
			'#7b2cbf;}body{color:red' => '',
			'#7b2cbf80'               => '',
		);
		foreach ( $cases as $input => $expected ) {
			\ShelterKit_Profile::save( array( 'brand_color' => $input ) );
			$this->assertSame( $expected, \ShelterKit_Profile::get( 'brand_color' ), 'input: ' . $input );
		}

		\ShelterKit_Profile::save( array( 'brand_color' => array( '#7b2cbf' ) ) );
		$this->assertSame( '', \ShelterKit_Profile::get( 'brand_color' ), 'an array is not "Array"' );
	}

	public function test_white_text_contrast_follows_the_wcag_formula(): void {
		$this->assertEqualsWithDelta( 21.0, \ShelterKit_Profile::white_text_contrast( '#000' ), 0.01 );
		$this->assertEqualsWithDelta( 1.0, \ShelterKit_Profile::white_text_contrast( '#ffffff' ), 0.01 );
		$this->assertEqualsWithDelta( 5.17, \ShelterKit_Profile::white_text_contrast( '#2271b1' ), 0.01 );
	}

	public function test_the_screen_offers_the_color_and_warns_when_white_text_is_hard_to_read(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		\ShelterKit_Profile::save( array( 'brand_color' => '#135e96' ) );
		$dark = $this->render_screen();
		$this->assertStringContainsString( 'id="shelterkit_brand_color"', $dark );
		$this->assertStringContainsString( 'shelterkit-color-field', $dark );
		$this->assertStringContainsString( 'value="#135e96"', $dark );
		$this->assertStringNotContainsString( '4.5:1 guideline', $dark );

		\ShelterKit_Profile::save( array( 'brand_color' => '#ffcc00' ) );
		$this->assertStringContainsString( '4.5:1 guideline', $this->render_screen(), 'yellow under white text' );
	}

	public function test_the_screen_loads_the_color_picker(): void {
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		$saved = array(
			'current_screen' => $GLOBALS['current_screen'] ?? null,
			'wp_scripts'     => $GLOBALS['wp_scripts'] ?? null,
			'wp_styles'      => $GLOBALS['wp_styles'] ?? null,
		);
		set_current_screen( 'settings_page_shelterkit-profile' );

		// Core registers its admin scripts, the color picker among them, only
		// when the script list is built in wp-admin.
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.

		\ShelterKit_Profile::load_page();
		do_action( 'admin_enqueue_scripts', 'settings_page_shelterkit-profile' );

		$script = wp_script_is( 'wp-color-picker', 'enqueued' );
		$style  = wp_style_is( 'wp-color-picker', 'enqueued' );
		$after  = implode( '', (array) wp_scripts()->get_data( 'wp-color-picker', 'after' ) );

		foreach ( $saved as $global => $value ) {
			$GLOBALS[ $global ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		}

		$this->assertTrue( $script );
		$this->assertTrue( $style );
		$this->assertStringContainsString( 'wpColorPicker', $after );
	}

	/**
	 * Before profile 1.5.0 the screen was Pets → Shelter Details. Bookmarks
	 * and links in older Pets releases use that address, so it must lead to
	 * Settings → Shelter Details rather than an error page.
	 */
	public function test_the_old_pets_address_leads_to_the_settings_screen(): void {
		global $plugin_page, $pagenow;
		$saved = array( $plugin_page, $pagenow );

		$plugin_page = \ShelterKit_Profile::PAGE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		$pagenow     = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		$old         = \ShelterKit_Profile::moved_page_url();

		$pagenow = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.
		$current = \ShelterKit_Profile::moved_page_url();

		list( $plugin_page, $pagenow ) = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture, restored.

		$this->assertSame( admin_url( 'options-general.php?page=shelterkit-profile' ), $old );
		$this->assertNull( $current, 'the screen itself must not redirect' );
	}

	private function render_screen(): string {
		ob_start();
		\ShelterKit_Profile::render_page();
		return (string) ob_get_clean();
	}
}
