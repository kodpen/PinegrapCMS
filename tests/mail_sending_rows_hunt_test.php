<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › E-mail sending rows: the campaign job switch read and
 * written as the job reads it, and the ways sheet's choice of an account
 * beside a sending service that cannot send.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php';

// The job runs on every value email_campaign_job_enabled() takes as on; the
// switch and its row must say on for each of them.
function test_mail_sending_rows_hunt_job_value_read_as_the_job_reads_it()
{
	foreach (array(true, 1, '1', 'true', 'TRUE', ' True ') as $value) {
		pg_assert_true(email_campaign_job_value_enabled($value), var_export($value, true) . ' runs the job');
	}

	foreach (array(false, 0, '0', 'false', 'FALSE', '', 'no') as $value) {
		pg_assert_true(!email_campaign_job_value_enabled($value), var_export($value, true) . ' leaves the job off');
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/mail_sending.php');
	pg_assert_true(strpos($screen, '$mail_campaign_on = email_campaign_job_enabled();') !== false, 'the switch reads the job\'s own test');
}

// A save writes one boolean define, whatever form the old one had: a second
// define beside an unquoted 1 was ignored by PHP and the job never went off.
function test_mail_sending_rows_hunt_job_define_rewritten_from_any_form()
{
	$cases = array(
		"<?php\ndefine('EMAIL_CAMPAIGN_JOB', 1);\ndefine('X', 'y');\n",
		"<?php\ndefine('EMAIL_CAMPAIGN_JOB', '1');\ndefine('X', 'y');\n",
		"<?php\ndefine( 'EMAIL_CAMPAIGN_JOB' , TRUE );\ndefine('X', 'y');\n",
		"<?php\ndefine('EMAIL_CAMPAIGN_JOB', true);\ndefine('X', 'y');\n",
		"<?php\ndefine('X', 'y');\n",
	);

	foreach ($cases as $content) {
		foreach (array(true, false) as $on) {
			$written = pg_mail_settings_job_define($content, $on);

			pg_assert_same(1, preg_match_all("/EMAIL_CAMPAIGN_JOB/", $written), 'one define in ' . var_export($content, true));
			pg_assert_true(strpos($written, "define('EMAIL_CAMPAIGN_JOB', " . ($on ? 'true' : 'false') . ');') !== false, 'the boolean written');
			pg_assert_true(strpos($written, "define('X', 'y');") !== false, 'the next define kept');
		}
	}
}
