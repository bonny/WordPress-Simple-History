<?php

use Simple_History\Helpers;
use Simple_History\Dropins\Sidebar_Add_Ons_Dropin;

/**
 * Issue 242: the two main premium CTAs a free user sees on the log page carry
 * their own utm_campaign, so they can be told apart in the freemium-conversion
 * funnel. Renaming a campaign breaks the comparison with earlier data, so this
 * test pins the names.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit PremiumCtaTrackingTest
 */
class PremiumCtaTrackingTest extends \Codeception\TestCase\WPTestCase {
	/** @var callable */
	private $without_premium;

	public function setUp(): void {
		parent::setUp();

		// Act as a free user even when the test site has Premium active.
		$this->without_premium = function ( $plugins ) {
			return array_values(
				array_diff( (array) $plugins, [ 'simple-history-premium/simple-history-premium.php' ] )
			);
		};

		add_filter( 'option_active_plugins', $this->without_premium );
		add_filter( 'simple_history/show_promo_boxes', '__return_true' );
	}

	public function tearDown(): void {
		remove_filter( 'option_active_plugins', $this->without_premium );
		remove_filter( 'simple_history/show_promo_boxes', '__return_true' );
		unset( $_GET['sh_preview_premium_promo'] );

		parent::tearDown();
	}

	/**
	 * Return the hrefs of all links to simple-history.com in a chunk of HTML.
	 *
	 * @param string $html HTML.
	 * @return array<int,string> Decoded hrefs.
	 */
	private function get_simple_history_hrefs( $html ) {
		preg_match_all( '/href="([^"]*simple-history\.com[^"]*)"/', $html, $matches );

		return array_map( 'html_entity_decode', $matches[1] );
	}

	/**
	 * Assert that a URL carries the given utm_campaign and the admin source.
	 *
	 * @param string $url      URL.
	 * @param string $campaign Expected campaign.
	 */
	private function assert_tracked( $url, $campaign ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertSame( $campaign, $query['utm_campaign'] ?? null, "Wrong or missing utm_campaign in {$url}" );
		$this->assertSame( 'wpadmin', $query['utm_source'] ?? null, "Wrong or missing utm_source in {$url}" );
		$this->assertSame( 'plugin', $query['utm_medium'] ?? null, "Wrong or missing utm_medium in {$url}" );
	}

	public function test_header_premium_link_is_tracked() {
		$this->assertFalse( Helpers::is_premium_add_on_active() );

		$hrefs = $this->get_simple_history_hrefs( Helpers::get_header_premium_link() );

		$this->assertCount( 1, $hrefs );
		$this->assert_tracked( $hrefs[0], 'premium_header_cta' );
	}

	public function test_sidebar_premium_card_cta_is_tracked() {
		$_GET['sh_preview_premium_promo'] = '1';

		$this->assertTrue( Sidebar_Add_Ons_Dropin::should_show_premium_promo_compact() );

		$dropin = new Sidebar_Add_Ons_Dropin( \Simple_History\Simple_History::get_instance() );

		ob_start();
		$dropin->on_sidebar_html_premium_promo_compact();
		$html = ob_get_clean();

		$hrefs = $this->get_simple_history_hrefs( $html );

		$this->assertNotEmpty( $hrefs, 'The sidebar premium card rendered no simple-history.com link.' );

		foreach ( $hrefs as $href ) {
			$this->assert_tracked( $href, 'premium_sidebar_compact' );
		}
	}
}
