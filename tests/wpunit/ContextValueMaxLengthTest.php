<?php

use Simple_History\Log_Query;
use Simple_History\WP_REST_Events_Controller;

/**
 * Issue 435: requests that only show the message, the user and the IP
 * addresses get events without long context values, like full post content.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit ContextValueMaxLengthTest
 */
class ContextValueMaxLengthTest extends \Codeception\TestCase\WPTestCase {
	private $events_endpoint = '/simple-history/v1/events';

	/** @var string */
	private $long_value;

	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		$this->long_value = str_repeat( 'a', WP_REST_Events_Controller::SHORT_CONTEXT_VALUE_MAX_LENGTH + 1 );

		\SimpleLogger()->info(
			'Short is {short_value}, long is {long_value}',
			[
				'short_value' => 'kept',
				'long_value'  => $this->long_value,
			]
		);
	}

	/**
	 * The newest event, from a Log_Query with the given extra arguments.
	 *
	 * @param array $args Extra query arguments.
	 * @return object
	 */
	private function query_newest_event( $args = [] ) {
		$result = ( new Log_Query() )->query( [ 'posts_per_page' => 1 ] + $args );

		return $result['log_rows'][0];
	}

	/**
	 * The newest event from the REST API, with the given `_fields`.
	 *
	 * @param string $fields Comma-separated field list.
	 * @return array
	 */
	private function rest_newest_event( $fields ) {
		$request = new WP_REST_Request( 'GET', $this->events_endpoint );
		$request->set_param( 'per_page', 1 );
		$request->set_param( '_fields', $fields );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );

		return rest_get_server()->response_to_data( $response, false )[0];
	}

	public function test_log_query_loads_all_values_by_default() {
		$event = $this->query_newest_event();

		$this->assertSame( 'kept', $event->context['short_value'] );
		$this->assertSame( $this->long_value, $event->context['long_value'] );
	}

	public function test_log_query_leaves_out_values_over_the_limit() {
		$event = $this->query_newest_event( [ 'context_value_max_length' => WP_REST_Events_Controller::SHORT_CONTEXT_VALUE_MAX_LENGTH ] );

		$this->assertSame( 'kept', $event->context['short_value'] );
		$this->assertArrayNotHasKey( 'long_value', $event->context );
		$this->assertArrayHasKey( '_user_id', $event->context, 'Short internal keys are still loaded' );
	}

	public function test_log_query_loads_long_note_over_the_limit() {
		global $wpdb;

		$event_id = $this->query_newest_event()->id;
		$long_note = wp_json_encode( [ 'text' => $this->long_value ] );

		$wpdb->insert(
			\Simple_History\Simple_History::get_instance()->get_contexts_table_name(),
			[
				'history_id' => $event_id,
				'key'        => '_annotation',
				'value'      => $long_note,
			]
		);

		wp_cache_flush();

		$event = ( new Log_Query() )->query(
			[
				'posts_per_page'           => 1,
				'context_value_max_length' => WP_REST_Events_Controller::SHORT_CONTEXT_VALUE_MAX_LENGTH,
			]
		)['log_rows'][0];

		$this->assertArrayNotHasKey( 'long_value', $event->context );
		$this->assertSame( $long_note, $event->context['_annotation'], 'A note past the limit is still loaded' );
	}

	public function test_rest_short_fields_leave_out_long_values() {
		// The message shows whether the long value was loaded: without it, its
		// placeholder stays as it is. Short values still fill theirs.
		$event = $this->rest_newest_event( 'id,message,initiator,initiator_data,ip_addresses' );

		$this->assertSame( 'Short is kept, long is {long_value}', $event['message'] );
	}

	public function test_rest_context_field_loads_long_values() {
		$event = $this->rest_newest_event( 'id,message,context' );

		$this->assertSame( $this->long_value, $event['context']['long_value'] );
		$this->assertStringContainsString( $this->long_value, $event['message'] );
	}

	public function test_rest_details_field_loads_long_values() {
		$event = $this->rest_newest_event( 'id,message,details_data' );

		$this->assertStringContainsString( $this->long_value, $event['message'] );
	}

	public function test_rest_without_fields_loads_long_values() {
		$request = new WP_REST_Request( 'GET', $this->events_endpoint );
		$request->set_param( 'per_page', 1 );

		$event = rest_get_server()->response_to_data( rest_do_request( $request ), false )[0];

		$this->assertSame( $this->long_value, $event['context']['long_value'] );
	}
}
