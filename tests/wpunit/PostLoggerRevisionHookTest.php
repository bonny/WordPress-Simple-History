<?php

use Simple_History\Simple_History;

/**
 * Post update events store the id of the revision that the change created.
 *
 * The id is picked up from wp_after_insert_post, which fires for revisions too.
 * It was picked up from _wp_put_post_revision until a plugin was reported to
 * refuse saves when a third-party callback is on that hook.
 *
 * @coversDefaultClass Simple_History\Loggers\Post_Logger
 */
class PostLoggerRevisionHookTest extends \Codeception\TestCase\WPTestCase {
	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * Saving a revision must not fatal.
	 */
	function test_saving_a_revision_does_not_error() {
		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		$revision_id = wp_save_post_revision( $post_id );

		$this->assertNotNull( $revision_id, 'Saving a revision should complete without a fatal' );
	}

	/**
	 * Updating a post is the path real users take to this hook.
	 */
	function test_updating_a_post_does_not_error() {
		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => 'Second version, which creates a revision',
			]
		);

		$this->assertNotEmpty( wp_get_post_revisions( $post_id ), 'The update should have created a revision' );
	}

	/**
	 * Only WordPress itself may be on _wp_put_post_revision.
	 */
	function test_nothing_from_simple_history_is_hooked_on_wp_put_post_revision() {
		global $wp_filter;

		$ours = [];

		foreach ( $wp_filter['_wp_put_post_revision']->callbacks ?? [] as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$name     = is_array( $function )
					? ( is_object( $function[0] ) ? get_class( $function[0] ) : $function[0] )
					: ( is_string( $function ) ? $function : ( new ReflectionFunction( $function ) )->getFileName() );

				if ( preg_match( '/simple[_-]?history/i', $name ) ) {
					$ours[] = $name;
				}
			}
		}

		$this->assertSame( [], $ours );
	}

	/**
	 * Get the revision ids stored for an event.
	 *
	 * @param int $event_id Event id.
	 * @return int[]
	 */
	private function get_stored_revision_ids( $event_id ) {
		global $wpdb;

		$contexts_table = $wpdb->prefix . 'simple_history_contexts';

		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT value FROM {$contexts_table} WHERE history_id = %d AND `key` = 'post_revision_id'",
					$event_id
				)
			)
		);
	}

	/**
	 * Insert a revision without WordPress making it, like an importer does.
	 *
	 * @param int $post_id Parent post.
	 * @return int Revision id.
	 */
	private function insert_old_revision( $post_id ) {
		return wp_insert_post(
			[
				'post_type'     => 'revision',
				'post_status'   => 'inherit',
				'post_parent'   => $post_id,
				'post_name'     => "{$post_id}-revision-v1",
				'post_title'    => 'Old title',
				'post_content'  => 'Old content',
				'post_date'     => '2020-01-02 03:04:05',
				'post_date_gmt' => '2020-01-02 03:04:05',
			],
			true
		);
	}

	/**
	 * An imported revision is not what the logged change created.
	 */
	function test_directly_inserted_revision_is_not_attached_to_an_earlier_event() {
		$post_id = $this->factory->post->create( [ 'post_status' => 'publish' ] );

		$this->log_post_update( $post_id );
		$event_id = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePostLogger' )->last_insert_id;

		$this->assertIsInt( $this->insert_old_revision( $post_id ) );
		$this->assertSame( [], $this->get_stored_revision_ids( $event_id ) );

		// And it does not take the place of the real one.
		$revision_id = wp_save_post_revision( $post_id );
		$this->assertSame( [ (int) $revision_id ], $this->get_stored_revision_ids( $event_id ) );
	}

	function test_directly_inserted_revision_is_not_held_for_a_later_event() {
		$post_id = $this->factory->post->create( [ 'post_status' => 'publish' ] );

		$this->assertIsInt( $this->insert_old_revision( $post_id ) );

		$this->assertArrayNotHasKey( 'post_revision_id', $this->log_post_update( $post_id ) );
	}

	/**
	 * Neither a new autosave nor an autosave that is saved again is a revision of a logged change.
	 */
	function test_autosaves_are_ignored() {
		require_once ABSPATH . 'wp-admin/includes/post.php';

		$post_id = $this->factory->post->create( [ 'post_status' => 'publish' ] );
		$data    = [
			'post_ID'      => $post_id,
			'post_type'    => 'post',
			'post_title'   => 'Title',
			'post_excerpt' => '',
		];

		$first = wp_create_post_autosave( $data + [ 'content' => 'Autosave one' ] );
		$this->assertIsInt( $first );
		$this->assertArrayNotHasKey( 'post_revision_id', $this->log_post_update( $post_id ) );

		$event_id = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePostLogger' )->last_insert_id;

		$second = wp_create_post_autosave( $data + [ 'content' => 'Autosave two' ] );
		$this->assertSame( $first, $second, 'Sanity check: the same autosave should have been updated' );
		$this->assertSame( [], $this->get_stored_revision_ids( $event_id ) );
		$this->assertArrayNotHasKey( 'post_revision_id', $this->log_post_update( $post_id ) );
	}

	/**
	 * Log an update to a post through the funnel every logging path uses.
	 *
	 * The logger only records post changes from admin, REST and WP-CLI requests,
	 * none of which a plain unit test is, so the change is driven through
	 * maybe_log_post_change() directly.
	 *
	 * @param int $post_id Post that was updated.
	 * @return array Context of the logged event.
	 */
	private function log_post_update( $post_id ) {
		$logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePostLogger' );

		$old_post = get_post( $post_id );

		// Something has to actually differ, or the logger decides there is
		// nothing worth logging and never sets a context.
		$new_post               = clone $old_post;
		$new_post->post_content = $old_post->post_content . ' — changed';

		$logger->last_insert_context = null;

		// The logger declines to log outside admin, REST and WP-CLI requests, and
		// a unit test is none of those. This is the documented filter for
		// overriding that decision, so no globals need faking.
		$force_logging = '__return_true';

		add_filter( 'simple_history/post_logger/post_updated/ok_to_log', $force_logging, 99 );

		$logger->maybe_log_post_change(
			[
				'new_post'       => $new_post,
				'new_post_meta'  => get_post_custom( $post_id ),
				'new_post_terms' => [],
				'old_post'       => $old_post,
				'old_post_meta'  => get_post_custom( $post_id ),
				'old_post_terms' => [],
				'old_status'     => $old_post->post_status,
			]
		);

		remove_filter( 'simple_history/post_logger/post_updated/ok_to_log', $force_logging, 99 );

		$this->assertNotEmpty(
			$logger->last_insert_context,
			'Sanity check: the change should have been logged, otherwise this test proves nothing'
		);

		return (array) $logger->last_insert_context;
	}

	/**
	 * The revision id ends up on the event it belongs to.
	 *
	 * Core saves the revision before this logger logs — both revision paths run
	 * first — so the id has to be held and picked up when the context is built.
	 * Reading it back off last_insert_id, as the original code did, meant it was
	 * never recorded on any WordPress version, and the "view revision" link in
	 * the compact event list never appeared.
	 */
	function test_revision_id_is_recorded_on_the_logged_event() {
		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		// Creates the revision, which is stored before anything
		// is logged — the ordering that made this fail.
		$revision_id = wp_save_post_revision( $post_id );

		$this->assertNotNull( $revision_id, 'Sanity check: a revision should have been created' );

		$context = $this->log_post_update( $post_id );

		$this->assertArrayHasKey( 'post_revision_id', $context, 'The event should carry the revision id' );
		$this->assertEquals( $revision_id, $context['post_revision_id'] );
	}

	/**
	 * An event with no revision before it carries no revision id.
	 *
	 * Guards the held id from leaking onto an unrelated event.
	 */
	function test_event_without_a_revision_has_no_revision_id() {
		$post_id = $this->factory->post->create( [ 'post_status' => 'publish' ] );

		$context = $this->log_post_update( $post_id );

		$this->assertArrayNotHasKey( 'post_revision_id', $context, 'Nothing to point at, so nothing recorded' );
	}

	/**
	 * The classic editor and Quick Edit log before the revision exists.
	 *
	 * Core fires transition_post_status — which is where those paths log from —
	 * before post_updated, which is what saves the revision. So on that path the
	 * event is already written when the revision hook fires, and the id has to be
	 * attached to it rather than held for a log that has already happened.
	 *
	 * WP-CLI, and the block editor on WordPress 6.3, are the other way round, which
	 * is why both orderings have to work.
	 */
	function test_revision_id_is_recorded_when_the_event_is_logged_first() {
		global $wpdb;

		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		// Log first — the classic editor ordering.
		$context = $this->log_post_update( $post_id );

		$this->assertArrayNotHasKey( 'post_revision_id', $context, 'Sanity check: no revision exists yet at log time' );

		$logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePostLogger' );
		$event_id = $logger->last_insert_id;

		// Revision second, as core does on this path.
		$revision_id = wp_save_post_revision( $post_id );

		$this->assertNotNull( $revision_id, 'Sanity check: a revision should have been created' );

		$contexts_table = $wpdb->prefix . 'simple_history_contexts';

		$recorded_revision_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT value FROM {$contexts_table} WHERE history_id = %d AND `key` = 'post_revision_id'",
				$event_id
			)
		);

		$this->assertEquals(
			$revision_id,
			$recorded_revision_id,
			'The revision should have been attached to the event that was already logged'
		);
	}

	/**
	 * A revision logged first must not then leak onto a later event.
	 *
	 * Two saves of the same post in one request happen whenever a plugin calls
	 * wp_update_post() from save_post.
	 */
	function test_revision_attached_to_an_earlier_event_does_not_leak_to_a_later_one() {
		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		// First save, classic ordering: log, then revision.
		$this->log_post_update( $post_id );
		wp_save_post_revision( $post_id );

		// Second save of the same post in the same request.
		$second_context = $this->log_post_update( $post_id );

		$this->assertArrayNotHasKey(
			'post_revision_id',
			$second_context,
			'The second event must not inherit the first save\'s revision'
		);
	}

	/**
	 * An event receives at most one revision id.
	 *
	 * After attaching to an already-logged event, that event stays the most
	 * recent one. A later save that Simple History declines to log — a post type
	 * it ignores, an ok_to_log filter, the meta-box-loader bail — still creates a
	 * revision, and without a guard that revision would be appended to the same
	 * event, leaving two values and flipping the link to the wrong one.
	 */
	function test_event_is_not_given_a_second_revision_id() {
		global $wpdb;

		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		$this->log_post_update( $post_id );

		$logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePostLogger' );
		$event_id = $logger->last_insert_id;

		wp_save_post_revision( $post_id );

		// A later change that is never logged, but still produces a revision.
		wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => 'Second version',
			]
		);
		wp_save_post_revision( $post_id );

		$contexts_table = $wpdb->prefix . 'simple_history_contexts';

		$revision_id_rows = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$contexts_table} WHERE history_id = %d AND `key` = 'post_revision_id'",
				$event_id
			)
		);

		$this->assertSame( 1, $revision_id_rows, 'An event should carry exactly one revision id' );
	}

	/**
	 * The held id is consumed, not reused.
	 *
	 * A second change to the same post in one request must not inherit the first
	 * one's revision.
	 */
	function test_revision_id_is_not_reused_for_a_later_event() {
		$post_id = $this->factory->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'First version',
			]
		);

		wp_save_post_revision( $post_id );

		$first_context = $this->log_post_update( $post_id );

		$this->assertArrayHasKey( 'post_revision_id', $first_context, 'Sanity check: the first event should get it' );

		$second_context = $this->log_post_update( $post_id );

		$this->assertArrayNotHasKey(
			'post_revision_id',
			$second_context,
			'A later event must not inherit the revision from an earlier one'
		);
	}
}
