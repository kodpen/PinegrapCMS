<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue's lobby screen and desk while the server cannot be
 * reached (assets/js/queue_reads.js, queue_lobby.js, queue_desk.js,
 * includes/fn/walk_in_queue_connection.php): the line and its time, when
 * they read again, the chime after a gap, a press without an answer and an
 * ended sign-in. The scripts run in Node on a stub page with its own clock;
 * skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $steps (the body of an async function) against a screen ('lobby' or
// 'desk') and gives back what they pushed to `out`; null without Node. In
// the steps: `await after(ms)` moves the clock, `await fire(target, name,
// event)` sends an event, `answer` says what the next requests get ('down',
// 'hang', a status code, 'html', 'ended' or a board), `held` has the
// hanging requests, `line()` is whether the stale line shows, `board()`
// what the screen shows and `chimes` how often the lobby chimed.
function walk_in_queue_screens_offline_test_run($screen, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$stub = <<<'JS'
var RealDate = Date, start = new Date(2026, 4, 4, 17, 40, 0).getTime();
var now = 0, timers = [], ids = 0, reads = 0, posts = [], reloads = 0, answer = 'down', held = [], shown = 0, chimes = 0, out = [];
global.Date = class extends RealDate { constructor(...a) { if (a.length) { super(...a); } else { super(start + now); } } static now() { return start + now; } };
function clock() { return Math.floor((start + now) / 1000); }
function add(f, ms, every) { timers.push({id: ++ids, at: now + ms, f: f, every: every ? ms : 0}); return ids; }
function drop(id) { timers = timers.filter(function (t) { return t.id !== id; }); }
function target(more) {
    var on = {};
    // Onto the object itself: a copy would lose its getters and setters.
    return Object.assign(more || {}, {
        on: on,
        addEventListener: function (n, f) { (on[n] = on[n] || []).push(f); },
        removeEventListener: function (n, f) { on[n] = (on[n] || []).filter(function (g) { return g !== f; }); }
    });
}
function node(attributes) {
    var children = [], text = '';
    return target({
        hidden: true, attributes: attributes || {}, focused: 0, disabled: false, innerHTML: 'old',
        get textContent() { return children.length ? children.map(function (c) { return c.textContent; }).join(' ') : text; },
        set textContent(v) { children = []; text = v; },
        getAttribute: function (n) { return n in this.attributes ? this.attributes[n] : null; },
        setAttribute: function (n, v) { this.attributes[n] = v; },
        hasAttribute: function (n) { return n in this.attributes; },
        appendChild: function (c) { children.push(c); return c; },
        contains: function () { return false; },
        querySelector: function (s) { return doc.querySelector(s); },
        focus: function () { this.focused++; },
        click: function () { return fire(this, 'click'); }
    });
}
var nodes = {}, doc = target(), win = target();
var hides = true, stale = node();
Object.defineProperty(stale, 'hidden', {get: function () { return hides; }, set: function (v) { if (hides && !v) { shown++; } hides = v; }});
nodes['[data-pg-queue-stale]'] = stale;
nodes['[data-pg-queue-since]'] = node({'data-pg-queue-since': 'Last refreshed {time}.'});
nodes['[data-pg-lobby-read]'] = SCREEN === 'lobby' ? node({'data-pg-lobby-read': 'read', 'data-pg-lobby-seconds': '5', 'data-pg-lobby-stamp': (clock() - 60) + '-1'}) : null;
['now', 'empty', 'past-wrap', 'past', 'closed', 'sound'].forEach(function (n) { nodes['[data-pg-lobby-' + n + ']'] = node(); });
nodes['[data-pg-lobby-now]'].textContent = 'old';
nodes['[data-pg-desk-live]'] = SCREEN === 'desk' ? node({'data-pg-desk-live': 'read'}) : null;
nodes['[data-pg-desk-ended]'] = node();
nodes['[data-pg-desk-unsent]'] = node({'data-pg-desk-unsent': 'No answer to {button}'});
nodes['[data-pg-desk-unsent-text]'] = node();
doc.hidden = false;
doc.activeElement = null;
doc.documentElement = {lang: 'en-GB'};
doc.querySelector = function (s) { return nodes[s] || null; };
doc.createElement = function () { return node(); };
win.setInterval = global.setInterval = function (f, ms) { return add(f, ms, true); };
var later = global.setImmediate;
win.setTimeout = global.setTimeout = function (f, ms) { return add(f, ms, false); };
win.clearInterval = win.clearTimeout = global.clearInterval = global.clearTimeout = drop;
win.AbortController = global.AbortController;
win.confirm = function () { return true; };
win.location = {reload: function () { reloads++; }};
win.pgUI = {drawer: {hide: function (d) { d.closed = true; delete nodes['dialog[open]']; }}};
// One chime is two oscillators.
win.AudioContext = function () {
    var gain = {gain: {setValueAtTime: function () {}, exponentialRampToValueAtTime: function () {}}, connect: function () {}};
    return {currentTime: 0, createGain: function () { return gain; }, createOscillator: function () { return {frequency: {}, connect: function () {}, start: function () { chimes += 0.5; }, stop: function () {}}; }};
};
global.FormData = class { constructor(form) { this.fields = form.fields; } [Symbol.iterator]() { return this.fields[Symbol.iterator](); } };
function reply(a) {
    var status = typeof a === 'number' ? a : (a === 'ended' ? 403 : 200);
    var text = typeof a === 'string' && a[0] === '<' ? a : 'Sign in to the network';
    return {
        ok: status === 200, status: status, type: a === 'redirect' ? 'opaqueredirect' : 'basic',
        headers: {get: function (n) { return a === 'ended' && n.toLowerCase() === 'x-queue-desk' ? 'ended' : null; }},
        text: function () { return Promise.resolve(text); },
        json: function () { return typeof a === 'object' ? Promise.resolve(a) : Promise.reject(new SyntaxError('<')); }
    };
}
win.fetch = global.fetch = function (url, options) {
    var a = answer;
    if (options && options.method === 'POST') { posts.push(String(options.body)); } else { reads++; }
    if (a === 'down') { return Promise.reject(new TypeError('Failed to fetch')); }
    if (a === 'hang') {
        return new Promise(function (resolve, reject) {
            held.push(function (b) { resolve(reply(b)); });
            if (options.signal) { options.signal.addEventListener('abort', function () { reject(new Error('aborted')); }); }
        });
    }
    return Promise.resolve(reply(a));
};
function called(number, ago, id) { return {ok: true, at: clock(), open: true, now: [{number: number, desk: 'Desk 1'}], past: [], stamp: (clock() - ago) + '-' + id}; }
function part(number) { return '<section class="pg-card p-5">' + number; }
function settle() { return new Promise(function (r) { later(function () { later(r); }); }); }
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
async function fire(t, name, event) { (t.on[name] || []).slice().forEach(function (f) { f(event); }); await settle(); }
function line() { return !hides; }
function since() { return nodes['[data-pg-queue-since]'].textContent; }
function board() { return SCREEN === 'lobby' ? nodes['[data-pg-lobby-now]'].textContent : nodes['[data-pg-desk-live]'].innerHTML.replace('<section class="pg-card p-5">', ''); }
var button = node();
button.name = 'submit_finish'; button.value = '1'; button.textContent = 'Finish';
async function press() {
    var event = {defaultPrevented: false, submitter: button, preventDefault: function () { this.defaultPrevented = true; }};
    event.target = {fields: [['token', 't'], ['place', '1']], getAttribute: function () { return 'queue_desk.php'; }};
    await fire(doc, 'submit', event);
    return event.defaultPrevented;
}
function unsent() { return !nodes['[data-pg-desk-unsent]'].hidden; }
global.document = doc;
global.window = win;
JS;
	$folder = PG_FUNCTIONS_DIR . '/assets/js/';
	$reads = 'require(' . json_encode($folder . 'workspace_dates.js') . ");\n" . (is_file($folder . 'queue_reads.js') ? 'require(' . json_encode($folder . 'queue_reads.js') . ");\n" : '');
	$file = tempnam(sys_get_temp_dir(), 'pgqueue');
	file_put_contents($file, 'var SCREEN = ' . json_encode($screen) . ";\n" . $stub . "\n" . $reads
		. 'require(' . json_encode($folder . 'queue_' . $screen . '.js') . ");\n"
		. "(async function () {\n" . $steps . "\nconsole.log(JSON.stringify(out));\n})();\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 12)));

	return json_decode(implode("\n", $out), true);
}

function walk_in_queue_screens_offline_test_same($expected, $screen, $steps, $message)
{
	$out = walk_in_queue_screens_offline_test_run($screen, $steps);

	if ($out !== null) {
		pg_assert_same($expected, $out, $screen . ': ' . $message);
	}
}

function test_walk_in_queue_screens_offline_say_after_two_failed_reads_since_when()
{
	// The beat and a good answer of each screen.
	foreach (array('lobby' => array(5000, "called('A-003', 1, 3)", 'A-003 Desk 1'), 'desk' => array(15000, "part('A-003')", 'A-003')) as $screen => $how) {
		foreach (array("'down'", '429', '503', "'html'") as $answer) {
			walk_in_queue_screens_offline_test_same(
				array(false, true, 'old', 'Last refreshed 17:40.', false, $how[2]),
				$screen,
				"answer = $answer; await after({$how[0]}); out.push(line()); await after({$how[0]}); out.push(line(), board(), since());\n"
				. "answer = {$how[1]}; await after({$how[0]}); out.push(line(), board());",
				"the reads get $answer"
			);
		}
	}
}

function test_walk_in_queue_screens_offline_come_back_by_themselves_after_a_night()
{
	foreach (array('lobby' => "called('A-001', 600, 9)", 'desk' => "part('A-001')") as $screen => $good) {
		// Fifteen hours of 503: one line, at most a read a minute after the
		// first ones, and the board within a minute of the server's return.
		walk_in_queue_screens_offline_test_same(
			array(true, 1, true, false, true),
			$screen,
			"answer = 503; await after(54000000); out.push(line(), shown, reads > 850 && reads < 920);\n"
			. "answer = $good; await after(60000); out.push(line(), board().indexOf('A-001') === 0);",
			'a night without the server'
		);
		walk_in_queue_screens_offline_test_same(
			array(false, true),
			$screen,
			"answer = 'down'; await after(3600000); answer = $good; await fire(win, 'online'); out.push(line(), board().indexOf('A-001') === 0);",
			'reads at once when the connection is back'
		);
	}
}

function test_walk_in_queue_screens_offline_time_names_another_day()
{
	walk_in_queue_screens_offline_test_same(
		array('17:40', '4 May, 17:40', '5:40 PM'),
		'lobby',
		"var M = window.PGQueueReads ? window.PGQueueReads.moment : function () {}; var then = new Date(2026, 4, 4, 17, 40);\n"
		. "out.push(M(then, new Date(2026, 4, 4, 18, 0)), M(then, new Date(2026, 4, 5, 8, 0))); window.pgSiteDates = {dateFormat: 'm/d/yy', timeFormat: 'h:mm TT'}; out.push(M(then, then));",
		'the time on the site\'s clock, the day in the page\'s language'
	);
}

function test_walk_in_queue_screens_offline_a_hanging_read_counts_as_failed_and_its_late_answer_is_dropped()
{
	walk_in_queue_screens_offline_test_same(
		array(false, true, 'A-004', 'A-004', false),
		'desk',
		"answer = 'hang'; await after(29000); out.push(line()); await after(12000); out.push(line());\n"
		. "answer = part('A-004'); await fire(win, 'online'); out.push(board()); held[0](part('A-003')); held[1](part('A-003')); await settle(); out.push(board(), line());",
		'reads that never answer'
	);
}

function test_walk_in_queue_screens_offline_lobby_does_not_chime_late()
{
	// The sound's own press chimes once; then a call as it is made, one made
	// while the screen was cut off, and the next one after that.
	walk_in_queue_screens_offline_test_same(
		array(1, 2, 'A-007 Desk 1', 2, 3),
		'lobby',
		"await fire(nodes['[data-pg-lobby-sound]'], 'click'); out.push(chimes);\n"
		. "answer = called('A-006', 2, 6); await after(5000); out.push(chimes);\n"
		. "answer = 'down'; await after(600000); answer = called('A-007', 300, 7); await after(60000); out.push(board(), chimes);\n"
		. "answer = called('A-008', 1, 8); await after(5000); out.push(chimes);",
		'a call made during the gap is drawn without a sound'
	);
}

function test_walk_in_queue_screens_offline_desk_stops_only_when_the_sign_in_ended()
{
	walk_in_queue_screens_offline_test_same(
		array(false, true, false, 1),
		'desk',
		"var ended = nodes['[data-pg-desk-ended]'];\n"
		. "answer = 403; await after(30000); out.push(!ended.hidden); answer = 'ended'; reads = 0; await after(15000); out.push(!ended.hidden, line());\n"
		. "await after(600000); await fire(win, 'online'); out.push(reads);",
		'the firewall\'s 403 is tried again, the desk\'s own is not'
	);
}

function test_walk_in_queue_screens_offline_desk_press_without_an_answer_keeps_the_board()
{
	foreach (array("'down'", '503', "'html'") as $answer) {
		walk_in_queue_screens_offline_test_same(
			array(true, 'token=t&place=1&submit_finish=1', 0, true, 'No answer to Finish', 1, false, 'old'),
			'desk',
			"answer = $answer; out.push(await press()); await settle(); out.push(posts[0], reloads, unsent(), nodes['[data-pg-desk-unsent-text]'].textContent, nodes['[data-pg-desk-unsent]'].focused, button.disabled, board());",
			"Finish gets $answer"
		);
	}

	walk_in_queue_screens_offline_test_same(
		array(1, false),
		'desk',
		"answer = 'redirect'; await press(); await settle(); out.push(reloads, unsent());",
		'a press the server took opens the desk again'
	);
	walk_in_queue_screens_offline_test_same(
		array(1, true, false, 1, true),
		'desk',
		"answer = 'hang'; await press(); await press(); out.push(posts.length, button.disabled, unsent()); await after(31000); out.push(posts.length, unsent());",
		'a second press while the first waits sends nothing, and none is sent again by itself'
	);
	walk_in_queue_screens_offline_test_same(
		array(true, true),
		'desk',
		"var drawer = nodes['dialog[open]'] = node(); answer = 'down'; await press(); await settle(); out.push(drawer.closed === true, unsent());",
		'the drawer of Send to another service makes room for the line'
	);
}

function test_walk_in_queue_screens_offline_desk_draws_no_board_over_an_open_menu()
{
	walk_in_queue_screens_offline_test_same(
		array(true, 'old', true, 'A-009', false),
		'desk',
		"answer = 'down'; await after(30000); out.push(line()); nodes['.menu.show'] = node(); answer = part('A-009'); await after(15000); out.push(board(), line());\n"
		. "delete nodes['.menu.show']; await after(15000); out.push(board(), line());",
		'the line stays with the old board'
	);
}

function test_walk_in_queue_screens_offline_pages_print_the_lines()
{
	$lines = pg_waiting_desk_lines('queue_desk.php?place=4');

	pg_assert_true((bool) preg_match('~<div role="status"><p class="alert theme-warning [^"]*" data-pg-queue-stale hidden>~', $lines), 'the words of the visitor\'s page, told once');
	pg_assert_true(strpos($lines, '<a href="queue_desk.php?place=4">') !== false, 'the way back to signing in');
	pg_assert_true(strpos($lines, '{time}') !== false && strpos($lines, '{button}') !== false, 'what the scripts fill in');

	$desk = file_get_contents(PG_FUNCTIONS_DIR . '/queue_desk.php');
	$lobby = file_get_contents(PG_FUNCTIONS_DIR . '/queue_lobby.php');

	pg_assert_same(3, substr_count($desk, 'pg_waiting_desk_end_reading($_GET);'), 'signed out, no desk rights, not this place');
	pg_assert_true(strpos($desk, 'pg_waiting_desk_end_reading') < strpos($desk, 'validate_user()'), 'asked before the sign-in page');
	pg_assert_true(strpos($desk, 'pg_waiting_desk_lines(') !== false && strpos($lobby, 'pg_waiting_stale_line(') !== false);
	pg_assert_true(strpos($lobby, "'at' => time()") !== false, 'the lobby read carries the server\'s clock');

	pg_assert_same(0, preg_match('~pg-figure-value"[^>]*style=~', $lobby), 'the panel\'s fitting script would empty the big number\'s size');

	foreach (array($desk, $lobby) as $page) {
		pg_assert_true(strpos($page, 'queue_reads.js') < strpos($page, ($page === $desk) ? 'queue_desk.js?' : 'queue_lobby.js?'), 'the shared script loads first');
	}
}
