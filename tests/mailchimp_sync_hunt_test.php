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

// A line's product deleted since, or refused by the products' own sync, is
// posted again with the order: its refusal ended every run at that order.
function test_mailchimp_sync_hunt_refused_product_of_an_order_marks_the_order()
{
	$body = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync_orders()', 'function mailchimp_request(');
	$refused = strpos($body, 'if (pg_mailchimp_row_refused($response)) {');
	$stops = strpos($body, "if (\$response['status'] == 'error') {\n                        return \$response;");

	pg_assert_true(($refused !== false) && ($stops !== false) && ($refused < $stops), 'a refusal is looked at before the run is stopped');
	pg_assert_same(2, preg_match_all('/mailchimp_sync_error = \'1\' WHERE id = [^;]*;\s*continue 2;/', $body), 'the order is marked and the next one taken, also when the product was refused earlier in the run');
}

function test_mailchimp_sync_hunt_answers_read_without_unchecked_keys()
{
	pg_assert_same(array('get', null), pg_mailchimp_request_method_data(array('path' => '/ping')));
	pg_assert_same(array('patch', array('a' => 1)), pg_mailchimp_request_method_data(array('method' => 'patch', 'data' => array('a' => 1))));

	pg_assert_same('B', pg_mailchimp_self_gift(array('merge_fields' => array('SELF_GIFT' => 'b'))));
	pg_assert_same('', pg_mailchimp_self_gift(array('merge_fields' => array())));
	pg_assert_same('', pg_mailchimp_self_gift(null));

	$request = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_request(', 'function mailchimp_request_all(');
	pg_assert_same(0, preg_match('/\$request\[\'(method|data)\'\]/', $request), 'method and data are read through the helper');

	$orders = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync_orders()', 'function mailchimp_request(');
	pg_assert_true(strpos($orders, "is_array(\$product_group) && (\$product_group['display_type'] == 'select')") !== false, 'a line whose product is in no group reads no key of false');
	pg_assert_true(strpos($orders, 'pg_mailchimp_self_gift(') !== false, 'SELF_GIFT read through the helper');

	$check = mailchimp_sync_hunt_test_source('includes/fn/mailchimp_settings.php', 'function pg_mailchimp_settings_check(', 'function pg_mailchimp_store_list_refused(');
	pg_assert_same(0, substr_count($check, "\$answer['mailchimp_response']['status'] == 404"), 'a store read that timed out reads no missing key');
}

// A customer known by phone alone: MailChimp knows a customer by the address,
// so such orders would be one customer, refused on each of them.
function test_mailchimp_sync_hunt_order_without_an_address_is_not_sent()
{
	pg_assert_true(pg_mailchimp_customer_sendable('a@example.test'));
	pg_assert_false(pg_mailchimp_customer_sendable(''));
	pg_assert_false(pg_mailchimp_customer_sendable(' '));
	pg_assert_false(pg_mailchimp_customer_sendable(null));

	$orders = mailchimp_sync_hunt_test_source('mailchimp.php', 'function mailchimp_sync_orders()', 'function mailchimp_request(');
	$check = strpos($orders, "if (!pg_mailchimp_customer_sendable(\$mailchimp_order['customer']['email_address']))");
	pg_assert_true($check !== false, 'the sync asks');
	pg_assert_true($check < strpos($orders, 'ORDER BY timestamp DESC'), 'before an opt-in is read by an empty address');
	pg_assert_contains('SET mailchimp_sync_timestamp', substr($orders, (int) $check, 300), 'and marks the order, so it does not come back every run');
}
