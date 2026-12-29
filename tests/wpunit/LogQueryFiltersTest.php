<?php

use Simple_History\Log_Query;

/**
 * Filters, argument formats and result metadata of Log_Query that no other
 * test covers.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit LogQueryFiltersTest
 *
 * @coversDefaultClass Simple_History\Log_Query
 */
class LogQueryFiltersTest extends \Codeception\TestCase\WPTestCase {
	use \Helper\InsertsEvents;
	use \Helper\SkipsOnSqlite;

	/** @var array<string,int> Event ids by name. */
	private $ids;

	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$this->delete_all_events();

		$time = time() - HOUR_IN_SECONDS;

		// Oldest first.
		$this->ids = [
			'created' => $this->insert_event( 'SimplePostLogger', 'post_created', $time, [ '_user_id' => '5' ] ),
			'updated' => $this->insert_event( 'SimplePostLogger', 'post_updated', $time + 1, [ '_user_id' => '6' ], [ 'level' => 'debug' ] ),
			'login'   => $this->insert_event( 'SimpleUserLogger', 'user_logged_in', $time + 2, [ '_user_id' => '5' ], [ 'level' => 'notice' ] ),
			'failed'  => $this->insert_event(
				'SimpleUserLogger',
				'user_login_failed',
				$time + 3,
				[],
				[
					'level'     => 'warning',
					'initiator' => 'web_user',
				]
			),
			'cron'    => $this->insert_event( 'SimpleLogger', '', $time + 4, [], [ 'initiator' => 'wp' ] ),
		];
	}

	/**
	 * Names of the events a query returns, newest first.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 * @return string[]
	 */
	private function query_names( $args ) {
		$result = ( new Log_Query() )->query( $args );

		$this->assertIsArray( $result, 'The query failed.' );

		$names = array_flip( $this->ids );

		return array_map( static fn( $row ) => $names[ (int) $row->id ], $result['log_rows'] );
	}

	/**
	 * @return array<string,array{array<string,mixed>,string[]}>
	 */
	public function provide_filters() {
		$all = [ 'cron', 'failed', 'login', 'updated', 'created' ];

		return [
			'no filter'                       => [ [], $all ],

			'loglevels string'                => [ [ 'loglevels' => 'debug, warning' ], [ 'failed', 'updated' ] ],
			'loglevels array'                 => [ [ 'loglevels' => [ 'debug', ' warning ', '' ] ], [ 'failed', 'updated' ] ],
			'loglevels empty'                 => [ [ 'loglevels' => '' ], $all ],
			'exclude_loglevels'               => [ [ 'exclude_loglevels' => 'info, notice' ], [ 'failed', 'updated' ] ],

			'loggers string'                  => [ [ 'loggers' => 'SimplePostLogger,SimpleLogger' ], [ 'cron', 'updated', 'created' ] ],
			'loggers array'                   => [ [ 'loggers' => [ 'SimplePostLogger', 'SimpleLogger' ] ], [ 'cron', 'updated', 'created' ] ],
			'loggers empty array'             => [ [ 'loggers' => [] ], $all ],
			'loggers empty string'            => [ [ 'loggers' => '' ], [] ],
			'exclude_loggers string'          => [ [ 'exclude_loggers' => 'SimplePostLogger, SimpleLogger' ], [ 'failed', 'login' ] ],
			'exclude_loggers array'           => [ [ 'exclude_loggers' => [ 'SimplePostLogger', 'SimpleLogger' ] ], [ 'failed', 'login' ] ],
			'exclude_loggers empty string'    => [ [ 'exclude_loggers' => '' ], $all ],

			'messages string'                 => [ [ 'messages' => 'SimplePostLogger:post_created, SimpleUserLogger:user_logged_in' ], [ 'login', 'created' ] ],
			'messages array with commas'      => [ [ 'messages' => [ 'SimplePostLogger:post_created,SimplePostLogger:post_updated', 'SimpleUserLogger:user_logged_in' ] ], [ 'login', 'updated', 'created' ] ],
			'messages wrong logger'           => [ [ 'messages' => 'SimpleUserLogger:post_created' ], [] ],
			'exclude_messages string'         => [ [ 'exclude_messages' => 'SimplePostLogger:post_created, SimpleUserLogger:user_logged_in' ], [ 'cron', 'failed', 'updated' ] ],
			'exclude_messages same logger'    => [ [ 'exclude_messages' => [ 'SimplePostLogger:post_created,SimplePostLogger:post_updated' ] ], [ 'cron', 'failed', 'login' ] ],
			'exclude_messages wrong logger'   => [ [ 'exclude_messages' => 'SimpleUserLogger:post_created' ], $all ],

			'user'                            => [ [ 'user' => '5' ], [ 'login', 'created' ] ],
			'users string'                    => [ [ 'users' => '5, 6' ], [ 'login', 'updated', 'created' ] ],
			'users array'                     => [ [ 'users' => [ 6, '', 'x' ] ], [ 'updated' ] ],
			'exclude_user'                    => [ [ 'exclude_user' => 5 ], [ 'cron', 'failed', 'updated' ] ],
			'exclude_users string'            => [ [ 'exclude_users' => '5,6' ], [ 'cron', 'failed' ] ],
			'exclude_users array'             => [ [ 'exclude_users' => [ 6 ] ], [ 'cron', 'failed', 'login', 'created' ] ],
			'exclude_users empty'             => [ [ 'exclude_users' => [] ], $all ],

			'initiator string'                => [ [ 'initiator' => 'web_user' ], [ 'failed' ] ],
			'initiator array'                 => [ [ 'initiator' => [ 'web_user', '', 'wp' ] ], [ 'cron', 'failed' ] ],
			'initiator empty array'           => [ [ 'initiator' => [] ], $all ],
			'exclude_initiator string'        => [ [ 'exclude_initiator' => 'wp_user' ], [ 'cron', 'failed' ] ],
			'exclude_initiator array'         => [ [ 'exclude_initiator' => [ 'wp_user', 'wp' ] ], [ 'failed' ] ],

			'include and exclude, exclude wins' => [
				[
					'loggers'          => 'SimplePostLogger',
					'exclude_messages' => 'SimplePostLogger:post_updated',
				],
				[ 'created' ],
			],
		];
	}

	/**
	 * @dataProvider provide_filters
	 *
	 * @param array<string,mixed> $args     Query arguments.
	 * @param string[]            $expected Names of the events to expect.
	 */
	public function test_filter( $args, $expected ) {
		$this->assertSame( $expected, $this->query_names( $args ) );
		$this->assertSame( $expected, $this->query_names( $args + [ 'ungrouped' => true ] ), 'Ungrouped' );
	}

	/**
	 * The empty list became "IN ()", which is a syntax error.
	 */
	public function test_empty_users_is_no_filter() {
		$this->assertCount( 5, $this->query_names( [ 'users' => [] ] ) );
		$this->assertCount( 5, $this->query_names( [ 'users' => '' ] ) );
	}

	/**
	 * A filter without a usable user id must not read as "every user".
	 */
	public function test_users_without_a_usable_id_matches_nothing() {
		$this->assertSame( [], $this->query_names( [ 'users' => 'anna' ] ) );
		$this->assertSame( [], $this->query_names( [ 'users' => [ 0 ] ] ) );
	}

	/**
	 * @return array<string,array{string,mixed}>
	 */
	public function provide_invalid_args() {
		$object = new stdClass();

		return [
			'occasionsCountMaxReturn' => [ 'occasionsCountMaxReturn', 'x' ],
			'occasionsCount'          => [ 'occasionsCount', 'x' ],
			'posts_per_page'          => [ 'posts_per_page', 0 ],
			'paged'                   => [ 'paged', 'x' ],
			'post__in'                => [ 'post__in', '1' ],
			'max_id_first_page'       => [ 'max_id_first_page', 'x' ],
			'since_id'                => [ 'since_id', 'x' ],
			'since_date'              => [ 'since_date', '2024-01-15' ],
			'since_date type'         => [ 'since_date', 1 ],
			'search'                  => [ 'search', [] ],
			'loglevels'               => [ 'loglevels', $object ],
			'loggers'                 => [ 'loggers', 1 ],
			'messages'                => [ 'messages', 1 ],
			'user'                    => [ 'user', 'x' ],
			'users'                   => [ 'users', 1 ],
			'initiator'               => [ 'initiator', 'nobody' ],
			'initiator array'         => [ 'initiator', [ 'wp', 'nobody' ] ],
			'initiator type'          => [ 'initiator', 1 ],
			'exclude_search'          => [ 'exclude_search', [] ],
			'exclude_loglevels'       => [ 'exclude_loglevels', 1 ],
			'exclude_loggers'         => [ 'exclude_loggers', 1 ],
			'exclude_messages'        => [ 'exclude_messages', 1 ],
			'exclude_user'            => [ 'exclude_user', 'x' ],
			'exclude_users'           => [ 'exclude_users', 1 ],
			'exclude_initiator'       => [ 'exclude_initiator', 'nobody' ],
			'exclude_initiator array' => [ 'exclude_initiator', [ 'nobody' ] ],
			'exclude_initiator type'  => [ 'exclude_initiator', 1 ],
			'type'                    => [ 'type', 'nonsense' ],
		];
	}

	/**
	 * @dataProvider provide_invalid_args
	 *
	 * @param string $name  Argument.
	 * @param mixed  $value Invalid value.
	 */
	public function test_invalid_argument_throws( $name, $value ) {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( $name === 'type' ? 'Invalid query type' : 'Invalid ' . $name );

		( new Log_Query() )->query( [ $name => $value ] );
	}

	/**
	 * @dataProvider provide_grouping
	 *
	 * @param bool $ungrouped Value of the ungrouped argument.
	 */
	public function test_paging_metadata( $ungrouped ) {
		$result = ( new Log_Query() )->query(
			[
				'posts_per_page' => 2,
				'paged'          => 2,
				'ungrouped'      => $ungrouped,
			]
		);

		$rows = $result['log_rows'];
		unset( $result['log_rows'] );

		$this->assertEquals(
			[
				'total_row_count' => 5,
				'pages_count'     => 3,
				'page_current'    => 2,
				'page_rows_from'  => 3,
				'page_rows_to'    => 4,
				'max_id'          => $this->ids['login'],
				'min_id'          => $this->ids['updated'],
				'max_date'        => $rows[0]->date,
				'log_rows_count'  => 2,
			],
			$result
		);
		$this->assertSame( [ 0, 1 ], array_keys( $rows ) );
		$this->assertSame( 'user_logged_in', $rows[0]->context_message_key );
		$this->assertSame( '5', $rows[0]->context['_user_id'] );
		$this->assertEquals( 1, $rows[0]->subsequentOccasions );
	}

	/**
	 * @dataProvider provide_grouping
	 *
	 * @param bool $ungrouped Value of the ungrouped argument.
	 */
	public function test_metadata_of_an_empty_result( $ungrouped ) {
		$result = ( new Log_Query() )->query(
			[
				'user'      => 12345,
				'ungrouped' => $ungrouped,
			]
		);

		$this->assertSame( [], $result['log_rows'] );
		$this->assertSame( 0, $result['total_row_count'] );
		$this->assertEquals( 0, $result['pages_count'] );
		$this->assertSame( 0, $result['max_id'] );
		$this->assertSame( 0, $result['min_id'] );
		$this->assertNull( $result['max_date'] );
	}

	/**
	 * @dataProvider provide_grouping
	 *
	 * @param bool $ungrouped Value of the ungrouped argument.
	 */
	public function test_skip_count_query_and_cache( $ungrouped ) {
		$args = [
			'skip_count_query' => true,
			'ungrouped'        => $ungrouped,
		];

		$first  = ( new Log_Query() )->query( $args );
		$second = ( new Log_Query() )->query( $args );

		$this->assertNull( $first['total_row_count'] );
		$this->assertNull( $first['pages_count'] );
		$this->assertArrayNotHasKey( 'cached_result', $first );
		$this->assertTrue( $second['cached_result'] );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertArrayNotHasKey( 'cached_result', ( new Log_Query() )->query( $args ), 'The cache is per user.' );
	}

	/**
	 * @return array<string,bool[]>
	 */
	public function provide_grouping() {
		return [
			'grouped'   => [ false ],
			'ungrouped' => [ true ],
		];
	}

	public function test_only_sticky() {
		$this->ids['pinned'] = $this->insert_event( 'SimpleLogger', '', time() - DAY_IN_SECONDS, [ '_sticky' => '{}' ] );

		$this->assertSame( [ 'pinned' ], $this->query_names( [ 'only_sticky' => true ] ) );
	}

	/**
	 * Pinned events come first, on top of the regular page, on both engines.
	 */
	public function test_include_sticky_puts_pinned_events_first() {
		$this->ids['pinned'] = $this->insert_event( 'SimpleLogger', '', time() - DAY_IN_SECONDS, [ '_sticky' => '{}' ] );

		$result = ( new Log_Query() )->query(
			[
				'include_sticky' => true,
				'posts_per_page' => 2,
			]
		);

		$this->assertEquals(
			[ $this->ids['pinned'], $this->ids['cron'], $this->ids['failed'] ],
			wp_list_pluck( $result['log_rows'], 'id' )
		);
		$this->assertTrue( $result['log_rows'][0]->sticky_appended );
		$this->assertObjectNotHasProperty( 'sticky_appended', $result['log_rows'][1] );

		// Pinned events do not change the paging.
		$this->assertSame( 6, $result['total_row_count'] );
		$this->assertSame( 2, $result['log_rows_count'] );
		$this->assertSame( $this->ids['cron'], $result['max_id'] );
	}

	/**
	 * The new events check asks for ungrouped events and must not get pinned ones.
	 */
	public function test_include_sticky_is_ignored_for_ungrouped_queries() {
		$this->ids['pinned'] = $this->insert_event( 'SimpleLogger', '', time() - DAY_IN_SECONDS, [ '_sticky' => '{}' ] );

		$this->assertSame(
			[ 'cron', 'failed' ],
			$this->query_names(
				[
					'include_sticky' => true,
					'ungrouped'      => true,
					'posts_per_page' => 2,
				]
			)
		);
	}

	public function test_surrounding_events() {
		$result = ( new Log_Query() )->query(
			[
				'surrounding_event_id' => $this->ids['login'],
				'surrounding_count'    => 1,
			]
		);

		$this->assertEquals(
			[ $this->ids['failed'], $this->ids['login'], $this->ids['updated'] ],
			wp_list_pluck( $result['log_rows'], 'id' )
		);
		$this->assertSame( $this->ids['login'], $result['center_event_id'] );
		$this->assertSame( 1, $result['events_before'] );
		$this->assertSame( 1, $result['events_after'] );
		$this->assertSame( 3, $result['total_row_count'] );

		$this->assertWPError( ( new Log_Query() )->query( [ 'surrounding_event_id' => 'x' ] ) );
		$this->assertWPError( ( new Log_Query() )->query( [ 'surrounding_event_id' => $this->ids['cron'] + 1000 ] ) );
	}

	/**
	 * The database's own error text must not reach the client.
	 */
	public function test_database_error_is_not_exposed() {
		global $wpdb;

		add_filter( 'simple_history/log_query_inner_where_array', static fn() => [ 'no_such_column = 1' ] );
		$wpdb->suppress_errors( true );

		foreach ( [ false, true ] as $ungrouped ) {
			$result = ( new Log_Query() )->query( [ 'ungrouped' => $ungrouped ] );

			$this->assertWPError( $result );
			$this->assertSame( 'simple_history_db_error', $result->get_error_code() );
			$this->assertStringNotContainsString( 'no_such_column', wp_json_encode( [ $result->get_error_messages(), $result->get_error_data() ] ) );
		}

		$wpdb->suppress_errors( false );
	}

	/**
	 * Run a grouped query and get its log rows and the SQL that grouped them.
	 *
	 * @return array{array<object>,string[]}
	 */
	private function get_grouped_rows_and_sql() {
		$queries = [];
		$collect = static function ( $sql ) use ( &$queries ) {
			if ( strpos( $sql, 'INNER_SQL_QUERY_STATEMENT' ) !== false ) {
				$queries[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $collect );
		$result = ( new Log_Query() )->query( [] );
		remove_filter( 'query', $collect );

		$this->assertIsArray( $result, 'The query failed.' );

		return [ $result['log_rows'], $queries ];
	}

	/**
	 * Looking up the message key of every event in the log took seconds on
	 * sites with much context, and nothing used it.
	 */
	public function test_grouped_query_does_not_read_context_of_all_events() {
		$this->skip_on_sqlite( 'events are not grouped there.' );

		[ $rows, $queries ] = $this->get_grouped_rows_and_sql();

		// A filter that leaves the clauses alone does not make the query slow.
		add_filter( 'simple_history/log_query_inner_where_array', static fn( $where ) => $where );
		wp_cache_flush();
		$queries = array_merge( $queries, $this->get_grouped_rows_and_sql()[1] );

		// One query for the rows and one for the total, each time.
		$this->assertCount( 4, $queries );

		foreach ( $queries as $sql ) {
			$this->assertStringNotContainsString( 'simple_history_contexts', $sql );
		}

		// The rows still have their message key.
		$this->assertSame(
			[ 'user_login_failed', 'user_logged_in', 'post_updated', 'post_created' ],
			array_slice( wp_list_pluck( $rows, 'context_message_key' ), 1 )
		);
	}

	/**
	 * Other plugins can filter on the message key, with or without the name of
	 * the joined table.
	 *
	 * @testWith ["contexts.value = 'post_updated'"]
	 *           ["`contexts`.`value` = 'post_updated'"]
	 *           ["value = 'post_updated'"]
	 *
	 * @param string $clause Where clause.
	 */
	public function test_where_filter_can_use_the_message_key( $clause ) {
		$this->skip_on_sqlite( 'events are not grouped there.' );

		add_filter(
			'simple_history/log_query_inner_where_array',
			static function ( $where ) use ( $clause ) {
				$where[] = $clause;

				return $where;
			}
		);

		$this->assertSame( [ 'updated' ], $this->query_names( [] ) );
	}

	/**
	 * Repeats are counted among the events that are left when another plugin
	 * has added a clause.
	 */
	public function test_where_filter_keeps_repeat_counts() {
		$this->skip_on_sqlite( 'events are not grouped there.' );

		$time = time() - 60;

		foreach ( [ 'user_login_failed', 'user_login_failed', 'user_logged_in', 'user_login_failed' ] as $index => $key ) {
			$this->insert_event( 'SimpleUserLogger', $key, $time + $index, [], [ 'occasionsID' => $key ] );
		}

		$this->assertEquals( [ 1, 1, 2 ], $this->get_repeat_counts( 3 ) );

		add_filter(
			'simple_history/log_query_inner_where_array',
			static function ( $where ) {
				$where[] = "contexts.value != 'user_logged_in'";

				return $where;
			}
		);

		$this->assertEquals( [ 3 ], $this->get_repeat_counts( 1 ) );
	}

	/**
	 * An event with its message key stored twice is still one event.
	 */
	public function test_event_with_two_message_keys_is_counted_once() {
		global $wpdb;

		$this->skip_on_sqlite( 'events are not grouped there.' );

		$wpdb->insert(
			\Simple_History\Simple_History::get_instance()->get_contexts_table_name(),
			[
				'history_id' => $this->ids['cron'],
				'key'        => '_message_key',
				'value'      => 'first',
			]
		);
		$wpdb->insert(
			\Simple_History\Simple_History::get_instance()->get_contexts_table_name(),
			[
				'history_id' => $this->ids['cron'],
				'key'        => '_message_key',
				'value'      => 'second',
			]
		);

		$this->assertEquals( [ 1 ], $this->get_repeat_counts( 1 ) );
	}

	/**
	 * A database that looks up the message key of one event at a time reads
	 * all columns used from the context table for every context row of the
	 * event. With `value` among them that is the full text of posts, and the
	 * filter took seconds.
	 */
	public function test_messages_filter_does_not_read_values_of_other_context() {
		$queries = [];
		$collect = static function ( $sql ) use ( &$queries ) {
			if ( strpos( $sql, "'post_updated'" ) !== false ) {
				$queries[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $collect );
		$names = $this->query_names( [ 'messages' => 'SimplePostLogger:post_updated' ] );
		remove_filter( 'query', $collect );

		$this->assertSame( [ 'updated' ], $names );
		$this->assertNotEmpty( $queries );

		foreach ( $queries as $sql ) {
			$this->assertStringContainsString( "message_keys.key = '_message_key'", $sql );
			$this->assertStringContainsString( "message_values.value IN ('post_updated')", $sql );
			$this->assertStringNotContainsString( 'message_keys.value', $sql );
		}
	}

	/**
	 * Only the message key counts, not other context with the same value.
	 */
	public function test_messages_filter_ignores_same_value_in_other_context() {
		$this->ids['other'] = $this->insert_event( 'SimplePostLogger', 'post_trashed', time() - 60, [ 'note' => 'post_updated' ] );

		$this->assertSame( [ 'updated' ], $this->query_names( [ 'messages' => 'SimplePostLogger:post_updated' ] ) );
		$this->assertSame( [ 'other', 'cron', 'failed', 'login', 'created' ], $this->query_names( [ 'exclude_messages' => 'SimplePostLogger:post_updated' ] ) );
	}

	/**
	 * Leaves out events that match any of the pairs, and keeps those without the key.
	 */
	public function test_exclude_context_filters() {
		$this->ids['a'] = $this->insert_event( 'SimplePostLogger', 'post_trashed', time() - 60, [ 'note' => 'a' ] );
		$this->ids['b'] = $this->insert_event( 'SimplePostLogger', 'post_trashed', time() - 50, [ 'color' => 'b' ] );

		$all = $this->query_names( [] );

		$this->assertSame(
			array_values( array_diff( $all, [ 'a' ] ) ),
			$this->query_names( [ 'exclude_context_filters' => [ 'note' => 'a' ] ] )
		);
		$this->assertSame(
			array_values( array_diff( $all, [ 'a', 'b' ] ) ),
			$this->query_names(
				[
					'exclude_context_filters' => [
						'note'  => 'a',
						'color' => 'b',
					],
				]
			)
		);
		$this->assertSame( $all, $this->query_names( [ 'exclude_context_filters' => [ 'note' => 'x' ] ] ) );
	}

	/**
	 * Same as for messages: the key is found first, and only its value is read.
	 */
	public function test_context_filter_does_not_read_values_of_other_context() {
		$this->ids['other'] = $this->insert_event( 'SimplePostLogger', 'post_trashed', time() - 60, [ 'note' => '6' ] );

		$queries = [];
		$collect = static function ( $sql ) use ( &$queries ) {
			if ( strpos( $sql, "= '_user_id'" ) !== false ) {
				$queries[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $collect );
		$names = $this->query_names( [ 'context_filters' => [ '_user_id' => '6' ] ] );
		remove_filter( 'query', $collect );

		$this->assertSame( [ 'updated' ], $names );
		$this->assertNotEmpty( $queries );

		foreach ( $queries as $sql ) {
			$this->assertStringContainsString( "context_values.value = '6'", $sql );
			$this->assertStringNotContainsString( 'c.value', $sql );
		}
	}

	/**
	 * Some hosts limit how many rows a query may join. The table view must
	 * lift that limit, like the grouped view does.
	 */
	public function test_ungrouped_query_works_with_a_low_join_limit() {
		global $wpdb;

		$this->skip_on_sqlite( 'there is no such limit there.' );

		$old_limit = $wpdb->get_var( 'SELECT @@SESSION.max_join_size' );

		$wpdb->query( 'SET SESSION max_join_size=1' );
		$wpdb->query( 'SET SESSION sql_big_selects=0' );

		try {
			$result = ( new Log_Query() )->query(
				[
					'context_filters' => [ '_user_id' => '6' ],
					'messages'        => 'SimplePostLogger:post_updated',
					'ungrouped'       => true,
				]
			);
		} finally {
			$wpdb->query( "SET SESSION max_join_size={$old_limit}" );
			$wpdb->query( 'SET SESSION sql_big_selects=1' );
		}

		$this->assertIsArray( $result, 'The query failed.' );
		$this->assertSame( 1, $result['total_row_count'] );
	}

	/**
	 * If the context can not be read, the grouped log is an error. Ungrouped
	 * rows come without context, since code that uses them does not expect an
	 * error.
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $ungrouped Ungrouped query.
	 */
	public function test_unreadable_contexts_table( $ungrouped ) {
		global $wpdb;

		$table  = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();
		$rename = static fn( $sql ) => strpos( $sql, 'SHOW TABLES' ) === false ? str_replace( $table, $table . '_missing', $sql ) : $sql;

		$wpdb->suppress_errors( true );
		add_filter( 'query', $rename );
		$result = ( new Log_Query() )->query( [ 'ungrouped' => $ungrouped ] );
		remove_filter( 'query', $rename );
		$wpdb->suppress_errors( false );

		if ( $ungrouped || \Simple_History\Log_Query::get_db_engine() === 'sqlite' ) {
			$this->assertCount( 5, $result['log_rows'] );

			return;
		}

		$this->assertWPError( $result );

		// The error was not cached.
		$this->assertCount( 5, $this->query_names( [ 'ungrouped' => $ungrouped ] ) );
	}

	/**
	 * Repeats are counted by date, whatever order the database finds the
	 * events in. Imported events can have a date that does not follow their id.
	 *
	 * The database decides per filter which table to start from, so each kind
	 * of filter is tested.
	 *
	 * @testWith [[], 80]
	 *           [{"context_filters": {"mime": "image/rare"}}, 4]
	 *           [{"messages": "SimplePostLogger:post_trashed"}, 4]
	 *           [{"exclude_messages": "SimplePostLogger:post_trashed"}, 76]
	 *           [{"messages": "SimplePostLogger:post_trashed,SimplePostLogger:post_created"}, 80]
	 *           [{"users": "7"}, 4]
	 *           [{"exclude_users": "7"}, 76]
	 *           [{"user_roles": "editor"}, 4]
	 *           [{"loggers": "SimplePostLogger"}, 80]
	 *           [{"loglevels": "debug"}, 4]
	 *           [{"exclude_search": "image/rare"}, 80]
	 *
	 * @param array<string,mixed> $args   Query arguments.
	 * @param int                 $repeats Events in each of the five groups.
	 */
	public function test_repeats_are_counted_by_date_when_ids_are_in_another_order( $args, $repeats ) {
		$this->skip_on_sqlite( 'events are not grouped there.' );
		$this->delete_all_events();

		$start = time() - DAY_IN_SECONDS;

		// Enough events for the database to start from the context table when
		// the filter only matches a few.
		for ( $i = 0; $i < 400; $i++ ) {
			$is_rare = $i % 20 === 0;

			// The ids go 0, 1, 2 and so on, the dates 0, 7, 14 with wrap-around.
			$position = ( $i * 7 ) % 400;

			$this->insert_event(
				'SimplePostLogger',
				$is_rare ? 'post_trashed' : 'post_created',
				$start + $position,
				$is_rare ? [
					'_user_id'   => '7',
					'_user_role' => 'editor',
					'mime'       => 'image/rare',
				] : [ '_user_id' => '5' ],
				[
					'level'       => $is_rare ? 'debug' : 'info',
					'occasionsID' => 'group-' . intdiv( $position, 80 ),
				]
			);
		}

		$result = ( new Log_Query() )->query( $args );

		$this->assertEquals( 5, $result['total_row_count'] );
		$this->assertSame( [ 'group-4', 'group-3', 'group-2', 'group-1', 'group-0' ], wp_list_pluck( $result['log_rows'], 'occasionsID' ) );
		$this->assertEquals( array_fill( 0, 5, $repeats ), wp_list_pluck( $result['log_rows'], 'subsequentOccasions' ) );

		$page = ( new Log_Query() )->query(
			$args + [
				'posts_per_page' => 2,
				'paged'          => 2,
			]
		);

		$this->assertEquals( 5, $page['total_row_count'] );
		$this->assertSame( [ 'group-2', 'group-1' ], wp_list_pluck( $page['log_rows'], 'occasionsID' ) );
	}

	/**
	 * The test above only fails when the database picks a bad order, which
	 * depends on its version and the size of the log. The sorting must be in a
	 * subquery with a limit, or the database is free to count before it sorts.
	 */
	public function test_events_are_sorted_before_repeats_are_counted() {
		$this->skip_on_sqlite( 'events are not grouped there.' );

		$queries = $this->get_grouped_rows_and_sql()[1];

		// One query for the rows and one for the total.
		$this->assertCount( 2, $queries );

		foreach ( $queries as $sql ) {
			$this->assertMatchesRegularExpression( '/@counter.+FROM \(\s+SELECT id, occasionsID\s.+ORDER BY date DESC, id DESC\s.+LIMIT 18446744073709551615\s+\) AS ordered_events/s', $sql );
		}
	}

	/**
	 * A search reads the text of all context, so the rows and the total must
	 * come from the same query.
	 *
	 * @testWith ["search"]
	 *           ["metadata_search"]
	 *           ["exclude_search"]
	 *
	 * @param string $name Name of the search argument.
	 */
	public function test_search_reads_the_context_once( $name ) {
		$this->skip_on_sqlite( 'rows are counted with a second query there.' );

		$queries = [];
		$collect = static function ( $sql ) use ( &$queries ) {
			if ( strpos( $sql, 'findme' ) !== false ) {
				$queries[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $collect );
		( new Log_Query() )->query(
			[
				$name       => 'findme',
				'ungrouped' => true,
			]
		);
		remove_filter( 'query', $collect );

		$this->assertCount( 1, $queries );
	}

	/**
	 * The total covers all pages, also on a page after the last one.
	 */
	public function test_search_total_on_every_page() {
		for ( $i = 0; $i < 5; $i++ ) {
			$this->insert_event( 'SimplePostLogger', 'post_created', time() - 60 + $i, [ 'note' => 'findme' ] );
		}

		foreach ( [ 1 => 2, 2 => 2, 3 => 1, 4 => 0 ] as $page => $rows ) {
			$args = [
				'metadata_search' => 'findme',
				'posts_per_page'  => 2,
				'paged'           => $page,
			];

			$result = ( new Log_Query() )->query( $args );

			$this->assertCount( $rows, $result['log_rows'], "Page {$page}" );
			$this->assertSame( 5, $result['total_row_count'], "Page {$page}" );
			$this->assertEquals( 3, $result['pages_count'], "Page {$page}" );

			$this->assertNull( ( new Log_Query() )->query( $args + [ 'skip_count_query' => true ] )['total_row_count'] );
		}

		$result = ( new Log_Query() )->query( [ 'metadata_search' => 'not in the log' ] );

		$this->assertSame( [], $result['log_rows'] );
		$this->assertSame( 0, $result['total_row_count'] );
	}

	/**
	 * @param int $number Number of rows.
	 * @return array<string> Repeat counts of the newest rows in the grouped log.
	 */
	private function get_repeat_counts( $number ) {
		return wp_list_pluck( ( new Log_Query() )->query( [ 'posts_per_page' => $number ] )['log_rows'], 'subsequentOccasions' );
	}
}
