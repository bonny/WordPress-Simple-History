<?php

require_once 'functions.php';

use Simple_History\Simple_History;

/**
 * Role changes made through the REST users endpoint.
 *
 * Issue 372: the REST users controller clears all roles with set_role( false )
 * inside wp_insert_user() / wp_update_user() and adds the requested roles
 * afterwards. The user logger logged the clearing step, so a created user had
 * an empty role and a role change was logged as "to false" plus a profile edit
 * with only the removed role.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit UserLoggerRestRolesTest
 */
class UserLoggerRestRolesTest extends \Codeception\TestCase\WPTestCase {
	/** @var Simple_History */
	private $sh;

	/** @var int */
	private $admin_user_id;

	public function setUp(): void {
		parent::setUp();

		$this->sh = Simple_History::get_instance();

		$this->admin_user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_user_id );

		// rest_do_request() does not define REST_REQUEST in tests.
		add_filter( 'simple_history/is_rest_request', '__return_true' );
	}

	public function tearDown(): void {
		remove_all_filters( 'simple_history/is_rest_request' );
		parent::tearDown();
	}

	public function test_rest_create_user_logs_requested_role() {
		$max_id = $this->get_max_event_id();

		$request = new WP_REST_Request( 'POST', '/wp/v2/users' );
		$request->set_param( 'username', 'rest372create' );
		$request->set_param( 'email', 'rest372create@example.com' );
		$request->set_param( 'password', 'Rest-372-' . wp_generate_password( 8, false ) );
		$request->set_param( 'roles', array( 'author' ) );
		$response = rest_do_request( $request );

		$this->assertEquals( 201, $response->get_status(), 'REST user create should succeed' );

		$events = $this->get_user_events_since( $max_id );

		$this->assertCount( 1, $events, 'REST user create must log exactly one event' );
		$this->assertEquals( 'user_created', $events[0]['context']['_message_key'] );
		$this->assertEquals( 'author', $events[0]['context']['created_user_role'] );
	}

	public function test_rest_update_roles_logs_added_and_removed_role() {
		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		$request = new WP_REST_Request( 'POST', "/wp/v2/users/{$user_id}" );
		$request->set_param( 'roles', array( 'editor' ) );
		$response = rest_do_request( $request );

		$this->assertEquals( 200, $response->get_status(), 'REST role update should succeed' );
		$this->assertEquals( array( 'editor' ), get_userdata( $user_id )->roles );

		$events = $this->get_user_events_since( $max_id );

		$this->assertCount( 1, $events, 'REST role update must log exactly one event' );

		$context = $events[0]['context'];

		$this->assertEquals( 'user_updated_profile', $context['_message_key'] );
		$this->assertEquals( 'editor', $context['user_added_roles'] );
		$this->assertEquals( 'author', $context['user_removed_roles'] );
	}

	public function test_rest_update_with_same_role_logs_nothing() {
		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		$request = new WP_REST_Request( 'POST', "/wp/v2/users/{$user_id}" );
		$request->set_param( 'roles', array( 'author' ) );
		$response = rest_do_request( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertCount( 0, $this->get_user_events_since( $max_id ), 'Sending the current role again is not a change' );
	}

	public function test_rest_update_without_roles_logs_no_role_event() {
		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		$request = new WP_REST_Request( 'POST', "/wp/v2/users/{$user_id}" );
		$request->set_param( 'first_name', 'Restfirst' );
		$response = rest_do_request( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( array( 'author' ), get_userdata( $user_id )->roles );

		$events = $this->get_user_events_since( $max_id );

		$this->assertCount( 1, $events, 'REST profile update must log exactly one event' );

		$context = $events[0]['context'];

		$this->assertEquals( 'user_updated_profile', $context['_message_key'] );
		$this->assertEquals( 'Restfirst', $context['user_new_first_name'] );
		$this->assertArrayNotHasKey( 'user_added_roles', $context );
		$this->assertArrayNotHasKey( 'user_removed_roles', $context );
	}

	public function test_admin_users_screen_role_change_still_logs() {
		remove_all_filters( 'simple_history/is_rest_request' );
		set_current_screen( 'users' );

		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		$user = new WP_User( $user_id );
		$user->set_role( 'editor' );

		$events = $this->get_user_events_since( $max_id );

		set_current_screen( 'front' );

		$this->assertCount( 1, $events );

		$context = $events[0]['context'];

		$this->assertEquals( 'user_role_updated', $context['_message_key'] );
		$this->assertEquals( 'editor', $context['new_role'] );
		$this->assertEquals( 'author', $context['old_role'] );
	}

	public function test_admin_users_screen_no_role_still_logs() {
		remove_all_filters( 'simple_history/is_rest_request' );
		set_current_screen( 'users' );

		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		// "No role for this site" on the users screen.
		$user = new WP_User( $user_id );
		$user->set_role( '' );

		$events = $this->get_user_events_since( $max_id );

		set_current_screen( 'front' );

		$this->assertCount( 1, $events );
		$this->assertEquals( 'user_role_updated', $events[0]['context']['_message_key'] );
		$this->assertEquals( 'author', $events[0]['context']['old_role'] );
	}

	public function test_admin_profile_screen_role_change_still_logs() {
		remove_all_filters( 'simple_history/is_rest_request' );
		set_current_screen( 'user-edit' );

		$user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$max_id  = $this->get_max_event_id();

		wp_update_user(
			array(
				'ID'   => $user_id,
				'role' => 'editor',
			)
		);

		$events = $this->get_user_events_since( $max_id );

		set_current_screen( 'front' );

		$this->assertCount( 1, $events );

		$context = $events[0]['context'];

		$this->assertEquals( 'user_updated_profile', $context['_message_key'] );
		$this->assertEquals( 'editor', $context['user_added_roles'] );
		$this->assertEquals( 'author', $context['user_removed_roles'] );
	}

	public function test_admin_create_user_logs_role() {
		remove_all_filters( 'simple_history/is_rest_request' );

		$max_id = $this->get_max_event_id();

		wp_insert_user(
			array(
				'user_login' => 'admin372create',
				'user_email' => 'admin372create@example.com',
				'user_pass'  => 'Admin-372-' . wp_generate_password( 8, false ),
				'role'       => 'editor',
			)
		);

		$events = $this->get_user_events_since( $max_id );

		$this->assertCount( 1, $events );
		$this->assertEquals( 'user_created', $events[0]['context']['_message_key'] );
		$this->assertEquals( 'editor', $events[0]['context']['created_user_role'] );
	}

	public function test_rest_create_user_without_roles_leaves_out_role_in_message() {
		$max_id = $this->get_max_event_id();

		$request = new WP_REST_Request( 'POST', '/wp/v2/users' );
		$request->set_param( 'username', 'rest372norole' );
		$request->set_param( 'email', 'rest372norole@example.com' );
		$request->set_param( 'password', 'Rest-372-' . wp_generate_password( 8, false ) );
		$request->set_param( 'roles', array() );
		$response = rest_do_request( $request );

		$this->assertEquals( 201, $response->get_status(), 'REST user create should succeed' );
		$this->assertSame( array(), get_userdata( $response->get_data()['id'] )->roles );

		$events = $this->get_user_events_since( $max_id );

		$this->assertCount( 1, $events, 'REST user create must log exactly one event' );

		$context = $events[0]['context'];

		$this->assertEquals( 'user_created', $context['_message_key'] );
		$this->assertSame( '', $context['created_user_role'] );

		$logger = $this->sh->get_instantiated_logger_by_slug( 'SimpleUserLogger' );
		$row    = (object) [
			'message' => $logger->get_info()['messages']['user_created'],
			'context' => $context,
		];

		$this->assertSame(
			'Created user rest372norole (rest372norole@example.com)',
			wp_strip_all_tags( $logger->get_log_row_plain_text_output( $row ) )
		);

		// The same once the user is gone and the message has no link.
		wp_delete_user( $response->get_data()['id'] );

		$this->assertSame(
			'Created user rest372norole (rest372norole@example.com)',
			wp_strip_all_tags( $logger->get_log_row_plain_text_output( $row ) )
		);
	}

	private function get_max_event_id(): int {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT MAX(id) FROM {$this->sh->get_events_table_name()}" );
	}

	/**
	 * User logger events newer than an event ID, oldest first, with context as key => value.
	 *
	 * @param int $max_id Event ID to start after.
	 * @return array<int,array{id:int,context:array<string,string>}>
	 */
	private function get_user_events_since( int $max_id ): array {
		global $wpdb;

		$events_table  = $this->sh->get_events_table_name();
		$context_table = $this->sh->get_contexts_table_name();

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$events_table} WHERE logger = %s AND id > %d ORDER BY id ASC",
				'SimpleUserLogger',
				$max_id
			)
		);

		$events = array();

		foreach ( $ids as $id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT `key`, value FROM {$context_table} WHERE history_id = %d",
					$id
				),
				ARRAY_A
			);

			$events[] = array(
				'id'      => (int) $id,
				'context' => wp_list_pluck( $rows, 'value', 'key' ),
			);
		}

		return $events;
	}
}
