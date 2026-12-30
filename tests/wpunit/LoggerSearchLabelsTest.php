<?php

use Simple_History\Helpers;
use Simple_History\Log_Query;
use Simple_History\Loggers;
use Simple_History\Simple_History;

/**
 * The choices of the "Message type" filter come from the search labels of the loggers.
 */
class LoggerSearchLabelsTest extends \Codeception\TestCase\WPTestCase {
	/**
	 * Messages that are not a choice, and why.
	 */
	private const NOT_FILTERABLE = [
		// Never logged: Core_Updates_Logger::loaded() can't add its hook in time.
		'SimpleCoreUpdatesLogger:core_db_version_updated',
	];

	/**
	 * All loggers in core, also the experimental ones.
	 *
	 * @return array<Loggers\Logger>
	 */
	private function get_loggers() {
		$simple_history = Simple_History::get_instance();
		$classes        = array_unique( [ ...$simple_history->get_core_loggers(), Loggers\Mail_Failure_Logger::class ] );

		return array_map( static fn( $logger_class ) => new $logger_class( $simple_history ), $classes );
	}

	/**
	 * @param callable $get_messages Gets a logger and returns "LoggerSlug:key" strings.
	 * @return string[]
	 */
	private function get_from_all_loggers( $get_messages ) {
		return array_merge( ...array_map( $get_messages, $this->get_loggers() ) );
	}

	private function get_logged_messages() {
		return $this->get_from_all_loggers(
			static fn( $logger ) => array_map(
				static fn( $key ) => $logger->get_slug() . ':' . $key,
				array_keys( $logger->get_info()['messages'] ?? [] )
			)
		);
	}

	private function get_filterable_messages() {
		return $this->get_from_all_loggers(
			static function ( $logger ) {
				$labels = $logger->get_info()['labels']['search'] ?? null;

				return $labels ? Helpers::get_logger_search_messages( $labels, $logger->get_slug() ) : [];
			}
		);
	}

	public function test_every_message_can_be_filtered_by() {
		$missing = array_diff( $this->get_logged_messages(), $this->get_filterable_messages(), self::NOT_FILTERABLE );

		$this->assertSame(
			[],
			array_values( $missing ),
			'Add these to "labels" > "search" > "options" in get_info() of their logger, or they can\'t be found with the "Message type" filter.'
		);
	}

	public function test_every_choice_is_a_message() {
		$unknown = array_diff( $this->get_filterable_messages(), $this->get_logged_messages(), [ 'SimpleLogger:*' ] );

		$this->assertSame( [], array_values( $unknown ), 'These search labels are for messages that no logger has.' );
	}

	public function test_developer_events_can_be_filtered_by() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		SimpleLogger()->info( 'Logged by a developer' );
		Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimplePluginLogger' )->info_message(
			'plugin_activated',
			[ 'plugin_name' => 'Akismet' ]
		);

		$loggers = rest_do_request( '/simple-history/v1/search-options' )->get_data()['loggers'];
		$search  = array_column( $loggers, 'search_data', 'slug' )['SimpleLogger']['search'];

		$this->assertSame( [ 'SimpleLogger:*' ], $search['options'] );

		foreach ( [ true, false ] as $ungrouped ) {
			$get_loggers = static fn( $args ) => array_values(
				array_unique(
					wp_list_pluck(
						( new Log_Query() )->query(
							[
								'posts_per_page' => 100,
								'ungrouped'      => $ungrouped,
							] + $args
						)['log_rows'],
						'logger'
					)
				)
			);

			$this->assertSame( [ 'SimpleLogger' ], $get_loggers( [ 'messages' => $search['options'] ] ) );

			$others = $get_loggers( [ 'exclude_messages' => $search['options'] ] );
			$this->assertNotContains( 'SimpleLogger', $others );
			$this->assertContains( 'SimplePluginLogger', $others );

			$both = $get_loggers( [ 'messages' => 'SimpleLogger:*,SimplePluginLogger:plugin_activated' ] );
			sort( $both );
			$this->assertSame( [ 'SimpleLogger', 'SimplePluginLogger' ], $both );
		}
	}
}
