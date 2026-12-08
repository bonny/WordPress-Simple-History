<?php

use Simple_History\Simple_History;
use Simple_History\Loggers\Plugin_Logger;

/**
 * Failed plugin updates get the "Show error message" link (issue 400).
 *
 * Update failures stored their errors as error_messages (single update) or
 * plugin_errors (bulk update), which the link did not look for.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit PluginLoggerErrorDetailsTest
 */
class PluginLoggerErrorDetailsTest extends \Codeception\TestCase\WPTestCase {
	/** @var Plugin_Logger */
	private $logger;

	public function setUp(): void {
		parent::setUp();

		$this->logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePluginLogger' );
		$this->assertInstanceOf( Plugin_Logger::class, $this->logger );
	}

	private function row( array $context ) {
		return (object) [ 'context' => $context ];
	}

	/**
	 * @dataProvider provides_failure_contexts
	 */
	public function test_failure_events_with_errors_have_more_details( array $context ) {
		$this->assertIsString( $this->logger->event_has_more_details( $this->row( $context ) ) );
	}

	public function provides_failure_contexts(): array {
		return [
			'single update, before 5.37.1' => [ [ '_message_key' => 'plugin_update_failed', 'error_messages' => '{"x":["Download failed."]}' ] ],
			'bulk update, before 5.37.1'   => [ [ '_message_key' => 'plugin_bulk_updated_failed', 'plugin_errors' => '{"x":["Download failed."]}' ] ],
			'update with first error'      => [ [ '_message_key' => 'plugin_update_failed', 'error_code' => 'download_failed', 'error_message' => 'Download failed.' ] ],
		];
	}

	public function test_failure_without_error_payload_has_no_more_details() {
		$this->assertFalse( $this->logger->event_has_more_details( $this->row( [ '_message_key' => 'plugin_update_failed' ] ) ) );
	}

	public function test_failure_with_empty_error_list_has_no_more_details() {
		$this->assertFalse( $this->logger->event_has_more_details( $this->row( [ '_message_key' => 'plugin_update_failed', 'error_messages' => '[]' ] ) ) );
		$this->assertFalse( $this->logger->event_has_more_details( $this->row( [ '_message_key' => 'plugin_bulk_updated_failed', 'plugin_errors' => '{}' ] ) ) );
	}

	public function test_successful_update_has_no_more_details() {
		$this->assertFalse( $this->logger->event_has_more_details( $this->row( [ '_message_key' => 'plugin_updated', 'error_messages' => 'x' ] ) ) );
	}
}
