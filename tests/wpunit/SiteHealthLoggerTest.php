<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Loggers\Site_Health_Logger;
use function Simple_History\tests\get_latest_row;
use function Simple_History\tests\get_latest_context;

/**
 * Test the Site Health logger's stored test results and the previous label.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit SiteHealthLoggerTest
 */
class SiteHealthLoggerTest extends \Codeception\TestCase\WPTestCase {
	/** @var Site_Health_Logger */
	private $logger;

	/** @var string */
	private $option_key = 'simplehistory_SiteHealthLogger_test_results';

	public function setUp(): void {
		parent::setUp();

		$this->logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SiteHealthLogger' );

		delete_option( $this->option_key );
	}

	/**
	 * Build a Site Health test result like WP_Site_Health returns it.
	 *
	 * @param string $status Status.
	 * @param string $label  Label.
	 * @return array
	 */
	private function result( $status, $label ) {
		return array(
			'test'   => 'php_version',
			'status' => $status,
			'label'  => $label,
			'badge'  => array(
				'label' => 'Performance',
				'color' => 'blue',
			),
		);
	}

	/**
	 * Latest context as key => value.
	 *
	 * @return array
	 */
	private function latest_context() {
		return wp_list_pluck( get_latest_context(), 'value', 'key' );
	}

	/**
	 * Number of Site Health events in the log.
	 *
	 * @return int
	 */
	private function count_site_health_events() {
		global $wpdb;

		$table = Simple_History::get_instance()->get_events_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE logger = 'SiteHealthLogger'" );
	}

	public function test_stores_status_and_label_per_test() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.31)' ) );

		$stored = get_option( $this->option_key );

		$this->assertSame(
			array(
				'status' => 'recommended',
				'label'  => 'Your site is running an outdated version of PHP (8.1.31)',
			),
			$stored['php_version']
		);
	}

	public function test_logs_previous_label_when_status_changes() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.31)' ) );
		$this->logger->on_site_status_test_result( $this->result( 'good', 'Your site is running a recommended version of PHP (8.3.37)' ) );

		$row = get_latest_row();
		$this->assertSame( 'SiteHealthLogger', $row['logger'] );

		$context = $this->latest_context();
		$this->assertSame( 'site_health_issue_resolved', $context['_message_key'] );
		$this->assertSame( 'Your site is running a recommended version of PHP (8.3.37)', $context['site_health_label'] );
		$this->assertSame( 'Your site is running an outdated version of PHP (8.1.31)', $context['site_health_previous_label'] );
		$this->assertSame( 'recommended', $context['site_health_previous_status'] );
	}

	public function test_previous_label_shown_in_event_details() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.31)' ) );
		$this->logger->on_site_status_test_result( $this->result( 'good', 'Your site is running a recommended version of PHP (8.3.37)' ) );

		$row            = get_latest_row( false );
		$row['context'] = $this->latest_context();
		$html           = Simple_History::get_instance()->get_log_row_details_output( (object) $row )->to_html();

		$this->assertStringContainsString( 'Previously', $html );
		$this->assertStringContainsString( 'Your site is running an outdated version of PHP (8.1.31)', $html );
	}

	public function test_old_string_option_format_still_works() {
		// Format stored before the label was kept: test id => status string.
		update_option( $this->option_key, array( 'php_version' => 'recommended' ), false );

		$this->logger->on_site_status_test_result( $this->result( 'good', 'Your site is running a recommended version of PHP (8.3.37)' ) );

		$this->assertSame( 1, $this->count_site_health_events() );

		$context = $this->latest_context();
		$this->assertSame( 'site_health_issue_resolved', $context['_message_key'] );
		$this->assertSame( 'recommended', $context['site_health_previous_status'] );
		$this->assertArrayNotHasKey( 'site_health_previous_label', $context );

		// The entry is upgraded to the new format.
		$stored = get_option( $this->option_key );
		$this->assertSame( 'good', $stored['php_version']['status'] );
		$this->assertSame( 'Your site is running a recommended version of PHP (8.3.37)', $stored['php_version']['label'] );
	}

	public function test_old_string_format_with_unchanged_status_does_not_log() {
		update_option( $this->option_key, array( 'php_version' => 'good' ), false );

		$this->logger->on_site_status_test_result( $this->result( 'good', 'Your site is running a recommended version of PHP (8.3.37)' ) );

		$this->assertSame( 0, $this->count_site_health_events() );
	}

	public function test_no_event_and_no_previous_label_on_first_result() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.31)' ) );

		$this->assertSame( 0, $this->count_site_health_events() );
	}

	public function test_label_only_change_updates_stored_label_without_logging() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.31)' ) );
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Your site is running an outdated version of PHP (8.1.32)' ) );

		$this->assertSame( 0, $this->count_site_health_events() );

		$this->logger->on_site_status_test_result( $this->result( 'good', 'Your site is running a recommended version of PHP (8.3.37)' ) );

		$context = $this->latest_context();
		$this->assertSame( 'Your site is running an outdated version of PHP (8.1.32)', $context['site_health_previous_label'] );
	}

	public function test_previous_label_not_logged_when_same_as_new_label() {
		$this->logger->on_site_status_test_result( $this->result( 'recommended', 'Background updates' ) );
		$this->logger->on_site_status_test_result( $this->result( 'critical', 'Background updates' ) );

		$context = $this->latest_context();
		$this->assertSame( 'site_health_issue_changed', $context['_message_key'] );
		$this->assertArrayNotHasKey( 'site_health_previous_label', $context );
	}
}
