<?php

use Simple_History\AddOns\Pro\Modules\Email_Report_Module;
use Simple_History\Log_Query;

/**
 * The lists in Premium's email report cover the same period as the numbers
 * from core, also when the database server is not set to UTC.
 */
class EmailReportPeriodTest extends \Helper\PremiumTestCase {
	use \Helper\InsertsEvents;
	use \Helper\SkipsOnSqlite;

	public function setUp(): void {
		parent::setUp();

		$this->activate_premium();
		$this->delete_all_events();
	}

	public function tearDown(): void {
		global $wpdb;

		if ( Log_Query::get_db_engine() === 'mysql' ) {
			$wpdb->query( 'SET time_zone = @@global.time_zone' );
		}

		parent::tearDown();
	}

	/**
	 * @return array<string,string[]>
	 */
	public function provide_lists() {
		return [
			'logins'           => [ 'get_successful_login_users', 'SimpleUserLogger', 'user_logged_in' ],
			'failed usernames' => [ 'get_failed_login_usernames', 'SimpleUserLogger', 'user_login_failed' ],
			'failed ips'       => [ 'get_failed_login_ips', 'SimpleUserLogger', 'user_login_failed' ],
			'new users'        => [ 'get_new_users', 'SimpleUserLogger', 'user_created' ],
			'posts'            => [ 'get_post_changes', 'SimplePostLogger', 'post_updated' ],
			'media'            => [ 'get_media_changes', 'SimpleMediaLogger', 'attachment_created' ],
			'comments'         => [ 'get_comment_activity', 'SimpleCommentsLogger', 'user_comment_added' ],
			'themes'           => [ 'get_theme_changes', 'SimpleThemeLogger', 'theme_switched' ],
			'plugins'          => [ 'get_plugin_changes', 'SimplePluginLogger', 'plugin_activated' ],
			'core updates'     => [ 'get_wordpress_updates', 'SimpleCoreUpdatesLogger', 'core_updated' ],
			'notes'            => [ 'get_note_activity', 'NotesLogger', 'note_added' ],
		];
	}

	/**
	 * @dataProvider provide_lists
	 *
	 * @param string $method Method that gets the list.
	 * @param string $logger Logger slug.
	 * @param string $key    Message key.
	 */
	public function test_period_does_not_depend_on_the_database_time_zone( $method, $logger, $key ) {
		$this->skip_on_sqlite( 'it has no session time zone.' );

		global $wpdb;

		$from = gmmktime( 0, 0, 0, 6, 3, 2024 );
		$to   = gmmktime( 23, 59, 59, 6, 5, 2024 );

		// First and last second of the period, about different things so that
		// lists that group events still get two rows.
		foreach ( [ 1 => $from, 2 => $to ] as $number => $time ) {
			$this->insert_event(
				$logger,
				$key,
				$time,
				[
					'_user_id'            => (string) ( 900000 + $number ),
					'_user_login'         => "user$number",
					'_server_remote_addr' => "203.0.113.$number",
					'login'               => "user$number",
					'created_user_login'  => "user$number",
					'post_id'             => (string) ( 900000 + $number ),
					'post_title'          => "Post $number",
					'attachment_title'    => "Image $number",
					'comment_post_title'  => "Post $number",
					'theme_name'          => "Theme $number",
					'plugin_name'         => "Plugin $number",
					'new_version'         => "7.$number",
				]
			);
		}

		$get_list = new ReflectionMethod( Email_Report_Module::class, $method );
		$get_list->setAccessible( true );

		$module = ( new ReflectionClass( Email_Report_Module::class ) )->newInstanceWithoutConstructor();

		foreach ( [ '+00:00', '+05:00', '-08:00' ] as $time_zone ) {
			$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $time_zone ) );

			$this->assertCount( 2, $get_list->invoke( $module, $from, $to )['items'], $time_zone );
		}
	}
}
