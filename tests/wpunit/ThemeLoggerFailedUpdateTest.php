<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Loggers\Theme_Logger;

/**
 * A theme update that fails at download or unzip never reaches
 * upgrader_install_package_result. bulk_upgrade() (used by "Update now" on the
 * themes screen) still fires upgrader_process_complete, which logged the
 * failure as a successful update. A single upgrade(), also used by automatic
 * updates, logged nothing. Same bug as issue 420 for plugins.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit ThemeLoggerFailedUpdateTest
 */
class ThemeLoggerFailedUpdateTest extends \Codeception\TestCase\WPTestCase {
	private const SLUG = 'sh-probe-update-theme';

	private const SECOND_SLUG = 'sh-probe-update-theme-two';

	private const THIRD_SLUG = 'sh-probe-update-theme-three';

	/** Package URL with secrets in every place they can be. */
	private const FAKE_PACKAGE = 'https://user:s3cret@downloads.example.invalid/edd-sl/package_download/s3cret/theme.zip?license=s3cret';

	private const OPTION_NAME = 'SimpleThemeLogger_theme_info_before_update';

	/** @var array<string,array<string,string>> Offered updates, with theme slug as key. */
	private $offers = array();

	/** @var string[] */
	private $temp_files = array();

	/** @var int */
	private $latest_id_before = 0;

	/** @var int */
	private $ob_level = 0;

	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		add_filter( 'filesystem_method', array( $this, 'filter_filesystem_method' ) );
		add_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ), 10, 3 );
		add_filter( 'site_transient_update_themes', array( $this, 'filter_offer_updates' ) );

		foreach ( $this->all_slugs() as $slug ) {
			$this->remove_theme_dir( $slug );
			$this->write_theme_dir( $slug, '1.0.0' );
		}

		wp_clean_themes_cache();

		// A snapshot from an earlier update, which must not end up in events
		// for updates that never got to upgrader_pre_install.
		update_option( self::OPTION_NAME, wp_json_encode( array_fill_keys( $this->all_slugs(), '0.5.0' ) ), false );

		$this->latest_id_before = $this->latest_event_id();
		$this->ob_level         = ob_get_level();
	}

	public function tearDown(): void {
		$this->close_skin_output_buffers();

		remove_filter( 'filesystem_method', array( $this, 'filter_filesystem_method' ) );
		remove_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ) );
		remove_filter( 'site_transient_update_themes', array( $this, 'filter_offer_updates' ) );

		foreach ( $this->all_slugs() as $slug ) {
			$this->remove_theme_dir( $slug );
		}

		foreach ( $this->temp_files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}

		wp_clean_themes_cache();
		delete_option( self::OPTION_NAME );

		parent::tearDown();
	}

	public function test_single_update_that_fails_at_download_is_logged_as_failed() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );

		$this->run_single_update( new WP_Ajax_Upgrader_Skin() );

		$context = $this->assert_one_failed_event();
		$this->assertSame( 'download_failed', $context['error_code'] );
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
		$this->assertSame( 'https://downloads.example.invalid', $context['theme_update_info_package'] );
	}

	public function test_single_update_that_fails_at_unzip_is_logged_as_failed() {
		$this->offer_update( self::SLUG, $this->write_broken_zip() );

		$this->run_single_update( new WP_Ajax_Upgrader_Skin() );

		$context = $this->assert_one_failed_event();
		$this->assertSame( 'incompatible_archive', $context['error_code'] );
	}

	public function test_single_update_with_skin_that_keeps_no_errors_is_logged_as_failed() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );

		$this->run_single_update( $this->silent_skin() );

		$context = $this->assert_one_failed_event();
		$this->assertSame( 'update_failed', $context['error_code'] );
		$this->assertSame( 'Theme update failed.', $context['error_message'] );
	}

	public function test_automatic_update_that_fails_at_download_is_logged_as_failed() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );

		$this->assertNotTrue( $this->run_automatic_update() );

		$context = $this->assert_one_failed_event();
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
	}

	public function test_automatic_update_that_fails_at_unzip_is_logged_as_failed() {
		$this->offer_update( self::SLUG, $this->write_broken_zip() );

		$this->assertNotTrue( $this->run_automatic_update() );

		$context = $this->assert_one_failed_event();
		$this->assertNotEmpty( $context['error_message'] );
	}

	public function test_bulk_update_that_fails_at_download_is_logged_as_failed() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );

		$this->run_bulk_update( array( self::SLUG ) );

		$context = $this->assert_one_failed_event();
		$this->assertSame( 'download_failed', $context['error_code'] );
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
		$this->assertSame( 'https://downloads.example.invalid', $context['theme_update_info_package'] );
	}

	public function test_bulk_update_that_fails_at_unzip_is_logged_as_failed() {
		$this->offer_update( self::SLUG, $this->write_broken_zip() );

		$this->run_bulk_update( array( self::SLUG ) );

		$context = $this->assert_one_failed_event();
		$this->assertSame( 'incompatible_archive', $context['error_code'] );
	}

	public function test_bulk_update_refused_for_wordpress_version_is_logged_as_failed() {
		$this->skip_without_bulk_version_checks();
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ), array( 'requires' => '99.0' ) );

		$this->run_bulk_update( array( self::SLUG ) );

		$context = $this->assert_one_failed_event( null );
		$this->assertSame( 'incompatible_wp_required_version', $context['error_code'] );
	}

	public function test_bulk_update_refused_for_php_version_is_logged_as_failed() {
		$this->skip_without_bulk_version_checks();
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ), array( 'requires_php' => '99.0' ) );

		$this->run_bulk_update( array( self::SLUG ) );

		$context = $this->assert_one_failed_event( null );
		$this->assertSame( 'incompatible_php_required_version', $context['error_code'] );
	}

	public function test_bulk_update_of_theme_already_up_to_date_is_not_logged() {
		$this->run_bulk_update( array( self::SLUG ) );

		$this->assertSame( array(), $this->theme_events() );
	}

	public function test_bulk_update_of_several_themes_logs_each_with_its_own_outcome() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );
		$this->offer_update( self::SECOND_SLUG, $this->write_theme_zip( self::SECOND_SLUG ) );

		$this->run_bulk_update( $this->all_slugs() );

		$events = $this->theme_events();
		$this->assertSame(
			array( 'theme_update_failed', 'theme_updated' ),
			array_column( $events, '_message_key' )
		);
		$this->assertSame( self::SLUG, $events[0]['theme_name'] );

		// The skin's errors can't be tied to one theme here, so the generic error is used.
		$this->assertSame( 'update_failed', $events[0]['error_code'] );

		$this->assertSame( self::SECOND_SLUG, $events[1]['theme_name'] );
		$this->assertSame( '1.0.0', $events[1]['theme_prev_version'] );
		$this->assertSame( '2.0.0', $events[1]['theme_version'] );
	}

	public function test_bulk_update_that_fails_at_install_is_still_logged_once() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );
		$this->fail_install_at( 'upgrader_source_selection' );

		$this->run_bulk_update( array( self::SLUG ) );

		$events = $this->theme_events();
		$this->assertSame( array( 'theme_update_failed' ), array_column( $events, '_message_key' ) );
		$this->assertSame( '1.0.0', $events[0]['theme_prev_version'] );
		$this->assertSame( 'probe_install_failed', $events[0]['rollback_error_code'] );
	}

	public function test_bulk_update_that_fails_after_files_were_moved_to_backup_is_logged_once() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		// The theme's files are gone here, until WordPress restores them on shutdown.
		$this->fail_install_at( 'upgrader_clear_destination' );

		$this->run_bulk_update( array( self::SLUG ) );
		$this->assertFileDoesNotExist( get_theme_root() . '/' . self::SLUG . '/style.css' );

		$events = $this->theme_events();
		$this->assertSame( array( 'theme_update_failed' ), array_column( $events, '_message_key' ) );
		$this->assertSame( self::SLUG, $events[0]['theme_name'] );
		$this->assertSame( '1.0.0', $events[0]['theme_prev_version'] );
	}

	public function test_theme_skipped_as_up_to_date_after_an_update_in_the_same_request_is_not_logged_again() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );
		$this->run_bulk_update( array( self::SLUG ) );

		$this->offers = array();
		$this->run_bulk_update( array( self::SLUG ) );

		$this->assert_one_updated_event();
	}

	public function test_successful_single_update_is_logged_as_updated() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		$this->run_single_update( new WP_Ajax_Upgrader_Skin() );

		$this->assert_one_updated_event();
	}

	public function test_successful_automatic_update_is_logged_as_updated() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		$this->assertTrue( $this->run_automatic_update() );
		$this->assertStringContainsString(
			'Version: 2.0.0',
			file_get_contents( get_theme_root() . '/' . self::SLUG . '/style.css' )
		);

		$this->assert_one_updated_event();
	}

	public function test_successful_single_update_that_keeps_update_cache_logs_new_version() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		// Fill the theme cache with the old version. WordPress does not clear it
		// before upgrader_process_complete when called like this, as automatic updates do.
		$this->assertSame( '1.0.0', wp_get_theme( self::SLUG )->get( 'Version' ) );

		( new Theme_Upgrader( new WP_Ajax_Upgrader_Skin() ) )->upgrade( self::SLUG, array( 'clear_update_cache' => false ) );
		$this->close_skin_output_buffers();
		$this->run_theme_logger_shutdown();

		$this->assert_one_updated_event();
	}

	public function test_automatic_update_that_fails_at_install_is_logged_once() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		$this->fail_install_at( 'upgrader_source_selection' );

		$this->assertNotTrue( $this->run_automatic_update() );

		$events = $this->theme_events();
		$this->assertSame( array( 'theme_update_failed' ), array_column( $events, '_message_key' ) );
		$this->assertSame( self::SLUG, $events[0]['theme_name'] );
		$this->assertSame( '1.0.0', $events[0]['theme_prev_version'] );
		$this->assertSame( 'probe_install_failed', $events[0]['rollback_error_code'] );
	}

	public function test_successful_bulk_update_is_logged_as_updated() {
		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );

		$this->run_bulk_update( array( self::SLUG ) );

		$this->assert_one_updated_event();
	}

	public function test_failed_update_followed_by_successful_retry_logs_both() {
		$this->offer_update( self::SLUG, self::FAKE_PACKAGE );
		$this->run_bulk_update( array( self::SLUG ) );

		$this->offer_update( self::SLUG, $this->write_theme_zip( self::SLUG ) );
		$this->run_bulk_update( array( self::SLUG ) );

		$this->assertSame(
			array( 'theme_update_failed', 'theme_updated' ),
			array_column( $this->theme_events(), '_message_key' )
		);
	}

	public function test_process_complete_fired_by_custom_updater_still_logs_updated() {
		// Some updaters fire the action themselves, without running bulk_upgrade().
		$upgrader       = new Theme_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$upgrader->bulk = true;

		do_action(
			'upgrader_process_complete',
			$upgrader,
			array(
				'action' => 'update',
				'type'   => 'theme',
				'bulk'   => true,
				'themes' => array( self::SLUG ),
			)
		);

		$this->assertSame( array( 'theme_updated' ), array_column( $this->theme_events(), '_message_key' ) );
	}

	/**
	 * Assert that exactly one event was logged, a failed update of the first theme.
	 *
	 * @param string|null $new_version Expected version it failed to update to, null when it is unknown.
	 * @return array Context of the event.
	 */
	private function assert_one_failed_event( $new_version = '2.0.0' ): array {
		$events = $this->theme_events();

		$this->assertSame( array( 'theme_update_failed' ), array_column( $events, '_message_key' ) );

		$context = $events[0];
		$this->assertSame( 'warning', $context['level'] );
		$this->assertSame( self::SLUG, $context['theme_slug'] );
		$this->assertSame( self::SLUG, $context['theme_name'] );
		$this->assertSame( '1.0.0', $context['theme_version'] );
		$this->assertSame( $new_version, $context['theme_new_version'] ?? null );
		$this->assertArrayNotHasKey( 'theme_prev_version', $context );
		$this->assertStringNotContainsString( 's3cret', wp_json_encode( $context ), 'Secrets in the package URL must not be logged.' );

		return $context;
	}

	private function assert_one_updated_event(): void {
		$events = $this->theme_events();

		$this->assertSame( array( 'theme_updated' ), array_column( $events, '_message_key' ) );
		$this->assertSame( 'info', $events[0]['level'] );
		$this->assertSame( '1.0.0', $events[0]['theme_prev_version'] );
		$this->assertSame( '2.0.0', $events[0]['theme_version'] );
		$this->assertArrayNotHasKey( 'error_code', $events[0] );
	}

	/**
	 * Theme_Upgrader::bulk_upgrade() checks required versions since WordPress 6.5.
	 */
	private function skip_without_bulk_version_checks(): void {
		if ( version_compare( get_bloginfo( 'version' ), '6.5', '<' ) ) {
			$this->markTestSkipped( 'Bulk theme updates do not check required versions before WordPress 6.5.' );
		}
	}

	/**
	 * Make the update fail while the package is being installed.
	 *
	 * @param string $filter Upgrader filter to return an error from.
	 */
	private function fail_install_at( string $filter ): void {
		add_filter(
			$filter,
			function () {
				return new WP_Error( 'probe_install_failed', 'Install failed.' );
			},
			99
		);
	}

	private function run_single_update( $skin ): void {
		( new Theme_Upgrader( $skin ) )->upgrade( self::SLUG );
		$this->close_skin_output_buffers();
		$this->run_theme_logger_shutdown();
	}

	private function run_bulk_update( array $slugs ): void {
		( new Theme_Upgrader( new WP_Ajax_Upgrader_Skin() ) )->bulk_upgrade( $slugs );
		$this->close_skin_output_buffers();
		$this->run_theme_logger_shutdown();
	}

	/**
	 * Update the first theme the way WP-Cron does.
	 *
	 * @return mixed True when it succeeded. Null when it failed before install.
	 */
	private function run_automatic_update() {
		add_filter( 'automatic_updater_disabled', '__return_false' );
		add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
		add_filter( 'auto_update_theme', '__return_true' );

		$result = ( new WP_Automatic_Updater() )->update( 'theme', (object) $this->offers[ self::SLUG ] );

		$this->close_skin_output_buffers();
		$this->run_theme_logger_shutdown();

		return $result;
	}

	/**
	 * Run what the theme logger has hooked on shutdown, twice, since nothing
	 * may be logged again the second time. Firing the whole action would
	 * also run WordPress's own shutdown functions.
	 */
	private function run_theme_logger_shutdown(): void {
		global $wp_filter;

		for ( $i = 0; $i < 2; $i++ ) {
			foreach ( $wp_filter['shutdown']->callbacks ?? array() as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'];

					if ( is_array( $function ) && $function[0] instanceof Theme_Logger ) {
						call_user_func( $function );
					}
				}
			}
		}
	}

	/**
	 * Get events the theme logger has logged since the test started, oldest first.
	 *
	 * @return array<int,array<string,string>> Context of each event, plus its level.
	 */
	private function theme_events(): array {
		global $wpdb;
		$sh             = Simple_History::get_instance();
		$events_table   = $sh->get_events_table_name();
		$contexts_table = $sh->get_contexts_table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, level FROM {$events_table} WHERE id > %d AND logger = 'SimpleThemeLogger' ORDER BY id",
				$this->latest_id_before
			)
		);

		$events = array();

		foreach ( $rows as $row ) {
			$context = $wpdb->get_results(
				$wpdb->prepare( "SELECT `key`, value FROM {$contexts_table} WHERE history_id = %d", $row->id )
			);

			$events[] = array( 'level' => $row->level ) + wp_list_pluck( $context, 'value', 'key' );
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $events;
	}

	private function latest_event_id(): int {
		global $wpdb;
		$table = Simple_History::get_instance()->get_events_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
	}

	public function filter_filesystem_method() {
		return 'direct';
	}

	public function filter_pre_http_request( $preempt, $args, $url ) {
		if ( $url === self::FAKE_PACKAGE ) {
			return new WP_Error( 'http_request_failed', 'Fake host is unreachable.' );
		}

		if ( strpos( $url, 'api.wordpress.org' ) === false ) {
			return $preempt;
		}

		return array(
			'headers'  => array(),
			'body'     => '{"plugins":[],"themes":[],"no_update":[],"translations":[]}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function offer_update( string $slug, string $package, array $extra = array() ): void {
		$this->offers[ $slug ] = array(
			'theme'       => $slug,
			'new_version' => '2.0.0',
			'url'         => 'https://example.invalid/',
			'package'     => $package,
		) + $extra;
	}

	public function filter_offer_updates( $current ) {
		$current               = is_object( $current ) ? $current : new stdClass();
		$current->last_checked = time();
		$current->checked      = array_fill_keys( $this->all_slugs(), '1.0.0' );
		$current->response     = $this->offers;

		return $current;
	}

	/**
	 * A skin that prints nothing and keeps no errors, like WP-CLI's.
	 */
	private function silent_skin() {
		return new class() extends WP_Upgrader_Skin {
			public function header() {}
			public function footer() {}
			public function feedback( $feedback, ...$args ) {}
			public function error( $errors ) {}
			public function before() {}
			public function after() {}
		};
	}

	/**
	 * Automatic_Upgrader_Skin opens an output buffer in header() that an early
	 * failure leaves open. Close it so PHPUnit does not flag the test as risky.
	 */
	private function close_skin_output_buffers(): void {
		while ( ob_get_level() > $this->ob_level ) {
			ob_end_clean();
		}
	}

	private function all_slugs(): array {
		return array( self::SLUG, self::SECOND_SLUG, self::THIRD_SLUG );
	}

	private function theme_files( string $slug, string $version ): array {
		return array(
			'style.css' => "/*\nTheme Name: {$slug}\nVersion: {$version}\nAuthor: Simple History tests\n*/\n",
			'index.php' => "<?php\n",
		);
	}

	private function write_theme_dir( string $slug, string $version ): void {
		$dir = get_theme_root() . '/' . $slug;
		wp_mkdir_p( $dir );

		foreach ( $this->theme_files( $slug, $version ) as $name => $content ) {
			file_put_contents( $dir . '/' . $name, $content );
		}
	}

	private function remove_theme_dir( string $slug ): void {
		$dir = get_theme_root() . '/' . $slug;

		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( glob( $dir . '/*' ) as $file ) {
			unlink( $file );
		}

		rmdir( $dir );
	}

	private function write_theme_zip( string $slug ): string {
		$files = array();

		foreach ( $this->theme_files( $slug, '2.0.0' ) as $name => $content ) {
			$files[ $slug . '/' . $name ] = $content;
		}

		return $this->write_zip_files( $files );
	}

	private function write_zip_files( array $files ): string {
		$path = $this->temp_file();
		$zip  = new ZipArchive();
		$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );

		foreach ( $files as $name => $content ) {
			$zip->addFromString( $name, $content );
		}

		$zip->close();

		return $path;
	}

	private function write_broken_zip(): string {
		$path = $this->temp_file();
		file_put_contents( $path, 'This is not a zip file.' );

		return $path;
	}

	private function temp_file(): string {
		$path               = get_temp_dir() . 'sh-probe-theme-' . wp_generate_password( 8, false ) . '.zip';
		$this->temp_files[] = $path;

		return $path;
	}
}
