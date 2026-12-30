<?php

use Simple_History\Log_Initiators;

/**
 * Tests for the words shown for who or what caused an event.
 */
class LogInitiatorsLabelTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * Build a log row without a user.
	 *
	 * @param string $initiator Initiator.
	 * @return object Row.
	 */
	private function get_row( $initiator ) {
		return (object) [
			'initiator' => $initiator,
			'context'   => [],
		];
	}

	public function test_labels_in_the_log() {
		$this->assertSame( 'Logged-in user', Log_Initiators::get_initiator_label( Log_Initiators::WP_USER ) );
		$this->assertSame( 'Anonymous visitor', Log_Initiators::get_initiator_label( Log_Initiators::WEB_USER ) );
		$this->assertSame( 'Logged-in user', Log_Initiators::get_initiator_text_from_row( $this->get_row( Log_Initiators::WP_USER ) ) );
		$this->assertSame( 'Anonymous visitor', Log_Initiators::get_initiator_text_from_row( $this->get_row( Log_Initiators::WEB_USER ) ) );
	}

	public function test_wp_cli_keeps_the_words_scripts_may_read() {
		$this->assertSame( 'WordPress user', Log_Initiators::get_initiator_text_for_wp_cli( $this->get_row( Log_Initiators::WP_USER ) ) );
		$this->assertSame( 'Anonymous web user', Log_Initiators::get_initiator_text_for_wp_cli( $this->get_row( Log_Initiators::WEB_USER ) ) );
		$this->assertSame( 'WordPress', Log_Initiators::get_initiator_text_for_wp_cli( $this->get_row( Log_Initiators::WORDPRESS ) ) );
	}

	public function test_wp_cli_keeps_the_words_in_the_header() {
		$row  = $this->get_row( Log_Initiators::WEB_USER );
		$html = '<strong>Anonymous visitor</strong> ';

		$this->assertSame( '<strong>Anonymous web user</strong> ', Log_Initiators::filter_header_for_wp_cli( $html, $row ) );

		// The name of a user is not ours to change.
		$row->initiator = Log_Initiators::WP_USER;
		$this->assertSame( $html, Log_Initiators::filter_header_for_wp_cli( $html, $row ) );
	}

	public function test_wp_cli_shows_the_user() {
		$user_id = self::factory()->user->create( [ 'user_login' => 'anna_cli', 'user_email' => 'anna_cli@example.com' ] );
		$row     = $this->get_row( Log_Initiators::WP_USER );

		$row->context['_user_id'] = $user_id;

		$this->assertSame( 'anna_cli (anna_cli@example.com)', Log_Initiators::get_initiator_text_for_wp_cli( $row ) );
	}

	public function test_wp_cli_returns_false_without_initiator() {
		$this->assertFalse( Log_Initiators::get_initiator_text_for_wp_cli( (object) [ 'context' => [] ] ) );
	}
}
