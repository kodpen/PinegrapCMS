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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/app_mail_send.php');

function app_mail_send_test_source($function)
{
	foreach (array('api_mail.php', 'api_mail_drafts.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$start = strpos($source, 'function ' . $function . '(');

		if ($start !== false) {
			$end = strpos($source, "\n}\n", $start);

			return substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));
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

// Application Access's daily limit: 1 to 500, 50 offered first.
function test_app_mail_send_daily_in()
{
	pg_assert_same(50, PG_APP_MAIL_SEND_DAILY_DEFAULT, 'the default');
	pg_assert_same(1, pg_app_mail_send_daily_in('1'), 'the lowest');
	pg_assert_same(500, pg_app_mail_send_daily_in(' 500 '), 'the highest');
	pg_assert_same(50, pg_app_mail_send_daily_in(50), 'a number');

	foreach (array('0', '501', '', '-3', '2.5', '1e2', 'x', null, array('5')) as $bad) {
		pg_assert_same(false, pg_app_mail_send_daily_in($bad), 'refused: ' . var_export($bad, true));
	}
}

// What the save writes: off clears both columns; on keeps the existing
// e-mail mailboxes and needs one at least and a limit within the bounds.
function test_app_mail_send_posted()
{
	$boxes = array(3, 7, 9);

	pg_assert_same(array('boxes' => '', 'daily' => 0), pg_app_mail_send_posted('', '3,7', '50', $boxes), 'off clears both');
	pg_assert_same(array('boxes' => '', 'daily' => 0), pg_app_mail_send_posted(null, '', '', $boxes), 'nothing posted: off');
	pg_assert_same(array('boxes' => '7,3', 'daily' => 20), pg_app_mail_send_posted('1', '7,3,4', '20', $boxes), 'an unknown box is dropped');
	pg_assert_same(array('error' => 'boxes'), pg_app_mail_send_posted('1', '4', '20', $boxes), 'no box left');
	pg_assert_same(array('error' => 'boxes'), pg_app_mail_send_posted('1', '', '20', $boxes), 'no box ticked');
	pg_assert_same(array('error' => 'daily'), pg_app_mail_send_posted('1', '3', '0', $boxes), 'a limit out of bounds');
	pg_assert_same(array('error' => 'boxes'), pg_app_mail_send_posted('1', array('3'), '20', $boxes), 'a list is not a box');
}

// A removed mailbox leaves the list; the rest keep their order.
function test_app_mail_send_keep()
{
	pg_assert_same('7,3', pg_app_mail_send_keep('7,5,3', array(3, 7)), 'the removed one goes');
	pg_assert_same('', pg_app_mail_send_keep('5', array(3)), 'none left');
	pg_assert_same('', pg_app_mail_send_keep('3', 'x'), 'no boxes');
}

// The Site Log's line: allowed (or changed), no longer allowed, or nothing.
function test_app_mail_send_change()
{
	$off = array('mail_send_boxes' => '', 'mail_send_daily' => 0);
	$on = array('mail_send_boxes' => '3,7', 'mail_send_daily' => 50);

	pg_assert_same('on', pg_app_mail_send_change($off, array('boxes' => '3', 'daily' => 50)), 'turned on');
	pg_assert_same('off', pg_app_mail_send_change($on, array('boxes' => '', 'daily' => 0)), 'turned off');
	pg_assert_same('', pg_app_mail_send_change($off, array('boxes' => '', 'daily' => 0)), 'stays off');
	pg_assert_same('', pg_app_mail_send_change($on, array('boxes' => '3,7', 'daily' => 50)), 'as before');
	pg_assert_same('on', pg_app_mail_send_change($on, array('boxes' => '3', 'daily' => 50)), 'a box less');
	pg_assert_same('on', pg_app_mail_send_change($on, array('boxes' => '3,7', 'daily' => 80)), 'another limit');
	pg_assert_same('on', pg_app_mail_send_change(array(), array('boxes' => '3', 'daily' => 5)), 'a row read before the upgrade');
}

// Removing a mailbox takes it out of every list and clears the limit of an
// application left with none.
function test_app_mail_send_drop_box_queries()
{
	$sql = pg_app_mail_send_drop_box_queries(5);

	pg_assert_same(2, count($sql), 'two queries');
	pg_assert_contains("'5'", $sql[0], 'the box');
	pg_assert_contains("',5,'", $sql[0], 'the box between commas');
	pg_assert_contains('FIND_IN_SET', $sql[0], 'only lists holding it');
	pg_assert_contains("mail_send_daily = 0 WHERE mail_send_boxes = ''", $sql[1], 'no box left: not allowed');
	pg_assert_same(array(), pg_app_mail_send_drop_box_queries('0 OR 1=1'), 'an id is a number');
}

// GET /auth/me: a person sends by their own rights; a key from its listed
// e-mail mailboxes while under its limit.
function test_app_mail_send_reach()
{
	pg_assert_same(array('as' => 'person', 'allowed' => true, 'box_ids' => null, 'daily_limit' => null, 'sent_today' => null),
		pg_app_mail_send_reach(true, array('mail_send_boxes' => '', 'mail_send_daily' => 0), array(1), 0), 'a device or connection');

	$app = array('mail_send_boxes' => '3,7,9', 'mail_send_daily' => 50);
	pg_assert_same(array('as' => 'application', 'allowed' => true, 'box_ids' => array(3, 9), 'daily_limit' => 50, 'sent_today' => 4),
		pg_app_mail_send_reach(false, $app, array(9, 3, 4), 4), 'listed e-mail boxes still there, in the stored order');
	pg_assert_false(pg_app_mail_send_reach(false, $app, array(3), 50)['allowed'], 'the limit reached');
	pg_assert_false(pg_app_mail_send_reach(false, $app, array(4), 0)['allowed'], 'no listed box left');
	pg_assert_same(array(), pg_app_mail_send_reach(false, array(), array(3), 0)['box_ids'], 'not allowed');
	pg_assert_false(pg_app_mail_send_reach(false, null, array(3), 0)['allowed'], 'no row read');
}

function test_app_mail_send_limit_reached()
{
	pg_assert_true(pg_app_mail_send_limit_reached(50, 50));
	pg_assert_true(pg_app_mail_send_limit_reached(50, 51));
	pg_assert_false(pg_app_mail_send_limit_reached(50, 49));
	pg_assert_false(pg_app_mail_send_limit_reached(0, 3), 'not allowed: nobody is told');
}

// One bell line a day: told at the refusal and by the mail that reaches the
// limit, found again by its sentence; the line, its place and its words.
function test_app_mail_send_limit_bell()
{
	pg_assert_contains('ws_api_mail_app_limit_tell(', app_mail_send_test_source('ws_api_mail_send_gate'), 'the refusal tells');
	pg_assert_contains('pg_app_mail_send_limit_reached(', app_mail_send_test_source('ws_api_mail_mark_sent_app'), 'the mail that reaches it tells');

	$tell = app_mail_send_test_source('ws_api_mail_app_limit_tell');
	pg_assert_contains("i.kind = 'mail_app_limit' AND i.created_at >= '\" . (int) strtotime('today')", $tell, 'once a day');
	pg_assert_contains("ws_notify(\$owner_id, 'mail_app_limit'", $tell, 'to the person the key acts for');
	pg_assert_contains("'separate' => true", $tell, 'a line of its own');

	pg_assert_true(in_array('mail_app_limit', pg_notification_mail_kinds(), true), 'the bell shows it with the Workspace off');
	pg_assert_contains("case 'mail_app_limit':", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php'), 'described');
	pg_assert_contains('mail_app_limit (an application key', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api.php'), 'named for applications');
}

// GET /auth/me carries mail_send with the scope that sends.
function test_app_mail_send_auth_me()
{
	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/account.php');
	pg_assert_contains("api_has_scope(api_current_scopes(), 'workspace:mail_send')", $account, 'only with the scope');
	pg_assert_contains("'mail_send'   => 'object?'", $account, 'in the schema');
	pg_assert_contains('pg_app_mail_send_reach(', app_mail_send_test_source('ws_api_mail_send_reach'));
}

// A failed query ends the request (pg_db_run()), so the columns of the
// 2026.11.0 step (11.0.295, whose ws_mail_items column may follow in a later
// pass) are asked for before they are read: before, a key's send route and
// its GET /auth/me stopped at "Query failed" instead of not being allowed,
// and so did Application Access and the removal of a mailbox.
function test_app_mail_send_waits_for_the_columns()
{
	$ready = app_mail_send_test_source('ws_api_mail_app_send_ready');
	pg_assert_contains("pg_schema_has('api_apps', 'mail_send_boxes')", $ready, 'the application\'s columns');
	pg_assert_contains("pg_schema_has('ws_mail_items', 'sent_app_id')", $ready, 'the item\'s column');

	foreach (array('ws_api_mail_send_gate' => 'SELECT mail_send_boxes', 'ws_api_mail_send_reach' => 'SELECT mail_send_boxes',
		'ws_api_mail_mark_sent_app' => 'UPDATE ws_mail_items SET sent_app_id') as $function => $read) {
		$source = app_mail_send_test_source($function);
		$guard = strpos($source, 'ws_api_mail_app_send_ready()');

		pg_assert_true(($guard !== false) && ($guard < strpos($source, $read)), $function . ': asked before the read');
	}

	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/app_mail_send_view.php');
	$count = substr($view, strpos($view, 'function api_app_mail_send_sent_today('));
	pg_assert_true(strpos($count, "pg_schema_has('ws_mail_items', 'sent_app_id')") < strpos($count, 'SELECT sent_app_id'), 'Application Access\'s count');

	$settings = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
	$drop = strpos($settings, 'pg_app_mail_send_drop_box_queries(');
	$guard = strrpos(substr($settings, 0, $drop), "pg_schema_has('api_apps', 'mail_send_boxes')");
	pg_assert_true(($guard !== false) && ($drop - $guard < 300), 'the removal of a mailbox');
}

// A dry run writes nothing: at the daily limit it is refused with 429 as the
// send would be, but the bell line is told by the call that sends, not by a
// rehearsal of it.
function test_app_mail_send_dry_run_tells_nobody()
{
	$gate = app_mail_send_test_source('ws_api_mail_send_gate');
	pg_assert_contains("if (!(function_exists('api_dry_run_requested') && api_dry_run_requested())) {\n            ws_api_mail_app_limit_tell(", $gate, 'the limit is told outside a dry run only');
	pg_assert_true(strpos($gate, 'ws_api_mail_app_limit_tell(') < strpos($gate, "api_fail(429, 'rate_limited'"), 'before the refusal');
}

// GET /auth/me names only the mailboxes a send would pass: listed for the
// application and ones its person may send from (ws_mail_send_boxes(): on,
// a working route, a channel they may answer in). Before, a listed box the
// person may not send from read as allowed and the send answered 403.
function test_app_mail_send_reach_names_the_person_boxes()
{
	$reach = app_mail_send_test_source('ws_api_mail_send_reach');
	pg_assert_contains('ws_mail_send_boxes(', $reach, 'the person\'s sendable boxes');
	pg_assert_true(strpos($reach, 'ws_api_mail_box_transports()') === false, 'not every e-mail mailbox of the site');
	pg_assert_contains("=== 'email'", $reach, 'e-mail boxes only');
}
