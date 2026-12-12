<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the cron jobs which draw a page as an e-mail define
 * REQUEST_URL first. Run from cron there is no request, so init.php defines
 * none; a page holding a custom form (the starter footer's newsletter form)
 * reads it for the form's send_to and stopped the job with a fatal error.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Whether the script defines REQUEST_URL before each of the given marks.
 *
 * @param string $script
 * @param array  $marks
 */
function _cron_page_render_guard_before($script, $marks)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);
	$guard = strpos($source, "if (!defined('REQUEST_URL')) {");

	pg_assert_true($guard !== false, $script . ' defines REQUEST_URL when no request did');

	foreach ($marks as $mark) {
		$at = strpos($source, $mark);

		pg_assert_true(($guard !== false) && ($at !== false) && ($guard < $at), $script . ': before ' . $mark);
	}
}

function test_recurring_payment_job_disabled_page_renders_without_a_request()
{
	// The renewals mail their receipts too, so the guard comes before them.
	_cron_page_render_guard_before('recurring_payment_job.php', array(
		'pg_subscription_renewals_run(',
		"get_page_content(\$recurring_profile['recurring_profile_disabled_email_page_id']",
	));
}

function test_workspace_recurring_job_page_mail_renders_without_a_request()
{
	// A scheduled flow's e-mail action may send a page (ws_scheduled_do()).
	_cron_page_render_guard_before('workspace_recurring_job.php', array('ws_scheduled_run('));
}

function test_general_job_renders_pages_without_a_request()
{
	// The general job runs the same flows and dispatches the other jobs.
	_cron_page_render_guard_before('job.php', array('$comments = db_items(', 'ws_scheduled_run('));
}
