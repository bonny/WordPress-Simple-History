<?php
/**
 * Privacy data handler service for Simple History.
 *
 * @package Simple_History
 */

namespace Simple_History\Services;

use Simple_History\Helpers;
use Simple_History\Log_Initiators;
use Simple_History\Log_Query;

/**
 * Registers Simple History with WordPress's personal-data privacy tools
 * (Tools → Export/Erase Personal Data).
 *
 * The exporter includes the person's own (initiator) events and subject
 * events (activity about them performed by others). Other people's
 * identities are redacted in both. People without an account are found by
 * email, for example as commenters.
 *
 * The eraser keeps every log entry as an audit record and removes some
 * details from them. From the person's own events: their name, username,
 * email address, role, IP address, user agent and referer. From events
 * others performed on them: their email address (login and user id stay
 * unless a filter says otherwise). The comment text and other content of
 * an event are not changed.
 *
 * @since 5.29.0
 */
class Privacy_Data_Handler extends Service {
	/**
	 * Privacy group / eraser id used by WordPress to bucket our data.
	 *
	 * @var string
	 */
	private const GROUP_ID = 'simple-history';

	/**
	 * Number of events processed per export/erase page.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Slug of the logger that records privacy requests. The eraser leaves its
	 * events alone, since they are the record of the request.
	 *
	 * @var string
	 */
	private const PRIVACY_LOGGER_SLUG = 'SH_Privacy_Logger';

	/**
	 * Value stored in place of a removed detail that the event's message
	 * uses as a placeholder. Fixed and untranslated, since it is stored data.
	 *
	 * @var string
	 */
	private const REMOVED_MARKER = '[removed]';

	/**
	 * Values shorter than this are never removed by the value sweep, so a
	 * short name like "Al" doesn't wipe unrelated values.
	 *
	 * @var int
	 */
	private const SWEEP_MIN_LENGTH = 3;

	/**
	 * Context keys the value sweep never touches, since the event needs them
	 * to render. `_user_id` is zeroed separately.
	 *
	 * @var string[]
	 */
	private const SWEEP_PROTECTED_KEYS = array( '_message_key', '_initiator', '_occasionsID', '_user_id' );

	/**
	 * Email context keys mapped to the keys stored next to them about the same
	 * person: a commenter's email and their name and website.
	 *
	 * @var array<string,string[]>
	 */
	private const PAIRED_CONTEXT_KEYS = array(
		'comment_author_email' => array( 'comment_author', 'comment_author_url' ),
		'_user_email'          => array( '_user_login' ),
	);

	/**
	 * Memoized subject context keys (the result of the filterable map), so the
	 * filter runs once per request instead of once per exported subject event.
	 *
	 * @var array{id:string[],login:string[],email:string[]}|null
	 */
	private $subject_context_keys_cache = null;

	/**
	 * Memoized result of the `simple_history/privacy/email_context_keys` filter.
	 *
	 * @var string[]|null
	 */
	private $email_context_keys_cache = null;

	/**
	 * Register hooks for the privacy export and erasure integrations.
	 *
	 * @inheritdoc
	 */
	public function loaded() {
		// Suggested privacy policy text, under Settings → Privacy → Policy Guide.
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Add suggested text for the site's privacy policy.
	 *
	 * WordPress shows it under Settings → Privacy → Policy Guide for the site
	 * owner to copy and adapt; it is never written into the policy page.
	 *
	 * The text is a fixed template with placeholders, not built from the
	 * settings. WordPress fingerprints it and tells admins when it changes,
	 * so a text that followed the settings would raise that notice on every
	 * settings change, and every rewording raises it on every site.
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'Simple History', wp_kses_post( self::get_privacy_policy_content() ) );
	}

	/**
	 * Get the suggested privacy policy text as HTML.
	 *
	 * @return string
	 */
	public static function get_privacy_policy_content() {
		$paragraphs = array(
			__( 'This site keeps an activity log of changes and sign-ins, used for [security and troubleshooting].', 'simple-history' ),
			__( 'When you are logged in and make changes, such as editing a post or updating your profile, the log records your username, email address, user role and the time of the change. When anyone logs in, or tries to log in and fails, the log also records the username that was entered and the browser\'s user agent string.', 'simple-history' ),
			__( 'The log also stores the IP address the request came from and the address of the previous page (the referrer). IP addresses are masked before they are stored: the last part is removed, so 192.168.1.23 is saved as 192.168.1.x. A masked address is stored with the rest of the log entry, so it can still be linked to you. [If this site stores full IP addresses, replace the two sentences above with: "The full IP address is stored."]', 'simple-history' ),
			__( 'The log can also hold personal data of people who did not make the change themselves. When a comment is posted or moderated, the log records the commenter\'s name, email address, website, IP address, user agent string and the comment text. When an administrator creates, edits or deletes a user account, the log records that account\'s username and email address.', 'simple-history' ),
			__( 'Log entries are deleted automatically after [number] days. [Or: Log entries are kept until an administrator deletes them.]', 'simple-history' ),
			__( '[List any services that receive log data, such as log forwarding or monitoring services, and IP lookup services (ipinfo.io) that administrators use. Delete this paragraph if there are none.]', 'simple-history' ),
			__( 'If you have an account on this site, an export of your personal data includes log entries for actions you performed and for actions others performed on your account. [Describe how people can ask to access or delete their data, as set out elsewhere in this policy.]', 'simple-history' ),
			__( '[Optional: If you ask us to erase your data, your name, username, email address, IP address and browser details are removed from the log entries for actions you performed, and your email address from other log entries about you. The entries themselves are kept until they are deleted as described above.]', 'simple-history' ),
			__( '[Optional, for sites subject to the GDPR or UK GDPR: the legal basis is usually legitimate interests in keeping the site secure and administering it (Art. 6(1)(f); see Recital 49). For staff accounts, employment law may also apply.]', 'simple-history' ),
		);

		// An instruction to the site owner. Core leaves elements with this class out when the text is copied.
		$html = '<p class="privacy-policy-tutorial">' . esc_html__( '[Suggested text for the site owner to adapt. Remove anything that does not match how this site is set up.]', 'simple-history' ) . '</p>';

		foreach ( $paragraphs as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}

		return $html;
	}

	/**
	 * Register Simple History as a personal-data exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters[ self::GROUP_ID ] = array(
			'exporter_friendly_name' => __( 'Simple History activity log', 'simple-history' ),
			'callback'               => array( $this, 'export_user_data' ),
		);

		return $exporters;
	}

	/**
	 * Export one page of the requester's activity-log data: events they
	 * initiated plus events where they are the subject of someone else's
	 * action. Other people's identities are redacted in both (GDPR Art. 15(4)).
	 *
	 * People without an account are matched on the email-valued context keys
	 * (see get_email_match_keys()), for example as a commenter.
	 *
	 * @param string $email_address Email from the privacy request.
	 * @param int    $page          1-based page number.
	 * @return array{data:array,done:bool}
	 */
	public function export_user_data( $email_address, $page = 1 ) {
		$user = $this->get_requester_user( $email_address );

		if ( $user === null && ! is_email( $email_address ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		// Resolve only this page's event ids (and each one's role) directly in
		// SQL, so we don't recompute and load the user's entire id set into
		// memory on every page WordPress requests.
		$page_result = $this->get_event_id_page( $email_address, $user, $page );
		$roles       = $page_result['roles'];

		$export_items = array();

		if ( ! empty( $roles ) ) {
			$page_ids = array_keys( $roles );
			$rows     = $this->get_event_rows_by_ids( $page_ids );
			$own      = $this->get_own_identifiers( $email_address, $user );

			foreach ( $page_ids as $id ) {
				if ( ! isset( $rows[ $id ] ) ) {
					continue;
				}

				if ( $roles[ $id ] === 'subject' ) {
					$export_items[] = $this->build_subject_export_item( $rows[ $id ], $own );
				} else {
					$export_items[] = $this->build_initiator_export_item( $rows[ $id ], $own );
				}
			}
		}

		return array(
			'data' => $export_items,
			'done' => $page_result['done'],
		);
	}

	/**
	 * Resolve one page of the user's event ids — initiator and subject combined,
	 * de-duplicated (initiator wins), newest first — paginated entirely in SQL.
	 *
	 * Without an account there is no initiator arm, and every match is a
	 * subject event.
	 *
	 * @param string        $email_address Email from the privacy request.
	 * @param \WP_User|null $user          The requester's account, if any.
	 * @param int           $page          1-based page number.
	 * @return array{roles:array<int,string>,done:bool} id => 'initiator'|'subject', and whether this is the last page.
	 */
	private function get_event_id_page( $email_address, $user, $page ) {
		global $wpdb;

		$contexts_table = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();

		$page_num = max( 1, (int) $page );
		$offset   = ( $page_num - 1 ) * self::PAGE_SIZE;

		$arms   = array();
		$params = array();

		// Initiator arm: events the user performed (is_init = 1).
		if ( $user instanceof \WP_User ) {
			$arms[] = "SELECT history_id, 1 AS is_init FROM {$contexts_table} WHERE `key` = %s AND value = %s";
			$params = array( '_user_id', (string) $user->ID );
		}

		// Subject arm(s): events performed on the user by others (is_init = 0).
		list( $subject_clauses, $subject_params ) = $this->build_subject_match( $email_address, $user );

		if ( ! empty( $subject_clauses ) ) {
			$arms[] = "SELECT history_id, 0 AS is_init FROM {$contexts_table} WHERE " . implode( ' OR ', $subject_clauses );
			$params = array_merge( $params, $subject_params );
		}

		if ( empty( $arms ) ) {
			return array(
				'roles' => array(),
				'done'  => true,
			);
		}

		$union = implode( ' UNION ALL ', $arms );

		// MAX(is_init) lets an id that is both initiator and subject collapse to
		// a single initiator row. Fetch one extra row to detect further pages
		// without a separate COUNT query.
		$sql      = "SELECT history_id, MAX(is_init) AS is_init FROM ( {$union} ) AS combined GROUP BY history_id ORDER BY history_id DESC LIMIT %d OFFSET %d";
		$params[] = self::PAGE_SIZE + 1;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		$has_more = count( $results ) > self::PAGE_SIZE;
		$results  = array_slice( $results, 0, self::PAGE_SIZE );

		$roles = array();

		foreach ( $results as $r ) {
			$roles[ (int) $r->history_id ] = (int) $r->is_init === 1 ? 'initiator' : 'subject';
		}

		return array(
			'roles' => $roles,
			'done'  => ! $has_more,
		);
	}

	/**
	 * Build the SQL OR-clauses (and bound params) that match events where the
	 * requester is the subject/target: by id, then login, then email for a
	 * user, and by email alone for someone without an account.
	 *
	 * @param string        $email_address Email from the privacy request.
	 * @param \WP_User|null $user          The requester's account, if any.
	 * @param bool          $with_id_login Whether to match id and login keys too.
	 * @param string        $column_prefix Table alias plus dot, or empty.
	 * @return array{0:string[],1:array<int,string>} [ clauses, params ].
	 */
	private function build_subject_match( $email_address, $user, $with_id_login = true, $column_prefix = '' ) {
		$keys = $this->get_subject_context_keys();

		$clauses = array();
		$params  = array();

		if ( $user instanceof \WP_User && $with_id_login ) {
			$this->add_key_value_clause( $clauses, $params, $keys['id'], (string) $user->ID, $column_prefix );
			$this->add_key_value_clause( $clauses, $params, $keys['login'], (string) $user->user_login, $column_prefix );
		}

		$email = $user instanceof \WP_User ? (string) $user->user_email : (string) $email_address;

		$this->add_key_value_clause( $clauses, $params, $this->get_email_match_keys(), $email, $column_prefix );

		return array( $clauses, $params );
	}

	/**
	 * Add one `key IN ( ... ) AND value = %s` clause, which the index on `key`
	 * can serve. Does nothing for an empty key list or value.
	 *
	 * @param string[]          $clauses       Clauses, appended to.
	 * @param array<int,string> $params        Bound params, appended to.
	 * @param string[]          $keys          Context keys.
	 * @param string            $value         Value to match.
	 * @param string            $column_prefix Table alias plus dot, or empty.
	 * @return void
	 */
	private function add_key_value_clause( &$clauses, &$params, $keys, $value, $column_prefix ) {
		$keys = array_values( array_unique( (array) $keys ) );

		if ( empty( $keys ) || $value === '' ) {
			return;
		}

		$clauses[] = "( {$column_prefix}`key` IN ( " . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . " ) AND {$column_prefix}value = %s )";
		$params    = array_merge( $params, $keys, array( $value ) );
	}

	/**
	 * Context keys whose value can be the requester's email address: the
	 * subject email keys plus the keys from the
	 * `simple_history/privacy/email_context_keys` filter.
	 *
	 * These are how a person without an account is found, for example as a
	 * commenter or as the username typed into a failed login. When the
	 * typed username is the requester's email, it matches here too.
	 *
	 * @return string[]
	 */
	private function get_email_match_keys() {
		if ( $this->email_context_keys_cache === null ) {
			$keys = array( '_user_email', 'comment_author_email', 'login_email', 'failed_username', 'login', 'failed_login_username' );

			/**
			 * Filters the context keys whose value can be a person's email
			 * address. The privacy export and eraser use them to find events
			 * about a person, also when the person has no account on the site.
			 *
			 * @since 5.38.0
			 *
			 * @param string[] $keys Context keys.
			 */
			$this->email_context_keys_cache = array_values( (array) apply_filters( 'simple_history/privacy/email_context_keys', $keys ) );
		}

		$subject = $this->get_subject_context_keys();

		return array_values( array_unique( array_merge( $subject['email'], $this->email_context_keys_cache ) ) );
	}

	/**
	 * Look up the account for a privacy request email.
	 *
	 * @param string $email_address Email from the privacy request.
	 * @return \WP_User|null
	 */
	private function get_requester_user( $email_address ) {
		$user = get_user_by( 'email', $email_address );

		return $user instanceof \WP_User ? $user : null;
	}

	/**
	 * Context keys that identify a user an event was performed *on* (the
	 * subject/target), grouped by how their value matches the requester.
	 * Filterable so other loggers can register their own subject keys.
	 *
	 * @return array{id:string[],login:string[],email:string[]}
	 */
	private function get_subject_context_keys() {
		if ( $this->subject_context_keys_cache !== null ) {
			return $this->subject_context_keys_cache;
		}

		$keys = array(
			'id'    => array( 'created_user_id', 'edited_user_id', 'deleted_user_id', 'old_user_id', 'reassign_user_id', 'login_id', 'user_id' ),
			'login' => array( 'created_user_login', 'edited_user_login', 'deleted_user_login', 'login', 'failed_username', 'failed_login_username', 'user_login', 'user_login_to', 'user_login_from' ),
			'email' => array( 'created_user_email', 'edited_user_email', 'deleted_user_email', 'login_email', 'user_email' ),
		);

		/**
		 * Filters the context keys used to find events where a user is the
		 * subject/target, for the privacy data export.
		 *
		 * @param array $keys Keys grouped by 'id', 'login', 'email'.
		 */
		$this->subject_context_keys_cache = apply_filters( 'simple_history/privacy/subject_context_keys', $keys );

		return $this->subject_context_keys_cache;
	}

	/**
	 * Load event rows for a set of ids, keyed by id. Bypasses logger-capability
	 * filtering so the export is complete.
	 *
	 * @param int[] $ids Event ids.
	 * @return array<int,object>
	 */
	private function get_event_rows_by_ids( $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}

		$query_result = ( new Log_Query() )->query(
			array(
				'post__in'                   => array_map( 'intval', $ids ),
				'posts_per_page'             => count( $ids ),
				'paged'                      => 1,
				'ungrouped'                  => true,
				'ignore_logger_capabilities' => true,
			)
		);

		$rows = array();

		if ( ! empty( $query_result['log_rows'] ) && is_array( $query_result['log_rows'] ) ) {
			foreach ( $query_result['log_rows'] as $row ) {
				$rows[ (int) $row->id ] = $row;
			}
		}

		return $rows;
	}

	/**
	 * Build an export item for an event the requester initiated: their own IP
	 * address and user agent are included, and other people named in the
	 * message are redacted the same way as in subject events.
	 *
	 * @param object   $row Log_Query row.
	 * @param string[] $own The requester's own identifiers, lowercased.
	 * @return array
	 */
	private function build_initiator_export_item( $row, $own ) {
		return array(
			'group_id'    => self::GROUP_ID,
			'group_label' => __( 'Simple History activity log', 'simple-history' ),
			'item_id'     => 'sh-event-' . $row->id,
			'data'        => $this->build_export_item_data( $row, $own ),
		);
	}

	/**
	 * The requester's own identifiers, lowercased: the request email and, for
	 * a user, their id, login, email, display name, nicename, first and last
	 * name. Redaction keeps these and replaces everyone else's.
	 *
	 * @param string        $email_address Email from the privacy request.
	 * @param \WP_User|null $user          The requester's account, if any.
	 * @return string[]
	 */
	private function get_own_identifiers( $email_address, $user ) {
		$own = array( $email_address );

		if ( $user instanceof \WP_User ) {
			$own = array_merge(
				$own,
				array(
					$user->ID,
					$user->user_login,
					$user->user_email,
					$user->display_name,
					$user->user_nicename,
					$user->first_name,
					$user->last_name,
				)
			);
		}

		$own = array_map( array( $this, 'normalize_value' ), $own );

		return array_values(
			array_filter(
				array_unique( $own ),
				static function ( $v ) {
					return $v !== '';
				}
			)
		);
	}

	/**
	 * Build a redacted export item for an event where the requester is the
	 * subject of someone else's action. Omits the actor's IP/user-agent and
	 * redacts any third-party login/email from the message (GDPR Art. 15(4)).
	 *
	 * @param object   $row Log_Query row.
	 * @param string[] $own The requester's own identifiers, lowercased.
	 * @return array
	 */
	private function build_subject_export_item( $row, $own ) {
		$message = $this->render_redacted_message( $row, $own );

		$data   = $this->build_common_fields( $row );
		$data[] = array(
			'name'  => __( 'Action concerning you', 'simple-history' ),
			'value' => $message,
		);

		return array(
			'group_id'    => self::GROUP_ID . '-subject',
			'group_label' => __( 'Simple History — activity concerning you (performed by others)', 'simple-history' ),
			'item_id'     => 'sh-event-' . $row->id,
			'data'        => $data,
		);
	}

	/**
	 * Render an event's plain-text message with every third party's
	 * identifiers replaced by "[redacted]" and the requester's own kept
	 * (GDPR Art. 15(4)).
	 *
	 * @param object   $row Log_Query row.
	 * @param string[] $own The requester's own identifiers, lowercased.
	 * @return string
	 */
	private function render_redacted_message( $row, $own ) {
		// Redact third-party identifiers in the CONTEXT before rendering, so the
		// message interpolates "[redacted]" in place of each other person's
		// placeholder. This covers logins, emails AND display names, and avoids
		// corrupting unrelated text (a blind str_ireplace on the rendered string
		// would turn e.g. "latest" into "la[redacted]" for a login "test").
		//
		// IMPORTANT: redaction correctness assumes a logger's plain-text output
		// renders identity ONLY from the (now-redacted) context — i.e. via
		// message placeholders. Core loggers hold to this; the User_Logger
		// override re-fetches the user via get_user_by() but uses only the
		// numeric ID for an edit-link URL (stripped by wp_strip_all_tags below),
		// never the live name. A logger that interpolated a freshly-fetched
		// display name/email instead of the context placeholder would bypass
		// this redaction — don't do that in a logger meant for subject events.
		$redacted_row = $this->redact_third_party_context( $row, $own );

		$message = \Simple_History\Simple_History::get_instance()->get_log_row_plain_text_output( $redacted_row );
		$message = html_entity_decode( wp_strip_all_tags( $message ), ENT_QUOTES );

		// Defence in depth: scrub any third-party email a logger baked literally
		// into the message text. Emails are distinctive enough to replace without
		// corrupting surrounding words.
		$message = $this->redact_literal_emails( $message, $row->context, $own );

		return $message;
	}

	/**
	 * Build the export fields shared by initiator and subject events: the dates,
	 * logger and level. Callers append their own message / PII fields.
	 *
	 * @param object $row Log_Query row object.
	 * @return array<int,array{name:string,value:string}>
	 */
	private function build_common_fields( $row ) {
		return array(
			array(
				'name'  => __( 'Date', 'simple-history' ),
				'value' => get_date_from_gmt( $row->date ),
			),
			array(
				'name'  => __( 'Date (UTC)', 'simple-history' ),
				'value' => $row->date,
			),
			array(
				'name'  => __( 'Logger', 'simple-history' ),
				'value' => $row->logger,
			),
			array(
				'name'  => __( 'Level', 'simple-history' ),
				'value' => $row->level,
			),
		);
	}

	/**
	 * Return a copy of the row whose context has every third party's identifying
	 * value replaced with "[redacted]", leaving the requester's own identifiers
	 * intact. Redacting at the context level (before interpolation) means only
	 * the actual identity placeholders are masked — surrounding message text is
	 * never corrupted.
	 *
	 * The values stored with a key in PAIRED_CONTEXT_KEYS count as the
	 * requester's own when the email key next to them is theirs, so a
	 * commenter's own name is kept in their export.
	 *
	 * @param object   $row Log_Query row.
	 * @param string[] $own The requester's own identifiers, lowercased.
	 * @return object Cloned row with a redacted context.
	 */
	private function redact_third_party_context( $row, $own ) {
		$context = is_array( $row->context ) ? $row->context : array();

		foreach ( self::PAIRED_CONTEXT_KEYS as $email_key => $paired_keys ) {
			if ( ! isset( $context[ $email_key ] ) || ! in_array( $this->normalize_value( $context[ $email_key ] ), $own, true ) ) {
				continue;
			}

			foreach ( $paired_keys as $paired_key ) {
				if ( ! isset( $context[ $paired_key ] ) ) {
					continue;
				}

				$own[] = $this->normalize_value( $context[ $paired_key ] );
			}
		}

		foreach ( $this->get_identity_context_keys() as $key ) {
			if ( ! isset( $context[ $key ] ) ) {
				continue;
			}

			$value = $this->normalize_value( $context[ $key ] );

			if ( $value === '' || in_array( $value, $own, true ) ) {
				continue;
			}

			$context[ $key ] = '[redacted]';
		}

		$redacted_row          = clone $row;
		$redacted_row->context = $context;

		return $redacted_row;
	}

	/**
	 * Context keys whose values name a person (login, email, or display name).
	 * Used to redact third parties from exported messages.
	 *
	 * @return string[]
	 */
	private function get_identity_context_keys() {
		$subject = $this->get_subject_context_keys();

		$keys = array_merge(
			array( '_user_login', '_user_email' ),
			$subject['login'],
			$subject['email'],
			$this->get_email_match_keys(),
			array( 'user_display_name', 'display_name', 'first_name', 'last_name', 'created_user_first_name', 'created_user_last_name', 'user_names', 'nickname', 'comment_author', 'comment_author_email', 'comment_author_url' )
		);

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Replace any third-party email present in the context (and thus possibly
	 * baked literally into the message) with "[redacted]". The requester's own
	 * email is preserved.
	 *
	 * @param string   $message Rendered message.
	 * @param array    $context Event context (original, un-redacted).
	 * @param string[] $own     The requester's own identifiers, lowercased.
	 * @return string
	 */
	private function redact_literal_emails( $message, $context, $own ) {
		$context = is_array( $context ) ? $context : array();

		foreach ( $context as $value ) {
			$value = (string) $value;

			if ( strpos( $value, '@' ) === false || ! is_email( $value ) ) {
				continue;
			}

			if ( in_array( $this->normalize_value( $value ), $own, true ) ) {
				continue;
			}

			$message = str_ireplace( $value, '[redacted]', $message );
		}

		return $message;
	}

	/**
	 * Build the name/value field list for a single exported event.
	 *
	 * @param object   $row Log_Query row object.
	 * @param string[] $own The requester's own identifiers, lowercased.
	 * @return array<int,array{name:string,value:string}>
	 */
	private function build_export_item_data( $row, $own ) {
		$context = is_array( $row->context ) ? $row->context : array();

		$data   = $this->build_common_fields( $row );
		$data[] = array(
			'name'  => __( 'Message', 'simple-history' ),
			'value' => $this->render_redacted_message( $row, $own ),
		);
		$data[] = array(
			'name'  => __( 'IP address', 'simple-history' ),
			'value' => $context['_server_remote_addr'] ?? '',
		);
		$data[] = array(
			'name'  => __( 'User agent', 'simple-history' ),
			'value' => $context['server_http_user_agent'] ?? '',
		);

		return $data;
	}

	/**
	 * Register Simple History as a personal-data eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers[ self::GROUP_ID ] = array(
			'eraser_friendly_name' => __( 'Simple History activity log', 'simple-history' ),
			'callback'             => array( $this, 'erase_user_data' ),
		);

		return $erasers;
	}

	/**
	 * Remove the requester's details from one batch of log entries, keeping
	 * the entries as audit records.
	 *
	 * Works in two steps, each always fetching the FIRST page and ignoring the
	 * incoming `$page`: scrubbed events drop out of the query that found them,
	 * so re-querying page 1 each call walks through the rest. (Incrementing
	 * `$page` would skip events, because the result set shrinks under us
	 * between calls.)
	 *
	 * 1. Events the requester performed, matched on `_user_id` (accounts only).
	 *    See scrub_initiator_event(). Their `_user_id` is set to 0.
	 * 2. Other events that hold the requester's email in an email key. See
	 *    scrub_email_events(). The matching email keys are deleted.
	 *
	 * @param string $email_address Email from the privacy request.
	 * @param int    $page          1-based page number (unused; see above).
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public function erase_user_data( $email_address, $page = 1 ) {
		$user = $this->get_requester_user( $email_address );

		/**
		 * Filters whether Simple History removes anything from the log for a
		 * personal data erasure request. Return false to keep the log as it
		 * is, for example when it must be kept as evidence.
		 *
		 * @since 5.38.0
		 *
		 * @param bool          $enabled       Whether to erase. Default true.
		 * @param string        $email_address Email from the privacy request.
		 * @param \WP_User|null $user          The person's account, or null if they have none.
		 */
		if ( ! apply_filters( 'simple_history/privacy/erase_enabled', true, $email_address, $user ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( __( 'Simple History is set to keep its log unchanged for erasure requests, so no log entries were changed.', 'simple-history' ) ),
				'done'           => true,
			);
		}

		$own_count   = 0;
		$other_count = 0;
		$done        = true;

		if ( $user !== null ) {
			$rows = $this->get_user_event_rows( $email_address, 1 );

			foreach ( $rows as $row ) {
				$this->scrub_initiator_event( (int) $row->id, $user );
			}

			$own_count = count( $rows );
			$done      = $own_count < self::PAGE_SIZE;
		}

		// Step 2 only once step 1 is finished, so an own event is never
		// handled as someone else's.
		if ( $done && ( $user !== null || is_email( $email_address ) ) ) {
			$remove_login_and_id = $user !== null && $this->erase_login_and_id_in_others_events( $user );
			$event_ids           = $this->get_email_event_ids( $email_address, $user, $remove_login_and_id );

			$this->scrub_email_events( $event_ids, $email_address, $user, $remove_login_and_id );

			$other_count = count( $event_ids );
			$done        = $other_count < self::PAGE_SIZE;
		}

		$count = $own_count + $other_count;

		// Log_Query caches its results, so the next call's page-1 query would
		// get this batch again and the erasure would never be done. Logging the
		// summary event below also clears the cache, but a filter can stop that
		// event from being logged.
		if ( $count > 0 ) {
			Helpers::clear_cache();
		}

		// Without an account, every matched event is the person's own comment,
		// login attempt or similar, so it gets the full message.
		$details_count    = $user !== null ? $own_count : $other_count;
		$email_only_count = $user !== null ? $other_count : 0;

		$messages = array();

		if ( $details_count > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of log entries. */
				_n(
					'Simple History removed the name, email address, IP address and browser details from %d log entry. The entry is kept as an audit record.',
					'Simple History removed the name, email address, IP address and browser details from %d log entries. The entries are kept as audit records.',
					$details_count,
					'simple-history'
				),
				$details_count
			);
		}

		if ( $email_only_count > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of log entries. */
				_n(
					'Simple History removed the email address from %d log entry about something others did. The entry is kept as an audit record.',
					'Simple History removed the email address from %d log entries about something others did. The entries are kept as audit records.',
					$email_only_count,
					'simple-history'
				),
				$email_only_count
			);
		}

		// Log a summary event for any batch that actually scrubbed events. For
		// most users (fewer than PAGE_SIZE events) this fires exactly once;
		// guarding on `$done` would skip it entirely for users whose event count
		// is an exact multiple of PAGE_SIZE.
		if ( $count > 0 ) {
			$this->log_erasure_summary();
		}

		return array(
			'items_removed'  => $count > 0,
			'items_retained' => $count > 0,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * Whether the eraser also removes the requester's login and user id from
	 * events others performed on them. Off by default: a failed login against
	 * an account, or an admin changing it, is kept as security evidence until
	 * the normal retention purge.
	 *
	 * @param \WP_User $user The requester.
	 * @return bool
	 */
	private function erase_login_and_id_in_others_events( $user ) {
		/**
		 * Filters whether a personal data erasure also removes the person's
		 * username and user id from log entries about things others did to
		 * their account, such as failed logins or profile edits by an admin.
		 * Their email address is removed from those entries either way.
		 *
		 * @since 5.38.0
		 *
		 * @param bool     $remove Whether to remove them. Default false.
		 * @param \WP_User $user   The person the erasure is for.
		 */
		return (bool) apply_filters( 'simple_history/privacy/erase_login_and_id_in_others_events', false, $user );
	}

	/**
	 * Get the first page of events, other than the requester's own, that hold
	 * the requester's email in an email key (and their login or id, when
	 * those are removed too). Events from the Privacy logger are left out:
	 * they are the record of the privacy request itself.
	 *
	 * Uses the same clauses as the delete in scrub_email_events(), so every
	 * event returned stops matching once handled.
	 *
	 * @param string        $email_address       Email from the privacy request.
	 * @param \WP_User|null $user                The requester's account, if any.
	 * @param bool          $remove_login_and_id Whether login and id keys match too.
	 * @return int[] Event ids, newest first.
	 */
	private function get_email_event_ids( $email_address, $user, $remove_login_and_id ) {
		global $wpdb;

		list( $clauses, $params ) = $this->build_subject_match( $email_address, $user, $remove_login_and_id, 'c.' );

		if ( empty( $clauses ) ) {
			return array();
		}

		$simple_history = \Simple_History\Simple_History::get_instance();
		$contexts_table = $simple_history->get_contexts_table_name();
		$events_table   = $simple_history->get_events_table_name();

		$sql = "SELECT DISTINCT c.history_id FROM {$contexts_table} AS c INNER JOIN {$events_table} AS h ON h.id = c.history_id WHERE h.logger <> %s AND ( " . implode( ' OR ', $clauses ) . ' ) ORDER BY c.history_id DESC LIMIT %d';

		$params = array_merge( array( self::PRIVACY_LOGGER_SLUG ), $params, array( self::PAGE_SIZE ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );

		return array_map( 'intval', $ids );
	}

	/**
	 * Remove the requester's email address from events found by
	 * get_email_event_ids(), and the details stored with it.
	 *
	 * In each event:
	 *
	 * - Every email key holding the requester's email is deleted, plus their
	 *   login and id keys when $remove_login_and_id is set.
	 * - Next to a matching commenter email, the commenter's name and website
	 *   are deleted and the commenter IP is set to `0.0.0.x`. Next to a
	 *   matching `_user_email`, the initiator's login and role keys go.
	 * - When the requester made the request themselves, the request IP
	 *   addresses are set to `0.0.0.x` and the user agent and referer are
	 *   deleted. That is when the match is on `_user_email`, or when no user
	 *   was logged in and the requester has no account or is the commenter.
	 *   The IP address of a logged-in user, such as an admin moderating a
	 *   comment, belongs to that user and stays. So does the IP address of a
	 *   failed login against an account, which is security evidence.
	 *
	 * @param int[]         $event_ids           Event ids.
	 * @param string        $email_address       Email from the privacy request.
	 * @param \WP_User|null $user                The requester's account, if any.
	 * @param bool          $remove_login_and_id Whether login and id keys go too.
	 * @return void
	 */
	private function scrub_email_events( $event_ids, $email_address, $user, $remove_login_and_id ) {
		global $wpdb;

		if ( empty( $event_ids ) ) {
			return;
		}

		$contexts_table  = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();
		$id_placeholders = implode( ', ', array_fill( 0, count( $event_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$context_rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per id in $id_placeholders, matched by the spread.
			$wpdb->prepare(
				"SELECT history_id, `key`, value FROM {$contexts_table} WHERE history_id IN ( {$id_placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				...$event_ids
			)
		);

		$contexts = array();

		foreach ( $context_rows as $context_row ) {
			$contexts[ (int) $context_row->history_id ][ (string) $context_row->key ] = (string) $context_row->value;
		}

		$email        = $this->normalize_value( $user !== null ? $user->user_email : $email_address );
		$email_keys   = $this->get_email_match_keys();
		$subject_keys = $this->get_subject_context_keys();

		foreach ( $event_ids as $event_id ) {
			$context = $contexts[ $event_id ] ?? array();
			$delete  = array();
			$mask    = array();
			$matched = array();

			foreach ( $context as $key => $value ) {
				$value = $this->normalize_value( $value );

				if ( in_array( $key, $email_keys, true ) && $value === $email ) {
					$delete[]  = $key;
					$matched[] = $key;
				} elseif ( $remove_login_and_id && in_array( $key, $subject_keys['id'], true ) && $value === (string) $user->ID ) {
					$delete[] = $key;
				} elseif ( $remove_login_and_id && in_array( $key, $subject_keys['login'], true ) && $value === $this->normalize_value( $user->user_login ) ) {
					$delete[] = $key;
				}
			}

			foreach ( self::PAIRED_CONTEXT_KEYS as $email_key => $paired_keys ) {
				if ( ! in_array( $email_key, $matched, true ) ) {
					continue;
				}

				$delete = array_merge( $delete, $paired_keys );
			}

			$is_commenter = in_array( 'comment_author_email', $matched, true );

			if ( in_array( '_user_email', $matched, true ) ) {
				$delete = array_merge( $delete, Helpers::get_user_role_context_keys() );
			}

			if ( $is_commenter && ! empty( $context['comment_author_IP'] ) ) {
				$mask[] = 'comment_author_IP';
			}

			$no_logged_in_user = empty( $context['_user_id'] );
			$is_own_request    = in_array( '_user_email', $matched, true ) || ( $no_logged_in_user && ( $user === null || $is_commenter ) );

			if ( $is_own_request ) {
				$delete[] = 'server_http_user_agent';
				$delete[] = '_server_http_referer';

				foreach ( array_keys( $context ) as $key ) {
					if ( ! $this->is_ip_context_key( $key ) ) {
						continue;
					}

					$mask[] = $key;
				}
			}

			$this->delete_context_keys( $event_id, $delete );
			$this->mask_ip_keys( $event_id, $mask );
		}

		// The database may compare text differently than PHP does above (for
		// example ignoring accents). Delete with the same clauses that found
		// the events, so each of them stops matching and the eraser finishes.
		list( $clauses, $params ) = $this->build_subject_match( $email_address, $user, $remove_login_and_id );

		if ( empty( $clauses ) ) {
			return;
		}

		$sql = "DELETE FROM {$contexts_table} WHERE history_id IN ( {$id_placeholders} ) AND ( " . implode( ' OR ', $clauses ) . ' )';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( $sql, array_merge( $event_ids, $params ) ) );
	}

	/**
	 * Log a single summary event for an erasure request. Count-free, no subject PII.
	 *
	 * @return void
	 */
	private function log_erasure_summary() {
		$current_user_id = get_current_user_id();

		// Attribute to the admin who ran the erasure when there is one; otherwise
		// (wp-cron / async processing with no current user) attribute to
		// WordPress, rather than a phantom "wp_user" with no id.
		if ( $current_user_id > 0 ) {
			$context = array(
				'_initiator' => Log_Initiators::WP_USER,
				'_user_id'   => $current_user_id,
			);
		} else {
			$context = array(
				'_initiator' => Log_Initiators::WORDPRESS,
			);
		}

		SimpleLogger()->info(
			'Removed personal details from the log for a personal data erasure request',
			$context
		);
	}

	/**
	 * Remove the requester's details from one event they performed, in place.
	 *
	 * What is removed:
	 *
	 * - The initiator's login, email, role keys, user agent and referer.
	 * - Every identity key (login, email and name keys) and subject id key whose
	 *   value is the requester's: the id, or the login or email compared
	 *   without case. Loggers store these next to the underscore keys, for
	 *   example `user_login` and `user_email` on a login event.
	 * - Any other value that is exactly the requester's email, login, display
	 *   name, first name or last name (whole value, case ignored, 3 characters
	 *   or longer, so short common words are left alone).
	 * - Next to their own commenter email: the commenter name and website, and
	 *   the commenter IP is set to `0.0.0.x`.
	 *
	 * The initiator user id is set to 0 and every stored IP address to
	 * `0.0.0.x`. Values that belong to someone else stay, so an admin's own
	 * event about another user keeps that user's details. The event row is
	 * kept. Running it twice changes nothing more.
	 *
	 * IP keys covered: `_server_remote_addr` (exact) and proxy-header variants
	 * stored as `_server_http_*_N` (REGEXP `^_server_http_.+_[0-9]+$`).
	 *
	 * @param int      $history_id Event id.
	 * @param \WP_User $user       The requester.
	 * @return void
	 */
	private function scrub_initiator_event( $history_id, $user ) {
		global $wpdb;

		$contexts_table = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();

		// Read the whole context once and decide in PHP, so this works the same
		// on MySQL/MariaDB and SQLite (no REGEXP dependency).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$context_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `key`, value FROM {$contexts_table} WHERE history_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$history_id
			)
		);

		// Initiator identity + device/network keys removed entirely. The role
		// keys (`_user_role`, `_user_role_2` and up) are included because on
		// small sites a role like "administrator" is linkable to a specific person.
		$keys_to_remove = array_merge(
			array( '_user_login', '_user_email', 'server_http_user_agent', '_server_http_referer' ),
			Helpers::get_user_role_context_keys()
		);

		$identity_keys = $this->get_identity_context_keys();
		$subject_keys  = $this->get_subject_context_keys();
		$own_ids       = array( $this->normalize_value( $user->user_login ), $this->normalize_value( $user->user_email ) );
		$own_values    = $this->get_sweep_values( $user );
		$ip_keys       = array();

		foreach ( $context_rows as $context_row ) {
			$key   = (string) $context_row->key;
			$value = $this->normalize_value( $context_row->value );

			if ( $this->is_ip_context_key( $key ) ) {
				$ip_keys[] = $key;
				continue;
			}

			if ( in_array( $key, self::SWEEP_PROTECTED_KEYS, true ) || $value === '' ) {
				continue;
			}

			$is_own_id       = in_array( $key, $subject_keys['id'], true ) && $value === (string) $user->ID;
			$is_own_identity = in_array( $key, $identity_keys, true ) && in_array( $value, $own_ids, true );
			$is_own_value    = in_array( $value, $own_values, true );

			if ( ! $is_own_id && ! $is_own_identity && ! $is_own_value ) {
				continue;
			}

			$keys_to_remove[] = $key;

			if ( $key !== 'comment_author_email' ) {
				continue;
			}

			// The requester's own comment: their name and website go too, and
			// the commenter IP is masked like the request IP.
			$keys_to_remove = array_merge( $keys_to_remove, self::PAIRED_CONTEXT_KEYS['comment_author_email'] );
			$ip_keys[]      = 'comment_author_IP';
		}

		$this->delete_context_keys( $history_id, $keys_to_remove );

		// Initiator user id zeroed (kept as a key so the row stays well-formed).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$contexts_table,
			array( 'value' => '0' ),
			array(
				'history_id' => $history_id,
				'key'        => '_user_id',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);

		$this->mask_ip_keys( $history_id, $ip_keys );
	}

	/**
	 * The requester's values that the sweep removes wherever they appear as a
	 * whole context value: email, login, display name, first and last name.
	 * Lowercased, and values under 3 characters left out.
	 *
	 * @param \WP_User $user The requester.
	 * @return string[]
	 */
	private function get_sweep_values( $user ) {
		$values = array(
			$user->user_email,
			$user->user_login,
			$user->display_name,
			$user->first_name,
			$user->last_name,
		);

		$values = array_map( array( $this, 'normalize_value' ), $values );

		$values = array_filter(
			$values,
			static function ( $value ) {
				return self::string_length( $value ) >= self::SWEEP_MIN_LENGTH;
			}
		);

		return array_values( array_unique( $values ) );
	}

	/**
	 * Trim and lowercase a context value for comparison.
	 *
	 * Only ASCII letters are lowercased, since mbstring may be missing.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function normalize_value( $value ) {
		return strtolower( trim( (string) $value ) );
	}

	/**
	 * String length in characters, without needing mbstring.
	 *
	 * @param string $value Value.
	 * @return int
	 */
	private static function string_length( $value ) {
		$count = preg_match_all( '/./us', $value );

		return $count === false ? strlen( $value ) : $count;
	}

	/**
	 * Whether a context key holds a request IP address: `_server_remote_addr`,
	 * a proxy-header variant stored as `_server_http_*_N`, or the attacker IP
	 * on the failed login summary.
	 *
	 * @param string $key Context key.
	 * @return bool
	 */
	private function is_ip_context_key( $key ) {
		if ( in_array( $key, array( 'failed_login_ip', 'failed_login_forwarded_ip' ), true ) ) {
			return true;
		}

		return $key === '_server_remote_addr' || preg_match( '/^_server_http_.+_[0-9]+$/', $key ) === 1;
	}

	/**
	 * Get the logger's current untranslated template for an event.
	 *
	 * @param string $logger_slug Logger slug from the events table.
	 * @param int    $history_id  Event id.
	 * @return string The template, or an empty string when unknown.
	 */
	private function get_current_message_template( $logger_slug, $history_id ) {
		global $wpdb;

		$logger = \Simple_History\Simple_History::get_instance()->get_instantiated_logger_by_slug( $logger_slug );

		if ( ! $logger instanceof \Simple_History\Loggers\Logger ) {
			return '';
		}

		$contexts_table = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$message_key = (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT value FROM {$contexts_table} WHERE history_id = %d AND `key` = '_message_key'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$history_id
			)
		);

		if ( $message_key === '' ) {
			return '';
		}

		return (string) $logger->get_untranslated_message( $message_key );
	}

	/**
	 * Remove the given context keys from one event.
	 *
	 * A key used as a `{placeholder}` in the event's stored message gets the
	 * value `[removed]` instead of being deleted, so the message doesn't show
	 * a raw `{edited_user_login}`. The marker is not translated: stored data
	 * must not depend on the locale at erase time. Other keys are deleted in
	 * one query.
	 *
	 * @param int      $history_id Event id.
	 * @param string[] $keys       Context keys.
	 * @return void
	 */
	private function delete_context_keys( $history_id, $keys ) {
		global $wpdb;

		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );

		if ( empty( $keys ) ) {
			return;
		}

		$simple_history = \Simple_History\Simple_History::get_instance();
		$contexts_table = $simple_history->get_contexts_table_name();
		$events_table   = $simple_history->get_events_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$event = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT logger, message FROM {$events_table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$history_id
			)
		);

		$message = $event ? (string) $event->message : '';

		// Loggers render from their current template, which can have
		// placeholders an older stored message lacks. Check both, so a key
		// the log still shows gets the marker instead of a raw {key}.
		if ( $event ) {
			$message .= $this->get_current_message_template( (string) $event->logger, $history_id );
		}

		$delete = array();

		foreach ( $keys as $key ) {
			if ( strpos( $message, '{' . $key . '}' ) === false ) {
				$delete[] = $key;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$contexts_table,
				array( 'value' => self::REMOVED_MARKER ),
				array(
					'history_id' => $history_id,
					'key'        => $key,
				),
				array( '%s' ),
				array( '%d', '%s' )
			);
		}

		if ( empty( $delete ) ) {
			return;
		}

		$key_placeholders = implode( ', ', array_fill( 0, count( $delete ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per key in $key_placeholders, matched by the spread.
			$wpdb->prepare(
				"DELETE FROM {$contexts_table} WHERE history_id = %d AND `key` IN ( {$key_placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$history_id,
				...$delete
			)
		);
	}

	/**
	 * Set the given IP context keys of one event to `0.0.0.x`.
	 *
	 * @param int      $history_id Event id.
	 * @param string[] $keys       Context keys holding IP addresses.
	 * @return void
	 */
	private function mask_ip_keys( $history_id, $keys ) {
		global $wpdb;

		$contexts_table = \Simple_History\Simple_History::get_instance()->get_contexts_table_name();

		foreach ( array_unique( $keys ) as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$contexts_table,
				array( 'value' => '0.0.0.x' ),
				array(
					'history_id' => $history_id,
					'key'        => $key,
				),
				array( '%s' ),
				array( '%d', '%s' )
			);
		}
	}

	/**
	 * Resolve an email to a user and fetch one page of their initiated events.
	 *
	 * Events are matched by the `_user_id` context key (initiator-only scope).
	 * Uses `ungrouped` so every individual event is returned — without it,
	 * Log_Query collapses repeated events by occasion, which would exclude
	 * duplicates from export and leave their personal data un-scrubbed on
	 * erasure. Rows come back newest-first (Log_Query's default ordering).
	 *
	 * @param string $email_address Email address from the privacy request.
	 * @param int    $page          1-based page number.
	 * @return array<int,object> Array of Log_Query row objects (may be empty).
	 */
	private function get_user_event_rows( $email_address, $page ) {
		$user = get_user_by( 'email', $email_address );

		if ( ! $user instanceof \WP_User ) {
			return array();
		}

		$query_result = ( new Log_Query() )->query(
			array(
				'user'                       => $user->ID,
				'posts_per_page'             => self::PAGE_SIZE,
				'paged'                      => max( 1, (int) $page ),
				'ungrouped'                  => true,
				'ignore_logger_capabilities' => true,
			)
		);

		if ( empty( $query_result['log_rows'] ) || ! is_array( $query_result['log_rows'] ) ) {
			return array();
		}

		return $query_result['log_rows'];
	}
}
