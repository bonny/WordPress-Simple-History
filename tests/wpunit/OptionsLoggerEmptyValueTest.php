<?php

use Simple_History\Simple_History;
use Simple_History\Loggers\Options_Logger;
use Simple_History\Event_Details\Event_Details_Container;

/**
 * An option that is cleared, or set for the first time, has an empty old or
 * new value. The event details showed nothing for that side, so a cleared
 * setting looked like half a row. Empty values are now shown as what they
 * mean: the default base for the permalink bases, "Plain" for the permalink
 * structure and "(empty)" for other options.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit OptionsLoggerEmptyValueTest
 */
class OptionsLoggerEmptyValueTest extends \Codeception\TestCase\WPTestCase {
	/** @var Options_Logger */
	private $logger;

	public function setUp(): void {
		parent::setUp();

		$this->logger = Simple_History::get_instance()->get_instantiated_logger_by_slug( 'SimpleOptionsLogger' );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}> Option, old value, new value, text expected in the output.
	 */
	public function empty_values(): array {
		return [
			'category base cleared'         => [ 'category_base', '/topics', '', 'category (default)' ],
			'tag base set for the first time' => [ 'tag_base', '', '/labels', 'tag (default)' ],
			'random base cleared'           => [ 'wp_random_base', '/surprise', '', 'random (default)' ],
			'permalink structure to plain'  => [ 'permalink_structure', '/%postname%/', '', 'Plain' ],
			'tagline cleared'               => [ 'blogdescription', 'Just another site', '', '(empty)' ],
		];
	}

	/**
	 * @dataProvider empty_values
	 *
	 * @param string $option    Option name.
	 * @param string $old_value Old value.
	 * @param string $new_value New value.
	 * @param string $expected  Text the details must show for the empty side.
	 */
	public function test_empty_value_is_described( string $option, string $old_value, string $new_value, string $expected ) {
		$html = $this->render_details( $option, $old_value, $new_value );

		$this->assertStringContainsString( esc_html( $expected ), $html );

		// The value that was not empty is still shown as is.
		$this->assertStringContainsString( esc_html( $old_value !== '' ? $old_value : $new_value ), $html );
	}

	/**
	 * Values that are not empty are shown unchanged, with no "(default)" or "(empty)".
	 */
	public function test_non_empty_values_are_unchanged() {
		$html = $this->render_details( 'wp_random_base', '/surprise', '/lucky' );

		$this->assertStringContainsString( '/lucky', $html );
		$this->assertStringContainsString( '/surprise', $html );
		$this->assertStringNotContainsString( '(default)', $html );
		$this->assertStringNotContainsString( '(empty)', $html );
	}

	/**
	 * Render the event details of an option_updated event to HTML.
	 *
	 * @param string $option    Option name.
	 * @param string $old_value Old value.
	 * @param string $new_value New value.
	 */
	private function render_details( string $option, string $old_value, string $new_value ): string {
		$row          = new stdClass();
		$row->context = [
			'_message_key' => 'option_updated',
			'option'       => $option,
			'option_page'  => 'permalink',
			'old_value'    => $old_value,
			'new_value'    => $new_value,
		];

		$group = $this->logger->get_log_row_details_output( $row );

		// Render through the container like the log does: it marks each item as
		// added, removed or changed, which decides how the values are shown.
		return ( new Event_Details_Container( $group ) )->set_context( $row->context )->to_html();
	}
}
