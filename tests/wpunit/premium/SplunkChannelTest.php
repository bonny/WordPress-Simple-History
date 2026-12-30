<?php

use Helper\PremiumTestCase;
use Simple_History\AddOns\Pro\Channels\Splunk_Channel;

/**
 * The token that the Splunk channel saves and sends.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit premium/SplunkChannelTest
 *
 * @group premium
 */
class SplunkChannelTest extends PremiumTestCase {
	/** @var Splunk_Channel */
	private $channel;

	public function setUp(): void {
		parent::setUp();
		$this->activate_premium();

		$this->channel = new Splunk_Channel();
	}

	/**
	 * @dataProvider pasted_tokens
	 */
	public function test_only_the_token_itself_is_sent( string $pasted ) {
		$this->save( [ 'token' => $pasted ] );

		$this->assertSame( 'Splunk 11111111-2222-3333-4444-555555555555', $this->send()['authorization'] );
	}

	public function pasted_tokens(): array {
		$token = '11111111-2222-3333-4444-555555555555';

		return [
			'as is'              => [ $token ],
			'space before'       => [ ' ' . $token ],
			'space after'        => [ $token . ' ' ],
			'non-breaking space' => [ $token . "\u{00A0}" ],
			'zero width space'   => [ $token . "\u{200B}" ],
			'with Splunk prefix' => [ 'Splunk ' . $token ],
		];
	}

	public function test_unreadable_token_is_not_sent_and_says_why() {
		$this->save( [ 'token' => '11111111-2222-3333-4444-555555555555' ] );

		// Same shape as a token encrypted before the security keys changed.
		$settings          = $this->channel->get_settings();
		$settings['token'] = base64_encode( random_bytes( 128 ) );
		update_option( $this->channel->get_settings_option_name(), $settings );

		$this->save( [ 'token' => '' ] );
		$sent = $this->send();

		$this->assertNull( $sent['authorization'] );
		$this->assertStringContainsString( 'can no longer be read', $this->channel->get_setting( 'last_error' )['message'] );
	}

	/**
	 * Save the settings as the settings form does.
	 *
	 * @param array $input Form input to change.
	 */
	private function save( array $input ) {
		$input += [
			'enabled' => '1',
			'hec_url' => 'https://splunk.example.com:8088',
			'index'   => 'main',
			'source'  => 'simple-history',
		];

		update_option( $this->channel->get_settings_option_name(), $this->channel->sanitize_settings( $input ) );
	}

	/**
	 * Send an event and return the Authorization header, or null when nothing was sent.
	 */
	private function send(): array {
		$authorization = null;

		$answer = function ( $response, $args ) use ( &$authorization ) {
			$authorization = $args['headers']['Authorization'];

			return [
				'headers'  => [],
				'body'     => '{"text":"Success","code":0}',
				'response' => [ 'code' => 200, 'message' => 'OK' ],
				'cookies'  => [],
				'filename' => null,
			];
		};

		add_filter( 'pre_http_request', $answer, 10, 2 );
		$this->channel->send_event( [ 'level' => 'info', 'context' => [] ], 'Test' );
		remove_filter( 'pre_http_request', $answer, 10 );

		return [ 'authorization' => $authorization ];
	}
}
