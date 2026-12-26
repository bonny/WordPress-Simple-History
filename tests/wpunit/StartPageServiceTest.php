<?php

use Simple_History\Helpers;
use Simple_History\Services\Start_Page_Service;
use Simple_History\Simple_History;

/**
 * Issue 399: per-user, experimental option to open the event log after login.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit StartPageServiceTest
 */
class StartPageServiceTest extends \Codeception\TestCase\WPTestCase {
	/** @var Start_Page_Service */
	private $service;

	/** @var int */
	private $admin_id;

	/** @var int */
	private $subscriber_id;

	public function setUp(): void {
		parent::setUp();

		$this->service       = new Start_Page_Service( Simple_History::get_instance() );
		$this->admin_id      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		add_filter( 'simple_history/experimental_features_enabled', '__return_true', 99 );
	}

	/**
	 * Turn experimental features off for the rest of the test.
	 */
	private function experimental_off() {
		remove_filter( 'simple_history/experimental_features_enabled', '__return_true', 99 );
		add_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );
	}

	public function tearDown(): void {
		$_POST = array();
		remove_filter( 'simple_history/experimental_features_enabled', '__return_true', 99 );
		remove_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );
		parent::tearDown();
	}

	/**
	 * Run the login_redirect callback as wp-login.php would with no redirect_to.
	 *
	 * @param int    $user_id   User logging in.
	 * @param string $requested Requested redirect_to.
	 * @return string
	 */
	private function redirect_for( $user_id, $requested = '' ) {
		$redirect_to = $requested === '' ? admin_url() : $requested;

		return $this->service->maybe_redirect_to_history( $redirect_to, $requested, get_userdata( $user_id ) );
	}

	public function test_checkbox_is_saved_and_cleared() {
		wp_set_current_user( $this->admin_id );

		$_POST[ Start_Page_Service::FIELD_NAME ] = '1';
		$this->service->save_profile_field( $this->admin_id );
		$this->assertTrue( Start_Page_Service::user_has_opted_in( $this->admin_id ) );

		unset( $_POST[ Start_Page_Service::FIELD_NAME ] );
		$this->service->save_profile_field( $this->admin_id );
		$this->assertFalse( Start_Page_Service::user_has_opted_in( $this->admin_id ) );
	}

	public function test_checkbox_not_saved_for_user_that_cannot_be_edited() {
		wp_set_current_user( $this->subscriber_id );

		$_POST[ Start_Page_Service::FIELD_NAME ] = '1';
		$this->service->save_profile_field( $this->admin_id );

		$this->assertFalse( Start_Page_Service::user_has_opted_in( $this->admin_id ) );
	}

	public function test_profile_field_shown_on_own_profile_only() {
		wp_set_current_user( $this->admin_id );

		ob_start();
		$this->service->output_profile_field( get_userdata( $this->admin_id ) );
		$own = ob_get_clean();

		$this->assertStringContainsString( 'Use Simple History as my start page', $own );
		$this->assertStringContainsString( 'name="' . Start_Page_Service::FIELD_NAME . '"', $own );

		$other_admin = $this->factory->user->create( array( 'role' => 'administrator' ) );

		ob_start();
		$this->service->output_profile_field( get_userdata( $other_admin ) );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_no_hooks_when_experimental_off() {
		$this->experimental_off();

		$service = new Start_Page_Service( Simple_History::get_instance() );
		$service->loaded();

		$this->assertFalse( has_action( 'personal_options', [ $service, 'output_profile_field' ] ) );
		$this->assertFalse( has_action( 'personal_options_update', [ $service, 'save_profile_field' ] ) );
		$this->assertFalse( has_filter( 'login_redirect', [ $service, 'maybe_redirect_to_history' ] ) );
		$this->assertFalse( has_action( 'admin_bar_menu', [ $service, 'maybe_link_site_name_to_history' ] ) );
	}

	public function test_hooks_added_when_experimental_on() {
		$service = new Start_Page_Service( Simple_History::get_instance() );
		$service->loaded();

		$this->assertSame( 10, has_action( 'personal_options', [ $service, 'output_profile_field' ] ) );
		$this->assertSame( 10, has_action( 'personal_options_update', [ $service, 'save_profile_field' ] ) );
		$this->assertSame( 10, has_filter( 'login_redirect', [ $service, 'maybe_redirect_to_history' ] ) );
		$this->assertSame( 100, has_action( 'admin_bar_menu', [ $service, 'maybe_link_site_name_to_history' ] ) );

		remove_action( 'admin_bar_menu', [ $service, 'maybe_link_site_name_to_history' ], 100 );
		remove_action( 'personal_options', [ $service, 'output_profile_field' ] );
		remove_action( 'personal_options_update', [ $service, 'save_profile_field' ] );
		remove_filter( 'login_redirect', [ $service, 'maybe_redirect_to_history' ], 10 );
	}

	public function test_redirects_to_history_when_opted_in() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );

		$this->assertSame( Helpers::get_history_admin_url(), $this->redirect_for( $this->admin_id ) );
	}

	public function test_redirects_when_dashboard_was_requested() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );

		// Visiting /wp-admin/ while logged out sends redirect_to=<admin url> to the login form.
		$this->assertSame( Helpers::get_history_admin_url(), $this->redirect_for( $this->admin_id, admin_url() ) );
	}

	public function test_redirect_follows_menu_location() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );
		update_option( 'simple_history_menu_page_location', 'inside_tools' );

		$redirect = $this->redirect_for( $this->admin_id );

		delete_option( 'simple_history_menu_page_location' );

		$this->assertSame( admin_url( 'tools.php?page=' . Simple_History::MENU_PAGE_SLUG ), $redirect );
	}

	public function test_no_redirect_when_not_opted_in() {
		$this->assertSame( admin_url(), $this->redirect_for( $this->admin_id ) );
	}

	public function test_no_redirect_without_capability() {
		update_user_meta( $this->subscriber_id, Start_Page_Service::USER_META_KEY, '1' );

		$this->assertSame( admin_url(), $this->redirect_for( $this->subscriber_id ) );
	}

	public function test_no_redirect_when_other_page_requested() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );

		$requested = admin_url( 'edit.php?post_type=page' );
		$this->assertSame( $requested, $this->redirect_for( $this->admin_id, $requested ) );

		$front = home_url( '/some-page/' );
		$this->assertSame( $front, $this->redirect_for( $this->admin_id, $front ) );
	}

	public function test_no_redirect_for_login_error() {
		$error = new WP_Error( 'incorrect_password', 'Nope' );

		$this->assertSame( admin_url(), $this->service->maybe_redirect_to_history( admin_url(), '', $error ) );
	}

	/**
	 * Build the toolbar's site name menu as WordPress does, then run our callback.
	 *
	 * @param int $user_id User viewing the page.
	 * @return \WP_Admin_Bar
	 */
	private function admin_bar_for( $user_id ) {
		wp_set_current_user( $user_id );

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$wp_admin_bar = new \WP_Admin_Bar();
		$wp_admin_bar->initialize();

		wp_admin_bar_site_menu( $wp_admin_bar );
		$this->service->maybe_link_site_name_to_history( $wp_admin_bar );

		return $wp_admin_bar;
	}

	public function test_front_end_site_name_links_to_history_when_opted_in() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );

		$wp_admin_bar = $this->admin_bar_for( $this->admin_id );

		$this->assertSame( Helpers::get_history_admin_url(), $wp_admin_bar->get_node( 'site-name' )->href );
		$this->assertSame( admin_url(), $wp_admin_bar->get_node( 'dashboard' )->href, 'The Dashboard item still goes to the Dashboard' );
	}

	public function test_front_end_site_name_unchanged_when_not_opted_in() {
		$wp_admin_bar = $this->admin_bar_for( $this->admin_id );

		$this->assertSame( admin_url(), $wp_admin_bar->get_node( 'site-name' )->href );
	}

	public function test_front_end_site_name_unchanged_without_capability() {
		update_user_meta( $this->subscriber_id, Start_Page_Service::USER_META_KEY, '1' );

		// Subscribers see the toolbar on the front end too, and the site name goes to their profile area.
		$wp_admin_bar = $this->admin_bar_for( $this->subscriber_id );

		$this->assertNotSame( Helpers::get_history_admin_url(), $wp_admin_bar->get_node( 'site-name' )->href );
	}

	public function test_admin_site_name_unchanged_when_opted_in() {
		update_user_meta( $this->admin_id, Start_Page_Service::USER_META_KEY, '1' );
		set_current_screen( 'dashboard' );

		$wp_admin_bar = $this->admin_bar_for( $this->admin_id );

		set_current_screen( 'front' );

		$this->assertSame( home_url( '/' ), $wp_admin_bar->get_node( 'site-name' )->href );
	}
}
