<?php

namespace Simple_History\Services;

use Simple_History\Helpers;
use Simple_History\Log_Initiators;
use Simple_History\Log_Levels;
use Simple_History\Log_Query;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Ask the log a question in plain language (experimental).
 *
 * The user types a question on the event log page, for example "who
 * deactivated a plugin last week?". The question goes to the AI provider the
 * site owner connected in WordPress (Settings → Connectors), together with a
 * description of the log's filters. The provider answers with filter values
 * only, and the log page applies them like any other filter.
 *
 * No log data is sent: not events, not the user list. What leaves the site is
 * the question as typed, today's date and the available filter options (log
 * levels, initiators, roles and message types, which say which plugins are
 * installed). WordPress adds the site's address and its own version, in the
 * User-Agent header it puts on outgoing requests. A user named in the question
 * is matched to a user on this site after the answer comes back, never by
 * sending users to the AI.
 *
 * Everything the AI returns is checked against the same lists before it is
 * used, so a made-up message type or role is dropped and reported as not
 * applied instead of reaching the query.
 *
 * Needs the WordPress AI client (WordPress 7.0+) and a connected provider.
 * Without a provider the same link on the log page opens a short hint about
 * what can be done and where to connect one, which each user can hide for
 * good. On older WordPress, or where AI is switched off, nothing is shown.
 */
class Ask_Log_Service extends Service {
	/**
	 * Longest question accepted, in characters.
	 *
	 * Long enough for any real question, short enough that the box cannot be
	 * used to paste a document into the site owner's AI account.
	 */
	const MAX_QUESTION_LENGTH = 300;

	/**
	 * User meta key set when the user has hidden the hint about connecting a provider.
	 */
	const HINT_DISMISSED_USER_META_KEY = 'simple_history_ask_log_hint_dismissed';

	/**
	 * Most users a name in the question may match.
	 */
	const MAX_MATCHED_USERS = 3;

	/**
	 * The date presets the log page's date filter offers.
	 *
	 * Anything else is sent as a custom range.
	 */
	const DATE_PRESETS = [
		'allDates',
		'lastdays:1',
		'yesterday',
		'lastdays:7',
		'lastdays:14',
		'lastdays:30',
		'lastdays:60',
		'customRange',
	];

	/** @inheritdoc */
	public function loaded() {
		if ( ! Helpers::experimental_features_is_enabled() ) {
			return;
		}

		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_filter( 'simple_history/search_options_data', [ $this, 'add_search_options_data' ] );
		add_action( 'added_option', [ $this, 'on_option_changed' ] );
		add_action( 'updated_option', [ $this, 'on_option_changed' ] );
		add_action( 'deleted_option', [ $this, 'on_option_changed' ] );
	}

	/**
	 * Transient that holds whether the site supports questions.
	 */
	const SUPPORT_TRANSIENT = 'simple_history_ask_log_supported';

	/**
	 * Whether this site can answer questions at all.
	 *
	 * Checks for the AI client (WordPress 7.0+), that AI is not switched off
	 * for the site, and that a connected provider has a model that can take
	 * a question as it will be sent: with a system instruction, a token limit
	 * and a JSON schema. The AI client matches those against what each model
	 * says it supports, so a check without them could pass for a model that
	 * then turns every question down.
	 *
	 * Whether AI is allowed is asked on every call: plugins can switch it off
	 * per user or per request with the wp_supports_ai filter. Only the model
	 * check is cached, for 15 minutes, or one minute when a provider is
	 * connected but can't answer. Finding out which models a provider
	 * has can mean asking the provider for its model list, and the AI client
	 * keeps that list only in the object cache, which most sites lose after
	 * each request. The cache is cleared when a connector setting changes; a
	 * key added as a constant or environment variable shows within 15 minutes.
	 *
	 * @return bool
	 */
	public static function site_supports_questions() {
		$supported = false;

		if ( function_exists( 'wp_supports_ai' ) && function_exists( 'wp_ai_client_prompt' ) && wp_supports_ai() ) {
			$cached = get_transient( self::SUPPORT_TRANSIENT );

			if ( $cached === 'yes' || $cached === 'no' ) {
				$supported = $cached === 'yes';
			} else {
				$supported = self::check_model_supports_questions();

				// A connected provider that can't answer may only have been
				// out of reach for a moment, so ask again soon.
				$is_temporary = ! $supported && self::has_connected_provider();

				set_transient( self::SUPPORT_TRANSIENT, $supported ? 'yes' : 'no', $is_temporary ? MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
			}
		}

		/**
		 * Filters whether the "Ask the log" box is available on this site.
		 *
		 * @since 5.40.0
		 *
		 * @param bool $supported Whether a connected AI provider can answer questions.
		 */
		return (bool) apply_filters( 'simple_history/ask_log/site_supports_questions', $supported );
	}

	/**
	 * Whether an AI provider has a key, without asking the provider anything.
	 *
	 * Says nothing about whether the key works. Same places as WordPress
	 * looks: environment variable, constant, then the saved setting.
	 *
	 * @return bool
	 */
	public static function has_connected_provider() {
		if ( ! function_exists( 'wp_get_connectors' ) ) {
			return false;
		}

		foreach ( wp_get_connectors() as $connector ) {
			if ( ( $connector['type'] ?? '' ) !== 'ai_provider' ) {
				continue;
			}

			$auth          = $connector['authentication'] ?? [];
			$env_var_name  = $auth['env_var_name'] ?? '';
			$constant_name = $auth['constant_name'] ?? '';
			$setting_name  = $auth['setting_name'] ?? '';

			if (
				( $env_var_name && getenv( $env_var_name ) )
				|| ( $constant_name && defined( $constant_name ) && constant( $constant_name ) )
				|| ( $setting_name && get_option( $setting_name, '' ) )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether to tell the current user that a provider can be connected.
	 *
	 * For sites where questions would work if there was a provider. So not
	 * before WordPress 7.0, which has no Connectors screen, and not where AI
	 * or this box is switched off: connecting a provider would not help there.
	 *
	 * Only call this when site_supports_questions() is false.
	 *
	 * @return bool
	 */
	public static function should_show_connect_hint() {
		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_get_connectors' ) || ! wp_supports_ai() ) {
			return false;
		}

		// Would the box show with a provider connected? A site that has turned
		// it off with the filter answers no here too.
		/** This filter is documented in inc/services/class-ask-log-service.php */
		if ( ! apply_filters( 'simple_history/ask_log/site_supports_questions', true ) ) {
			return false;
		}

		return ! get_user_meta( get_current_user_id(), self::HINT_DISMISSED_USER_META_KEY, true );
	}

	/**
	 * Ask the AI client whether a model can take a question, without sending it.
	 *
	 * The instruction and schema are stand-ins: the AI client looks at which
	 * options a request uses, not at their content, and the real ones depend
	 * on the current user.
	 *
	 * @return bool
	 */
	protected static function check_model_supports_questions() {
		try {
			$builder = self::configure_builder(
				self::new_prompt_builder( 'Who logged in today?' ),
				'Answer with filters for an activity log.',
				[
					'type'       => 'object',
					'properties' => [
						'search_text' => [ 'type' => 'string' ],
					],
				]
			);

			// No method_exists() here: the builder's methods are magic, so it
			// says no to every one of them. A missing method throws instead.
			return (bool) $builder->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Forget the cached support answer when a connector setting changes.
	 *
	 * Connector keys are stored in options named "connectors_*", so
	 * connecting or disconnecting a provider shows or hides the box at once
	 * instead of up to an hour later.
	 *
	 * @param string $option Option name.
	 */
	public function on_option_changed( $option ) {
		if ( strpos( (string) $option, 'connectors_' ) !== 0 ) {
			return;
		}

		delete_transient( self::SUPPORT_TRANSIENT );
	}

	/**
	 * Set the options a question is sent with.
	 *
	 * Shared by the support check and the real request, so the check tests
	 * what will be sent. No temperature: reasoning models refuse any other
	 * value than their own, and the JSON schema already keeps the answer in
	 * shape. The token limit leaves room for models that think before they
	 * answer; the answer itself is a few hundred tokens.
	 *
	 * @param \WP_AI_Client_Prompt_Builder $builder            Builder.
	 * @param string                       $system_instruction System instruction.
	 * @param array                        $schema             JSON schema of the answer.
	 * @return \WP_AI_Client_Prompt_Builder
	 */
	protected static function configure_builder( $builder, $system_instruction, $schema ) {
		return $builder
			->using_system_instruction( $system_instruction )
			->using_max_tokens( 4000 )
			->as_json_response( $schema );
	}

	/**
	 * Whether the current user may ask questions.
	 *
	 * Administrators only: every question is paid for by the site owner's AI
	 * account, and resolving a name to a user needs `list_users`.
	 *
	 * @return bool
	 */
	public static function current_user_can_ask() {
		return Helpers::current_user_can_view_history()
			&& current_user_can( 'manage_options' )
			&& current_user_can( 'list_users' );
	}

	/**
	 * Tell the log page whether to load the box.
	 *
	 * Only a cheap capability check here: /search-options holds up the whole
	 * log page, and the dashboard widget asks for it too. The box fetches
	 * whether a provider can answer, and the examples, from GET /ask-log
	 * once it is on screen.
	 *
	 * @param array $data Search options data.
	 * @return array
	 */
	public function add_search_options_data( $data ) {
		$data['ask_log'] = [
			'enabled' => self::current_user_can_ask(),
		];

		return $data;
	}

	/**
	 * Whether the box can be used, with examples: GET /ask-log.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_status() {
		$available = self::site_supports_questions();
		$show_hint = ! $available && self::should_show_connect_hint();

		return rest_ensure_response(
			[
				'available'                => $available,
				'examples'                 => $available ? $this->get_example_questions() : [],
				'show_connect_hint'        => $show_hint,
				// Connected but not usable gets its own text in the hint.
				'has_connected_provider'   => $show_hint && self::has_connected_provider(),
				'connectors_url'           => $show_hint ? admin_url( 'options-connectors.php' ) : '',
				// For the "Experimental" tag; only administrators see the box.
				'experimental_setting_url' => Helpers::get_experimental_features_setting_url(),
			]
		);
	}

	/**
	 * Hide the hint about connecting a provider for the current user:
	 * POST /ask-log/dismiss-hint.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_dismiss_hint() {
		update_user_meta( get_current_user_id(), self::HINT_DISMISSED_USER_META_KEY, '1' );

		return rest_ensure_response( [ 'dismissed' => true ] );
	}

	/**
	 * Example questions that have answers in this site's log.
	 *
	 * An example that leads to an empty list teaches the user that the box
	 * does not work. So each candidate carries the filters it should come
	 * back as, its events are counted, and only candidates with at least one
	 * event are offered, at most three. Counted as the current user, so
	 * loggers they cannot read count as empty.
	 *
	 * The dates in each question match the range counted ("in the last 7
	 * days", not "this week"), so the AI's reading of it finds the same
	 * events. Cached per user for 30 minutes: counting runs nine queries.
	 *
	 * @return string[]
	 */
	public function get_example_questions() {
		$cache_key = 'simple_history_ask_log_examples_' . get_current_user_id();
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$today     = current_datetime();
		$yesterday = $today->modify( '-1 day' )->format( 'Y-m-d' );
		$days_ago  = static fn( $days ) => $today->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );

		$candidates = [
			[
				__( 'Who logged in today?', 'simple-history' ),
				[ 'SimpleUserLogger:user_logged_in' ],
				$today->format( 'Y-m-d' ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'Failed logins yesterday', 'simple-history' ),
				[ 'SimpleUserLogger:user_login_failed', 'SimpleUserLogger:user_unknown_login_failed' ],
				$yesterday,
				$yesterday,
			],
			[
				__( 'Which plugins were updated in the last 7 days?', 'simple-history' ),
				[ 'SimplePluginLogger:plugin_updated', 'SimplePluginLogger:plugin_bulk_updated' ],
				$days_ago( 7 ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'Settings changed in the last 7 days', 'simple-history' ),
				[ 'SimpleOptionsLogger:option_updated' ],
				$days_ago( 7 ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'Pages and posts edited yesterday', 'simple-history' ),
				[ 'SimplePostLogger:post_updated' ],
				$yesterday,
				$yesterday,
			],
			[
				__( 'Posts deleted or trashed in the last 30 days', 'simple-history' ),
				[ 'SimplePostLogger:post_deleted', 'SimplePostLogger:post_trashed' ],
				$days_ago( 30 ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'Who deactivated a plugin in the last 30 days?', 'simple-history' ),
				[ 'SimplePluginLogger:plugin_deactivated' ],
				$days_ago( 30 ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'New users in the last 30 days', 'simple-history' ),
				[ 'SimpleUserLogger:user_created' ],
				$days_ago( 30 ),
				$today->format( 'Y-m-d' ),
			],
			[
				__( 'WordPress updates in the last 60 days', 'simple-history' ),
				[ 'SimpleCoreUpdatesLogger:core_updated' ],
				$days_ago( 60 ),
				$today->format( 'Y-m-d' ),
			],
		];

		$examples = [];

		foreach ( $candidates as [ $question, $messages, $date_from, $date_to ] ) {
			if ( count( $examples ) >= 3 ) {
				break;
			}

			try {
				$result = ( new Log_Query() )->query(
					[
						'posts_per_page'   => 1,
						// One matching event is enough to know, so don't group or count them.
						'ungrouped'        => true,
						'skip_count_query' => true,
						'messages'         => [ implode( ',', $messages ) ],
						'date_from'        => $date_from,
						'date_to'          => $date_to,
					]
				);
			} catch ( \Throwable $e ) {
				continue;
			}

			if ( ! is_array( $result ) || empty( $result['log_rows_count'] ) ) {
				continue;
			}

			$examples[] = $question;
		}

		set_transient( $cache_key, $examples, 30 * MINUTE_IN_SECONDS );

		return $examples;
	}

	/**
	 * Register the ask-log routes.
	 */
	public function register_routes() {
		register_rest_route(
			'simple-history/v1',
			'/ask-log/dismiss-hint',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_dismiss_hint' ],
				'permission_callback' => [ $this, 'rest_permission_check' ],
			]
		);

		register_rest_route(
			'simple-history/v1',
			'/ask-log',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'rest_status' ],
					'permission_callback' => [ $this, 'rest_permission_check' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'rest_ask' ],
					'permission_callback' => [ $this, 'rest_permission_check' ],
					'args'                => [
						'question' => [
							'type'              => 'string',
							'required'          => true,
							'minLength'         => 2,
							'maxLength'         => self::MAX_QUESTION_LENGTH,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						],
						// The asker's date in their browser, so "today" and
						// "yesterday" mean the days the log shows them.
						'today'    => [
							'type'              => 'string',
							'pattern'           => '^\\d{4}-\\d{2}-\\d{2}$',
							'validate_callback' => 'rest_validate_request_arg',
						],
					],
				],
			]
		);
	}

	/**
	 * Permission check for the ask-log route.
	 *
	 * @return true|WP_Error
	 */
	public function rest_permission_check() {
		if ( ! self::current_user_can_ask() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to ask questions about the log.', 'simple-history' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		return true;
	}

	/**
	 * Turn a question into filters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_ask( WP_REST_Request $request ) {
		if ( ! self::site_supports_questions() ) {
			return new WP_Error(
				'simple_history_ask_log_unavailable',
				__( 'The AI provider can’t answer questions right now. Check it under Settings → Connectors.', 'simple-history' ),
				[ 'status' => 400 ]
			);
		}

		$question = trim( (string) $request->get_param( 'question' ) );
		$catalog  = $this->get_filter_catalog();

		$today       = (string) $request->get_param( 'today' );
		$ai_response = $this->get_ai_response( $question, $this->get_system_instruction( $catalog, $today ), $this->get_response_schema( $catalog ) );

		if ( is_wp_error( $ai_response ) ) {
			return new WP_Error(
				'simple_history_ask_log_provider_error',
				__( 'The AI provider returned an error, so your filters are unchanged. Try again, or check your account with the provider.', 'simple-history' ),
				[
					'status'           => 502,
					'provider_message' => $ai_response->get_error_message(),
				]
			);
		}

		$answer = json_decode( self::strip_code_fence( $ai_response['text'] ), true );

		if ( ! is_array( $answer ) ) {
			return new WP_Error(
				'simple_history_ask_log_bad_answer',
				__( 'The AI provider’s answer could not be used, so your filters are unchanged. Try again.', 'simple-history' ),
				[ 'status' => 502 ]
			);
		}

		$result             = $this->answer_to_filters( $answer, $catalog );
		$result['provider'] = $ai_response['provider'];

		return rest_ensure_response( $result );
	}

	/**
	 * Get the model's answer as text.
	 *
	 * @param string $question           The question as typed.
	 * @param string $system_instruction Description of the filters.
	 * @param array  $schema             JSON schema of the answer.
	 * @return array{text: string, provider: string}|WP_Error
	 */
	protected function get_ai_response( $question, $system_instruction, $schema ) {
		/**
		 * Short-circuits the AI request, for tests and local development.
		 *
		 * Return a JSON string shaped like the response schema to use it as
		 * the model's answer. Nothing is sent to any provider then.
		 *
		 * @since 5.40.0
		 *
		 * @param string|null $response           Default null: ask the provider.
		 * @param string      $question           The question as typed.
		 * @param string      $system_instruction The system instruction that would be sent.
		 * @param array       $schema             The response schema that would be sent.
		 */
		$pre = apply_filters( 'simple_history/ask_log/pre_ai_response', null, $question, $system_instruction, $schema );

		if ( is_string( $pre ) ) {
			return [
				'text'     => $pre,
				'provider' => '',
			];
		}

		try {
			$result = self::configure_builder( self::new_prompt_builder( $question ), $system_instruction, $schema )
				->generate_text_result();

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			// Throws when the answer holds no text, for example when the
			// provider filtered it or ran out of tokens.
			$text = (string) $result->toText();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'simple_history_ask_log_exception', $e->getMessage() );
		}

		$provider = '';

		try {
			$provider = (string) $result->getProviderMetadata()->getName();
		} catch ( \Throwable $e ) {
			$provider = '';
		}

		return [
			'text'     => $text,
			'provider' => $provider,
		];
	}

	/**
	 * Create a prompt builder through the core AI client.
	 *
	 * Callers check function_exists( 'wp_ai_client_prompt' ) first.
	 *
	 * @param string $prompt Prompt text.
	 * @return \WP_AI_Client_Prompt_Builder
	 */
	protected static function new_prompt_builder( $prompt ) {
		return wp_ai_client_prompt( $prompt );
	}

	/**
	 * The filters the AI may choose from.
	 *
	 * Built from what the current user can see: message types only from
	 * loggers the user can read, as on the log page.
	 *
	 * @return array{
	 *     levels: string[],
	 *     initiators: array<string, string>,
	 *     roles: array<string, string>,
	 *     message_types: array<int, array{label: string, value: string, search_options: string[]}>
	 * }
	 */
	public function get_filter_catalog() {
		$roles = [];

		foreach ( wp_roles()->get_names() as $role_slug => $role_name ) {
			$roles[ (string) $role_slug ] = translate_user_role( $role_name );
		}

		$initiators = [];

		foreach ( Log_Initiators::get_valid_initiators() as $initiator ) {
			$initiators[ $initiator ] = Log_Initiators::get_initiator_label( $initiator );
		}

		return [
			'levels'        => Log_Levels::get_valid_log_levels(),
			'initiators'    => $initiators,
			'roles'         => $roles,
			'message_types' => $this->get_message_type_options(),
		];
	}

	/**
	 * Message type options, in the same shape as the log page's dropdown.
	 *
	 * Each logger gives a group ("Plugins") and its single messages
	 * ("Activated plugins"). `value` is what the dropdown shows, with the
	 * " - " prefix the page uses for single messages, so a filter applied
	 * from an answer looks the same as one picked by hand.
	 *
	 * @return array<int, array{label: string, value: string, search_options: string[]}>
	 */
	protected function get_message_type_options() {
		$options = [];

		foreach ( $this->simple_history->get_loggers_that_user_can_read() as $logger ) {
			$logger_info = $logger['instance']->get_info();
			$logger_slug = $logger['instance']->get_slug();
			$search      = $logger_info['labels']['search'] ?? null;

			if ( ! is_array( $search ) || empty( $search['label'] ) ) {
				continue;
			}

			$all_messages = [];

			foreach ( $search['options'] ?? [] as $option_messages ) {
				foreach ( (array) $option_messages as $message_key ) {
					$all_messages[] = Helpers::prefix_message_key_with_logger( (string) $message_key, $logger_slug );
				}
			}

			if ( empty( $all_messages ) ) {
				continue;
			}

			$options[] = [
				'label'          => (string) $search['label'],
				'value'          => (string) $search['label'],
				'search_options' => $all_messages,
			];

			foreach ( $search['options'] ?? [] as $option_label => $option_messages ) {
				$search_options = [];

				foreach ( (array) $option_messages as $message_key ) {
					$search_options[] = Helpers::prefix_message_key_with_logger( (string) $message_key, $logger_slug );
				}

				$options[] = [
					'label'          => $search['label'] . ' › ' . $option_label,
					'value'          => ' - ' . $option_label,
					'search_options' => $search_options,
				];
			}
		}

		return $options;
	}

	/**
	 * The system instruction: what the filters are and how to answer.
	 *
	 * @param array  $catalog Filter catalog from get_filter_catalog().
	 * @param string $today   Optional. Today's date for the asker, Y-m-d, as
	 *                        their browser has it. Default the site's date.
	 * @return string
	 */
	public function get_system_instruction( $catalog, $today = '' ) {
		$message_type_lines = [];

		foreach ( $catalog['message_types'] as $index => $message_type ) {
			$message_type_lines[] = $index . ': ' . $message_type['label'];
		}

		$initiator_lines = [];

		foreach ( $catalog['initiators'] as $key => $label ) {
			$initiator_lines[] = $key . ': ' . $label;
		}

		$role_lines = [];

		foreach ( $catalog['roles'] as $slug => $label ) {
			$role_lines[] = $slug . ': ' . $label;
		}

		// The log page shows dates in the visitor's time zone, so their
		// browser's date is the "today" they mean. It may differ from the
		// site's date by a day.
		$today_date = self::valid_date( $today ) !== ''
			? new \DateTimeImmutable( $today, wp_timezone() )
			: current_datetime();

		$lines = [
			'You turn a question about a WordPress activity log into filters for that log.',
			'You never see the log itself. Answer only with JSON that matches the schema.',
			'',
			'Today is ' . $today_date->format( 'Y-m-d (l)' ) . ' for the person asking.',
			'',
			'How to fill the fields:',
			'- date_preset: one of ' . implode( ', ', self::DATE_PRESETS ) . '. "lastdays:1" means today. Use "customRange" with date_from and date_to (YYYY-MM-DD, inclusive) for anything else, such as a month, a weekend or "last week". Use "allDates" when the question asks about all time. Leave empty when the question names no time.',
			'- message_type_ids: numbers from the message type list below. Prefer one specific message over a whole group when the question is specific.',
			'- search_text: words that must appear in the event message, such as a post title, plugin name or setting name. Only when no message type covers it, or to narrow one down. Keep it short.',
			'- user_names: names, usernames or email addresses of people the question is about, exactly as written in the question. The site matches them to users itself.',
			'- current_user: true when the question is about the person asking ("me", "I", "my").',
			'- exclude_current_user: true when the question leaves out the person asking ("not me", "everyone but me", "by others").',
			'- exclude_user_names: like user_names, for people the question leaves out ("everyone except Anna").',
			'- exclude_message_type_ids: numbers from the message type list below, for kinds of events the question leaves out ("except logins", "but not plugin updates"). Can be combined with message_type_ids to leave out part of a group.',
			'- levels: log levels, only when the question is about severity, warnings or errors.',
			'- initiators: who or what caused the event, only when the question says so (for example WP-CLI, WordPress itself, a visitor who is not logged in).',
			'- roles: user roles, only when the question names a role.',
			'- exclude_levels, exclude_initiators, exclude_roles: the same values, for what the question leaves out ("no debug events", "not from WP-CLI", "except administrators").',
			'- exclude_search_text: one word or phrase that must not appear in the event message ("nothing about Akismet"). Only when no other exclude field covers it. There is room for one: name any others in not_applied.',
			'- not_applied: the parts of the question these filters cannot express (counting, comparing, "why", "unusual", countries), quoted in the words of the question, at most 8 words each. No explanations and no advice. Leave out names that are in user_names or exclude_user_names. Empty list when everything fits.',
			'Leave a field empty rather than guess.',
			'',
			'Message types:',
			implode( "\n", $message_type_lines ),
			'',
			'Initiators:',
			implode( "\n", $initiator_lines ),
			'',
			'Roles:',
			implode( "\n", $role_lines ),
			'',
			'Log levels: ' . implode( ', ', $catalog['levels'] ),
		];

		return implode( "\n", $lines );
	}

	/**
	 * JSON schema for the model's answer.
	 *
	 * @param array $catalog Filter catalog from get_filter_catalog().
	 * @return array
	 */
	public function get_response_schema( $catalog ) {
		$string_list = static function ( $allowed = null ) {
			$items = [ 'type' => 'string' ];

			if ( is_array( $allowed ) && ! empty( $allowed ) ) {
				$items['enum'] = array_values( $allowed );
			}

			return [
				'type'  => 'array',
				'items' => $items,
			];
		};

		return [
			'type'                 => 'object',
			'properties'           => [
				'date_preset'              => [
					'type' => 'string',
					'enum' => array_merge( [ '' ], self::DATE_PRESETS ),
				],
				'date_from'                => [ 'type' => 'string' ],
				'date_to'                  => [ 'type' => 'string' ],
				'message_type_ids'         => [
					'type'  => 'array',
					'items' => [ 'type' => 'integer' ],
				],
				'search_text'              => [ 'type' => 'string' ],
				'user_names'               => $string_list(),
				'current_user'             => [ 'type' => 'boolean' ],
				'exclude_current_user'     => [ 'type' => 'boolean' ],
				'exclude_message_type_ids' => [
					'type'  => 'array',
					'items' => [ 'type' => 'integer' ],
				],
				'exclude_user_names'       => $string_list(),
				'levels'                   => $string_list( $catalog['levels'] ),
				'initiators'               => $string_list( array_keys( $catalog['initiators'] ) ),
				'roles'                    => $string_list( array_keys( $catalog['roles'] ) ),
				'exclude_levels'           => $string_list( $catalog['levels'] ),
				'exclude_initiators'       => $string_list( array_keys( $catalog['initiators'] ) ),
				'exclude_roles'            => $string_list( array_keys( $catalog['roles'] ) ),
				'exclude_search_text'      => [ 'type' => 'string' ],
				'not_applied'              => $string_list(),
			],
			'required'             => [
				'date_preset',
				'date_from',
				'date_to',
				'message_type_ids',
				'search_text',
				'user_names',
				'current_user',
				'exclude_current_user',
				'exclude_message_type_ids',
				'exclude_user_names',
				'levels',
				'initiators',
				'roles',
				'exclude_levels',
				'exclude_initiators',
				'exclude_roles',
				'exclude_search_text',
				'not_applied',
			],
			'additionalProperties' => false,
		];
	}

	/**
	 * Check the model's answer and turn it into log page filters.
	 *
	 * Every value is checked against the catalog. What does not fit is left
	 * out and, where the user would miss it, named in `not_applied`.
	 *
	 * @param array $answer  Decoded model answer.
	 * @param array $catalog Filter catalog from get_filter_catalog().
	 * @return array{filters: array, has_filters: bool, user_messages: string[], not_applied: string[]}
	 */
	public function answer_to_filters( $answer, $catalog ) {
		$not_applied = [];

		foreach ( (array) ( $answer['not_applied'] ?? [] ) as $phrase ) {
			if ( ! is_string( $phrase ) || trim( $phrase ) === '' ) {
				continue;
			}

			$not_applied[] = self::clean_text( $phrase, 120 );
		}

		$filters = [
			'date'                 => '',
			'from'                 => '',
			'to'                   => '',
			'q'                    => '',
			'levels'               => [],
			'messages'             => [],
			'users'                => [],
			'initiator'            => [],
			'roles'                => [],
			// The log page shows each of these in its row of active filters,
			// so nothing is hidden without the user seeing why.
			'exclude_current_user' => false,
			'exclude_users'        => [],
			'exclude_messages'     => [],
			'exclude_levels'       => [],
			'exclude_initiator'    => [],
			'exclude_roles'        => [],
			'exclude_q'            => '',
		];

		// Dates.
		$preset = is_string( $answer['date_preset'] ?? null ) ? $answer['date_preset'] : '';

		if ( in_array( $preset, self::DATE_PRESETS, true ) ) {
			if ( $preset === 'customRange' ) {
				$from = self::valid_date( $answer['date_from'] ?? '' );
				$to   = self::valid_date( $answer['date_to'] ?? '' );

				if ( $from && ! $to ) {
					$to = current_datetime()->format( 'Y-m-d' );
				}

				if ( $from && $to ) {
					if ( $from > $to ) {
						[ $from, $to ] = [ $to, $from ];
					}

					$filters['date'] = 'customRange';
					$filters['from'] = $from;
					$filters['to']   = $to;
				}
			} else {
				$filters['date'] = $preset;
			}
		}

		// Message types, by their number in the list.
		foreach ( (array) ( $answer['message_type_ids'] ?? [] ) as $id ) {
			if ( ! is_numeric( $id ) ) {
				continue;
			}

			$option = $catalog['message_types'][ (int) $id ] ?? null;

			if ( $option === null ) {
				continue;
			}

			$filters['messages'][] = [
				'value'          => $option['value'],
				'search_options' => $option['search_options'],
			];
		}

		$filters['messages'] = array_values( array_unique( $filters['messages'], SORT_REGULAR ) );

		// Message types to leave out. The full label ("Plugins › Updated
		// plugins"), since the log page shows each one alone, not in a list.
		foreach ( (array) ( $answer['exclude_message_type_ids'] ?? [] ) as $id ) {
			$option = is_numeric( $id ) ? ( $catalog['message_types'][ (int) $id ] ?? null ) : null;

			if ( $option === null ) {
				continue;
			}

			$filters['exclude_messages'][] = [
				'value'          => $option['label'],
				'search_options' => $option['search_options'],
			];
		}

		$filters['exclude_messages'] = array_values( array_unique( $filters['exclude_messages'], SORT_REGULAR ) );

		// Search text.
		if ( is_string( $answer['search_text'] ?? null ) ) {
			$filters['q'] = self::clean_text( $answer['search_text'], 100 );
		}

		if ( is_string( $answer['exclude_search_text'] ?? null ) ) {
			$filters['exclude_q'] = self::clean_text( $answer['exclude_search_text'], 100 );
		}

		// Levels, initiators and roles: only known values. Asking for something
		// and leaving it out at once would give an empty list, so asking wins,
		// here and for users below.
		$known = static function ( $field, $allowed ) use ( $answer ) {
			$values = array_filter( (array) ( $answer[ $field ] ?? [] ), 'is_string' );

			return array_values( array_unique( array_intersect( $values, $allowed ) ) );
		};

		$levels     = $catalog['levels'];
		$initiators = array_map( 'strval', array_keys( $catalog['initiators'] ) );
		$roles      = array_map( 'strval', array_keys( $catalog['roles'] ) );

		$filters['levels']         = $known( 'levels', $levels );
		$filters['exclude_levels'] = $known( 'exclude_levels', array_diff( $levels, $filters['levels'] ) );
		$filters['roles']          = $known( 'roles', $roles );
		$filters['exclude_roles']  = $known( 'exclude_roles', array_diff( $roles, $filters['roles'] ) );

		$to_initiator_option = static function ( $initiator ) use ( $catalog ) {
			$label = $catalog['initiators'][ $initiator ];

			return [
				'value'          => $label,
				'initiator_key'  => $initiator,
				'search_options' => [ $label ],
			];
		};

		$shown_initiators             = $known( 'initiators', $initiators );
		$filters['initiator']         = array_map( $to_initiator_option, $shown_initiators );
		$filters['exclude_initiator'] = array_map(
			$to_initiator_option,
			$known( 'exclude_initiators', array_diff( $initiators, $shown_initiators ) )
		);

		// Users: matched here, never sent to the AI.
		$current_user_id = get_current_user_id();
		$shown_users     = $this->match_user_names( $answer['user_names'] ?? [] );
		$excluded_users  = $this->match_user_names( $answer['exclude_user_names'] ?? [] );
		$user_ids        = $shown_users['ids'];

		if ( ! empty( $answer['current_user'] ) && $current_user_id ) {
			array_unshift( $user_ids, $current_user_id );
		}

		$excluded_user_ids = array_diff( $excluded_users['ids'], $user_ids );

		// Leaving yourself out, by name or as "not me", is "Hide my own events".
		$filters['exclude_current_user'] = $current_user_id
			&& ! in_array( $current_user_id, $user_ids, true )
			&& ( ! empty( $answer['exclude_current_user'] ) || in_array( $current_user_id, $excluded_user_ids, true ) );

		$filters['users']         = $this->get_user_options( $user_ids );
		$filters['exclude_users'] = $this->get_user_options( array_diff( $excluded_user_ids, [ $current_user_id ] ) );

		$user_messages = array_merge( $shown_users['messages'], $excluded_users['messages'] );

		return [
			'filters'       => $filters,
			// Without any, the log page leaves its filters as they are.
			'has_filters'   => array_filter( $filters ) !== [],
			// Names that could not be used, and what to do about it.
			'user_messages' => array_values( array_unique( $user_messages ) ),
			'not_applied'   => array_values( array_unique( $not_applied ) ),
		];
	}

	/**
	 * Match names from the question to users on this site.
	 *
	 * @param mixed $names Names, usernames or email addresses from the answer.
	 * @return array{ids: int[], messages: string[]} User IDs, and what to tell
	 *                                               about names that can't be used.
	 */
	protected function match_user_names( $names ) {
		$ids      = [];
		$messages = [];

		foreach ( (array) $names as $name ) {
			if ( ! is_string( $name ) || trim( $name ) === '' ) {
				continue;
			}

			$name    = self::clean_text( $name, 60 );
			$matches = $this->find_users( $name );

			if ( empty( $matches ) || count( $matches ) > self::MAX_MATCHED_USERS ) {
				$messages[] = sprintf(
					empty( $matches )
						/* translators: %s: a name from the question. */
						? __( 'No user found for “%s”. Check the spelling, or use a username or email address.', 'simple-history' )
						/* translators: %s: a name from the question. */
						: __( 'Several users match “%s”. Use a full name, username or email address.', 'simple-history' ),
					$name
				);

				continue;
			}

			$ids = array_merge( $ids, $matches );
		}

		return [
			'ids'      => $ids,
			'messages' => $messages,
		];
	}

	/**
	 * Users as the log page's Users filter holds them, with the same label as
	 * a user picked by hand.
	 *
	 * @param int[] $user_ids User IDs.
	 * @return array<int, array{id: string, value: string}>
	 */
	protected function get_user_options( $user_ids ) {
		$options = [];

		foreach ( array_unique( $user_ids ) as $user_id ) {
			$user = get_userdata( $user_id );

			if ( ! $user ) {
				continue;
			}

			$options[] = [
				'id'    => (string) $user->ID,
				'value' => $user->display_name . ' (' . $user->user_email . ')',
			];
		}

		return $options;
	}

	/**
	 * Find users matching a name from the question.
	 *
	 * Exact login, email or display name first; then a partial match on the
	 * same fields. More than MAX_MATCHED_USERS matches means the name says too
	 * little, so the caller uses none of them.
	 *
	 * @param string $name Name, username or email.
	 * @return int[] User IDs, at most one more than MAX_MATCHED_USERS.
	 */
	protected function find_users( $name ) {
		$exact = get_users(
			[
				'search'         => $name,
				'search_columns' => [ 'user_login', 'user_email', 'display_name', 'user_nicename' ],
				'fields'         => 'ID',
				'number'         => self::MAX_MATCHED_USERS + 1,
			]
		);

		if ( ! empty( $exact ) ) {
			return array_map( 'intval', $exact );
		}

		$partial = get_users(
			[
				'search'         => '*' . $name . '*',
				'search_columns' => [ 'user_login', 'user_email', 'display_name', 'user_nicename' ],
				'fields'         => 'ID',
				'number'         => self::MAX_MATCHED_USERS + 1,
			]
		);

		return array_map( 'intval', $partial );
	}

	/**
	 * Remove a Markdown code fence around JSON.
	 *
	 * Some models wrap JSON in ```json … ``` even when asked for JSON only.
	 *
	 * @param string $text Model output.
	 * @return string
	 */
	protected static function strip_code_fence( $text ) {
		$text = trim( $text );

		if ( preg_match( '/^```[a-zA-Z]*\s*(.*?)\s*```$/s', $text, $matches ) ) {
			return $matches[1];
		}

		return $text;
	}

	/**
	 * A date as Y-m-d, or empty if it is not one.
	 *
	 * @param mixed $value Value from the answer.
	 * @return string
	 */
	protected static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return '';
		}

		[ $year, $month, $day ] = array_map( 'intval', explode( '-', $value ) );

		return checkdate( $month, $day, $year ) ? $value : '';
	}

	/**
	 * Plain, single-line text of at most $max characters.
	 *
	 * @param string $text Text from the answer.
	 * @param int    $max  Maximum length.
	 * @return string
	 */
	protected static function clean_text( $text, $max ) {
		$text = trim( sanitize_text_field( $text ) );

		return wp_html_excerpt( $text, $max, '…' );
	}
}
