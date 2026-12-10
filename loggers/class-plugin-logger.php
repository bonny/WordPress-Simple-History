<?php

namespace Simple_History\Loggers;

use Simple_History\Event_Details\Event_Details_Container;
use Simple_History\Event_Details\Event_Details_Group;
use Simple_History\Event_Details\Event_Details_Item;
use Simple_History\Helpers;
use Simple_History\Log_Initiators;

/**
 * Logs plugin related things, for example installs, updates, and deletions.
 */
class Plugin_Logger extends Logger {

	/**
	 * The logger slug.
	 *
	 * @var string $slug
	 */
	public $slug = 'SimplePluginLogger';

	/**
	 * This variable is set if a plugins has been disabled due to an error,
	 * like when the plugin file does not exist. We need to store this in this
	 * weird way because there is no other way for us to get the reason.
	 *
	 * @var array $latest_plugin_deactivation_because_of_error_reason
	 */
	public $latest_plugin_deactivation_because_of_error_reason = [];

	/**
	 * Array with package results.
	 * The result can contain errors, like if the old plugin could not be removed.
	 * These errors are not added in the final upgrader class response when using bulk update.
	 * So this is the only way to get them.
	 * Used to detect rollback scenarios (WordPress 6.3+ feature).
	 *
	 * Structure: [
	 *   'plugin-slug/plugin-file.php' => [
	 *     'result' => array|WP_Error,
	 *     'hook_extra' => array,
	 *     'rollback_will_occur' => bool,
	 *     'rollback_info' => [
	 *       'backup_slug' => string,
	 *       'backup_dir' => string,
	 *       'error_code' => string,
	 *       'error_message' => string,
	 *     ]
	 *   ]
	 * ]
	 *
	 * @var array $package_results
	 */
	public $package_results = [];

	/**
	 * Plugin updates that got as far as downloading the package, with plugin main file as key.
	 * An update that is here but not in $package_results failed before it was
	 * installed, for example when the download or unzip failed (issue 420).
	 *
	 * [
	 *   'plugin-slug/plugin-file.php' => [
	 *     'upgrader'    => \WP_Upgrader,
	 *     'package'     => string,
	 *     'new_version' => string,
	 *   ]
	 * ]
	 *
	 * @var array
	 */
	protected $update_downloads = [];

	/**
	 * Successful plugin updates logged in this request, with plugin main file as key.
	 * WordPress may roll an auto-update back later in the same request, after
	 * the update event is logged. The rollback event uses this to mark the update
	 * event as rolled back and to get the version that was installed before.
	 *
	 * [
	 *   'plugin-slug/plugin-file.php' => [
	 *     'event_id'       => int,
	 *     'contexts_table' => string|null,
	 *     'plugin_name'    => string,
	 *     'prev_version'   => string,
	 *   ]
	 * ]
	 *
	 * @var array
	 */
	protected $logged_updates = [];

	/**
	 * Used to collect information about a plugin (using get_plugin_data()) before it is deleted.
	 * Plugin info is stored with plugin file as the key.
	 *
	 * @var array
	 */
	protected $plugins_data = array();

	/**
	 * Get array with information about this logger
	 *
	 * @return array
	 */
	public function get_info() {
		return array(
			'name'        => __( 'Plugin Logger', 'simple-history' ),
			'description' => __( 'Logs plugin installs, uninstalls and updates', 'simple-history' ),
			'capability'  => 'activate_plugins',
			'messages'    => array(

				'plugin_activated'              => _x(
					'Activated plugin "{plugin_name}"',
					'Plugin was non-silently activated by a user',
					'simple-history'
				),

				'plugin_deactivated'            => _x(
					'Deactivated plugin "{plugin_name}"',
					'Plugin was non-silently deactivated by a user',
					'simple-history'
				),

				'plugin_installed'              => _x(
					'Installed plugin "{plugin_name}"',
					'Plugin was installed',
					'simple-history'
				),

				'plugin_installed_failed'       => _x(
					'Failed to install plugin "{plugin_name}"',
					'Plugin failed to install',
					'simple-history'
				),

				'plugin_updated'                => _x(
					'Updated plugin "{plugin_name}" to version {plugin_version} from {plugin_prev_version}',
					'Plugin was updated',
					'simple-history'
				),

				'plugin_update_failed'          => _x(
					'Failed to update plugin "{plugin_name}"',
					'Plugin update failed',
					'simple-history'
				),

				'plugin_downgraded'             => _x(
					'Downgraded plugin "{plugin_name}" to version {plugin_version} from {plugin_prev_version}',
					'Plugin was replaced by an older version',
					'simple-history'
				),

				'plugin_reinstalled'            => _x(
					'Reinstalled plugin "{plugin_name}" version {plugin_version}',
					'Plugin was replaced by the same version',
					'simple-history'
				),

				'plugin_update_rolled_back'     => _x(
					'Plugin "{plugin_name}" was rolled back to version {plugin_prev_version} after update to {plugin_version} failed',
					'Plugin update was rolled back',
					'simple-history'
				),

				'plugin_update_rollback_failed' => _x(
					'Plugin "{plugin_name}" could not be rolled back to version {plugin_prev_version} after update to {plugin_version} failed',
					'Plugin update failed and the previous version could not be restored',
					'simple-history'
				),

				'plugin_deleted'                => _x(
					'Deleted plugin "{plugin_name}"',
					'Plugin files was deleted',
					'simple-history'
				),

				// Bulk versions.
				'plugin_bulk_updated'           => _x(
					'Updated plugin "{plugin_name}" to {plugin_version} from {plugin_prev_version}',
					'Plugin was updated in bulk',
					'simple-history'
				),

				'plugin_bulk_updated_failed'    => _x(
					'Failed to update plugin "{plugin_name}"',
					'Plugin failed to update in bulk',
					'simple-history'
				),

				// Plugin disabled due to some error.
				'plugin_disabled_because_error' => _x(
					'Deactivated plugin "{plugin_slug}" because of an error ("{deactivation_reason}").',
					'Plugin was disabled because of an error',
					'simple-history'
				),

				'plugin_auto_updates_enabled'   => _x(
					'Enabled auto-updates for plugin "{plugin_name}"',
					'Plugin was enabled for auto-updates',
					'simple-history'
				),
				'plugin_auto_updates_disabled'  => _x(
					'Disabled auto-updates for plugin "{plugin_name}"',
					'Plugin was enabled for auto-updates',
					'simple-history'
				),

			), // Messages.
			'labels'      => array(
				'search' => array(
					'label'     => _x( 'Plugins', 'Plugin logger: search', 'simple-history' ),
					'label_all' => _x( 'All plugin activity', 'Plugin logger: search', 'simple-history' ),
					'options'   => array(
						_x( 'Activated plugins', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_activated',
						),
						_x( 'Deactivated plugins', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_deactivated',
							'plugin_disabled_because_error',
						),
						_x( 'Installed plugins', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_installed',
						),
						_x( 'Failed plugin installs', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_installed_failed',
						),
						_x( 'Updated plugins', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_updated',
							'plugin_bulk_updated',
							'plugin_downgraded',
							'plugin_reinstalled',
						),
						_x( 'Failed plugin updates', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_update_failed',
							'plugin_bulk_updated_failed',
							'plugin_update_rolled_back',
							'plugin_update_rollback_failed',
						),
						_x( 'Deleted plugins', 'Plugin logger: search', 'simple-history' ) => array(
							'plugin_deleted',
						),
					),
				), // search array.
			), // labels.
		);
	}

	/**
	 * Plugin loaded.
	 */
	public function loaded() {
		/**
		 * At least the plugin bulk upgrades fires this action before upgrade
		 * We use it to fetch the current version of all plugins, before they are upgraded
		 */
		add_filter( 'upgrader_pre_install', array( $this, 'save_versions_before_update' ), 10, 2 );

		// Fires after a plugin has been activated.
		// If a plugin is silently activated (such as during an update),
		// this hook does not fire.
		add_action( 'activated_plugin', array( $this, 'on_activated_plugin' ), 10, 2 );

		// Fires after a plugin is deactivated.
		// If a plugin is silently deactivated (such as during an update),
		// this hook does not fire.
		add_action( 'deactivated_plugin', array( $this, 'on_deactivated_plugin' ), 10, 2 );

		// Fires after plugin install/update completes (but BEFORE health check for auto-updates).
		// Logs: plugin_installed, plugin_updated, plugin_bulk_updated, etc.
		// Also adds plugin_update_type context: forced_security, user_enabled, or manual.
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_process_complete' ), 10, 2 );

		// Fires after automatic updates complete, including any rollbacks (WP 6.3+).
		// This hook fires AFTER health check, so we can detect rollbacks here.
		// Logs: plugin_update_rolled_back when fatal error caused rollback.
		add_action( 'automatic_updates_complete', array( $this, 'on_automatic_updates_complete' ), 10, 1 );

		// Ajax function to get info from GitHub repo. Used by "View plugin info"-link for plugin installs.
		add_action( 'wp_ajax_SimplePluginLogger_GetGitHubPluginInfo', array( $this, 'ajax_GetGitHubPluginInfo' ) );

		// If the Github Update plugin is not installed we need to get extra fields used by it.
		// So need to hook filter "extra_plugin_headers" ourself.
		add_filter(
			'extra_plugin_headers',
			function ( $arr_headers ) {
				$arr_headers[] = 'GitHub Plugin URI';
				return $arr_headers;
			}
		);

		// There is no way to use a filter and detect a plugin that is disabled because it can't be found or similar error.
		// So we hook into gettext and look for the usage of the error that is returned when this happens.
		// Only register gettext filters and auto-update hooks when on plugins.php page for better performance.
		add_action( 'load-plugins.php', array( $this, 'on_load_plugins_page' ) );
		add_action( 'wp_ajax_toggle-auto-updates', array( $this, 'handle_auto_update_change' ), 1, 1 );

		// Log plugin deletions, i.e. when a user click "Delete" in the plugins listing
		// or choose plugin(s) and select Bulk actions -> Delete.
		// Since WordPress 4.4 filters exists that are fired before and after plugin deletion.
		add_action( 'delete_plugin', array( $this, 'on_action_delete_plugin' ), 10, 1 );
		add_action( 'deleted_plugin', array( $this, 'on_action_deleted_plugin' ), 10, 2 );

		// Capture individual plugin install/update errors. These errors are not included in the final
		// upgrader response during bulk updates, so this is the only way to get them.
		add_filter( 'upgrader_install_package_result', [ $this, 'on_upgrader_install_package_result' ], 10, 2 );

		// Remember which plugin updates started downloading. An update that fails at
		// download or unzip never reaches upgrader_install_package_result, and a
		// single (non bulk) update that fails there never fires upgrader_process_complete.
		add_filter( 'upgrader_pre_download', [ $this, 'on_upgrader_pre_download' ], 10, 4 );
		add_action( 'shutdown', [ $this, 'log_single_updates_failed_before_install' ] );
	}

	/**
	 * Remember that a plugin update is about to download its package.
	 * Fired from WP_Upgrader::download_package(), once per plugin.
	 *
	 * @param false|string|\WP_Error $reply      Whether to bail without returning the package. Returned unchanged.
	 * @param string                 $package    The package file name or URL.
	 * @param \WP_Upgrader           $upgrader   The WP_Upgrader instance.
	 * @param array                  $hook_extra Extra arguments passed to hooked filters.
	 * @return false|string|\WP_Error
	 */
	public function on_upgrader_pre_download( $reply, $package, $upgrader = null, $hook_extra = [] ) {
		if ( ! $upgrader instanceof \Plugin_Upgrader || ! is_array( $hook_extra ) || empty( $hook_extra['plugin'] ) ) {
			return $reply;
		}

		// Plugin installs have no 'plugin' key, but be explicit: only updates.
		if ( isset( $hook_extra['action'] ) && $hook_extra['action'] !== 'update' ) {
			return $reply;
		}

		$plugin_main_file_path = $hook_extra['plugin'];

		// The update_plugins transient is cleared before upgrader_process_complete fires,
		// so read the version being updated to now.
		$update_plugins = get_site_transient( 'update_plugins' );
		$new_version    = $update_plugins->response[ $plugin_main_file_path ]->new_version ?? '';

		// A new attempt: forget the result of any earlier attempt in this request.
		unset( $this->package_results[ $plugin_main_file_path ] );

		$this->update_downloads[ $plugin_main_file_path ] = [
			'upgrader'    => $upgrader,
			'package'     => is_string( $package ) ? $package : '',
			'new_version' => is_string( $new_version ) ? $new_version : '',
		];

		return $reply;
	}

	/**
	 * Get the error for a plugin update that stopped before the package was installed.
	 *
	 * The upgrader does not keep the error, only the skin may have it:
	 * the AJAX skin ("Update now" on the plugins screen) collects errors, and the
	 * automatic updates skin collects messages. Other skins only print them, so
	 * fall back to the upgrader's generic "Plugin update failed." string.
	 *
	 * @param \WP_Upgrader $upgrader        Upgrader instance.
	 * @param bool         $skin_is_for_one Whether the skin handled only this plugin. When it handled
	 *                                      several, its errors can't be told apart, so use the generic one.
	 * @return \WP_Error
	 */
	private function get_error_from_upgrader_skin( $upgrader, $skin_is_for_one = true ) {
		$skin = $skin_is_for_one ? ( $upgrader->skin ?? null ) : null;

		if ( $skin instanceof \WP_Ajax_Upgrader_Skin && $skin->get_errors()->has_errors() ) {
			return $skin->get_errors();
		}

		if ( $skin instanceof \Automatic_Upgrader_Skin ) {
			$messages = $skin->get_upgrade_messages();

			if ( ! empty( $messages ) ) {
				return new \WP_Error( 'update_failed', wp_strip_all_tags( (string) end( $messages ) ) );
			}
		}

		$message = $upgrader->strings['process_failed'] ?? __( 'Plugin update failed.', 'simple-history' );

		return new \WP_Error( 'update_failed', $message );
	}

	/**
	 * Log single (non bulk) plugin updates that failed before the package was installed.
	 *
	 * When the download or unzip fails, Plugin_Upgrader::upgrade() returns without
	 * firing upgrader_process_complete, so nothing else logs the failure.
	 * Runs on shutdown, when the request is done with any updates.
	 */
	public function log_single_updates_failed_before_install() {
		foreach ( $this->update_downloads as $plugin_main_file_path => $download ) {
			if ( $download['upgrader']->bulk || isset( $this->package_results[ $plugin_main_file_path ] ) ) {
				continue;
			}

			unset( $this->update_downloads[ $plugin_main_file_path ] );

			$plugin_data = [];

			if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_main_file_path ) ) {
				$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_main_file_path, true, false );
			}

			$plugin_slug = dirname( $plugin_main_file_path );

			// Single file plugins have no folder: dirname() is ".".
			$plugin_name_fallback = $plugin_slug === '.' ? basename( $plugin_main_file_path ) : $plugin_slug;

			$context = [
				'plugin_slug'        => $plugin_slug,
				'plugin_name'        => empty( $plugin_data['Name'] ) ? $plugin_name_fallback : $plugin_data['Name'],
				'plugin_title'       => $plugin_data['Title'] ?? '',
				'plugin_description' => $plugin_data['Description'] ?? '',
				'plugin_author'      => $plugin_data['Author'] ?? '',
				'plugin_version'     => $plugin_data['Version'] ?? '',
				'plugin_url'         => $plugin_data['PluginURI'] ?? '',
				'plugin_was_active'  => is_plugin_active( $plugin_main_file_path ) ? '1' : '0',
			];

			$context = $this->add_update_download_context( $context, $download );
			$context = $this->add_first_error_context( $context, $this->get_error_from_upgrader_skin( $download['upgrader'] ) );

			$this->warning_message(
				'plugin_update_failed',
				$context
			);
		}
	}

	/**
	 * Add the package URL and the version that was being installed
	 * to the context of an update that failed before it was installed.
	 *
	 * @param array $context  Context array.
	 * @param array $download Entry from $update_downloads.
	 * @return array Modified context array.
	 */
	private function add_update_download_context( $context, $download ) {
		if ( empty( $context['plugin_update_info_package'] ) && $download['package'] !== '' ) {
			$context['plugin_update_info_package'] = $this->get_package_url_without_secrets( $download['package'] );
		}

		if ( $download['new_version'] !== '' ) {
			$context['plugin_new_version'] = $download['new_version'];
		}

		return $context;
	}

	/**
	 * Remove the parts of a package URL that can hold secrets before it is logged.
	 *
	 * Premium plugins put a license key or a signed token in the query string
	 * of their download URL, or in the path (EDD Software Licensing uses
	 * /edd-sl/package_download/<token>), and user:password can be in the
	 * authority part. So only WordPress.org downloads, which hold no secrets,
	 * keep their path; other URLs keep scheme, host and port. A local file
	 * path is returned without query.
	 *
	 * @param string $package Package URL or file path.
	 * @return string
	 */
	private function get_package_url_without_secrets( $package ) {
		$package = (string) $package;
		$parts   = wp_parse_url( $package );

		if ( ! is_array( $parts ) ) {
			// Unparsable: keep what is before any query string or fragment.
			return (string) preg_replace( '/[?#].*$/s', '', $package );
		}

		$url = '';

		if ( isset( $parts['scheme'] ) ) {
			$url .= $parts['scheme'] . '://';
		}

		if ( isset( $parts['host'] ) ) {
			$url .= $parts['host'];
		}

		if ( isset( $parts['port'] ) ) {
			$url .= ':' . $parts['port'];
		}

		$is_local_path   = ! isset( $parts['host'] );
		$is_wordpressorg = isset( $parts['host'] ) && strtolower( $parts['host'] ) === 'downloads.wordpress.org';

		if ( $is_local_path || $is_wordpressorg ) {
			return $url . ( $parts['path'] ?? '' );
		}

		return $url;
	}

	/**
	 * Register gettext filters and handle auto-update when loading the plugins.php page for performance optimization.
	 * Only register these filters and run functionality when they're actually needed.
	 */
	public function on_load_plugins_page() {
		add_filter( 'gettext', array( $this, 'on_gettext_detect_plugin_error_deactivation_reason' ), 10, 3 );
		add_filter( 'gettext', array( $this, 'on_gettext' ), 10, 3 );

		// Handle auto-update change detection.
		$this->handle_auto_update_change();
	}

	/**
	 * Filters the result of WP_Upgrader::install_package().
	 * Fired from WP_Upgrader class (or a subclass like Plugin_Upgrader in the run() function.
	 * Here we can get access to any errors that happen during plugin install/update.
	 * This hook is fired once for each plugin.
	 *
	 * @param array|\WP_Error $result     Result from WP_Upgrader::install_package().
	 * @param array           $hook_extra Extra arguments passed to hooked filters.
	 */
	public function on_upgrader_install_package_result( $result, $hook_extra ) {
		/*
		$result example:

		WP_Error Object
		(
			[errors] => Array
				(
					[remove_old_failed] => Array
						(
							[0] => Could not remove the old plugin.
						)

				)

			[error_data] => Array
				(
				)

			[additional_data:protected] => Array
				(
				)

		)

		$hook_extra example:

		Array
		(
			[plugin] => classic-widgets/classic-widgets.php
			[temp_backup] => Array
				(
					[slug] => classic-widgets
					[src] => /var/www/html/wp-content/plugins
					[dir] => plugins
				)

		)
		*/

		$plugin_main_file_path = $hook_extra['plugin'] ?? null;

		if ( ! $plugin_main_file_path ) {
			return $result;
		}

		$this->package_results[ $plugin_main_file_path ] = [
			'result'     => $result,
			'hook_extra' => $hook_extra,
		];

		// Detect if rollback will occur (WordPress 6.3+ feature).
		// Rollback happens when:
		// 1. This is an update (temp_backup exists in hook_extra)
		// 2. The update failed (result is WP_Error)
		// When both conditions are true, WordPress will automatically restore
		// the previous version from the temporary backup on shutdown.
		$is_update = isset( $hook_extra['temp_backup'] );
		$has_error = is_wp_error( $result );

		if ( $is_update && $has_error ) {
			$this->package_results[ $plugin_main_file_path ]['rollback_will_occur'] = true;
			$this->package_results[ $plugin_main_file_path ]['rollback_info']       = [
				'backup_slug'   => $hook_extra['temp_backup']['slug'] ?? '',
				'backup_dir'    => $hook_extra['temp_backup']['dir'] ?? '',
				'error_code'    => $result->get_error_code(),
				'error_message' => $result->get_error_message(),
			];
		}

		return $result;
	}

	/**
	 * Store information about a plugin before it gets deleted.
	 * Called from action `deleted_plugin` that is fired just before the plugin will be deleted.
	 *
	 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
	 * @return void
	 */
	public function on_action_delete_plugin( $plugin_file ) {
		$this->plugins_data[ $plugin_file ] = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, true, false );
	}

	/**
	 * Log plugin deletion.
	 * Called from action `deleted_plugin` that is fired just after a plugin has been deleted.
	 *
	 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
	 * @param bool   $deleted     Whether the plugin deletion was successful.
	 * @return void
	 */
	public function on_action_deleted_plugin( $plugin_file, $deleted ) {
		if ( ! $deleted ) {
			return;
		}

		if ( empty( $this->plugins_data[ $plugin_file ] ) ) {
			return;
		}

		$plugin_data = $this->plugins_data[ $plugin_file ];

		$context = array(
			'plugin'             => $plugin_file,
			'plugin_name'        => $plugin_data['Name'],
			'plugin_title'       => $plugin_data['Title'],
			'plugin_description' => $plugin_data['Description'],
			'plugin_author'      => $plugin_data['Author'],
			'plugin_version'     => $plugin_data['Version'],
			'plugin_url'         => $plugin_data['PluginURI'],
		);

		// Deleting the plugin files removes the plugin from every site in
		// the network, so this is a network-level event on multisite.
		$context = $this->mark_as_network_scoped( $context );

		$this->info_message(
			'plugin_deleted',
			$context
		);
	}

	/**
	 * Detect when a plugin is enable or disabled to be auto updated.
	 * This can be changed from the plugins-page, either from a GET request to
	 * the plugins-page or via an AJAX call.
	 *
	 * The result of the action is stored in
	 * site_option 'auto_update_plugins'.
	 * Check the value of that option after the option is updated.
	 */
	public function handle_auto_update_change() {
		$option = 'auto_update_plugins';

		add_action(
			"update_option_{$option}",
			// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			function ( $old_value, $value, $option ) {
				/**
				 * Option contains array with plugin that are set to be auto updated.
				 * Example:
				 * Array
				 *   (
				 *       [1] => query-monitor/query-monitor.php
				 *       [2] => akismet/akismet.php
				 *       [3] => wp-crontrol/wp-crontrol.php
				 *       [4] => redirection/redirection.php
				 *   )
				 *
				 * $_GET when opening single item enable/disable auto update link in plugin list in new window
				 *   Array
				 *   (
				 *       [action] => disable-auto-update | enable-auto-update
				 *       [plugin] => akismet/akismet.php
				 *   )
				 *
				 *
				 * $_POST from ajax call when clicking single item enable/disable link in plugin list
				 *    [action] => toggle-auto-updates
				 *    [state] => disable | enable
				 *    [type] => plugin
				 *    [asset] => redirection/redirection.php
				 *
				 *
				 * $_POST when selecting multiple plugins and choosing Enable auto updates or Disable auto updates
				 *     [action] => enable-auto-update-selected | disable-auto-update-selected
				 *     [checked] => Array
				 *         (
				 *             [0] => query-monitor/query-monitor.php
				 *             [1] => redirection/redirection.php
				 *         )
				 */

				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) );
				if ( ! $action ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$action = sanitize_text_field( wp_unslash( $_POST['action'] ?? '' ) );
				}

				// Bail if doing ajax and
				// - action is not toggle-auto-updates.
				// - type is not plugin.
				if ( wp_doing_ajax() ) {
					if ( $action !== 'toggle-auto-updates' ) {
						return;
					}

					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) );
					if ( $type !== 'plugin' ) {
						return;
					}
				}

				// Bail if screen and not plugin screen.
				$current_screen = get_current_screen();
				if ( is_a( $current_screen, 'WP_Screen' ) && ( $current_screen->base !== 'plugins' ) ) {
					return;
				}

				// Enable or disable, string "enable" or "disable".
				$enableOrDisable = null;

				// Plugin slugs that actions are performed against.
				$plugins = array();

				if ( in_array( $action, array( 'enable-auto-update', 'disable-auto-update' ), true ) ) {
					// Opening single item enable/disable auto update link in plugin list in new window.
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$plugin = sanitize_text_field( wp_unslash( $_GET['plugin'] ?? '' ) );

					if ( $plugin ) {
						$plugins[] = sanitize_text_field( urldecode( $plugin ) );
					}

					if ( $action === 'enable-auto-update' ) {
						$enableOrDisable = 'enable';
					} elseif ( $action === 'disable-auto-update' ) {
						$enableOrDisable = 'disable';
					}
				} elseif ( $action === 'toggle-auto-updates' ) {
					// Ajax post call when clicking single item enable/disable link in plugin list.
					// *    [action] => toggle-auto-updates
					// *    [state] => disable | enable
					// *    [type] => plugin
					// *    [asset] => redirection/redirection.php.
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$state = sanitize_text_field( wp_unslash( $_POST['state'] ?? '' ) );
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					$asset = sanitize_text_field( wp_unslash( $_POST['asset'] ?? '' ) );

					if ( $state === 'enable' ) {
						$enableOrDisable = 'enable';
					} elseif ( $state === 'disable' ) {
						$enableOrDisable = 'disable';
					}

					if ( $asset ) {
						$plugins[] = sanitize_text_field( urldecode( $asset ) );
					}
				} elseif ( in_array( $action, array( 'enable-auto-update-selected', 'disable-auto-update-selected' ), true ) ) {
					// $_POST when checking multiple plugins and choosing Enable auto updates or Disable auto updates.
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$checked = wp_unslash( $_POST['checked'] ?? null );
					if ( $checked ) {
						$plugins = (array) $checked;
					}

					if ( $action === 'enable-auto-update-selected' ) {
						$enableOrDisable = 'enable';
					} elseif ( $action === 'disable-auto-update-selected' ) {
						$enableOrDisable = 'disable';
					}
				}

				// Now we have:
				// - an array of plugin slugs in $plugins.
				// - if plugin auto updates is to be enabled or disabled din $enableOrDisable.

				// Bail if required values not set.
				if ( ! $plugins || ! $enableOrDisable ) {
					return;
				}

				// Finally log each plugin.
				foreach ( $plugins as $onePluginSlug ) {
					$this->logPluginAutoUpdateEnableOrDisable( $onePluginSlug, $enableOrDisable );
				}
			},
			10,
			3
		);
	}

	/**
	 * Log plugin that is enable or disabled for auto updates.
	 *
	 * @param string $onePluginSlug slug of plugin, i.e. "hello-dolly/hello.php".
	 * @param string $enableOrDisable String "enable" or "disable".
	 */
	public function logPluginAutoUpdateEnableOrDisable( $onePluginSlug, $enableOrDisable ) {
		$pluginFile = WP_PLUGIN_DIR . '/' . $onePluginSlug;
		$pluginData = get_plugin_data( $pluginFile, true, false );

		$context = array(
			'plugin_slug'    => $onePluginSlug,
			'plugin_name'    => $pluginData['Name'] ?? null,
			'plugin_version' => $pluginData['Version'] ?? null,
		);

		// Auto update settings are stored in a site option shared by the
		// whole network, so the change is network-level on multisite.
		$context = $this->mark_as_network_scoped( $context );

		if ( $enableOrDisable === 'enable' ) {
			$this->info_message( 'plugin_auto_updates_enabled', $context );
		} elseif ( $enableOrDisable === 'disable' ) {
			$this->info_message( 'plugin_auto_updates_disabled', $context );
		}
	}

	/**
	 * Detect when a plugin is deactivated due to an error, like if the plugin file has been deleted.
	 *
	 * @param string $translation Translation.
	 * @param string $text Text.
	 * @param string $domain Domain.
	 */
	public function on_gettext_detect_plugin_error_deactivation_reason( $translation, $text, $domain ) {
		global $pagenow;

		// We only act on page plugins.php.
		if ( ! isset( $pagenow ) || $pagenow !== 'plugins.php' ) {
			return $translation;
		}

		// We only act if the untranslated text is among the following ones
		// (Literally these, no translation).
		$untranslated_texts = array(
			'Plugin file does not exist.',
			'Invalid plugin path.',
			'The plugin does not have a valid header.',
		);

		if ( ! in_array( $text, $untranslated_texts, true ) ) {
			return $translation;
		}

		// Text was among our wanted texts.
		switch ( $text ) {
			case 'Plugin file does not exist.':
				$this->latest_plugin_deactivation_because_of_error_reason[] = 'file_does_not_exist';
				break;
			case 'Invalid plugin path.':
				$this->latest_plugin_deactivation_because_of_error_reason[] = 'invalid_path';
				break;
			case 'The plugin does not have a valid header.':
				$this->latest_plugin_deactivation_because_of_error_reason[] = 'no_valid_header';
				break;
		}

		return $translation;
	}

	/**
	 * There is no way to use a filter and detect a plugin that is disabled because it can't be found or similar error.
	 * we hook into gettext and look for the usage of the error that is returned when this happens.
	 *
	 * A plugin gets deactivated when plugins.php is visited function validate_active_plugins()
	 *      return new WP_Error('plugin_not_found', __('Plugin file does not exist.'));
	 * and if invalid plugin is found then this is outputted
	 *  printf(
	 *  /* translators: 1: plugin file 2: error message
	 *  __( 'The plugin %1$s has been <strong>deactivated</strong> due to an error: %2$s' ),
	 *  '<code>' . esc_html( $plugin_file ) . '</code>',
	 *  $error->get_error_message() );
	 *
	 * @param string $translation Translation.
	 * @param string $text Text.
	 * @param string $domain Domain.
	 */
	public function on_gettext( $translation, $text, $domain ) {

		global $pagenow;

		// We only act on page plugins.php.
		if ( ! isset( $pagenow ) || $pagenow !== 'plugins.php' ) {
			return $translation;
		}

		// We only act if the untranslated text is among the following ones
		// (Literally these, no translation).
		$untranslated_texts = array(
			// This string is called later than the above.
			'The plugin %1$s has been <strong>deactivated</strong> due to an error: %2$s',
		);

		if ( ! in_array( $text, $untranslated_texts, true ) ) {
			return $translation;
		}

		// Directly after the string is translated 'esc_html' is called with the plugin name.
		// This is one of the few ways we can get the name of the plugin.
		// The esc_html filter is used pretty much but we make sure we only do our.
		// stuff the first time it's called (directly after the gettet for the plugin disabled-error..).
		$logger_instance = $this;

		add_filter(
			'esc_html',
			function ( $safe_text, $text ) use ( $logger_instance ) {
				static $is_called = false;

				if ( $is_called === false ) {
					$is_called = true;

					$deactivation_reason = array_shift( $logger_instance->latest_plugin_deactivation_because_of_error_reason );

					// We don't know what plugin that was that got this error and currently there does not seem to be a way to determine that.
					// So that's why we use such generic log messages.
					$logger_instance->warning_message(
						'plugin_disabled_because_error',
						array(
							'_initiator'          => Log_Initiators::WORDPRESS,
							'plugin_slug'         => $text,
							'deactivation_reason' => $deactivation_reason,
						)
					);
				}

				return $safe_text;
			},
			10,
			2
		);

		return $translation;
	}

	/**
	 * Show readme from github in a modal win
	 */
	public function ajax_GetGitHubPluginInfo() {

		check_admin_referer( 'simple-history-github-plugin-info' );

		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( "You don't have access to this page.", 'simple-history' ) );
		}

		$repo = isset( $_GET['repo'] ) ? (string) sanitize_text_field( wp_unslash( $_GET['repo'] ) ) : '';

		if ( $repo === '' ) {
			wp_die( esc_html__( 'Could not find GitHub repository.', 'simple-history' ) );
		}

		$repo_parts = explode( '/', rtrim( $repo, '/' ) );
		if ( count( $repo_parts ) !== 5 ) {
			wp_die( esc_html__( 'Could not find GitHub repository.', 'simple-history' ) );
		}

		$repo_username = $repo_parts[3];
		$repo_repo     = $repo_parts[4];

		// https://developer.github.com/v3/repos/contents/.
		// https://api.github.com/repos/<username>/<repo>/readme.
		$api_url = sprintf(
			'https://api.github.com/repos/%1$s/%2$s/readme',
			rawurlencode( $repo_username ),
			rawurlencode( $repo_repo ) 
		);

		// Get file. Use accept-header to get file as HTML instead of JSON.
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get
		$response = wp_remote_get(
			$api_url,
			array(
				'headers' => array(
					'accept' => 'application/vnd.github.VERSION.html',
				),
			)
		);

		$response_body = wp_remote_retrieve_body( $response );

		$repo_info = '<p>' . sprintf(
			// translators: %1$s is a link to the repo, %2$s is the repo name.
			__( 'Viewing <code>readme</code> from repository <code><a target="_blank" href="%1$s">%2$s</a></code>.', 'simple-history' ),
			esc_url( $repo ),
			esc_html( $repo )
		) . '</p>';

		$github_markdown_css_path = SIMPLE_HISTORY_PATH . '/css/github-markdown.css';

		$escaped_response_body = wp_kses(
			$response_body,
			array(
				'p'    => array(),
				'div'  => array(),
				'h1'   => array(),
				'h2'   => array(),
				'h3'   => array(),
				'code' => array(),
				'a'    => array(
					'href' => array(),
				),
				'img'  => array(
					'src' => array(),
				),
				'ul'   => array(),
				'li'   => array(),
			)
		);

		printf(
			'
				<!doctype html>
				<style>
					body {
						font-family: sans-serif;
						font-size: 16px;
					}
					.repo-info {
						padding: 1.25em 1em;
						background: #fafafa;
						line-height: 1;
					}
					.repo-info p {
						margin: 0;
					}
					    .markdown-body {
				        min-width: 200px;
				        max-width: 790px;
				        margin: 0 auto;
				        padding: 30px;
				    }

					@import url("%3$s");

				</style>

				<base href="%4$s/raw/master/">
				<base target="_blank">

				<header class="repo-info">
					%1$s
				</header>

				<div class="markdown-body readme-contents">
					%2$s
				</div>
			',
			$repo_info, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$escaped_response_body, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_url( $github_markdown_css_path ), // 3
			esc_url( $repo ) // 4
		);

		exit;
	}

	/**
	 * Saves info about all installed plugins to an option.
	 * When we are done logging then we remove the option.
	 * Fired from filter `upgrader_pre_install`.
	 *
	 * @param bool|\WP_Error $bool_or_error Default null.
	 * @param array          $hook_extra Default null.
	 */
	public function save_versions_before_update( $bool_or_error = null, $hook_extra = null ) {
		update_option(
			$this->get_slug() . '_plugin_info_before_update',
			Helpers::json_encode( get_plugins() ),
			false
		);

		return $bool_or_error;
	}

	/**
	 * Called when plugins is updated or installed
	 * Called from class-wp-upgrader.php
	 *
	 * @param \Plugin_Upgrader $plugin_upgrader_instance Plugin_Upgrader instance. In other contexts, $this, might
	 *                                                  be a Theme_Upgrader or Core_Upgrade instance.
	 * @param array            $arr_data                 Array of bulk item update data.
	 */
	public function on_upgrader_process_complete( $plugin_upgrader_instance, $arr_data ) {
		// Bail if not plugin update data.
		if ( ! isset( $arr_data['type'] ) || $arr_data['type'] !== 'plugin' ) {
			return;
		}

		$this->on_upgrader_process_complete_log_single_plugin_install( $plugin_upgrader_instance, $arr_data );
		$this->on_upgrader_process_complete_log_single_plugin_update( $plugin_upgrader_instance, $arr_data );
		$this->on_upgrader_process_complete_log_bulk_plugin_update( $plugin_upgrader_instance, $arr_data );
	}

	/**
	 * Log single, non bulk, plugin update or update failure.
	 * Not sure when this happens anymore, I always get bulk results, no matter where I
	 * update from.
	 *
	 * @param \Plugin_Upgrader $plugin_upgrader_instance Plugin_Upgrader instance.
	 * @param array            $arr_data                 Array of bulk item update data.
	 */
	protected function on_upgrader_process_complete_log_single_plugin_update( $plugin_upgrader_instance, $arr_data ) {
		// Bail if not single plugin non bulk update.
		if ( ! isset( $arr_data['action'] ) || $arr_data['action'] !== 'update' || $plugin_upgrader_instance->bulk ) {
			return;
		}

		// No plugin info in instance, so get it ourself.
		$plugin_data = [];
		if ( file_exists( WP_PLUGIN_DIR . '/' . $arr_data['plugin'] ) ) {
			$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $arr_data['plugin'], true, false );
		}

		// Fall back to pre-update stored data when get_plugin_data() returns empty Name.
		// Custom updaters (like Code Profiler Pro) may not have the file in place yet.
		$plugins_before_update = json_decode( get_option( $this->get_slug() . '_plugin_info_before_update', false ), true );
		if ( empty( $plugin_data['Name'] ) && is_array( $plugins_before_update ) && isset( $plugins_before_update[ $arr_data['plugin'] ] ) ) {
			$plugin_data = $plugins_before_update[ $arr_data['plugin'] ];
		}

		// autoptimize/autoptimize.php.
		$plugin_slug = dirname( $arr_data['plugin'] );

		$context = [
			'plugin_slug'        => $plugin_slug,
			'request'            => Helpers::json_encode( $_REQUEST ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'plugin_name'        => $plugin_data['Name'] ?? '',
			'plugin_title'       => $plugin_data['Title'] ?? '',
			'plugin_description' => $plugin_data['Description'] ?? '',
			'plugin_author'      => $plugin_data['Author'] ?? '',
			'plugin_version'     => $plugin_data['Version'] ?? '',
			'plugin_url'         => $plugin_data['PluginURI'] ?? '',
			'plugin_was_active'  => is_plugin_active( $arr_data['plugin'] ) ? '1' : '0',
		];

		// Add Update URI if it is set. Available since WP 5.8.
		if ( isset( $plugin_data['UpdateURI'] ) ) {
			$context['plugin_update_uri'] = $plugin_data['UpdateURI'];
		}

		// update status for plugins are in response
		// plugin folder + index file = key
		// use transient to get url and package.
		$update_plugins = get_site_transient( 'update_plugins' );
		if ( $update_plugins && isset( $update_plugins->response[ $arr_data['plugin'] ] ) ) {
			$plugin_update_info = $update_plugins->response[ $arr_data['plugin'] ];

			// autoptimize/autoptimize.php.
			if ( isset( $plugin_update_info->plugin ) ) {
				$context['plugin_update_info_plugin'] = $plugin_update_info->plugin;
			}

			// https://downloads.wordpress.org/plugin/autoptimize.1.9.1.zip.
			if ( isset( $plugin_update_info->package ) ) {
				$context['plugin_update_info_package'] = $this->get_package_url_without_secrets( $plugin_update_info->package );
			}

			// Upgrade notice from WordPress.org, e.g. "Version X contains security fixes...".
			if ( ! empty( $plugin_update_info->upgrade_notice ) ) {
				$context['plugin_upgrade_notice'] = $plugin_update_info->upgrade_notice;
			}
		}

		// To get old version we use the pre-update data (already fetched above for name fallback).
		if ( is_array( $plugins_before_update ) && isset( $plugins_before_update[ $arr_data['plugin'] ] ) ) {
			$context['plugin_prev_version'] = $plugins_before_update[ $arr_data['plugin'] ]['Version'];
		}

		// Add update type context (forced_security, user_enabled, manual).
		$context = $this->add_update_type_context( $context, $arr_data['plugin'], $update_plugins );

		// Updating replaces the plugin files, which every site in the
		// network runs, so this is a network-level event on multisite.
		$context = $this->mark_as_network_scoped( $context );

		if ( is_a( $plugin_upgrader_instance->skin->result, 'WP_Error' ) ) {
			// Add errors
			// Errors is in original wp admin language.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$context['error_messages'] = json_encode( $plugin_upgrader_instance->skin->result->errors );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$context['error_data'] = json_encode( $plugin_upgrader_instance->skin->result->error_data );
			$context               = $this->add_first_error_context( $context, $plugin_upgrader_instance->skin->result );

			// Add rollback context if rollback will occur.
			$context = $this->add_rollback_context( $context, $arr_data['plugin'] );

			$this->warning_message(
				'plugin_update_failed',
				$context
			);
		} elseif ( ( $context['plugin_update_type'] ?? '' ) === 'forced_security' ) {
			// Use notice level for forced security updates (WordPress.org override).
			$this->notice_message(
				'plugin_updated',
				$context
			);

			$this->remember_logged_update( $arr_data['plugin'], $context );
		} else {
			$this->info_message(
				'plugin_updated',
				$context
			);

			$this->remember_logged_update( $arr_data['plugin'], $context );
		}
	}

	/**
	 * Log bulk plugin update.
	 *
	 * @param \Plugin_Upgrader $plugin_upgrader_instance Plugin_Upgrader instance.
	 * @param array            $arr_data {
	 *     Array of bulk item update data.
	 *
	 *     @type string $action       Type of action. Default 'update'.
	 *     @type string $type         Type of update process. Accepts 'plugin', 'theme', 'translation', or 'core'.
	 *     @type bool   $bulk         Whether the update process is a bulk update. Default true.
	 *     @type array  $plugins      Array of the basename paths of the plugins' main files.
	 *     @type array  $themes       The theme slugs.
	 *     @type array  $translations {
	 *         Array of translations update data.
	 *
	 *         @type string $language The locale the translation is for.
	 *         @type string $type     Type of translation. Accepts 'plugin', 'theme', or 'core'.
	 *         @type string $slug     Text domain the translation is for. The slug of a theme/plugin or
	 *                                'default' for core translations.
	 *         @type string $version  The version of a theme, plugin, or core.
	 *     }
	 * }
	 */
	protected function on_upgrader_process_complete_log_bulk_plugin_update( $plugin_upgrader_instance, $arr_data ) {
		// Bail if not bulk plugin update.
		if ( ! isset( $arr_data['bulk'] ) || ! $arr_data['bulk'] || ! isset( $arr_data['action'] ) || $arr_data['action'] !== 'update' ) {
			return;
		}

		$plugins_updated       = isset( $arr_data['plugins'] ) ? (array) $arr_data['plugins'] : [];
		$plugins_before_update = json_decode( get_option( $this->get_slug() . '_plugin_info_before_update', false ), true );

		/** @var string $plugin_main_file_path Plugin folder and main file, i.e. classic-widgets/classic-widgets.php */
		foreach ( $plugins_updated as $plugin_main_file_path ) {
			$plugin_data = [];
			if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_main_file_path ) ) {
				$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_main_file_path, true, false );
			}

			// Fall back to pre-update stored data when get_plugin_data() returns empty Name.
			// Custom updaters (like Code Profiler Pro) may not have the file in place yet.
			if ( empty( $plugin_data['Name'] ) && is_array( $plugins_before_update ) && isset( $plugins_before_update[ $plugin_main_file_path ] ) ) {
				$plugin_data = $plugins_before_update[ $plugin_main_file_path ];
			}

			$plugin_slug = dirname( $plugin_main_file_path );

			$context = [
				'plugin_main_file_path' => $plugin_main_file_path,
				'plugin_slug'           => $plugin_slug,
				'plugin_name'           => $plugin_data['Name'] ?? '',
				'plugin_title'          => $plugin_data['Title'] ?? '',
				'plugin_description'    => $plugin_data['Description'] ?? '',
				'plugin_author'         => $plugin_data['Author'] ?? '',
				'plugin_version'        => $plugin_data['Version'] ?? '',
				'plugin_url'            => $plugin_data['PluginURI'] ?? '',
				'plugin_was_active'     => is_plugin_active( $plugin_main_file_path ) ? '1' : '0',
			];

			// Add Update URI if it is set. Available since WP 5.8.
			if ( isset( $plugin_data['UpdateURI'] ) ) {
				$context['plugin_update_uri'] = $plugin_data['UpdateURI'];
			}

			// Get url and package.
			$update_plugins = get_site_transient( 'update_plugins' );
			if ( $update_plugins && isset( $update_plugins->response[ $plugin_main_file_path ] ) ) {
				// phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoEmptyLineBefore
				/*
				$update_plugins[plugin_path/slug]:
				{
					"id": "8986",
					"slug": "autoptimize",
					"plugin": "autoptimize/autoptimize.php",
					"new_version": "1.9.1",
					"url": "https://wordpress.org/plugins/autoptimize/",
					"package": "https://downloads.wordpress.org/plugin/autoptimize.1.9.1.zip"
				}
				*/

				$plugin_update_info = $update_plugins->response[ $plugin_main_file_path ];

				// autoptimize/autoptimize.php.
				if ( isset( $plugin_update_info->plugin ) ) {
					$context['plugin_update_info_plugin'] = $plugin_update_info->plugin;
				}

				// https://downloads.wordpress.org/plugin/autoptimize.1.9.1.zip.
				if ( isset( $plugin_update_info->package ) ) {
					$context['plugin_update_info_package'] = $this->get_package_url_without_secrets( $plugin_update_info->package );
				}

				// Upgrade notice from WordPress.org, e.g. "Version X contains security fixes...".
				if ( ! empty( $plugin_update_info->upgrade_notice ) ) {
					$context['plugin_upgrade_notice'] = $plugin_update_info->upgrade_notice;
				}
			}

			// To get old version we use the pre-update data (already fetched above for name fallback).
			if ( is_array( $plugins_before_update ) && isset( $plugins_before_update[ $plugin_main_file_path ] ) ) {
				$context['plugin_prev_version'] = $plugins_before_update[ $plugin_main_file_path ]['Version'];
			}

			// Add update type context (forced_security, user_enabled, manual).
			$context = $this->add_update_type_context( $context, $plugin_main_file_path, $update_plugins );

			// Updating replaces the plugin files, which every site in the
			// network runs, so this is a network-level event on multisite.
			$context = $this->mark_as_network_scoped( $context );

			$package_result = $this->package_results[ $plugin_main_file_path ]['result'] ?? null;
			$plugin_errors  = $package_result->errors ?? [];
			$download       = $this->update_downloads[ $plugin_main_file_path ] ?? null;

			unset( $this->update_downloads[ $plugin_main_file_path ] );

			// bulk_upgrade() fires upgrader_process_complete for every plugin it was given,
			// including the ones it never installed. When its loop ran (update_count is set
			// there) a plugin without an install result was either skipped as up to date
			// or failed before install, at download or unzip (issue 420).
			// Updaters that fire the action themselves keep the old behaviour.
			$bulk_loop_ran = ! empty( $plugin_upgrader_instance->update_count );

			if ( $bulk_loop_ran && ! isset( $this->package_results[ $plugin_main_file_path ] ) ) {
				// The AJAX skin collects errors for its one plugin, so they are this plugin's.
				$skin_is_for_one = count( $plugins_updated ) === 1;
				$skin_has_errors = $skin_is_for_one
					&& $plugin_upgrader_instance->skin instanceof \WP_Ajax_Upgrader_Skin
					&& $plugin_upgrader_instance->skin->get_errors()->has_errors();

				// Neither downloaded nor any error: skipped because already up to date.
				if ( ! $download && ! $skin_has_errors ) {
					continue;
				}

				// The stored versions are from an earlier update, since upgrader_pre_install never fired.
				unset( $context['plugin_prev_version'] );

				if ( $download ) {
					$context = $this->add_update_download_context( $context, $download );
				}

				$error = $this->get_error_from_upgrader_skin( $plugin_upgrader_instance, $skin_is_for_one );

				$context['plugin_errors'] = $error->errors;
				$context                  = $this->add_first_error_context( $context, $error );

				$this->warning_message(
					'plugin_bulk_updated_failed',
					$context
				);

				continue;
			}

			if ( count( $plugin_errors ) > 0 ) {
				$context['plugin_errors'] = $plugin_errors;
				$context                  = $this->add_first_error_context( $context, $package_result );

				// Add rollback context if rollback will occur.
				$context = $this->add_rollback_context( $context, $plugin_main_file_path );

				$this->warning_message(
					'plugin_bulk_updated_failed',
					$context
				);
			} elseif ( ( $context['plugin_update_type'] ?? '' ) === 'forced_security' ) {
				// Use notice level for forced security updates (WordPress.org override).
				$this->notice_message(
					'plugin_bulk_updated',
					$context
				);

				$this->remember_logged_update( $plugin_main_file_path, $context );
			} else {
				$this->info_message(
					'plugin_bulk_updated',
					$context
				);

				$this->remember_logged_update( $plugin_main_file_path, $context );
			}
		}
	}

	/**
	 * Log single, non bulk, plugin install or install failure.
	 *
	 * @param \Plugin_Upgrader $plugin_upgrader_instance Plugin_Upgrader instance.
	 * @param array            $arr_data                 Array of bulk item update data.
	 */
	protected function on_upgrader_process_complete_log_single_plugin_install( $plugin_upgrader_instance, $arr_data ) {
		// Bail if not single plugin install data.
		if ( ! isset( $arr_data['action'] ) || $arr_data['action'] !== 'install' || $plugin_upgrader_instance->bulk ) {
			return;
		}

		$upgrader_skin_options = isset( $plugin_upgrader_instance->skin->options ) && is_array( $plugin_upgrader_instance->skin->options ) ? $plugin_upgrader_instance->skin->options : array();
		$upgrader_skin_result  = isset( $plugin_upgrader_instance->skin->result ) && is_array( $plugin_upgrader_instance->skin->result ) ? $plugin_upgrader_instance->skin->result : array();
		$new_plugin_data       = $plugin_upgrader_instance->new_plugin_data ?? array();
		$plugin_slug           = $upgrader_skin_result['destination_name'] ?? '';

		$context = [
			'plugin_slug'         => $plugin_slug,
			'plugin_name'         => $new_plugin_data['Name'] ?? '',
			'plugin_url'          => $new_plugin_data['PluginURI'] ?? '',
			'plugin_version'      => $new_plugin_data['Version'] ?? '',
			'plugin_author'       => $new_plugin_data['Author'] ?? '',
			'plugin_requires_wp'  => $new_plugin_data['RequiresWP'] ?? '',
			'plugin_requires_php' => $new_plugin_data['RequiresPHP'] ?? '',
		];

		// Add Update URI if it is set. Available since WP 5.8.
		if ( isset( $new_plugin_data['UpdateURI'] ) ) {
			$context['plugin_update_uri'] = $new_plugin_data['UpdateURI'];
		}

		/*
		Detect install plugin from wordpress.org
			- options[type] = "web"
			- options[api] contains all we need

		Detect install from upload ZIP
			- options[type] = "upload"

		Also: plugins hosted at GitHub have a de-facto standard field of "GitHub Plugin URI"
		*/
		$install_source = 'web';
		if ( isset( $upgrader_skin_options['type'] ) ) {
			$install_source = (string) $upgrader_skin_options['type'];
		}

		$context['plugin_install_source'] = $install_source;

		// If uploaded plugin store name of ZIP.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $install_source === 'upload' && isset( $_FILES['pluginzip']['name'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$plugin_upload_name            = sanitize_text_field( $_FILES['pluginzip']['name'] );
			$context['plugin_upload_name'] = $plugin_upload_name;
		}

		// Installing puts plugin files on disk for the whole network, so
		// this is a network-level event on multisite. Covers the replace
		// variants (updated/downgraded/reinstalled) logged further down too.
		$context = $this->mark_as_network_scoped( $context );

		if ( is_a( $plugin_upgrader_instance->skin->result, 'WP_Error' ) ) {
			// Add errors
			// Errors is in original wp admin language.
			$context['error_messages'] = Helpers::json_encode( $plugin_upgrader_instance->skin->result->errors );
			$context['error_data']     = Helpers::json_encode( $plugin_upgrader_instance->skin->result->error_data );
			$context                   = $this->add_first_error_context( $context, $plugin_upgrader_instance->skin->result );

			$this->info_message(
				'plugin_installed_failed',
				$context
			);
		} else {
			// Plugin was successfully installed
			// Try to grab more info from the readme
			// Would be nice to grab a screenshot, but that is difficult since they often are stored remotely.
			$plugin_destination = $plugin_upgrader_instance->result['destination'] ?? null;

			if ( $plugin_destination ) {
				$plugin_info = $plugin_upgrader_instance->plugin_info();

				$plugin_data = array();
				if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_info ) ) {
					$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_info, true, false );
				}

				$context['plugin_name']        = $plugin_data['Name'] ?? '';
				$context['plugin_description'] = $plugin_data['Description'] ?? '';
				$context['plugin_url']         = $plugin_data['PluginURI'] ?? '';
				$context['plugin_version']     = $plugin_data['Version'] ?? '';
				$context['plugin_author']      = $plugin_data['AuthorName'] ?? '';

				if ( ! empty( $plugin_data['GitHub Plugin URI'] ) ) {
					$context['plugin_github_url'] = $plugin_data['GitHub Plugin URI']; // @phpstan-ignore-line offsetAccess.notFound
				}

				// Uploading a zip of a plugin that is already installed ("Replace
				// current with uploaded") also arrives here, as an install with
				// overwrite. The version snapshot taken on upgrader_pre_install
				// tells the two apart: a plugin present before was replaced, and
				// the two versions say whether that was an update, a downgrade or
				// a reinstall of the same version.
				$plugins_before_update = json_decode( get_option( $this->get_slug() . '_plugin_info_before_update', false ), true );

				if ( is_array( $plugins_before_update ) && isset( $plugins_before_update[ $plugin_info ] ) ) {
					$context['plugin_main_file_path'] = $plugin_info;

					$prev_version = $plugins_before_update[ $plugin_info ]['Version'] ?? '';

					if ( $prev_version !== '' ) {
						$context['plugin_prev_version'] = $prev_version;
					}

					$this->info_message(
						$this->get_replace_message_key( 'plugin', $prev_version, $context['plugin_version'] ),
						$context
					);

					return;
				}
			}

			$this->info_message(
				'plugin_installed',
				$context
			);
		}
	}

	/**
	 * Pick the message key for a plugin replaced by an uploaded zip.
	 *
	 * @param string $prefix       Message key prefix, e.g. 'plugin'.
	 * @param string $prev_version Version before the upload, or empty if unknown.
	 * @param string $new_version  Version after the upload, or empty if unknown.
	 * @return string One of "{$prefix}_updated", "{$prefix}_downgraded" or "{$prefix}_reinstalled".
	 */
	public static function get_replace_message_key( $prefix, $prev_version, $new_version ) {
		// Without both versions there is nothing to compare; an update is the
		// most likely reason to replace a plugin, so that is the default.
		if ( $prev_version === '' || $new_version === '' ) {
			return "{$prefix}_updated";
		}

		$comparison = version_compare( $new_version, $prev_version );

		if ( $comparison < 0 ) {
			return "{$prefix}_downgraded";
		}

		if ( $comparison === 0 ) {
			return "{$prefix}_reinstalled";
		}

		return "{$prefix}_updated";
	}

	/**
	 * Log plugin updates that were rolled back.
	 *
	 * WordPress 6.3+ has automatic rollback for plugin updates that cause fatal errors.
	 * The upgrader_process_complete hook fires BEFORE the health check, so we need
	 * to hook into automatic_updates_complete to detect rollbacks that happen AFTER.
	 *
	 * Timeline of a failed update with rollback:
	 * 1. Plugin files updated to new version
	 * 2. upgrader_process_complete fires → Simple History logs "Updated to X.X.X"
	 * 3. WordPress performs loopback health check
	 * 4. Health check fails (fatal error detected)
	 * 5. WordPress restores from temp backup (rollback)
	 * 6. automatic_updates_complete fires → This method logs the rollback
	 *
	 * WordPress uses these error codes for rollbacks (defined in class-wp-automatic-updater.php):
	 * - plugin_update_fatal_error_rollback_successful: Update caused fatal, rollback succeeded
	 * - plugin_update_fatal_error_rollback_failed: Update caused fatal, rollback also failed
	 *
	 * @see wp-admin/includes/class-wp-automatic-updater.php lines 566-619 for rollback code.
	 *
	 * @param array $update_results Results of all update attempts.
	 */
	public function on_automatic_updates_complete( $update_results ) {
		if ( empty( $update_results['plugin'] ) ) {
			return;
		}

		$rollback_error_codes = [
			'plugin_update_fatal_error_rollback_successful',
			'plugin_update_fatal_error_rollback_failed',
		];

		foreach ( $update_results['plugin'] as $update ) {
			if ( ! is_wp_error( $update->result ) ) {
				continue;
			}

			$error_code = $update->result->get_error_code();

			if ( ! in_array( $error_code, $rollback_error_codes, true ) ) {
				continue;
			}

			$plugin_file         = $update->item->plugin ?? '';
			$rollback_successful = ( $error_code === 'plugin_update_fatal_error_rollback_successful' );
			$logged_update       = $this->logged_updates[ $plugin_file ] ?? [];

			// After a successful rollback the files on disk are the previous version again.
			// After a failed one they can be the new version or partly removed, so prefer
			// what was known before the update.
			$plugin_data = [];

			if ( $plugin_file && file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
				$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, true, false );
			}

			$plugins_before_update = json_decode( (string) get_option( $this->get_slug() . '_plugin_info_before_update', '' ), true );
			$plugin_before_update  = is_array( $plugins_before_update ) ? ( $plugins_before_update[ $plugin_file ] ?? [] ) : [];

			$prev_version = $logged_update['prev_version'] ?? '';

			if ( $prev_version === '' ) {
				$prev_version = $plugin_before_update['Version'] ?? '';
			}

			if ( $prev_version === '' && $rollback_successful ) {
				$prev_version = $plugin_data['Version'] ?? '';
			}

			$plugin_name = $logged_update['plugin_name'] ?? '';

			if ( $plugin_name === '' && $rollback_successful ) {
				$plugin_name = $plugin_data['Name'] ?? '';
			}

			if ( $plugin_name === '' ) {
				$plugin_name = $plugin_before_update['Name'] ?? '';
			}

			if ( $plugin_name === '' ) {
				$plugin_name = $update->item->slug ?? $plugin_file;
			}

			$context = [
				'plugin_slug'         => dirname( $plugin_file ),
				'plugin_name'         => $plugin_name,
				'plugin_prev_version' => $prev_version,
				'plugin_version'      => $update->item->new_version ?? '',
				'rollback_successful' => $rollback_successful ? '1' : '0',
				'error_message'       => $update->result->get_error_message(),
			];

			// The first error only says that the update "contained a fatal error". WordPress
			// adds the actual reason under its own code: the PHP fatal error, or the loopback
			// request failure when the site could not reach itself to run the check.
			$error_reason = $update->result->get_error_message( 'plugin_update_fatal_error' );

			if ( $error_reason !== '' ) {
				$context['error_reason'] = $error_reason;
			}

			// Keep every error, for example why restoring the backup failed.
			$context['error_messages'] = Helpers::json_encode( $update->result->errors );

			if ( ! empty( $update->result->error_data ) ) {
				$context['error_data'] = Helpers::json_encode( $update->result->error_data );
			}

			if ( ! empty( $logged_update['event_id'] ) ) {
				$context['update_event_id'] = $logged_update['event_id'];
			}

			// A rollback restores the previous plugin files for every site
			// in the network, so this is a network-level event on multisite.
			$context = $this->mark_as_network_scoped( $context );

			if ( $rollback_successful ) {
				$this->warning_message( 'plugin_update_rolled_back', $context );
			} else {
				$this->error_message( 'plugin_update_rollback_failed', $context );
			}

			// The update event was logged before the health check, as a successful update.
			// Mark it so its details say that the update did not stay.
			if ( ! empty( $logged_update['event_id'] ) ) {
				$this->append_context(
					$logged_update['event_id'],
					[
						'rolled_back'       => $rollback_successful ? '1' : 'failed',
						'rollback_event_id' => $this->last_insert_id,
					],
					$logged_update['contexts_table'] ?? null
				);
			}

			unset( $this->logged_updates[ $plugin_file ] );
		}
	}

	/**
	 * Remember a logged successful plugin update, so that a rollback later in
	 * the same request can find it. See $logged_updates.
	 *
	 * @param string $plugin_file Plugin main file path, like "akismet/akismet.php".
	 * @param array  $context     Context the update event was logged with.
	 */
	private function remember_logged_update( $plugin_file, $context ) {
		if ( empty( $this->last_insert_id ) ) {
			return;
		}

		$this->logged_updates[ $plugin_file ] = [
			'event_id'       => (int) $this->last_insert_id,
			// On multisite the update is a network event, stored in the
			// network tables, so the rollback marker must be written there too.
			'contexts_table' => $this->last_insert_contexts_table,
			'plugin_name'    => (string) ( $context['plugin_name'] ?? '' ),
			'prev_version'   => (string) ( $context['plugin_prev_version'] ?? '' ),
		];
	}

	/**
	 * Plugin is activated
	 * plugin_name is like admin-menu-tree-page-view/index.php
	 *
	 * @param string $plugin_name Plugin name.
	 * @param bool   $network_wide Network wide.
	 */
	public function on_activated_plugin( $plugin_name, $network_wide ) {
		$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_name, true, false );

		$plugin_slug = dirname( $plugin_name );

		$context = array(
			'plugin_name'        => $plugin_data['Name'],
			'plugin_slug'        => $plugin_slug,
			'plugin_title'       => $plugin_data['Title'],
			'plugin_description' => $plugin_data['Description'],
			'plugin_author'      => $plugin_data['Author'],
			'plugin_version'     => $plugin_data['Version'],
			'plugin_url'         => $plugin_data['PluginURI'],
		);

		if ( ! empty( $plugin_data['GitHub Plugin URI'] ) ) {
			$context['plugin_github_url'] = $plugin_data['GitHub Plugin URI']; // @phpstan-ignore-line offsetAccess.notFound
		}

		// Network-wide activations are semantically network-scoped — they
		// affect every site in the network. Tag the event so Logger::log()
		// can route it to the network tables deterministically, instead
		// of falling back to Network-Admin-referer heuristics.
		if ( $network_wide ) {
			$context[ Logger::EVENT_SCOPE_CONTEXT_KEY ] = 'network';
		}

		$this->info_message( 'plugin_activated', $context );
	}

	/**
	 * Plugin is deactivated
	 * plugin_name is like admin-menu-tree-page-view/index.php
	 *
	 * @param string $plugin_name         Plugin name.
	 * @param bool   $network_deactivating Whether the plugin is being
	 *                                    deactivated network-wide. Optional
	 *                                    (legacy callers may not pass it).
	 */
	public function on_deactivated_plugin( $plugin_name, $network_deactivating = false ) {

		$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_name, true, false );
		$plugin_slug = dirname( $plugin_name );

		$context = array(
			'plugin_name'        => $plugin_data['Name'],
			'plugin_slug'        => $plugin_slug,
			'plugin_title'       => $plugin_data['Title'],
			'plugin_description' => $plugin_data['Description'],
			'plugin_author'      => $plugin_data['Author'],
			'plugin_version'     => $plugin_data['Version'],
			'plugin_url'         => $plugin_data['PluginURI'],
		);

		if ( ! empty( $plugin_data['GitHub Plugin URI'] ) ) {
			$context['plugin_github_url'] = $plugin_data['GitHub Plugin URI']; // @phpstan-ignore-line offsetAccess.notFound
		}

		// Mirror the activation side: a network-wide deactivation belongs
		// on the network log.
		if ( $network_deactivating ) {
			$context[ Logger::EVENT_SCOPE_CONTEXT_KEY ] = 'network';
		}

		$this->info_message( 'plugin_deactivated', $context );
	}

	/**
	 * Get output for detailed log section
	 *
	 * @param object $row Log row.
	 */
	public function get_log_row_details_output( $row ) {
		$context     = $row->context;
		$message_key = $context['_message_key'];

		switch ( $message_key ) {
			case 'plugin_installed':
				return $this->get_plugin_installed_details_group( $context );
			case 'plugin_bulk_updated':
			case 'plugin_updated':
			case 'plugin_downgraded':
			case 'plugin_reinstalled':
				return $this->get_plugin_updated_details_group( $context );
			case 'plugin_update_failed':
			case 'plugin_bulk_updated_failed':
				return $this->get_plugin_update_failed_details_group( $context );
			case 'plugin_update_rolled_back':
			case 'plugin_update_rollback_failed':
				return $this->get_plugin_rolled_back_details_group( $context );
			case 'plugin_activated':
			case 'plugin_deactivated':
				return '';
		}

		return '';
	}

	/**
	 * Failure-path events store the underlying error in context: error_code
	 * and error_message on install and update failures logged from 5.37.1 on,
	 * the raw upgrader package_result for rollbacks. Older failure events may
	 * only have error_messages.
	 * Surface a "Show error message" link so users can open the modal and
	 * see what actually went wrong without hunting through the row dropdown.
	 *
	 * @param object $row Log row object.
	 * @return string|false
	 */
	public function event_has_more_details( $row ) {
		$context     = $row->context;
		$message_key = $context['_message_key'] ?? '';

		$failure_message_keys = array(
			'plugin_installed_failed',
			'plugin_update_failed',
			'plugin_bulk_updated_failed',
			'plugin_disabled_because_error',
			'plugin_update_rolled_back',
			'plugin_update_rollback_failed',
		);

		if ( ! in_array( $message_key, $failure_message_keys, true ) ) {
			return false;
		}

		// Rollbacks logged before the reason was stored have only the generic
		// "contained a fatal error" message, so the details would show nothing new.
		$rollback_message_keys = array(
			'plugin_update_rolled_back',
			'plugin_update_rollback_failed',
		);

		if ( in_array( $message_key, $rollback_message_keys, true ) ) {
			if ( empty( $context['error_reason'] ) && ! $this->has_error_entries( $context['error_messages'] ?? null ) ) {
				return false;
			}

			return __( 'Show error message', 'simple-history' );
		}

		// Only show the link when there's actually an error payload to read.
		// Older failure events sometimes lack these keys, in which case the
		// modal wouldn't reveal anything useful.
		// Update and install failures before 5.37.1 stored only error_messages
		// or plugin_errors (issue 400).
		$has_error_payload = ! empty( $context['error_message'] )
			|| ! empty( $context['error_code'] )
			|| $this->has_error_entries( $context['error_messages'] ?? null )
			|| $this->has_error_entries( $context['plugin_errors'] ?? null )
			|| ! empty( $context['package_result_errors'] )
			|| ! empty( $context['deactivation_reason'] );

		if ( ! $has_error_payload ) {
			return false;
		}

		return __( 'Show error message', 'simple-history' );
	}

	/**
	 * Whether a stored error list has entries. The lists are stored as JSON,
	 * so an empty one is the string "[]" and passes a plain empty() check.
	 *
	 * @param mixed $value Context value, JSON string or array.
	 * @return bool
	 */
	private function has_error_entries( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );

			// Not JSON: a plain error string counts as an entry.
			if ( json_last_error() !== JSON_ERROR_NONE ) {
				return $value !== '';
			}

			$value = $decoded;
		}

		return ! empty( $value );
	}

	/**
	 * Get action links for a log row.
	 *
	 * Returns up to two links: a per-plugin link appropriate for the message
	 * (changelog for updates, info thickbox for install/activate/deactivate,
	 * GitHub info for GitHub-hosted plugins) and an "All plugins" overview
	 * link for users who can manage plugins.
	 *
	 * The per-plugin destinations (plugin-install.php thickbox and the
	 * GitHub-info AJAX handler) all gate themselves with `install_plugins`
	 * and wp_die() without it. Cap-check here so we don't surface a link
	 * that lands the user on a permission-denied screen — on multisite that
	 * means only network admins see per-plugin links, while site admins
	 * still get the overview link below.
	 *
	 * @param object $row Log row object.
	 * @return array Array of action link arrays.
	 */
	public function get_action_links( $row ) {
		$context     = $row->context;
		$message_key = $context['_message_key'] ?? '';
		$plugin_slug = empty( $context['plugin_slug'] ) ? '' : $context['plugin_slug'];
		$is_network  = is_multisite();

		$action_links = [];

		if ( current_user_can( 'install_plugins' ) ) {
			if ( ! empty( $context['plugin_github_url'] ) ) {
				$action_links[] = [
					'url'    => wp_nonce_url(
						admin_url(
							sprintf(
								'admin-ajax.php?action=SimplePluginLogger_GetGitHubPluginInfo&getrepo&repo=%1$s&TB_iframe=true&width=640&height=550',
								rawurlencode( $context['plugin_github_url'] )
							)
						),
						'simple-history-github-plugin-info'
					),
					'label'  => _x( 'Plugin info', 'plugin logger: plugin info thickbox title view all info', 'simple-history' ),
					'action' => 'view',
				];
			} elseif ( $plugin_slug && in_array( $message_key, [ 'plugin_updated', 'plugin_bulk_updated', 'plugin_downgraded', 'plugin_reinstalled', 'plugin_update_failed', 'plugin_bulk_updated_failed' ], true ) ) {
				$changelog_path = "plugin-install.php?tab=plugin-information&plugin={$plugin_slug}&section=changelog&TB_iframe=true&width=772&height=550";

				$action_links[] = [
					'url'    => $this->get_plugins_screen_url( $changelog_path ),
					'label'  => _x( 'Changelog', 'plugin logger: plugin info thickbox title', 'simple-history' ),
					'action' => 'view',
				];
			} elseif ( $plugin_slug && in_array( $message_key, [ 'plugin_installed', 'plugin_activated', 'plugin_deactivated' ], true ) ) {
				$plugin_info_path = "plugin-install.php?tab=plugin-information&plugin={$plugin_slug}&section=&TB_iframe=true&width=640&height=550";

				$action_links[] = [
					'url'    => $this->get_plugins_screen_url( $plugin_info_path ),
					'label'  => _x( 'Plugin info', 'plugin logger: plugin info thickbox title view all info', 'simple-history' ),
					'action' => 'view',
				];
			}
		}

		// Overview cap matches the destination: network admin requires
		// `manage_network_plugins`; single-site requires `activate_plugins`.
		$overview_cap = $is_network ? 'manage_network_plugins' : 'activate_plugins';

		// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- One of two literal caps picked above.
		if ( current_user_can( $overview_cap ) ) {
			$action_links[] = [
				'url'    => $this->get_plugins_screen_url( 'plugins.php' ),
				'label'  => __( 'All plugins', 'simple-history' ),
				'action' => 'view',
			];
		}

		return $action_links;
	}

	/**
	 * Admin URL for one of the plugin screens these action links point at.
	 *
	 * On multisite those screens live in Network Admin — the site-admin
	 * copies either don't exist or refuse the request — so every link here
	 * has to make the same choice. Making it in one place keeps the three
	 * call sites from drifting apart.
	 *
	 * @since 5.33.0
	 *
	 * @param string $path Admin-relative path, e.g. 'plugins.php'.
	 * @return string Full admin URL.
	 */
	private function get_plugins_screen_url( $path ) {
		if ( is_multisite() ) {
			return network_admin_url( $path );
		}

		return admin_url( $path );
	}

	/**
	 * Get Event_Details_Group for installed plugin details.
	 *
	 * @param array $context Log context.
	 * @return Event_Details_Group|string
	 */
	private function get_plugin_installed_details_group( $context ) {
		if ( ! isset( $context['plugin_description'] ) ) {
			return '';
		}

		// Description includes a link to author after <cite>; strip it and any HTML.
		$plugin_description = $context['plugin_description'];
		$cite_pos           = strpos( $plugin_description, '<cite>' );

		if ( $cite_pos !== false ) {
			$plugin_description = substr( $plugin_description, 0, $cite_pos );
		}

		$plugin_description = trim( wp_strip_all_tags( $plugin_description ) );

		// Author header is often wrapped in <a href="...">Name</a> by WP — flatten to plain text.
		$plugin_author = isset( $context['plugin_author'] )
			? trim( wp_strip_all_tags( $context['plugin_author'] ) )
			: '';

		// Translate install source codes to readable labels.
		$install_source       = $context['plugin_install_source'] ?? '';
		$install_source_label = '';

		if ( $install_source === 'web' ) {
			$install_source_label = __( 'WordPress Plugin Repository', 'simple-history' );
		} elseif ( $install_source === 'upload' ) {
			$install_source_label = __( 'Uploaded ZIP archive', 'simple-history' );
		} elseif ( $install_source !== '' ) {
			$install_source_label = $install_source;
		}

		// Source filename only meaningful for uploaded archives.
		$install_source_file = '';

		if ( $install_source === 'upload' && ! empty( $context['plugin_upload_name'] ) ) {
			$install_source_file = $context['plugin_upload_name'];
		}

		// Map of context-key => [ label, value ]. Empty values are skipped.
		$rows = array(
			'plugin_description'         => array( _x( 'Description', 'plugin logger - detailed output', 'simple-history' ), $plugin_description ),
			'plugin_install_source'      => array( _x( 'Source', 'plugin logger - detailed output install source', 'simple-history' ), $install_source_label ),
			'plugin_install_source_file' => array( _x( 'Source file name', 'plugin logger - detailed output install source', 'simple-history' ), $install_source_file ),
			'plugin_version'             => array( _x( 'Version', 'plugin logger - detailed output version', 'simple-history' ), $context['plugin_version'] ?? '' ),
			'plugin_author'              => array( _x( 'Author', 'plugin logger - detailed output author', 'simple-history' ), $plugin_author ),
			'plugin_url'                 => array( _x( 'URL', 'plugin logger - detailed output url', 'simple-history' ), $context['plugin_url'] ?? '' ),
		);

		// Backward-compatible filter: receives map of context-key => label.
		$arr_plugin_keys = apply_filters(
			'simple_history/plugin_logger/row_details_plugin_info_keys',
			wp_list_pluck( $rows, 0 )
		);

		$group = new Event_Details_Group();

		foreach ( $arr_plugin_keys as $key => $label ) {
			// Prefer our prepared value; fall back to raw context for keys added via filter.
			$value = $rows[ $key ][1] ?? ( $context[ $key ] ?? '' );

			if ( trim( (string) $value ) === '' ) {
				continue;
			}

			$group->add_item(
				( new Event_Details_Item( $key, $label ) )->set_new_value( $value )
			);
		}

		return $group;
	}

	/**
	 * Get event details for a failed plugin update: the installed version
	 * and the version it failed to update to, when the context has them.
	 *
	 * @param array $context Log context.
	 * @return Event_Details_Group|string
	 */
	private function get_plugin_update_failed_details_group( $context ) {
		$group = new Event_Details_Group();

		if ( ! empty( $context['plugin_version'] ) ) {
			$group->add_item(
				new Event_Details_Item( 'plugin_version', _x( 'Installed version', 'plugin logger: failed update details', 'simple-history' ) )
			);
		}

		if ( ! empty( $context['plugin_new_version'] ) ) {
			$group->add_item(
				new Event_Details_Item( 'plugin_new_version', _x( 'Update to', 'plugin logger: failed update details', 'simple-history' ) )
			);
		}

		if ( empty( $group->items ) ) {
			return '';
		}

		return $group;
	}

	/**
	 * Get Event_Details_Group for a rolled back plugin update.
	 * Older rollback events have no error_reason, so they show no details.
	 *
	 * @param array $context Log context.
	 * @return Event_Details_Group|string
	 */
	private function get_plugin_rolled_back_details_group( $context ) {
		if ( empty( $context['error_reason'] ) ) {
			return '';
		}

		$group = new Event_Details_Group();

		$group->add_item(
			new Event_Details_Item( 'error_reason', _x( 'Reason', 'plugin logger: rolled back update details', 'simple-history' ) )
		);

		return $group;
	}

	/**
	 * Get Event_Details_Group for plugin update details.
	 *
	 * @param array $context Log context.
	 * @return Event_Details_Group|string
	 */
	private function get_plugin_updated_details_group( $context ) {
		$plugin_slug    = empty( $context['plugin_slug'] ) ? '' : $context['plugin_slug'];
		$plugin_version = empty( $context['plugin_version'] ) ? '' : $context['plugin_version'];

		$groups = [];

		/**
		 * Allow plugins (or Simple History itself) to add extra details to the plugin update details output.
		 *
		 * @param string $extra_details Extra HTML to output. Probably empty string.
		 */
		$extra_details = apply_filters( "simple_history/pluginlogger/plugin_updated_details/{$plugin_slug}", '' );

		/**
		 * Allow plugins (or Simple History itself) to add extra details to the plugin update details output.
		 *
		 * @param string $extra_details Extra HTML to output. Probably empty string.
		 */
		$extra_details = apply_filters( "simple_history/pluginlogger/plugin_updated_details/{$plugin_slug}/{$plugin_version}", $extra_details );

		// Extra details from filters (raw HTML).
		if ( ! empty( $extra_details ) ) {
			$groups[] = Event_Details_Group::create_raw( $extra_details );
		}

		$info_group = new Event_Details_Group();

		// Set on the update event when WordPress rolled the update back later in the same request.
		$rolled_back = $context['rolled_back'] ?? '';

		if ( $rolled_back !== '' ) {
			$info_group->add_item(
				( new Event_Details_Item( null, _x( 'Result', 'plugin logger: update result label', 'simple-history' ) ) )
					->set_new_value(
						$rolled_back === '1'
							? _x( 'Rolled back to the previous version', 'plugin logger: update was rolled back', 'simple-history' )
							: _x( 'Rollback failed', 'plugin logger: update rollback failed', 'simple-history' )
					)
			);
		}

		if ( isset( $context['plugin_was_active'] ) ) {
			$info_group->add_item(
				( new Event_Details_Item( null, _x( 'Status at update', 'plugin logger: plugin active status label', 'simple-history' ) ) )
					->set_new_value(
						$context['plugin_was_active'] === '1'
							? _x( 'Active', 'plugin logger: plugin was active at update', 'simple-history' )
							: _x( 'Inactive', 'plugin logger: plugin was inactive at update', 'simple-history' )
					)
			);
		}

		$plugin_update_type = $context['plugin_update_type'] ?? '';
		if ( $plugin_update_type === 'forced_security' ) {
			$info_group->add_item(
				( new Event_Details_Item( null, _x( 'Update method', 'plugin logger: update method label', 'simple-history' ) ) )
					->set_new_value( _x( 'Security auto-update', 'plugin logger: forced security update method', 'simple-history' ) )
			);
		}

		if ( ! empty( $context['plugin_upgrade_notice'] ) ) {
			$upgrade_notice = wp_strip_all_tags( $context['plugin_upgrade_notice'] );
			$upgrade_notice = wp_trim_words( $upgrade_notice, 30, '…' );
			$info_group->add_item(
				( new Event_Details_Item( null, _x( 'Update notice', 'plugin logger: update notice label', 'simple-history' ) ) )
					->set_new_value( $upgrade_notice )
			);
		}

		if ( ! empty( $info_group->items ) ) {
			$groups[] = $info_group;
		}

		if ( empty( $groups ) ) {
			return '';
		}

		return Event_Details_Container::create_from( $groups );
	}

	/**
	 * Store the first error of a failed install or update as error_code and
	 * error_message, the keys the "Show error message" link reads (issue 400).
	 * Added in 5.37.1: older failure events have only error_messages. The full error list stays in error_messages or
	 * plugin_errors.
	 *
	 * @param array $context Context array.
	 * @param mixed $result  Upgrader result, a WP_Error when it failed.
	 * @return array Modified context array.
	 */
	private function add_first_error_context( $context, $result ) {
		if ( ! is_wp_error( $result ) ) {
			return $context;
		}

		$context['error_code']    = $result->get_error_code();
		$context['error_message'] = $result->get_error_message();

		// Download failures keep the reason in the error data, for example
		// "Download failed." + "A valid URL was not provided.". Append it like the upgrader skins do.
		$error_data = $result->get_error_data();

		if ( is_string( $error_data ) && $error_data !== '' ) {
			$context['error_message'] .= ' ' . wp_strip_all_tags( $error_data );
		}

		return $context;
	}

	/**
	 * Add rollback context to event if rollback will occur.
	 *
	 * @param array  $context Context array.
	 * @param string $plugin_identifier Plugin main file path.
	 * @return array Modified context array.
	 */
	private function add_rollback_context( $context, $plugin_identifier ) {
		// Check if rollback will occur (WordPress 6.3+ feature).
		$package_result = $this->package_results[ $plugin_identifier ] ?? null;
		if ( $package_result && ! empty( $package_result['rollback_will_occur'] ) ) {
			$context['rollback_will_occur'] = true;
			if ( ! empty( $package_result['rollback_info'] ) ) {
				$context['rollback_backup_slug']   = $package_result['rollback_info']['backup_slug'];
				$context['rollback_error_code']    = $package_result['rollback_info']['error_code'];
				$context['rollback_error_message'] = $package_result['rollback_info']['error_message'];
			}
		}

		return $context;
	}

	/**
	 * Get the update type for a plugin (forced_security, user_enabled, or manual).
	 *
	 * WordPress.org can force security updates via the `autoupdate` flag in the API response,
	 * even when users have NOT enabled auto-updates for that plugin. This is used for critical
	 * security vulnerabilities where the WordPress.org security team decides all sites should
	 * be updated regardless of user preferences.
	 *
	 * How it works:
	 * - WordPress.org API returns `autoupdate => 1` for plugins needing forced security updates
	 * - This flag is checked against `auto_update_plugins` option (user preferences)
	 * - If API says force but user didn't enable → forced_security
	 * - If user enabled auto-updates → user_enabled
	 * - Otherwise → manual
	 *
	 * To test forced security updates:
	 * 1. Find a plugin with known forced update (e.g., WooCommerce 10.4.2 → 10.4.3)
	 * 2. Downgrade: wp plugin install woocommerce --version=10.4.2 --force
	 * 3. Clear cache: wp transient delete update_plugins --network
	 * 4. Trigger: wp eval 'wp_maybe_auto_update();'
	 * 5. Check log for "Security Update" badge
	 *
	 * @see https://gist.github.com/bonny/dceab0c8582f08075919e9f760380f50 Real API response with autoupdate=1.
	 * @see https://make.wordpress.org/plugins/2015/03/14/plugin-automatic-security-updates/
	 *
	 * @param string  $plugin_file Plugin main file path (e.g., 'woocommerce/woocommerce.php').
	 * @param ?object $update_plugins Optional update_plugins transient. Will be fetched if not provided.
	 * @return string Update type: 'forced_security', 'user_enabled', or 'manual'.
	 */
	private function get_plugin_update_type( $plugin_file, $update_plugins = null ) {
		if ( $update_plugins === null ) {
			$update_plugins = get_site_transient( 'update_plugins' );
		}

		// Check if WordPress.org API flagged this as a forced security update.
		$api_forced = false;
		if ( $update_plugins && isset( $update_plugins->response[ $plugin_file ] ) ) {
			$plugin_update_info = $update_plugins->response[ $plugin_file ];
			$api_forced         = ! empty( $plugin_update_info->autoupdate );
		}

		// Check if user has enabled auto-updates for this plugin.
		$auto_update_plugins = (array) get_site_option( 'auto_update_plugins', [] );
		$user_enabled        = in_array( $plugin_file, $auto_update_plugins, true );

		if ( $api_forced && ! $user_enabled ) {
			// WordPress.org forced this update, user did NOT enable auto-updates.
			return 'forced_security';
		}

		if ( $user_enabled ) {
			// User explicitly enabled auto-updates for this plugin.
			return 'user_enabled';
		}

		// Manual update (user clicked update button).
		return 'manual';
	}

	/**
	 * Add update type context to event.
	 *
	 * @param array   $context Context array.
	 * @param string  $plugin_file Plugin main file path.
	 * @param ?object $update_plugins Optional update_plugins transient.
	 * @return array Modified context array.
	 */
	private function add_update_type_context( $context, $plugin_file, $update_plugins = null ) {
		$plugin_update_type            = $this->get_plugin_update_type( $plugin_file, $update_plugins );
		$context['plugin_update_type'] = $plugin_update_type;

		return $context;
	}
}
