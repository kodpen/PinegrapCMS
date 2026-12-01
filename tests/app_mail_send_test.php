<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application key that may send Workspace e-mail by itself
 * (includes/fn/app_mail_send.php and ws_api_mail_send_gate()): the stored
 * mailbox list, the verdict, the gate's answers on the three send routes and
 * the out item's application.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/app_mail_send.php');

function app_mail_send_test_source($function)
{
	foreach (array('api_mail.php', 'api_mail_drafts.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$start = strpos($source, 'function ' . $function . '(');

		if ($start !== false) {
			$end = strpos($source, "\n}\n", $start);

			return substr($source, $start, ($end === false) ? null : ($end - $start));
		}
	}

	return '';
}

function test_app_mail_send_boxes()
{
	pg_assert_same(array(), pg_app_mail_send_boxes(''), 'empty: none');
	pg_assert_same(array(), pg_app_mail_send_boxes(null), 'no column: none');
	pg_assert_same(array(3, 7), pg_app_mail_send_boxes(' 3, 7,3,,0,-2,x,1.5 '), 'positive ids once, in order');
	pg_assert_same(array(4), pg_app_mail_send_boxes(4), 'one id');
}

function test_app_mail_send_verdict()
{
	$app = array('mail_send_boxes' => '3,7', 'mail_send_daily' => 20);

	pg_assert_same('allowed', pg_app_mail_send_verdict($app, 3, 0), 'a listed box under the limit');
	pg_assert_same('allowed', pg_app_mail_send_verdict($app, 7, 19), 'the last mail of the day');
	pg_assert_same('daily', pg_app_mail_send_verdict($app, 7, 20), 'the limit reached');
	pg_assert_same('daily', pg_app_mail_send_verdict($app, 7, 25), 'past the limit');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict($app, 5, 0), 'a box not listed');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict($app, 0, 0), 'no box');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict(array('mail_send_boxes' => '', 'mail_send_daily' => 20), 3, 0), 'no list');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict(array(), 3, 0), 'a site before the upgrade');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict(null, 3, 0), 'no row');
	pg_assert_same('daily', pg_app_mail_send_verdict(array('mail_send_boxes' => '3', 'mail_send_daily' => 0), 3, 0), 'a limit of 0 lets none through');
	pg_assert_same('not_allowed', pg_app_mail_send_verdict(array('mail_send_boxes' => '3', 'mail_send_daily' => 0), 4, 99), 'the box is asked before the limit');
}

// The three send routes ask the gate with their mailbox before the rehearsal
// and the send; the gate answers with the plan's words.
function test_app_mail_send_gate_on_the_routes()
{
	$routes = array(
		'ws_api_mail_conversations_reply' => array("ws_api_mail_send_gate((int) \$conversation['box_id'])", 'api_dry_run_stop('),
		'ws_api_mail_messages_send'       => array("ws_api_mail_send_gate((int) (\$params['box_id'] ?? 0))", 'ws_api_mail_send_checked('),
		'ws_api_mail_drafts_send'         => array("ws_api_mail_send_gate((int) \$draft['box_id'])", 'ws_api_mail_send_checked('),
	);

	foreach ($routes as $handler => $calls) {
		$source = app_mail_send_test_source($handler);
		$gate = strpos($source, $calls[0]);
		$next = strpos($source, $calls[1]);

		pg_assert_true(($gate !== false) && ($next !== false) && ($gate < $next), $handler . ': the gate with the mailbox comes first');
	}

	// The reply's WhatsApp path comes after the gate, which keeps it closed to a key.
	$reply = app_mail_send_test_source('ws_api_mail_conversations_reply');
	pg_assert_true(strpos($reply, 'ws_api_mail_send_gate(') < strpos($reply, 'ws_api_mail_phone_reply('), 'WhatsApp after the gate');

	$gate = app_mail_send_test_source('ws_api_mail_send_gate');
	pg_assert_contains("api_fail(403, 'forbidden', lang('This application is not allowed to send e-mail from this mailbox by itself; keep a draft, or ask an administrator to allow it in Application Access.'))", $gate, 'the refusal');
	pg_assert_contains("api_fail(429, 'rate_limited'", $gate, 'the daily limit');
	pg_assert_true(strpos($gate, 'api_current_device() !== null') < strpos($gate, 'pg_app_mail_send_verdict('), 'a device session or a connection passes before the key\'s rule');
}

// The out item names the key's application, which the day's count reads.
function test_app_mail_send_out_item_names_the_application()
{
	pg_assert_contains('ws_api_mail_mark_sent_app(', app_mail_send_test_source('ws_api_mail_send_checked'), 'a new mail, a draft, a queued answer');
	pg_assert_contains('ws_api_mail_mark_sent_app(', app_mail_send_test_source('ws_api_mail_conversations_reply'), 'a direct answer');
	pg_assert_contains('api_current_device() !== null', app_mail_send_test_source('ws_api_mail_mark_sent_app'), 'a person\'s session leaves it 0');

	$count = app_mail_send_test_source('ws_api_mail_app_sent_today');
	pg_assert_contains('sent_app_id', $count, 'the application\'s items');
	pg_assert_contains("direction = 'out'", $count, 'out items only');
	pg_assert_contains("strtotime('today')", $count, 'the site\'s calendar day');
	pg_assert_true(strpos($count, 'send_state') === false, 'failed ones included');
}
