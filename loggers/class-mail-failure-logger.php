<?php

namespace Simple_History\Loggers;

use Simple_History\Event_Details\Event_Details_Group;
use Simple_History\Event_Details\Event_Details_Item;
use Simple_History\Helpers;
use Simple_History\Services\Mail_Failure_Tracker;

/**
 * Logs emails that WordPress failed to send, and unusually many emails sent in an hour.
 *
 * A failed email is logged with what is needed to debug it, without personal
 * data: the error with email addresses masked, which code sent the email (the
 * function that called wp_mail() and its plugin), how it was sent (mail,
 * sendmail or SMTP, with server and port), the sender's domain, and the number
 * of recipients with their domains. Addresses, subjects, message bodies and
 * SMTP credentials are not stored. Logging every email, including the content,
 * is what the Debug and Monitor add-on does, and when that add-on is active
 * this logger logs no failures, so they are not logged twice.
 *
 * A broken mail setup can fail hundreds of times an hour, so at most
 * MAX_LOGGED_PER_WINDOW failures are logged per WINDOW_SECONDS. The rest are
 * counted, per sender, and written as one summary event when the window ends.
 * The window is kept in memory and written once per request, on shutdown.
 *
 * Every wp_mail() call is also counted per hour. When the count reaches the
 * threshold (simple_history/mail_volume/threshold, default 1000) one warning
 * is logged for that hour, with the code that sent the most. Nothing is
 * blocked: deciding which emails to drop is the mail plugin's or provider's
 * job, and a wrong guess here would lose order emails or password resets.
 *
 * Counting failures for the notice is Mail_Failure_Tracker's job, not this
 * logger's, so the notice works even when the
 * simple_history/mail_failures/log_events filter turns logging off.
 *
 * Requires experimental features to be enabled.
 */
class Mail_Failure_Logger extends Logger {
	/** @var string Logger slug */
	public $slug = 'MailFailureLogger';

	/** @var int Failures logged individually per window. */
	public const MAX_LOGGED_PER_WINDOW = 5;

	/** @var int Length of the throttling window, in seconds. */
	public const WINDOW_SECONDS = HOUR_IN_SECONDS;

	/** @var string Option holding the current throttling window. */
	public const OPTION_WINDOW = 'simple_history_mail_failure_window';

	/** @var string Cron hook that writes the summary when a window ends. */
	public const CRON_HOOK = 'simple_history/mail_failure_logger/write_summary';

	/** @var string Slug of the Debug and Monitor add-on's mail logger. */
	public const DEBUG_AND_MONITOR_MAIL_LOGGER_SLUG = 'WPMailLogger';

	/** @var string Option holding the count of emails sent in the current hour. */
	public const OPTION_VOLUME = 'simple_history_mail_volume';

	/** @var int Emails per hour that trigger the volume warning. */
	public const DEFAULT_VOLUME_THRESHOLD = 1000;

	/** @var int Senders counted separately per window; the rest are counted as other. */
	public const MAX_SOURCES = 5;

	/** @var int Recipient domains stored per failed email. */
	public const MAX_RECIPIENT_DOMAINS = 3;

	/** @var string Source key for senders past MAX_SOURCES. */
	private const SOURCE_OTHER = 'other';

	/**
	 * The current throttling window, null until read in this request.
	 *
	 * @var array{start: string, logged: int, skipped: int, sources: array<string, int>}|null
	 */
	private $window = null;

	/**
	 * Whether the window changed in this request and needs to be written.
	 *
	 * @var bool
	 */
	private $window_changed = false;

	/**
	 * The current volume hour, null until read in this request.
	 *
	 * @var array{start: string, count: int, warned: bool, sources: array<string, int>}|null
	 */
	private $volume = null;

	/**
	 * Whether the volume hour changed in this request and needs to be written.
	 *
	 * @var bool
	 */
	private $volume_changed = false;

	/**
	 * Get array with information about this logger.
	 *
	 * @return array
	 */
	public function get_info() {
		return array(
			'name'        => __( 'Failed Email Logger', 'simple-history' ),
			'description' => __( 'Logs emails that WordPress failed to send, and unusually many emails sent in an hour', 'simple-history' ),
			'capability'  => 'manage_options',
			'messages'    => array(
				'mail_send_failed'           => _x(
					'Failed to send an email',
					'Failed email logger: email failed',
					'simple-history'
				),
				/* translators: Keep the placeholder: {mail_skipped_count} is the number of failed emails. */
				'mail_send_failures_skipped' => _x(
					'Failed to send {mail_skipped_count} more emails that were not logged one by one',
					'Failed email logger: summary of failures not logged individually',
					'simple-history'
				),
				/* translators: Keep the placeholder: {mail_sent_count} is the number of emails. */
				'mail_volume_high'           => _x(
					'Sent {mail_sent_count} emails within an hour, more than usual',
					'Failed email logger: many emails sent',
					'simple-history'
				),
			),
			'labels'      => array(
				'search' => array(
					'label'   => _x( 'Failed emails', 'Failed email logger: search', 'simple-history' ),
					'options' => array(
						_x( 'Failed emails', 'Failed email logger: search', 'simple-history' ) => array(
							'mail_send_failed',
							'mail_send_failures_skipped',
						),
						_x( 'Many emails sent', 'Failed email logger: search', 'simple-history' ) => array(
							'mail_volume_high',
						),
					),
				),
			),
		);
	}

	/**
	 * Output the event message, with singular or plural email count.
	 *
	 * The registered summary message is the plural form. Here the count picks
	 * the right form, so one skipped failure reads "1 more email", and
	 * languages with more than two plural forms get theirs.
	 *
	 * @param object $row Log row.
	 * @return string
	 */
	public function get_log_row_plain_text_output( $row ) {
		$message_key = $row->context['_message_key'] ?? null;

		if ( $message_key !== 'mail_send_failures_skipped' || ! isset( $row->context['mail_skipped_count'] ) ) {
			return parent::get_log_row_plain_text_output( $row );
		}

		/* translators: Keep the placeholder: {mail_skipped_count} is the number of failed emails. */
		$message = _nx(
			'Failed to send {mail_skipped_count} more email that was not logged individually',
			'Failed to send {mail_skipped_count} more emails that were not logged one by one',
			(int) $row->context['mail_skipped_count'],
			'Failed email logger: summary of failures not logged individually',
			'simple-history'
		);

		$html = esc_html( Helpers::interpolate( $message, $row->context, $row ) );

		/** This filter is documented in loggers/class-logger.php */
		return apply_filters( 'simple_history/row_plain_text_output', $html, $row );
	}

	/**
	 * Called when logger is loaded.
	 */
	public function loaded() {
		add_action( 'wp_mail_failed', array( $this, 'on_wp_mail_failed' ) );
		add_action( self::CRON_HOOK, array( $this, 'write_summary' ) );
		add_filter( 'wp_mail', array( $this, 'on_wp_mail' ) );
	}

	/**
	 * Whether failed emails are logged as events.
	 *
	 * @return bool
	 */
	public static function is_logging_events() {
		/**
		 * Filters whether failed emails are logged as events.
		 *
		 * When false, failures are still counted for the notice in the
		 * sidebar and the email settings, but nothing is added to the log.
		 *
		 * @since 5.35.0
		 *
		 * @param bool $log_events Whether to log failed emails. Default true.
		 */
		return (bool) apply_filters( 'simple_history/mail_failures/log_events', true );
	}

	/**
	 * Get the number of emails per hour that triggers the volume warning.
	 *
	 * @return int 0 when the warning is off.
	 */
	public static function get_volume_threshold() {
		/**
		 * Filters how many emails sent within an hour trigger the
		 * "more than usual" warning. Return 0 to turn the warning off.
		 *
		 * Emails are counted when wp_mail() is called, whether or not they
		 * are delivered. Nothing is blocked.
		 *
		 * @since 5.38.1
		 *
		 * @param int $threshold Emails per hour. Default 1000.
		 */
		return max( 0, (int) apply_filters( 'simple_history/mail_volume/threshold', self::DEFAULT_VOLUME_THRESHOLD ) );
	}

	/**
	 * Count an email that is about to be sent, and warn once per hour when there are many.
	 *
	 * Runs on the wp_mail filter, for every email. It only counts in memory;
	 * the count is written once per request, on shutdown.
	 *
	 * @param array $atts wp_mail() arguments, returned unchanged.
	 * @return array
	 */
	public function on_wp_mail( $atts ) {
		$threshold = self::get_volume_threshold();

		if ( $threshold === 0 ) {
			return $atts;
		}

		$volume = $this->get_current_volume();

		++$volume['count'];
		$volume['sources'] = self::add_source( $volume['sources'], self::get_mail_source()['key'] );

		$should_warn = ! $volume['warned'] && $volume['count'] >= $threshold;

		if ( $should_warn ) {
			$volume['warned'] = true;
		}

		// Set before logging, so an email sent while logging (an alert) counts against the new state.
		$this->set_volume( $volume );

		if ( $should_warn ) {
			$this->warning_message(
				'mail_volume_high',
				array(
					'mail_sent_count'       => $volume['count'],
					'mail_volume_threshold' => $threshold,
					'mail_volume_start'     => wp_date( 'Y-m-d H:i:s', strtotime( $volume['start'] ) ),
					'mail_sources'          => self::format_sources( $volume['sources'] ),
				)
			);
		}

		return $atts;
	}

	/**
	 * Log a failed email, unless the throttle or the Debug and Monitor add-on says not to.
	 *
	 * @param \WP_Error $error Error from wp_mail(). Its data has the recipients,
	 *                         subject, message, headers and attachments.
	 */
	public function on_wp_mail_failed( $error ) {
		if ( ! $error instanceof \WP_Error ) {
			return;
		}

		if ( ! self::is_logging_events() ) {
			return;
		}

		if ( $this->is_debug_and_monitor_mail_logger_active() ) {
			return;
		}

		$window = $this->get_current_window();
		$source = self::get_mail_source();

		if ( $window['logged'] >= self::MAX_LOGGED_PER_WINDOW ) {
			++$window['skipped'];
			$window['sources'] = self::add_source( $window['sources'], $source['key'] );
			$this->set_window( $window );

			// Write the summary when the window ends, even if no more emails fail.
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_single_event( strtotime( $window['start'] ) + self::WINDOW_SECONDS, self::CRON_HOOK );
			}

			return;
		}

		++$window['logged'];
		$this->set_window( $window );

		$error_data = $error->get_error_data();
		$error_data = is_array( $error_data ) ? $error_data : array();
		$recipients = self::normalize_recipients( $error_data['to'] ?? array() );

		$context = array(
			'mail_error'           => Mail_Failure_Tracker::mask_error_message( $error->get_error_message() ),
			'mail_recipient_count' => count( $recipients ),
		);

		$recipient_domains = self::get_recipient_domains( $recipients );

		if ( $recipient_domains !== '' ) {
			$context['mail_recipient_domains'] = $recipient_domains;
		}

		// PHPMailer uses 0 when there is no real code, so only a non-zero code tells anything.
		if ( ! empty( $error_data['phpmailer_exception_code'] ) && is_scalar( $error_data['phpmailer_exception_code'] ) ) {
			$context['mail_error_code'] = (string) $error_data['phpmailer_exception_code'];
		}

		if ( $source['function'] !== '' ) {
			$context['mail_caller'] = $source['function'];
		}

		if ( $source['plugin'] !== null ) {
			$context['mail_caller_plugin'] = Helpers::get_calling_plugin_name( $source['plugin'] );
		}

		$context = array_merge( $context, self::get_mailer_context() );

		$this->error_message( 'mail_send_failed', $context );
	}

	/**
	 * Write the summary event for the window that ended, if any failures were skipped.
	 *
	 * Runs from cron when a window ends, and from get_current_window() when a new
	 * failure arrives after the window ended but before cron ran.
	 */
	public function write_summary() {
		$window = $this->window ?? self::read_window();

		delete_option( self::OPTION_WINDOW );
		wp_clear_scheduled_hook( self::CRON_HOOK );

		$this->window         = null;
		$this->window_changed = false;

		if ( $window === null || $window['skipped'] === 0 ) {
			return;
		}

		$start = strtotime( $window['start'] );

		$context = array(
			'mail_skipped_count' => $window['skipped'],
			'mail_window_start'  => wp_date( 'Y-m-d H:i:s', $start ),
			'mail_window_end'    => wp_date( 'Y-m-d H:i:s', $start + self::WINDOW_SECONDS ),
		);

		$sources = self::format_sources( $window['sources'] );

		if ( $sources !== '' ) {
			$context['mail_sources'] = $sources;
		}

		$this->error_message( 'mail_send_failures_skipped', $context );
	}

	/**
	 * Write the window to its option, if it changed in this request.
	 */
	public function save_window() {
		if ( ! $this->window_changed || $this->window === null ) {
			return;
		}

		update_option( self::OPTION_WINDOW, $this->window, false );

		$this->window_changed = false;
	}

	/**
	 * Write the volume count to its option, if it changed in this request.
	 */
	public function save_volume() {
		if ( ! $this->volume_changed || $this->volume === null ) {
			return;
		}

		update_option( self::OPTION_VOLUME, $this->volume, false );

		$this->volume_changed = false;
	}

	/**
	 * Find the code that called wp_mail(), from the call stack.
	 *
	 * Called from a hook that runs inside wp_mail(). The frame for the wp_mail()
	 * call holds the caller's file; the frame after it names the caller's
	 * function. The plugin is looked for from the caller outwards, so an SMTP
	 * plugin that replaces wp_mail() is not taken for the sender.
	 *
	 * @param array|null $backtrace Backtrace, innermost frame first. Defaults to the current one.
	 * @return array{key: string, function: string, plugin: array{slug: string, type: string, file: string}|null}
	 *     key groups emails from the same sender: the plugin when there is one, else the function.
	 */
	public static function get_mail_source( $backtrace = null ) {
		if ( $backtrace === null ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Finds which code sent a failed email, not debug output.
			$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
		}

		$unknown = array(
			'key'      => 'f:',
			'function' => '',
			'plugin'   => null,
		);

		$wp_mail_index = null;

		foreach ( $backtrace as $index => $frame ) {
			if ( ( $frame['function'] ?? '' ) === 'wp_mail' && empty( $frame['class'] ) ) {
				$wp_mail_index = $index;
				break;
			}
		}

		if ( $wp_mail_index === null ) {
			return $unknown;
		}

		$caller_frames = array_slice( $backtrace, $wp_mail_index );
		$plugin        = Helpers::get_calling_plugin( $caller_frames );
		$function      = self::get_caller_label( $backtrace[ $wp_mail_index ], $backtrace[ $wp_mail_index + 1 ] ?? null );

		if ( $plugin !== null ) {
			// One key per plugin. The file part is only kept for single-file plugins,
			// so get_calling_plugin_name() can tell the two kinds apart later.
			$file = strpos( $plugin['file'], '/' ) === false ? $plugin['file'] : $plugin['slug'] . '/';

			return array(
				'key'      => 'p:' . $plugin['type'] . ':' . $file,
				'function' => $function,
				'plugin'   => $plugin,
			);
		}

		return array(
			'key'      => 'f:' . $function,
			'function' => $function,
			'plugin'   => null,
		);
	}

	/**
	 * Name the code that called wp_mail(): its function or method, or its file
	 * when wp_mail() was called outside a function.
	 *
	 * @param array      $call_frame  The frame of the wp_mail() call.
	 * @param array|null $outer_frame The frame of the function that made the call, if any.
	 * @return string
	 */
	private static function get_caller_label( $call_frame, $outer_frame ) {
		$outer_function = $outer_frame['function'] ?? '';

		if ( $outer_function !== '' && ! in_array( $outer_function, array( 'include', 'include_once', 'require', 'require_once' ), true ) ) {
			$class = isset( $outer_frame['class'] ) && is_string( $outer_frame['class'] ) ? $outer_frame['class'] . ( $outer_frame['type'] ?? '::' ) : '';

			return $class . $outer_function . '()';
		}

		return isset( $call_frame['file'] ) && is_string( $call_frame['file'] ) ? wp_basename( $call_frame['file'] ) : '';
	}

	/**
	 * Count one email for a sender, keeping at most MAX_SOURCES senders.
	 *
	 * @param array<string, int> $sources Counts by source key.
	 * @param string             $key     Source key from get_mail_source().
	 * @return array<string, int>
	 */
	private static function add_source( $sources, $key ) {
		if ( isset( $sources[ $key ] ) ) {
			++$sources[ $key ];
		} elseif ( count( array_diff_key( $sources, array( self::SOURCE_OTHER => 0 ) ) ) < self::MAX_SOURCES ) {
			$sources[ $key ] = 1;
		} else {
			$sources[ self::SOURCE_OTHER ] = ( $sources[ self::SOURCE_OTHER ] ?? 0 ) + 1;
		}

		return $sources;
	}

	/**
	 * Format sender counts for an event, largest first: "Contact Form 7 (950), retrieve_password() (50)".
	 *
	 * Plugin names are read here, once per event, not for every email counted.
	 *
	 * @param array<string, int> $sources Counts by source key.
	 * @return string
	 */
	private static function format_sources( $sources ) {
		arsort( $sources );

		$parts = array();

		foreach ( $sources as $key => $count ) {
			$parts[] = sprintf( '%1$s (%2$s)', self::get_source_label( (string) $key ), number_format_i18n( $count ) );
		}

		return implode( ', ', $parts );
	}

	/**
	 * Get a readable name for a source key from get_mail_source().
	 *
	 * @param string $key Source key.
	 * @return string
	 */
	private static function get_source_label( $key ) {
		if ( $key === self::SOURCE_OTHER ) {
			return __( 'Other', 'simple-history' );
		}

		if ( strpos( $key, 'p:' ) === 0 ) {
			$parts = explode( ':', $key, 3 );
			$file  = $parts[2] ?? '';

			return Helpers::get_calling_plugin_name(
				array(
					'slug' => preg_replace( '/\.php$/', '', rtrim( $file, '/' ) ),
					'type' => $parts[1] ?? 'plugin',
					'file' => $file,
				)
			);
		}

		$function = substr( $key, 2 );

		return $function !== '' && $function !== false ? $function : __( 'Unknown', 'simple-history' );
	}

	/**
	 * Get recipient addresses from wp_mail()'s `to`, which is an array or a comma-separated string.
	 *
	 * @param mixed $to Recipients.
	 * @return string[]
	 */
	private static function normalize_recipients( $to ) {
		if ( is_string( $to ) ) {
			$to = explode( ',', $to );
		}

		if ( ! is_array( $to ) ) {
			return array();
		}

		$to = array_map( 'trim', array_filter( $to, 'is_string' ) );

		return array_values( array_filter( $to, 'strlen' ) );
	}

	/**
	 * Get the distinct recipient domains, at most MAX_RECIPIENT_DOMAINS, never the part before the @.
	 *
	 * "gmail.com, example.com +2" when there are more.
	 *
	 * @param string[] $recipients Recipient addresses, possibly as "Name <address>".
	 * @return string
	 */
	private static function get_recipient_domains( $recipients ) {
		$domains = array();

		foreach ( $recipients as $recipient ) {
			if ( ! preg_match( '/@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', $recipient, $matches ) ) {
				continue;
			}

			$domains[ strtolower( $matches[1] ) ] = true;
		}

		$domains = array_keys( $domains );
		$shown   = implode( ', ', array_slice( $domains, 0, self::MAX_RECIPIENT_DOMAINS ) );
		$more    = count( $domains ) - self::MAX_RECIPIENT_DOMAINS;

		return $more > 0 ? $shown . ' +' . $more : $shown;
	}

	/**
	 * Get how the email was sent from the PHPMailer instance wp_mail() used.
	 *
	 * Mailer type, SMTP server, port and encryption, and the domain of the From
	 * address. Never the SMTP username or password, and not the full From address.
	 *
	 * @return array<string, string>
	 */
	private static function get_mailer_context() {
		global $phpmailer;

		// PHPMailer's own property names are not snake_case.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		if ( ! $phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ) {
			return array();
		}

		$context = array(
			'mail_mailer' => (string) $phpmailer->Mailer,
		);

		if ( $phpmailer->Mailer === 'smtp' ) {
			$context['mail_smtp_host']   = Helpers::truncate_request_value( (string) $phpmailer->Host, 100 );
			$context['mail_smtp_port']   = (string) $phpmailer->Port;
			$context['mail_smtp_secure'] = (string) $phpmailer->SMTPSecure;
		}

		$from_domain = self::get_domain( (string) $phpmailer->From );

		if ( $from_domain !== '' ) {
			$context['mail_from_domain']              = $from_domain;
			$context['mail_from_domain_matches_site'] = self::domain_matches_site( $from_domain ) ? '1' : '0';
		}

		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		return $context;
	}

	/**
	 * Get the lowercased domain of an email address.
	 *
	 * @param string $address Email address.
	 * @return string Empty when there is none.
	 */
	private static function get_domain( $address ) {
		$at = strrpos( $address, '@' );

		if ( $at === false ) {
			return '';
		}

		return strtolower( trim( substr( $address, $at + 1 ), " \t\n\r\0\x0B>" ) );
	}

	/**
	 * Whether a sender domain belongs to the site's domain, so SPF and DMARC can line up.
	 *
	 * Matches the site's host or one of its parent or sub domains, ignoring www:
	 * mail.example.com and example.com match each other.
	 *
	 * @param string $domain Sender domain.
	 * @return bool
	 */
	private static function domain_matches_site( $domain ) {
		$site = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$site = preg_replace( '/^www\./', '', $site );

		if ( $site === '' ) {
			return false;
		}

		$ends_with = static function ( $haystack, $needle ) {
			return substr( $haystack, -strlen( $needle ) ) === $needle;
		};

		return $domain === $site || $ends_with( $domain, '.' . $site ) || $ends_with( $site, '.' . $domain );
	}

	/**
	 * Get the current throttling window, starting a new one if the last one ended.
	 *
	 * @return array{start: string, logged: int, skipped: int, sources: array<string, int>} start is ISO 8601 UTC.
	 */
	private function get_current_window() {
		if ( $this->window === null ) {
			$this->window = self::read_window();
		}

		if ( $this->window !== null && time() < strtotime( $this->window['start'] ) + self::WINDOW_SECONDS ) {
			return $this->window;
		}

		// The last window ended. Write its summary before starting a new one.
		if ( $this->window !== null ) {
			$this->write_summary();
		}

		return array(
			'start'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'logged'  => 0,
			'skipped' => 0,
			'sources' => array(),
		);
	}

	/**
	 * Keep the changed window in memory, to be written on shutdown.
	 *
	 * @param array{start: string, logged: int, skipped: int, sources: array<string, int>} $window Window.
	 */
	private function set_window( $window ) {
		$this->window         = $window;
		$this->window_changed = true;

		if ( has_action( 'shutdown', array( $this, 'save_window' ) ) ) {
			return;
		}

		add_action( 'shutdown', array( $this, 'save_window' ) );
	}

	/**
	 * Read the window option.
	 *
	 * @return array{start: string, logged: int, skipped: int, sources: array<string, int>}|null Null when there is none, or it can't be read.
	 */
	private static function read_window() {
		$window = get_option( self::OPTION_WINDOW );

		if ( ! is_array( $window ) || ! isset( $window['start'] ) || ! is_string( $window['start'] ) || strtotime( $window['start'] ) === false ) {
			return null;
		}

		return array(
			'start'   => $window['start'],
			'logged'  => (int) ( $window['logged'] ?? 0 ),
			'skipped' => (int) ( $window['skipped'] ?? 0 ),
			'sources' => self::read_sources( $window['sources'] ?? array() ),
		);
	}

	/**
	 * Get the current volume hour, starting a new one if the last one ended.
	 *
	 * @return array{start: string, count: int, warned: bool, sources: array<string, int>} start is ISO 8601 UTC.
	 */
	private function get_current_volume() {
		if ( $this->volume === null ) {
			$this->volume = self::read_volume();
		}

		if ( $this->volume !== null && time() < strtotime( $this->volume['start'] ) + HOUR_IN_SECONDS ) {
			return $this->volume;
		}

		return array(
			'start'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'count'   => 0,
			'warned'  => false,
			'sources' => array(),
		);
	}

	/**
	 * Keep the changed volume count in memory, to be written on shutdown.
	 *
	 * @param array{start: string, count: int, warned: bool, sources: array<string, int>} $volume Volume.
	 */
	private function set_volume( $volume ) {
		$this->volume         = $volume;
		$this->volume_changed = true;

		if ( has_action( 'shutdown', array( $this, 'save_volume' ) ) ) {
			return;
		}

		add_action( 'shutdown', array( $this, 'save_volume' ) );
	}

	/**
	 * Read the volume option.
	 *
	 * @return array{start: string, count: int, warned: bool, sources: array<string, int>}|null Null when there is none, or it can't be read.
	 */
	private static function read_volume() {
		$volume = get_option( self::OPTION_VOLUME );

		if ( ! is_array( $volume ) || ! isset( $volume['start'] ) || ! is_string( $volume['start'] ) || strtotime( $volume['start'] ) === false ) {
			return null;
		}

		return array(
			'start'   => $volume['start'],
			'count'   => (int) ( $volume['count'] ?? 0 ),
			'warned'  => ! empty( $volume['warned'] ),
			'sources' => self::read_sources( $volume['sources'] ?? array() ),
		);
	}

	/**
	 * Read stored sender counts, dropping anything that is not a count.
	 *
	 * @param mixed $sources Stored value.
	 * @return array<string, int>
	 */
	private static function read_sources( $sources ) {
		if ( ! is_array( $sources ) ) {
			return array();
		}

		$clean = array();

		foreach ( $sources as $key => $count ) {
			if ( ! is_string( $key ) || ! is_numeric( $count ) ) {
				continue;
			}

			$clean[ $key ] = (int) $count;
		}

		return $clean;
	}

	/**
	 * Check if the Debug and Monitor add-on logs emails, failures included.
	 *
	 * @return bool
	 */
	protected function is_debug_and_monitor_mail_logger_active() {
		return $this->simple_history->get_instantiated_logger_by_slug( self::DEBUG_AND_MONITOR_MAIL_LOGGER_SLUG ) !== false;
	}

	/**
	 * Get output for the event details.
	 *
	 * @param object $row Log row.
	 * @return Event_Details_Group|string
	 */
	public function get_log_row_details_output( $row ) {
		$context     = $row->context;
		$message_key = $context['_message_key'] ?? '';
		$group       = new Event_Details_Group();

		if ( $message_key === 'mail_send_failed' ) {
			// What went wrong, which email and to whom, then the mail setup to fix.
			// Rows that rarely help (the error code, a sender domain that matches the
			// site, the function when the email has a name) stay in the context only.
			$group->add_item( new Event_Details_Item( 'mail_error', __( 'Error', 'simple-history' ) ) );

			$core_email = empty( $context['mail_caller_plugin'] ) ? self::get_core_email_label( (string) ( $context['mail_caller'] ?? '' ) ) : '';

			if ( $core_email !== '' ) {
				$group->add_item( ( new Event_Details_Item( null, __( 'Email type', 'simple-history' ) ) )->set_new_value( $core_email ) );
			} else {
				$group->add_item( new Event_Details_Item( 'mail_caller_plugin', __( 'Sent by plugin', 'simple-history' ) ) );
				$group->add_item( new Event_Details_Item( 'mail_caller', __( 'Sent by function', 'simple-history' ) ) );
			}

			$recipients = $this->get_recipients_label( $context );

			if ( $recipients !== '' ) {
				$group->add_item( ( new Event_Details_Item( null, __( 'Recipients', 'simple-history' ) ) )->set_new_value( $recipients ) );
			}

			if ( ! empty( $context['mail_mailer'] ) ) {
				$group->add_item( ( new Event_Details_Item( null, __( 'Sent with', 'simple-history' ) ) )->set_new_value( $this->get_mailer_label( $context ) ) );
			}

			if ( ! empty( $context['mail_from_domain'] ) && ( $context['mail_from_domain_matches_site'] ?? '1' ) === '0' ) {
				/* translators: %s: Domain of the email sender, like example.com. */
				$from_domain = sprintf( __( '%s (not the site\'s domain)', 'simple-history' ), $context['mail_from_domain'] );

				$group->add_item( ( new Event_Details_Item( null, __( 'Sender domain', 'simple-history' ) ) )->set_new_value( $from_domain ) );
			}
		} elseif ( $message_key === 'mail_send_failures_skipped' ) {
			$group->add_item( new Event_Details_Item( 'mail_window_start', __( 'From', 'simple-history' ) ) );
			$group->add_item( new Event_Details_Item( 'mail_window_end', __( 'To', 'simple-history' ) ) );
			$group->add_item( new Event_Details_Item( 'mail_sources', __( 'Sent by', 'simple-history' ) ) );
		} elseif ( $message_key === 'mail_volume_high' ) {
			$group->add_item( new Event_Details_Item( 'mail_volume_start', __( 'Counted since', 'simple-history' ) ) );
			$group->add_item( new Event_Details_Item( 'mail_volume_threshold', __( 'Warning threshold', 'simple-history' ) ) );
			$group->add_item( new Event_Details_Item( 'mail_sources', __( 'Sent by', 'simple-history' ) ) );
		}

		if ( empty( $group->items ) ) {
			return '';
		}

		return $group;
	}

	/**
	 * Describe the recipients in one line: "1, at example.com" or "3, at a.com, b.com +1".
	 *
	 * @param array $context Event context.
	 * @return string
	 */
	private function get_recipients_label( $context ) {
		$count   = isset( $context['mail_recipient_count'] ) && is_numeric( $context['mail_recipient_count'] ) ? (int) $context['mail_recipient_count'] : null;
		$domains = (string) ( $context['mail_recipient_domains'] ?? '' );

		if ( $count === null ) {
			return $domains;
		}

		if ( $domains === '' ) {
			return number_format_i18n( $count );
		}

		/* translators: 1: Number of recipients. 2: Their email domains, like "example.com, gmail.com". */
		return sprintf( __( '%1$s, at %2$s', 'simple-history' ), number_format_i18n( $count ), $domains );
	}

	/**
	 * Name a WordPress core email from the function that sent it, like "Password reset".
	 *
	 * Done at display time, so the names are translated and older events get them too.
	 * The subject is never stored, so for core emails this is what tells which email failed.
	 *
	 * @param string $caller Stored caller label, like "retrieve_password()".
	 * @return string The name, or an empty string for anything that is not a known core email.
	 */
	private static function get_core_email_label( $caller ) {
		switch ( $caller ) {
			case 'retrieve_password()':
				return __( 'Password reset', 'simple-history' );
			case 'wp_new_user_notification()':
				return __( 'New user notification', 'simple-history' );
			case 'wp_password_change_notification()':
				return __( 'Password changed, notice to the site admin', 'simple-history' );
			case 'wp_update_user()':
				return __( 'Password or email address changed, notice to the user', 'simple-history' );
			case 'send_confirmation_on_profile_email()':
				return __( 'Confirm new email address', 'simple-history' );
			case 'update_option_new_admin_email()':
				return __( 'Confirm new site admin email address', 'simple-history' );
			case 'wp_site_admin_email_change_notification()':
				return __( 'Site admin email address changed', 'simple-history' );
			case 'wp_notify_postauthor()':
				return __( 'New comment notification', 'simple-history' );
			case 'wp_notify_moderator()':
				return __( 'Comment awaiting moderation', 'simple-history' );
			case 'wp_send_note_notification()':
				return __( 'New note notification', 'simple-history' );
			case 'wp_application_password_created_notification()':
				return __( 'New application password created', 'simple-history' );
			case 'wp_send_user_request()':
				return __( 'Confirm personal data request', 'simple-history' );
			case '_wp_privacy_send_request_confirmation_notification()':
				return __( 'Personal data request confirmed, notice to the site admin', 'simple-history' );
			case '_wp_privacy_send_erasure_fulfillment_notification()':
				return __( 'Personal data erased', 'simple-history' );
			case 'wp_privacy_send_personal_data_export_email()':
				return __( 'Personal data export', 'simple-history' );
			case 'wp_new_blog_notification()':
				return __( 'New WordPress site installed', 'simple-history' );
			case 'WP_Automatic_Updater->send_email()':
				return __( 'Automatic WordPress update', 'simple-history' );
			case 'WP_Automatic_Updater->send_plugin_theme_email()':
				return __( 'Automatic plugin or theme update', 'simple-history' );
			case 'WP_Automatic_Updater->send_debug_email()':
				return __( 'Automatic update debug report', 'simple-history' );
			case 'WP_Recovery_Mode_Email_Service->send_recovery_mode_email()':
				return __( 'Site error and recovery mode link', 'simple-history' );
			case 'wpmu_signup_blog_notification()':
			case 'wpmu_signup_user_notification()':
				return __( 'Activate new account', 'simple-history' );
			case 'wpmu_welcome_notification()':
			case 'wpmu_welcome_user_notification()':
				return __( 'Welcome email', 'simple-history' );
			case 'newblog_notify_siteadmin()':
			case 'wpmu_new_site_admin_notification()':
				return __( 'New site created, notice to the network admin', 'simple-history' );
			case 'newuser_notify_siteadmin()':
				return __( 'New user registered, notice to the network admin', 'simple-history' );
			case 'update_network_option_new_admin_email()':
				return __( 'Confirm new network admin email address', 'simple-history' );
			case 'wp_network_admin_email_change_notification()':
				return __( 'Network admin email address changed', 'simple-history' );
		}

		return '';
	}

	/**
	 * Describe how an email was sent: "SMTP, smtp.example.com:587 (tls)", "PHP mail()" or "Sendmail".
	 *
	 * @param array $context Event context.
	 * @return string
	 */
	private function get_mailer_label( $context ) {
		$mailer = (string) $context['mail_mailer'];

		if ( $mailer === 'mail' ) {
			return __( 'PHP mail()', 'simple-history' );
		}

		if ( $mailer === 'sendmail' ) {
			return __( 'Sendmail', 'simple-history' );
		}

		if ( $mailer !== 'smtp' ) {
			return $mailer;
		}

		$server = (string) ( $context['mail_smtp_host'] ?? '' );

		if ( ! empty( $context['mail_smtp_port'] ) ) {
			$server .= ':' . $context['mail_smtp_port'];
		}

		$secure = (string) ( $context['mail_smtp_secure'] ?? '' );
		$label  = $server === '' ? 'SMTP' : 'SMTP, ' . $server;

		return $secure === '' ? $label : $label . ' (' . $secure . ')';
	}
}
