<?php

use Simple_History\Simple_History;
use Simple_History\Loggers\Options_Logger;

/**
 * Tests logging of the administration email address change flow
 * (Settings > General): request with confirmation mail, confirm via
 * options.php?adminhash=…, cancel via options.php?dismiss=new_admin_email.
 *
 * Issue 412: none of the three steps were logged.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit OptionsLoggerAdminEmailTest
 */
class OptionsLoggerAdminEmailTest extends \Codeception\TestCase\WPTestCase {
	/** @var Simple_History */
	private $sh;

	/** @var Options_Logger */
	private $logger;

	public function setUp(): void {
		parent::setUp();

		$this->sh     = Simple_History::get_instance();
		$this->logger = $this->sh->get_instantiated_logger_by_slug( 'SimpleOptionsLogger' );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		update_option( 'admin_email', 'current@example.com' );
		delete_option( 'adminhash' );
		delete_option( 'new_admin_email' );

		// Core hooks this from wp-admin/includes/admin-filters.php, which
		// is not loaded in the test environment.
		if ( ! function_exists( 'update_option_new_admin_email' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( ! has_action( 'add_option_new_admin_email', 'update_option_new_admin_email' ) ) {
			add_action( 'add_option_new_admin_email', 'update_option_new_admin_email', 10, 2 );
			add_action( 'update_option_new_admin_email', 'update_option_new_admin_email', 10, 2 );
		}
	}

	public function tearDown(): void {
		unset( $_GET['adminhash'], $_GET['dismiss'], $_GET['network_admin_hash'], $_REQUEST['option_page'] );
		parent::tearDown();
	}

	public function test_logs_admin_email_change_request() {
		$count_before = $this->get_event_count();

		// Settings > General posts new_admin_email. The option usually does
		// not exist yet, so update_option() adds it.
		$_REQUEST['option_page'] = 'general';
		update_option( 'new_admin_email', 'new@example.com' );

		$this->assertSame( $count_before + 1, $this->get_event_count(), 'Exactly one event should be logged' );

		$context = $this->get_latest_context();
		$this->assertSame( 'admin_email_change_requested', $context['_message_key'] );
		$this->assertSame( 'new@example.com', $context['new_admin_email'] );
		$this->assertSame( 'current@example.com', $context['admin_email'] );
	}

	public function test_logs_request_when_pending_address_is_replaced() {
		$_REQUEST['option_page'] = 'general';
		update_option( 'new_admin_email', 'first@example.com' );

		$count_before = $this->get_event_count();

		// Option exists now, so this goes through updated_option. The
		// generic option_updated event must not be logged as well.
		update_option( 'new_admin_email', 'second@example.com' );

		$this->assertSame( $count_before + 1, $this->get_event_count(), 'Exactly one event should be logged' );

		$context = $this->get_latest_context();
		$this->assertSame( 'admin_email_change_requested', $context['_message_key'] );
		$this->assertSame( 'second@example.com', $context['new_admin_email'] );
	}

	public function test_does_not_log_request_for_current_address() {
		$count_before = $this->get_event_count();

		// Saving the General settings without changing the address posts
		// the current address. Core sends no confirmation for it.
		$_REQUEST['option_page'] = 'general';
		update_option( 'new_admin_email', 'current@example.com' );

		$this->assertSame( $count_before, $this->get_event_count() );
	}

	public function test_logs_confirmed_admin_email_change() {
		$count_before = $this->get_event_count();

		// What wp-admin/options.php does after the adminhash matched.
		$_GET['adminhash'] = 'abc123';
		update_option( 'admin_email', 'confirmed@example.com' );

		$this->assertSame( $count_before + 1, $this->get_event_count(), 'Exactly one event should be logged' );

		$context = $this->get_latest_context();
		$this->assertSame( 'admin_email_change_confirmed', $context['_message_key'] );
		$this->assertSame( 'confirmed@example.com', $context['new_admin_email'] );
		$this->assertSame( 'current@example.com', $context['prev_admin_email'] );
	}

	public function test_does_not_log_confirm_without_adminhash() {
		$count_before = $this->get_event_count();

		update_option( 'admin_email', 'plugin-code@example.com' );

		$this->assertSame( $count_before, $this->get_event_count() );
	}

	public function test_logs_cancelled_admin_email_change() {
		update_option( 'new_admin_email', 'pending@example.com' );

		$count_before = $this->get_event_count();

		// What wp-admin/options.php does for ?dismiss=new_admin_email.
		$_GET['dismiss'] = 'new_admin_email';
		delete_option( 'adminhash' );
		delete_option( 'new_admin_email' );

		$this->assertSame( $count_before + 1, $this->get_event_count(), 'Exactly one event should be logged' );

		$context = $this->get_latest_context();
		$this->assertSame( 'admin_email_change_cancelled', $context['_message_key'] );
		$this->assertSame( 'pending@example.com', $context['new_admin_email'] );
		$this->assertSame( 'current@example.com', $context['admin_email'] );
	}

	public function test_does_not_log_cancel_when_option_is_deleted_after_confirm() {
		update_option( 'new_admin_email', 'pending@example.com' );

		$count_before = $this->get_event_count();

		// The confirm flow also deletes new_admin_email, without dismiss.
		delete_option( 'adminhash' );
		delete_option( 'new_admin_email' );

		$this->assertSame( $count_before, $this->get_event_count() );
	}

	/**
	 * The network handlers are only hooked on multisite, and this suite
	 * runs single site, so call them the way core's hooks would. Site
	 * options fall back to regular options on single site.
	 */
	public function test_network_admin_email_handlers() {
		update_site_option( 'network_admin_hash', [ 'hash' => 'abc', 'newemail' => 'network-new@example.com' ] );
		$this->logger->on_new_network_admin_email_requested( 'new_admin_email', 'network-new@example.com' );

		$context = $this->get_latest_context();
		$this->assertSame( 'network_admin_email_change_requested', $context['_message_key'] );
		$this->assertSame( 'network-new@example.com', $context['new_admin_email'] );

		$_GET['network_admin_hash'] = 'abc';
		$this->logger->on_network_admin_email_updated( 'admin_email', 'network-new@example.com', 'network-old@example.com' );

		$context = $this->get_latest_context();
		$this->assertSame( 'network_admin_email_change_confirmed', $context['_message_key'] );
		$this->assertSame( 'network-old@example.com', $context['prev_admin_email'] );

		update_site_option( 'new_admin_email', 'network-pending@example.com' );
		$_GET['dismiss'] = 'new_network_admin_email';
		$this->logger->on_pre_delete_network_new_admin_email();

		$context = $this->get_latest_context();
		$this->assertSame( 'network_admin_email_change_cancelled', $context['_message_key'] );
		$this->assertSame( 'network-pending@example.com', $context['new_admin_email'] );
	}

	public function test_messages_are_registered() {
		$messages = $this->logger->get_info()['messages'];

		foreach ( [ 'requested', 'confirmed', 'cancelled' ] as $step ) {
			$this->assertArrayHasKey( "admin_email_change_{$step}", $messages );
			$this->assertArrayHasKey( "network_admin_email_change_{$step}", $messages );
		}
	}

	/**
	 * Number of events logged by the options logger.
	 */
	private function get_event_count(): int {
		global $wpdb;

		$db_table = $this->sh->get_events_table_name();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$db_table} WHERE logger = %s",
				'SimpleOptionsLogger'
			)
		);
	}

	/**
	 * Context of the latest options logger event, as key => value.
	 */
	private function get_latest_context(): array {
		global $wpdb;

		$events_table   = $this->sh->get_events_table_name();
		$contexts_table = $this->sh->get_contexts_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$events_table} WHERE logger = %s ORDER BY id DESC LIMIT 1", 'SimpleOptionsLogger' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `key`, value FROM {$contexts_table} WHERE history_id = %d", $id ), ARRAY_A );

		return array_column( $rows, 'value', 'key' );
	}
}
