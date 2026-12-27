<?php

use Simple_History\Simple_History;
use Simple_History\Helpers;
use Simple_History\Services\Service;

class ServicesTest extends \Codeception\TestCase\WPTestCase {
	/** @var Simple_History */
	private $simple_history;
	
	/**
	 * Get Simple History instance before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->simple_history = Simple_History::get_instance();
	}

	function test_services_loaded() {
		$services = $this->simple_history->get_instantiated_services();
		$actual_slugs = array_map(fn (Service $service) => $service->get_slug(), $services);

		$expected_slugs = [
			'Admin_Page_Premium_Promo',
			'Review_Reminder_Service',
			'AddOns_Licences',
			'Setup_Database',
			'Scripts_And_Templates',
			'Admin_Pages',
			'Setup_Settings_Page',
			'Loggers_Loader',
			'Dropins_Loader',
			'Setup_Log_Filters',
			'Setup_Pause_Resume_Actions',
			'WP_CLI_Commands',
			'Setup_Purge_DB_Cron',
			'Dashboard_Widget',
			'Network_Menu_Items',
			'Network_Teaser_Page',
			'Plugin_List_Link',
			'Licences_Settings_Page',
			'Plugin_List_Info',
			'REST_API',
			'Abilities_Service',
			'Stealth_Mode',
			'Menu_Service',
			'Stats_Service',
			'Notification_Bar',
			'Email_Report_Service',
			'Simple_History_Updates',
			'Start_Page_Service',
			'Experimental_Features_Page',
			'Import_Handler',
			'Auto_Backfill_Service',
			'History_Insights_Sidebar_Service',
			'Channels_Service',
			'Channels_Settings_Page',
			'Alerts_Settings_Page_Teaser',
			'Failed_Logins_Settings_Page_Teaser',
			'Message_Control_Settings_Page_Teaser',
			'Command_Palette',
			'Welcome_Message_Service',
			'Whats_New_Service',
			'First_Purge_Notice_Service',
			'Tips_Service',
			'Failed_Login_Limit_Service',
			'Status_Box_Service',
			'AI_Initiator_Detector',
			'Action_Scheduler_Tracker',
			'Post_History_Column',
			'Post_Row_Actions',
			'Privacy_Data_Handler',
			'Privacy_Settings_Page',
			'License_Reminder_Service',
			'Mail_Failure_Tracker',
			'CLI_Origin_Detector',
			'Ask_Log_Service',
		];

		$this->assertEqualsCanonicalizing($expected_slugs, $actual_slugs);
	}
}
