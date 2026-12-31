<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the buttons of an assistant's work card
 * (assets/js/workspace_assist.js): which wait while a request runs, and
 * which can be pressed again after its answer. A card nothing changed on is
 * not drawn anew, so a refusal, whole or in part, gives them back. Runs the
 * script itself in Node; passes without it.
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

/**
 * Presses one button of a card for each case.
 *
 * @param array[] $cases name => array(button's data-ws-assist, answer: an array, or null for a request that fails)
 * @return array|null name => array(off while it runs, off after, reads again, told); null without node
 */
function workspace_assist_card_buttons_test_run($cases)
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$js = "global.window = {};\n" . str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js')) . <<<'JS'

var KINDS = ["apply", "dismiss", "undo", "undo-run", "apply-all", "dismiss-all", "stop", "rule-add", "answer", "leave"];
function run(kind, reply) {
    var heard = {}, told = [], reads = 0, settle;
    var row = {querySelectorAll: function () { return buttons.filter(function (one) { return one.kind === "apply" || one.kind === "dismiss"; }); }, querySelector: function () { return null; }};
    var buttons = KINDS.map(function (name) {
        var about = {"data-ws-assist": name, "data-change": "7", "data-item": (name === "answer" || name === "leave") ? "3" : null, "data-count": "2", "data-answer": "Yes"};
        var one = {kind: name, tagName: "BUTTON", disabled: false, getAttribute: function (key) { return about[key] || null; },
            closest: function (what) { return (what === "[data-ws-assist]") ? one : ((what === ".ws-assist-row") ? row : null); }};
        return one;
    });
    var wrap = {contains: function () { return true; }, addEventListener: function (name, call) { heard[name] = call; }, querySelector: function () { return null; },
        querySelectorAll: function (what) {
            if (what === "button[data-ws-assist]") { return buttons; }
            if (what.indexOf("data-item") !== -1) { return buttons.filter(function (one) { return one.getAttribute("data-item"); }); }
            return (what.indexOf('"apply"') !== -1) ? buttons.slice(0, 1) : [];
        }};
    var off = function () { return buttons.filter(function (one) { return one.disabled; }).map(function (one) { return one.kind; }).join(" "); };
    var h = {el: function () { return wrap; }, t: function (key) { return key; }, ask: function () { return Promise.resolve(true); },
        changeApplied: function () { told.push("success"); },
        toast: function (text, tone) { told.push(tone); }, fail: function () { told.push("fail"); },
        api: function () { return new Promise(function (yes, no) { settle = function () { if (reply) { yes(reply); } else { no(new Error("offline")); } }; }); }};
    window.PGWsAssist.node({id: 1, assist: {job_id: 5, html: ""}}, {sync: function () { reads++; }}, h);
    heard.click({target: buttons[KINDS.indexOf(kind)], stopPropagation: function () {}});
    return new Promise(function (go) { setImmediate(go); }).then(function () {
        var during = off();
        settle();
        return new Promise(function (go) { setImmediate(go); }).then(function () { return [during, off(), reads, told.join(" ")]; });
    });
}
var out = {};
Object.keys(CASES).reduce(function (chain, name) {
    return chain.then(function () { return run(CASES[name][0], CASES[name][1]); }).then(function (seen) { out[name] = seen; });
}, Promise.resolve()).then(function () { process.stdout.write(JSON.stringify(out)); });
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgwscard');
	file_put_contents($file, 'var CASES = ' . json_encode($cases) . ";\n" . $js);
	$said = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$out = json_decode($said, true);
	pg_assert_true(is_array($out), 'the script runs: ' . substr($said, 0, 400));

	return $out;
}

// Refused for everything, or in part: the answer is a good one all the same.
function test_workspace_assist_card_buttons_come_back_after_a_refusal()
{
	$out = workspace_assist_card_buttons_test_run(array(
		'nothing undone'  => array('undo-run', array('done' => 0, 'failed' => 1, 'text' => 'x')),
		'one undone'      => array('undo-run', array('done' => 1, 'failed' => 1, 'text' => 'x')),
		'none applied'    => array('apply-all', array('done' => 0, 'waiting' => 0, 'left' => 0, 'failed' => 2, 'text' => 'x')),
		'left for others' => array('apply-all', array('done' => 0, 'waiting' => 0, 'left' => 2, 'failed' => 0, 'text' => 'x')),
		'on their row'    => array('apply-all', array('done' => 0, 'waiting' => 0, 'left' => 0, 'failed' => 0, 'text' => 'x')),
		'none dismissed'  => array('dismiss-all', array('done' => 0, 'waiting' => 0, 'left' => 1, 'failed' => 0, 'text' => 'x')),
	));

	foreach ((array) $out as $case => $seen) {
		pg_assert_contains('undo undo-run apply-all', $seen[0], $case . ': all wait while it runs');
		pg_assert_same(array('', 1), array($seen[1], $seen[2]), $case . ': all can be pressed again, and the card is read');
	}

	if ($out) {
		pg_assert_same('warning', $out['nothing undone'][3]);
	}
}

// Offline or an error of the server, for every button of the card.
function test_workspace_assist_card_buttons_come_back_after_a_failed_request()
{
	$cases = array();

	foreach (array('apply', 'dismiss', 'undo', 'undo-run', 'apply-all', 'dismiss-all', 'stop', 'rule-add', 'answer', 'leave') as $kind) {
		$cases[$kind] = array($kind, null);
	}

	foreach ((array) workspace_assist_card_buttons_test_run($cases) as $kind => $seen) {
		pg_assert_contains($kind, $seen[0], $kind . ' waits while it runs');
		pg_assert_same(array('', 1, 'fail'), array_slice($seen, 1), $kind . ' can be pressed again');
	}
}

// What was done draws the card anew: until then its button is not pressed twice.
function test_workspace_assist_card_buttons_wait_for_the_new_card()
{
	$out = workspace_assist_card_buttons_test_run(array(
		'undo'      => array('undo', array('ok' => true)),
		'undo-run'  => array('undo-run', array('done' => 2, 'failed' => 0, 'text' => 'x')),
		'apply-all' => array('apply-all', array('done' => 2, 'waiting' => 0, 'left' => 0, 'failed' => 0, 'text' => 'x')),
	));

	foreach ((array) $out as $kind => $seen) {
		pg_assert_same(array($seen[0], 1, 'success'), array_slice($seen, 1), $kind);
	}
}

// The same action in the run's window: a run that did not change is not drawn anew.
function test_workspace_assist_card_buttons_undo_in_the_run_window()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	pg_assert_same(1, preg_match('/^    function assistUndoRun\(.*?^    }$/ms', $source, $found));

	if ($node === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwscard');
	file_put_contents($file, $found[0] . <<<'JS'

var state = {run: {id: 4}}, replies;
function t(key) { return key; }
function applyRun() {}
var K = {ask: function () { return Promise.resolve(true); }, toast: function () {}, fail: function () {},
    api: function (action) { var reply = replies[action]; return reply ? Promise.resolve(reply) : Promise.reject(new Error("offline")); }};
function press(answer) {
    var button = {disabled: false};
    replies = {ws_assist_undo_run: answer, ws_flow_run_get: {run: {id: 4}}};
    assistUndoRun(button, {job_id: 5, undo_run: 1});
    return new Promise(function (go) { setTimeout(function () { go(button.disabled); }, 20); });
}
press({done: 0, failed: 1, text: "x"}).then(function (refused) {
    return press({done: 1, failed: 0, text: "x"}).then(function (done) {
        return press(null).then(function (offline) { process.stdout.write(JSON.stringify([refused, done, offline])); });
    });
});
JS
	);
	$said = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	pg_assert_same('[false,true,false]', $said, 'refused, done, offline');
}
