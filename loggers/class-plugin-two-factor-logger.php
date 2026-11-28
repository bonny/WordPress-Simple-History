<?php

namespace Simple_History\Loggers;

/**
 * Support for the Two Factor plugin.
 * Plugin URL: https://wordpress.org/plugins/two-factor/
 *
 * Two Factor lets core's `wp_login` fire when the password is correct, then
 * destroys the session and shows its challenge. This logger tells the User
 * logger to wait, and hands it the login once the second factor passes, so
 * the login stays a regular `user_logged_in` event.
 *
 * Wrong codes are logged by User_Logger::on_wp_login_failed(), which also
 * covers other two-factor plugins.
 *
 * @since 5.35.0
 */
class Plugin_Two_Factor_Logger extends Logger {
	/** @var string Logger slug */
	public $slug = 'PluginTwoFactorLogger';

	/** @var string wordpress.org slug of the plugin. */
	private const PLUGIN_SLUG = 'two-factor';

	/**
	 * Main class of the Two Factor plugin. A property so tests can point it at
	 * a stand-in class without declaring the global one.
	 *
	 * @var string
	 */
	protected $two_factor_class = 'Two_Factor_Core';

	/**
	 * Constants only the Two Factor plugin defines. A property so tests can
	 * use their own names; constants cannot be undefined between tests.
	 *
	 * @var string[]
	 */
	protected $two_factor_constants = [ 'TWO_FACTOR_VERSION', 'TWO_FACTOR_DIR' ];

	/**
	 * Get array with information about this logger
	 *
	 * @return array
	 */
	public function get_info() {
		return array(
			'name'        => _x( 'Plugin: Two Factor Logger', 'PluginTwoFactorLogger', 'simple-history' ),
			'description' => _x( 'Logs logins when the two-factor code is accepted', 'PluginTwoFactorLogger', 'simple-history' ),
			'name_via'    => _x( 'Using plugin Two Factor', 'PluginTwoFactorLogger', 'simple-history' ),
			'capability'  => 'edit_users',
			'messages'    => array(),
		);
	}

	/**
	 * Called when logger is loaded.
	 */
	public function loaded() {
		// Late, so a plugin that knows how the login happened, like Wordfence, answers first.
		add_filter( 'simple_history/user_logger/two_factor_login', array( $this, 'on_two_factor_login' ), 20 );
		add_filter( 'simple_history/user_logger/login_pending_second_factor', array( $this, 'on_login_pending_second_factor' ), 10, 2 );
		add_action( 'two_factor_user_authenticated', array( $this, 'on_two_factor_user_authenticated' ), 10, 2 );
	}

	/**
	 * Report a login that Two Factor did not challenge.
	 *
	 * Logins that Two Factor challenges are skipped on `wp_login` and logged by
	 * on_two_factor_user_authenticated(), so a login that reaches this filter
	 * did not use a second factor.
	 *
	 * @param array|null $two_factor Two-factor details from another plugin.
	 * @return array|null
	 */
	public function on_two_factor_login( $two_factor ) {
		if ( $two_factor !== null || ! $this->is_two_factor_plugin_active() ) {
			return $two_factor;
		}

		return array(
			'plugin' => self::PLUGIN_SLUG,
			'used'   => false,
		);
	}

	/**
	 * Tell the User logger to wait when Two Factor will challenge this login.
	 *
	 * Uses the same check as Two Factor's own `wp_login` handler, so we skip
	 * exactly the logins that Two Factor intercepts.
	 *
	 * @param bool     $is_pending Whether the login waits for a second factor.
	 * @param \WP_User $user       User whose password was just accepted.
	 * @return bool
	 */
	public function on_login_pending_second_factor( $is_pending, $user ) {
		$is_using_two_factor = array( $this->two_factor_class, 'is_user_using_two_factor' );

		if ( $is_pending || ! is_a( $user, 'WP_User' ) || ! $this->is_two_factor_plugin_active() || ! is_callable( $is_using_two_factor ) ) {
			return $is_pending;
		}

		return (bool) call_user_func( $is_using_two_factor, $user->ID );
	}

	/**
	 * Whether the Two Factor plugin itself is active.
	 *
	 * The class alone is not enough: Kadence Security ships its own
	 * `Two_Factor_Core` compatibility class, and treating that as Two Factor
	 * made every Kadence 2FA login wait for a `two_factor_user_authenticated`
	 * action that Kadence never fires, so the login was never logged (issue 404).
	 * Two Factor defines TWO_FACTOR_VERSION since 0.7.0 (Kadence detects it the
	 * same way) and TWO_FACTOR_DIR in every release. A method check is not used:
	 * a compatibility class may copy any of Two Factor's methods.
	 *
	 * @return bool
	 */
	private function is_two_factor_plugin_active() {
		if ( ! class_exists( $this->two_factor_class ) ) {
			return false;
		}

		foreach ( $this->two_factor_constants as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Log the login when the second factor passes.
	 *
	 * @param \WP_User $user     The authenticated user.
	 * @param object   $provider The Two_Factor_Provider used.
	 */
	public function on_two_factor_user_authenticated( $user, $provider = null ) {
		$user_logger = $this->simple_history->get_instantiated_logger_by_slug( 'SimpleUserLogger' );

		if ( ! $user_logger instanceof User_Logger ) {
			return;
		}

		$method_label = is_object( $provider ) && method_exists( $provider, 'get_label' ) ? $provider->get_label() : '';

		$user_logger->log_two_factor_login( $user, self::PLUGIN_SLUG, $method_label );
	}
}
