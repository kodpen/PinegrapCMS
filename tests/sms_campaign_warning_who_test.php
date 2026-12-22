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

// The SMS warning on the campaigns list points a user, who cannot open
// Settings, to who can.
function test_sms_campaign_warning_says_who_sets_it_up()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaigns.php');

	pg_assert_true(preg_match('/under Settings, Communication\.\'\) \. \(\(\$user\[\'role\'\] < 3\) \? \'\' : \' \' \. lang\(\'A manager can fix this\.\'\)\)/', $source) === 1);
}
