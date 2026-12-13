<?php

use Simple_History\Simple_History;

/**
 * Uploading a plugin or theme zip creates a temporary attachment that WordPress
 * deletes right after the install. Media_Logger skips those (issue #301) by
 * checking the referer, but it compares the referer to two hard-coded paths, so
 * the skip fails when the upload page URL has a query string, the site lives in
 * a subdirectory, or the upload comes from the network admin.
 *
 * Run with:
 * docker compose run --rm php-cli vendor/bin/codecept run wpunit MediaLoggerPluginThemeUploadTest
 */
class MediaLoggerPluginThemeUploadTest extends \Codeception\TestCase\WPTestCase {
	/** @var Simple_History */
	private $sh;

	public function setUp(): void {
		parent::setUp();

		$this->sh = Simple_History::get_instance();

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tearDown(): void {
		unset( $_REQUEST['_wp_http_referer'] );
		remove_all_filters( 'admin_url' );
		remove_all_filters( 'network_admin_url' );

		parent::tearDown();
	}

	/**
	 * Referers of the upload forms, as wp_referer_field() writes them: the
	 * request URI of the page that showed the form.
	 *
	 * @return array<string, array{0: string, 1: string}> Referer and the subdirectory the site lives in.
	 */
	public function upload_form_referers(): array {
		return [
			'plugin upload'                        => [ '/wp-admin/plugin-install.php', '' ],
			'theme upload'                         => [ '/wp-admin/theme-install.php', '' ],
			'plugin upload, ?tab=upload'           => [ '/wp-admin/plugin-install.php?tab=upload', '' ],
			'theme upload, ?browse=popular'        => [ '/wp-admin/theme-install.php?browse=popular', '' ],
			'plugin upload, site in subdirectory'  => [ '/wordpress/wp-admin/plugin-install.php', '/wordpress' ],
			'plugin upload, network admin'         => [ '/wp-admin/network/plugin-install.php', '' ],
			'theme upload, network admin'          => [ '/wp-admin/network/theme-install.php', '' ],
		];
	}

	/**
	 * @dataProvider upload_form_referers
	 *
	 * @param string $referer      Value of the posted _wp_http_referer field.
	 * @param string $subdirectory Subdirectory the site lives in, or empty.
	 */
	public function test_plugin_or_theme_zip_upload_is_not_logged( string $referer, string $subdirectory ) {
		$this->set_subdirectory( $subdirectory );
		$_REQUEST['_wp_http_referer'] = $referer;

		$count_before = $this->get_media_event_count();

		$attachment_id = $this->create_zip_attachment();
		wp_delete_attachment( $attachment_id, true );

		$this->assertSame(
			$count_before,
			$this->get_media_event_count(),
			"The temporary zip attachment was logged for referer {$referer}"
		);
	}

	/**
	 * Control: an upload from any other page is still logged.
	 */
	public function test_upload_from_media_library_is_logged() {
		$_REQUEST['_wp_http_referer'] = '/wp-admin/upload.php';

		$count_before = $this->get_media_event_count();

		$this->create_zip_attachment();

		$this->assertSame( $count_before + 1, $this->get_media_event_count() );
	}

	/**
	 * Make admin URLs look like the site is installed in a subdirectory.
	 *
	 * @param string $subdirectory For example "/wordpress", or empty for none.
	 */
	private function set_subdirectory( string $subdirectory ): void {
		if ( $subdirectory === '' ) {
			return;
		}

		$add_subdirectory = function ( $url ) use ( $subdirectory ) {
			return preg_replace( '#(://[^/]+)/#', '$1' . $subdirectory . '/', $url, 1 );
		};

		add_filter( 'admin_url', $add_subdirectory );
		add_filter( 'network_admin_url', $add_subdirectory );
	}

	private function create_zip_attachment(): int {
		return $this->factory->post->create(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'private',
				'post_title'     => 'my-plugin.zip',
				'post_mime_type' => 'application/zip',
			]
		);
	}

	private function get_media_event_count(): int {
		global $wpdb;

		$db_table = $this->sh->get_events_table_name();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$db_table} WHERE logger = %s",
				'SimpleMediaLogger'
			)
		);
	}
}
