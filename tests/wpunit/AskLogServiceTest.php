<?php

use Simple_History\Simple_History;
use Simple_History\Services\Ask_Log_Service;

/**
 * "Ask the log": a question turned into log filters by the site's AI provider.
 *
 * The provider is never called here. The tests cover what the plugin does
 * around it: what is sent, how the answer is checked before it reaches the
 * query, and who may ask.
 *
 * @coversDefaultClass Simple_History\Services\Ask_Log_Service
 */
class AskLogServiceTest extends \Codeception\TestCase\WPTestCase {
	/** @var Ask_Log_Service */
	private $service;

	/**
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		$this->service = new Ask_Log_Service( Simple_History::get_instance() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		remove_all_filters( 'simple_history/ask_log/site_supports_questions' );
		remove_all_filters( 'simple_history/ask_log/pre_ai_response' );

		parent::tearDown();
	}

	/**
	 * An answer from the model with every field empty.
	 *
	 * @param array $overrides Fields to set.
	 * @return array
	 */
	private function answer( $overrides = [] ) {
		return array_merge(
			[
				'date_preset'      => '',
				'date_from'        => '',
				'date_to'          => '',
				'message_type_ids' => [],
				'search_text'      => '',
				'user_names'       => [],
				'current_user'     => false,
				'exclude_current_user' => false,
				'exclude_message_type_ids' => [],
				'exclude_user_names' => [],
				'levels'           => [],
				'initiators'       => [],
				'roles'            => [],
				'exclude_levels'      => [],
				'exclude_initiators'  => [],
				'exclude_roles'       => [],
				'exclude_search_text' => '',
				'not_applied'      => [],
			],
			$overrides
		);
	}

	/**
	 * @covers ::answer_to_filters
	 */
	public function test_values_not_in_the_catalog_are_dropped() {
		$catalog = $this->service->get_filter_catalog();

		$result = $this->service->answer_to_filters(
			$this->answer(
				[
					'message_type_ids' => [ 0, 99999, 'x' ],
					'levels'           => [ 'warning', 'catastrophic' ],
					'initiators'       => [ 'wp_cli', 'robot' ],
					'roles'            => [ 'administrator', 'overlord' ],
					'date_preset'      => 'lastdays:7',
				]
			),
			$catalog
		);

		$filters = $result['filters'];

		$this->assertCount( 1, $filters['messages'] );
		$this->assertSame( $catalog['message_types'][0]['search_options'], $filters['messages'][0]['search_options'] );
		$this->assertSame( [ 'warning' ], $filters['levels'] );
		$this->assertCount( 1, $filters['initiator'] );
		$this->assertSame( 'wp_cli', $filters['initiator'][0]['initiator_key'] );
		$this->assertSame( [ 'administrator' ], $filters['roles'] );
		$this->assertSame( 'lastdays:7', $filters['date'] );
	}

	/**
	 * @covers ::answer_to_filters
	 */
	public function test_custom_range_is_checked_and_ordered() {
		$catalog = $this->service->get_filter_catalog();

		$reversed = $this->service->answer_to_filters(
			$this->answer(
				[
					'date_preset' => 'customRange',
					'date_from'   => '2026-12-21',
					'date_to'     => '2026-12-15',
				]
			),
			$catalog
		)['filters'];

		$this->assertSame( 'customRange', $reversed['date'] );
		$this->assertSame( '2026-12-15', $reversed['from'] );
		$this->assertSame( '2026-12-21', $reversed['to'] );

		$invalid = $this->service->answer_to_filters(
			$this->answer(
				[
					'date_preset' => 'customRange',
					'date_from'   => '2026-02-30',
					'date_to'     => 'yesterday',
				]
			),
			$catalog
		)['filters'];

		$this->assertSame( '', $invalid['date'] );
		$this->assertSame( '', $invalid['from'] );
	}

	/**
	 * Names are matched to users on the site after the answer comes back.
	 *
	 * @covers ::answer_to_filters
	 * @covers ::find_users
	 */
	public function test_user_names_are_matched_locally() {
		$anna_id = self::factory()->user->create(
			[
				'user_login'   => 'anna_editor',
				'display_name' => 'Anna Svensson',
				'user_email'   => 'anna@example.org',
			]
		);

		$result = $this->service->answer_to_filters(
			$this->answer( [ 'user_names' => [ 'Anna Svensson', 'Nobody Atall' ] ] ),
			$this->service->get_filter_catalog()
		);

		$this->assertSame( [ (string) $anna_id ], array_column( $result['filters']['users'], 'id' ) );
		$this->assertSame( 'Anna Svensson (anna@example.org)', $result['filters']['users'][0]['value'] );
		$this->assertCount( 1, $result['user_messages'] );
		$this->assertStringContainsString( 'No user found for “Nobody Atall”', $result['user_messages'][0] );
		$this->assertSame( [], $result['not_applied'] );
	}

	/**
	 * A name matching more users than it can tell apart is not used.
	 *
	 * @covers ::find_users
	 */
	public function test_name_matching_too_many_users_is_not_used() {
		for ( $i = 1; $i <= Ask_Log_Service::MAX_MATCHED_USERS + 1; $i++ ) {
			self::factory()->user->create( [ 'user_login' => 'jonasson' . $i ] );
		}

		$result = $this->service->answer_to_filters(
			$this->answer( [ 'user_names' => [ 'jonasson' ] ] ),
			$this->service->get_filter_catalog()
		);

		$this->assertSame( [], $result['filters']['users'] );
		$this->assertCount( 1, $result['user_messages'] );
		$this->assertStringContainsString( 'Several users match “jonasson”', $result['user_messages'][0] );
	}

	/**
	 * The same goes for people who share a full name.
	 *
	 * @covers ::find_users
	 */
	public function test_full_name_shared_by_too_many_users_is_not_used() {
		self::factory()->user->create_many( Ask_Log_Service::MAX_MATCHED_USERS + 1, [ 'display_name' => 'Kim Berg' ] );

		$result = $this->service->answer_to_filters(
			$this->answer( [ 'user_names' => [ 'Kim Berg' ] ] ),
			$this->service->get_filter_catalog()
		);

		$this->assertSame( [], $result['filters']['users'] );
		$this->assertStringContainsString( 'Several users match “Kim Berg”', $result['user_messages'][0] );
	}

	/**
	 * The log page keeps its filters when the answer has none.
	 *
	 * @covers ::answer_to_filters
	 */
	public function test_has_filters() {
		$catalog = $this->service->get_filter_catalog();

		foreach (
			[
				[ false, [] ],
				[ false, [ 'not_applied' => [ 'compared with last month' ] ] ],
				[ false, [ 'user_names' => [ 'Nobody Atall' ] ] ],
				[ false, [ 'message_type_ids' => [ 99999 ] ] ],
				[ true, [ 'date_preset' => 'allDates' ] ],
				[ true, [ 'search_text' => 'Akismet' ] ],
				[ true, [ 'exclude_current_user' => true ] ],
				[ true, [ 'exclude_message_type_ids' => [ 0 ] ] ],
				[ true, [ 'exclude_levels' => [ 'debug' ] ] ],
				[ true, [ 'exclude_search_text' => 'Akismet' ] ],
				[ false, [ 'exclude_user_names' => [ 'Nobody Atall' ] ] ],
			] as [ $expected, $overrides ]
		) {
			$result = $this->service->answer_to_filters( $this->answer( $overrides ), $catalog );

			$this->assertSame( $expected, $result['has_filters'], wp_json_encode( $overrides ) );
		}
	}

	/**
	 * The provider's own error is kept apart from the text that says what to do.
	 *
	 * @covers ::rest_ask
	 */
	public function test_rest_ask_provider_error() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true' );

		$service = new class( Simple_History::get_instance() ) extends Ask_Log_Service {
			protected function get_ai_response( $question, $system_instruction, $schema ) {
				return new WP_Error( 'provider', 'Out of credits' );
			}
		};

		$request = new WP_REST_Request( 'POST', '/simple-history/v1/ask-log' );
		$request->set_param( 'question', 'Any errors?' );

		$response = $service->rest_ask( $request );

		$this->assertWPError( $response );
		$this->assertStringNotContainsString( 'Out of credits', $response->get_error_message() );
		$this->assertSame( 'Out of credits', $response->get_error_data()['provider_message'] );
	}

	/**
	 * @covers ::answer_to_filters
	 */
	public function test_current_user_flag_selects_the_asker() {
		$result = $this->service->answer_to_filters(
			$this->answer( [ 'current_user' => true ] ),
			$this->service->get_filter_catalog()
		);

		$this->assertSame( [ (string) get_current_user_id() ], array_column( $result['filters']['users'], 'id' ) );
	}

	/**
	 * "Not me" leaves out the asker, unless the question is also about them.
	 *
	 * @covers ::answer_to_filters
	 */
	public function test_exclude_current_user() {
		$catalog = $this->service->get_filter_catalog();

		$filters = $this->service->answer_to_filters( $this->answer( [ 'exclude_current_user' => true ] ), $catalog )['filters'];

		$this->assertTrue( $filters['exclude_current_user'] );
		$this->assertSame( [], $filters['users'] );

		$filters = $this->service->answer_to_filters(
			$this->answer(
				[
					'exclude_current_user' => true,
					'current_user'         => true,
				]
			),
			$catalog
		)['filters'];

		$this->assertFalse( $filters['exclude_current_user'] );
		$this->assertFalse( $this->service->answer_to_filters( $this->answer(), $catalog )['filters']['exclude_current_user'] );
	}

	/**
	 * Levels, initiators, roles and words can be left out too.
	 *
	 * @covers ::answer_to_filters
	 */
	public function test_exclude_levels_initiators_roles_and_words() {
		$filters = $this->service->answer_to_filters(
			$this->answer(
				[
					'levels'              => [ 'error' ],
					// Asked for and left out at once: asking wins.
					'exclude_levels'      => [ 'debug', 'debug', 'error', 'catastrophic', 7 ],
					'exclude_initiators'  => [ 'wp_cli', 'robot' ],
					'exclude_roles'       => [ 'editor', 'overlord' ],
					'exclude_search_text' => ' <b>Akismet</b> ',
				]
			),
			$this->service->get_filter_catalog()
		)['filters'];

		$this->assertSame( [ 'error' ], $filters['levels'] );
		$this->assertSame( [ 'debug' ], $filters['exclude_levels'] );
		$this->assertSame( [ 'wp_cli' ], array_column( $filters['exclude_initiator'], 'initiator_key' ) );
		$this->assertSame( [ 'editor' ], $filters['exclude_roles'] );
		$this->assertSame( 'Akismet', $filters['exclude_q'] );
	}

	/**
	 * Users to leave out are matched on this site, like users to show.
	 *
	 * @covers ::answer_to_filters
	 * @covers ::match_user_names
	 */
	public function test_exclude_users() {
		$anna_id = self::factory()->user->create( [ 'display_name' => 'Anna Svensson' ] );
		$erik_id = self::factory()->user->create( [ 'display_name' => 'Erik Holm' ] );
		$me      = wp_get_current_user();

		$result = $this->service->answer_to_filters(
			$this->answer(
				[
					'user_names'         => [ 'Erik Holm' ],
					'exclude_user_names' => [ 'Anna Svensson', 'Erik Holm', $me->user_login, 'Nobody Atall' ],
				]
			),
			$this->service->get_filter_catalog()
		);

		$filters = $result['filters'];

		$this->assertSame( [ (string) $erik_id ], array_column( $filters['users'], 'id' ) );
		$this->assertSame( [ (string) $anna_id ], array_column( $filters['exclude_users'], 'id' ) );
		$this->assertTrue( $filters['exclude_current_user'], 'Leaving yourself out by name is "Hide my own events".' );
		$this->assertCount( 1, $result['user_messages'] );
	}

	/**
	 * @covers ::answer_to_filters
	 */
	public function test_exclude_message_types() {
		$catalog = $this->service->get_filter_catalog();

		$filters = $this->service->answer_to_filters(
			$this->answer( [ 'exclude_message_type_ids' => [ 1, 1, 99999, 'x' ] ] ),
			$catalog
		)['filters'];

		$this->assertSame(
			[
				[
					'value'          => $catalog['message_types'][1]['label'],
					'search_options' => $catalog['message_types'][1]['search_options'],
				],
			],
			$filters['exclude_messages']
		);
		$this->assertSame( [], $filters['messages'] );
	}

	/**
	 * Every field the schema has is required, which providers with strict
	 * schemas insist on.
	 *
	 * @covers ::get_response_schema
	 */
	public function test_schema_requires_every_field() {
		$schema = $this->service->get_response_schema( $this->service->get_filter_catalog() );

		$this->assertSame( array_keys( $schema['properties'] ), $schema['required'] );
		$this->assertSame( array_keys( $this->answer() ), $schema['required'] );
	}

	/**
	 * What goes to the provider names filters, never users.
	 *
	 * @covers ::get_system_instruction
	 */
	public function test_system_instruction_contains_no_users() {
		self::factory()->user->create(
			[
				'user_login'   => 'secret_login_name',
				'display_name' => 'Secret Display Name',
				'user_email'   => 'secret@example.org',
			]
		);

		$instruction = $this->service->get_system_instruction( $this->service->get_filter_catalog() );

		$this->assertStringNotContainsString( 'secret_login_name', $instruction );
		$this->assertStringNotContainsString( 'Secret Display Name', $instruction );
		$this->assertStringNotContainsString( 'secret@example.org', $instruction );
		$this->assertStringContainsString( 'Message types:', $instruction );
	}

	/**
	 * @covers ::rest_ask
	 */
	public function test_rest_ask_returns_filters_from_the_answer() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true' );
		add_filter(
			'simple_history/ask_log/pre_ai_response',
			fn() => "```json\n" . wp_json_encode(
				$this->answer(
					[
						'levels'      => [ 'error' ],
						'explanation' => 'Errors by Anna.',
					]
				)
			) . "\n```"
		);

		$request = new WP_REST_Request( 'POST', '/simple-history/v1/ask-log' );
		$request->set_param( 'question', 'Any errors?' );

		$response = $this->service->rest_ask( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( [ 'error' ], $response->get_data()['filters']['levels'] );
		$this->assertTrue( $response->get_data()['has_filters'] );
		$this->assertStringNotContainsString( 'Errors by Anna', wp_json_encode( $response->get_data() ), 'The AI does not describe its own answer.' );
	}

	/**
	 * @covers ::rest_ask
	 */
	public function test_rest_ask_rejects_an_answer_that_is_not_json() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true' );
		add_filter( 'simple_history/ask_log/pre_ai_response', fn() => 'Sure! Here are your filters.' );

		$request = new WP_REST_Request( 'POST', '/simple-history/v1/ask-log' );
		$request->set_param( 'question', 'Any errors?' );

		$response = $this->service->rest_ask( $request );

		$this->assertWPError( $response );
		$this->assertSame( 'simple_history_ask_log_bad_answer', $response->get_error_code() );
	}

	/**
	 * @covers ::rest_ask
	 */
	public function test_rest_ask_without_provider_is_an_error() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_false' );

		$request = new WP_REST_Request( 'POST', '/simple-history/v1/ask-log' );
		$request->set_param( 'question', 'Any errors?' );

		$response = $this->service->rest_ask( $request );

		$this->assertWPError( $response );
		$this->assertSame( 'simple_history_ask_log_unavailable', $response->get_error_code() );
	}

	/**
	 * @covers ::rest_permission_check
	 */
	public function test_only_administrators_may_ask() {
		$this->assertTrue( $this->service->rest_permission_check() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->assertWPError( $this->service->rest_permission_check() );
	}

	/**
	 * @covers ::add_search_options_data
	 */
	public function test_search_options_only_say_whether_the_user_may_ask() {
		// No support check here: /search-options holds up the log page.
		add_filter( 'simple_history/ask_log/site_supports_questions', fn() => $this->fail( 'Support was checked.' ) );

		$this->assertSame( [ 'enabled' => true ], $this->service->add_search_options_data( [] )['ask_log'] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->assertSame( [ 'enabled' => false ], $this->service->add_search_options_data( [] )['ask_log'] );
	}

	/**
	 * @covers ::rest_status
	 */
	public function test_status_says_whether_a_provider_can_answer() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_false' );

		$data = $this->service->rest_status()->get_data();

		$this->assertFalse( $data['available'] );
		$this->assertSame( [], $data['examples'] );

		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true', 20 );

		$this->assertTrue( $this->service->rest_status()->get_data()['available'] );
	}

	/**
	 * Skip on WordPress before 7.0, which has no AI client or Connectors screen.
	 */
	private function skip_without_connectors() {
		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_get_connectors' ) ) {
			$this->markTestSkipped( 'Needs WordPress 7.0.' );
		}
	}

	/**
	 * @covers ::should_show_connect_hint
	 */
	public function test_no_connect_hint_before_wordpress_7() {
		if ( function_exists( 'wp_get_connectors' ) ) {
			$this->markTestSkipped( 'Needs WordPress before 7.0.' );
		}

		$data = $this->service->rest_status()->get_data();

		$this->assertFalse( $data['available'] );
		$this->assertFalse( $data['show_connect_hint'] );
		$this->assertSame( '', $data['connectors_url'] );
	}

	/**
	 * @covers ::rest_status
	 * @covers ::rest_dismiss_hint
	 */
	public function test_connect_hint_is_shown_until_the_user_hides_it() {
		$this->skip_without_connectors();
		set_transient( Ask_Log_Service::SUPPORT_TRANSIENT, 'no', HOUR_IN_SECONDS );

		$data = $this->service->rest_status()->get_data();

		$this->assertTrue( $data['show_connect_hint'] );
		$this->assertStringEndsWith( '/wp-admin/options-connectors.php', $data['connectors_url'] );

		$this->service->rest_dismiss_hint();
		$this->assertFalse( $this->service->rest_status()->get_data()['show_connect_hint'] );

		// Hidden for that user only.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( $this->service->rest_status()->get_data()['show_connect_hint'] );
	}

	/**
	 * @covers ::rest_status
	 */
	public function test_no_connect_hint_with_a_provider() {
		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true' );

		$this->assertFalse( $this->service->rest_status()->get_data()['show_connect_hint'] );
	}

	/**
	 * The check against the real WordPress AI client, with a made-up provider.
	 *
	 * The builder's methods are magic, so a check that only works on declared
	 * methods says no to every provider. Only the real client shows that.
	 *
	 * @covers ::site_supports_questions
	 * @covers ::has_connected_provider
	 */
	public function test_connected_provider_makes_the_box_available() {
		$this->skip_without_connectors();

		require_once codecept_root_dir( 'tests/_support/ask-log-fake-ai-provider.php' );

		$registry = \WordPress\AiClient\AiClient::defaultRegistry();

		if ( ! $registry->hasProvider( 'sh-fake' ) ) {
			$registry->registerProvider( Ask_Log_Fake_AI_Provider::class );
		}

		delete_transient( Ask_Log_Service::SUPPORT_TRANSIENT );
		$this->assertFalse( Ask_Log_Service::site_supports_questions() );

		Ask_Log_Fake_AI_Provider::$is_configured = true;
		delete_transient( Ask_Log_Service::SUPPORT_TRANSIENT );

		try {
			$data = $this->service->rest_status()->get_data();
		} finally {
			Ask_Log_Fake_AI_Provider::$is_configured = false;
		}

		$this->assertTrue( $data['available'] );
		$this->assertFalse( $data['show_connect_hint'] );
	}

	/**
	 * A key that is saved but does not work gets its own text, and is checked
	 * again after a minute instead of 15.
	 *
	 * @covers ::has_connected_provider
	 */
	public function test_connected_provider_that_cannot_answer() {
		$this->skip_without_connectors();

		$settings = [];

		foreach ( wp_get_connectors() as $connector ) {
			if ( $connector['type'] === 'ai_provider' && ! empty( $connector['authentication']['setting_name'] ) ) {
				$settings[] = $connector['authentication']['setting_name'];
			}
		}

		$this->assertNotEmpty( $settings );
		$this->assertFalse( Ask_Log_Service::has_connected_provider() );

		update_option( $settings[0], 'not-a-real-key' );
		$data = $this->service->rest_status()->get_data();

		$this->assertTrue( $data['show_connect_hint'] );
		$this->assertTrue( $data['has_connected_provider'] );
		$this->assertLessThanOrEqual( time() + MINUTE_IN_SECONDS, (int) get_option( '_transient_timeout_' . Ask_Log_Service::SUPPORT_TRANSIENT ) );
	}

	/**
	 * Connecting a provider would not help where AI or the box is turned off.
	 *
	 * @covers ::should_show_connect_hint
	 */
	public function test_no_connect_hint_when_switched_off() {
		$this->skip_without_connectors();
		set_transient( Ask_Log_Service::SUPPORT_TRANSIENT, 'no', HOUR_IN_SECONDS );

		add_filter( 'wp_supports_ai', '__return_false' );
		$this->assertFalse( Ask_Log_Service::should_show_connect_hint() );
		remove_filter( 'wp_supports_ai', '__return_false' );

		$this->assertTrue( Ask_Log_Service::should_show_connect_hint() );

		add_filter( 'simple_history/ask_log/site_supports_questions', '__return_false' );
		$this->assertFalse( Ask_Log_Service::should_show_connect_hint() );
	}

	/**
	 * @covers ::get_system_instruction
	 */
	public function test_system_instruction_uses_the_askers_date() {
		$catalog = $this->service->get_filter_catalog();

		$this->assertStringContainsString( 'Today is 2026-12-24 (Thursday)', $this->service->get_system_instruction( $catalog, '2026-12-24' ) );
		$this->assertStringContainsString( 'Today is ' . current_datetime()->format( 'Y-m-d' ), $this->service->get_system_instruction( $catalog, 'not a date' ) );
	}

	/**
	 * @covers ::on_option_changed
	 */
	public function test_support_cache_is_cleared_when_a_connector_changes() {
		set_transient( Ask_Log_Service::SUPPORT_TRANSIENT, 'yes', HOUR_IN_SECONDS );

		$this->service->on_option_changed( 'blogname' );
		$this->assertSame( 'yes', get_transient( Ask_Log_Service::SUPPORT_TRANSIENT ) );

		$this->service->on_option_changed( 'connectors_ai_openai_api_key' );
		$this->assertFalse( get_transient( Ask_Log_Service::SUPPORT_TRANSIENT ) );
	}
}
