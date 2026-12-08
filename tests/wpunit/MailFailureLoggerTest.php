<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Loggers\Mail_Failure_Logger;
use Simple_History\Dropins\Sidebar_Mail_Failures_Dropin;
use Simple_History\Services\Mail_Failure_Tracker;

/**
 * Tests the experimental Mail_Failure_Logger, which logs emails WordPress failed to send.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit MailFailureLoggerTest
 */
class MailFailureLoggerTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * @var Simple_History
	 */
	private $sh;

	/**
	 * @var Mail_Failure_Logger
	 */
	private $logger;

	/**
	 * @var Mail_Failure_Tracker
	 */
	private $tracker;

	public function setUp(): void {
		parent::setUp();

		// Enable experimental features so the logger is registered.
		update_option( 'simple_history_experimental_features_enabled', '1' );

		$this->sh     = Simple_History::get_instance();
		$this->logger = $this->sh->get_instantiated_logger_by_slug( 'MailFailureLogger' );

		// If the logger wasn't loaded at boot (experimental flag wasn't set yet),
		// instantiate and load it manually for this test run.
		if ( ! $this->logger instanceof Mail_Failure_Logger ) {
			$this->logger = new Mail_Failure_Logger( $this->sh );
			$this->logger->loaded();
		}

		// The logger keeps its window in memory, and may be the same instance as in the last test.
		$this->set_logger_property( 'window', null );
		$this->set_logger_property( 'window_changed', false );
		$this->set_logger_property( 'volume', null );
		$this->set_logger_property( 'volume_changed', false );

		// The tracker service was not loaded at boot, since experimental features were off then.
		$this->tracker = new Mail_Failure_Tracker( $this->sh );
		$this->tracker->loaded();

		delete_option( Mail_Failure_Logger::OPTION_WINDOW );
		delete_option( Mail_Failure_Logger::OPTION_VOLUME );
		delete_option( Mail_Failure_Tracker::OPTION_NAME );
		wp_clear_scheduled_hook( Mail_Failure_Logger::CRON_HOOK );

		// Start each test without events from earlier tests.
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->sh->get_events_table_name()} WHERE logger = %s", 'MailFailureLogger' ) );
	}

	public function tearDown(): void {
		remove_action( 'wp_mail_failed', [ $this->tracker, 'on_wp_mail_failed' ] );
		remove_all_filters( 'simple_history/mail_failures/log_events' );
		remove_all_filters( 'simple_history/mail_volume/threshold' );
		delete_option( Mail_Failure_Logger::OPTION_WINDOW );
		delete_option( Mail_Failure_Logger::OPTION_VOLUME );
		delete_option( Mail_Failure_Tracker::OPTION_NAME );
		wp_clear_scheduled_hook( Mail_Failure_Logger::CRON_HOOK );

		parent::tearDown();
	}

	/**
	 * Set a private property on the logger.
	 *
	 * @param string $name  Property name.
	 * @param mixed  $value Value.
	 */
	private function set_logger_property( $name, $value ) {
		$property = new ReflectionProperty( Mail_Failure_Logger::class, $name );
		$property->setAccessible( true );
		$property->setValue( $this->logger, $value );
	}

	/**
	 * Do what happens on shutdown: write the logger window and the tracker counts.
	 */
	private function end_request() {
		$this->logger->save_window();
		$this->tracker->save();
	}

	/**
	 * Build the WP_Error that wp_mail() passes to wp_mail_failed.
	 *
	 * @param string $message Error message.
	 * @return WP_Error
	 */
	private function make_error( $message = 'Could not instantiate mail function.' ) {
		return new WP_Error(
			'wp_mail_failed',
			$message,
			[
				'to'          => [ 'alice@example.com', 'bob@example.org' ],
				'subject'     => 'Password reset for secret-project',
				'message'     => 'Your reset link is https://example.com/reset?key=abc',
				'headers'     => [],
				'attachments' => [],
			]
		);
	}

	/**
	 * Count events from this logger with a given message key.
	 *
	 * @param string $message_key Message key.
	 * @return int
	 */
	private function count_events( $message_key ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$this->sh->get_events_table_name()} e
				INNER JOIN {$this->sh->get_contexts_table_name()} c ON c.history_id = e.id
				WHERE e.logger = %s AND c.`key` = '_message_key' AND c.value = %s",
				'MailFailureLogger',
				$message_key
			)
		);
	}

	/**
	 * Get the context of the latest event from this logger.
	 *
	 * @return array<string,string>
	 */
	private function get_latest_logger_context() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$event_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->sh->get_events_table_name()} WHERE logger = %s ORDER BY id DESC LIMIT 1", 'MailFailureLogger' ) );

		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT `key`, value FROM {$this->sh->get_contexts_table_name()} WHERE history_id = %d", $event_id ),
			ARRAY_A
		);

		return wp_list_pluck( $rows, 'value', 'key' );
	}

	public function test_logs_failure_with_masked_error_and_recipient_count() {
		do_action( 'wp_mail_failed', $this->make_error( 'SMTP Error: The following recipients failed: alice@example.com' ) );

		$this->assertSame( 1, $this->count_events( 'mail_send_failed' ) );

		$context = $this->get_latest_logger_context();

		$this->assertSame( 'SMTP Error: The following recipients failed: ***@example.com', $context['mail_error'] );
		$this->assertSame( '2', $context['mail_recipient_count'] );

		// Addresses, subject and message body are never stored.
		$all_values = implode( ' ', $context );
		$this->assertStringNotContainsString( 'alice@', $all_values );
		$this->assertStringNotContainsString( 'bob@', $all_values );
		$this->assertStringNotContainsString( 'secret-project', $all_values );
		$this->assertStringNotContainsString( 'reset?key', $all_values );
	}

	public function test_logs_at_error_level() {
		do_action( 'wp_mail_failed', $this->make_error() );

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$level = $wpdb->get_var( $wpdb->prepare( "SELECT level FROM {$this->sh->get_events_table_name()} WHERE logger = %s ORDER BY id DESC LIMIT 1", 'MailFailureLogger' ) );

		$this->assertSame( 'error', $level );
	}

	public function test_throttles_failures_within_a_window() {
		$total = Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW + 3;

		for ( $i = 0; $i < $total; $i++ ) {
			do_action( 'wp_mail_failed', $this->make_error() );
		}

		$this->assertSame( Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW, $this->count_events( 'mail_send_failed' ) );

		// The window is written once, at the end of the request.
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_WINDOW ) );
		$this->end_request();

		$window = get_option( Mail_Failure_Logger::OPTION_WINDOW );
		$this->assertSame( 3, $window['skipped'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $window['start'], 'Start is an ISO 8601 UTC datetime.' );

		// The summary is scheduled for when the window ends.
		$this->assertSame(
			strtotime( $window['start'] ) + Mail_Failure_Logger::WINDOW_SECONDS,
			wp_next_scheduled( Mail_Failure_Logger::CRON_HOOK )
		);
	}

	public function test_summary_written_when_window_ends() {
		for ( $i = 0; $i < Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW + 4; $i++ ) {
			do_action( 'wp_mail_failed', $this->make_error() );
		}

		do_action( Mail_Failure_Logger::CRON_HOOK );

		$this->assertSame( 1, $this->count_events( 'mail_send_failures_skipped' ) );
		$this->assertSame( '4', $this->get_latest_logger_context()['mail_skipped_count'] );

		// State and schedule are cleared, also at the end of the request.
		$this->end_request();
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_WINDOW ) );
		$this->assertFalse( wp_next_scheduled( Mail_Failure_Logger::CRON_HOOK ) );
	}

	public function test_no_summary_when_nothing_was_skipped() {
		do_action( 'wp_mail_failed', $this->make_error() );
		do_action( Mail_Failure_Logger::CRON_HOOK );

		$this->assertSame( 0, $this->count_events( 'mail_send_failures_skipped' ) );
	}

	/**
	 * The summary says "1 more email" for one skipped failure and "N more emails" for more.
	 */
	public function test_summary_message_uses_singular_and_plural_email_count() {
		$expected = [
			1 => 'Failed to send 1 more email that was not logged individually',
			4 => 'Failed to send 4 more emails that were not logged one by one',
		];

		foreach ( $expected as $skipped => $message ) {
			for ( $i = 0; $i < Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW + $skipped; $i++ ) {
				do_action( 'wp_mail_failed', $this->make_error() );
			}

			do_action( Mail_Failure_Logger::CRON_HOOK );

			$row = (object) [
				'message' => 'Stored message',
				'context' => $this->get_latest_logger_context(),
			];

			$this->assertSame( 'mail_send_failures_skipped', $row->context['_message_key'] );
			$this->assertSame(
				$message,
				html_entity_decode( $this->logger->get_log_row_plain_text_output( $row ), ENT_QUOTES )
			);
		}
	}

	/**
	 * A single failed email keeps its message.
	 */
	public function test_failed_email_message_is_unchanged() {
		do_action( 'wp_mail_failed', $this->make_error() );

		$row = (object) [
			'message' => 'Stored message',
			'context' => $this->get_latest_logger_context(),
		];

		$this->assertSame( 'Failed to send an email', $this->logger->get_log_row_plain_text_output( $row ) );
	}

	public function test_failure_after_window_ended_writes_summary_then_logs() {
		update_option(
			Mail_Failure_Logger::OPTION_WINDOW,
			[
				'start'   => gmdate( 'Y-m-d\TH:i:s\Z', time() - Mail_Failure_Logger::WINDOW_SECONDS - 10 ),
				'logged'  => Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW,
				'skipped' => 7,
			],
			false
		);

		do_action( 'wp_mail_failed', $this->make_error() );

		$this->assertSame( 1, $this->count_events( 'mail_send_failures_skipped' ) );
		$this->assertSame( 1, $this->count_events( 'mail_send_failed' ) );

		$this->end_request();

		$window = get_option( Mail_Failure_Logger::OPTION_WINDOW );
		$this->assertSame( 1, $window['logged'] );
		$this->assertSame( 0, $window['skipped'] );
	}

	public function test_skips_when_debug_and_monitor_logs_mail() {
		$logger = new class( $this->sh ) extends Mail_Failure_Logger {
			protected function is_debug_and_monitor_mail_logger_active() {
				return true;
			}
		};

		$logger->on_wp_mail_failed( $this->make_error() );

		$this->assertSame( 0, $this->count_events( 'mail_send_failed' ) );
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_WINDOW ) );
	}

	public function test_mask_error_message_does_not_leak_address_cut_at_input_limit() {
		// Nine long addresses fill most of the 2000 character input limit and
		// shrink to a few characters each when masked. The tenth address is cut
		// by the input limit, so without care its local part would end up
		// unmasked in the first 500 characters.
		$long_address = str_repeat( 'a', 200 ) . '@example.com';
		$message      = 'The following recipients failed: ' . implode( ', ', array_fill( 0, 9, $long_address ) ) . ', firstnamefirstname.lastnamelastname@example.com';

		$this->assertGreaterThan( 2000, strlen( $message ), 'Test input must exceed the input limit.' );

		$masked = Mail_Failure_Tracker::mask_error_message( $message );

		$this->assertStringNotContainsString( 'firstname', $masked );
		$this->assertStringNotContainsString( 'aaaa', $masked );
	}

	public function test_mask_error_message_caps_length() {
		$masked = Mail_Failure_Tracker::mask_error_message( 'Error ' . str_repeat( 'x', 1000 ) );

		$this->assertStringStartsWith( 'Error x', $masked );
		$this->assertSame( Mail_Failure_Tracker::MAX_ERROR_LENGTH + 1, preg_match_all( '/./us', $masked ) );
		$this->assertStringEndsWith( '…', $masked );

		// Multibyte text is cut on a character boundary, never inside one.
		$cut = Mail_Failure_Tracker::mask_error_message( str_repeat( 'ö', 600 ) );
		$this->assertSame( 1, preg_match( '//u', $cut ) );
		$this->assertSame( str_repeat( 'ö', Mail_Failure_Tracker::MAX_ERROR_LENGTH ) . '…', $cut );

		// Short messages are left alone.
		$this->assertSame( 'Short', Mail_Failure_Tracker::mask_error_message( 'Short' ) );
	}

	public function test_mask_error_message_masks_every_address() {
		$this->assertSame(
			'Failed: ***@example.com, <***@mail.example.org>',
			Mail_Failure_Tracker::mask_error_message( 'Failed: first.last+tag@example.com, <x@mail.example.org>' )
		);
	}

	public function test_tracker_counts_every_failure_including_throttled_ones() {
		$total = Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW + 3;

		for ( $i = 0; $i < $total; $i++ ) {
			do_action( 'wp_mail_failed', $this->make_error( 'Error number ' . $i . ' for alice@example.com' ) );
		}

		$this->end_request();

		$stats = Mail_Failure_Tracker::get_stats();

		$this->assertSame( $total, $stats['count'] );
		$this->assertSame( 'Error number 7 for ***@example.com', $stats['last_error'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $stats['last_at'] );

		// Only day counts, the last time and the masked error are stored.
		$stored = get_option( Mail_Failure_Tracker::OPTION_NAME );
		$this->assertSame( [ 'daily', 'last_at', 'last_error' ], array_keys( $stored ) );
		$this->assertStringNotContainsString( 'alice@', wp_json_encode( $stored ) );
	}

	public function test_tracker_counts_when_logging_events_is_off() {
		add_filter( 'simple_history/mail_failures/log_events', '__return_false' );

		do_action( 'wp_mail_failed', $this->make_error() );
		do_action( 'wp_mail_failed', $this->make_error() );
		$this->end_request();

		$this->assertSame( 0, $this->count_events( 'mail_send_failed' ) );
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_WINDOW ) );
		$this->assertSame( 2, Mail_Failure_Tracker::get_stats()['count'] );
	}

	public function test_tracker_writes_the_option_once_per_request() {
		$writes = 0;
		$count_writes = function ( $value ) use ( &$writes ) {
			++$writes;
			return $value;
		};
		add_filter( 'pre_update_option_' . Mail_Failure_Tracker::OPTION_NAME, $count_writes );

		for ( $i = 0; $i < 200; $i++ ) {
			$this->tracker->on_wp_mail_failed( $this->make_error() );
		}

		$this->assertSame( 0, $writes, 'Nothing is written before the end of the request.' );

		$this->tracker->save();
		$this->tracker->save();

		remove_filter( 'pre_update_option_' . Mail_Failure_Tracker::OPTION_NAME, $count_writes );

		$this->assertSame( 1, $writes );
		$this->assertSame( 200, Mail_Failure_Tracker::get_stats()['count'] );
	}

	public function test_tracker_adds_to_counts_from_earlier_requests_and_drops_old_days() {
		$today = gmdate( 'Y-m-d' );

		update_option(
			Mail_Failure_Tracker::OPTION_NAME,
			[
				'daily'      => [
					gmdate( 'Y-m-d', time() - 40 * DAY_IN_SECONDS ) => 9,
					gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS )  => 2,
					$today                                          => 1,
				],
				'last_at'    => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 ),
				'last_error' => 'Older error',
			],
			false
		);

		$this->assertSame( 3, Mail_Failure_Tracker::get_stats()['count'], 'Days older than 30 are not counted.' );

		do_action( 'wp_mail_failed', $this->make_error( 'Newer error' ) );
		$this->end_request();

		$stored = get_option( Mail_Failure_Tracker::OPTION_NAME );

		$this->assertSame( 2, $stored['daily'][ $today ] );
		$this->assertCount( 2, $stored['daily'], 'The old day is removed when the option is written.' );
		$this->assertSame( 'Newer error', $stored['last_error'] );
	}

	public function test_stats_are_empty_without_failures() {
		$stats = Mail_Failure_Tracker::get_stats();

		$this->assertSame( 0, $stats['count'] );
		$this->assertSame( '', $stats['last_at'] );
		$this->assertSame( '', $stats['last_error'] );
	}

	public function test_notice_shown_to_admins_with_failures_only() {
		$admin = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$editor = $this->factory->user->create( [ 'role' => 'editor' ] );

		wp_set_current_user( $admin );
		$this->assertSame( '', Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' ), 'No notice without failures.' );

		do_action( 'wp_mail_failed', $this->make_error( 'Could not <b>connect</b>' ) );
		$this->end_request();

		$html = Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' );
		$this->assertStringContainsString( '1 email failed to send', $html );
		$this->assertStringContainsString( 'Could not &lt;b&gt;connect&lt;/b&gt;', $html, 'The error is escaped.' );
		$this->assertStringContainsString( 'MailFailureLogger', urldecode( $html ), 'Links to the failed email events.' );

		wp_set_current_user( $editor );
		$this->assertSame( '', Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' ), 'Hidden from non-admins.' );
	}

	public function test_notice_without_events_link_when_logging_is_off() {
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'simple_history/mail_failures/log_events', '__return_false' );

		do_action( 'wp_mail_failed', $this->make_error() );
		$this->end_request();

		$html = Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' );

		$this->assertStringContainsString( '1 email failed to send', $html );
		$this->assertStringNotContainsString( 'View failed emails', $html );
	}

	public function test_dismissed_notice_returns_on_a_newer_failure() {
		$user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );

		update_option(
			Mail_Failure_Tracker::OPTION_NAME,
			[
				'daily'      => [ gmdate( 'Y-m-d' ) => 1 ],
				'last_at'    => '2026-10-03T06:00:00Z',
				'last_error' => 'Error',
			],
			false
		);

		$html = Sidebar_Mail_Failures_Dropin::get_notice_html( 'email_settings' );
		$this->assertStringContainsString( 'Dismiss until the next failure', $html );

		// The notice is shown inside the email settings form, and forms can't be nested.
		$this->assertStringNotContainsString( '<form', $html );

		update_user_meta( $user_id, Sidebar_Mail_Failures_Dropin::USER_META_DISMISSED, '2026-10-03T06:00:00Z' );
		$this->assertSame( '', Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' ), 'Hidden after dismissing.' );

		$stored            = get_option( Mail_Failure_Tracker::OPTION_NAME );
		$stored['last_at'] = '2026-10-03T07:30:00Z';
		update_option( Mail_Failure_Tracker::OPTION_NAME, $stored, false );

		$this->assertStringContainsString( '1 email failed to send', Sidebar_Mail_Failures_Dropin::get_notice_html( 'sidebar' ), 'Back after a newer failure.' );
	}

	/**
	 * Send an email through wp_mail(), so the stack has a real caller.
	 *
	 * The test suite's mock PHPMailer never sends anything.
	 */
	private function send_test_email() {
		wp_mail( 'carol@example.net', 'Order 1234 for Carol Example', 'Body' );
	}

	public function test_failed_email_has_debug_details_without_personal_data() {
		global $phpmailer;

		$original_phpmailer     = $phpmailer;
		$phpmailer              = new \PHPMailer\PHPMailer\PHPMailer();
		$phpmailer->Mailer      = 'smtp';
		$phpmailer->Host        = 'smtp.mailprovider.test';
		$phpmailer->Port        = 587;
		$phpmailer->SMTPSecure  = 'tls';
		$phpmailer->Username    = 'smtp-user-secret';
		$phpmailer->Password    = 'smtp-password-secret';
		$phpmailer->From        = 'owner.private@gmail.com';

		$error = new WP_Error(
			'wp_mail_failed',
			'SMTP Error: Could not authenticate.',
			[
				'to'                       => [ 'Alice <alice@example.com>', 'bob@example.org', 'c@one.test', 'd@two.test' ],
				'subject'                  => 'Password reset for secret-project',
				'message'                  => 'Your reset link is https://example.com/reset?key=abc',
				'headers'                  => [],
				'attachments'              => [],
				'phpmailer_exception_code' => 2,
			]
		);

		do_action( 'wp_mail_failed', $error );

		$phpmailer = $original_phpmailer;

		$context = $this->get_latest_logger_context();

		$this->assertSame( '4', $context['mail_recipient_count'] );
		$this->assertSame( 'example.com, example.org, one.test +1', $context['mail_recipient_domains'] );
		$this->assertSame( '2', $context['mail_error_code'] );
		$this->assertSame( 'smtp', $context['mail_mailer'] );
		$this->assertSame( 'smtp.mailprovider.test', $context['mail_smtp_host'] );
		$this->assertSame( '587', $context['mail_smtp_port'] );
		$this->assertSame( 'tls', $context['mail_smtp_secure'] );
		$this->assertSame( 'gmail.com', $context['mail_from_domain'] );
		$this->assertSame( '0', $context['mail_from_domain_matches_site'] );

		$all_values = implode( ' ', $context );

		foreach ( [ 'alice', 'bob@', 'owner.private', 'secret-project', 'reset?key', 'smtp-user-secret', 'smtp-password-secret' ] as $private ) {
			$this->assertStringNotContainsString( $private, $all_values );
		}

		$details = $this->logger->get_log_row_details_output( (object) [ 'context' => $context ] );
		$values  = [];

		foreach ( $details->items as $item ) {
			$values[ $item->name ] = $item->new_value ?? ( $context[ $item->slug_new ] ?? null );
		}

		$this->assertSame( "gmail.com (not the site's domain)", $values['Sender domain'] );
		$this->assertSame( 'SMTP, smtp.mailprovider.test:587 (tls)', $values['Sent with'] );
	}

	/**
	 * Render a failed email event's details as label => value.
	 *
	 * @param array $context Event context.
	 * @return array<string, mixed>
	 */
	private function details_values( $context ) {
		$values = [];

		foreach ( $this->logger->get_log_row_details_output( (object) [ 'context' => $context ] )->items as $item ) {
			$value = $item->new_value ?? ( $context[ $item->slug_new ] ?? null );

			if ( $value !== null && $value !== '' ) {
				$values[ $item->name ] = $value;
			}
		}

		return $values;
	}

	public function test_details_show_only_the_rows_that_help() {
		$context = [
			'_message_key'                  => 'mail_send_failed',
			'mail_error'                    => 'Could not instantiate mail function.',
			'mail_error_code'               => '2',
			'mail_caller'                   => 'retrieve_password()',
			'mail_recipient_count'          => '1',
			'mail_recipient_domains'        => 'example.com',
			'mail_mailer'                   => 'mail',
			'mail_from_domain'              => 'example.org',
			'mail_from_domain_matches_site' => '1',
		];

		// A core email: named, no function, no matching sender domain, no error code.
		$this->assertSame(
			[
				'Error'      => 'Could not instantiate mail function.',
				'Email type' => 'Password reset',
				'Recipients' => '1, at example.com',
				'Sent with'  => 'PHP mail()',
			],
			$this->details_values( $context )
		);

		// A plugin's email: never given a core name, shows plugin and function,
		// and a sender domain that does not match the site.
		$context['mail_caller_plugin']            = 'Some Plugin';
		$context['mail_recipient_count']          = '3';
		$context['mail_recipient_domains']        = 'a.com, b.com +1';
		$context['mail_from_domain_matches_site'] = '0';

		$this->assertSame(
			[ 'Error', 'Sent by plugin', 'Sent by function', 'Recipients', 'Sent with', 'Sender domain' ],
			array_keys( $this->details_values( $context ) )
		);
		$this->assertSame( '3, at a.com, b.com +1', $this->details_values( $context )['Recipients'] );

		// An unknown function outside any plugin: no name, the function is shown.
		$context['mail_caller_plugin'] = '';
		$context['mail_caller']        = 'my_theme_send_mail()';
		$values                        = $this->details_values( $context );

		$this->assertArrayNotHasKey( 'Email type', $values );
		$this->assertSame( 'my_theme_send_mail()', $values['Sent by function'] );
	}

	public function test_mail_source_names_the_function_that_called_wp_mail() {
		$backtrace = [
			[ 'function' => 'on_wp_mail_failed', 'class' => Mail_Failure_Logger::class, 'file' => '/wp/wp-includes/class-wp-hook.php' ],
			[ 'function' => 'do_action', 'file' => '/wp/wp-includes/pluggable.php' ],
			[ 'function' => 'wp_mail', 'file' => '/wp/wp-includes/user.php' ],
			[ 'function' => 'retrieve_password', 'file' => '/wp/wp-login.php' ],
		];

		$source = Mail_Failure_Logger::get_mail_source( $backtrace );

		$this->assertSame( 'retrieve_password()', $source['function'] );
		$this->assertNull( $source['plugin'] );
		$this->assertSame( 'f:retrieve_password()', $source['key'] );

		$backtrace[3] = [ 'function' => 'send', 'class' => 'WC_Email', 'type' => '->', 'file' => '/wp/wp-content/plugins/woocommerce/x.php' ];
		$backtrace[2]['file'] = wp_normalize_path( WP_PLUGIN_DIR ) . '/woocommerce/includes/emails/class-wc-email.php';

		$source = Mail_Failure_Logger::get_mail_source( $backtrace );

		$this->assertSame( 'WC_Email->send()', $source['function'] );
		$this->assertSame( 'woocommerce', $source['plugin']['slug'] );
		$this->assertSame( 'p:plugin:woocommerce/', $source['key'], 'One key per plugin, whatever file sent the email.' );

		$this->assertSame( 'f:', Mail_Failure_Logger::get_mail_source( [ [ 'function' => 'do_action' ] ] )['key'], 'Unknown without a wp_mail() frame.' );
	}

	public function test_summary_says_which_code_sent_the_skipped_failures() {
		$send_failure = function () {
			// A stack with wp_mail() in it, as when WordPress fires wp_mail_failed.
			$this->logger->on_wp_mail_failed( $this->make_error() );
		};

		for ( $i = 0; $i < Mail_Failure_Logger::MAX_LOGGED_PER_WINDOW + 3; $i++ ) {
			$send_failure();
		}

		do_action( Mail_Failure_Logger::CRON_HOOK );

		$context = $this->get_latest_logger_context();

		$this->assertSame( 'mail_send_failures_skipped', $context['_message_key'] );
		$this->assertSame( 'Unknown (3)', $context['mail_sources'], 'No wp_mail() frame when the hook is called directly.' );
	}

	public function test_volume_warning_logged_once_when_threshold_is_reached() {
		add_filter( 'simple_history/mail_volume/threshold', fn() => 3 );

		// The test site's sender address is invalid, so each test email also fails. Log only the warning.
		add_filter( 'simple_history/mail_failures/log_events', '__return_false' );

		for ( $i = 0; $i < 5; $i++ ) {
			$this->send_test_email();
		}

		remove_all_filters( 'simple_history/mail_volume/threshold' );

		$this->assertSame( 1, $this->count_events( 'mail_volume_high' ) );

		$context = $this->get_latest_logger_context();

		$this->assertSame( '3', $context['mail_sent_count'] );
		$this->assertSame( '3', $context['mail_volume_threshold'] );
		$this->assertSame( 'MailFailureLoggerTest->send_test_email() (3)', $context['mail_sources'] );
		$this->assertStringNotContainsString( 'carol', implode( ' ', $context ) );
		$this->assertStringNotContainsString( 'Order 1234', implode( ' ', $context ) );

		// Counted in memory, written once at the end of the request.
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_VOLUME ) );
		$this->logger->save_volume();

		$volume = get_option( Mail_Failure_Logger::OPTION_VOLUME );
		$this->assertSame( 5, $volume['count'] );
		$this->assertTrue( $volume['warned'] );
	}

	public function test_volume_warning_off_with_zero_threshold() {
		add_filter( 'simple_history/mail_volume/threshold', '__return_zero' );

		$this->send_test_email();

		remove_all_filters( 'simple_history/mail_volume/threshold' );

		$this->logger->save_volume();
		$this->assertFalse( get_option( Mail_Failure_Logger::OPTION_VOLUME ) );
	}

	public function test_volume_count_starts_over_after_an_hour() {
		update_option(
			Mail_Failure_Logger::OPTION_VOLUME,
			[
				'start'   => gmdate( 'Y-m-d\TH:i:s\Z', time() - HOUR_IN_SECONDS - 10 ),
				'count'   => 999,
				'warned'  => true,
				'sources' => [ 'f:old()' => 999 ],
			],
			false
		);

		$this->send_test_email();
		$this->logger->save_volume();

		$volume = get_option( Mail_Failure_Logger::OPTION_VOLUME );
		$this->assertSame( 1, $volume['count'] );
		$this->assertFalse( $volume['warned'] );
		$this->assertSame( [ 'f:MailFailureLoggerTest->send_test_email()' => 1 ], $volume['sources'] );
	}

	public function test_sources_are_capped_with_the_rest_counted_as_other() {
		$add_source = new ReflectionMethod( Mail_Failure_Logger::class, 'add_source' );
		$add_source->setAccessible( true );

		$sources = [];

		for ( $i = 0; $i < Mail_Failure_Logger::MAX_SOURCES + 3; $i++ ) {
			$sources = $add_source->invoke( null, $sources, 'f:sender_' . $i . '()' );
		}

		$sources = $add_source->invoke( null, $sources, 'f:sender_0()' );

		$this->assertCount( Mail_Failure_Logger::MAX_SOURCES + 1, $sources );
		$this->assertSame( 2, $sources['f:sender_0()'], 'A known sender keeps counting.' );
		$this->assertSame( 3, $sources['other'] );
	}
}
