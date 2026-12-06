<?php

use Simple_History\Simple_History;
use Simple_History\Loggers\Options_Logger;
use Simple_History\Event_Details\Event_Details_Container;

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
		$this->assertSame( 'new@example.com', $context['admin_email_new'] );
		$this->assertSame( 'current@example.com', $context['admin_email'] );
		$this->assertSame( 'info', $this->get_latest_level() );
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
		$this->assertSame( 'second@example.com', $context['admin_email_new'] );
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
		$this->assertSame( 'confirmed@example.com', $context['admin_email_new'] );
		$this->assertSame( 'current@example.com', $context['admin_email_prev'] );
		$this->assertSame( 'notice', $this->get_latest_level() );

		// Details show the address change, read from the _new/_prev keys.
		$row = (object) [
			'message' => $this->logger->get_info()['messages']['admin_email_change_confirmed'],
			'context' => $context,
		];

		$details_html = ( new Event_Details_Container( $this->logger->get_log_row_details_output( $row ), $context ) )->to_html();

		$this->assertStringContainsString( 'confirmed@example.com', $details_html );
		$this->assertStringContainsString( 'current@example.com', $details_html );

		$this->assertSame(
			'Confirmed change of administration email address to "confirmed@example.com"',
			wp_strip_all_tags( $this->logger->get_log_row_plain_text_output( $row ) )
		);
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
		$this->assertSame( 'pending@example.com', $context['admin_email_new'] );
		$this->assertSame( 'current@example.com', $context['admin_email'] );
		$this->assertSame( 'info', $this->get_latest_level() );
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
		$this->assertSame( 'network-new@example.com', $context['admin_email_new'] );

		$_GET['network_admin_hash'] = 'abc';
		$this->logger->on_network_admin_email_updated( 'admin_email', 'network-new@example.com', 'network-old@example.com' );

		$context = $this->get_latest_context();
		$this->assertSame( 'network_admin_email_change_confirmed', $context['_message_key'] );
		$this->assertSame( 'network-old@example.com', $context['admin_email_prev'] );
		$this->assertSame( 'notice', $this->get_latest_level() );

		update_site_option( 'new_admin_email', 'network-pending@example.com' );
		$_GET['dismiss'] = 'new_network_admin_email';
		$this->logger->on_pre_delete_network_new_admin_email();

		$context = $this->get_latest_context();
		$this->assertSame( 'network_admin_email_change_cancelled', $context['_message_key'] );
		$this->assertSame( 'network-pending@example.com', $context['admin_email_new'] );
		$this->assertSame( 'info', $this->get_latest_level() );
	}

	public function test_does_not_log_network_cancel_when_nothing_is_pending() {
		delete_site_option( 'new_admin_email' );

		$count_before = $this->get_event_count();

		// A reloaded dismiss link after the pending change is already gone.
		$_GET['dismiss'] = 'new_network_admin_email';
		$this->logger->on_pre_delete_network_new_admin_email();

		$this->assertSame( $count_before, $this->get_event_count() );
	}

	public function test_network_events_link_to_network_settings() {
		$row = (object) [ 'context' => [ '_message_key' => 'network_admin_email_change_confirmed' ] ];

		// A single site administrator cannot manage network options.
		$this->assertSame( [], $this->logger->get_action_links( $row ) );

		wp_get_current_user()->add_cap( 'manage_network_options' );

		$this->assertSame(
			[
				[
					'url'    => network_admin_url( 'settings.php' ),
					'label'  => 'Network settings',
					'action' => 'edit',
				],
			],
			$this->logger->get_action_links( $row )
		);
	}

	public function test_site_events_link_to_general_settings() {
		$row = (object) [
			'context' => [
				'_message_key' => 'admin_email_change_confirmed',
				'option_page'  => 'general',
			],
		];

		$links = $this->logger->get_action_links( $row );

		$this->assertCount( 1, $links );
		$this->assertSame( admin_url( 'options-general.php' ), $links[0]['url'] );
	}

	/**
	 * The admin email messages render from the logger's registered, and so
	 * translated, template, not from the English text stored with the event.
	 */
	public function test_admin_email_message_uses_registered_template() {
		$row = (object) array(
			'message' => 'Stored English text for {admin_email_new}',
			'context' => array(
				'_message_key'    => 'admin_email_change_requested',
				'admin_email_new' => 'new@example.com',
			),
		);

		$output = wp_strip_all_tags( $this->logger->get_log_row_plain_text_output( $row ) );

		$this->assertStringStartsWith( 'Requested change of administration email address to', $output );
		$this->assertStringContainsString( 'new@example.com', $output );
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
	 * Level of the latest options logger event.
	 */
	private function get_latest_level(): string {
		global $wpdb;

		$events_table = $this->sh->get_events_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT level FROM {$events_table} WHERE logger = %s ORDER BY id DESC LIMIT 1", 'SimpleOptionsLogger' ) );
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
