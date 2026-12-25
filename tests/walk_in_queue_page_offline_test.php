<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue visitor's page while its reads fail
 * (assets/js/queue_page.js): the line that says the place may be out of
 * date, when the page reads again, and late answers. Runs in Node on a
 * stub page with its own clock; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $steps (the body of an async function) against the page and gives
// back what they pushed to `out`; null without Node. In the steps:
// `await after(ms)` moves the clock, `await fire(target, name)` sends an
// event, `answer` says what the next reads get ('down', 'hang', a status
// code, 'html' or an object), `held` has the hanging reads, `line()` is
// whether the line shows.
function walk_in_queue_page_offline_test_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$stub = <<<'JS'
var now = 0, timers = [], ids = 0, reads = 0, answer = 'down', held = [], shown = 0, out = [];
function add(f, ms, every) { timers.push({id: ++ids, at: now + ms, f: f, every: every ? ms : 0}); return ids; }
function drop(id) { timers = timers.filter(function (t) { return t.id !== id; }); }
function target() {
    var on = {};
    return {
        on: on,
        addEventListener: function (n, f) { (on[n] = on[n] || []).push(f); },
        removeEventListener: function (n, f) { on[n] = (on[n] || []).filter(function (g) { return g !== f; }); }
    };
}
var nodes = {};
['number', 'headline', 'line', 'note'].forEach(function (n) { nodes['[data-pg-queue-field="' + n + '"]'] = {textContent: 'old ' + n, hidden: false}; });
nodes['[data-pg-queue-read]'] = {getAttribute: function () { return 'read'; }};
var stale = true;
nodes['[data-pg-queue-stale]'] = {get hidden() { return stale; }, set hidden(v) { if (stale && !v) { shown++; } stale = v; }};
var doc = target(), win = target();
doc.hidden = false;
doc.querySelector = function (s) { return nodes[s] || null; };
win.setInterval = global.setInterval = function (f, ms) { return add(f, ms, true); };
var later = global.setTimeout;
win.setTimeout = global.setTimeout = function (f, ms) { return add(f, ms, false); };
win.clearInterval = win.clearTimeout = global.clearInterval = global.clearTimeout = drop;
win.AbortController = global.AbortController;
win.fetch = function () {
    reads++;
    var a = answer;
    if (a === 'down') { return Promise.reject(new TypeError('Failed to fetch')); }
    if (a === 'hang') { return new Promise(function (resolve) { held.push(function (s) { resolve(good(s)); }); }); }
    if (a === 'html') { return Promise.resolve({ok: true, json: function () { return Promise.reject(new SyntaxError('<')); }}); }
    if (typeof a === 'number') { return Promise.resolve({ok: false, status: a, json: function () { return Promise.resolve({ok: false}); }}); }
    return Promise.resolve(good(a));
};
function good(s) { return {ok: true, json: function () { return Promise.resolve(s); }}; }
function status(headline, state, final) { return {ok: true, number: 'A-004', state: state || 'waiting', headline: headline, line: '', note: '', on_way: false, final: !!final}; }
function settle() { return new Promise(function (r) { later(r, 2); }); }
async function after(ms) {
    var end = now + ms;
    for (;;) {
        var due = timers.filter(function (t) { return t.at <= end; }).sort(function (a, b) { return a.at - b.at; })[0];
        if (!due) { break; }
        now = due.at;
        if (due.every) { due.at += due.every; } else { drop(due.id); }
        due.f();
        await settle();
    }
    now = end;
}
async function fire(t, name) { (t.on[name] || []).slice().forEach(function (f) { f(); }); await settle(); }
function line() { return !stale; }
function headline() { return nodes['[data-pg-queue-field="headline"]'].textContent; }
global.document = doc;
global.window = win;
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgqueue');
	file_put_contents($file, $stub . "\nrequire(" . json_encode(PG_FUNCTIONS_DIR . '/assets/js/queue_page.js') . ");\n"
		. "(async function () {\n" . $steps . "\nconsole.log(JSON.stringify(out));\n})();\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function walk_in_queue_page_offline_test_same($expected, $steps, $message)
{
	$out = walk_in_queue_page_offline_test_run($steps);

	if ($out !== null) {
		pg_assert_same($expected, $out, $message);
	}
}

function test_walk_in_queue_page_says_after_two_failed_reads_that_it_may_be_out_of_date()
{
	foreach (array("'down'", '429', '503', "'html'", "{ok: false}") as $answer) {
		walk_in_queue_page_offline_test_same(
			array(false, true, 'old headline', false, '1 ahead of you'),
			"answer = $answer; await after(15000); out.push(line()); await after(15000); out.push(line(), headline());\n"
			. "answer = status('1 ahead of you'); await after(15000); out.push(line(), headline());",
			"the reads get $answer"
		);
	}
}

function test_walk_in_queue_page_counts_only_failed_reads_in_a_row()
{
	walk_in_queue_page_offline_test_same(
		array(false),
		"answer = 'down'; await after(15000); answer = status('2 ahead of you'); await after(15000); answer = 'down'; await after(15000); out.push(line());",
		'a good answer between two failed ones'
	);
}

function test_walk_in_queue_page_counts_a_read_without_an_answer_as_failed()
{
	walk_in_queue_page_offline_test_same(
		array(false, true, 2),
		"answer = 'hang'; await after(29000); out.push(line()); await after(12000); out.push(line(), reads);",
		'two reads that never answer'
	);
}

function test_walk_in_queue_page_shows_the_line_once_and_asks_no_faster()
{
	walk_in_queue_page_offline_test_same(
		array(20, 1),
		"answer = 'down'; await after(300000); out.push(reads, shown);",
		'five minutes without a connection'
	);
}

function test_walk_in_queue_page_reads_at_once_when_the_connection_or_the_visitor_is_back()
{
	walk_in_queue_page_offline_test_same(
		array(true, 3, false, 4, 4),
		"answer = 'down'; await after(30000); out.push(line());\n"
		. "answer = status('1 ahead of you'); await fire(win, 'online'); out.push(reads, line());\n"
		. "await fire(doc, 'visibilitychange'); out.push(reads);\n"
		. "doc.hidden = true; await fire(doc, 'visibilitychange'); await fire(win, 'online'); out.push(reads);",
		'online, shown again, hidden'
	);
}

function test_walk_in_queue_page_does_not_go_back_from_called_to_waiting()
{
	walk_in_queue_page_offline_test_same(
		array('It is your turn', 'It is your turn', false, 'It is your turn', true),
		"answer = 'hang'; await after(15000);\n"
		. "answer = status('It is your turn', 'called'); await fire(win, 'online'); out.push(headline());\n"
		. "held[0](status('2 ahead of you')); await settle(); out.push(headline(), line());\n"
		. "answer = 'down'; await after(30000); out.push(headline(), line());",
		'the read before the call answers after it'
	);
}

function test_walk_in_queue_page_stops_reading_once_the_number_is_over()
{
	walk_in_queue_page_offline_test_same(
		array(3, false, 3),
		"answer = 'down'; await after(30000); answer = status('Served', 'served', true); await after(15000); out.push(reads, line());\n"
		. "answer = 'down'; await fire(win, 'online'); await fire(doc, 'visibilitychange'); await after(60000); out.push(reads);",
		'a final state'
	);
}

function test_walk_in_queue_page_prints_the_line_hidden_in_a_status_box()
{
	$queue = file_get_contents(PG_FUNCTIONS_DIR . '/queue.php');

	pg_assert_true((bool) preg_match('~<div role="status"><p class="[^"]*" data-pg-queue-stale hidden>~', $queue), 'the line is told once, apart from the place');
}
