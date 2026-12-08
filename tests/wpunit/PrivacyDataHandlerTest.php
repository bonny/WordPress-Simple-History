<?php

use Simple_History\Simple_History;
use Simple_History\Services\Privacy_Data_Handler;

/**
 * Tests for the WordPress privacy export/erasure integration.
 */
class PrivacyDataHandlerTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The service must be registered and loaded by Simple History.
	 */
	public function test_service_is_loaded() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$this->assertInstanceOf(
			Privacy_Data_Handler::class,
			$service,
			'Privacy_Data_Handler should be loaded as a core service.'
		);
	}

	/**
	 * Helper: log an event as a specific user with explicit PII context.
	 *
	 * @param int    $user_id Initiator user id.
	 * @param string $message Event message.
	 * @return int New event id.
	 */
	private function log_event_as_user( $user_id, $message ) {
		wp_set_current_user( $user_id );

		$logger = SimpleLogger()->info(
			$message,
			[
				'_server_remote_addr'    => '203.0.113.45',
				'server_http_user_agent' => 'Mozilla/5.0 (TestAgent)',
			]
		);

		return $logger->last_insert_id;
	}

	/**
	 * Returns initiated events for the matching user by email.
	 */
	public function test_get_user_event_rows_returns_users_events() {
		$email   = 'erika-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => $email ] );
		$this->log_event_as_user( $user_id, 'Erika did a thing' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$method  = new ReflectionMethod( $service, 'get_user_event_rows' );
		$method->setAccessible( true );

		$rows = $method->invoke( $service, $email, 1 );

		$this->assertNotEmpty( $rows, 'Should return the user\'s events.' );
		$this->assertSame( (string) $user_id, (string) $rows[0]->context['_user_id'] );
	}

	/**
	 * Unknown email yields no rows.
	 */
	public function test_get_user_event_rows_unknown_email_returns_empty() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$method  = new ReflectionMethod( $service, 'get_user_event_rows' );
		$method->setAccessible( true );

		$rows = $method->invoke( $service, 'nobody-' . uniqid() . '@example.com', 1 );

		$this->assertSame( [], $rows, 'Unknown email should return an empty array.' );
	}

	/**
	 * Repeated (occasion-grouped) events are each returned individually, so
	 * none are silently excluded from export/erasure.
	 */
	public function test_get_user_event_rows_returns_each_repeated_event() {
		$email   = 'repeat-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => $email ] );
		wp_set_current_user( $user_id );

		// Three events that would normally collapse into one occasion group.
		for ( $i = 0; $i < 3; $i++ ) {
			SimpleLogger()->info( 'Repeated privacy event', [ '_occasionsID' => 'privacy_test_occasion' ] );
		}

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$method  = new ReflectionMethod( $service, 'get_user_event_rows' );
		$method->setAccessible( true );

		$rows = $method->invoke( $service, $email, 1 );

		$this->assertGreaterThanOrEqual( 3, count( $rows ), 'All three repeated events must be returned individually (ungrouped).' );
	}

	/**
	 * Registering the exporter adds our group to the exporters array.
	 */
	public function test_register_exporter_adds_group() {
		$service   = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$exporters = $service->register_exporter( [] );

		$this->assertArrayHasKey( 'simple-history', $exporters );
		$this->assertIsCallable( $exporters['simple-history']['callback'] );
		$this->assertSame(
			'Simple History activity log',
			$exporters['simple-history']['exporter_friendly_name']
		);
	}

	/**
	 * Export returns the user's events with the expected fields and a done flag.
	 */
	public function test_export_user_data_returns_events() {
		$email   = 'export-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => $email ] );
		$this->log_event_as_user( $user_id, 'Exportable event' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $email, 1 );

		$this->assertTrue( $result['done'] );
		$this->assertNotEmpty( $result['data'] );

		$first = $result['data'][0];
		$this->assertSame( 'simple-history', $first['group_id'] );
		$this->assertStringStartsWith( 'sh-event-', $first['item_id'] );

		$field_names = wp_list_pluck( $first['data'], 'name' );
		$this->assertContains( 'Date', $field_names );
		$this->assertContains( 'IP address', $field_names );
		$this->assertContains( 'User agent', $field_names );
		$this->assertContains( 'Logger', $field_names );
		$this->assertContains( 'Level', $field_names );
		$this->assertContains( 'Message', $field_names );
		$this->assertSame( 'Simple History activity log', $first['group_label'] );
	}

	/**
	 * Export for an unknown email is empty and done.
	 */
	public function test_export_user_data_unknown_email_is_done() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( 'nobody-' . uniqid() . '@example.com', 1 );

		$this->assertSame( [], $result['data'] );
		$this->assertTrue( $result['done'] );
	}

	/**
	 * Helper: read an event's context as an associative array straight from the DB.
	 *
	 * @param int $history_id Event id.
	 * @return array<string,string>
	 */
	private function read_context( $history_id ) {
		global $wpdb;
		$table = Simple_History::get_instance()->get_contexts_table_name();

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT `key`, value FROM {$table} WHERE history_id = %d", $history_id ),
			ARRAY_A
		);

		$out = [];
		foreach ( $rows as $r ) {
			$out[ $r['key'] ] = $r['value'];
		}
		return $out;
	}

	/**
	 * Scrubbing removes/masks PII keys but keeps the event and non-PII context.
	 */
	public function test_scrub_initiator_event_removes_details_keeps_rest() {
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => 'scrub-' . uniqid() . '@example.com' ] );
		( new WP_User( $user_id ) )->add_role( 'editor' );
		wp_set_current_user( $user_id );

		$logger = SimpleLogger()->info(
			'Scrub me',
			[
				'_server_remote_addr'            => '203.0.113.45',
				'_server_http_x_forwarded_for_0' => '198.51.100.7',
				'server_http_user_agent'         => 'Mozilla/5.0 (TestAgent)',
				'_server_http_referer'           => 'https://example.com/secret?token=abc',
				'object_subtype'                 => 'post',
			]
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$method  = new ReflectionMethod( $service, 'scrub_initiator_event' );
		$method->setAccessible( true );
		$method->invoke( $service, $event_id, new WP_User( $user_id ) );

		$context = $this->read_context( $event_id );

		// Identity removed / zeroed.
		$this->assertSame( '0', $context['_user_id'] );
		$this->assertArrayNotHasKey( '_user_login', $context );
		$this->assertArrayNotHasKey( '_user_email', $context );
		$this->assertArrayNotHasKey( '_user_role', $context );
		$this->assertArrayNotHasKey( '_user_role_2', $context );
		$this->assertArrayNotHasKey( 'server_http_user_agent', $context );
		$this->assertArrayNotHasKey( '_server_http_referer', $context );

		// All IP keys fully anonymized.
		$this->assertSame( '0.0.0.x', $context['_server_remote_addr'] );
		$this->assertSame( '0.0.0.x', $context['_server_http_x_forwarded_for_0'] );

		// Non-PII context preserved.
		$this->assertSame( 'post', $context['object_subtype'] );

		// Event row itself still exists.
		global $wpdb;
		$events_table = Simple_History::get_instance()->get_events_table_name();
		$still_there  = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$events_table} WHERE id = %d", $event_id ) );
		$this->assertSame( '1', (string) $still_there, 'Event row must NOT be deleted.' );
	}

	/**
	 * Running the scrub twice is a stable no-op.
	 */
	public function test_scrub_initiator_event_is_idempotent() {
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => 'idem-' . uniqid() . '@example.com' ] );
		wp_set_current_user( $user_id );

		$logger   = SimpleLogger()->info( 'Idempotent', [ '_server_remote_addr' => '203.0.113.45' ] );
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$method  = new ReflectionMethod( $service, 'scrub_initiator_event' );
		$method->setAccessible( true );

		$method->invoke( $service, $event_id, new WP_User( $user_id ) );
		$method->invoke( $service, $event_id, new WP_User( $user_id ) );

		$context = $this->read_context( $event_id );
		$this->assertSame( '0', $context['_user_id'] );
		$this->assertSame( '0.0.0.x', $context['_server_remote_addr'] );
		$this->assertArrayNotHasKey( '_user_login', $context );
		$this->assertArrayNotHasKey( '_user_email', $context );
	}

	/**
	 * Registering the eraser adds our group with a callable.
	 */
	public function test_register_eraser_adds_group() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$erasers = $service->register_eraser( [] );

		$this->assertArrayHasKey( 'simple-history', $erasers );
		$this->assertIsCallable( $erasers['simple-history']['callback'] );
		$this->assertSame(
			'Simple History activity log',
			$erasers['simple-history']['eraser_friendly_name']
		);
	}

	/**
	 * Erasing scrubs the user's events and reports the WP-shaped result.
	 */
	public function test_erase_user_data_scrubs_and_reports() {
		$email   = 'erase-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( [ 'role' => 'administrator', 'user_email' => $email ] );
		wp_set_current_user( $user_id );
		$logger   = SimpleLogger()->info( 'Erase me', [ '_server_remote_addr' => '203.0.113.45' ] );
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->erase_user_data( $email, 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertNotEmpty( $result['messages'] );

		$context = $this->read_context( $event_id );
		$this->assertSame( '0.0.0.x', $context['_server_remote_addr'] );
		$this->assertSame( '0', $context['_user_id'] );
	}

	/**
	 * The settings-page service is loaded.
	 */
	public function test_privacy_settings_page_service_is_loaded() {
		$service = Simple_History::get_instance()->get_service( \Simple_History\Services\Privacy_Settings_Page::class );

		$this->assertInstanceOf(
			\Simple_History\Services\Privacy_Settings_Page::class,
			$service,
			'Privacy_Settings_Page should be loaded as a core service.'
		);
	}

	/**
	 * The Compliance section describes both the export and the erasure tool,
	 * with experimental features off. Neither is experimental any more.
	 */
	public function test_compliance_section_mentions_export_and_erasure() {
		$service = Simple_History::get_instance()->get_service( \Simple_History\Services\Privacy_Settings_Page::class );

		add_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );
		ob_start();
		$service->render_compliance_section();
		$output = strtolower( ob_get_clean() );
		remove_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );

		$this->assertStringContainsString( 'export personal data', $output );
		$this->assertStringContainsString( 'erase personal data', $output );
		$this->assertStringContainsString( 'performed by others', $output );
		$this->assertStringNotContainsString( 'experimental', $output );
	}

	/**
	 * Erasing for an unknown email is a clean, empty, done result.
	 */
	public function test_erase_user_data_unknown_email_is_done() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->erase_user_data( 'nobody-' . uniqid() . '@example.com', 1 );

		$this->assertFalse( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertSame( array(), $result['messages'] );
		$this->assertTrue( $result['done'] );
	}

	/**
	 * Helper: log an event as actor $actor_id with arbitrary context (e.g. a
	 * "user edited" event targeting another user).
	 *
	 * @param int    $actor_id Initiator user id.
	 * @param string $message  Event message.
	 * @param array  $context  Extra context (subject keys, etc.).
	 * @return int Event id.
	 */
	private function log_event_as_actor( $actor_id, $message, $context ) {
		wp_set_current_user( $actor_id );
		$logger = SimpleLogger()->info( $message, $context );
		return $logger->last_insert_id;
	}

	/**
	 * Events where the requester is the SUBJECT (not the actor) are included,
	 * grouped separately, with the actor's identity/IP/user-agent removed.
	 */
	public function test_export_includes_subject_events_redacted() {
		$actor_login = 'actor-' . uniqid();
		$actor_id    = $this->factory->user->create( array( 'role' => 'administrator', 'user_login' => $actor_login, 'user_email' => $actor_login . '@example.com' ) );

		$subject_login = 'subject-' . uniqid();
		$subject_email = $subject_login . '@example.com';
		$subject_id    = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $subject_login, 'user_email' => $subject_email ) );

		// Actor edits the subject's profile. Initiator context (_user_id etc.) is
		// auto-added for the actor; subject keys identify the target.
		$event_id = $this->log_event_as_actor(
			$actor_id,
			'Edited the profile for user ' . $subject_login,
			array(
				'edited_user_id'    => $subject_id,
				'edited_user_login' => $subject_login,
				'edited_user_email' => $subject_email,
			)
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $subject_email, 1 );

		// The subject event is present.
		$ids = wp_list_pluck( $result['data'], 'item_id' );
		$this->assertContains( 'sh-event-' . $event_id, $ids, 'Subject event must be in the export.' );

		// Find the subject item and verify redaction.
		$subject_item = null;
		foreach ( $result['data'] as $item ) {
			if ( $item['item_id'] === 'sh-event-' . $event_id ) {
				$subject_item = $item;
			}
		}
		$this->assertNotNull( $subject_item );

		// It is in a separate "concerning you" group.
		$this->assertSame( 'simple-history-subject', $subject_item['group_id'] );

		// No IP / User agent field for subject events (those belong to the actor).
		$field_names = wp_list_pluck( $subject_item['data'], 'name' );
		$this->assertNotContains( 'IP address', $field_names );
		$this->assertNotContains( 'User agent', $field_names );

		// The actor's login/email must NOT appear anywhere in the subject item.
		$blob = wp_json_encode( $subject_item );
		$this->assertStringNotContainsString( $actor_login, $blob, 'Actor login must be redacted from subject event.' );
		$this->assertStringNotContainsString( $actor_login . '@example.com', $blob, 'Actor email must be redacted.' );

		// The subject's own login may appear (it is their data).
	}

	/**
	 * With experimental features OFF (the default), the export holds both the
	 * requester's own events and events ABOUT them performed by others (subject
	 * events). The subject export used to be experimental.
	 */
	public function test_subject_events_exported_when_experimental_off() {
		add_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );

		$actor_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'actoroff-' . uniqid() . '@example.com' ) );

		$subject_login = 'subjoff-' . uniqid();
		$subject_email = $subject_login . '@example.com';
		$subject_id    = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $subject_login, 'user_email' => $subject_email ) );

		// An event the subject performed themselves (initiator).
		$own_event_id = $this->log_event_as_user( $subject_id, 'Subject did their own thing' );

		// An event the actor performed ON the subject (subject event).
		$subject_event_id = $this->log_event_as_actor(
			$actor_id,
			'Edited the profile for user ' . $subject_login,
			array(
				'edited_user_id'    => $subject_id,
				'edited_user_login' => $subject_login,
				'edited_user_email' => $subject_email,
			)
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $subject_email, 1 );

		$ids = wp_list_pluck( $result['data'], 'item_id' );

		$this->assertContains( 'sh-event-' . $own_event_id, $ids, 'Initiator events must always export.' );
		$this->assertContains( 'sh-event-' . $subject_event_id, $ids, 'Subject events must export with experimental features off.' );
	}

	/**
	 * An event the requester both initiated and is subject of appears once,
	 * as an initiator event (full detail).
	 */
	public function test_export_does_not_double_count_initiator_subject_event() {
		$login = 'self-' . uniqid();
		$email = $login . '@example.com';
		$uid   = $this->factory->user->create( array( 'role' => 'administrator', 'user_login' => $login, 'user_email' => $email ) );

		// User edits their own profile: they are both initiator and subject.
		$event_id = $this->log_event_as_actor(
			$uid,
			'Edited own profile',
			array( 'edited_user_id' => $uid, 'edited_user_login' => $login, 'edited_user_email' => $email )
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $email, 1 );

		$matches = array_filter( $result['data'], function ( $i ) use ( $event_id ) {
			return $i['item_id'] === 'sh-event-' . $event_id;
		} );
		$this->assertCount( 1, $matches, 'Event must appear exactly once.' );
		$item = array_values( $matches )[0];
		$this->assertSame( 'simple-history', $item['group_id'], 'Self-initiated event is an initiator event.' );
	}

	/**
	 * Failed-login events targeting the user (by username) are included as subject events.
	 */
	public function test_export_includes_failed_login_subject_event() {
		$login = 'victim-' . uniqid();
		$email = $login . '@example.com';
		$uid   = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );

		// A failed login attempt against this username (no current user / anonymous).
		wp_set_current_user( 0 );
		$logger   = SimpleLogger()->warning( 'Failed to login with username "' . $login . '"', array( 'login' => $login, 'failed_username' => $login ) );
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $email, 1 );

		$ids = wp_list_pluck( $result['data'], 'item_id' );
		$this->assertContains( 'sh-event-' . $event_id, $ids, 'Failed-login subject event must be included.' );
	}

	/**
	 * A third party named in a subject-event message is redacted (in raw and
	 * HTML-entity-encoded forms), while the requester's own identifier remains.
	 */
	public function test_subject_message_redacts_third_party_identity() {
		$req_login = 'reqto-' . uniqid();
		$req_email = $req_login . '@example.com';
		$this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $req_login, 'user_email' => $req_email ) );

		// A third party whose identifier contains an HTML-special char (&).
		$third_party = 'a&b-' . uniqid();

		// Anonymous actor; message interpolates both the requester (to) and the
		// third party (from). `user_login_to` / `user_login_from` are subject keys.
		wp_set_current_user( 0 );
		$logger = SimpleLogger()->info(
			'Switched to user "{user_login_to}" from "{user_login_from}"',
			array(
				'user_login_to'   => $req_login,
				'user_login_from' => $third_party,
			)
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $req_email, 1 );

		$item = null;
		foreach ( $result['data'] as $i ) {
			if ( $i['item_id'] === 'sh-event-' . $event_id ) {
				$item = $i;
			}
		}
		$this->assertNotNull( $item, 'Subject event must be exported.' );

		// Find the message field value.
		$message = '';
		foreach ( $item['data'] as $field ) {
			if ( __( 'Action concerning you', 'simple-history' ) === $field['name'] ) {
				$message = $field['value'];
			}
		}

		// Third party redacted (raw AND entity-encoded forms absent).
		$this->assertStringNotContainsString( $third_party, $message, 'Third-party identifier must be redacted (raw).' );
		$this->assertStringNotContainsString( 'a&amp;b', $message, 'Third-party identifier must not survive entity-encoded.' );
		$this->assertStringContainsString( '[redacted]', $message, 'Redaction marker should be present.' );

		// Requester's own login preserved (it is their data).
		$this->assertStringContainsString( $req_login, $message, 'Requester own identifier must remain.' );
	}

	/**
	 * A third party's DISPLAY NAME interpolated into a subject-event message is
	 * redacted — not just their login/email. (Display names are PII and were
	 * previously leaked because redaction only covered login/email keys.)
	 */
	public function test_subject_message_redacts_third_party_display_name() {
		$req_login = 'reqdn-' . uniqid();
		$req_email = $req_login . '@example.com';
		$this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $req_login, 'user_email' => $req_email ) );

		$third_party_name = 'Jane ThirdParty ' . uniqid();

		// Anonymous actor. Requester is the subject (matched via edited_user_login);
		// a third party's display name is interpolated into the message.
		wp_set_current_user( 0 );
		$logger   = SimpleLogger()->info(
			'Profile of "{edited_user_login}" was changed by "{user_display_name}"',
			array(
				'edited_user_login' => $req_login,
				'user_display_name' => $third_party_name,
			)
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $req_email, 1 );

		$message = $this->find_subject_message( $result, $event_id );
		$this->assertNotNull( $message, 'Subject event must be exported.' );

		$this->assertStringNotContainsString( $third_party_name, $message, 'Third-party display name must be redacted.' );
		$this->assertStringContainsString( '[redacted]', $message, 'Redaction marker should be present.' );
		$this->assertStringContainsString( $req_login, $message, 'Requester own identifier must remain.' );
	}

	/**
	 * Redaction must not corrupt unrelated text that merely contains a short
	 * third-party login as a substring (the old blind str_ireplace did).
	 */
	public function test_subject_message_does_not_corrupt_unrelated_text() {
		$req_login = 'reqsub-' . uniqid();
		$req_email = $req_login . '@example.com';
		$this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $req_login, 'user_email' => $req_email ) );

		// Short, common third-party login that is a substring of "latest".
		wp_set_current_user( 0 );
		$logger   = SimpleLogger()->info(
			'Switched to "{user_login_to}" from "{user_login_from}" in the latest session',
			array(
				'user_login_to'   => $req_login,
				'user_login_from' => 'test',
			)
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $req_email, 1 );

		$message = $this->find_subject_message( $result, $event_id );
		$this->assertNotNull( $message, 'Subject event must be exported.' );

		// The third-party placeholder is redacted...
		$this->assertStringContainsString( '[redacted]', $message );
		// ...but the unrelated word "latest" (which contains "test") is intact.
		$this->assertStringContainsString( 'latest session', $message, 'Unrelated text must not be corrupted by substring redaction.' );
	}

	/**
	 * Helper: locate the "Action concerning you" message for a subject event.
	 *
	 * @param array $result   Export result.
	 * @param int   $event_id Event id.
	 * @return string|null
	 */
	private function find_subject_message( $result, $event_id ) {
		foreach ( $result['data'] as $item ) {
			if ( $item['item_id'] !== 'sh-event-' . $event_id ) {
				continue;
			}

			foreach ( $item['data'] as $field ) {
				if ( __( 'Action concerning you', 'simple-history' ) === $field['name'] ) {
					return $field['value'];
				}
			}
		}

		return null;
	}

	/**
	 * Helper: id of the most recent event with the given exact message.
	 *
	 * @param string $message Event message.
	 * @return int Event id, or 0.
	 */
	private function get_latest_event_id_by_message( $message ) {
		global $wpdb;
		$events = Simple_History::get_instance()->get_events_table_name();

		$id = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$events} WHERE message = %s ORDER BY id DESC LIMIT 1", $message )
		);

		return $id ? (int) $id : 0;
	}

	/**
	 * Helper: initiator value stored for an event.
	 *
	 * @param int $event_id Event id.
	 * @return string
	 */
	private function get_event_initiator( $event_id ) {
		global $wpdb;
		$events = Simple_History::get_instance()->get_events_table_name();

		return (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT initiator FROM {$events} WHERE id = %d", $event_id )
		);
	}

	/**
	 * When an admin runs an erasure, the summary event is attributed to that
	 * admin (initiator wp_user + their _user_id).
	 */
	public function test_erasure_summary_attributed_to_running_admin() {
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'admin-' . uniqid() . '@example.com' ) );

		$subject_email = 'subj-' . uniqid() . '@example.com';
		$subject_id    = $this->factory->user->create( array( 'role' => 'subscriber', 'user_email' => $subject_email ) );
		$this->log_event_as_user( $subject_id, 'Subject event to erase' );

		// The admin (not the subject) runs the erasure.
		wp_set_current_user( $admin_id );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $subject_email, 1 );

		$summary_id = $this->get_latest_event_id_by_message( 'Removed personal details from the log for a personal data erasure request' );
		$this->assertGreaterThan( 0, $summary_id, 'Summary event must be logged.' );

		$this->assertSame( 'wp_user', $this->get_event_initiator( $summary_id ) );

		$context = $this->read_context( $summary_id );
		$this->assertSame( (string) $admin_id, (string) ( $context['_user_id'] ?? '' ), 'Summary must be attributed to the admin who ran the erasure.' );
	}

	/**
	 * When an erasure runs with no current user (wp-cron/async), the summary
	 * event is attributed to WordPress — not a phantom wp_user with no id.
	 */
	public function test_erasure_summary_in_no_user_context_is_attributed_to_wordpress() {
		$subject_email = 'cron-' . uniqid() . '@example.com';
		$subject_id    = $this->factory->user->create( array( 'role' => 'subscriber', 'user_email' => $subject_email ) );
		$this->log_event_as_user( $subject_id, 'Subject event to erase in cron' );

		// No current user — simulates wp-cron processing.
		wp_set_current_user( 0 );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $subject_email, 1 );

		$summary_id = $this->get_latest_event_id_by_message( 'Removed personal details from the log for a personal data erasure request' );
		$this->assertGreaterThan( 0, $summary_id, 'Summary event must be logged.' );

		$this->assertSame( 'wp', $this->get_event_initiator( $summary_id ), 'No-user erasure must be attributed to WordPress, not a phantom user.' );

		$context = $this->read_context( $summary_id );
		$this->assertArrayNotHasKey( '_user_id', $context, 'No phantom _user_id should be stored.' );
	}

	/**
	 * Pagination: a page past the end of the result set is empty and done, and
	 * does not error (exercises the SQL offset path).
	 */
	public function test_export_pagination_past_end_is_empty_and_done() {
		$email   = 'page-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => $email ) );
		$this->log_event_as_user( $user_id, 'Only event' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$page1 = $service->export_user_data( $email, 1 );
		$this->assertNotEmpty( $page1['data'] );
		$this->assertTrue( $page1['done'] );

		$page2 = $service->export_user_data( $email, 2 );
		$this->assertSame( array(), $page2['data'], 'Page past the end must be empty.' );
		$this->assertTrue( $page2['done'] );
	}

	/**
	 * Crossing the page-size boundary: page 1 returns a full page and reports
	 * not-done; page 2 returns the remainder and reports done. The two pages
	 * together cover every event exactly once.
	 */
	public function test_export_paginates_across_page_boundary() {
		$email   = 'bulk-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => $email ) );
		wp_set_current_user( $user_id );

		// One more than a full page, so the result spans exactly two pages.
		$total = 101;
		for ( $i = 0; $i < $total; $i++ ) {
			SimpleLogger()->info( 'Bulk privacy event ' . $i );
		}

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$page1 = $service->export_user_data( $email, 1 );
		$page2 = $service->export_user_data( $email, 2 );

		// Page 1 is a full page and reports more to come; page 2 is the last.
		$this->assertCount( 100, $page1['data'], 'Page 1 must return a full page of 100 events.' );
		$this->assertFalse( $page1['done'], 'Page 1 must not be the last page when more remain.' );
		$this->assertTrue( $page2['done'], 'Page 2 must be the last page.' );

		$ids1 = wp_list_pluck( $page1['data'], 'item_id' );
		$ids2 = wp_list_pluck( $page2['data'], 'item_id' );
		$all  = array_merge( $ids1, $ids2 );

		// At least our 101 logged events are covered (the account-creation event
		// counts as a subject event too, so the real total is a little higher).
		$this->assertGreaterThanOrEqual( $total, count( $all ), 'All logged events must be covered across the two pages.' );

		// No overlap between pages, and every event appears exactly once.
		$this->assertEmpty( array_intersect( $ids1, $ids2 ), 'Pages must not overlap.' );
		$this->assertCount( count( $all ), array_unique( $all ), 'Each event must appear exactly once across pages.' );

		// Page 2 holds exactly the events beyond the first full page.
		$this->assertCount( count( $all ) - 100, $ids2, 'Page 2 must hold exactly the remainder past page 1.' );
	}

	/**
	 * Remove any experimental-feature filters added by the gating tests so that
	 * a failing assertion cannot leak state to subsequent tests.
	 */
	public function tearDown(): void {
		remove_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );
		remove_filter( 'simple_history/experimental_features_enabled', '__return_true', 99 );

		// The subject-key guardrail tests register a filter and pollute the
		// service's memoized key cache. Clear both so they can't leak into other
		// tests (or into the next test's view of the production default keys).
		remove_all_filters( 'simple_history/privacy/subject_context_keys' );
		remove_all_filters( 'simple_history/privacy/email_context_keys' );
		remove_all_filters( 'simple_history/privacy/erase_login_and_id_in_others_events' );
		$this->reset_subject_key_cache();

		parent::tearDown();
	}

	/**
	 * Helper: null out the Privacy_Data_Handler's memoized subject-key cache so a
	 * freshly-added `simple_history/privacy/subject_context_keys` filter is seen.
	 * The cache is per-request and memoized on the singleton service, so without
	 * this reset a filter added mid-test would be ignored.
	 *
	 * @return void
	 */
	private function reset_subject_key_cache() {
		$service  = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		foreach ( array( 'subject_context_keys_cache', 'email_context_keys_cache' ) as $name ) {
			$property = new ReflectionProperty( $service, $name );
			$property->setAccessible( true );
			$property->setValue( $service, null );
		}
	}

	/**
	 * Export must be complete regardless of who (or what context) runs it —
	 * it must not be filtered by the current user's logger-read permissions.
	 */
	public function test_export_is_complete_without_current_user() {
		$email   = 'nocurrent-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => $email ) );
		$this->log_event_as_user( $user_id, 'Event one' );
		$this->log_event_as_user( $user_id, 'Event two' );

		// Simulate a cron / no-admin context.
		wp_set_current_user( 0 );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $email, 1 );

		$this->assertGreaterThanOrEqual( 2, count( $result['data'] ), 'Export must include the user events even with no current user set.' );
	}

	/**
	 * The eraser is registered with experimental features off. It used to be
	 * experimental.
	 */
	public function test_eraser_registered_when_experimental_off() {
		add_filter( 'simple_history/experimental_features_enabled', '__return_false', 99 );

		// Re-run loaded() so registration happens with the filter applied.
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		remove_filter( 'wp_privacy_personal_data_erasers', [ $service, 'register_eraser' ] );
		$service->loaded();

		$this->assertNotFalse(
			has_filter( 'wp_privacy_personal_data_erasers', [ $service, 'register_eraser' ] ),
			'Eraser must be registered when experimental features are off.'
		);

		$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$this->assertArrayHasKey( 'simple-history', $erasers );
	}

	/**
	 * Erasing a user with more events than one page finishes, and scrubs every
	 * event, even when the erasure summary event is not logged.
	 *
	 * Each batch re-queries page 1 and relies on the scrubbed events dropping
	 * out of it. Log_Query caches its results, and logging the summary event is
	 * what used to clear that cache. With logging turned off by a filter, page 1
	 * came back from the cache unchanged, and with a persistent object cache the
	 * erasure never reported done.
	 */
	public function test_erasure_of_heavy_user_terminates_when_summary_not_logged() {
		$email   = 'heavy-' . uniqid() . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'editor', 'user_email' => $email ) );

		for ( $i = 0; $i < 250; $i++ ) {
			$this->log_event_as_user( $user_id, 'Heavy user event ' . $i );
		}

		add_filter( 'simple_history/log/do_log', '__return_false' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$calls   = 0;

		do {
			++$calls;
			$result = $service->erase_user_data( $email, $calls );
		} while ( ! $result['done'] && $calls < 10 );

		remove_filter( 'simple_history/log/do_log', '__return_false' );

		$this->assertTrue( $result['done'], 'Erasure must report done.' );
		$this->assertSame( 3, $calls, '250 events in batches of 100 take three calls.' );

		$query_result = ( new \Simple_History\Log_Query() )->query(
			array(
				'user'                       => $user_id,
				'ungrouped'                  => true,
				'ignore_logger_capabilities' => true,
			)
		);

		$this->assertSame( 0, (int) $query_result['total_row_count'], 'No event may still point at the erased user.' );
	}

	/**
	 * GUARDRAIL (structural): every context key that can match a *third party's*
	 * event into a person's subject export by a person-identifying value — i.e.
	 * the `login` and `email` subject-key groups — MUST also be in the redaction
	 * key list. Otherwise an event pulled in via that key would render the third
	 * party's login/email into the "concerning you" message un-redacted.
	 *
	 * This reads the live, filtered key maps (the same the exporter uses), so a
	 * future logger or premium add-on that registers a new subject login/email key
	 * via `simple_history/privacy/subject_context_keys` is covered automatically —
	 * and this test fails the moment such a key is added without redaction support.
	 *
	 * The `id` group is intentionally excluded: numeric ids are used for match and
	 * for edit-link URLs (stripped by wp_strip_all_tags), not rendered as identity.
	 */
	public function test_all_subject_login_and_email_keys_are_redactable() {
		$this->reset_subject_key_cache();

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$subject_method = new ReflectionMethod( $service, 'get_subject_context_keys' );
		$subject_method->setAccessible( true );
		$identity_method = new ReflectionMethod( $service, 'get_identity_context_keys' );
		$identity_method->setAccessible( true );

		$subject  = $subject_method->invoke( $service );
		$identity = $identity_method->invoke( $service );

		$match_identity_keys = array_merge( $subject['login'], $subject['email'] );
		$not_redactable      = array_values( array_diff( $match_identity_keys, $identity ) );

		$this->assertSame(
			array(),
			$not_redactable,
			'Every subject login/email match key must also be a redaction key, or the third party it names leaks. Missing from redaction: ' . implode( ', ', $not_redactable )
		);
	}

	/**
	 * GUARDRAIL (behavioral): a subject-match key registered *after the fact* via
	 * the `simple_history/privacy/subject_context_keys` filter — i.e. how a new
	 * logger or premium add-on extends matching — is redacted when it holds a
	 * third party, end to end through the real export path.
	 *
	 * This proves the redaction key list is genuinely derived from the (filtered)
	 * subject-key map, not a stale hardcoded copy: register a brand-new login key,
	 * have a third party occupy it, and assert it is scrubbed from the exported
	 * "concerning you" message while the requester's own identifier survives.
	 */
	public function test_subject_key_registered_via_filter_is_redacted() {
		$req_login = 'filtreq-' . uniqid();
		$req_email = $req_login . '@example.com';
		$this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $req_login, 'user_email' => $req_email ) );

		$third_party = 'tpfilter-' . uniqid();
		$custom_key  = 'sh_test_custom_subject_login';

		// Simulate a future logger / premium add-on registering a new subject key.
		add_filter(
			'simple_history/privacy/subject_context_keys',
			static function ( $keys ) use ( $custom_key ) {
				$keys['login'][] = $custom_key;
				return $keys;
			}
		);

		// The service memoizes the key map; clear it so the new filter is seen.
		$this->reset_subject_key_cache();

		// Requester is matched as subject via a stock key (edited_user_login); the
		// third party occupies the newly-registered key and is named in the message.
		wp_set_current_user( 0 );
		$logger   = SimpleLogger()->info(
			'Profile of "{edited_user_login}" touched by "{' . $custom_key . '}"',
			array(
				'edited_user_login' => $req_login,
				$custom_key         => $third_party,
			)
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $req_email, 1 );

		$ids = wp_list_pluck( $result['data'], 'item_id' );
		$this->assertContains( 'sh-event-' . $event_id, $ids, 'Subject event must be exported.' );

		$message = $this->find_subject_message( $result, $event_id );
		$this->assertNotNull( $message, 'Subject event must carry a "concerning you" message.' );

		$this->assertStringNotContainsString( $third_party, $message, 'A third party named via a filter-registered subject key must be redacted.' );
		$this->assertStringContainsString( '[redacted]', $message, 'Redaction marker should be present.' );
		$this->assertStringContainsString( $req_login, $message, 'Requester own identifier must remain.' );
	}

	/**
	 * Erasing removes the plain `user_id`, `user_email` and `user_login` keys
	 * the User logger stores on a login event, next to the underscore keys.
	 */
	public function test_erase_removes_login_event_identity_keys() {
		$login   = 'loginerase-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );

		wp_set_current_user( 0 );
		do_action( 'wp_login', $login, new WP_User( $user_id ) );

		$event_id = $this->get_latest_event_id_by_context( 'user_login', $login );
		$this->assertGreaterThan( 0, $event_id, 'The login event must be logged.' );

		$before = $this->read_context( $event_id );
		$this->assertSame( $email, $before['user_email'] );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $email, 1 );

		$context = $this->read_context( $event_id );
		$this->assertArrayNotHasKey( 'user_email', $context );
		$this->assertArrayNotHasKey( 'user_login', $context );
		$this->assertArrayNotHasKey( 'user_id', $context );
		$this->assertArrayNotHasKey( '_user_login', $context );
		$this->assertArrayNotHasKey( '_user_email', $context );
		$this->assertSame( '0', $context['_user_id'] );
	}

	/**
	 * An admin's own event about another user keeps that other user's details
	 * when the admin's data is erased. Their own self-edit loses both sets.
	 */
	public function test_erase_keeps_other_users_data_in_own_events() {
		$admin_login = 'adminerase-' . uniqid();
		$admin_email = $admin_login . '@example.com';
		$admin_id    = $this->factory->user->create( array( 'role' => 'administrator', 'user_login' => $admin_login, 'user_email' => $admin_email ) );

		$other_login = 'otheruser-' . uniqid();
		$other_email = $other_login . '@example.com';
		$other_id    = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $other_login, 'user_email' => $other_email ) );

		$other_event_id = $this->log_event_as_actor(
			$admin_id,
			'Edited the profile for user {edited_user_login}',
			array(
				'edited_user_id'    => $other_id,
				'edited_user_login' => $other_login,
				'edited_user_email' => $other_email,
			)
		);

		$self_event_id = $this->log_event_as_actor(
			$admin_id,
			'Edited your profile',
			array(
				'edited_user_id'    => $admin_id,
				'edited_user_login' => strtoupper( $admin_login ),
				'edited_user_email' => strtoupper( $admin_email ),
			)
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $admin_email, 1 );

		$other_context = $this->read_context( $other_event_id );
		$this->assertSame( (string) $other_id, $other_context['edited_user_id'] );
		$this->assertSame( $other_login, $other_context['edited_user_login'] );
		$this->assertSame( $other_email, $other_context['edited_user_email'] );
		$this->assertArrayNotHasKey( '_user_login', $other_context );

		// Matched without case.
		$self_context = $this->read_context( $self_event_id );
		$this->assertArrayNotHasKey( 'edited_user_id', $self_context );
		$this->assertArrayNotHasKey( 'edited_user_login', $self_context );
		$this->assertArrayNotHasKey( 'edited_user_email', $self_context );
	}

	/**
	 * The value sweep removes any context value that is exactly the
	 * requester's email, login, display name, first or last name, ignoring
	 * case, and leaves partial matches, other values and short values alone.
	 */
	public function test_erase_sweeps_values_that_equal_requester_details() {
		$login   = 'sweeper-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create(
			array(
				'role'         => 'editor',
				'user_login'   => $login,
				'user_email'   => $email,
				'display_name' => 'Sweep Display Name',
				'first_name'   => 'Sweepfirst',
				'last_name'    => 'Al',
			)
		);

		$event_id = $this->log_event_as_actor(
			$user_id,
			'Did a thing',
			array(
				'custom_email'   => strtoupper( $email ),
				'custom_login'   => $login,
				'custom_display' => 'sweep display name',
				'custom_first'   => ' Sweepfirst ',
				'custom_last'    => 'Al',
				'custom_partial' => 'Sweep Display Name and more',
				'post_title'     => 'Hello world',
			)
		);

		// A comment the requester posted while logged in, under another name.
		$comment_event_id = $this->log_event_as_actor(
			$user_id,
			'Posted a comment',
			array(
				'comment_author'       => 'Nickname Here',
				'comment_author_email' => $email,
				'comment_author_url'   => 'https://example.com/me',
				'comment_author_IP'    => '198.51.100.x',
			)
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $email, 1 );

		$context = $this->read_context( $event_id );
		$this->assertArrayNotHasKey( 'custom_email', $context );
		$this->assertArrayNotHasKey( 'custom_login', $context );
		$this->assertArrayNotHasKey( 'custom_display', $context );
		$this->assertArrayNotHasKey( 'custom_first', $context );

		$comment = $this->read_context( $comment_event_id );
		$this->assertArrayNotHasKey( 'comment_author_email', $comment );
		$this->assertArrayNotHasKey( 'comment_author', $comment );
		$this->assertArrayNotHasKey( 'comment_author_url', $comment );
		$this->assertSame( '0.0.0.x', $comment['comment_author_IP'] );

		// Under 3 characters, so not swept.
		$this->assertSame( 'Al', $context['custom_last'] );
		$this->assertSame( 'Sweep Display Name and more', $context['custom_partial'] );
		$this->assertSame( 'Hello world', $context['post_title'] );
	}

	/**
	 * The requester's own events are redacted too: another user or a
	 * commenter named in the message is replaced, while the requester's own
	 * name, IP address and user agent stay.
	 */
	public function test_initiator_export_redacts_third_parties() {
		$admin_login = 'initadmin-' . uniqid();
		$admin_email = $admin_login . '@example.com';
		$admin_id    = $this->factory->user->create( array( 'role' => 'administrator', 'user_login' => $admin_login, 'user_email' => $admin_email ) );

		$other_login = 'initother-' . uniqid();
		$other_email = $other_login . '@example.com';

		$edit_event_id = $this->log_event_as_actor(
			$admin_id,
			'User {_user_login} edited {edited_user_login} ({edited_user_email})',
			array(
				'edited_user_id'         => 12345,
				'edited_user_login'      => $other_login,
				'edited_user_email'      => $other_email,
				'_server_remote_addr'    => '203.0.113.45',
				'server_http_user_agent' => 'Mozilla/5.0 (TestAgent)',
			)
		);

		$commenter_email = 'commenter-' . uniqid() . '@example.com';

		$comment_event_id = $this->log_event_as_actor(
			$admin_id,
			'Approved a comment by {comment_author} ({comment_author_email}), raw ' . $commenter_email,
			array(
				'comment_author'       => 'Commenter Person',
				'comment_author_email' => $commenter_email,
			)
		);

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->export_user_data( $admin_email, 1 );

		$edit_item    = $this->find_item( $result, $edit_event_id );
		$comment_item = $this->find_item( $result, $comment_event_id );

		$this->assertSame( 'simple-history', $edit_item['group_id'] );

		$edit_fields = wp_list_pluck( $edit_item['data'], 'value', 'name' );
		$this->assertStringNotContainsString( $other_login, $edit_fields['Message'] );
		$this->assertStringNotContainsString( $other_email, $edit_fields['Message'] );
		$this->assertStringContainsString( '[redacted]', $edit_fields['Message'] );
		$this->assertStringContainsString( $admin_login, $edit_fields['Message'], 'The requester\'s own login stays.' );
		$this->assertSame( 'Mozilla/5.0 (TestAgent)', $edit_fields['User agent'] );
		$this->assertNotSame( '', $edit_fields['IP address'] );

		$comment_blob = wp_json_encode( $comment_item );
		$this->assertStringNotContainsString( 'Commenter Person', $comment_blob );
		$this->assertStringNotContainsString( $commenter_email, $comment_blob );
	}

	/**
	 * Helper: log a comment event for a commenter without an account.
	 *
	 * @param int    $actor_id   Logged-in user, or 0 for the commenter themselves.
	 * @param string $name       Commenter name.
	 * @param string $email      Commenter email.
	 * @param string $request_ip Request IP stored with the event.
	 * @return int Event id.
	 */
	private function log_comment_event( $actor_id, $name, $email, $request_ip ) {
		wp_set_current_user( $actor_id );

		$logger = SimpleLogger()->info(
			'Comment by {comment_author} ({comment_author_email})',
			array(
				'comment_author'         => $name,
				'comment_author_email'   => $email,
				'comment_author_url'     => 'https://example.com/commenter',
				'comment_author_IP'      => '198.51.100.x',
				'comment_content'        => 'A comment',
				'_server_remote_addr'    => $request_ip,
				'server_http_user_agent' => 'Mozilla/5.0 (Agent ' . $actor_id . ')',
			)
		);

		return $logger->last_insert_id;
	}

	/**
	 * A commenter without an account is found by email: the export holds
	 * their comment events with their own name kept, and erasure removes
	 * their email, name and IP addresses. On an event an admin performed,
	 * the admin's own IP address and user agent stay.
	 */
	public function test_commenter_without_account_is_exported_and_erased() {
		$email    = 'guest-' . uniqid() . '@example.com';
		$name     = 'Guest Commenter ' . uniqid();
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'mod-' . uniqid() . '@example.com' ) );

		$own_event_id       = $this->log_comment_event( 0, $name, $email, '203.0.113.x' );
		$moderated_event_id = $this->log_comment_event( $admin_id, $name, strtoupper( $email ), '192.0.2.x' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$export  = $service->export_user_data( $email, 1 );

		$this->assertTrue( $export['done'] );

		$own_item = $this->find_item( $export, $own_event_id );
		$this->assertNotNull( $own_item, 'The commenter\'s own comment event must be exported.' );
		$this->assertNotNull( $this->find_item( $export, $moderated_event_id ), 'The moderated comment event must be exported.' );
		$this->assertSame( 'simple-history-subject', $own_item['group_id'] );
		$this->assertStringContainsString( $name, $this->find_subject_message( $export, $own_event_id ), 'The commenter\'s own name stays in their export.' );

		$result = $service->erase_user_data( $email, 1 );

		$this->assertTrue( $result['done'] );
		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );

		// Both are placeholders in the message, so they hold a marker.
		$own = $this->read_context( $own_event_id );
		$this->assertSame( '[removed]', $own['comment_author_email'] );
		$this->assertSame( '[removed]', $own['comment_author'] );
		$this->assertArrayNotHasKey( 'comment_author_url', $own );
		$this->assertArrayNotHasKey( 'server_http_user_agent', $own );
		$this->assertSame( '0.0.0.x', $own['comment_author_IP'] );
		$this->assertSame( '0.0.0.x', $own['_server_remote_addr'] );
		$this->assertSame( 'A comment', $own['comment_content'] );

		$moderated = $this->read_context( $moderated_event_id );
		$this->assertSame( '[removed]', $moderated['comment_author_email'] );
		$this->assertSame( '[removed]', $moderated['comment_author'] );
		$this->assertSame( '0.0.0.x', $moderated['comment_author_IP'] );
		$this->assertSame( '192.0.2.x', $moderated['_server_remote_addr'], 'The admin\'s IP address stays.' );
		$this->assertSame( 'Mozilla/5.0 (Agent ' . $admin_id . ')', $moderated['server_http_user_agent'] );
		$this->assertSame( (string) $admin_id, $moderated['_user_id'] );

		// Nothing left to match, so a second run finds nothing.
		$this->assertSame( array(), $service->export_user_data( $email, 1 )['data'] );
	}

	/**
	 * A failed login where someone without an account typed their email as
	 * the username is found, and the email and request details are removed.
	 */
	public function test_failed_login_with_email_as_username_without_account() {
		$email = 'nouser-' . uniqid() . '@example.com';

		wp_set_current_user( 0 );
		$logger   = SimpleLogger()->warning(
			'Failed to login with username "{failed_username}"',
			array(
				'failed_username'        => $email,
				'_server_remote_addr'    => '203.0.113.x',
				'server_http_user_agent' => 'Mozilla/5.0 (Guest)',
			)
		);
		$event_id = $logger->last_insert_id;

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$this->assertNotNull( $this->find_item( $service->export_user_data( $email, 1 ), $event_id ) );

		$service->erase_user_data( $email, 1 );

		$context = $this->read_context( $event_id );
		$this->assertSame( '[removed]', $context['failed_username'] );
		$this->assertArrayNotHasKey( 'server_http_user_agent', $context );
		$this->assertSame( '0.0.0.x', $context['_server_remote_addr'] );
	}

	/**
	 * Events others performed on a user lose the user's email address on
	 * erasure, and keep their login, user id and the other person's IP
	 * address as security evidence. Privacy logger events are left alone.
	 */
	public function test_erase_removes_email_from_others_events_and_keeps_login() {
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'subjadmin-' . uniqid() . '@example.com' ) );

		$login   = 'subjerase-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );

		$edit_event_id = $this->log_event_as_actor(
			$admin_id,
			'Edited the profile for user {edited_user_login}',
			array(
				'edited_user_id'      => $user_id,
				'edited_user_login'   => $login,
				'edited_user_email'   => $email,
				'_server_remote_addr' => '192.0.2.x',
			)
		);

		wp_set_current_user( 0 );
		$failed_event_id = SimpleLogger()->warning(
			'Failed to login with username "{login}"',
			array(
				'login'               => $login,
				'login_email'         => $email,
				'login_id'            => $user_id,
				'_server_remote_addr' => '203.0.113.x',
			)
		)->last_insert_id;

		$privacy_event_id = $this->log_privacy_request_event( $admin_id, $email );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->erase_user_data( $email, 1 );

		$this->assertTrue( $result['done'] );

		$edit = $this->read_context( $edit_event_id );
		$this->assertArrayNotHasKey( 'edited_user_email', $edit );
		$this->assertSame( $login, $edit['edited_user_login'] );
		$this->assertSame( (string) $user_id, $edit['edited_user_id'] );
		$this->assertSame( '192.0.2.x', $edit['_server_remote_addr'] );

		$failed = $this->read_context( $failed_event_id );
		$this->assertArrayNotHasKey( 'login_email', $failed );
		$this->assertSame( $login, $failed['login'] );
		$this->assertSame( (string) $user_id, $failed['login_id'] );
		$this->assertSame( '203.0.113.x', $failed['_server_remote_addr'], 'A failed login\'s IP address is security evidence.' );

		$privacy = $this->read_context( $privacy_event_id );
		$this->assertSame( $email, $privacy['user_email'], 'The privacy request record stays.' );
	}

	/**
	 * With the filter on, the login and user id go from others' events too.
	 */
	public function test_erase_login_and_id_in_others_events_filter() {
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'filtadmin-' . uniqid() . '@example.com' ) );

		$login   = 'filterase-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );

		$edit_event_id = $this->log_event_as_actor(
			$admin_id,
			'Edited the profile for user {edited_user_login}',
			array(
				'edited_user_id'    => $user_id,
				'edited_user_login' => $login,
				'edited_user_email' => $email,
			)
		);

		$login_only_event_id = $this->log_event_as_actor( $admin_id, 'Switched to {user_login_to}', array( 'user_login_to' => $login ) );

		add_filter( 'simple_history/privacy/erase_login_and_id_in_others_events', '__return_true' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $email, 1 );

		remove_filter( 'simple_history/privacy/erase_login_and_id_in_others_events', '__return_true' );

		$edit = $this->read_context( $edit_event_id );
		$this->assertArrayNotHasKey( 'edited_user_email', $edit );
		$this->assertSame( '[removed]', $edit['edited_user_login'] );
		$this->assertArrayNotHasKey( 'edited_user_id', $edit );
		$this->assertSame( '[removed]', $this->read_context( $login_only_event_id )['user_login_to'] );
	}

	/**
	 * A removed detail used as a placeholder in the message is stored as
	 * "[removed]", so the rendered message never shows a raw "{key}". Keys
	 * not in the message are deleted.
	 */
	public function test_erase_keeps_placeholders_readable() {
		$login   = 'placeholder-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_login' => $login, 'user_email' => $email, 'display_name' => 'Placeholder Person' ) );

		// The user edits their own profile; the User logger logs it with
		// "{edited_user_login}" and "{edited_user_email}" in the message.
		// rest_do_request() doesn't define REST_REQUEST in the test environment.
		wp_set_current_user( $user_id );
		add_filter( 'simple_history/is_rest_request', '__return_true' );
		$request = new WP_REST_Request( 'POST', "/wp/v2/users/{$user_id}" );
		$request->set_param( 'name', 'Placeholder Renamed' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		remove_filter( 'simple_history/is_rest_request', '__return_true' );
		$profile_event_id = $this->get_latest_event_id_by_context( 'edited_user_login', $login );
		$this->assertGreaterThan( 0, $profile_event_id, 'The profile edit must be logged.' );

		// A guest comment whose message uses {comment_author}.
		$guest_email    = 'placeguest-' . uniqid() . '@example.com';
		$guest_name     = 'Guest Placeholder ' . uniqid();
		$guest_event_id = $this->log_comment_event( 0, $guest_name, $guest_email, '203.0.113.x' );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$service->erase_user_data( $email, 1 );
		$service->erase_user_data( $guest_email, 1 );

		foreach ( array( $profile_event_id, $guest_event_id ) as $event_id ) {
			$row     = $this->get_row( $event_id );
			$message = wp_strip_all_tags( Simple_History::get_instance()->get_log_row_plain_text_output( $row ) );

			$this->assertStringNotContainsString( '{', $message, 'No raw placeholder in: ' . $message );
			$this->assertStringContainsString( '[removed]', $message );
			$this->assertStringNotContainsString( $login, $message );
			$this->assertStringNotContainsString( $guest_name, $message );
			$this->assertStringNotContainsString( $guest_email, $message );
		}

		$profile = $this->read_context( $profile_event_id );
		$this->assertStringNotContainsString( $login, implode( ' ', $profile ) );
		$this->assertStringNotContainsString( $email, implode( ' ', $profile ) );

		$guest = $this->read_context( $guest_event_id );
		$this->assertSame( '[removed]', $guest['comment_author'] );
		$this->assertArrayNotHasKey( 'comment_author_url', $guest, 'Keys not in the message are deleted.' );
	}

	/**
	 * An older event whose stored message lacks a placeholder that the
	 * logger's current template has still gets "[removed]" for that key,
	 * since the log renders from the current template.
	 */
	public function test_erase_checks_current_template_for_placeholders() {
		global $wpdb;

		$email = 'oldtemplate-' . uniqid() . '@example.com';
		$name  = 'Old Template Guest ' . uniqid();

		$admin_id = $this->factory->user->create( array( 'role' => 'administrator', 'user_email' => 'mod-' . uniqid() . '@example.com' ) );
		wp_set_current_user( $admin_id );

		$comments_logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimpleCommentsLogger' );
		$comments_logger->info_message(
			'comment_status_approve',
			array(
				'comment_post_title'   => 'A post',
				'comment_author'       => $name,
				'comment_author_email' => $email,
			)
		);
		$event_id = $comments_logger->last_insert_id;

		// Simulate a template from an older version, without the email.
		$wpdb->update(
			Simple_History::get_instance()->get_events_table_name(),
			array( 'message' => 'Approved a comment to "{comment_post_title}" by {comment_author}' ),
			array( 'id' => $event_id )
		);

		Simple_History::get_instance()->get_service( Privacy_Data_Handler::class )->erase_user_data( $email, 1 );

		$this->assertSame( '[removed]', $this->read_context( $event_id )['comment_author_email'] );

		$message = wp_strip_all_tags( Simple_History::get_instance()->get_log_row_plain_text_output( $this->get_row( $event_id ) ) );
		$this->assertStringNotContainsString( '{', $message, 'No raw placeholder in: ' . $message );
		$this->assertStringNotContainsString( $email, $message );
	}

	/**
	 * Helper: load one event as a Log_Query row.
	 *
	 * @param int $event_id Event id.
	 * @return object
	 */
	private function get_row( $event_id ) {
		\Simple_History\Helpers::clear_cache();

		$result = ( new \Simple_History\Log_Query() )->query(
			array(
				'post__in'                   => array( $event_id ),
				'ungrouped'                  => true,
				'ignore_logger_capabilities' => true,
			)
		);

		return $result['log_rows'][0];
	}

	/**
	 * Helper: create a user without logging the account creation, so event
	 * counts in a test are exact.
	 *
	 * @param array $args User args.
	 * @return int User id.
	 */
	private function create_user_without_logging( $args ) {
		add_filter( 'simple_history/log/do_log', '__return_false' );
		$user_id = $this->factory->user->create( $args );
		remove_filter( 'simple_history/log/do_log', '__return_false' );

		return $user_id;
	}

	/**
	 * The erasure messages name what was removed, with singular and plural
	 * forms, and never say "anonymized".
	 */
	public function test_erase_messages_singular_and_plural() {
		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );

		$admin_id = $this->create_user_without_logging( array( 'role' => 'administrator', 'user_email' => 'msgadmin-' . uniqid() . '@example.com' ) );

		// One own event and one event by someone else.
		$login   = 'msgone-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->create_user_without_logging( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );
		$this->log_event_as_user( $user_id, 'One own event' );
		$this->log_event_as_actor( $admin_id, 'Edited {edited_user_login}', array( 'edited_user_login' => $login, 'edited_user_email' => $email ) );

		$result = $service->erase_user_data( $email, 1 );

		$this->assertSame(
			array(
				'Simple History removed the name, email address, IP address and browser details from 1 log entry. The entry is kept as an audit record.',
				'Simple History removed the email address from 1 log entry about something others did. The entry is kept as an audit record.',
			),
			$result['messages']
		);

		// Two own events and two events by someone else.
		$login   = 'msgtwo-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->create_user_without_logging( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );
		$this->log_event_as_user( $user_id, 'First own event' );
		$this->log_event_as_user( $user_id, 'Second own event' );
		$this->log_event_as_actor( $admin_id, 'Edited {edited_user_login}', array( 'edited_user_login' => $login, 'edited_user_email' => $email ) );
		$this->log_event_as_actor( $admin_id, 'Edited {edited_user_login} again', array( 'edited_user_login' => $login, 'edited_user_email' => $email ) );

		$result = $service->erase_user_data( $email, 1 );

		$this->assertSame(
			array(
				'Simple History removed the name, email address, IP address and browser details from 2 log entries. The entries are kept as audit records.',
				'Simple History removed the email address from 2 log entries about something others did. The entries are kept as audit records.',
			),
			$result['messages']
		);

		// Without an account, every match gets the full message.
		$guest_email = 'msgguest-' . uniqid() . '@example.com';
		$this->log_comment_event( 0, 'Message Guest', $guest_email, '203.0.113.x' );

		$result = $service->erase_user_data( $guest_email, 1 );

		$this->assertSame(
			array( 'Simple History removed the name, email address, IP address and browser details from 1 log entry. The entry is kept as an audit record.' ),
			$result['messages']
		);
	}

	/**
	 * When the erase_enabled filter returns false, nothing is changed and
	 * WordPress is told the data was kept.
	 */
	public function test_erase_enabled_filter_keeps_the_log() {
		$login   = 'hold-' . uniqid();
		$email   = $login . '@example.com';
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber', 'user_login' => $login, 'user_email' => $email ) );
		$own_id  = $this->log_event_as_user( $user_id, 'Held event' );

		$guest_email    = 'holdguest-' . uniqid() . '@example.com';
		$guest_event_id = $this->log_comment_event( 0, 'Held Guest', $guest_email, '203.0.113.x' );

		$seen = array();
		$hold = static function ( $enabled, $email_address, $user ) use ( &$seen ) {
			$seen[] = array( $email_address, $user instanceof WP_User ? $user->ID : null );
			return false;
		};
		add_filter( 'simple_history/privacy/erase_enabled', $hold, 10, 3 );

		$service = Simple_History::get_instance()->get_service( Privacy_Data_Handler::class );
		$result  = $service->erase_user_data( $email, 1 );
		$guest   = $service->erase_user_data( $guest_email, 1 );

		remove_filter( 'simple_history/privacy/erase_enabled', $hold, 10 );

		$expected = array(
			'items_removed'  => false,
			'items_retained' => true,
			'messages'       => array( 'Simple History is set to keep its log unchanged for erasure requests, so no log entries were changed.' ),
			'done'           => true,
		);
		$this->assertSame( $expected, $result );
		$this->assertSame( $expected, $guest );
		$this->assertSame( array( array( $email, $user_id ), array( $guest_email, null ) ), $seen );

		$context = $this->read_context( $own_id );
		$this->assertSame( (string) $user_id, $context['_user_id'] );
		$this->assertSame( '203.0.113.45', $context['_server_remote_addr'] );
		$this->assertSame( $guest_email, $this->read_context( $guest_event_id )['comment_author_email'] );
		$this->assertLessThan( $guest_event_id, $this->get_latest_event_id_by_message( 'Removed personal details from the log for a personal data erasure request' ), 'No summary event is logged.' );
	}

	/**
	 * The Compliance section says an erasure can't be undone.
	 */
	public function test_compliance_section_warns_erasure_cannot_be_undone() {
		$service = Simple_History::get_instance()->get_service( \Simple_History\Services\Privacy_Settings_Page::class );

		ob_start();
		$service->render_compliance_section();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'can&#039;t be undone', $output );
		$this->assertStringContainsString( 'export it first', $output );
		$this->assertStringNotContainsString( 'anonymi', strtolower( $output ) );
	}

	/**
	 * Helper: log a Privacy logger event naming a request email.
	 *
	 * @param int    $actor_id Initiator user id.
	 * @param string $email    Request email.
	 * @return int Event id.
	 */
	private function log_privacy_request_event( $actor_id, $email ) {
		wp_set_current_user( $actor_id );

		$logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SH_Privacy_Logger' );
		$logger->info_message( 'data_erasure_request_added', array( 'user_email' => $email ) );

		return $this->get_latest_event_id_by_context( 'user_email', $email );
	}

	/**
	 * Helper: find an export item by event id.
	 *
	 * @param array $result   Export result.
	 * @param int   $event_id Event id.
	 * @return array|null
	 */
	private function find_item( $result, $event_id ) {
		foreach ( $result['data'] as $item ) {
			if ( $item['item_id'] === 'sh-event-' . $event_id ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Helper: id of the most recent event with the given context key and value.
	 *
	 * @param string $key   Context key.
	 * @param string $value Context value.
	 * @return int Event id, or 0.
	 */
	private function get_latest_event_id_by_context( $key, $value ) {
		global $wpdb;
		$contexts = Simple_History::get_instance()->get_contexts_table_name();

		$id = $wpdb->get_var(
			$wpdb->prepare( "SELECT history_id FROM {$contexts} WHERE `key` = %s AND value = %s ORDER BY history_id DESC LIMIT 1", $key, $value )
		);

		return $id ? (int) $id : 0;
	}
}
