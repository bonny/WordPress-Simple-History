<?php

use Simple_History\Simple_History;

/**
 * Test that the core files messages use the singular or plural file count.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit CoreFilesLoggerMessageTest
 */
class CoreFilesLoggerMessageTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * Render a row from the core files logger.
	 *
	 * @param array $context Row context.
	 * @return string
	 */
	private function render( $context ) {
		$logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'CoreFilesLogger' );

		$row = (object) [
			'message' => 'Stored message',
			'context' => $context,
		];

		return html_entity_decode( $logger->get_log_row_plain_text_output( $row ), ENT_QUOTES );
	}

	public function test_modified_message_uses_singular_and_plural_file_count() {
		$this->assertSame(
			'Detected modifications to 1 WordPress core file',
			$this->render(
				[
					'_message_key' => 'core_files_modified',
					'file_count'   => '1',
				]
			)
		);

		$this->assertSame(
			'Detected modifications to 3 WordPress core files',
			$this->render(
				[
					'_message_key' => 'core_files_modified',
					'file_count'   => '3',
				]
			)
		);
	}

	public function test_restored_message_uses_singular_and_plural_file_count() {
		$this->assertSame(
			'Verified integrity restored for 1 WordPress core file',
			$this->render(
				[
					'_message_key' => 'core_files_restored',
					'file_count'   => '1',
				]
			)
		);

		$this->assertSame(
			'Verified integrity restored for 2 WordPress core files',
			$this->render(
				[
					'_message_key' => 'core_files_restored',
					'file_count'   => '2',
				]
			)
		);
	}

	public function test_check_failed_message_is_unchanged() {
		$this->assertSame(
			'Could not check WordPress core files integrity: Timed out',
			$this->render(
				[
					'_message_key'  => 'core_files_check_failed',
					'error_message' => 'Timed out',
				]
			)
		);
	}
}
