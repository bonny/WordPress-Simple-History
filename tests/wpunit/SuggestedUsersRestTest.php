<?php

/**
 * GET /simple-history/v1/suggested-users, the users the user filter lists
 * before anything is searched for.
 */
class SuggestedUsersRestTest extends \Codeception\TestCase\WPTestCase {
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
		delete_transient( 'sh_most_active_user_ids' );
	}

	private function log_as( $user_id, $count ) {
		wp_set_current_user( $user_id );

		for ( $i = 0; $i < $count; $i++ ) {
			SimpleLogger()->info( "Event {$i}" );
		}
	}

	private function request( $path = '/simple-history/v1/suggested-users', $params = [] ) {
		$request = new WP_REST_Request( 'GET', $path );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	public function test_current_user_first_then_most_active() {
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$quiet  = self::factory()->user->create( [ 'role' => 'editor' ] );
		$active = self::factory()->user->create( [ 'role' => 'editor' ] );

		$this->log_as( $quiet, 60 );
		$this->log_as( $active, 80 );
		wp_set_current_user( $admin );

		$response = $this->request();
		$ids      = array_map( 'intval', wp_list_pluck( $response->get_data(), 'ID' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ $admin, $active, $quiet ], array_slice( $ids, 0, 3 ) );
		$this->assertLessThanOrEqual( 5, count( $ids ) );
		$this->assertNotEmpty( $response->get_data()[0]->avatar_url );
	}

	public function test_no_avatars_when_turned_off() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'show_avatars', '0' );

		$this->assertSame( '', $this->request()->get_data()[0]->avatar_url );
	}

	public function test_needs_list_users() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( 403, $this->request()->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request()->get_status() );
	}

	public function test_deleted_user_is_not_suggested() {
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$gone  = self::factory()->user->create( [ 'role' => 'editor' ] );

		$this->log_as( $gone, 50 );
		wp_set_current_user( $admin );
		$this->request();
		// The ids are cached now.
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $gone );

		$ids = array_map( 'intval', wp_list_pluck( $this->request()->get_data(), 'ID' ) );
		$this->assertNotContains( $gone, $ids );
	}
}
