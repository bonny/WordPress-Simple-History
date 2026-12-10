<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Loggers\Plugin_Logger;
use Simple_History\Event_Details\Event_Details_Group;
use function Simple_History\tests\get_latest_row;

/**
 * Auto-updates that WordPress rolls back after its fatal error check.
 *
 * WordPress logs the real reason (a PHP fatal error, or a failed loopback
 * request) under a second error code, and the update event is logged before
 * the check runs. The rollback event stores the reason and marks the update event.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit PluginLoggerRollbackTest
 */
class PluginLoggerRollbackTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * A plugin file that does not exist, so nothing is read from disk.
	 */
	private const PLUGIN_FILE = 'sh-probe-rollback/sh-probe-rollback.php';

	private const LOOPBACK_REASON = 'The loopback request to check for fatal errors failed: cURL error 7: Failed to connect';

	/** @var Plugin_Logger */
	private $logger;

	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$this->logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePluginLogger' );
		$this->assertInstanceOf( Plugin_Logger::class, $this->logger );

		delete_option( 'SimplePluginLogger_plugin_info_before_update' );
	}

	public function test_successful_rollback_stores_reason_and_marks_update_event() {
		$update_event_id = $this->log_update_event();

		$this->logger->on_automatic_updates_complete( $this->update_results( 'plugin_update_fatal_error_rollback_successful' ) );

		$row = get_latest_row( false );
		$this->assertSame( 'warning', $row['level'] );

		$context = $this->get_context( (int) $row['id'] );
		$this->assertSame( 'plugin_update_rolled_back', $context['_message_key'] );
		$this->assertSame( 'Rollback Probe', $context['plugin_name'] );
		$this->assertSame( '1.0.0', $context['plugin_prev_version'] );
		$this->assertSame( '2.0.0', $context['plugin_version'] );
		$this->assertSame( '1', $context['rollback_successful'] );
		$this->assertSame( self::LOOPBACK_REASON, $context['error_reason'] );
		$this->assertSame( (string) $update_event_id, $context['update_event_id'] );

		$error_messages = json_decode( $context['error_messages'], true );
		$this->assertArrayHasKey( 'plugin_update_fatal_error_rollback_successful', $error_messages );
		$this->assertArrayHasKey( 'plugin_update_fatal_error', $error_messages );

		$update_context = $this->get_context( $update_event_id );
		$this->assertSame( '1', $update_context['rolled_back'] );
		$this->assertSame( $row['id'], $update_context['rollback_event_id'] );

		$details = $this->logger->get_log_row_details_output( (object) [ 'context' => $context ] );
		$this->assertInstanceOf( Event_Details_Group::class, $details );
		$this->assertSame( 'error_reason', $details->items[0]->slug_new );

		$this->assertIsString( $this->logger->event_has_more_details( (object) [ 'context' => $context ] ) );
	}

	public function test_failed_rollback_uses_own_message_and_version_from_before_update() {
		$update_event_id = $this->log_update_event();

		$result = new WP_Error( 'plugin_update_fatal_error_rollback_failed', "The update for 'sh-probe-rollback' contained a fatal error." );
		$result->add( 'temp_backup_move_failed', 'Could not move the backup.', '/wp-content/upgrade-temp-backup/plugins/sh-probe-rollback' );
		$result->add( 'plugin_update_fatal_error', self::LOOPBACK_REASON );

		$this->logger->on_automatic_updates_complete( $this->update_results( $result ) );

		$row = get_latest_row( false );
		$this->assertSame( 'error', $row['level'] );

		$context = $this->get_context( (int) $row['id'] );
		$this->assertSame( 'plugin_update_rollback_failed', $context['_message_key'] );
		$this->assertSame( 'Rollback Probe', $context['plugin_name'] );
		$this->assertSame( '1.0.0', $context['plugin_prev_version'] );
		$this->assertSame( '0', $context['rollback_successful'] );
		$this->assertStringContainsString( 'upgrade-temp-backup', $context['error_data'] );

		$update_context = $this->get_context( $update_event_id );
		$this->assertSame( 'failed', $update_context['rolled_back'] );
	}

	public function test_old_rollback_events_without_reason_have_no_error_link() {
		$context = [
			'_message_key'  => 'plugin_update_rolled_back',
			'error_message' => "The update for 'x' contained a fatal error. The previously installed version has been restored.",
		];

		$this->assertFalse( $this->logger->event_has_more_details( (object) [ 'context' => $context ] ) );
		$this->assertSame( '', $this->logger->get_log_row_details_output( (object) [ 'context' => $context ] ) );
	}

	/**
	 * Log a successful update event the way the update logging does, and remember it.
	 *
	 * @return int Event id.
	 */
	private function log_update_event() {
		$context = [
			'plugin_slug'         => 'sh-probe-rollback',
			'plugin_name'         => 'Rollback Probe',
			'plugin_version'      => '2.0.0',
			'plugin_prev_version' => '1.0.0',
		];

		$this->logger->info_message( 'plugin_updated', $context );

		$remember = new ReflectionMethod( Plugin_Logger::class, 'remember_logged_update' );
		$remember->setAccessible( true );
		$remember->invoke( $this->logger, self::PLUGIN_FILE, $context );

		return (int) $this->logger->last_insert_id;
	}

	/**
	 * Build the $update_results that automatic_updates_complete passes.
	 *
	 * @param string|WP_Error $result Error code for a default WP_Error, or the WP_Error to use.
	 * @return array
	 */
	private function update_results( $result ) {
		if ( is_string( $result ) ) {
			$code   = $result;
			$result = new WP_Error( $code, "The update for 'sh-probe-rollback' contained a fatal error. The previously installed version has been restored." );
			$result->add( 'plugin_update_fatal_error', self::LOOPBACK_REASON );
		}

		return [
			'plugin' => [
				(object) [
					'item'   => (object) [
						'plugin'      => self::PLUGIN_FILE,
						'slug'        => 'sh-probe-rollback',
						'new_version' => '2.0.0',
					],
					'result' => $result,
				],
			],
		];
	}

	/**
	 * @param int $event_id Event id.
	 * @return array Context key => value.
	 */
	private function get_context( $event_id ) {
		global $wpdb;

		$table = Simple_History::get_instance()->get_contexts_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `key`, `value` FROM {$table} WHERE history_id = %d", $event_id ), ARRAY_A );

		return array_column( $rows, 'value', 'key' );
	}
}
