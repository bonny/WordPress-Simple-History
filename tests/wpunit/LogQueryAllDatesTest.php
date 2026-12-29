<?php

use Simple_History\Helpers;
use Simple_History\Log_Query;
use Simple_History\Simple_History;

/**
 * The log shows events from all dates, unless it is very large.
 *
 * @coversDefaultClass Simple_History\Log_Query
 */
class LogQueryAllDatesTest extends \Codeception\TestCase\WPTestCase {
	use \Helper\SkipsOnSqlite;

	public function setUp(): void {
		parent::setUp();

		global $wpdb;

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$wpdb->query( 'DELETE FROM ' . Simple_History::get_instance()->get_events_table_name() );
	}

	/**
	 * Add events, one minute apart, the last one added is the newest.
	 *
	 * @param array $occasions_ids Occasions id of each event, oldest first.
	 */
	private function add_events( $occasions_ids ) {
		global $wpdb;

		$table = Simple_History::get_instance()->get_events_table_name();
		$start = time() - count( $occasions_ids ) * MINUTE_IN_SECONDS;

		foreach ( array_chunk( $occasions_ids, 1000, true ) as $chunk ) {
			$rows = [];

			foreach ( $chunk as $i => $occasions_id ) {
				$rows[] = $wpdb->prepare(
					"(%s, 'SimpleLogger', 'info', %s, %s, 'wp_user')",
					gmdate( 'Y-m-d H:i:s', $start + $i * MINUTE_IN_SECONDS ),
					"Event {$i}",
					$occasions_id
				);
			}

			$wpdb->query( "INSERT INTO {$table} (date, logger, level, message, occasionsID, initiator) VALUES " . implode( ',', $rows ) );
		}
	}

	/**
	 * Only the newest events are read at first. More have to be read when
	 * many of them are the same event repeated.
	 */
	public function test_page_is_filled_when_many_events_are_grouped() {
		$this->skip_on_sqlite( 'occasion grouping is MySQL-only, see LogQueryTest.' );

		$this->add_events(
			array_merge(
				[ 'a', 'b', 'c', 'd' ],
				array_fill( 0, 2500, 'repeated' ),
				[ 'e' ]
			)
		);

		$result = ( new Log_Query() )->query( [ 'posts_per_page' => 4 ] );

		$this->assertSame(
			[ 'Event 2504', 'Event 2503', 'Event 3', 'Event 2' ],
			wp_list_pluck( $result['log_rows'], 'message' )
		);
		$this->assertSame(
			[ 1, 2500, 1, 1 ],
			array_map( 'intval', wp_list_pluck( $result['log_rows'], 'subsequentOccasions' ) )
		);
		$this->assertSame( 6, (int) $result['total_row_count'] );
		$this->assertSame( 2, (int) $result['pages_count'] );

		$result = ( new Log_Query() )->query(
			[
				'posts_per_page' => 4,
				'paged'          => 2,
			]
		);

		$this->assertSame(
			[ 'Event 1', 'Event 0' ],
			wp_list_pluck( $result['log_rows'], 'message' )
		);
	}

	public function test_pages_beyond_the_first_read() {
		$this->skip_on_sqlite( 'occasion grouping is MySQL-only, see LogQueryTest.' );

		$this->add_events( range( 1, 2100 ) );

		$result = ( new Log_Query() )->query(
			[
				'posts_per_page' => 50,
				'paged'          => 42,
			]
		);

		$this->assertSame( 2100, (int) $result['total_row_count'] );
		$this->assertCount( 50, $result['log_rows'] );
		$this->assertSame( 'Event 49', $result['log_rows'][0]->message );
		$this->assertSame( 'Event 0', $result['log_rows'][49]->message );
	}

	public function test_only_very_large_logs_start_with_a_date_filter() {
		$this->add_events( range( 1, 10 ) );

		$this->assertSame( 0, $this->get_days_to_show() );

		add_filter( 'simple_history/very_large_log_events_count', fn() => 11 );
		$this->assertSame( 0, $this->get_days_to_show() );

		add_filter( 'simple_history/very_large_log_events_count', fn() => 10, 20 );
		$this->assertGreaterThan( 0, $this->get_days_to_show() );
	}

	/**
	 * @return int
	 */
	private function get_days_to_show() {
		return (int) Helpers::get_data_for_date_filter()['daysToShow'];
	}
}
