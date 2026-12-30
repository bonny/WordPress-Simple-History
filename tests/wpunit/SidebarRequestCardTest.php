<?php

use Simple_History\Dropins\Sidebar_Dropin;
use Simple_History\Services\Mail_Failure_Tracker;

/**
 * The event log sidebar shows one card that asks for something at a time.
 */
class SidebarRequestCardTest extends \Codeception\TestCase\WPTestCase {
	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		delete_option( 'simple_history_email_report_enabled' );
		delete_option( Mail_Failure_Tracker::OPTION_NAME );
		add_filter( 'simple_history/experimental_features_enabled', '__return_true' );

		// Other tests register add-ons without a license key, which would ask first.
		add_filter( 'simple_history/license_reminder/should_show', '__return_false' );
	}

	public function tearDown(): void {
		remove_filter( 'simple_history/experimental_features_enabled', '__return_true' );
		remove_filter( 'simple_history/license_reminder/should_show', '__return_false' );
		delete_option( Mail_Failure_Tracker::OPTION_NAME );

		parent::tearDown();
	}

	/**
	 * Output the sidebar cards the way the event log page does.
	 */
	private function get_sidebar_html(): string {
		ob_start();
		do_action( 'simple_history/dropin/sidebar/sidebar_html' );

		return (string) ob_get_clean();
	}

	private function add_mail_failure(): void {
		update_option(
			Mail_Failure_Tracker::OPTION_NAME,
			[
				'daily'      => [ gmdate( 'Y-m-d' ) => 2 ],
				'last_at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'last_error' => 'Could not connect.',
			]
		);
	}

	public function test_only_the_first_card_gets_the_place() {
		Sidebar_Dropin::reset_request_card();

		$this->assertTrue( Sidebar_Dropin::claim_request_card() );
		$this->assertFalse( Sidebar_Dropin::claim_request_card() );
	}

	public function test_weekly_email_card_shows_when_nothing_else_asks() {
		// Twice: the first sidebar must not take the place in the second one.
		$this->assertStringContainsString( 'sh-EmailPromoCard', $this->get_sidebar_html() );
		$this->assertStringContainsString( 'sh-EmailPromoCard', $this->get_sidebar_html() );
	}

	public function test_weekly_email_card_waits_for_failed_emails() {
		$this->add_mail_failure();

		$html = $this->get_sidebar_html();

		$this->assertStringContainsString( 'sh-MailFailuresPostbox', $html );
		$this->assertStringNotContainsString( 'sh-EmailPromoCard', $html );
		$this->assertStringContainsString( 'sh-SidebarStats', $html, 'Cards that ask for nothing still show.' );
		$this->assertStringContainsString( 'sh-SidebarTip', $html, 'Cards that ask for nothing still show.' );
	}

	public function test_no_primary_buttons_in_the_sidebar() {
		$this->add_mail_failure();

		$this->assertStringNotContainsString( 'button-primary', $this->get_sidebar_html() );
	}
}
