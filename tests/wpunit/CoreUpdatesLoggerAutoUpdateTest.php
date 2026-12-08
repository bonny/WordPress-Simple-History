<?php

use Simple_History\Simple_History;
use Simple_History\Loggers\Core_Updates_Logger;

/**
 * A core update is "auto" only when WP_Automatic_Updater started it
 * (issue 396: updates from WP-CLI were logged as auto-updates).
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit CoreUpdatesLoggerAutoUpdateTest
 */
class CoreUpdatesLoggerAutoUpdateTest extends \Codeception\TestCase\WPTestCase {
	/** @var Core_Updates_Logger */
	private $logger;

	/** @var string[] Message keys written by the logger. */
	private $message_keys = [];

	public function setUp(): void {
		parent::setUp();

		$this->logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimpleCoreUpdatesLogger' );
		$this->assertInstanceOf( Core_Updates_Logger::class, $this->logger );

		$this->message_keys = [];
		add_filter( 'simple_history/log_insert_data_and_context', [ $this, 'capture' ], 10, 2 );
	}

	public function tearDown(): void {
		remove_filter( 'simple_history/log_insert_data_and_context', [ $this, 'capture' ], 10 );
		parent::tearDown();
	}

	public function capture( $data_and_context, $instance ) {
		if ( $instance instanceof Core_Updates_Logger ) {
			$this->message_keys[] = $data_and_context[1]['_message_key'];
		}

		return $data_and_context;
	}

	public function test_update_outside_update_core_page_is_manual() {
		$GLOBALS['pagenow'] = 'index.php';

		$this->logger->on_core_updated( '9.9.9' );

		$this->assertSame( [ 'core_updated' ], $this->message_keys );
	}

	public function test_update_started_by_automatic_updater_is_auto() {
		do_action( 'pre_auto_update', 'core', (object) [], ABSPATH );
		$this->logger->on_core_updated( '9.9.9' );

		// The flag is used once: a later manual update is not auto.
		$this->logger->on_core_updated( '9.9.10' );

		$this->assertSame( [ 'core_auto_updated', 'core_updated' ], $this->message_keys );
	}

	public function test_failed_auto_update_does_not_mark_later_update_as_auto() {
		do_action( 'pre_auto_update', 'core', (object) [], ABSPATH );
		// The core update failed, so _core_updated_successfully never fired.
		do_action( 'automatic_updates_complete', [] );

		$this->logger->on_core_updated( '9.9.9' );

		$this->assertSame( [ 'core_updated' ], $this->message_keys );
	}

	public function test_plugin_auto_update_does_not_mark_core_update_as_auto() {
		do_action( 'pre_auto_update', 'plugin', (object) [], WP_PLUGIN_DIR );
		$this->logger->on_core_updated( '9.9.9' );

		$this->assertSame( [ 'core_updated' ], $this->message_keys );
	}
}
