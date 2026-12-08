<?php

use Simple_History\Simple_History;
use Simple_History\Services\Abilities_Service;

/**
 * The "AI agents" setting that turns the abilities on.
 *
 * The abilities are opt-in: off until the site owner ticks the setting, with
 * the `simple_history/abilities/enabled` filter able to override the setting
 * either way. They no longer depend on experimental features.
 *
 * The gate tests run on any WordPress version. The registration tests need
 * the Abilities API (WordPress 6.9+) and skip on the default 6.8 suite.
 *
 * @coversDefaultClass Simple_History\Services\Abilities_Service
 */
class AbilitiesSettingTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * @inheritDoc
	 */
	public function tearDown(): void {
		delete_option( Abilities_Service::OPTION_ENABLED );
		remove_all_filters( 'simple_history/abilities/enabled' );
		remove_all_filters( 'simple_history/experimental_features_enabled' );

		parent::tearDown();
	}

	/**
	 * @covers ::setting_is_enabled
	 * @covers ::abilities_are_switched_on
	 */
	public function test_off_by_default() {
		delete_option( Abilities_Service::OPTION_ENABLED );

		$this->assertFalse( Abilities_Service::setting_is_enabled() );
		$this->assertFalse( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * @covers ::abilities_are_switched_on
	 */
	public function test_setting_on_switches_abilities_on() {
		update_option( Abilities_Service::OPTION_ENABLED, '1' );

		$this->assertTrue( Abilities_Service::setting_is_enabled() );
		$this->assertTrue( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * Saving the form with the box unticked stores '0', which must read as off.
	 *
	 * @covers ::setting_is_enabled
	 */
	public function test_setting_saved_as_zero_is_off() {
		update_option( Abilities_Service::OPTION_ENABLED, '0' );

		$this->assertFalse( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * @covers ::abilities_are_switched_on
	 */
	public function test_filter_can_turn_off_when_setting_is_on() {
		update_option( Abilities_Service::OPTION_ENABLED, '1' );
		add_filter( 'simple_history/abilities/enabled', '__return_false' );

		$this->assertFalse( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * @covers ::abilities_are_switched_on
	 */
	public function test_filter_can_turn_on_when_setting_is_off() {
		update_option( Abilities_Service::OPTION_ENABLED, '0' );
		add_filter( 'simple_history/abilities/enabled', '__return_true' );

		$this->assertTrue( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * The filter gets the setting value as its default.
	 *
	 * @covers ::abilities_are_switched_on
	 */
	public function test_filter_receives_setting_value() {
		$received = [];

		add_filter(
			'simple_history/abilities/enabled',
			function ( $enabled ) use ( &$received ) {
				$received[] = $enabled;

				return $enabled;
			}
		);

		update_option( Abilities_Service::OPTION_ENABLED, '0' );
		Abilities_Service::abilities_are_switched_on();

		update_option( Abilities_Service::OPTION_ENABLED, '1' );
		Abilities_Service::abilities_are_switched_on();

		$this->assertSame( [ false, true ], $received );
	}

	/**
	 * Experimental features no longer gate the abilities, in either direction.
	 *
	 * @covers ::abilities_are_switched_on
	 */
	public function test_experimental_features_are_not_required() {
		update_option( Abilities_Service::OPTION_ENABLED, '1' );
		add_filter( 'simple_history/experimental_features_enabled', '__return_false' );

		$this->assertTrue( Abilities_Service::abilities_are_switched_on() );

		update_option( Abilities_Service::OPTION_ENABLED, '0' );
		remove_all_filters( 'simple_history/experimental_features_enabled' );
		add_filter( 'simple_history/experimental_features_enabled', '__return_true' );

		$this->assertFalse( Abilities_Service::abilities_are_switched_on() );
	}

	/**
	 * Without the Abilities API the checkbox is disabled and says why; with
	 * it, the checkbox works and the note is absent.
	 *
	 * @covers ::settings_field
	 */
	public function test_settings_field_reflects_api_availability() {
		$service = new Abilities_Service( Simple_History::get_instance() );

		ob_start();
		$service->settings_field();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="simple_history_abilities_enabled"', $html );

		if ( Abilities_Service::abilities_api_is_available() ) {
			$this->assertStringNotContainsString( 'disabled', $html );
			$this->assertStringNotContainsString( 'Needs WordPress 6.9', $html );
		} else {
			$this->assertStringContainsString( "disabled='disabled'", $html );
			$this->assertStringContainsString( 'Needs WordPress 6.9', $html );
		}
	}

	/**
	 * Setting off registers no abilities, setting on registers them.
	 *
	 * Runs register_abilities() directly with the init action marked as
	 * running, since the registry itself initialises only once per request.
	 * Leaves the abilities registered afterwards, as AbilitiesServiceTest
	 * expects them.
	 *
	 * @covers ::register_abilities
	 */
	public function test_setting_controls_registration() {
		if ( ! Abilities_Service::abilities_api_is_available() ) {
			$this->markTestSkipped( 'Abilities API requires WordPress 6.9+. Run with WORDPRESS_VERSION=6.9.' );
		}

		$service = new Abilities_Service( Simple_History::get_instance() );

		try {
			$this->ensure_category( $service );

			update_option( Abilities_Service::OPTION_ENABLED, '0' );
			$this->unregister_simple_history_abilities();
			$this->run_on_action( 'wp_abilities_api_init', [ $service, 'register_abilities' ] );

			$this->assertFalse( wp_has_ability( 'simple-history/get-recent-events' ), 'Setting off should register no abilities.' );

			update_option( Abilities_Service::OPTION_ENABLED, '1' );
			$this->run_on_action( 'wp_abilities_api_init', [ $service, 'register_abilities' ] );

			$this->assertTrue( wp_has_ability( 'simple-history/get-recent-events' ), 'Setting on should register the abilities.' );

			update_option( Abilities_Service::OPTION_ENABLED, '1' );
			add_filter( 'simple_history/abilities/enabled', '__return_false' );
			$this->unregister_simple_history_abilities();
			$this->run_on_action( 'wp_abilities_api_init', [ $service, 'register_abilities' ] );

			$this->assertFalse( wp_has_ability( 'simple-history/get-recent-events' ), 'The filter should override the setting.' );
		} finally {
			remove_all_filters( 'simple_history/abilities/enabled' );
			add_filter( 'simple_history/abilities/enabled', '__return_true' );
			$this->unregister_simple_history_abilities();
			$this->run_on_action( 'wp_abilities_api_init', [ $service, 'register_abilities' ] );
		}
	}

	/**
	 * Register the category if the registry initialised while the setting was off.
	 *
	 * @param Abilities_Service $service Service.
	 */
	private function ensure_category( $service ) {
		// Initialise the registries first, so their own init actions have run.
		wp_get_abilities();

		if ( wp_has_ability_category( 'simple-history' ) ) {
			return;
		}

		add_filter( 'simple_history/abilities/enabled', '__return_true', 1000 );
		$this->run_on_action( 'wp_abilities_api_categories_init', [ $service, 'register_category' ] );
		remove_filter( 'simple_history/abilities/enabled', '__return_true', 1000 );
	}

	/**
	 * Unregister every simple-history ability.
	 */
	private function unregister_simple_history_abilities() {
		foreach ( wp_get_abilities() as $ability ) {
			if ( strpos( $ability->get_name(), 'simple-history/' ) === 0 ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
	}

	/**
	 * Call a callback as if the given action were running.
	 *
	 * @param string   $action   Action name.
	 * @param callable $callback Callback.
	 */
	private function run_on_action( $action, $callback ) {
		global $wp_current_filter;

		$wp_current_filter[] = $action;

		try {
			call_user_func( $callback );
		} finally {
			array_pop( $wp_current_filter );
		}
	}
}
