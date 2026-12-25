<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "SMS is not set up" warning of the campaigns list
 * (view_email_campaigns.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php';

// The SMS warning on the campaigns list points a user, who cannot open
// Settings, to who can.
function test_sms_campaign_warning_says_who_sets_it_up()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaigns.php');
	pg_assert_true(preg_match('/pg_messages_campaign_warnings\([^;]*\$user\[\'role\'\] < 3\s*\);/', $screen) === 1, 'the screen says who may open Settings');

	pg_assert_contains(lang('A manager can fix this.'), pg_messages_campaign_warnings(array('sms'), false, true, false), 'a user is pointed to a manager');
	pg_assert_same(false, strpos(pg_messages_campaign_warnings(array('sms'), false, true, true), lang('A manager can fix this.')), 'a manager is not');
}
