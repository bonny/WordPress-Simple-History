<?php

namespace Simple_History\Services;

use Simple_History\Helpers;
use WP_User;

/**
 * Lets a user open the event log instead of the Dashboard after logging in.
 *
 * Experimental. Each user opts in on their own profile screen, so nothing
 * changes for anyone who has not ticked the box.
 */
class Start_Page_Service extends Service {
	/** User meta key that stores the opt-in. */
	const USER_META_KEY = 'simple_history_open_after_login';

	/** Name of the checkbox on the profile screen. */
	const FIELD_NAME = 'simple_history_open_after_login';

	/**
	 * @inheritdoc
	 */
	public function loaded() {
		if ( ! Helpers::experimental_features_is_enabled() ) {
			return;
		}

		add_action( 'personal_options', [ $this, 'output_profile_field' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_experimental_tag_style' ] );
		add_action( 'personal_options_update', [ $this, 'save_profile_field' ] );
		add_filter( 'login_redirect', [ $this, 'maybe_redirect_to_history' ], 10, 3 );
	}

	/**
	 * Can this user use the start page option?
	 *
	 * The history page must exist as a menu page and the user must be allowed to view it.
	 *
	 * @param WP_User $user User to check.
	 * @return bool
	 */
	public static function user_can_use( $user ) {
		if ( ! Helpers::setting_show_as_menu_page() ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Filterable.
		return user_can( $user, Helpers::get_view_history_capability() );
	}

	/**
	 * Has this user opted in to opening the event log after login?
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_has_opted_in( $user_id ) {
		return (bool) get_user_meta( $user_id, self::USER_META_KEY, true );
	}

	/**
	 * Output the checkbox row in the Personal Options table.
	 *
	 * Only shown on the user's own profile screen, since it is a personal choice.
	 *
	 * @param WP_User $profile_user User whose profile is shown.
	 */
	public function output_profile_field( $profile_user ) {
		if ( ! $profile_user instanceof WP_User ) {
			return;
		}

		if ( $profile_user->ID !== get_current_user_id() ) {
			return;
		}

		if ( ! self::user_can_use( $profile_user ) ) {
			return;
		}

		$checked = self::user_has_opted_in( $profile_user->ID );

		?>
		<tr class="simple-history-open-after-login-wrap">
			<th scope="row"><?php esc_html_e( 'Simple History', 'simple-history' ); ?></th>
			<td>
				<label for="<?php echo esc_attr( self::FIELD_NAME ); ?>">
					<input
						type="checkbox"
						name="<?php echo esc_attr( self::FIELD_NAME ); ?>"
						id="<?php echo esc_attr( self::FIELD_NAME ); ?>"
						value="1"
						<?php checked( $checked ); ?>
					/>
					<?php esc_html_e( 'Open Simple History after login', 'simple-history' ); ?>
				</label>
				<p class="description">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper.
					echo Helpers::get_experimental_tag_html();
					?>
					<?php esc_html_e( 'Show the event log instead of the Dashboard when you log in. Links to other admin pages still open as usual.', 'simple-history' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Load the "Experimental" tag's styles on the user's own profile screen,
	 * where the option is shown. The plugin's own styles are not loaded there.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_experimental_tag_style( $hook_suffix ) {
		if ( $hook_suffix !== 'profile.php' ) {
			return;
		}

		wp_enqueue_style(
			'simple_history_experimental_tag',
			SIMPLE_HISTORY_DIR_URL . 'css/experimental-tag.css',
			[],
			SIMPLE_HISTORY_VERSION
		);
	}

	/**
	 * Save the checkbox when a user updates their own profile.
	 *
	 * WordPress has already checked the profile form nonce at this point.
	 *
	 * @param int $user_id User ID being saved.
	 */
	public function save_profile_field( $user_id ) {
		$user_id = (int) $user_id;

		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$user = get_userdata( $user_id );

		if ( ! $user || ! self::user_can_use( $user ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by WordPress in wp-admin/profile.php.
		$opted_in = ! empty( $_POST[ self::FIELD_NAME ] );

		if ( $opted_in ) {
			update_user_meta( $user_id, self::USER_META_KEY, '1' );

			return;
		}

		delete_user_meta( $user_id, self::USER_META_KEY );
	}

	/**
	 * Send opted-in users to the event log after login.
	 *
	 * Only replaces the default destination (the Dashboard). A redirect to any
	 * other page, for example after following a link to a specific admin page
	 * while logged out, is left alone.
	 *
	 * @param string            $redirect_to           Destination URL.
	 * @param string            $requested_redirect_to Destination URL requested in the login request, if any.
	 * @param WP_User|\WP_Error $user                  User that logged in, or error.
	 * @return string
	 */
	public function maybe_redirect_to_history( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $redirect_to;
		}

		if ( ! self::is_dashboard_url( $redirect_to ) ) {
			return $redirect_to;
		}

		// An empty request means "no preference". A request for the Dashboard itself
		// is what wp-admin/ sends to the login form, so treat it the same way.
		if ( $requested_redirect_to !== '' && ! self::is_dashboard_url( $requested_redirect_to ) ) {
			return $redirect_to;
		}

		if ( ! self::user_has_opted_in( $user->ID ) ) {
			return $redirect_to;
		}

		if ( ! self::user_can_use( $user ) ) {
			return $redirect_to;
		}

		return Helpers::get_history_admin_url();
	}

	/**
	 * Is the URL the Dashboard (`wp-admin/` or `wp-admin/index.php`)?
	 *
	 * Compared without scheme and trailing slash, since the login form may
	 * switch between http and https.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	public static function is_dashboard_url( $url ) {
		if ( ! is_string( $url ) || $url === '' ) {
			return false;
		}

		$normalize = function ( $value ) {
			return untrailingslashit( (string) set_url_scheme( $value, 'relative' ) );
		};

		$dashboard_urls = [
			$normalize( admin_url() ),
			$normalize( admin_url( 'index.php' ) ),
		];

		return in_array( $normalize( $url ), $dashboard_urls, true );
	}
}
