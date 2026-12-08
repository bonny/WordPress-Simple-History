<?php

require_once 'functions.php';

use Simple_History\Simple_History;
use Simple_History\Log_Query;
use Simple_History\Loggers\Post_Logger;
use function Simple_History\tests\get_latest_row;
use function Simple_History\tests\get_latest_context;

/**
 * Post_Logger stores the parent of child posts in hierarchical post types.
 *
 * Sites often have many child pages with the same title, like a "Bilder"
 * page under every accommodation. The parent's id and title are stored in the
 * context (the message is unchanged), and a search for the parent's title
 * finds the child page events.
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

	public function test_child_page_update_stores_parent_and_keeps_message() {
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

		// The parent is stored only; the message reads as for any page.
		$output = $this->render_latest_row();

		$this->assertSame( 'Updated page "Bilder"', wp_strip_all_tags( $output ) );
		$this->assertStringContainsString( 'post.php?post=' . $child_id, $output );
	}

	public function test_child_page_trash_restore_and_delete_store_parent() {
		$parent_id = $this->factory->post->create( [ 'post_type' => 'page', 'post_title' => 'Stuga Havsbris' ] );
		$child_id  = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_trash_post( $child_id );

		$this->assertSame( 'Stuga Havsbris', $this->get_latest_context_map()['post_parent_title'] );
		$this->assertSame( 'Moved page "Bilder" to the trash', wp_strip_all_tags( $this->render_latest_row() ) );

		// Untrashing also logs a status change after the restore, so look up
		// the restore event by its message key.
		wp_untrash_post( $child_id );

		$restored = $this->get_latest_event_with_key( 'post_restored' );

		$this->assertSame( 'Stuga Havsbris', $restored->context['post_parent_title'] );
		$this->assertSame( 'Restored page "Bilder" from trash', $this->logger->get_log_row_plain_text_output( $restored ) );

		wp_delete_post( $child_id, true );

		$this->assertSame( 'Stuga Havsbris', $this->get_latest_context_map()['post_parent_title'] );
		$this->assertSame( 'Deleted page "Bilder"', wp_strip_all_tags( $this->render_latest_row() ) );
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

	public function test_parent_title_is_stored_raw_and_searchable() {
		$parent_title = "It's Tom & Jerry's Villa";
		$parent_id    = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => $parent_title,
				'post_status' => 'private',
			]
		);
		$child_id     = $this->factory->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'Bilder',
				'post_parent' => $parent_id,
			]
		);

		wp_update_post( [ 'ID' => $child_id, 'post_content' => 'New pictures.' ] );

		// Raw title: no texturized apostrophe, no &amp;, no "Private:" prefix.
		$this->assertSame( $parent_title, $this->get_latest_context_map()['post_parent_title'] );

		$results = ( new Log_Query() )->query(
			[
				'search'         => "It's Tom",
				'posts_per_page' => 10,
			]
		);

		$found_child_event = false;

		foreach ( $results['log_rows'] as $log_row ) {
			if ( (int) ( $log_row->context['post_id'] ?? 0 ) === $child_id ) {
				$found_child_event = true;
			}
		}

		$this->assertTrue( $found_child_event, 'Searching for the raw parent title finds the child page event' );
	}

	/**
	 * Latest event that has the given message key, with its context as a map.
	 *
	 * @param string $message_key Message key.
	 * @return object
	 */
	private function get_latest_event_with_key( $message_key ) {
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

		return $row;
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
