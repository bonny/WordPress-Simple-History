<?php

require_once 'functions.php';
require_once __DIR__ . '/_action_links_trait.php';

use Simple_History\Simple_History;
use Simple_History\Helpers;

/**
 * Tests for the object history link: the "Show all events for this page"
 * item in an event's actions menu.
 *
 * Covers Post_Logger::get_object_history_link(), the default on other
 * loggers, Simple_History::get_object_history_link() and its filter, and the
 * `object_history_link` REST field.
 *
 * Run with:
 *   docker compose run --rm php-cli vendor/bin/codecept run wpunit ObjectHistoryLinkTest
 */
class ObjectHistoryLinkTest extends \Codeception\TestCase\WPTestCase {
	use ActionLinksTestTrait;

	/** @var Simple_History */
	private $sh;

	public function setUp(): void {
		parent::setUp();

		$this->sh = Simple_History::get_instance();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function test_post_event_gets_link_with_singular_label_and_post_history_url() {
		$this->logger_slug = 'SimplePostLogger';
		$post_id           = $this->factory->post->create( [ 'post_type' => 'page' ] );

		$link = $this->sh->get_object_history_link(
			$this->build_row(
				[
					'_message_key' => 'post_updated',
					'post_id'      => (string) $post_id,
					'post_type'    => 'page',
				]
			)
		);

		$this->assertIsArray( $link );
		$this->assertSame( 'Show all events for this page', $link['label'] );
		$this->assertSame( Helpers::get_post_history_url( $post_id ), $link['url'] );
		$this->assertStringContainsString( 'context=post_id:' . $post_id, $link['url'] );
	}

	public function test_deleted_post_still_gets_link_from_context() {
		$this->logger_slug = 'SimplePostLogger';

		// A post id that does not exist, as after a permanent delete.
		$link = $this->sh->get_object_history_link(
			$this->build_row(
				[
					'_message_key' => 'post_deleted',
					'post_id'      => '987654',
					'post_type'    => 'post',
				]
			)
		);

		$this->assertIsArray( $link );
		$this->assertSame( 'Show all events for this post', $link['label'] );
		$this->assertStringContainsString( 'context=post_id:987654', $link['url'] );
	}

	public function test_unregistered_post_type_falls_back_to_slug() {
		$this->logger_slug = 'SimplePostLogger';

		$link = $this->sh->get_object_history_link(
			$this->build_row(
				[
					'_message_key' => 'post_deleted',
					'post_id'      => '987654',
					'post_type'    => 'gone_cpt',
				]
			)
		);

		$this->assertSame( 'Show all events for this gone_cpt', $link['label'] );
	}

	public function test_post_event_without_post_id_gets_no_link() {
		$this->logger_slug = 'SimplePostLogger';

		$link = $this->sh->get_object_history_link(
			$this->build_row(
				[
					'_message_key' => 'post_updated',
					'post_type'    => 'post',
				]
			)
		);

		$this->assertNull( $link );
	}

	public function test_other_logger_gets_no_link_even_with_post_id() {
		$this->logger_slug = 'SimpleUserLogger';

		$link = $this->sh->get_object_history_link(
			$this->build_row(
				[
					'_message_key' => 'user_updated_profile',
					'post_id'      => '1',
				]
			)
		);

		$this->assertNull( $link );
	}

	public function test_filter_can_add_and_malformed_result_is_dropped() {
		$this->logger_slug = 'SimpleUserLogger';
		$row               = $this->build_row( [ '_message_key' => 'user_updated_profile' ] );

		$add = function () {
			return [
				'url'   => 'https://example.org/wp-admin/admin.php?page=x',
				'label' => 'Show all events for this user',
			];
		};
		add_filter( 'simple_history/get_object_history_link', $add );
		$this->assertSame( 'Show all events for this user', $this->sh->get_object_history_link( $row )['label'] );
		remove_filter( 'simple_history/get_object_history_link', $add );

		$malformed = function () {
			return [ 'url' => '' ];
		};
		add_filter( 'simple_history/get_object_history_link', $malformed );
		$this->assertNull( $this->sh->get_object_history_link( $row ) );
		remove_filter( 'simple_history/get_object_history_link', $malformed );
	}

	public function test_rest_field_is_set_for_post_events_and_null_for_others() {
		$post_id = $this->factory->post->create( [ 'post_type' => 'page' ] );

		SimpleLogger()->info( 'Not about a post' );
		$this->sh->get_instantiated_logger_by_slug( 'SimplePostLogger' )->info_message(
			'post_updated',
			[
				'post_id'    => $post_id,
				'post_type'  => 'page',
				'post_title' => 'Test page',
			]
		);

		$request = new WP_REST_Request( 'GET', '/simple-history/v1/events' );
		$request->set_param( 'per_page', 10 );
		$request->set_param( '_fields', 'id,logger,context,object_history_link' );
		$data = rest_get_server()->dispatch( $request )->get_data();

		$post_event  = null;
		$other_event = null;

		foreach ( $data as $event ) {
			if ( $event['logger'] === 'SimplePostLogger' && (int) ( $event['context']['post_id'] ?? 0 ) === $post_id && ! $post_event ) {
				$post_event = $event;
			}

			if ( $event['logger'] === 'SimpleLogger' && ! $other_event ) {
				$other_event = $event;
			}
		}

		$this->assertNotNull( $post_event, 'Post event found in REST response' );
		$this->assertSame( 'Show all events for this page', $post_event['object_history_link']['label'] );
		$this->assertStringContainsString( 'context=post_id:' . $post_id, $post_event['object_history_link']['url'] );

		$this->assertNotNull( $other_event, 'Non-post event found in REST response' );
		$this->assertArrayHasKey( 'object_history_link', $other_event );
		$this->assertNull( $other_event['object_history_link'] );
	}
}
