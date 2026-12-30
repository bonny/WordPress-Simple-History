<?php

/**
 * GET /simple-history/v1/search-options, what the event log can be filtered by.
 */
class SearchOptionsRestTest extends \Codeception\TestCase\WPTestCase {
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	private function has_other_users() {
		$request = new WP_REST_Request( 'GET', '/simple-history/v1/search-options' );

		return rest_get_server()->dispatch( $request )->get_data()['has_other_users'];
	}

	public function test_has_other_users() {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );

		foreach ( get_users( [ 'exclude' => [ $admin ], 'fields' => 'ID' ] ) as $user_id ) {
			wp_delete_user( (int) $user_id );
		}

		$this->assertFalse( $this->has_other_users() );

		self::factory()->user->create( [ 'role' => 'editor' ] );

		$this->assertTrue( $this->has_other_users() );
	}
}
