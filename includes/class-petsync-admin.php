<?php
/**
 * ShelterKit Pets Admin - Settings & Sync UI
 *
 * @package ShelterKit_Pets
 * @since 1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Petsync_Admin {

	public const OPTION_NAME   = 'petsync_settings';
	public const PAGE_SLUG     = 'shelterkit-pets';
	public const LOG_PAGE_SLUG = 'shelterkit-pets-log';

	/**
	 * The HTML id of the Petstablished section on the Settings screen, for
	 * links straight to it.
	 */
	public const PETSTABLISHED_SECTION = 'petsync-settings-petstablished';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'display_notices' ) );
		add_action( 'admin_notices', array( $this, 'display_staleness_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PETSYNC_FILE ), array( $this, 'add_settings_link' ) );
	}

	public function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=vcps_pet',
			__( 'Settings', 'shelterkit-pets' ),
			__( 'Settings', 'shelterkit-pets' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'edit.php?post_type=vcps_pet',
			__( 'Petstablished Sync Log', 'shelterkit-pets' ),
			__( 'Sync Log', 'shelterkit-pets' ),
			'manage_options',
			self::LOG_PAGE_SLUG,
			array( $this, 'render_sync_log_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			self::PAGE_SLUG,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);

		// Two sections: what applies however pets are added, and the
		// Petstablished connection, which most shelters never use. A shelter
		// adding pets by hand used to find the data-removal switch on a page
		// named after a platform it has no account with. Another platform
		// becomes another section, not another page.
		add_settings_section(
			'general',
			__( 'General', 'shelterkit-pets' ),
			fn() => printf( '<p>%s</p>', esc_html__( 'These apply however your pets are added.', 'shelterkit-pets' ) ),
			self::PAGE_SLUG,
			self::section_wrapper( 'petsync-settings-general' )
		);

		add_settings_field( 'delete_data_on_uninstall', __( 'Data Removal', 'shelterkit-pets' ), array( $this, 'render_delete_data_field' ), self::PAGE_SLUG, 'general' );

		add_settings_section(
			'petstablished',
			__( 'Petstablished', 'shelterkit-pets' ),
			fn() => printf( '<p>%s</p>', esc_html__( 'Import your animals from your Petstablished account and keep them up to date. Not needed if you add pets by hand or from a spreadsheet.', 'shelterkit-pets' ) ),
			self::PAGE_SLUG,
			self::section_wrapper( self::PETSTABLISHED_SECTION )
		);

		add_settings_field( 'public_key', __( 'Public Key', 'shelterkit-pets' ), array( $this, 'render_public_key_field' ), self::PAGE_SLUG, 'petstablished' );
		add_settings_field( 'auto_sync', __( 'Auto Sync', 'shelterkit-pets' ), array( $this, 'render_auto_sync_field' ), self::PAGE_SLUG, 'petstablished' );
		add_settings_field( 'sync_interval', __( 'Sync Interval', 'shelterkit-pets' ), array( $this, 'render_sync_interval_field' ), self::PAGE_SLUG, 'petstablished' );
		add_settings_field( 'batch_size', __( 'Batch Size', 'shelterkit-pets' ), array( $this, 'render_batch_size_field' ), self::PAGE_SLUG, 'petstablished' );
		add_settings_field( 'sync_species', __( 'Species to sync', 'shelterkit-pets' ), array( $this, 'render_sync_species_field' ), self::PAGE_SLUG, 'petstablished', array( 'label_for' => 'petsync_sync_species' ) );
		// Only synced pets: staff publish a pet they added themselves, or not.
		add_settings_field( 'public_statuses', __( 'Publish synced pets with these statuses', 'shelterkit-pets' ), array( $this, 'render_public_statuses_field' ), self::PAGE_SLUG, 'petstablished' );
	}

	/**
	 * A settings section wrapped in an element with the id, so a link can go
	 * straight to it.
	 *
	 * @param string $id HTML id.
	 * @return array{before_section: string, after_section: string, section_class: string}
	 */
	private static function section_wrapper( string $id ): array {
		return array(
			'before_section' => '<div id="' . esc_attr( $id ) . '" class="%s">',
			'after_section'  => '</div>',
			'section_class'  => 'petsync-settings-section',
		);
	}

	public const SCHEDULE_6PM_SKIP_SUNDAY = 'daily_6pm_skip_sunday';

	public static function get_defaults(): array {
		return array(
			'public_key'               => '',
			'auto_sync'                => true,
			'sync_interval'            => self::SCHEDULE_6PM_SKIP_SUNDAY,
			'batch_size'               => 10,
			'delete_data_on_uninstall' => false,
			// Warn when provider pets stop appearing in syncs. 0 disables.
			'stale_notice_days'        => 7,
			// Draft them automatically. 0 disables, and it stays disabled:
			// this partially reverses the incomplete-fetch protection in
			// remove_stale_pets(), and getting it wrong takes a live animal
			// off the site.
			'stale_draft_days'         => 0,
			// Statuses whose synced pets are published. See Pet_Visibility.
			'public_statuses'          => \Petsync\Core\Pet_Visibility::DEFAULT_PUBLIC_STATUSES,
			// Species the sync asks Petstablished for. Empty is every species.
			// Sites that synced before this setting existed (before 2.0) were
			// given cats and dogs, which is what the sync used to ask for.
			'sync_species'             => array(),
		);
	}

	/**
	 * Allowed values for the sync_interval setting.
	 *
	 * The legacy WP-Cron recurrences (hourly/twicedaily/daily) are kept as
	 * fallbacks. SCHEDULE_6PM_SKIP_SUNDAY is also implemented on top of the
	 * 'daily' recurrence — the Sunday skip and the 18:00 anchor live in code.
	 */
	private static function allowed_intervals(): array {
		return array( self::SCHEDULE_6PM_SKIP_SUNDAY, 'hourly', 'twicedaily', 'daily' );
	}

	/**
	 * Carry the "Search engines" setting over to Shelter Details.
	 *
	 * Migration 16. Before 3.5.0, Pets described the site as an AnimalShelter
	 * itself, switched on by a checkbox it added to the Shelter Details screen
	 * and stored in this option as `animal_shelter_schema`. Since 3.5.0 the
	 * copy of Shelter Details that loads does it (profile 1.7.0, #13), from an
	 * option of its own, so a site that had it on keeps it on.
	 *
	 * Only "on" is carried: off is the profile's default. A value the profile
	 * already has stays, since someone chose it on the profile's own checkbox,
	 * which is drawn only where no Pets with its own copy is active. The old
	 * key is left where it is, so a site rolled back to 3.4.0 keeps its
	 * setting; this screen's next save drops it.
	 *
	 * Idempotent: once the profile's option exists, nothing is written.
	 *
	 * @since 3.5.0
	 */
	public static function carry_structured_data_setting_over(): void {
		$settings = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $settings ) || empty( $settings['animal_shelter_schema'] ) ) {
			return;
		}

		// The profile's option name never changes (its README, rule 7).
		if ( false === get_option( 'shelterkit_structured_data', false ) ) {
			update_option( 'shelterkit_structured_data', '1', true );
		}
	}

	public static function get_settings(): array {
		return wp_parse_args( get_option( self::OPTION_NAME, array() ), self::get_defaults() );
	}

	public function sanitize_settings( $input ): array {
		$sanitized                             = array();
		$sanitized['public_key']               = sanitize_text_field( $input['public_key'] ?? '' );
		$sanitized['auto_sync']                = ! empty( $input['auto_sync'] );
		$sanitized['sync_interval']            = in_array( $input['sync_interval'] ?? '', self::allowed_intervals(), true )
			? $input['sync_interval'] : self::SCHEDULE_6PM_SKIP_SUNDAY;
		$sanitized['batch_size']               = absint( $input['batch_size'] ?? 10 );
		$sanitized['batch_size']               = max( 1, min( 50, $sanitized['batch_size'] ) );
		$sanitized['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );

		// register_setting() hooks this callback to
		// sanitize_option_petsync_settings, so EVERY update_option() for this
		// option passes through here. Rebuilding from a whitelist therefore
		// drops anything not listed, wherever it was written from.
		//
		// That is what once made the "Search engines" toggle refuse to save
		// (1.3.1): it was stripped on the way in, silently, with no error and
		// no failing test — because a test running outside the admin never
		// registers this callback at all. Since 3.5.0 that setting is Shelter
		// Details' own, in an option of its own.
		//
		// Anything added to petsync_settings from anywhere must be preserved
		// here too.

		// Not on any screen, so they were dropped here as the toggle was,
		// and every save of this screen reset them to their defaults.
		$sanitized['stale_notice_days'] = absint( $input['stale_notice_days'] ?? self::get_defaults()['stale_notice_days'] );
		$sanitized['stale_draft_days']  = absint( $input['stale_draft_days'] ?? self::get_defaults()['stale_draft_days'] );

		$sanitized['public_statuses'] = self::sanitize_public_statuses( $input['public_statuses'] ?? self::get_defaults()['public_statuses'] );
		$sanitized['sync_species']    = self::sanitize_species( $input['sync_species'] ?? array() );

		// Reschedule cron if auto_sync, the interval, or whether there is a key
		// at all changed. The last matters because nothing is scheduled without
		// a key: auto_sync is on by default, so entering a key for the first
		// time changes neither of the other two.
		$old         = self::get_settings();
		$key_changed = ( '' === (string) $old['public_key'] ) !== ( '' === $sanitized['public_key'] );
		if ( $sanitized['auto_sync'] !== $old['auto_sync'] || $sanitized['sync_interval'] !== $old['sync_interval'] || $key_changed ) {
			self::reschedule_cron( $sanitized['auto_sync'], $sanitized['sync_interval'], $sanitized['public_key'] );
		}

		return $sanitized;
	}

	/**
	 * Keep only statuses the site has, and always the adoptable one: a list
	 * without it would draft every available pet at the next sync.
	 *
	 * @param mixed $statuses Submitted slugs.
	 * @return string[]
	 */
	private static function sanitize_public_statuses( $statuses ): array {
		$taxonomy = \Petsync\Core\Pet_Visibility::taxonomy();
		$kept     = array( \Petsync\Core\Pet_Visibility::adoptable_status() );

		foreach ( (array) $statuses as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && term_exists( $slug, $taxonomy ) && ! in_array( $slug, $kept, true ) ) {
				$kept[] = $slug;
			}
		}

		return $kept;
	}

	/**
	 * Species names from the form's comma-separated field, or a stored list:
	 * trimmed, each once whatever its case, in the order given.
	 *
	 * @param mixed $species Comma-separated string or list.
	 * @return string[]
	 */
	private static function sanitize_species( $species ): array {
		$names = is_array( $species ) ? $species : explode( ',', (string) $species );
		$kept  = array();

		foreach ( $names as $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' !== $name && ! in_array( strtolower( $name ), array_map( 'strtolower', $kept ), true ) ) {
				$kept[] = $name;
			}
		}

		return $kept;
	}

	public function render_sync_species_field(): void {
		printf(
			'<input type="text" class="regular-text" name="%1$s[sync_species]" id="petsync_sync_species" value="%2$s" placeholder="%3$s"><p class="description">%4$s</p>',
			esc_attr( self::OPTION_NAME ),
			esc_attr( implode( ', ', (array) self::get_settings()['sync_species'] ) ),
			esc_attr__( 'Every species', 'shelterkit-pets' ),
			esc_html__( 'Leave empty to sync every species you list on Petstablished. To sync only some, name them as Petstablished does, separated by commas: Cat, Dog. A synced pet of a species you remove is kept as a draft, and the pets list says why.', 'shelterkit-pets' )
		);
	}

	public function render_public_statuses_field(): void {
		$chosen    = \Petsync\Core\Pet_Visibility::public_statuses();
		$adoptable = \Petsync\Core\Pet_Visibility::adoptable_status();
		$terms     = get_terms(
			array(
				'taxonomy'   => \Petsync\Core\Pet_Visibility::taxonomy(),
				'hide_empty' => false,
			)
		);

		echo '<fieldset>';
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$always = $term->slug === $adoptable;
			printf(
				'<label><input type="checkbox" name="%1$s[public_statuses][]" value="%2$s" %3$s %4$s> %5$s</label><br>',
				esc_attr( self::OPTION_NAME ),
				esc_attr( $term->slug ),
				checked( in_array( $term->slug, $chosen, true ), true, false ),
				disabled( $always, true, false ),
				esc_html( $term->name )
			);
			if ( $always ) {
				// A disabled box is not submitted; the sanitiser adds it anyway.
				printf( '<input type="hidden" name="%1$s[public_statuses][]" value="%2$s">', esc_attr( self::OPTION_NAME ), esc_attr( $term->slug ) );
			}
		}
		echo '</fieldset>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'A synced pet with any other status is kept as a draft, and the pets list says why. Only available pets offer the adoption application. Pets you add yourself are not affected.', 'shelterkit-pets' )
		);
	}

	/**
	 * Clear any existing scheduled sync and (if enabled) re-register one.
	 *
	 * Centralized so activation and settings-save use the same logic. The
	 * SCHEDULE_6PM_SKIP_SUNDAY pseudo-interval is implemented on top of WP's
	 * built-in 'daily' recurrence — anchored to 18:00 in the site timezone,
	 * with the Sunday short-circuit handled by Petsync_Sync::run_sync().
	 *
	 * Nothing is scheduled without an API key. Most shelters never enter one,
	 * since no account is needed, and they would otherwise run a sync every
	 * evening that can only fail and fill the Sync Log with the failures.
	 */
	public static function reschedule_cron( bool $auto_sync, string $interval, string $public_key ): void {
		wp_clear_scheduled_hook( 'petsync_scheduled_sync' );
		if ( ! $auto_sync || '' === $public_key ) {
			return;
		}

		if ( $interval === self::SCHEDULE_6PM_SKIP_SUNDAY ) {
			wp_schedule_event( self::next_6pm_timestamp(), 'daily', 'petsync_scheduled_sync' );
		} else {
			wp_schedule_event( time(), $interval, 'petsync_scheduled_sync' );
		}
	}

	/**
	 * UTC timestamp of the next 18:00 in the site timezone.
	 *
	 * Uses wall-clock math (DateTimeImmutable::setTime) so DST transitions
	 * shift the gap to 23h/25h without breaking the next-day anchor.
	 */
	public static function next_6pm_timestamp(): int {
		$tz  = wp_timezone();
		$now = new \DateTimeImmutable( 'now', $tz );
		$six = $now->setTime( 18, 0, 0 );
		if ( $six <= $now ) {
			$six = $six->modify( '+1 day' );
		}
		return $six->getTimestamp();
	}

	// Field Renderers.

	public function render_public_key_field(): void {
		$settings = self::get_settings();
		printf(
			'<input type="text" name="%s[public_key]" value="%s" class="regular-text">
			<p class="description">%s</p>',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $settings['public_key'] ),
			esc_html__( 'Your Petstablished public key (found in account settings).', 'shelterkit-pets' )
		);
	}

	public function render_auto_sync_field(): void {
		$settings = self::get_settings();
		printf(
			'<label><input type="checkbox" name="%s[auto_sync]" value="1" %s> %s</label>',
			esc_attr( self::OPTION_NAME ),
			checked( $settings['auto_sync'], true, false ),
			esc_html__( 'Automatically sync pets on a schedule', 'shelterkit-pets' )
		);
	}

	public function render_delete_data_field(): void {
		$settings = self::get_settings();
		printf(
			'<label><input type="checkbox" name="%s[delete_data_on_uninstall]" value="1" %s> %s</label><p class="description">%s</p>',
			esc_attr( self::OPTION_NAME ),
			checked( $settings['delete_data_on_uninstall'], true, false ),
			esc_html__( 'Delete all data when this plugin is deleted', 'shelterkit-pets' ),
			esc_html__( 'Removes every pet — including pets entered by hand or from a spreadsheet — along with pet taxonomies, template customizations, settings, and visitors’ saved favorites and comparison lists. Pet photos stay in the Media Library. Leave off to keep everything in place for a reinstall. Only pets synced from Petstablished can be fetched again.', 'shelterkit-pets' )
		);
	}

	public function render_sync_interval_field(): void {
		$settings  = self::get_settings();
		$intervals = array(
			self::SCHEDULE_6PM_SKIP_SUNDAY => __( 'Daily at 6pm (skip Sundays)', 'shelterkit-pets' ),
			'hourly'                       => __( 'Hourly', 'shelterkit-pets' ),
			'twicedaily'                   => __( 'Twice Daily', 'shelterkit-pets' ),
			'daily'                        => __( 'Daily', 'shelterkit-pets' ),
		);
		echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[sync_interval]">';
		foreach ( $intervals as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $settings['sync_interval'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Scheduled syncs run through WP-Cron, which starts them when someone visits the site, so on a quiet site a sync can start late. Sync Now runs one straight away.', 'shelterkit-pets' )
		);
	}

	public function render_batch_size_field(): void {
		$settings = self::get_settings();
		printf(
			'<input type="number" name="%s[batch_size]" value="%d" min="1" max="50" class="small-text">
			<p class="description">%s</p>',
			esc_attr( self::OPTION_NAME ),
			(int) $settings['batch_size'],
			esc_html__( 'How many pets Sync Now handles in each request, from 1 to 50. If Sync Now stops partway through, try a lower number. Scheduled syncs are not affected.', 'shelterkit-pets' )
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = self::get_settings();
		$last_sync  = get_option( 'petsync_last_sync' );
		$sync_stats = get_option( 'petsync_last_sync_stats', array() );
		$is_syncing = get_transient( 'petsync_sync_in_progress' );
		$next_cron  = $settings['auto_sync'] ? wp_next_scheduled( 'petsync_scheduled_sync' ) : false;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'shelterkit-pets' ); ?></h1>

			<?php
			// "Settings saved." WordPress prints it only on its own Settings
			// screens, so a save here used to come back without a word.
			settings_errors();

			// The sync status and Sync Now only mean something once there is
			// a key. Without one this card said, in red, to enter it: on what
			// is now the only Settings screen, that read as an error to every
			// shelter that adds its pets itself.
			if ( '' !== (string) $settings['public_key'] ) :
				?>
			<!-- Sync Status Card -->
			<div class="card" style="max-width: 600px; margin-bottom: 20px;">
				<h2><?php esc_html_e( 'Sync Status', 'shelterkit-pets' ); ?></h2>
				
				<div id="sync-status">
					<?php if ( $last_sync ) : ?>
						<p>
							<strong><?php esc_html_e( 'Last sync:', 'shelterkit-pets' ); ?></strong>
							<?php echo esc_html( human_time_diff( $last_sync ) . ' ' . __( 'ago', 'shelterkit-pets' ) ); ?>
							<br>
							<small><?php echo esc_html( wp_date( 'F j, Y g:i a', $last_sync ) ); ?></small>
						</p>
					<?php else : ?>
						<p><?php esc_html_e( 'No sync has been performed yet.', 'shelterkit-pets' ); ?></p>
					<?php endif; ?>

					<?php if ( $next_cron ) : ?>
						<p>
							<strong><?php esc_html_e( 'Next scheduled run:', 'shelterkit-pets' ); ?></strong>
							<?php echo esc_html( wp_date( 'F j, Y g:i a', $next_cron ) ); ?>
							<?php if ( $settings['sync_interval'] === self::SCHEDULE_6PM_SKIP_SUNDAY ) : ?>
								<br><small><?php esc_html_e( 'Sundays are skipped.', 'shelterkit-pets' ); ?></small>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Progress Bar (hidden by default) -->
				<div id="sync-progress" style="display: none; margin: 15px 0;">
					<div style="background: #e0e0e0; border-radius: 4px; overflow: hidden;">
						<div id="sync-progress-bar" style="background: #0073aa; height: 20px; width: 0%; transition: width 0.3s;"></div>
					</div>
					<p id="sync-progress-text" style="margin: 5px 0; font-size: 13px;"></p>
				</div>

				<!-- Results (shown after sync) -->
				<div id="sync-results" style="display: none; margin: 15px 0; padding: 10px; background: #d4edda; border-radius: 4px;">
				</div>

				<p>
					<button type="button" id="sync-button" class="button button-primary">
						<?php esc_html_e( 'Sync Now', 'shelterkit-pets' ); ?>
					</button>
					
					<?php
					$pet_count = wp_count_posts( 'vcps_pet' );
					$total     = ( $pet_count->publish ?? 0 ) + ( $pet_count->draft ?? 0 );
					?>
					<span id="pet-count" style="margin-left: 10px;">
						<?php printf( /* translators: %d: number of pets */ esc_html__( '%d pets in database', 'shelterkit-pets' ), (int) $total ); ?>
					</span>
				</p>
			</div>
			<?php endif; ?>

			<!-- Settings Form -->
			<form method="post" action="options.php">
				<?php
				settings_fields( self::PAGE_SLUG );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * What the Sync Log calls a trigger or an outcome.
	 *
	 * The log stores these as fixed words (see Petsync_Sync_Log::build_entry()),
	 * which the screen used to print as they were, in English on every site.
	 *
	 * @since 3.2.0
	 *
	 * @param string $value A stored trigger or outcome.
	 */
	private static function sync_log_label( string $value ): string {
		$labels = array(
			'manual'  => __( 'Sync Now', 'shelterkit-pets' ),
			'cron'    => __( 'Scheduled', 'shelterkit-pets' ),
			'success' => __( 'Complete', 'shelterkit-pets' ),
			'partial' => __( 'Partial', 'shelterkit-pets' ),
			'error'   => __( 'Failed', 'shelterkit-pets' ),
		);

		return $labels[ $value ] ?? $value;
	}

	public function render_sync_log_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$entries = Petsync_Sync_Log::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Sync Log', 'shelterkit-pets' ); ?></h1>
			<p class="description">
				<?php
				printf(
					/* translators: %d: maximum number of log entries kept. */
					esc_html__( 'Records of the most recent %d sync attempts. Newest first.', 'shelterkit-pets' ),
					(int) Petsync_Sync_Log::MAX_ENTRIES
				);
				?>
			</p>

			<?php if ( empty( $entries ) ) : ?>
				<div class="card" style="max-width: 600px;">
					<p><?php esc_html_e( 'No syncs have been recorded yet.', 'shelterkit-pets' ); ?></p>
					<p>
						<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=vcps_pet&page=' . self::PAGE_SLUG ) . '#' . self::PETSTABLISHED_SECTION ); ?>">
							<?php esc_html_e( 'Go to Settings', 'shelterkit-pets' ); ?>
						</a>
					</p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat striped ps-sync-log">
					<thead>
						<tr>
							<th class="col-when"><?php esc_html_e( 'When', 'shelterkit-pets' ); ?></th>
							<th class="col-trigger"><?php esc_html_e( 'Trigger', 'shelterkit-pets' ); ?></th>
							<th class="col-outcome"><?php esc_html_e( 'Outcome', 'shelterkit-pets' ); ?></th>
							<th class="col-counts"><?php esc_html_e( 'Counts', 'shelterkit-pets' ); ?></th>
							<th class="col-details"><?php esc_html_e( 'Details', 'shelterkit-pets' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<?php
							$id        = (string) ( $entry['id'] ?? '' );
							$started   = (int) ( $entry['started'] ?? 0 );
							$ended     = (int) ( $entry['ended'] ?? $started );
							$duration  = (int) ( $entry['duration'] ?? max( 0, $ended - $started ) );
							$trigger   = (string) ( $entry['trigger'] ?? 'manual' );
							$outcome   = (string) ( $entry['outcome'] ?? 'success' );
							$stats     = is_array( $entry['stats'] ?? null ) ? $entry['stats'] : array();
							$errors    = is_array( $entry['errors'] ?? null ) ? $entry['errors'] : array();
							$note      = isset( $entry['note'] ) ? (string) $entry['note'] : '';
							$detail_id = 'ps-detail-' . sanitize_html_class( $id );
							?>
							<tr>
								<td class="col-when">
									<?php echo esc_html( wp_date( 'M j, Y g:i a', $started ) ); ?>
									<br><small>
									<?php
										/* translators: %d: duration in seconds. */
										printf( esc_html__( '%ds', 'shelterkit-pets' ), (int) $duration );
									?>
									</small>
								</td>
								<td class="col-trigger">
									<span class="ps-badge ps-badge-trigger-<?php echo esc_attr( $trigger ); ?>">
										<?php echo esc_html( self::sync_log_label( $trigger ) ); ?>
									</span>
								</td>
								<td class="col-outcome">
									<span class="ps-badge ps-badge-outcome-<?php echo esc_attr( $outcome ); ?>">
										<?php echo esc_html( self::sync_log_label( $outcome ) ); ?>
									</span>
									<?php if ( $note ) : ?>
										<span class="note"><?php echo esc_html( $note ); ?></span>
									<?php endif; ?>
								</td>
								<td class="col-counts counts">
									<?php
									printf(
										/* translators: Pets a sync handled. 1: created, 2: updated, 3: unchanged, 4: removed (made drafts), 5: with errors. */
										esc_html__( 'Created %1$d · Updated %2$d · Unchanged %3$d · Removed %4$d · Errors %5$d', 'shelterkit-pets' ),
										(int) ( $stats['created'] ?? 0 ),
										(int) ( $stats['updated'] ?? 0 ),
										(int) ( $stats['unchanged'] ?? 0 ),
										(int) ( $stats['removed'] ?? 0 ),
										(int) ( $stats['errors'] ?? 0 )
									);
									if ( ! empty( $stats['adopted'] ) ) {
										echo ' · ';
										printf(
											/* translators: %d: how many pets that had left the feed a sync found adopted on Petstablished. */
											esc_html__( 'Marked adopted %d', 'shelterkit-pets' ),
											(int) $stats['adopted']
										);
									}
									?>
								</td>
								<td class="col-details">
									<button type="button" class="button-link ps-detail-toggle" data-target="<?php echo esc_attr( $detail_id ); ?>">
										<?php esc_html_e( 'Show details', 'shelterkit-pets' ); ?>
									</button>
								</td>
							</tr>
							<tr id="<?php echo esc_attr( $detail_id ); ?>" class="detail-row" style="display:none;">
								<td colspan="5">
									<dl>
										<dt><?php esc_html_e( 'Started', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo esc_html( wp_date( 'F j, Y g:i:s a', $started ) ); ?></dd>
										<dt><?php esc_html_e( 'Ended', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo esc_html( wp_date( 'F j, Y g:i:s a', $ended ) ); ?></dd>
										<dt><?php esc_html_e( 'Duration', 'shelterkit-pets' ); ?></dt>
										<dd>
										<?php
											/* translators: %d: duration in seconds. */
											printf( esc_html__( '%d seconds', 'shelterkit-pets' ), (int) $duration );
										?>
										</dd>
										<dt><?php esc_html_e( 'Created', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo (int) ( $stats['created'] ?? 0 ); ?></dd>
										<dt><?php esc_html_e( 'Updated', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo (int) ( $stats['updated'] ?? 0 ); ?></dd>
										<dt><?php esc_html_e( 'Unchanged', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo (int) ( $stats['unchanged'] ?? 0 ); ?></dd>
										<dt><?php esc_html_e( 'Removed', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo (int) ( $stats['removed'] ?? 0 ); ?></dd>
										<dt><?php esc_html_e( 'Marked adopted', 'shelterkit-pets' ); ?></dt>
										<dd><?php echo (int) ( $stats['adopted'] ?? 0 ); ?></dd>
										<dt><?php esc_html_e( 'Errors', 'shelterkit-pets' ); ?></dt>
										<dd>
											<?php echo (int) ( $stats['errors'] ?? 0 ); ?>
											<?php if ( ! empty( $errors ) ) : ?>
												<pre><?php echo esc_html( implode( "\n", $errors ) ); ?></pre>
											<?php endif; ?>
										</dd>
										<?php if ( $note ) : ?>
											<dt><?php esc_html_e( 'Note', 'shelterkit-pets' ); ?></dt>
											<dd><?php echo esc_html( $note ); ?></dd>
										<?php endif; ?>
									</dl>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public function enqueue_assets( $hook ): void {
		if ( ! str_contains( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'petsync-admin',
			PETSYNC_URL . 'assets/css/admin.css',
			array(),
			PETSYNC_VERSION
		);

		// The Sync Now runner and the Sync Log's details toggle. Each wires
		// itself up only if its screen's markup is present.
		wp_enqueue_script(
			'petsync-admin',
			PETSYNC_URL . 'assets/js/admin.js',
			array(),
			PETSYNC_VERSION,
			true
		);

		wp_localize_script(
			'petsync-admin',
			'petsyncAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'petsync_sync' ),
				'batchSize' => (int) self::get_settings()['batch_size'],
				'i18n'      => array(
					'starting'       => __( 'Starting...', 'shelterkit-pets' ),
					'fetching'       => __( 'Fetching pets from Petstablished...', 'shelterkit-pets' ),
					'found'          => __( 'Found', 'shelterkit-pets' ),
					'processingPets' => __( 'pets. Processing...', 'shelterkit-pets' ),
					'processing'     => __( 'Processing:', 'shelterkit-pets' ),
					'finishing'      => __( 'Finishing up...', 'shelterkit-pets' ),
					'error'          => __( 'Error:', 'shelterkit-pets' ),
					'syncNow'        => __( 'Sync Now', 'shelterkit-pets' ),
					'complete'       => __( 'Sync Complete!', 'shelterkit-pets' ),
					'created'        => __( 'Created:', 'shelterkit-pets' ),
					'updated'        => __( 'Updated:', 'shelterkit-pets' ),
					'unchanged'      => __( 'Unchanged:', 'shelterkit-pets' ),
					'removed'        => __( 'Removed:', 'shelterkit-pets' ),
					'adopted'        => __( 'Marked adopted:', 'shelterkit-pets' ),
					'lastSync'       => __( 'Last sync:', 'shelterkit-pets' ),
					'justNow'        => __( 'Just now', 'shelterkit-pets' ),
					'showDetails'    => __( 'Show details', 'shelterkit-pets' ),
					'hideDetails'    => __( 'Hide details', 'shelterkit-pets' ),
				),
			)
		);
	}

	public function display_notices(): void {
		// The result of a sync, passed back by the redirect after it. It only
		// picks which of three fixed messages to show, and changes nothing.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, see above.
		if ( ! isset( $_GET['petsync_sync'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, see above.
		$status  = sanitize_text_field( wp_unslash( $_GET['petsync_sync'] ) );
		$message = '';
		$type    = 'success';

		switch ( $status ) {
			case 'started':
				$message = __( 'Sync started. This may take a few minutes.', 'shelterkit-pets' );
				$type    = 'info';
				break;
			case 'complete':
				$message = __( 'Sync completed successfully.', 'shelterkit-pets' );
				break;
			case 'error':
				$message = __( 'Sync failed. Please check your API credentials.', 'shelterkit-pets' );
				$type    = 'error';
				break;
		}

		if ( $message ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $message ) );
		}
	}

	public function add_settings_link( $links ): array {
		$url  = admin_url( 'edit.php?post_type=vcps_pet&page=' . self::PAGE_SLUG );
		$link = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'shelterkit-pets' ) );
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Warn when the provider has stopped listing pets that are still published.
	 *
	 * Not the same as "the sync failed". Cron keeps running and keeps
	 * succeeding-with-nothing, so petsync_last_sync stays recent while the
	 * catalogue quietly goes out of date. This counts pets the provider has not
	 * mentioned for a while, which is the fact that actually matters: a shelter
	 * advertising animals that were adopted weeks ago.
	 */
	public function display_staleness_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'vcps_pet' ) ) {
			return;
		}

		$days = (int) ( self::get_settings()['stale_notice_days'] ?? 0 );
		if ( $days < 1 ) {
			return;
		}

		$stale = \Petsync_Sync::get_stale_pets( $days );
		if ( ! $stale ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Some pets may no longer be available.', 'shelterkit-pets' ),
			esc_html(
				sprintf(
					/* translators: 1: number of pets, 2: number of days */
					_n(
						'%1$d published pet has not appeared in a sync for over %2$d days. It may have been adopted or withdrawn.',
						'%1$d published pets have not appeared in a sync for over %2$d days. They may have been adopted or withdrawn.',
						count( $stale ),
						'shelterkit-pets'
					),
					count( $stale ),
					$days
				)
			)
		);
	}
}
