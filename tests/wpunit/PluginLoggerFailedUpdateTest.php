<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use function Simple_History\tests\get_latest_row;
use function Simple_History\tests\get_latest_context;

/**
 * Issue 420: a plugin update that fails at download or unzip never reaches
 * upgrader_install_package_result. bulk_upgrade() (used by "Update now" on the
 * plugins screen) still fires upgrader_process_complete, which logged the
 * failure as a successful update. A single upgrade() logged nothing.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit PluginLoggerFailedUpdateTest
 */
class PluginLoggerFailedUpdateTest extends \Codeception\TestCase\WPTestCase {
	private const SLUG = 'sh-probe-update-plugin';

	private const FAKE_PACKAGE = 'https://downloads.example.invalid/sh-probe-update-plugin.2.0.0.zip';

	/**
	 * What is logged for FAKE_PACKAGE: the host only, since it is not WordPress.org.
	 */
	private const FAKE_PACKAGE_HOST = 'https://downloads.example.invalid';

	/** @var string */
	private $plugin_dir;

	/** @var string */
	private $plugin_file;

	/** @var string */
	private $zip_file;

	/** @var string */
	private $offered_package = '';

	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		add_filter( 'filesystem_method', array( $this, 'filter_filesystem_method' ) );
		add_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ), 10, 3 );

		$this->plugin_dir  = WP_PLUGIN_DIR . '/' . self::SLUG;
		$this->plugin_file = self::SLUG . '/' . self::SLUG . '.php';
		$this->zip_file    = get_temp_dir() . self::SLUG . '-2.0.0.zip';

		$this->remove_plugin_dir();
		$this->write_plugin_dir( '1.0.0' );
		$this->write_plugin_zip( '2.0.0' );
		wp_clean_plugins_cache( true );

		delete_option( 'SimplePluginLogger_plugin_info_before_update' );
	}

	public function tearDown(): void {
		remove_filter( 'filesystem_method', array( $this, 'filter_filesystem_method' ) );
		remove_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ) );
		remove_filter( 'site_transient_update_plugins', array( $this, 'filter_offer_update' ) );
		$this->remove_plugin_dir();

		if ( file_exists( $this->zip_file ) ) {
			unlink( $this->zip_file );
		}

		wp_clean_plugins_cache( true );
		delete_option( 'SimplePluginLogger_plugin_info_before_update' );

		parent::tearDown();
	}

	public function test_bulk_update_that_fails_at_download_is_logged_as_failed() {
		$this->offer_update( self::FAKE_PACKAGE );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$ob_level = ob_get_level();
		$upgrader->bulk_upgrade( array( $this->plugin_file ) );
		$this->close_skin_output_buffers( $ob_level );

		$row = get_latest_row();
		$this->assertSame( 'SimplePluginLogger', $row['logger'] );
		$this->assertSame( 'warning', $row['level'] );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_bulk_updated_failed', $context['_message_key'] );
		$this->assertSame( 'SH Probe Update Plugin', $context['plugin_name'] );
		$this->assertSame( '1.0.0', $context['plugin_version'] );
		$this->assertSame( 'download_failed', $context['error_code'] );
		$this->assertStringContainsString( 'Download failed.', $context['error_message'] );
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
		$this->assertSame( '2.0.0', $context['plugin_new_version'] );
		$this->assertSame( self::FAKE_PACKAGE_HOST, $context['plugin_update_info_package'] );
		$this->assertArrayNotHasKey( 'plugin_prev_version', $context );
	}

	public function test_bulk_update_with_skin_that_keeps_no_errors_is_logged_as_failed() {
		$this->offer_update( self::FAKE_PACKAGE );

		$upgrader = new Plugin_Upgrader( $this->silent_skin() );
		$upgrader->bulk_upgrade( array( $this->plugin_file ) );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_bulk_updated_failed', $context['_message_key'] );

		// Skins like the bulk skin on update.php and WP-CLI's only print errors,
		// so the generic upgrader message is used.
		$this->assertSame( 'update_failed', $context['error_code'] );
		$this->assertSame( 'Plugin update failed.', $context['error_message'] );
	}

	public function test_bulk_update_of_plugin_already_up_to_date_is_not_logged() {
		$latest_id_before = $this->latest_event_id();

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$upgrader->bulk_upgrade( array( $this->plugin_file ) );

		$this->assertSame( $latest_id_before, $this->latest_event_id(), 'Skipped up to date plugin must not be logged as updated.' );
	}

	public function test_successful_bulk_update_is_still_logged_as_updated() {
		$this->offer_update( $this->zip_file );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->bulk_upgrade( array( $this->plugin_file ) );

		$this->assertIsArray( $result[ $this->plugin_file ], 'Update failed: ' . $upgrader->skin->get_error_messages() );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_bulk_updated', $context['_message_key'] );
		$this->assertSame( '2.0.0', $context['plugin_version'] );
		$this->assertSame( '1.0.0', $context['plugin_prev_version'] );
		$this->assertArrayNotHasKey( 'error_code', $context );
	}

	public function test_process_complete_fired_by_custom_updater_still_logs_updated() {
		// Some updaters fire the action themselves, without running bulk_upgrade().
		$upgrader       = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$upgrader->bulk = true;

		do_action(
			'upgrader_process_complete',
			$upgrader,
			array(
				'action'  => 'update',
				'type'    => 'plugin',
				'bulk'    => true,
				'plugins' => array( $this->plugin_file ),
			)
		);

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_bulk_updated', $context['_message_key'] );
	}

	public function test_single_update_that_fails_at_download_is_logged_as_failed() {
		$this->offer_update( self::FAKE_PACKAGE );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$ob_level = ob_get_level();
		$upgrader->upgrade( $this->plugin_file );
		$this->close_skin_output_buffers( $ob_level );

		// upgrade() returns without firing upgrader_process_complete, so the logger logs it on shutdown.
		$this->get_logger()->log_single_updates_failed_before_install();

		$row = get_latest_row();
		$this->assertSame( 'SimplePluginLogger', $row['logger'] );
		$this->assertSame( 'warning', $row['level'], 'Failed single updates use the same level as failed bulk updates.' );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_update_failed', $context['_message_key'] );
		$this->assertSame( 'SH Probe Update Plugin', $context['plugin_name'] );
		$this->assertSame( 'download_failed', $context['error_code'] );
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
		$this->assertSame( '2.0.0', $context['plugin_new_version'] );

		// Logged once only.
		$latest_id = $this->latest_event_id();
		$this->get_logger()->log_single_updates_failed_before_install();
		$this->assertSame( $latest_id, $this->latest_event_id() );
	}

	public function test_automatic_update_that_fails_at_download_is_logged_with_the_reason() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';

		add_filter( 'automatic_updater_disabled', '__return_false' );
		add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );
		add_filter( 'auto_update_plugin', '__return_true' );

		$this->offer_update( self::FAKE_PACKAGE );
		$offer = get_site_transient( 'update_plugins' )->response[ $this->plugin_file ];

		$ob_level = ob_get_level();
		( new WP_Automatic_Updater() )->update( 'plugin', $offer );
		$this->close_skin_output_buffers( $ob_level );
		$this->get_logger()->log_single_updates_failed_before_install();

		// Not "Disabling Maintenance mode", which is the last message the skin gets.
		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_update_failed', $context['_message_key'] );
		$this->assertStringContainsString( 'Fake host is unreachable.', $context['error_message'] );
	}

	public function test_single_update_that_succeeds_is_not_logged_as_failed_on_shutdown() {
		$this->offer_update( $this->zip_file );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$upgrader->upgrade( $this->plugin_file );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_updated', $context['_message_key'] );

		$latest_id = $this->latest_event_id();
		$this->get_logger()->log_single_updates_failed_before_install();
		$this->assertSame( $latest_id, $this->latest_event_id() );
	}

	public function test_package_url_is_logged_without_query_or_path() {
		$this->offer_update( self::FAKE_PACKAGE . '?license_key=secret&token=x#frag' );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$ob_level = ob_get_level();
		$upgrader->bulk_upgrade( array( $this->plugin_file ) );
		$this->close_skin_output_buffers( $ob_level );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_bulk_updated_failed', $context['_message_key'] );
		$this->assertSame( self::FAKE_PACKAGE_HOST, $context['plugin_update_info_package'] );
	}

	/**
	 * Tokens in the path, like EDD Software Licensing's, are not logged.
	 * WordPress.org downloads keep their path, since it holds no secret.
	 */
	public function test_package_url_path_is_kept_only_for_wordpress_org() {
		$method = new \ReflectionMethod( $this->get_logger(), 'get_package_url_without_secrets' );
		$method->setAccessible( true );

		$cases = [
			'https://vendor.example/edd-sl/package_download/MTYwOmFiYzEyMw==' => 'https://vendor.example',
			'https://user:pass@vendor.example:8443/dl/plugin.zip?key=1'     => 'https://vendor.example:8443',
			'https://downloads.wordpress.org/plugin/simple-history.5.38.0.zip' => 'https://downloads.wordpress.org/plugin/simple-history.5.38.0.zip',
			'/tmp/plugin.zip?x=1'                                             => '/tmp/plugin.zip',
		];

		foreach ( $cases as $package => $expected ) {
			$this->assertSame( $expected, $method->invoke( $this->get_logger(), $package ), $package );
		}
	}

	public function test_single_update_failure_without_plugin_name_falls_back_to_slug() {
		$this->offer_update( self::FAKE_PACKAGE );

		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$ob_level = ob_get_level();
		$upgrader->upgrade( $this->plugin_file );
		$this->close_skin_output_buffers( $ob_level );

		// A main file without a Plugin Name header.
		file_put_contents( WP_PLUGIN_DIR . '/' . $this->plugin_file, "<?php\n/*\nVersion: 1.0.0\n*/\n" );

		$this->get_logger()->log_single_updates_failed_before_install();

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_update_failed', $context['_message_key'] );
		$this->assertSame( self::SLUG, $context['plugin_name'] );
	}

	public function test_single_update_failure_at_install_is_logged_as_warning() {
		$upgrader               = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$upgrader->skin->result = new WP_Error( 'remove_old_failed', 'Could not remove the old plugin.' );

		do_action(
			'upgrader_process_complete',
			$upgrader,
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => $this->plugin_file,
			)
		);

		$row = get_latest_row();
		$this->assertSame( 'warning', $row['level'] );

		$context = $this->context_to_assoc( get_latest_context() );
		$this->assertSame( 'plugin_update_failed', $context['_message_key'] );
		$this->assertSame( 'remove_old_failed', $context['error_code'] );
	}

	/**
	 * @dataProvider failed_update_message_keys
	 */
	public function test_failed_update_details_show_versions( string $message_key ) {
		$html = $this->details_html(
			array(
				'_message_key'       => $message_key,
				'plugin_name'        => 'SH Probe Update Plugin',
				'plugin_version'     => '1.0.0',
				'plugin_new_version' => '2.0.0',
			)
		);

		$this->assertStringContainsString( 'Installed version', $html );
		$this->assertStringContainsString( '1.0.0', $html );
		$this->assertStringContainsString( 'Update to', $html );
		$this->assertStringContainsString( '2.0.0', $html );
	}

	/**
	 * @dataProvider failed_update_message_keys
	 */
	public function test_failed_update_details_skip_missing_versions( string $message_key ) {
		$html = $this->details_html(
			array(
				'_message_key'   => $message_key,
				'plugin_name'    => 'SH Probe Update Plugin',
				'plugin_version' => '1.0.0',
			)
		);

		$this->assertStringContainsString( 'Installed version', $html );
		$this->assertStringNotContainsString( 'Update to', $html );

		$html = $this->details_html(
			array(
				'_message_key' => $message_key,
				'plugin_name'  => 'SH Probe Update Plugin',
			)
		);

		$this->assertStringNotContainsString( 'Installed version', $html );
		$this->assertStringNotContainsString( 'Update to', $html );
	}

	public function failed_update_message_keys(): array {
		return array(
			'single' => array( 'plugin_update_failed' ),
			'bulk'   => array( 'plugin_bulk_updated_failed' ),
		);
	}

	public function filter_filesystem_method() {
		return 'direct';
	}

	public function filter_pre_http_request( $preempt, $args, $url ) {
		if ( strpos( $url, self::FAKE_PACKAGE ) === 0 ) {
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
	private function close_skin_output_buffers( int $level ): void {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
	}

	private function get_logger() {
		return Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePluginLogger' );
	}

	/**
	 * Offer an update through a filter. Setting the transient does not work here,
	 * something on pre_set_site_transient_update_plugins empties its response.
	 */
	private function offer_update( string $package ): void {
		$this->offered_package = $package;
		add_filter( 'site_transient_update_plugins', array( $this, 'filter_offer_update' ) );
	}

	public function filter_offer_update( $current ) {
		$current               = is_object( $current ) ? $current : new stdClass();
		$current->last_checked = time();
		$current->checked      = array( $this->plugin_file => '1.0.0' );
		$current->response     = array(
			$this->plugin_file => (object) array(
				'slug'        => self::SLUG,
				'plugin'      => $this->plugin_file,
				'new_version' => '2.0.0',
				'package'     => $this->offered_package,
			),
		);

		return $current;
	}

	private function latest_event_id() {
		global $wpdb;
		$table = Simple_History::get_instance()->get_events_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
	}

	private function plugin_files( string $version ): array {
		return array(
			self::SLUG . '.php' => "<?php\n/*\nPlugin Name: SH Probe Update Plugin\nVersion: {$version}\nAuthor: Simple History tests\n*/\n",
		);
	}

	private function write_plugin_dir( string $version ): void {
		wp_mkdir_p( $this->plugin_dir );

		foreach ( $this->plugin_files( $version ) as $name => $content ) {
			file_put_contents( $this->plugin_dir . '/' . $name, $content );
		}
	}

	private function write_plugin_zip( string $version ): void {
		$zip = new ZipArchive();
		$zip->open( $this->zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE );

		foreach ( $this->plugin_files( $version ) as $name => $content ) {
			$zip->addFromString( self::SLUG . '/' . $name, $content );
		}

		$zip->close();
	}

	private function remove_plugin_dir(): void {
		if ( ! is_dir( $this->plugin_dir ) ) {
			return;
		}

		foreach ( glob( $this->plugin_dir . '/*' ) as $file ) {
			unlink( $file );
		}

		rmdir( $this->plugin_dir );
	}

	private function details_html( array $context ): string {
		$row = (object) array(
			'logger'  => 'SimplePluginLogger',
			'level'   => 'warning',
			'message' => 'Failed to update plugin "{plugin_name}"',
			'context' => $context,
		);

		return (string) Simple_History::get_instance()->get_log_row_details_output( $row )->to_html();
	}

	private function context_to_assoc( array $context ): array {
		$assoc = array();

		foreach ( $context as $row ) {
			$assoc[ $row['key'] ] = $row['value'];
		}

		return $assoc;
	}
}
