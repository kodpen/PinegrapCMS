<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the questions an open screen asks by itself on a server whose
 * workers are all busy: one at a time and none in a hidden tab
 * (pg_one_at_a_time() and pg_poll_while_visible() in backend.src.js, and the
 * screens with a timer of their own), a dashboard whose refresh failed, and
 * how many web requests may wait for an assistant or an agent
 * (includes/workspace/run_lock.php). The Node parts are skipped where Node
 * cannot run.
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
require_once(__DIR__ . '/helpers/php_run.php');

// One "function name(" of a script, up to the closing brace at its own
// indent; '' when it is not there.
function open_screens_test_function($path, $name)
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path));

	return preg_match('/^( *)function ' . $name . '\([^)]*\) ?\{\n.*?\n\1\}\n/ms', $source, $found) ? $found[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node, array('error' => ...) when it failed.
function open_screens_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgopen') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$read = json_decode(implode("\n", $out), true);

	return (($code !== 0) || ($read === null)) ? array('error' => implode("\n", $out)) : $read;
}

// A page whose clock and timers the test moves: run(ms) lets time pass,
// sight(on) hides the tab or shows it.
function open_screens_test_page()
{
	return <<<'JS'
var now = 1000000, timers = [], ids = 0, heard = [];
Date.now = function () { return now; };
global.window = global;
global.setInterval = function (fn, ms) { timers.push({ id: ++ids, at: now + ms, every: ms, fn: fn }); return ids; };
global.setTimeout = function (fn, ms) { timers.push({ id: ++ids, at: now + ms, every: 0, fn: fn }); return ids; };
global.clearInterval = global.clearTimeout = function (id) { timers = timers.filter(function (one) { return one.id !== id; }); };
global.document = { hidden: false, addEventListener: function (name, fn) { heard.push(fn); } };
function sight(on) { document.hidden = !on; heard.forEach(function (fn) { fn(); }); }
async function run(ms) {
    for (var n = 0; n < 8; n++) { await null; }
    for (var end = now + ms; ;) {
        var due = timers.filter(function (one) { return one.at <= end; }).sort(function (a, b) { return a.at - b.at; })[0];
        if (!due) { now = end; return; }
        now = due.at;
        if (due.every) { due.at += due.every; } else { timers.splice(timers.indexOf(due), 1); }
        due.fn();
        for (var i = 0; i < 8; i++) { await null; }
    }
}
JS
		. "\n" . open_screens_test_function('assets/js/backend.src.js', 'pg_one_at_a_time')
		. open_screens_test_function('assets/js/backend.src.js', 'pg_poll_while_visible')
		. "global.pg_one_at_a_time = pg_one_at_a_time;\n";
}

function test_open_screens_poll_waits_for_its_answer()
{
	$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
(async function () {
    var asked = 0, answer = null, out = {};
    pg_poll_while_visible(function () { asked++; return new Promise(function (yes, no) { answer = { yes: yes, no: no }; }); }, 20000);
    await run(20000); out.first = asked;
    await run(60000); out.whileOut = asked;
    answer.yes(); await run(20000); out.answered = asked;
    answer.no(new Error('503')); await run(20000); out.refused = asked;
    await run(140000); out.lost = asked;
    answer.yes(); await run(1);
    sight(false); await run(200000); out.hidden = asked - out.lost;
    sight(true); await run(1); out.back = asked - out.lost;
    sight(false); sight(true); sight(false); sight(true); await run(1); out.flipped = asked - out.lost;
    sight(false); await run(30000); sight(true); await run(1); out.slept = asked - out.lost;
    var plain = 0;
    pg_poll_while_visible(function () { plain++; }, 1000);
    await run(3000); out.plain = plain;
    console.log(JSON.stringify(out));
})();
JS
	);

	if ($read === null) {
		return;
	}

	pg_assert_same(array(
		'first' => 1, 'whileOut' => 1, 'answered' => 2, 'refused' => 3, 'lost' => 4,
		'hidden' => 0, 'back' => 1, 'flipped' => 1, 'slept' => 2, 'plain' => 3,
	), $read, 'one question at a time, none in a hidden tab, a lost one after two minutes');
}

function test_open_screens_timers_ask_one_at_a_time()
{
	$backend = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$bell = open_screens_test_function('assets/js/backend.src.js', 'check_unread_notifications');

	pg_assert_contains('return $.ajax({', $bell, 'the bell tells when it was answered');
	pg_assert_same(1, preg_match("~pg_poll_while_visible\(function \(\) \{\s*return check_unread_notifications\('scheduled_check'\);~", $backend), 'the bell\'s timer waits for it');
	pg_assert_true(strpos($backend, 'return pg_token_ajax({ action: "user_online_check" });') !== false, 'the heartbeat');
	pg_assert_same(1, preg_match("~pg_poll_while_visible\(function \(\) \{\s*return pg_push_send\('chat_unread_check'~", $backend), 'the chat\'s count');

	foreach (array(
		'assets/js/event_check_in.js' => 'window.pg_poll_while_visible(readCounts, 15000);',
		'assets/js/site_keeper.js' => "window.pg_poll_while_visible(function () {\n            return window.pgTokenFetch({ action: 'ws_site_keeper_question' })",
		'assets/js/style_designer.src.js' => 'window.pg_one_at_a_time(function () { return _collabBeatNow(); });',
		'assets/js/workspace.js' => 'window.pg_poll_while_visible(function () { return loadList(false, true); }, 30000);',
		'assets/js/pg_dash.js' => 'window.pg_poll_while_visible(refresh, seconds * 1000);',
		'assets/js/chat_backend.src.js' => 'window.pg_one_at_a_time(refreshLists);',
		'welcome.php' => 'pg_one_at_a_time(pg_widgets_tick);',
	) as $path => $text) {
		pg_assert_true(strpos(str_replace("\r\n", "\n", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path)), $text) !== false, $path);
	}
}

function test_open_screens_note_look_waits_for_its_answer()
{
	$source = str_replace("\r\n", "\n", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	// The notes screen's own poll(), the one that reads the open note.
	if (!preg_match('/^        var pollAt = 0;\n\n        function poll\(\) \{\n.*?\n        \}\n/ms', $source, $poll)) {
		pg_assert_true(false, 'the open note\'s look remembers when it was asked');

		return;
	}

	$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
var pollTimer = 0, claudeWaiting = true, current = { id: 5 }, dirty = false, saving = false, asked = 0, answers = [];
function api() { asked++; return new Promise(function (yes, no) { answers.push({ yes: yes, no: no }); }); }
function newer() { return false; }
function claudeCheck() {}
function lockCtx() { return null; }
JS
	. $poll[0] . <<<'JS'
(async function () {
    var out = {};
    poll(); await run(60000); out.whileOut = asked;
    answers[0].yes({ note: {} }); await run(5000); out.answered = asked;
    answers[1].no(new Error('503')); await run(5000); out.refused = asked;
    await run(121000); out.lost = asked;
    console.log(JSON.stringify(out));
})();
JS
	);

	if ($read !== null) {
		pg_assert_same(array('whileOut' => 1, 'answered' => 2, 'refused' => 3, 'lost' => 4), $read, 'no second look beside one still out');
	}
}

function test_open_screens_site_chat_looks_once()
{
	// The page serves the twin kept by hand beside the source.
	$twin = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.min.js');
	$from = (int) strpos($twin, 'function de(e,t,n){');
	$scripts = array(
		'chat_site.src.js' => open_screens_test_function('chat_site.src.js', 'api'),
		'chat_site.min.js' => substr($twin, $from, (int) strpos($twin, 'function pe(', $from) - $from) . "\nvar a = config, i = STR, api = de;\n",
	);

	foreach ($scripts as $name => $script) {
		$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
var sent = [], config = { token: 't', api_url: '/api.php' }, STR = {};
document.documentElement = { getAttribute: function () { return ''; } };
global.XMLHttpRequest = function () { sent.push(this); this.open = this.setRequestHeader = this.send = function () {}; };
function back(one, text) { one.readyState = 4; one.responseText = text; one.onreadystatechange(); }
JS
		. "\n" . $script . <<<'JS'
var out = {};
api('site_chat_poll', { conversation_id: 3 }); api('site_chat_poll', { conversation_id: 3 }); out.twice = sent.length;
api('site_chat_poll', { conversation_id: 4 }); out.other = sent.length;
api('chat_send', { conversation_id: 3 }); api('chat_send', { conversation_id: 3 }); out.sends = sent.length;
back(sent[0], '<html>busy</html>'); api('site_chat_poll', { conversation_id: 3 }); out.back = sent.length;
now += 121000; api('site_chat_poll', { conversation_id: 3 }); out.lost = sent.length;
console.log(JSON.stringify(out));
JS
		);

		if ($read !== null) {
			pg_assert_same(array('twice' => 1, 'other' => 2, 'sends' => 4, 'back' => 5, 'lost' => 6), $read, $name . ': a look waits for the one before it, a message does not');
		}
	}
}

function test_open_screens_staff_chat_looks_once()
{
	$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
var asked = 0, answer = null, state = { open: true, conversation: { id: 3 } };
function pollConversation() { asked++; return new Promise(function (yes) { answer = yes; }); }
JS
	. open_screens_test_function('assets/js/chat_backend.src.js', 'pollOne') . <<<'JS'
(async function () {
    var out = {};
    pollOne(); pollOne(); out.twice = asked;
    answer(); await run(1); pollOne(); out.answered = asked;
    state.conversation = { id: 4 }; pollOne(); out.other = asked;
    console.log(JSON.stringify(out));
})();
JS
	);

	if ($read !== null) {
		pg_assert_same(array('twice' => 1, 'answered' => 2, 'other' => 3), $read, 'one look for each conversation');
	}
}

function test_open_screens_activity_tab_asks_nothing_when_hidden()
{
	$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
var EVERY = 60000, asked = 0;
function wantsRead() { return true; }
function read() { asked++; return Promise.resolve(); }
JS
	. open_screens_test_function('assets/js/workspace_channel_activity.js', 'tick') . <<<'JS'
(async function () {
    var out = {};
    tick({ ticker: 0 });
    await run(120000); out.seen = asked;
    document.hidden = true; await run(3600000); out.hidden = asked - out.seen;
    document.hidden = false; await run(60000); out.back = asked - out.seen;
    console.log(JSON.stringify(out));
})();
JS
	);

	if ($read !== null) {
		pg_assert_same(array('seen' => 2, 'hidden' => 0, 'back' => 1), $read, 'an hour in a hidden tab costs nothing');
	}
}

function test_open_screens_dashboard_keeps_its_figures()
{
	$read = open_screens_test_node(open_screens_test_page() . <<<'JS'
var drawn = [], settle = null;
var config = { cards: { visitors: {}, mail: {} } }, pgDash = {}, partsRead = {};
var frames = { visitors: { drawn: true }, mail: { drawn: false } };
var entries = [{ id: 'visitors', per: 1 }, { id: 'mail', per: 1 }];
function partsNow() { return {}; }
function draw(id, answer) { drawn.push(id + ':' + answer.status); }
var $ = { ajax: function () {
    var kept = { done: function (fn) { kept.yes = fn; return kept; }, fail: function (fn) { kept.no = fn; return kept; } };
    return settle = kept;
} };
function told() { var was = drawn.join(' '); drawn = []; return was; }
JS
	. open_screens_test_function('assets/js/pg_dash.js', 'load') . <<<'JS'
var out = {};
load(entries, true); settle.no(); out.refreshFailed = told();
load(entries, true); settle.yes({ cards: { visitors: { status: 'error' }, mail: { status: 'success', data: {} } } }); out.cardFailed = told();
load(entries, true); settle.yes({ cards: { visitors: { status: 'denied' }, mail: { status: 'success', data: {} } } }); out.denied = told();
load(entries); settle.no(); out.pressed = told();
console.log(JSON.stringify(out));
JS
	);

	if ($read !== null) {
		pg_assert_same(array(
			'refreshFailed' => 'mail:error',
			'cardFailed'    => 'mail:success',
			'denied'        => 'visitors:denied mail:success',
			'pressed'       => 'visitors:error mail:error',
		), $read, 'a refresh nobody pressed for takes no figure away');
	}

	pg_assert_contains("item.drawn = (answer.status === \"success\");", open_screens_test_function('assets/js/pg_dash.js', 'draw'), 'a card knows that it was drawn');
	pg_assert_contains('pgDash.reload(current.entry, true);', open_screens_test_function('assets/js/pg_dash_cards_launch.js', 'redraw'), 'the launch card is looked at again the same way');
}

function test_open_screens_old_dashboard_asks_no_card_alone_of_a_busy_server()
{
	$read = open_screens_test_node(<<<'JS'
var settle = null, alone = [], failed = [], software_token = 't';
var $ = { ajax: function (given) { settle = given; return given; } };
function pg_widgets_one_by_one(ids) { alone = alone.concat(ids); }
function pg_widget_failed(id) { failed.push(id); }
function told() { var was = [alone.length, failed.length]; alone = []; failed = []; return was; }
JS
	. "\n" . open_screens_test_function('welcome.php', 'pg_widgets_request') . <<<'JS'
var out = {};
[0, 429, 503, 504, 500].forEach(function (status) {
    pg_widgets_request(['4', '7', '8']);
    settle.error({ status: status });
    out['s' + status] = told();
});
console.log(JSON.stringify(out));
JS
	);

	if ($read !== null) {
		pg_assert_same(array('s0' => array(0, 3), 's429' => array(0, 3), 's503' => array(0, 3), 's504' => array(0, 3), 's500' => array(3, 0)), $read, 'only a batch one card broke is asked for card by card');
	}
}

function test_open_screens_waits_for_assistants_leave_workers_free()
{
	$home = sys_get_temp_dir() . '/pg_run_slots_' . getmypid();
	$read = pg_test_php_run('define("PG_FUNCTIONS_DIR", ' . var_export($home, true) . ');
mkdir(PG_FUNCTIONS_DIR, 0755);
require $pg_dir . "/includes/workspace/run_lock.php";
$dir = PG_FUNCTIONS_DIR . "/data/assistant_talk";
$out = array("first" => ws_run_slot_take(true), "again" => ws_run_slot_take(true));
ws_run_slot_leave();
$out["still"] = count(ws_run_slot()) > 0;
ws_run_slot_leave();
$out["left"] = count(ws_run_slot());
ws_run_slot_leave();
// Other processes hold them, one after the other.
$others = array();
for ($number = 1; $number <= WS_RUN_SLOTS; $number++) {
	$out["beside_" . ($number - 1)] = ws_run_slot_take(true);
	ws_run_slot_leave();
	$others[$number] = fopen($dir . "/run-slot-" . $number . ".lock", "c");
	flock($others[$number], LOCK_EX);
}
$out["full"] = ws_run_slot_take(true);
$out["command_line"] = ws_run_slot_take(false);
fclose($others[2]);
$out["one_ended"] = ws_run_slot_take(true);
ws_run_slot_leave();
array_map("unlink", glob($dir . "/*.lock"));
rmdir($dir); rmdir(dirname($dir));
file_put_contents(PG_FUNCTIONS_DIR . "/data", "");
$out["no_folder"] = ws_run_slot_take(true);
unlink(PG_FUNCTIONS_DIR . "/data"); rmdir(PG_FUNCTIONS_DIR);
echo json_encode($out);');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(
		'first' => true, 'again' => true, 'still' => true, 'left' => 0,
		'beside_0' => true, 'beside_1' => true, 'beside_2' => true,
		'full' => false, 'command_line' => true, 'one_ended' => true, 'no_folder' => true,
	), $read, 'three web requests at a time; a job of the command line beside them');
}

function test_open_screens_every_wait_for_an_assistant_takes_a_place()
{
	foreach (array(
		'ai.php' => array('ws_ai_kick', "ws_run_lock_take('ai')"),
		'model_agents.php' => array('ws_model_agent_run', 'ws_run_lock_take($lock)'),
		'mcp_agent.php' => array('ws_mcp_agent_kick', 'return ws_mcp_agent_rounds('),
		'assist_agents.php' => array('ws_assist_agents_kick', "SET status = 'running'"),
	) as $file => $case) {
		$body = open_screens_test_function('includes/workspace/' . $file, $case[0]);

		if ($body === '') {
			// A PHP function's brace stands on a line of its own.
			$source = str_replace("\r\n", "\n", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));
			$body = preg_match('/^function ' . $case[0] . '\(.*?^\}/ms', $source, $found) ? $found[0] : '';
		}

		$take = strpos($body, 'if (!ws_run_slot_take()) {');
		$work = strpos($body, $case[1]);

		pg_assert_true(($take !== false) && ($work !== false) && ($take < $work), $case[0] . '() takes its place before it takes a request');
		pg_assert_true(strpos($body, 'ws_run_slot_leave();') !== false, $case[0] . '() gives it back');
	}
}
