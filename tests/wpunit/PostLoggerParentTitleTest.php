<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Log_Query;
use Simple_History\Loggers\Post_Logger;
use function Simple_History\tests\get_latest_row;
use function Simple_History\tests\get_latest_context;

/**
 * Post_Logger names the parent of child posts in hierarchical post types.
 *
 * Sites often have many child pages with the same title, like a "Bilder"
 * page under every accommodation. The events for those pages read the same
 * unless the parent is named: `Updated page "Bilder" (in "Villa Solsidan")`.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit PostLoggerParentTitleTest
 */
class PostLoggerParentTitleTest extends \Codeception\TestCase\WPTestCase {
	/** @var Simple_History */
	private $sh;

	/** @var Post_Logger */
	private $logger;

	public function setUp(): void {
		parent::setUp();

		$this->sh     = Simple_History::get_instance();
		$this->logger = $this->sh->get_instantiated_logger_by_slug( 'SimplePostLogger' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		// Log changes made outside wp-admin, the way WP-CLI does.
		add_filter( 'simple_history/is_wp_cli', '__return_true' );
	}

	public function tearDown(): void {
		remove_all_filters( 'simple_history/is_wp_cli' );
		parent::tearDown();
	}

	public function test_child_page_update_stores_and_shows_parent_title() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa Solsidan' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $child_id, 'post_content' => 'New pictures.' ] );

		$context = $this->get_latest_context_map();

		$this->assertSame( 'post_updated', $context['_message_key'] );
		$this->assertSame( (string) $parent_id, $context['post_parent_id'] );
		$this->assertSame( 'Villa Solsidan', $context['post_parent_title'] );

		$this->assertSame(
			'Updated page "Bilder" (in "Villa Solsidan")',
			wp_strip_all_tags( $this->render_latest_row() )
		);
	}

	public function test_child_page_message_keeps_the_edit_link() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa Solsidan' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $child_id, 'post_content' => 'New pictures.' ] );

		$output = $this->render_latest_row();

		$this->assertStringContainsString( 'post.php?post=' . $child_id, $output, 'Title still links to the child page' );
		$this->assertStringContainsString( '</a> (in "Villa Solsidan")', $output, 'Parent is plain text after the link' );
	}

	public function test_child_page_trash_and_delete_show_parent_title() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Stuga Havsbris' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_trash_post( $child_id );

		$this->assertSame(
			'Moved page "Bilder" (in "Stuga Havsbris") to the trash',
			wp_strip_all_tags( $this->render_latest_row() )
		);

		// Untrashing also logs a status change after the restore, so look up
		// the restore event by its message key.
		wp_untrash_post( $child_id );

		$this->assertSame(
			'Restored page "Bilder" (in "Stuga Havsbris") from trash',
			wp_strip_all_tags( $this->render_latest_event_with_key( 'post_restored' ) )
		);

		wp_delete_post( $child_id, true );

		$this->assertSame(
			'Deleted page "Bilder" (in "Stuga Havsbris")',
			wp_strip_all_tags( $this->render_latest_row() )
		);
	}

	public function test_parent_title_is_escaped() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa <b>Solsidan</b>' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $child_id, 'post_content' => 'New pictures.' ] );

		$output = $this->render_latest_row();

		$this->assertStringNotContainsString( '<b>', $output );
		$this->assertStringContainsString( '&lt;b&gt;Solsidan&lt;/b&gt;', $output );
	}

	public function test_top_level_page_is_unchanged() {
		$page_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa Solsidan' ] );

		wp_update_post( [ 'ID' => $page_id, 'post_content' => 'New text.' ] );

		$context = $this->get_latest_context_map();

		$this->assertSame( 'post_updated', $context['_message_key'] );
		$this->assertArrayNotHasKey( 'post_parent_id', $context );
		$this->assertArrayNotHasKey( 'post_parent_title', $context );

		$this->assertSame( 'Updated page "Villa Solsidan"', wp_strip_all_tags( $this->render_latest_row() ) );
	}

	public function test_old_event_without_parent_key_renders_as_before() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa Solsidan' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		// An event logged before the parent was stored: same page, no parent keys.
		$row = (object) [
			'logger'  => 'SimplePostLogger',
			'message' => $this->logger->get_info()['messages']['post_updated'],
			'context' => [
				'_message_key' => 'post_updated',
				'post_id'      => (string) $child_id,
				'post_type'    => 'page',
				'post_title'   => 'Bilder',
			],
		];

		$output = $this->logger->get_log_row_plain_text_output( $row );

		$this->assertSame( 'Updated page "Bilder"', wp_strip_all_tags( $output ) );
		$this->assertStringContainsString( 'post.php?post=' . $child_id, $output );

		// Deleted post: the stored message is used as is.
		$row->context['_message_key'] = 'post_deleted';
		$row->context['post_id']      = '999999';
		$row->message                 = $this->logger->get_info()['messages']['post_deleted'];

		$this->assertSame( 'Deleted page "Bilder"', $this->logger->get_log_row_plain_text_output( $row ) );
	}

	public function test_non_hierarchical_post_type_is_unaffected() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'post', 'post_title' => 'Some post' ] );
		$post_id   = $this->factory->post->create(
			[
				'post_type'   => 'post',
				'post_title'  => 'Post with a parent',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $post_id, 'post_content' => 'New text.' ] );

		$context = $this->get_latest_context_map();

		$this->assertSame( 'post_updated', $context['_message_key'] );
		$this->assertArrayNotHasKey( 'post_parent_title', $context );
		$this->assertSame( 'Updated post "Post with a parent"', wp_strip_all_tags( $this->render_latest_row() ) );
	}

	public function test_search_for_parent_title_finds_child_page_event() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Villa Zanzibarsidan' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $child_id, 'post_content' => 'New pictures.' ] );

		$results = ( new Log_Query() )->query(
			[
				'search'         => 'Zanzibarsidan',
				'posts_per_page' => 10,
			]
		);

		$found_child_event = false;

		foreach ( $results['log_rows'] as $log_row ) {
			if ( (int) ( $log_row->context['post_id'] ?? 0 ) === $child_id ) {
				$found_child_event = true;
			}
		}

		$this->assertTrue( $found_child_event, 'Searching for the parent title finds the child page event' );
	}

	/**
	 * Render the latest event that has the given message key.
	 *
	 * @param string $message_key Message key.
	 * @return string
	 */
	private function render_latest_event_with_key( $message_key ) {
		global $wpdb;

		$events_table   = $this->sh->get_events_table_name();
		$contexts_table = $this->sh->get_contexts_table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT h.* FROM {$events_table} AS h
				INNER JOIN {$contexts_table} AS c ON c.history_id = h.id AND c.key = '_message_key' AND c.value = %s
				ORDER BY h.id DESC LIMIT 1",
				$message_key
			)
		);

		$context_rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT `key`, value FROM {$contexts_table} WHERE history_id = %d", $row->id ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$row->context = array_column( $context_rows, 'value', 'key' );

		return $this->logger->get_log_row_plain_text_output( $row );
	}

	/**
	 * Latest event's context as a key => value map.
	 *
	 * @return array<string,string>
	 */
	private function get_latest_context_map() {
		return array_column( get_latest_context(), 'value', 'key' );
	}

	/**
	 * Render the latest event the way the log does.
	 *
	 * @return string
	 */
	private function render_latest_row() {
		$row = (object) get_latest_row();

		$row->context = $this->get_latest_context_map();

		return $this->logger->get_log_row_plain_text_output( $row );
	}
}
