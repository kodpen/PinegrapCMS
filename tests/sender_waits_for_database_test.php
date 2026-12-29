<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The senders that mark their row after an outside service answered: a
 * database restarted during the answer must not leave the row unmarked, or
 * the next run sends the same thing again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Whether every $send of the file is followed by the wait for the database
// before the first $mark after it.
function _sender_waits_check($file, $send, $mark, $times = 1)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$offset = 0;
	$found = 0;

	while (($start = strpos($source, $send, $offset)) !== false) {
		$end = strpos($source, $mark, $start);
		pg_assert_true($end !== false, $file . ': marked after the send');
		pg_assert_contains('pg_db_guard_wait_back(', substr($source, $start, (int) $end - $start), $file . ': waits before the mark');
		$offset = $start + strlen($send);
		$found++;
	}

	pg_assert_same($times, $found, $file . ': sends found');
}

function test_sender_waits_campaign_job_with_claims()
{
	_sender_waits_check('email_campaign_job.php', 'if (email($properties)) {', 'UPDATE email_recipients');
}

function test_sender_waits_campaign_job_with_table_locks()
{
	_sender_waits_check('email_campaign_job.php', "email(\$prepared['properties'])", 'UPDATE email_recipients');
}

function test_sender_waits_campaign_send_now()
{
	_sender_waits_check('send_email_campaign.php', 'email($properties);', 'UPDATE email_recipients');
	_sender_waits_check('send_email_campaign.php', 'if (!email($properties)) {', "complete = '1'");
}

function test_sender_waits_visitor_push_queue()
{
	_sender_waits_check('includes/fn/site_push.php', '= pg_site_push_deliver_many(', 'pg_site_push_sent_query(');
}

function test_sender_waits_device_wake()
{
	_sender_waits_check('includes/push.php', "api_http_request('POST', \$subscription['endpoint']", 'pg_push_subscription_delete(');
}

function test_sender_waits_webhooks()
{
	_sender_waits_check('includes/api/outbound/webhooks.php', "api_http_post(\$hook['url'], \$body, \$headers, 10)", 'DELETE FROM api_webhook_queue');
}

function test_sender_waits_chat_targets()
{
	_sender_waits_check('includes/fn/notify_channels.php', '$outcome = pg_notify_post($target, json_encode($payload', 'DELETE FROM api_webhook_queue');
}

function test_sender_waits_iys_consents()
{
	_sender_waits_check('includes/iys/client.php', 'pg_iys_call(pg_iys_consent_request(', 'break 2;');
}

function test_sender_waits_accountant_pack()
{
	_sender_waits_check('includes/erp/accountant.php', '$sent = email(array(', 'UPDATE erp_accountant_packages');
}

function test_sender_waits_overdue_customer_mails()
{
	_sender_waits_check('includes/erp/notify.php', '$sent = email(array(', "erp_overdue_stamp('customer_notified_at'");
}

function test_sender_waits_overdue_digest()
{
	_sender_waits_check('includes/erp/notify.php', "\$result['email'] = (bool) email(array(", "erp_overdue_stamp('overdue_notified_at'");
}

// The model's answer may take longer than the database keeps an idle
// connection: the first query after it died with it, and the answer (or the
// reason there was none) was lost.
function test_sender_waits_pinegrap_ai()
{
	// The wait is one function, for Pinegrap AI's calls and a model
	// assistant's alike.
	_sender_waits_check('includes/workspace/ai.php', 'function ws_ai_database_back()', 'function ws_ai_http(');

	$source = pg_test_function_source('ws_ai_http');
	$call = strpos($source, '= pg_curl_run($method, WS_AI_ENDPOINT . $path, $options);');
	$mark = strpos($source, 'ws_ai_usage_add($out);', (int) $call);

	pg_assert_true(($call !== false) && ($mark !== false), 'the call and what is written after it');
	pg_assert_contains('ws_ai_database_back();', substr($source, (int) $call, (int) $mark - (int) $call), 'waits before the mark');
}

function test_sender_waits_shipping_label()
{
	_sender_waits_check('includes/fn/shipment_labels.php', "pg_label_call(\$driver, 'create'", 'DELETE FROM shipment_labels');
}
