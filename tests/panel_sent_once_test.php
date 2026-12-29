<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a panel write sent again after its answer was lost
 * (includes/panel/sent_once.php) and the browser's half of it
 * (assets/js/workspace_send_key.js): one key for one write, per person, and
 * a new key once an answer came. The Node part is skipped without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');
require_once(__DIR__ . '/workspace_agent_card_js_test.php');

function test_panel_sent_once_slot_is_one_per_person_action_and_key()
{
	$key = str_repeat('a1', 16);
	$slot = pg_panel_sent_once_slot('ws_send', array('send_key' => $key), 7);

	pg_assert_same(64, strlen($slot), 'a name that fits idem_key');
	pg_assert_same($slot, pg_panel_sent_once_slot('ws_send', array('send_key' => $key, 'body' => 'x'), 7), 'the same write');
	pg_assert_true($slot !== pg_panel_sent_once_slot('ws_send', array('send_key' => $key), 8), 'another person');
	pg_assert_true($slot !== pg_panel_sent_once_slot('ws_task_save', array('send_key' => $key), 7), 'another action');
}

function test_panel_sent_once_takes_no_other_request()
{
	$key = str_repeat('a1', 16);

	pg_assert_same('', pg_panel_sent_once_slot('ws_send', array(), 7), 'no key');
	pg_assert_same('', pg_panel_sent_once_slot('ws_send', array('send_key' => array($key)), 7), 'a list');
	pg_assert_same('', pg_panel_sent_once_slot('ws_send', array('send_key' => 'short'), 7), 'too short');
	pg_assert_same('', pg_panel_sent_once_slot('ws_send', array('send_key' => $key . "\n"), 7), 'a line break');
	pg_assert_same('', pg_panel_sent_once_slot('ws_sync', array('send_key' => $key), 7), 'a reading action');
	pg_assert_same('', pg_panel_sent_once_slot('ws_send', array('send_key' => $key), 0), 'nobody signed in');
}

function test_panel_sent_once_runs_without_a_key()
{
	$runs = 0;
	$answer = pg_panel_sent_once('ws_send', array('body' => 'x'), 7, function () use (&$runs) {
		$runs++;

		return array('status' => 'success');
	});

	pg_assert_same(array('status' => 'success'), $answer);
	pg_assert_same(1, $runs);
}

function test_panel_sent_once_decision()
{
	pg_assert_same('run', pg_panel_sent_once_decision(null, 5000), 'nothing on file');
	pg_assert_same('wait', pg_panel_sent_once_decision(array('status_code' => '0', 'created_timestamp' => '4990'), 5000), 'the first one still runs');
	pg_assert_same('run', pg_panel_sent_once_decision(array('status_code' => '0', 'created_timestamp' => '4000'), 5000), 'one that never answered');
	pg_assert_same('answer', pg_panel_sent_once_decision(array('status_code' => '200', 'created_timestamp' => '4500'), 5000), 'answered');
	pg_assert_same('run', pg_panel_sent_once_decision(array('status_code' => '200', 'created_timestamp' => '1000'), 5000), 'too long ago');
}

// A phone in a garden loses the line after the server wrote: each of these
// makes a row somebody is billed, asked or reminded by.
function test_panel_sent_once_keeps_what_a_task_and_a_job_gain()
{
	$actions = array('ws_approval_create', 'ws_channel_create', 'ws_record_create', 'ws_task_approval_create', 'ws_task_item_add', 'ws_task_note_add', 'ws_task_time_add');

	pg_assert_same(array(), array_values(array_diff($actions, pg_panel_sent_once_actions())));

	foreach ($actions as $action) {
		pg_assert_true(pg_panel_sent_once_slot($action, array('send_key' => str_repeat('ab', 16)), 7) !== '', $action);
	}
}

// Each of these made a second message, task, draft or poll.
function test_panel_sent_once_keeps_a_forward_a_followup_a_flow_and_a_poll()
{
	pg_assert_same(array(), array_values(array_diff(
		array('ws_channel_customer_followup', 'ws_contact_followup', 'ws_flow_create', 'ws_forward', 'ws_poll_again', 'ws_template_apply'),
		pg_panel_sent_once_actions())));
}

// "Remind me" on Hot Contacts asks through the keeper, whose script is loaded
// before its own.
function test_panel_sent_once_remind_me_carries_a_key()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_hot_contacts.js');
	pg_assert_contains('window.PGWsSendKey.keeper()', $script);
	pg_assert_contains('send_key: key', $script);

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
	$keeper = strpos($page, '/assets/js/workspace_send_key.js?v=');
	pg_assert_true(($keeper !== false) && ($keeper < strpos($page, '/assets/js/pg_hot_contacts.js?v=')), 'the keeper is loaded first');
}

function test_panel_sent_once_answers_every_workspace_action()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/workspace.php');

	pg_assert_contains('respond(pg_panel_sent_once($action, $request, (int) USER_ID,', $source);
	pg_assert_true(strpos($source, 'validate_token()') < strpos($source, 'pg_panel_sent_once('), 'the form token is asked first');
}

// Runs a script with the module as K; its JSON, or null without Node.
function panel_sent_once_test_node($script)
{
	return workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });
var K = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . ');
function lost() { var e = new Error("line"); e.lost = true; return Promise.reject(e); }
' . $script);
}

function test_workspace_send_key_takes_the_servers_actions()
{
	// The Page Design Studio's save names itself (style_designer.src.js).
	$actions = array_values(array_diff(pg_panel_sent_once_actions(), array('design_save')));
	$taken = panel_sent_once_test_node('console.log(JSON.stringify(' . json_encode(array_merge($actions, array('ws_sync', 'ws_task_status'))) . '.map(K.takes)));');

	if ($taken !== null) {
		pg_assert_same(array_merge(array_fill(0, count($actions), true), array(false, false)), $taken);
	}
}

function test_workspace_send_key_keeps_the_key_through_a_refusal_after_a_loss()
{
	$seen = panel_sent_once_test_node('
var keys = [], keeper = K.keeper(1);
function never(key) { keys.push(key); return lost(); }
function answered(key) { keys.push(key); return Promise.resolve("ok"); }
function refused(key) { keys.push(key); return Promise.reject(new Error("no")); }
function quiet() {}
keeper.send("a", never).catch(quiet).then(function () { return keeper.send("a", refused); }).catch(quiet).then(function () {
	return keeper.send("a", answered);
}).then(function () { return keeper.send("a", answered); }).then(function () { console.log(JSON.stringify(keys)); });
');

	if ($seen === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(5, count($seen));
	pg_assert_same(1, count(array_unique(array_slice($seen, 0, 4))), 'the sign-in was refused, not the write');
	pg_assert_true($seen[4] !== $seen[3], 'the answer ends the key');
}

function test_workspace_send_key_keeps_the_key_of_a_lost_write()
{
	$seen = panel_sent_once_test_node('
var keeper = K.keeper({ again: 1 });
var keys = [];
function always(key) { keys.push(key); return lost(); }
function answered(key) { keys.push(key); return Promise.resolve("ok"); }
function refused(key) { keys.push(key); return Promise.reject(new Error("no")); }
keeper.send("a", always).catch(function (e) { return e.lost; }).then(function (told) {
	return keeper.send("b", answered).then(function () { return keeper.send("a", answered); }).then(function () {
		return keeper.send("a", refused).catch(function () {});
	}).then(function () {
		console.log(JSON.stringify({
			told: told,
			sent: keys.length,
			long: /^[0-9a-f]{32}$/.test(keys[0]),
			again: keys[1] === keys[0],
			other: keys[2] !== keys[0],
			byHand: keys[3] === keys[0],
			afterAnswer: keys[4] !== keys[0]
		}));
	});
});');

	if ($seen !== null) {
		pg_assert_same(array('told' => true, 'sent' => 5, 'long' => true, 'again' => true, 'other' => true, 'byHand' => true, 'afterAnswer' => true), $seen);
	}
}

function test_workspace_send_key_forgets_after_a_while()
{
	$seen = panel_sent_once_test_node('
var clock = 0;
var keeper = K.keeper({ again: 1, now: function () { return clock; } });
var keys = [];
keeper.send("a", function (key) { keys.push(key); return lost(); }).catch(function () {
	clock = 700000;
	return keeper.send("a", function (key) { keys.push(key); return Promise.resolve(); });
}).then(function () { console.log(JSON.stringify(keys[2] !== keys[0])); });');

	if ($seen !== null) {
		pg_assert_same(true, $seen);
	}
}
