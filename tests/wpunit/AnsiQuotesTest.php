<?php

use Simple_History\Events_Stats;
use Simple_History\Helpers;
use Simple_History\Log_Query;

/**
 * Databases that run in ANSI_QUOTES mode read "text" as the name of a column,
 * so text in SQL must be in single quotes.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit AnsiQuotesTest
 */
class AnsiQuotesTest extends \Codeception\TestCase\WPTestCase {
	use \Helper\InsertsEvents;
	use \Helper\SkipsOnSqlite;

	/** @var string */
	private $old_sql_mode;

	public function setUp(): void {
		global $wpdb;

		parent::setUp();

		$this->skip_on_sqlite( 'there is no such mode there.' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$this->delete_all_events();

		$this->old_sql_mode = $wpdb->get_var( 'SELECT @@SESSION.sql_mode' );
		$wpdb->query( "SET SESSION sql_mode='ANSI_QUOTES'" );
	}

	public function tearDown(): void {
		global $wpdb;

		if ( $this->old_sql_mode !== null ) {
			$wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode=%s', $this->old_sql_mode ) );
		}

		parent::tearDown();
	}

	public function test_stats() {
		$this->insert_event( 'SimpleUserLogger', 'user_logged_in', time() - 60, [ '_user_id' => (string) get_current_user_id(), 'user_login' => 'anna', 'user_email' => 'anna@example.com' ] );

		$from  = time() - HOUR_IN_SECONDS;
		$to    = time();
		$stats = new Events_Stats();

		$this->assertEquals( 1, $stats->get_successful_logins_count( $from, $to ) );
		$this->assertEquals( 1, $stats->get_total_events( $from, $to ) );
		$this->assertEquals( 1, $stats->get_total_users( $from, $to ) );
		$this->assertCount( 1, $stats->get_top_users( $from, $to ) );
		$this->assertCount( 1, $stats->get_successful_logins_details( $from, $to, 10 ) );

		wp_cache_flush();

		$this->assertEquals( 1, Helpers::get_num_events_last_n_days( 7 ) );
		$this->assertEquals( 1, array_sum( wp_list_pluck( Helpers::get_num_events_per_day_last_n_days( 7 ), 'count' ) ) );
	}

	/**
	 * @testWith [{}]
	 *           [{"ungrouped": true}]
	 *           [{"months": "this month"}]
	 *           [{"messages": "SimpleUserLogger:user_logged_in"}]
	 *           [{"search": "logged"}]
	 *           [{"context_filters": {"note": "a"}}]
	 *
	 * @param array<string,mixed> $args Query arguments.
	 */
	public function test_log( $args ) {
		$this->insert_event( 'SimpleUserLogger', 'user_logged_in', time(), [ 'note' => 'a' ] );

		if ( isset( $args['months'] ) ) {
			$args['months'] = gmdate( 'Y-m' );
		}

		$result = ( new Log_Query() )->query( $args );

		$this->assertIsArray( $result, 'The query failed.' );
		$this->assertCount( 1, $result['log_rows'] );
	}

	public function test_occasions() {
		$ids = [];

		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->insert_event( 'SimpleUserLogger', 'user_logged_in', time() - 10 + $i, [], [ 'occasionsID' => 'same' ] );
		}

		$result = ( new Log_Query() )->query(
			[
				'type'                => 'occasions',
				'logRowID'            => $ids[2],
				'occasionsID'         => 'same',
				'occasionsCount'      => 2,
				'occasionsCountMaxReturn' => 5,
			]
		);

		$this->assertCount( 2, $result['log_rows'] ?? $result );
	}
}
