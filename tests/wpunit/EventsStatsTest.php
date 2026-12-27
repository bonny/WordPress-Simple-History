<?php

use Simple_History\Events_Stats;
use Simple_History\Log_Query;
use Simple_History\Simple_History;

/**
 * What every public method of Events_Stats returns.
 *
 * Premium and the stats REST API read these results by property name, so the
 * tests check names and values, not only counts.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit EventsStatsTest
 *
 * @coversDefaultClass Simple_History\Events_Stats
 */
class EventsStatsTest extends \Codeception\TestCase\WPTestCase {
	use \Helper\InsertsEvents;
	use \Helper\SkipsOnSqlite;

	/** @var Events_Stats */
	private $stats;

	/** @var int Start of the queried period. */
	private $from;

	/** @var int End of the queried period. */
	private $to;

	/** @var string|null IP address before the test. */
	private $remote_addr;

	public function setUp(): void {
		parent::setUp();

		$this->remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'timezone_string', 'UTC' );

		$this->stats = new Events_Stats();

		// A Monday at midnight to the end of the Wednesday.
		$this->from = gmmktime( 0, 0, 0, 6, 3, 2024 );
		$this->to   = gmmktime( 23, 59, 59, 6, 5, 2024 );

		$this->delete_all_events();
	}

	public function tearDown(): void {
		global $wpdb;

		if ( $this->remote_addr === null ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->remote_addr;
		}

		if ( Log_Query::get_db_engine() === 'mysql' ) {
			$wpdb->query( 'SET time_zone = @@global.time_zone' );
		}

		parent::tearDown();
	}

	/**
	 * Every method that counts events, with the events it should count.
	 *
	 * @return array<string,array{string,array<string,string[]>}>
	 */
	public function provide_count_methods() {
		$failed_logins = \Simple_History\Loggers\User_Logger::get_failed_login_message_keys();

		$methods = [
			'get_failed_logins_count'                => [ 'SimpleUserLogger' => $failed_logins ],
			'get_user_added_count'                   => [ 'SimpleUserLogger' => [ 'user_created' ] ],
			'get_user_removed_count'                 => [ 'SimpleUserLogger' => [ 'user_deleted' ] ],
			'get_user_updated_count'                 => [ 'SimpleUserLogger' => [ 'user_updated_profile' ] ],
			'get_successful_logins_count'            => [ 'SimpleUserLogger' => [ 'user_logged_in', 'user_unknown_logged_in' ] ],
			'get_user_total_count'                   => [
				'SimpleUserLogger' => array_merge(
					[ 'user_logged_in', 'user_unknown_logged_in', 'user_updated_profile', 'user_created', 'user_deleted' ],
					$failed_logins
				),
			],
			'get_wordpress_core_updates_found'       => [ 'AvailableUpdatesLogger' => [ 'core_update_available' ] ],
			'get_wordpress_core_updates_found_count' => [ 'AvailableUpdatesLogger' => [ 'core_update_available' ] ],
			'get_wordpress_core_updates_count'       => [ 'SimpleCoreUpdatesLogger' => [ 'core_updated', 'core_auto_updated' ] ],
			'get_core_total_count'                   => [ 'SimpleCoreUpdatesLogger' => [ 'core_updated', 'core_auto_updated', 'core_update_available' ] ],
			'get_posts_pages_created'                => [ 'SimplePostLogger' => [ 'post_created' ] ],
			'get_posts_pages_updated'                => [ 'SimplePostLogger' => [ 'post_updated' ] ],
			'get_posts_pages_deleted'                => [ 'SimplePostLogger' => [ 'post_deleted' ] ],
			'get_posts_pages_trashed'                => [ 'SimplePostLogger' => [ 'post_trashed' ] ],
			'get_content_total_count'                => [ 'SimplePostLogger' => [ 'post_created', 'post_updated', 'post_trashed', 'post_deleted', 'post_restored' ] ],
			'get_media_uploads'                      => [ 'SimpleMediaLogger' => [ 'attachment_created' ] ],
			'get_media_uploads_count'                => [ 'SimpleMediaLogger' => [ 'attachment_created' ] ],
			'get_media_edits_count'                  => [ 'SimpleMediaLogger' => [ 'attachment_updated' ] ],
			'get_media_deletions_count'              => [ 'SimpleMediaLogger' => [ 'attachment_deleted' ] ],
			'get_media_total_count'                  => [ 'SimpleMediaLogger' => [ 'attachment_created', 'attachment_updated', 'attachment_deleted' ] ],
			'get_plugin_updates_count'               => [ 'SimplePluginLogger' => [ 'plugin_updated', 'plugin_bulk_updated' ] ],
			'get_plugin_installs_count'              => [ 'SimplePluginLogger' => [ 'plugin_installed' ] ],
			'get_plugin_deletions_count'             => [ 'SimplePluginLogger' => [ 'plugin_deleted' ] ],
			'get_plugin_activations_count'           => [ 'SimplePluginLogger' => [ 'plugin_activated' ] ],
			'get_plugin_deactivations_count'         => [ 'SimplePluginLogger' => [ 'plugin_deactivated' ] ],
			'get_plugin_updates_found'               => [ 'AvailableUpdatesLogger' => [ 'plugin_update_available' ] ],
			'get_plugin_updates_found_count'         => [ 'AvailableUpdatesLogger' => [ 'plugin_update_available' ] ],
			'get_plugin_total_count'                 => [
				'SimplePluginLogger'     => [ 'plugin_updated', 'plugin_bulk_updated', 'plugin_installed', 'plugin_deleted', 'plugin_activated', 'plugin_deactivated', 'plugin_update_available' ],
				'AvailableUpdatesLogger' => [ 'plugin_update_available' ],
			],
			'get_notes_added_count'                  => [ 'NotesLogger' => [ 'note_added', 'note_reply_added' ] ],
			'get_notes_resolved_count'               => [ 'NotesLogger' => [ 'note_resolved' ] ],
			'get_notes_total_count'                  => [ 'NotesLogger' => [ 'note_added', 'note_reply_added', 'note_edited', 'note_deleted', 'note_resolved', 'note_reopened' ] ],
			'get_comments_added_count'               => [ 'SimpleCommentsLogger' => [ 'anon_comment_added', 'user_comment_added' ] ],
			'get_comments_approved_count'            => [ 'SimpleCommentsLogger' => [ 'comment_status_approve' ] ],
			'get_comments_spam_count'                => [ 'SimpleCommentsLogger' => [ 'comment_status_spam' ] ],
			'get_theme_switches_count'               => [ 'SimpleThemeLogger' => [ 'theme_switched' ] ],
			'get_theme_updates_count'                => [ 'SimpleThemeLogger' => [ 'theme_updated' ] ],
		];

		$data = [];

		foreach ( $methods as $method => $events ) {
			$data[ $method ] = [ $method, $events ];
		}

		return $data;
	}

	/**
	 * @dataProvider provide_count_methods
	 *
	 * @param string                 $method Method to call.
	 * @param array<string,string[]> $events Message keys to count, by logger.
	 */
	public function test_count_methods( $method, $events ) {
		$expected = 0;

		foreach ( $events as $logger => $keys ) {
			foreach ( $keys as $key ) {
				// Both ends of the period count.
				$this->insert_event( $logger, $key, $this->from );
				$this->insert_event( $logger, $key, $this->to );
				$expected += 2;

				// Just outside the period, and the same key from another logger.
				$this->insert_event( $logger, $key, $this->from - 1 );
				$this->insert_event( $logger, $key, $this->to + 1 );
				$this->insert_event( 'OtherLogger', $key, $this->from );
			}

			$this->insert_event( $logger, 'some_other_key', $this->from );
		}

		$this->assertSame( $expected, $this->stats->$method( $this->from, $this->to ) );
	}

	public function test_methods_return_false_without_dates() {
		$methods = [
			'get_total_events',
			'get_total_users',
			'get_last_edit_action',
			'get_top_users',
			'get_activity_overview_by_date',
			'get_peak_activity_times',
			'get_peak_days',
			'get_most_edited_posts',
			'get_detailed_user_stats',
			'get_detailed_content_stats',
			'get_media_uploaded_details',
			'get_media_edited_details',
			'get_media_deleted_details',
			'get_notes_added_details',
			'get_notes_resolved_details',
		];

		foreach ( $methods as $method ) {
			$this->assertFalse( $this->stats->$method( null, $this->to ), "$method without a start date" );
			$this->assertFalse( $this->stats->$method( $this->from, null ), "$method without an end date" );
		}

		$this->assertSame( [], $this->stats->get_plugin_details( 'updated', null, $this->to ) );
	}

	public function test_count_methods_return_zero_without_dates() {
		$this->insert_event( 'SimplePostLogger', 'post_created', $this->from );

		$this->assertSame( 0, $this->stats->get_posts_pages_created( null, null ) );
	}

	public function test_total_events_and_total_users() {
		$this->insert_event( 'SimplePostLogger', 'post_created', $this->from, [ '_user_id' => '7' ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => '7' ] );
		$this->insert_event( 'SimpleUserLogger', 'user_logged_in', $this->to, [ '_user_id' => '8' ] );
		$this->insert_event( 'SimpleUserLogger', 'user_login_failed', $this->to );
		$this->insert_event( 'SimpleUserLogger', 'user_logged_in', $this->from - 1, [ '_user_id' => '9' ] );

		$this->assertSame( 4, $this->stats->get_total_events( $this->from, $this->to ) );
		$this->assertSame( 2, $this->stats->get_total_users( $this->from, $this->to ) );
	}

	public function test_last_edit_action() {
		$user_id = $this->factory->user->create( [ 'display_name' => 'Edith Editor' ] );

		$this->insert_event( 'SimplePostLogger', 'post_created', $this->from, [ '_user_id' => '1' ] );
		$event_id = $this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => (string) $user_id ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to + 1, [ '_user_id' => '1' ] );

		$action = $this->stats->get_last_edit_action( $this->from, $this->to );

		$this->assertEquals( $event_id, $action->id );
		$this->assertEquals( $user_id, $action->user_id );
		$this->assertSame( 'Edith Editor', $action->display_name );
		$this->assertSame( 'SimplePostLogger', $action->logger );
	}

	public function test_top_users() {
		$busy  = $this->factory->user->create(
			[
				'user_login'   => 'busy',
				'user_email'   => 'busy@example.com',
				'display_name' => 'Busy Bee',
			]
		);
		$quiet = $this->factory->user->create( [ 'user_login' => 'quiet' ] );

		global $wpdb;
		$wpdb->update( $wpdb->users, [ 'display_name' => '' ], [ 'ID' => $quiet ] );

		$this->delete_all_events();

		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->from, [ '_user_id' => (string) $busy ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => (string) $busy ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => (string) $quiet ] );

		// Anonymous, a deleted user, and outside the period.
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => '0' ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to, [ '_user_id' => '99999999' ] );
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to + 1, [ '_user_id' => (string) $quiet ] );

		$users = $this->stats->get_top_users( $this->from, $this->to );

		$this->assertCount( 2, $users );
		$this->assertSame( [ 'id', 'display_name', 'user_email', 'avatar', 'count' ], array_keys( $users[0] ) );
		$this->assertEquals( $busy, $users[0]['id'] );
		$this->assertSame( 'Busy Bee', $users[0]['display_name'] );
		$this->assertSame( 'busy@example.com', $users[0]['user_email'] );
		$this->assertSame( 2, $users[0]['count'] );
		$this->assertSame( 'quiet', $users[1]['display_name'], 'Falls back to the login name.' );
		$this->assertSame( 1, $users[1]['count'] );

		$this->assertCount( 1, $this->stats->get_top_users( $this->from, $this->to, 1 ) );
		$this->assertSame( [], $this->stats->get_top_users( 1, 2 ) );
	}

	public function test_activity_overview_includes_empty_days() {
		$this->insert_event( 'SimpleLogger', '', $this->from );
		$this->insert_event( 'SimpleLogger', '', $this->to );
		$this->insert_event( 'SimpleLogger', '', $this->to );

		$days = $this->stats->get_activity_overview_by_date( $this->from, $this->to );

		$this->assertSame( [ '2024-06-03', '2024-06-04', '2024-06-05' ], wp_list_pluck( $days, 'date' ) );
		$this->assertEquals( [ 1, 0, 2 ], wp_list_pluck( $days, 'count' ) );
	}

	public function test_activity_is_grouped_in_the_site_timezone() {
		// No daylight saving time, so the offset does not depend on today's date.
		update_option( 'timezone_string', 'Asia/Tokyo' );

		// 20:00 on Monday in UTC is 05:00 on Tuesday in Tokyo.
		$this->insert_event( 'SimpleLogger', '', $this->from + 20 * HOUR_IN_SECONDS );

		$days  = wp_list_pluck( $this->stats->get_activity_overview_by_date( $this->from, $this->to ), 'count', 'date' );
		$hours = $this->stats->get_peak_activity_times( $this->from, $this->to );
		$peak  = $this->stats->get_peak_days( $this->from, $this->to );

		$this->assertEquals( 1, $days['2024-06-04'] );
		$this->assertEquals( 0, $days['2024-06-03'] );

		$this->assertCount( 1, $hours );
		$this->assertEquals( 5, $hours[0]->hour );
		$this->assertEquals( 1, $hours[0]->count );
		$this->assertSame( '05:00-05:59', $hours[0]->time_span );

		$this->assertCount( 1, $peak );
		$this->assertEquals( 2, $peak[0]->day );
		$this->assertEquals( 1, $peak[0]->count );
		$this->assertSame( 'Tuesday', $peak[0]->day_name );
	}

	/**
	 * Dates are stored in GMT. The period must not move with the time zone of
	 * the database server.
	 */
	public function test_period_does_not_depend_on_the_database_time_zone() {
		$this->skip_on_sqlite( 'it has no session time zone.' );

		global $wpdb;

		$this->insert_event( 'SimplePostLogger', 'post_created', $this->from, [ '_user_id' => '1' ] );
		$this->insert_event( 'SimplePostLogger', 'post_created', $this->to, [ '_user_id' => '2' ] );

		// Nothing outside the period: an event there could move into a shifted
		// period as another one moves out, and the count would still be right.
		foreach ( [ '+05:00', '-08:00' ] as $time_zone ) {
			$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $time_zone ) );

			$this->assertSame( 2, $this->stats->get_total_events( $this->from, $this->to ), $time_zone );
			$this->assertSame( 2, $this->stats->get_total_users( $this->from, $this->to ), $time_zone );
			$this->assertSame( 2, $this->stats->get_posts_pages_created( $this->from, $this->to ), $time_zone );
		}
	}

	/**
	 * The sidebar numbers and chart, which come from Helpers.
	 */
	public function test_sidebar_stats_do_not_depend_on_the_database_time_zone() {
		$this->skip_on_sqlite( 'it has no session time zone.' );

		global $wpdb;

		$start = \Simple_History\Date_Helper::get_last_n_days_start_timestamp( 7 );

		$this->insert_event( 'SimplePostLogger', 'post_created', $start );
		$this->insert_event( 'SimplePostLogger', 'post_created', $start - 1 );

		foreach ( [ '+05:00', '-08:00' ] as $time_zone ) {
			$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $time_zone ) );
			wp_cache_flush();

			$per_day = \Simple_History\Helpers::get_num_events_per_day_last_n_days( 7 );

			$this->assertSame( 1, \Simple_History\Helpers::get_num_events_last_n_days( 7 ), $time_zone );
			$this->assertEquals( 1, array_sum( wp_list_pluck( $per_day, 'count' ) ), $time_zone );
		}
	}

	/**
	 * @dataProvider provide_plugin_actions
	 *
	 * @param string $action      Action type.
	 * @param string $logger      Logger slug.
	 * @param string $key         Message key.
	 * @param string $version_key Context key of the version.
	 */
	public function test_plugin_details( $action, $logger, $key, $version_key ) {
		$context = [
			'plugin_name' => 'Akismet',
			$version_key  => '5.5',
		];

		$this->insert_event( $logger, $key, $this->from, $context );
		$this->insert_event( $logger, $key, $this->to, array_merge( $context, [ 'plugin_name' => 'Jetpack' ] ) );
		$this->insert_event( $logger, $key, $this->to + 1, $context );
		$this->insert_event( $logger, 'some_other_key', $this->to, $context );

		// Without a version the event is left out.
		$this->insert_event( $logger, $key, $this->to, [ 'plugin_name' => 'No version' ] );

		$plugins = $this->stats->get_plugin_details( $action, $this->from, $this->to );

		$this->assertSame( [ 'Jetpack', 'Akismet' ], array_column( $plugins, 'name' ) );
		$this->assertSame( [ 'name', 'version', 'when' ], array_keys( $plugins[0] ) );
		$this->assertSame( '5.5', $plugins[0]['version'] );
		$this->assertStringEndsWith( ' ago', $plugins[0]['when'] );

		$this->assertCount( 1, $this->stats->get_plugin_details( $action, $this->from, $this->to, 1 ) );
	}

	/**
	 * @return array<string,string[]>
	 */
	public function provide_plugin_actions() {
		return [
			'updated'      => [ 'updated', 'SimplePluginLogger', 'plugin_updated', 'plugin_version' ],
			'bulk updated' => [ 'updated', 'SimplePluginLogger', 'plugin_bulk_updated', 'plugin_version' ],
			'deleted'      => [ 'deleted', 'SimplePluginLogger', 'plugin_deleted', 'plugin_version' ],
			'activated'    => [ 'activated', 'SimplePluginLogger', 'plugin_activated', 'plugin_version' ],
			'deactivated'  => [ 'deactivated', 'SimplePluginLogger', 'plugin_deactivated', 'plugin_version' ],
			'installed'    => [ 'installed', 'SimplePluginLogger', 'plugin_installed', 'plugin_version' ],
			'available'    => [ 'plugin_update_available', 'AvailableUpdatesLogger', 'plugin_update_available', 'plugin_new_version' ],
		];
	}

	public function test_plugin_details_of_an_unknown_action() {
		$this->assertSame( [], $this->stats->get_plugin_details( 'nonsense', $this->from, $this->to ) );
	}

	public function test_most_edited_posts() {
		$popular = [
			'post_title' => 'Popular',
			'post_id'    => '11',
		];

		foreach ( [ 'post_created', 'post_updated', 'post_restored', 'post_deleted', 'post_trashed' ] as $key ) {
			$this->insert_event( 'SimplePostLogger', $key, $this->from, $popular );
		}

		$this->insert_event(
			'SimplePostLogger',
			'post_updated',
			$this->to,
			[
				'post_title' => 'Rare',
				'post_id'    => '12',
			]
		);
		$this->insert_event( 'SimplePostLogger', 'post_updated', $this->to + 1, $popular );

		$posts = $this->stats->get_most_edited_posts( $this->from, $this->to );

		$this->assertCount( 2, $posts );
		$this->assertSame( [ 'post_title', 'post_id', 'edit_count' ], array_keys( (array) $posts[0] ) );
		$this->assertSame( 'Popular', $posts[0]->post_title );
		$this->assertEquals( 11, $posts[0]->post_id );
		$this->assertEquals( 5, $posts[0]->edit_count );
		$this->assertCount( 1, $this->stats->get_most_edited_posts( $this->from, $this->to, 1 ) );
	}

	/**
	 * Logged through the user logger, so the context keys are the real ones.
	 */
	public function test_successful_logins_details() {
		$anna = $this->factory->user->create_and_get(
			[
				'user_login' => 'anna',
				'user_email' => 'anna@example.com',
			]
		);
		$bo   = $this->factory->user->create_and_get( [ 'user_login' => 'bo' ] );

		$this->delete_all_events();

		do_action( 'wp_login', $anna->user_login, $anna );
		do_action( 'wp_login', $anna->user_login, $anna );
		do_action( 'wp_login', $bo->user_login, $bo );

		$logins = $this->stats->get_successful_logins_details( time() - HOUR_IN_SECONDS, time() + HOUR_IN_SECONDS, 10 );

		$this->assertCount( 2, $logins );
		$this->assertSame( [ 'date', 'user_id', 'user_login', 'user_email', 'login_count' ], array_keys( (array) $logins[0] ) );
		$this->assertEquals( $anna->ID, $logins[0]->user_id );
		$this->assertSame( 'anna', $logins[0]->user_login );
		$this->assertSame( 'anna@example.com', $logins[0]->user_email );
		$this->assertEquals( 2, $logins[0]->login_count );
		$this->assertCount( 1, $this->stats->get_successful_logins_details( time() - HOUR_IN_SECONDS, time() + HOUR_IN_SECONDS, 1 ) );
	}

	public function test_failed_logins_details() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

		$this->log_failed_login( 'eve' );
		$this->log_failed_login( 'eve' );
		$this->log_failed_login( 'mallory' );

		$from = time() - HOUR_IN_SECONDS;
		$to   = time() + HOUR_IN_SECONDS;

		$without_ip = $this->stats->get_failed_logins_details( $from, $to, 10, false );

		$this->assertCount( 2, $without_ip );
		$this->assertSame( [ 'date', 'attempted_username', 'failed_count' ], array_keys( (array) $without_ip[0] ) );
		$this->assertSame( 'eve', $without_ip[0]->attempted_username );
		$this->assertEquals( 2, $without_ip[0]->failed_count );
		$this->assertCount( 1, $this->stats->get_failed_logins_details( $from, $to, 1, false ) );

		$with_ip = $this->stats->get_failed_logins_details( $from, $to, 10, true );

		$this->assertSame( [ 'date', 'attempted_username', 'ip_address', 'failed_count' ], array_keys( (array) $with_ip[0] ) );
		$this->assertEquals( 2, $with_ip[0]->failed_count );
	}

	/**
	 * The context key was misspelled, so the address was always empty.
	 */
	public function test_failed_logins_details_have_the_ip_address() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		add_filter( 'simple_history/privacy/anonymize_ip_address', '__return_false' );

		$this->log_failed_login( 'eve' );

		$logins = $this->stats->get_failed_logins_details( time() - HOUR_IN_SECONDS, time() + HOUR_IN_SECONDS, 10, true );

		$this->assertSame( '203.0.113.7', $logins[0]->ip_address );
	}

	/**
	 * One address next to the attempts from all of them would point out the
	 * wrong one, so each address has its own row and count.
	 */
	public function test_failed_logins_details_count_each_ip_address() {
		add_filter( 'simple_history/privacy/anonymize_ip_address', '__return_false' );

		foreach ( [ '203.0.113.7', '203.0.113.7', '203.0.113.8' ] as $ip_address ) {
			$_SERVER['REMOTE_ADDR'] = $ip_address;
			$this->log_failed_login( 'eve' );
		}

		$from = time() - HOUR_IN_SECONDS;
		$to   = time() + HOUR_IN_SECONDS;

		$this->assertEquals(
			[
				'203.0.113.7' => 2,
				'203.0.113.8' => 1,
			],
			wp_list_pluck( $this->stats->get_failed_logins_details( $from, $to, 10, true ), 'failed_count', 'ip_address' )
		);

		// One row for each username when the addresses are left out or hidden.
		$this->assertCount( 1, $this->stats->get_failed_logins_details( $from, $to, 10, false ) );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$hidden = $this->stats->get_failed_logins_details( $from, $to, 10, true );

		$this->assertCount( 1, $hidden );
		$this->assertEquals( 3, $hidden[0]->failed_count );
	}

	public function test_failed_logins_details_hide_the_ip_address_from_users_who_may_not_see_it() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

		$this->log_failed_login( 'eve' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$logins = $this->stats->get_failed_logins_details( time() - HOUR_IN_SECONDS, time() + HOUR_IN_SECONDS, 10, true );

		$this->assertCount( 1, $logins );
		$this->assertNull( $logins[0]->ip_address );
	}

	/**
	 * Log a failed login through the user logger.
	 *
	 * @param string $username Attempted username.
	 */
	private function log_failed_login( $username ) {
		Simple_History::get_instance()
			->get_instantiated_logger_by_slug( 'SimpleUserLogger' )
			->warning_message( 'user_unknown_login_failed', [ 'failed_username' => $username ] );
	}

	public function test_profile_updates_details() {
		$context = [
			'_user_id'          => '5',
			'edited_user_login' => 'anna',
			'edited_user_email' => 'anna@example.com',
		];

		$this->insert_event( 'SimpleUserLogger', 'user_updated_profile', $this->from, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_updated_profile', $this->to, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_updated_profile', $this->to + 1, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_role_added', $this->to, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_updated_profile', $this->to, array_merge( $context, [ '_user_id' => '6' ] ) );

		$updates = $this->stats->get_profile_updates_details( $this->from, $this->to, 10 );

		$this->assertCount( 2, $updates );
		$this->assertSame( [ 'date', 'user_id', 'user_login', 'user_email', 'update_count' ], array_keys( (array) $updates[0] ) );
		$this->assertEquals( 5, $updates[0]->user_id );
		$this->assertSame( 'anna', $updates[0]->user_login );
		$this->assertSame( 'anna@example.com', $updates[0]->user_email );
		$this->assertEquals( 2, $updates[0]->update_count );
		$this->assertCount( 1, $this->stats->get_profile_updates_details( $this->from, $this->to, 1 ) );
	}

	public function test_added_users_details() {
		$context = [
			'created_user_id'    => '20',
			'created_user_login' => 'nora',
			'created_user_email' => 'nora@example.com',
			'created_user_role'  => 'editor',
			'_user_id'           => '5',
		];

		$this->insert_event( 'SimpleUserLogger', 'user_created', $this->from, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_created', $this->to, array_merge( $context, [ 'created_user_login' => 'olle' ] ) );
		$this->insert_event( 'SimpleUserLogger', 'user_created', $this->to + 1, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_deleted', $this->to, $context );

		$users = $this->stats->get_added_users_details( $this->from, $this->to, 10 );

		$this->assertSame( [ 'olle', 'nora' ], wp_list_pluck( $users, 'user_login' ), 'Newest first.' );
		$this->assertEquals(
			[
				'date'        => '2024-06-03 00:00:00',
				'user_id'     => '20',
				'user_login'  => 'nora',
				'user_email'  => 'nora@example.com',
				'user_role'   => 'editor',
				'added_by_id' => '5',
			],
			(array) $users[1]
		);
		$this->assertCount( 1, $this->stats->get_added_users_details( $this->from, $this->to, 1 ) );
	}

	public function test_removed_users_details() {
		$context = [
			'deleted_user_login' => 'nora',
			'deleted_user_email' => 'nora@example.com',
			'_user_id'           => '5',
		];

		$this->insert_event( 'SimpleUserLogger', 'user_deleted', $this->from, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_deleted', $this->to, array_merge( $context, [ 'deleted_user_login' => 'olle' ] ) );
		$this->insert_event( 'SimpleUserLogger', 'user_deleted', $this->from - 1, $context );
		$this->insert_event( 'SimpleUserLogger', 'user_created', $this->to, $context );

		$users = $this->stats->get_removed_users_details( $this->from, $this->to, 10 );

		$this->assertSame( [ 'olle', 'nora' ], wp_list_pluck( $users, 'user_login' ), 'Newest first.' );
		$this->assertEquals(
			[
				'date'          => '2024-06-03 00:00:00',
				'user_login'    => 'nora',
				'user_email'    => 'nora@example.com',
				'removed_by_id' => '5',
			],
			(array) $users[1]
		);
		$this->assertCount( 1, $this->stats->get_removed_users_details( $this->from, $this->to, 1 ) );
	}

	/**
	 * The context keys in the queries are the ones the user logger writes.
	 */
	public function test_user_details_match_what_the_logger_writes() {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$admin_id = get_current_user_id();
		$from     = time() - HOUR_IN_SECONDS;
		$to       = time() + HOUR_IN_SECONDS;

		$user_id = wp_insert_user(
			[
				'user_login' => 'nora',
				'user_email' => 'nora@example.com',
				'user_pass'  => 'secret',
				'role'       => 'editor',
			]
		);
		wp_delete_user( $user_id );

		$added   = $this->stats->get_added_users_details( $from, $to, 10 );
		$removed = $this->stats->get_removed_users_details( $from, $to, 10 );

		$this->assertCount( 1, $added );
		$this->assertSame( 'nora', $added[0]->user_login );
		$this->assertSame( 'editor', $added[0]->user_role );
		$this->assertEquals( $admin_id, $added[0]->added_by_id );

		$this->assertCount( 1, $removed );
		$this->assertSame( 'nora@example.com', $removed[0]->user_email );
		$this->assertEquals( $admin_id, $removed[0]->removed_by_id );
	}

	public function test_detailed_user_stats() {
		$this->assertSame(
			[ 'successful_logins', 'failed_logins', 'profile_updates', 'added_users', 'removed_users' ],
			array_keys( $this->stats->get_detailed_user_stats( $this->from, $this->to ) )
		);
	}

	public function test_detailed_content_stats() {
		$context = [
			'post_id'    => '11',
			'post_title' => 'Hello',
			'post_type'  => 'page',
			'_user_id'   => '5',
		];

		$actions = [ 'created', 'updated', 'trashed', 'deleted' ];

		foreach ( $actions as $action ) {
			$this->insert_event( 'SimplePostLogger', "post_$action", $this->from, $context );
			$this->insert_event( 'SimplePostLogger', "post_$action", $this->to, array_merge( $context, [ 'post_title' => 'Newer' ] ) );
			$this->insert_event( 'SimplePostLogger', "post_$action", $this->to + 1, $context );
		}

		$stats   = $this->stats->get_detailed_content_stats( $this->from, $this->to );
		$limited = $this->stats->get_detailed_content_stats( $this->from, $this->to, 1 );

		$this->assertCount( 4, $stats );

		foreach ( $actions as $action ) {
			$rows = $stats[ "content_items_{$action}_details" ];

			$this->assertSame( [ 'Newer', 'Hello' ], wp_list_pluck( $rows, 'post_title' ), $action );
			$this->assertEquals(
				[
					"{$action}_date"  => '2024-06-03 00:00:00',
					'post_id'         => '11',
					'post_title'      => 'Hello',
					'post_type'       => 'page',
					"{$action}_by_id" => '5',
				],
				(array) $rows[1]
			);
			$this->assertCount( 1, $limited[ "content_items_{$action}_details" ] );
		}
	}

	/**
	 * @dataProvider provide_event_detail_methods
	 *
	 * @param string $method Method to call.
	 * @param string $logger Logger slug.
	 * @param string $key    Message key.
	 */
	public function test_event_details( $method, $logger, $key ) {
		$this->insert_event( $logger, $key, $this->from, [ 'title' => 'Older' ] );
		$this->insert_event( $logger, $key, $this->to, [ 'title' => 'Newer' ] );
		$this->insert_event( $logger, $key, $this->to + 1 );
		$this->insert_event( $logger, 'some_other_key', $this->to );

		$events = $this->stats->$method( $this->from, $this->to );

		$this->assertCount( 2, $events );
		$this->assertSame( $logger, $events[0]->logger );
		$this->assertSame( '2024-06-05 23:59:59', $events[0]->date );
		$this->assertEquals(
			[
				'title'        => 'Newer',
				'_message_key' => $key,
			],
			$events[0]->context
		);
		$this->assertSame( 'Older', $events[1]->context['title'] );
		$this->assertSame( [], $this->stats->$method( 1, 2 ) );
	}

	/**
	 * @return array<string,string[]>
	 */
	public function provide_event_detail_methods() {
		return [
			'media uploaded' => [ 'get_media_uploaded_details', 'SimpleMediaLogger', 'attachment_created' ],
			'media edited'   => [ 'get_media_edited_details', 'SimpleMediaLogger', 'attachment_updated' ],
			'media deleted'  => [ 'get_media_deleted_details', 'SimpleMediaLogger', 'attachment_deleted' ],
			'notes added'    => [ 'get_notes_added_details', 'NotesLogger', 'note_added' ],
			'note replies'   => [ 'get_notes_added_details', 'NotesLogger', 'note_reply_added' ],
			'notes resolved' => [ 'get_notes_resolved_details', 'NotesLogger', 'note_resolved' ],
		];
	}

	public function test_notes_added_details_merges_notes_and_replies_by_date() {
		$this->insert_event( 'NotesLogger', 'note_added', $this->from, [ 'n' => '1' ] );
		$this->insert_event( 'NotesLogger', 'note_reply_added', $this->from + 10, [ 'n' => '2' ] );
		$this->insert_event( 'NotesLogger', 'note_added', $this->from + 20, [ 'n' => '3' ] );

		$notes = $this->stats->get_notes_added_details( $this->from, $this->to );

		$this->assertSame( [ '3', '2', '1' ], array_column( wp_list_pluck( $notes, 'context' ), 'n' ) );
	}

	/**
	 * Users, posts and logins with equal counts are listed in a fixed order,
	 * and not in the order that the database happens to find them in.
	 */
	public function test_equal_counts_are_listed_oldest_first() {
		$users = $this->factory->user->create_many( 4 );
		$this->delete_all_events();

		$order = [ $users[2], $users[0], $users[3], $users[1] ];

		foreach ( $order as $index => $user_id ) {
			$context = [
				'_user_id'   => (string) $user_id,
				'user_login' => "user{$user_id}",
				'user_email' => "user{$user_id}@example.com",
				'post_id'    => (string) $user_id,
				'post_title' => "Post {$user_id}",
			];

			$this->insert_event( 'SimpleUserLogger', 'user_logged_in', time() - 1000 + $index, $context );
			$this->insert_event( 'SimplePostLogger', 'post_updated', time() - 1000 + $index, $context );
		}

		$from = time() - HOUR_IN_SECONDS;
		$to   = time();

		$this->assertEquals( $order, wp_list_pluck( $this->stats->get_top_users( $from, $to ), 'id' ) );
		$this->assertEquals( $order, wp_list_pluck( $this->stats->get_successful_logins_details( $from, $to, 10 ), 'user_id' ) );
		$this->assertEquals( $order, wp_list_pluck( $this->stats->get_most_edited_posts( $from, $to ), 'post_id' ) );
	}

	/**
	 * Values are never read from the table that is searched by event id. The
	 * database would then read all values of each event, with full post texts,
	 * and the stats page takes many seconds on sites with long posts.
	 */
	public function test_long_values_are_not_read_to_find_events() {
		$queries = [];
		$collect = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;

			return $sql;
		};

		$from = time() - HOUR_IN_SECONDS;
		$to   = time();

		add_filter( 'query', $collect );
		$this->stats->get_posts_pages_updated( $from, $to );
		$this->stats->get_total_users( $from, $to );
		$this->stats->get_top_users( $from, $to );
		$this->stats->get_last_edit_action( $from, $to );
		$this->stats->get_most_edited_posts( $from, $to );
		$this->stats->get_media_uploaded_details( $from, $to );
		$this->stats->get_detailed_content_stats( $from, $to );
		$this->stats->get_detailed_user_stats( $from, $to );
		remove_filter( 'query', $collect );

		$checked = 0;

		foreach ( $queries as $sql ) {
			preg_match_all( '/\b(\w+)\.history_id = h\.id|\bh\.id = (\w+)\.history_id/', $sql, $matches );

			foreach ( array_filter( array_merge( $matches[1], $matches[2] ) ) as $alias ) {
				$this->assertStringNotContainsString( " {$alias}.value", $sql );
				++$checked;
			}
		}

		$this->assertGreaterThan( 20, $checked );
	}

	public function test_oldest_event() {
		$this->assertFalse( $this->stats->get_oldest_event() );

		$this->insert_event( 'SimpleLogger', '', $this->to );
		$event_id = $this->insert_event( 'SimpleLogger', '', $this->from );

		$oldest = $this->stats->get_oldest_event();

		$this->assertEquals( $event_id, $oldest['id'] );
		$this->assertSame( '2024-06-03 00:00:00', $oldest['date'] );
	}

	public function test_logged_in_users() {
		$user_id = $this->factory->user->create();
		$manager = WP_Session_Tokens::get_instance( $user_id );
		$manager->create( time() + HOUR_IN_SECONDS );
		$manager->create( time() + HOUR_IN_SECONDS );

		$users = wp_list_filter( $this->stats->get_logged_in_users( 100 ), [ 'sessions_count' => 2 ] );
		$user  = reset( $users );

		$this->assertSame( [ 'user', 'sessions_count', 'sessions' ], array_keys( $user ) );
		$this->assertSame( $user_id, $user['user']->ID );
		$this->assertCount( 2, $user['sessions'] );
		$this->assertSame( [], $this->stats->get_logged_in_users( 0 ) );
	}

	public function test_plugins_with_updates() {
		$this->assertSame( [], $this->stats->get_plugins_with_updates() );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$updates           = new stdClass();
		$updates->response = [ 'simple-history/index.php' => (object) [ 'new_version' => '99.0' ] ];

		add_filter( 'pre_site_transient_update_plugins', static fn() => $updates );

		$plugins = $this->stats->get_plugins_with_updates();

		$this->assertCount( 1, $plugins );
		$this->assertSame( 'Simple History', $plugins[0]['name'] );
		$this->assertSame( '99.0', $plugins[0]['new_version'] );
		$this->assertSame( SIMPLE_HISTORY_VERSION, $plugins[0]['current_version'] );
		$this->assertSame( 1, $this->stats->get_available_plugin_updates() );
	}

	public function test_num_events_today() {
		$this->insert_event( 'SimpleLogger', '', time() );
		$this->insert_event( 'SimpleLogger', '', time() );
		$this->insert_event( 'SimpleLogger', '', time() - 2 * DAY_IN_SECONDS );

		$this->assertSame( 2, Events_Stats::get_num_events_today() );
	}
}
