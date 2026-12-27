<?php

namespace Simple_History;

use stdClass;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Server;
use Simple_History\Event;
use Simple_History\Helpers;
use Simple_History\Log_Initiators;
use Simple_History\Loggers\Logger;
use Simple_History\Services;

/**
 * REST API controller for events.
 */
class WP_REST_Events_Controller extends WP_REST_Controller {
	/**
	 * Simple History instance.
	 *
	 * @var Simple_History
	 */
	protected Simple_History $simple_history;

	/**
	 * Longest context value, in bytes, loaded for a request that only asks for
	 * fields in SHORT_CONTEXT_FIELDS.
	 *
	 * Titles, links, user and IP values are far shorter. Post content is not,
	 * and the table view asks for 100 events at a time (issue 435).
	 */
	const SHORT_CONTEXT_VALUE_MAX_LENGTH = 16384;

	/**
	 * Response fields that only read short context values.
	 *
	 * A request whose `_fields` are all in this list gets its events without
	 * long context values. Any other field, including `context`, the details
	 * fields and fields added with register_rest_field(), loads them all.
	 */
	const SHORT_CONTEXT_FIELDS = [
		'id',
		'date_local',
		'date_gmt',
		'via',
		'message',
		'message_html',
		'message_uninterpolated',
		'message_template',
		'link',
		'logger',
		'message_key',
		'loglevel',
		'initiator',
		'initiator_data',
		'ip_addresses',
		'occasions_id',
		'subsequent_occasions_count',
		'sticky',
		'annotation',
		'sticky_appended',
		'backfilled',
		'reactions',
		'ai_origin',
		'permalink',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace      = 'simple-history/v1';
		$this->rest_base      = 'events';
		$this->simple_history = Simple_History::get_instance();
	}

	/**
	 * Create a Log_Query instance for this controller.
	 *
	 * Subclasses can override to return a Log_Query subclass that queries
	 * a different events table (e.g. an alternate events store provided by
	 * an add-on).
	 *
	 * @return Log_Query
	 */
	protected function create_log_query() {
		return new Log_Query();
	}

	/**
	 * Create an Event instance for this controller.
	 *
	 * Subclasses can override to return an Event subclass backed by a
	 * different events table.
	 *
	 * @param int $id Event ID.
	 * @return Event
	 */
	protected function create_event( $id ) {
		return new Event( $id );
	}

	/**
	 * Register the routes for the objects of the controller.
	 */
	public function register_routes() {
		// GET /wp-json/simple-history/v1/events.
		// To get events.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
					'args'                => $this->get_collection_params(),
				],
				'schema' => [ $this, 'get_public_item_schema' ],
			],
		);

		// POST /wp-json/simple-history/v1/events.
		// To create an event.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_item' ],
					'permission_callback' => [ $this, 'create_item_permissions_check' ],
					'args'                => array(
						'message' => array(
							'required'    => true,
							'type'        => 'string',
							'description' => 'Short message to log',
						),
						'note'    => array(
							'type'        => 'string',
							'description' => 'Additional note or details about the event',
						),
						'level'   => array(
							'type'        => 'string',
							'enum'        => array( 'emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug' ),
							'default'     => 'info',
							'description' => 'Log level',
						),
						'date'    => array(
							'type'        => 'string',
							'format'      => 'date-time',
							'description' => 'Date and time for the event in MySQL datetime format (Y-m-d H:i:s). If not provided, current time will be used.',
						),
					),
				],
				'schema' => [ $this, 'get_public_item_schema' ],
			],
		);

		// GET /wp-json/simple-history/v1/events/aggregate.
		// Counts of the matching events, grouped into buckets.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/aggregate',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_aggregate' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
					'args'                => $this->get_collection_params_for_aggregate(),
				],
			],
		);

		// GET /wp-json/simple-history/v1/events/has-updates.
		// Same args as /wp-json/simple-history/v1/events but returns only information
		// if there are new events or not.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/has-updates',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_has_updates' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
					'args'                => $this->get_collection_params_for_has_updates(),
				],
			],
		);

		// GET /wp-json/simple-history/v1/events/<event-id>.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			[
				'args' => [
					'id' => [
						'description' => __( 'Unique identifier for the event.', 'simple-history' ),
						'type'        => 'integer',
					],
				],
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
				),
			],
		);

		// POST /wp-json/simple-history/v1/events/<event-id>/stick.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/stick',
			[
				'args' => [
					'id' => [
						'description' => __( 'Unique identifier for the event.', 'simple-history' ),
						'type'        => 'integer',
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'stick_event' ],
					'permission_callback' => [ $this, 'update_item_permissions_check' ],
				],
			],
		);

		// GET /wp-json/simple-history/v1/backfill-status.
		register_rest_route(
			$this->namespace,
			'/backfill-status',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_backfill_status' ],
					'permission_callback' => [ $this, 'get_items_permissions_check' ],
				],
			],
		);

		// POST /wp-json/simple-history/v1/events/<event-id>/unstick.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/unstick',
			[
				'args' => [
					'id' => [
						'description' => __( 'Unique identifier for the event.', 'simple-history' ),
						'type'        => 'integer',
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'unstick_event' ],
					'permission_callback' => [ $this, 'update_item_permissions_check' ],
				],
			],
		);

		$reaction_type_arg = [
			'description' => __( 'Reaction type, e.g. "thumbsup".', 'simple-history' ),
			'type'        => 'string',
			'required'    => true,
			'enum'        => $this->get_allowed_reaction_types(),
		];

		// POST /wp-json/simple-history/v1/events/<event-id>/react.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/react',
			[
				'args' => [
					'id'   => [
						'description' => __( 'Unique identifier for the event.', 'simple-history' ),
						'type'        => 'integer',
					],
					'type' => $reaction_type_arg,
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'react_to_event' ],
					'permission_callback' => [ $this, 'get_item_permissions_check' ],
				],
			],
		);

		// POST /wp-json/simple-history/v1/events/<event-id>/unreact.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/unreact',
			[
				'args' => [
					'id'   => [
						'description' => __( 'Unique identifier for the event.', 'simple-history' ),
						'type'        => 'integer',
					],
					'type' => $reaction_type_arg,
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'unreact_to_event' ],
					'permission_callback' => [ $this, 'get_item_permissions_check' ],
				],
			],
		);
	}

	/**
	 * Retrieves a single event.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_item( $request ) {
		$event = $this->get_single_event( $request['id'] );

		$data = $this->prepare_item_for_response( $event, $request );
		return rest_ensure_response( $data );
	}


	/**
	 * Checks if a given request has access to read a post.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool|\WP_Error True if the request has read access for the item, WP_Error object or false otherwise.
	 */
	public function get_item_permissions_check( $request ) {
		// User must be logged in.
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to view events.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// User must be allowed to view the history log, matching the collection
		// endpoint. The per event check below would otherwise let a user who
		// cannot open the history page still read single events by id, for any
		// logger whose own capability they hold. The reaction routes share this
		// callback, so they inherit the same floor.
		if ( ! Helpers::current_user_can_view_history() ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to view events.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// Event must exist.
		if ( ! Helpers::event_exists( $request['id'] ) ) {
			return new WP_Error(
				'rest_event_invalid_id',
				__( 'Invalid event ID.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		$log_event = $this->get_single_event( $request['id'] );

		if ( $log_event === false ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to view this event.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Get a single event using the log query API.
	 *
	 * @param int $event_id Event ID.
	 * @return false|object Event data on success, false on failure.
	 */
	protected function get_single_event( $event_id ) {
		$query_result = $this->create_log_query()->query(
			[
				'post__in'  => [ $event_id ],
				'ungrouped' => true,
			]
		);

		if ( isset( $query_result['log_rows'][0] ) ) {
			return $query_result['log_rows'][0];
		}

		return false;
	}

	/**
	 * Run a Log_Query, converting invalid-argument exceptions to a REST error.
	 *
	 * Invalid filter values (e.g. a malformed date_from or months value) make
	 * Log_Query throw an InvalidArgumentException. Without this, that surfaces
	 * as an HTTP 500; converting it to a WP_Error returns a clean 400 instead.
	 *
	 * @param array $args Query arguments.
	 * @return array|\WP_Error Query result, or a 400 error for invalid arguments.
	 */
	protected function run_log_query( $args ) {
		try {
			return $this->create_log_query()->query( $args );
		} catch ( \InvalidArgumentException $exception ) {
			return new WP_Error(
				'rest_invalid_param',
				$exception->getMessage(),
				[ 'status' => 400 ]
			);
		}
	}

	/**
	 * Retrieves the query params for the posts collection for has_updates.
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params_for_has_updates() {
		$query_params = $this->get_collection_params();

		// Make since_id required.
		$query_params['since_id']['required'] = true;

		return $query_params;
	}

	/**
	 * Sanitize the role parameters.
	 *
	 * Role slugs can contain spaces, and the default array sanitizing splits
	 * a string on spaces as well as commas: `VIP Member` would become two
	 * roles. A string is split on commas only, the same as Log_Query does,
	 * and array items are kept as they are.
	 *
	 * @param mixed $value Parameter value.
	 * @return array<int,string> Role slugs.
	 */
	public static function sanitize_user_roles_param( $value ) {
		if ( is_string( $value ) ) {
			$roles = array_map( 'trim', explode( ',', $value ) );

			return array_values( array_filter( $roles, 'strlen' ) );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$roles = array_map(
			static fn( $role ) => is_scalar( $role ) ? (string) $role : '',
			$value
		);

		return array_values( array_filter( $roles, 'strlen' ) );
	}

	/**
	 * Retrieves the query params for the posts collection.
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		$query_params = parent::get_collection_params();

		$query_params['context']['default'] = 'view';

		$query_params['type'] = array(
			'description' => __( 'Type of result to return.', 'simple-history' ),
			'type'        => 'string',
			'default'     => 'overview',
			'enum'        => array( 'overview', 'occasions' ),
		);

		$query_params['logRowID'] = array(
			'description' => __( 'Limit result set to rows with id lower than this.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['occasionsID'] = array(
			'description' => __( 'Limit result set to rows with occasionsID equal to this.', 'simple-history' ),
			'type'        => 'string',
		);

		$query_params['occasionsCount'] = array(
			'description' => __( 'The number of occasions to get.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['occasionsCountMaxReturn'] = array(
			'description' => __( 'The max number of occasions to return.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['per_page'] = array(
			'description' => __( 'Maximum number of items to be returned in result set.', 'simple-history' ),
			'type'        => 'integer',
			'default'     => 10,
			'minimum'     => 1,
			'maximum'     => 100,
		);

		$query_params['page'] = array(
			'description' => __( 'Current page of the collection.', 'simple-history' ),
			'type'        => 'integer',
			'default'     => 1,
			'minimum'     => 1,
		);

		$query_params['include'] = array(
			'description' => __( 'Limit result set to specific IDs.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'integer',
			),
			'default'     => null,
		);

		// If max_id_first_page is then then only include rows
		// with id equal to or earlier than this, i.e. older than this.
		$query_params['max_id_first_page'] = array(
			'description' => __( 'Limit result set to rows with id equal or lower than this.', 'simple-history' ),
			'type'        => 'integer',
		);

		// Add where clause for since_id,
		// to include rows with id greater than since_id, i.e. more recent than since_id.
		$query_params['since_id'] = array(
			'description' => __( 'Limit result set to rows with id greater than this, i.e. more recent than since_id.', 'simple-history' ),
			'type'        => 'integer',
		);

		// Date + ID for accurate new event detection with date ordering.
		$query_params['since_date'] = array(
			'description' => __( 'Limit result set to events with date > since_date OR (date = since_date AND id > since_id). Use together with since_id for accurate new event detection.', 'simple-history' ),
			'type'        => 'string',
			'format'      => 'date-time',
		);

		// Date to in unix timestamp format.
		$query_params['date_from'] = array(
			'description' => __( 'Limit result set to rows with date greater than or equal to this unix timestamp.', 'simple-history' ),
			'type'        => 'string',
		);

		// Date to.
		// If date_to is set it is a timestamp.
		$query_params['date_to'] = array(
			'description' => __( 'Limit result set to rows with date less than or equal to this unix timestamp.', 'simple-history' ),
			'type'        => 'string',
		);

		/**
		 * If "months" they translate to $args["months"] because we already have support for that
		 * can't use months and dates and the same time.
		 *
		 * $arr_dates can be a month:
		 * Array
		 * (
		 *  [0] => month:2021-11
		 * )
		 *
		 * $arr_dates can be a number of days:
		 * Array
		 * (
		 *  [0] => lastdays:7
		 * )
		 *
		 * $arr_dates can be allDates
		 * Array
		 * (
		 *  [0] => allDates
		 * )
		*/
		$query_params['dates'] = array(
			'description' => __( 'Limit result set to rows with date within this range.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		$query_params['skip_count_query'] = array(
			'description' => __( 'Skip the total count query for faster results when pagination info is not needed.', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		// lastdays = int with number of days back to show the history.
		$query_params['lastdays'] = array(
			'description' => __( 'Limit result set to rows with date within this range.', 'simple-history' ),
			'type'        => 'integer',
		);

		// months in format "Y-m"
		// array or comma separated.
		$query_params['months'] = array(
			'description' => __( 'Limit result set to rows with date within this range. Format: Y-m.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		// log levels to include. comma separated or as array. defaults to all.
		$query_params['loglevels'] = array(
			'description' => __( 'Limit result set to rows with log levels.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		// loggers to include. comma separated. defaults to all the authed user can read.
		$query_params['loggers'] = array(
			'description' => __( 'Limit result set to rows with loggers.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		$query_params['messages'] = array(
			'description' => __( 'Limit result set to rows with messages. Format: LoggerSlug:message.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		// User ids, comma separated or array.
		$query_params['users'] = array(
			'description' => __( 'Limit result set to rows with user ids.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'integer',
			),
		);

		$query_params['user_roles'] = array(
			'description'       => __( 'Limit result set to events by users with these roles, as role slugs. Matches the role the user had when the event was logged.', 'simple-history' ),
			'type'              => 'array',
			'items'             => array(
				'type' => 'string',
			),
			'sanitize_callback' => array( __CLASS__, 'sanitize_user_roles_param' ),
		);

		$query_params['user'] = array(
			'description' => __( 'Limit result set to rows with user id.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['offset'] = array(
			'description' => __( 'Offset the result set by a specific number of items.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['include_sticky'] = array(
			'description' => __( 'Include sticky events in the result set.', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		$query_params['only_sticky'] = array(
			'description' => __( 'Only return sticky events.', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		$query_params['initiator'] = array(
			'description'       => __( 'Limit result set to events from specific initiator(s).', 'simple-history' ),
			'type'              => array( 'string', 'array' ),
			'items'             => array(
				'type' => 'string',
			),
			'validate_callback' => array( $this, 'validate_initiator_param' ),
			'sanitize_callback' => array( $this, 'sanitize_initiator_param' ),
		);

		$query_params['ip_address'] = array(
			'description'       => __( 'Limit result set to events from a specific IP address. Supports masked IPv4 addresses ending in ".x".', 'simple-history' ),
			'type'              => 'string',
			'validate_callback' => static function ( $value ) {
				return Helpers::is_valid_ip_address_filter( $value );
			},
			'sanitize_callback' => 'sanitize_text_field',
		);

		$query_params['context_filters'] = array(
			'description'          => __( 'Context filters as key-value pairs to filter events by context data.', 'simple-history' ),
			'type'                 => 'object',
			'additionalProperties' => array(
				'type' => 'string',
			),
		);

		$query_params['metadata_search'] = array(
			'description'       => __( 'Plain text search across all event metadata (context values). Slower than the main search but covers IP addresses, emails, and other internal data.', 'simple-history' ),
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		);

		$query_params['ai_only'] = array(
			'description' => __( 'Limit result set to events triggered via an AI agent (Claude Code, ChatGPT, MCP clients, etc.).', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		$query_params['ungrouped'] = array(
			'description' => __( 'Return ungrouped events without occasions grouping.', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		$query_params['orderby'] = array(
			'description' => __( 'Column to sort events by. Sorting by anything other than date returns ungrouped events, because occasion grouping depends on date order.', 'simple-history' ),
			'type'        => 'string',
			'default'     => 'date',
			'enum'        => array( 'date', 'id', 'level', 'logger', 'message' ),
		);

		$query_params['order'] = array(
			'description' => __( 'Sort direction.', 'simple-history' ),
			'type'        => 'string',
			'default'     => 'desc',
			'enum'        => array( 'asc', 'desc' ),
		);

		// Surrounding events parameters (admin only).
		$query_params['surrounding_event_id'] = array(
			'description' => __( 'Show events surrounding this event ID. Returns events chronologically before and after the specified event, regardless of other filters. Requires administrator privileges.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['surrounding_count'] = array(
			'description' => __( 'Number of events to show before AND after the surrounding_event_id. Default 5, max 50.', 'simple-history' ),
			'type'        => 'integer',
			'default'     => 5,
			'minimum'     => 1,
			'maximum'     => 50,
		);

		// Exclusion filters - hide events matching these criteria.
		// Note: When both inclusion and exclusion filters are specified for the same field, exclusion takes precedence.
		$query_params['exclude_search'] = array(
			'description' => __( 'Exclude events containing these words. Events matching this search will be hidden.', 'simple-history' ),
			'type'        => 'string',
		);

		$query_params['exclude_loglevels'] = array(
			'description' => __( 'Exclude events with these log levels.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		$query_params['exclude_loggers'] = array(
			'description' => __( 'Exclude events from these loggers.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		$query_params['exclude_messages'] = array(
			'description' => __( 'Exclude events with these messages. Format: LoggerSlug:message.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'string',
			),
		);

		$query_params['exclude_users'] = array(
			'description' => __( 'Exclude events from these user IDs.', 'simple-history' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'integer',
			),
		);

		$query_params['exclude_user_roles'] = array(
			'description'       => __( 'Exclude events by users with these roles, as role slugs. Events without a user are kept.', 'simple-history' ),
			'type'              => 'array',
			'items'             => array(
				'type' => 'string',
			),
			'sanitize_callback' => array( __CLASS__, 'sanitize_user_roles_param' ),
		);

		$query_params['exclude_user'] = array(
			'description' => __( 'Exclude events from this user ID.', 'simple-history' ),
			'type'        => 'integer',
		);

		$query_params['exclude_initiator'] = array(
			'description'       => __( 'Exclude events from specific initiator(s).', 'simple-history' ),
			'type'              => array( 'string', 'array' ),
			'items'             => array(
				'type' => 'string',
			),
			'validate_callback' => array( $this, 'validate_initiator_param' ),
			'sanitize_callback' => array( $this, 'sanitize_initiator_param' ),
		);

		return $query_params;
	}

	/**
	 * Retrieves the post's schema, conforming to JSON Schema.
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'simple-history-event',
			'type'       => 'object',
			'properties' => array(
				'id'                         => array(
					'description' => __( 'Unique identifier for the event.', 'simple-history' ),
					'type'        => 'integer',
				),
				'type'                       => array(
					'description' => __( 'Type of result to return.', 'simple-history' ),
					'type'        => 'string',
					'enum'        => array( 'overview', 'occasions' ),
				),
				'date_local'                 => array(
					'description' => __( "The date the event was added, in the site's timezone.", 'simple-history' ),
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
				),
				'date_gmt'                   => array(
					'description' => __( 'The date the event was added, as GMT.', 'simple-history' ),
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
				),
				'link'                       => array(
					'description' => __( 'URL to the event.', 'simple-history' ),
					'type'        => 'string',
					'format'      => 'uri',
				),
				'message'                    => array(
					'description' => __( 'The interpolated message of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'message_html'               => array(
					'description' => __( 'The interpolated message of the event, with possible markup applied.', 'simple-history' ),
					'type'        => 'string',
				),
				'details_html'               => array(
					'description' => __( 'The details of the event, with possible markup applied.', 'simple-history' ),
					'type'        => 'string',
				),
				'details_data'               => array(
					'description' => __( 'The details of the event.', 'simple-history' ),
					'type'        => 'object',
				),
				'message_uninterpolated'     => array(
					'description' => __( 'The uninterpolated message of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'message_template'           => array(
					'description' => __( 'The message template of the event in the site language, with its placeholders. Falls back to the stored template when the logger no longer knows the message key.', 'simple-history' ),
					'type'        => 'string',
				),
				'logger'                     => array(
					'description' => __( 'The logger of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'via'                        => array(
					'description' => __( 'The via of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'message_key'                => array(
					'description' => __( 'The message key of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'loglevel'                   => array(
					'description' => __( 'The log level of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'initiator'                  => array(
					'description' => __( 'The initiator of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'initiator_data'             => array(
					'description' => __( 'Details of the initiator.', 'simple-history' ),
					'type'        => 'object',
				),
				'ip_addresses'               => array(
					'description' => __( 'The IP addresses of the event.', 'simple-history' ),
					'type'        => 'array',
				),
				'occasions_id'               => array(
					'description' => __( 'The occasions ID of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'subsequent_occasions_count' => array(
					'description' => __( 'The subsequent occasions count of the event.', 'simple-history' ),
					'type'        => 'integer',
				),
				'context'                    => array(
					'description' => __( 'The context of the event.', 'simple-history' ),
					'type'        => 'object',
				),
				'ai_origin'                  => array(
					'description' => __( 'AI agent origin information when the event was triggered by an AI tool.', 'simple-history' ),
					'type'        => array( 'object', 'null' ),
					'properties'  => array(
						'agent_name'   => array(
							'type' => 'string',
						),
						'detected_via' => array(
							'type' => 'string',
						),
						'application'  => array(
							'type' => 'string',
						),
					),
				),
				'permalink'                  => array(
					'description' => __( 'The permalink of the event.', 'simple-history' ),
					'type'        => 'string',
				),
				'sticky'                     => array(
					'description' => __( 'Whether the event is sticky.', 'simple-history' ),
					'type'        => 'boolean',
				),
				'annotation'                 => array(
					'description' => __( 'A note attached to the event, if it has one.', 'simple-history' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
				'sticky_appended'            => array(
					'description' => __( 'Whether the event is sticky and appended to the result set.', 'simple-history' ),
					'type'        => 'boolean',
				),
				'backfilled'                 => array(
					'description' => __( 'Whether the event was backfilled from existing WordPress data.', 'simple-history' ),
					'type'        => 'boolean',
				),
				'network_fallback'           => [
					'description' => __( 'Whether the event was a network-level action that was logged to the per-site log because a dedicated network log was not available. Used by the UI to show a small explanatory note on the event.', 'simple-history' ),
					'type'        => 'boolean',
				],
				'reactions'                  => array(
					'description' => __( 'Reactions on the event.', 'simple-history' ),
					'type'        => 'object',
				),
				'action_links'               => array(
					'description' => __( 'Structured action links for the event.', 'simple-history' ),
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'url'         => array(
								'type'   => 'string',
								'format' => 'uri',
							),
							'label'       => array(
								'type' => 'string',
							),
							'action'      => array(
								'type' => 'string',
							),
							'description' => array(
								'type' => 'string',
							),
						),
					),
				),
				'object_history_link'        => array(
					'description' => __( 'Link to the log filtered to the object the event is about, such as a post. Null when the event has none.', 'simple-history' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
					'properties'  => array(
						'url'   => array(
							'type'   => 'string',
							'format' => 'uri',
						),
						'label' => array(
							'type' => 'string',
						),
					),
				),
			),
		);

		$this->schema = $schema;

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Checks if a given request has access to read posts.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has read access, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( $request ) {
		// User must be logged in.
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to view events.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// User must be allowed to view the history log, same gate as the admin
		// page and the dashboard widget. Without it, any logged in user reaches
		// this endpoint and receives events from every logger whose own
		// capability they happen to hold — some ship below the view floor, so
		// e.g. an author could read Notes logger events despite being blocked
		// from the history page. The per logger filter in Log_Query stays as
		// defence in depth.
		if ( ! Helpers::current_user_can_view_history() ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to view events.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// Surrounding events feature requires administrator privileges.
		// This bypasses normal logger permission checks and could expose sensitive events.
		if ( isset( $request['surrounding_event_id'] ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to view surrounding events. This feature requires administrator privileges.', 'simple-history' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Get update info for a request.
	 *
	 * Takes the same args as get_items() but `since_id` param is required.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function get_has_updates( $request ) {
		$args = $this->get_query_args_from_request( $request );

		// Force ungrouped for accurate count — grouping is irrelevant for
		// "has updates" check.
		//
		// This belongs here and not in get_query_args_from_request(), which
		// get_items() also calls: forcing it there routes the events listing
		// to query_overview_simple(), which hardcodes the occasions count to
		// 1 and has no include_sticky handling at all. Occasion grouping and
		// pinned events both disappear, and the public `ungrouped` parameter
		// stops meaning anything.
		$args['ungrouped'] = true;

		// And it is not a surrounding-events query, whatever the request
		// said. Log_Query::query() checks this key before anything else and
		// returns early, so leaving it in place made the notifier answer with
		// a count of the events around some other event and ignore since_id
		// entirely — the forced ungrouped above never getting a chance to
		// matter. Unreachable from the UI, but wrong is wrong.
		unset( $args['surrounding_event_id'], $args['surrounding_count'] );

		$query_result = $this->run_log_query( $args );

		if ( is_wp_error( $query_result ) ) {
			return $query_result;
		}

		return rest_ensure_response(
			[
				'new_events_count' => $query_result['total_row_count'],
			]
		);
	}

	/**
	 * Count the matching events, grouped into buckets.
	 *
	 * Same filters as the events listing, so a histogram drawn from this
	 * describes exactly the events the table below it would show.
	 *
	 * @since 5.34.0
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_aggregate( $request ) {
		$args = $this->get_query_args_from_request( $request );

		$args['group_by']       = $request['group_by'];
		$args['interval']       = $request['interval'];
		$args['split_by_level'] = $request['split_by_level'];

		// Same guard run_log_query() uses: prepare_args() throws on an
		// argument it cannot make sense of, and an exception out of a REST
		// callback is a 500 where this is a 400.
		try {
			$buckets = ( new Log_Query() )->query_aggregate( $args );
		} catch ( \InvalidArgumentException $exception ) {
			return new WP_Error(
				'rest_invalid_param',
				$exception->getMessage(),
				[ 'status' => 400 ]
			);
		}

		if ( is_wp_error( $buckets ) ) {
			return $buckets;
		}

		return rest_ensure_response( $buckets );
	}

	/**
	 * Query parameters the aggregate endpoint accepts.
	 *
	 * Every filter the listing takes, plus the three that decide how the
	 * counting is bucketed.
	 *
	 * @since 5.34.0
	 * @return array
	 */
	public function get_collection_params_for_aggregate() {
		$params = $this->get_collection_params();

		// Paging means nothing to a set of counts, and leaving them in would
		// suggest an aggregate could be paged through.
		unset( $params['page'], $params['per_page'], $params['offset'] );

		$params['group_by'] = [
			'description' => __( 'What to count the events by.', 'simple-history' ),
			'type'        => 'string',
			'enum'        => [ 'date', 'level', 'logger', 'initiator' ],
			'default'     => 'date',
		];

		$params['interval'] = [
			'description' => __( 'Bucket size when counting by date.', 'simple-history' ),
			'type'        => 'string',
			'enum'        => [ 'day', 'hour' ],
			'default'     => 'day',
		];

		$params['split_by_level'] = [
			'description' => __( 'Also split each bucket by log level.', 'simple-history' ),
			'type'        => 'boolean',
			'default'     => false,
		];

		return $params;
	}

	/**
	 * Turn a REST request into Log_Query arguments.
	 *
	 * Shared by the events listing and the aggregate endpoint: both accept
	 * the same filters and must agree on every one of them, or "how many
	 * events match" would answer a different question from "which events
	 * match".
	 *
	 * @since 5.34.0
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array Arguments for Log_Query.
	 */
	protected function get_query_args_from_request( $request ) {
		// Retrieve the list of registered collection query parameters.
		$registered = $this->get_collection_params();
		$args       = [];

		/*
		 * This array defines mappings between public API query parameters whose
		 * values are accepted as-passed, and their internal WP_Query parameter
		 * name equivalents (some are the same). Only values which are also
		 * present in $registered will be set.
		 */
		$parameter_mappings = array(
			'include'                 => 'post__in',
			'offset'                  => 'offset',
			'page'                    => 'paged',
			'per_page'                => 'posts_per_page',
			'search'                  => 'search',
			'logRowID'                => 'logRowID',
			'occasionsID'             => 'occasionsID',
			'occasionsCount'          => 'occasionsCount',
			'occasionsCountMaxReturn' => 'occasionsCountMaxReturn',
			'type'                    => 'type',
			'max_id_first_page'       => 'max_id_first_page',
			'since_id'                => 'since_id',
			'since_date'              => 'since_date',
			'date_from'               => 'date_from',
			'date_to'                 => 'date_to',
			'dates'                   => 'dates',
			'lastdays'                => 'lastdays',
			'months'                  => 'months',
			'loglevels'               => 'loglevels',
			'loggers'                 => 'loggers',
			'messages'                => 'messages',
			'users'                   => 'users',
			'user_roles'              => 'user_roles',
			'user'                    => 'user',
			'include_sticky'          => 'include_sticky',
			'only_sticky'             => 'only_sticky',
			'initiator'               => 'initiator',
			'ip_address'              => 'ip_address',
			'context_filters'         => 'context_filters',
			'metadata_search'         => 'metadata_search',
			'ai_only'                 => 'ai_only',
			'ungrouped'               => 'ungrouped',
			'orderby'                 => 'orderby',
			'order'                   => 'order',
			'skip_count_query'        => 'skip_count_query',
			// Surrounding events parameters.
			'surrounding_event_id'    => 'surrounding_event_id',
			'surrounding_count'       => 'surrounding_count',
			// Exclusion filters.
			'exclude_search'          => 'exclude_search',
			'exclude_loglevels'       => 'exclude_loglevels',
			'exclude_loggers'         => 'exclude_loggers',
			'exclude_messages'        => 'exclude_messages',
			'exclude_users'           => 'exclude_users',
			'exclude_user_roles'      => 'exclude_user_roles',
			'exclude_user'            => 'exclude_user',
			'exclude_initiator'       => 'exclude_initiator',
		);

		/*
		 * For each known parameter which is both registered and present in the request,
		 * set the parameter's value on the query $args.
		 */
		foreach ( $parameter_mappings as $api_param => $wp_param ) {
			if ( ! isset( $registered[ $api_param ], $request[ $api_param ] ) ) {
				continue;
			}

			$args[ $wp_param ] = $request[ $api_param ];
		}

		return $args;
	}

	/**
	 * Get items.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function get_items( $request ) {
		// Tmp slow requests to test slow response.
		// phpcs:ignore Squiz.Commenting.InlineComment.InvalidEndChar
		// sleep( 3 );

		$events = [];

		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found
		// Debug: return error.
		// phpcs:ignore Squiz.Commenting.InlineComment.InvalidEndChar
		// return new WP_Error( 'simple_history_error', 'Something went wrong 🤷', array( 'status' => 500 ) );

		$args = $this->get_query_args_from_request( $request );

		if ( $this->request_needs_only_short_context( $request ) ) {
			$args['context_value_max_length'] = self::SHORT_CONTEXT_VALUE_MAX_LENGTH;
		}

		$query_result = $this->run_log_query( $args );

		if ( is_wp_error( $query_result ) ) {
			return $query_result;
		}

		foreach ( $query_result['log_rows'] as $event_row ) {
			$data     = $this->prepare_item_for_response( $event_row, $request );
			$events[] = $this->prepare_response_for_collection( $data );
		}

		$request_params = $request->get_query_params();
		$collection_url = rest_url( sprintf( '%s/%s', $this->namespace, $this->rest_base ) );
		$base           = add_query_arg( urlencode_deep( $request_params ), $collection_url );

		$response = rest_ensure_response( $events );

		$query_type = $request['type'] ?? 'overview';

		// Check if this is a surrounding events query.
		$is_surrounding_query = isset( $request['surrounding_event_id'] );

		if ( $is_surrounding_query ) {
			// Add surrounding events specific headers.
			$response->header( 'X-WP-Total', (int) $query_result['total_row_count'] );
			$response->header( 'X-WP-TotalPages', 1 );
			$response->header( 'X-SimpleHistory-CenterEventId', (int) $query_result['center_event_id'] );
			$response->header( 'X-SimpleHistory-EventsBefore', (int) $query_result['events_before'] );
			$response->header( 'X-SimpleHistory-EventsAfter', (int) $query_result['events_after'] );

			if ( isset( $query_result['max_id'] ) ) {
				$response->header( 'X-SimpleHistory-MaxId', (int) $query_result['max_id'] );
			}

			if ( isset( $query_result['min_id'] ) ) {
				$response->header( 'X-SimpleHistory-MinId', (int) $query_result['min_id'] );
			}

			if ( isset( $query_result['max_date'] ) ) {
				$response->header( 'X-SimpleHistory-MaxDate', $query_result['max_date'] );
			}
		} elseif ( in_array( $query_type, [ 'overview', 'single' ], true ) ) {
			// Add pagination headers to the response for overview and single queries.
			$page        = (int) $query_result['page_current'];
			$total_posts = (int) $query_result['total_row_count'];
			$max_pages   = (int) $query_result['pages_count'];

			$response->header( 'X-WP-Total', (int) $total_posts );
			$response->header( 'X-WP-TotalPages', (int) $max_pages );

			// Add max_id and max_date for has-updates detection.
			if ( isset( $query_result['max_id'] ) ) {
				$response->header( 'X-SimpleHistory-MaxId', (int) $query_result['max_id'] );
			}

			if ( isset( $query_result['max_date'] ) ) {
				$response->header( 'X-SimpleHistory-MaxDate', $query_result['max_date'] );
			}

			if ( $page > 1 ) {
				$prev_page = $page - 1;
				if ( $prev_page > $max_pages ) {
					$prev_page = $max_pages;
				}
				$prev_link = add_query_arg( 'page', $prev_page, $base );
				$response->link_header( 'prev', $prev_link );
			}

			if ( $max_pages > $page ) {
				$next_page = $page + 1;
				$next_link = add_query_arg( 'page', $next_page, $base );
				$response->link_header( 'next', $next_link );
			}
		}

		return $response;
	}

	/**
	 * Does the request only ask for fields that read short context values?
	 *
	 * Only true when `_fields` is given and every field in it is in
	 * SHORT_CONTEXT_FIELDS. Without `_fields` every field is returned,
	 * `context` and the details included.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	protected function request_needs_only_short_context( $request ) {
		if ( empty( $request['_fields'] ) ) {
			return false;
		}

		$fields = $this->get_fields_for_response( $request );

		if ( $fields === [] ) {
			return false;
		}

		return array_diff( $fields, self::SHORT_CONTEXT_FIELDS ) === [];
	}

	/**
	 * Get the message template of an event in the site language.
	 *
	 * The stored message is the template as it read when the event was
	 * logged, in the language the site had then. The logger knows the same
	 * template in the current language, so prefer that. Fall back to the
	 * stored one when the logger is gone or no longer has the message key.
	 *
	 * @param object $item Event row.
	 * @return string Message template with its placeholders.
	 */
	private function get_message_template( $item ) {
		$message_key = $item->context['_message_key'] ?? '';
		$logger      = $this->simple_history->get_instantiated_logger_by_slug( $item->logger );

		if ( $message_key === '' || ! $logger ) {
			return $item->message;
		}

		return $logger->get_translated_message( $message_key ) ?? $item->message;
	}

	/**
	 * Display name for whoever wrote an annotation.
	 *
	 * Only the name, never the email: an annotation is shown to everyone who
	 * can read the log, which is a wider audience than the one that can write
	 * one.
	 *
	 * @since 5.34.0
	 * @param int $user_id User id.
	 * @return string Display name, or an empty string.
	 */
	protected static function get_annotation_user_name( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : false;

		return $user ? $user->display_name : '';
	}

	/**
	 * Cast a stored annotation field to a string, or give up on it.
	 *
	 * An annotation is JSON in a context row, and a context row is reachable
	 * by anything that can write to the table — so the decoded value is not
	 * guaranteed to be the shape this class wrote. `(string)` on an array
	 * emits a notice, and on an object it is an uncatchable fatal, either of
	 * which takes down the whole listing rather than the one bad event.
	 *
	 * @since 5.34.0
	 * @param mixed $value Decoded value.
	 * @return string The value as a string, or an empty string.
	 */
	protected static function scalar_or_empty_string( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Prepares a single post output for response.
	 *
	 * @param object           $item    Post object.
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response Response object.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data    = [];
		$context = $item->context ?? [];

		$fields = $this->get_fields_for_response( $request );

		if ( rest_is_field_included( 'id', $fields ) ) {
			$data['id'] = (int) $item->id;
		}

		// `date` column in database is the GTM date when the event was created.
		// So on my local computer with timezone stockholm an event was added when my computer
		// said "21 nov 2024 16:25" and the date in the
		// database is "2024-11-21 15:24:00".
		if ( rest_is_field_included( 'date_local', $fields ) ) {
			// Given a date in UTC or GMT timezone, returns that date in the timezone of the site.
			$data['date_local'] = get_date_from_gmt( $item->date );
		}

		if ( rest_is_field_included( 'date_gmt', $fields ) ) {
			$data['date_gmt'] = $item->date;
		}

		if ( rest_is_field_included( 'via', $fields ) ) {
			$row_logger  = $this->simple_history->get_instantiated_logger_by_slug( $item->logger );
			$data['via'] = $row_logger ? $row_logger->get_via( $item ) : '';
		}

		if ( rest_is_field_included( 'message', $fields ) ) {
			$message         = $this->simple_history->get_log_row_plain_text_output( $item );
			$message         = html_entity_decode( $message );
			$message         = wp_strip_all_tags( $message );
			$data['message'] = $message;
		}

		if ( rest_is_field_included( 'message_html', $fields ) ) {
			$message              = $this->simple_history->get_log_row_plain_text_output( $item );
			$data['message_html'] = $message;
		}

		if ( rest_is_field_included( 'message_uninterpolated', $fields ) ) {
			$data['message_uninterpolated'] = $item->message;
		}

		if ( rest_is_field_included( 'message_template', $fields ) ) {
			$data['message_template'] = $this->get_message_template( $item );
		}

		if ( rest_is_field_included( 'details_data', $fields ) ) {
			$data['details_data'] = $this->simple_history->get_log_row_details_output( $item )->to_json();
		}

		if ( rest_is_field_included( 'details_html', $fields ) ) {
			$data['details_html'] = $this->simple_history->get_log_row_details_output( $item )->to_html();
		}

		if ( rest_is_field_included( 'link', $fields ) ) {
			$data['link'] = Helpers::get_history_admin_url() . "#simple-history/event/{$item->id}";
		}

		if ( rest_is_field_included( 'logger', $fields ) ) {
			$data['logger'] = $item->logger;
		}

		if ( rest_is_field_included( 'message_key', $fields ) ) {
			$data['message_key'] = $item->context_message_key;
		}

		if ( rest_is_field_included( 'loglevel', $fields ) ) {
			$data['loglevel'] = $item->level;
		}

		if ( rest_is_field_included( 'initiator', $fields ) ) {
			$data['initiator'] = $item->initiator;
		}

		if ( rest_is_field_included( 'initiator_data', $fields ) ) {
			$user_avatar_data = get_avatar_data( $context['_user_id'] ?? null, [] );
			$user_avatar_url  = $user_avatar_data['url'] ?? '';
			$user_object      = get_user_by( 'id', $context['_user_id'] ?? null );

			// Deliberately not gated on the user-card capability. The initiator
			// is the person who performed an event the reader is already
			// allowed to see, so this is context for visible activity rather
			// than a directory: it cannot be walked to reach users who never
			// appear in the log. The card is gated instead, because that one
			// answers arbitrary user ids and so could be harvested.
			$user_info = [
				'user_id'           => $context['_user_id'] ?? null,
				'user_login'        => $context['_user_login'] ?? null,
				'user_email'        => $context['_user_email'] ?? null,
				'user_image'        => $this->simple_history->get_log_row_sender_image_output( $item ),
				'user_avatar_url'   => $user_avatar_url,
				'user_profile_url'  => get_edit_user_link( $context['_user_id'] ?? null ),
				'user_display_name' => is_a( $user_object, 'WP_User' ) ? $user_object->display_name : null,
			];

			$data['initiator_data'] = $user_info;
		}

		if ( rest_is_field_included( 'ip_addresses', $fields ) ) {
			// Empty object unless we are ok to include ip addresses.
			$data['ip_addresses'] = new stdClass();

			/** This filter is documented in loggers/class-logger.php */
			$include_ip_addresses_for_event = apply_filters(
				'simple_history/row_header_output/display_ip_address',
				false,
				$item
			);

			if ( $include_ip_addresses_for_event && Helpers::current_user_can_view_ip_addresses() ) {
				// Look for additional ip addresses.
				$arr_found_additional_ip_headers = Helpers::get_event_ip_number_headers( $item );

				$arr_ip_addresses = array_merge(
					// Remote addr always exists.
					[ '_server_remote_addr' => $context['_server_remote_addr'] ],
					$arr_found_additional_ip_headers
				);

				$data['ip_addresses'] = $arr_ip_addresses;
			}
		}

		if ( rest_is_field_included( 'occasions_id', $fields ) ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$data['occasions_id'] = $item->occasionsID;
		}

		if ( rest_is_field_included( 'subsequent_occasions_count', $fields ) ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$data['subsequent_occasions_count'] = (int) $item->subsequentOccasions;
		}

		if ( rest_is_field_included( 'sticky', $fields ) ) {
			$data['sticky'] = isset( $item->context['_sticky'] );
		}

		if ( rest_is_field_included( 'annotation', $fields ) ) {
			// Read-only here. Writing one is a premium route, gated on
			// manage_options the same way sticky is.
			//
			// Decoded straight from the context already loaded with the row,
			// rather than through Event::get_annotation(): that constructor
			// reloads the event, which would be one extra query per row in a
			// hundred-row listing.
			$annotation = json_decode( $context['_annotation'] ?? '', true );

			if ( ! is_array( $annotation ) ) {
				$annotation = null;
			}

			// Every field is read defensively. The stored value is JSON in a
			// context row, and a context row is reachable by anything that can
			// write to the table — so a hand-edited or half-written
			// `_annotation` must not be able to turn one bad event into a 500
			// for the whole listing. `count()` on a non-array is a TypeError
			// on PHP 8, and a missing `text` is an undefined-index warning.
			//
			// The two string fields go through scalar_or_empty_string()
			// rather than a bare cast, which is what the paragraph above
			// always claimed and did not do: `(string)` on an array emits
			// "Array to string conversion", and on an object it is a fatal —
			// so one hand-edited row took the whole listing down.
			$data['annotation'] = $annotation === null
				? null
				: [
					'text'           => self::scalar_or_empty_string( $annotation['text'] ?? null ),
					'user_id'        => (int) ( $annotation['user_id'] ?? 0 ),
					'user_name'      => self::get_annotation_user_name( $annotation['user_id'] ?? 0 ),
					'updated_at'     => self::scalar_or_empty_string( $annotation['updated_at'] ?? null ),
					'revision_count' => is_array( $annotation['history'] ?? null )
						? count( $annotation['history'] )
						: 0,
				];
		}

		if ( rest_is_field_included( 'sticky_appended', $fields ) ) {
			$data['sticky_appended'] = isset( $item->sticky_appended );
		}

		if ( rest_is_field_included( 'backfilled', $fields ) ) {
			$data['backfilled'] = isset( $item->context[ Existing_Data_Importer::BACKFILLED_CONTEXT_KEY ] );
		}

		if ( rest_is_field_included( 'network_fallback', $fields ) ) {
			// Only expose the flag while no network log provider is
			// registered. Once one is, new events route to the network log
			// and a note on historical events would be noise — the
			// dedicated log is right there in Network Admin.
			//
			// And only to super admins: the note explains that the event
			// belongs in a network-wide log, which is only something a
			// user who administers the whole network can act on.
			$data['network_fallback'] = isset( $item->context[ Logger::NETWORK_FALLBACK_CONTEXT_KEY ] )
				&& ! Helpers::network_log_provider_registered()
				&& current_user_can( 'manage_network' );
		}

		if ( rest_is_field_included( 'reactions', $fields ) && Helpers::reactions_are_enabled() ) {
			$raw            = $item->context['_reactions'] ?? null;
			$reactions_data = $raw ? (array) json_decode( $raw, true ) : [];
			$current_user   = get_current_user_id();
			$formatted      = [];

			foreach ( $reactions_data as $type => $user_ids ) {
				$user_names = array_map(
					function ( $user_id ) {
						$user = get_userdata( $user_id );
						return $user ? $user->display_name : __( 'Unknown user', 'simple-history' );
					},
					$user_ids
				);

				$formatted[ $type ] = [
					'count'      => count( $user_ids ),
					'user_ids'   => $user_ids,
					'user_names' => $user_names,
					'reacted'    => in_array( $current_user, $user_ids, true ),
				];
			}

			$data['reactions'] = $formatted;
		}

		if ( rest_is_field_included( 'ai_origin', $fields ) ) {
			$ai_agent_key = \Simple_History\Services\AI_Initiator_Detector::CONTEXT_KEY_AGENT;

			if ( isset( $context[ $ai_agent_key ] ) ) {
				$data['ai_origin'] = [
					'agent_name'   => (string) $context[ $ai_agent_key ],
					'detected_via' => (string) ( $context[ \Simple_History\Services\AI_Initiator_Detector::CONTEXT_KEY_DETECTED_VIA ] ?? '' ),
					'application'  => (string) ( $context[ \Simple_History\Services\AI_Initiator_Detector::CONTEXT_KEY_APPLICATION ] ?? '' ),
				];
			} else {
				$data['ai_origin'] = null;
			}
		}

		if ( rest_is_field_included( 'context', $fields ) ) {
			$context_for_output = $item->context ?? [];

			// IP addresses, and the WP-CLI server usernames and SSH client IPs,
			// only for users with the view IP address capability.
			$context_for_output = Helpers::filter_ip_addresses_for_current_user( $context_for_output );

			// `_annotation` never goes out raw.
			//
			// The `annotation` field above deliberately publishes only the
			// current text and a count of earlier versions — the history
			// itself, every previous note with its author and timestamp, is
			// withheld. Raw context went around that completely: the same
			// JSON blob came back through `_fields=context`, and core's own
			// event-details modal prints every context key, so the whole
			// revision history of a note was one click away for anyone who
			// can read the log. The shaped field above is the public form of
			// an annotation; this is the private one.
			unset( $context_for_output['_annotation'] );

			$data['context'] = $context_for_output;
		}

		if ( rest_is_field_included( 'permalink', $fields ) ) {
			$data['permalink'] = sprintf(
				'%s#simple-history/event/%d',
				Helpers::get_history_admin_url(),
				$item->id
			);
		}

		if ( rest_is_field_included( 'action_links', $fields ) ) {
			$data['action_links'] = $this->simple_history->get_action_links( $item );
		}

		if ( rest_is_field_included( 'object_history_link', $fields ) ) {
			$data['object_history_link'] = $this->simple_history->get_object_history_link( $item );
		}

		// Wrap the data in a response object.
		return rest_ensure_response( $data );
	}

	/**
	 * Check if current user can create items.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool|WP_Error True if user can create items, WP_Error object otherwise.
	 */
	public function create_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Create one item from the collection.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function create_item( $request ) {
		$message = $request->get_param( 'message' );
		$note    = $request->get_param( 'note' );
		$level   = $request->get_param( 'level' ) ?? 'info';
		$date    = $request->get_param( 'date' );

		if ( ! Log_Levels::is_valid_level( $level ) ) {
			return new WP_Error(
				'rest_invalid_log_level',
				__( 'Invalid log level specified.', 'simple-history' ),
				array( 'status' => 400 )
			);
		}

		// Validate date format if provided.
		if ( ! empty( $date ) ) {
			// Check if date is in valid MySQL datetime format (Y-m-d H:i:s).
			$parsed_date = \DateTime::createFromFormat( 'Y-m-d H:i:s', $date );
			if ( ! $parsed_date || $parsed_date->format( 'Y-m-d H:i:s' ) !== $date ) {
				return new WP_Error(
					'rest_invalid_date',
					__( 'Invalid date format. Please use Y-m-d H:i:s format (e.g., 2024-01-15 14:30:00).', 'simple-history' ),
					array( 'status' => 400 )
				);
			}
		}

		$logger = $this->simple_history->get_instantiated_logger_by_slug( 'CustomEntryLogger' );
		if ( ! $logger ) {
			return new WP_Error(
				'rest_logger_not_found',
				__( 'Custom entry logger could not be initialized.', 'simple-history' ),
				array( 'status' => 500 )
			);
		}

		$context = [
			'message' => $message,
		];

		if ( ! empty( $note ) ) {
			$context['note'] = $note;
		}

		// Add custom date if provided.
		// The _date context parameter is handled by the logger
		// and will override the default current timestamp.
		if ( ! empty( $date ) ) {
			$context['_date'] = $date;
		}

		$method = $level . '_message';
		$logger->$method( 'custom_entry_added', $context );

		return new \WP_REST_Response(
			array(
				'message' => 'Event logged successfully',
				'data'    => array(
					'status' => 201,
				),
			),
			201
		);
	}

	/**
	 * Checks if a given request has access to update an event.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool|\WP_Error True if the request has access to update the item, WP_Error object otherwise.
	 */
	public function update_item_permissions_check( $request ) {
		// User must be logged in and have manage_options capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden_context',
				__( 'Sorry, you are not allowed to update events.', 'simple-history' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// Event must exist.
		if ( ! Helpers::event_exists( $request['id'] ) ) {
			return new WP_Error(
				'rest_event_invalid_id',
				__( 'Invalid event ID.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		return true;
	}

	/**
	 * Sticks an event by setting its sticky status.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function stick_event( $request ) {
		$event = $this->create_event( $request['id'] );

		if ( ! $event->exists() ) {
			return new WP_Error(
				'rest_event_not_found',
				__( 'Event not found.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $event->stick() ) {
			return new WP_Error(
				'rest_stick_event_failed',
				__( 'Failed to stick event.', 'simple-history' ),
				array( 'status' => 500 )
			);
		}

		$data = $this->prepare_item_for_response( $event->get_data(), $request );
		return rest_ensure_response( $data );
	}

	/**
	 * Unsticks an event by removing its sticky status.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function unstick_event( $request ) {
		$event = $this->create_event( $request['id'] );

		if ( ! $event->exists() ) {
			return new WP_Error(
				'rest_event_not_found',
				__( 'Event not found.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $event->unstick() ) {
			return new WP_Error(
				'rest_unstick_event_failed',
				__( 'Failed to unstick event.', 'simple-history' ),
				array( 'status' => 500 )
			);
		}

		$data = $this->prepare_item_for_response( $event->get_data(), $request );
		return rest_ensure_response( $data );
	}

	/**
	 * Get allowed reaction types. Filterable so premium can add more.
	 *
	 * Marked protected so REST controller subclasses can share the same
	 * allow-list when registering their own routes.
	 *
	 * @since 5.33.0 Protected instead of private.
	 * @return array List of allowed reaction type strings.
	 */
	protected function get_allowed_reaction_types(): array {
		return apply_filters(
			'simple_history/reactions/allowed_types',
			[ 'thumbsup' ]
		);
	}

	/**
	 * Add a reaction to an event.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function react_to_event( $request ) {
		if ( ! Helpers::reactions_are_enabled() ) {
			return new WP_Error(
				'rest_reactions_disabled',
				__( 'Reactions are not enabled.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		$event = $this->create_event( $request['id'] );

		if ( ! $event->exists() ) {
			return new WP_Error(
				'rest_event_not_found',
				__( 'Event not found.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		$type    = $request->get_param( 'type' );
		$user_id = get_current_user_id();

		if ( ! $event->add_reaction( $type, $user_id ) ) {
			return new WP_Error(
				'rest_react_failed',
				__( 'Failed to add reaction.', 'simple-history' ),
				array( 'status' => 500 )
			);
		}

		$data = $this->prepare_item_for_response( $event->get_data(), $request );
		return rest_ensure_response( $data );
	}

	/**
	 * Remove a reaction from an event.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function unreact_to_event( $request ) {
		if ( ! Helpers::reactions_are_enabled() ) {
			return new WP_Error(
				'rest_reactions_disabled',
				__( 'Reactions are not enabled.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		$event = $this->create_event( $request['id'] );

		if ( ! $event->exists() ) {
			return new WP_Error(
				'rest_event_not_found',
				__( 'Event not found.', 'simple-history' ),
				array( 'status' => 404 )
			);
		}

		$type    = $request->get_param( 'type' );
		$user_id = get_current_user_id();

		if ( ! $event->remove_reaction( $type, $user_id ) ) {
			return new WP_Error(
				'rest_unreact_failed',
				__( 'Failed to remove reaction.', 'simple-history' ),
				array( 'status' => 500 )
			);
		}

		$data = $this->prepare_item_for_response( $event->get_data(), $request );
		return rest_ensure_response( $data );
	}

	/**
	 * Validate initiator parameter.
	 *
	 * @param mixed            $value   Value of the parameter.
	 * @param \WP_REST_Request $request REST request object.
	 * @param string           $param   Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error otherwise.
	 */
	public function validate_initiator_param( $value, $request, $param ) {
		$valid_initiators = Log_Initiators::get_valid_initiators();

		if ( is_string( $value ) ) {
			// Single initiator.
			if ( ! in_array( $value, $valid_initiators, true ) ) {
				return new WP_Error(
					'rest_invalid_param',
					/* translators: %1$s: parameter name, %2$s: list of valid values */
					sprintf( __( '%1$s is not one of %2$s', 'simple-history' ), $param, implode( ', ', $valid_initiators ) ),
					array( 'status' => 400 )
				);
			}
		} elseif ( is_array( $value ) ) {
			// Multiple initiators.
			foreach ( $value as $initiator ) {
				if ( ! is_string( $initiator ) || ! in_array( $initiator, $valid_initiators, true ) ) {
					return new WP_Error(
						'rest_invalid_param',
						/* translators: %1$s: parameter name, %2$s: list of valid values */
						sprintf( __( '%1$s is not one of %2$s', 'simple-history' ), $param, implode( ', ', $valid_initiators ) ),
						array( 'status' => 400 )
					);
				}
			}
		} else {
			return new WP_Error(
				'rest_invalid_param',
				/* translators: %s: parameter name */
				sprintf( __( '%s must be a string or array of strings', 'simple-history' ), $param ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Sanitize initiator parameter.
	 *
	 * @param mixed            $value   Value of the parameter.
	 * @param \WP_REST_Request $request REST request object.
	 * @param string           $param   Parameter name.
	 * @return string|array Sanitized value.
	 */
	public function sanitize_initiator_param( $value, $request, $param ) {
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}

		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}

		return (string) $value;
	}

	/**
	 * Returns the auto-backfill status including per-type available and imported counts.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_backfill_status() {
		$status = Services\Auto_Backfill_Service::get_status();

		if ( ! $status ) {
			return rest_ensure_response(
				[
					'completed'  => false,
					'type_stats' => [],
				]
			);
		}

		$type_stats = $status['type_stats'] ?? [];

		// Add pre-formatted localized labels (e.g. "247 more posts", "1 more page")
		// so the frontend can display them without manual pluralization.
		foreach ( $type_stats as $type => &$stats ) {
			$missed = $stats['available'] - $stats['imported'];

			if ( $type === 'user' ) {
				$stats['missed_label'] = sprintf(
					/* translators: %s: Number of users */
					_n( '%s more user', '%s more users', $missed, 'simple-history' ),
					number_format_i18n( $missed )
				);
			} else {
				$post_type_obj = get_post_type_object( $type );

				if ( $post_type_obj ) {
					$stats['missed_label'] = sprintf(
						/* translators: 1: Number of items, 2: Post type label (singular or plural) */
						__( '%1$s more %2$s', 'simple-history' ),
						number_format_i18n( $missed ),
						$missed === 1 ? $post_type_obj->labels->singular_name : $post_type_obj->labels->name
					);
				} else {
					$stats['missed_label'] = number_format_i18n( $missed ) . ' more ' . $type;
				}
			}

			// For locales whose thousands separator is a space (Swedish, French, ...),
			// WP_Locale stores the separator as the literal string "&nbsp;", so
			// number_format_i18n() returns "1&nbsp;234". That is fine in a PHP template,
			// but this value goes out over REST and is rendered by React as a text node,
			// which escapes it — the user would literally read "1&nbsp;234 more posts".
			// A REST payload should carry data, not HTML entities, so decode to a real
			// non-breaking space here.
			$stats['missed_label'] = html_entity_decode( $stats['missed_label'], ENT_QUOTES, 'UTF-8' );
		}
		unset( $stats );

		return rest_ensure_response(
			[
				'completed'  => (bool) ( $status['completed'] ?? false ),
				'type_stats' => $type_stats,
			]
		);
	}
}
