<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MailChimp sync of the general job: the running flag is
 * cleared when a run throws, a cancelled order is never sent as a purchase,
 * a product MailChimp refuses does not stop every later run, and the
 * answers are read without unchecked keys. No database and no MailChimp.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_sync.php');

function mailchimp_sync_hunt_test_source($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);
	$end = strpos($source, $to, ($start === false) ? 0 : $start);

	pg_assert_true(($start !== false) && ($end !== false), $from . ' found');

	return (string) substr($source, (int) $start, (int) $end - (int) $start);
}

function test_mailchimp_sync_hunt_flag_is_cleared_when_a_run_throws()
{
	$body = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync()', 'function mailchimp_sync_opt_outs(');

	pg_assert_same(1, preg_match('/try\s*\{.*mailchimp_sync_products\(\).*\}\s*finally\s*\{\s*db\("UPDATE config SET mailchimp_sync_running = \'0\'"\);/s', $body), 'the flag is cleared in a finally block around the sync');
}

function test_mailchimp_sync_hunt_only_placed_orders_count()
{
	pg_assert_same("orders.status IN ('complete', 'exported')", pg_mailchimp_order_status_sql());

	$body = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync_orders()', 'function mailchimp_request(');

	pg_assert_same(0, preg_match("/status != 'incomplete'/", $body), 'no cancelled order is picked or counted');
	pg_assert_same(2, substr_count($body, 'pg_mailchimp_order_status_sql()'), 'the orders picked and the customer totals both read placed orders');
}

function test_mailchimp_sync_hunt_row_refusal_is_told_apart()
{
	pg_assert_true(pg_mailchimp_row_refused(array('status' => 'error', 'mailchimp_response' => array('status' => 400, 'title' => 'Invalid Resource'))), 'a 400 refuses the row');
	pg_assert_true(!pg_mailchimp_row_refused(array('status' => 'error', 'mailchimp_response' => array('status' => 401))), 'a refused key stops the run');
	pg_assert_true(!pg_mailchimp_row_refused(array('status' => 'error', 'mailchimp_response' => array('status' => 500))), 'a server error stops the run');
	pg_assert_true(!pg_mailchimp_row_refused(array('status' => 'error', 'message' => 'cURL')), 'a timeout stops the run');
	pg_assert_true(!pg_mailchimp_row_refused(array('status' => 'success', 'mailchimp_response' => array())), 'a success is no refusal');

	$body = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync_products()', 'function mailchimp_sync_orders(');

	pg_assert_same(3, substr_count($body, 'pg_mailchimp_row_refused($response)'), 'a group, a product and a variant refused are passed over');
}
