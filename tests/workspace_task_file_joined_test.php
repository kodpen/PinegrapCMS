<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant part of a task's drawer (workspace_task_delegate.js) has the
 * open task drawn anew when a file of a run joined it, whoever brought the
 * new state: its own reading, the answer to "Stop", a posted note. Skipped
 * where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_task_file_joined_every_way()
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
'use strict';
var shown = true, timers = [];
function el(tag, cls, text) {
    return {
        tag: tag, cls: cls || '', own: text || '', childNodes: [], heard: {},
        classList: { add: function () {}, remove: function () {}, toggle: function () {}, contains: function () { return false; } },
        appendChild: function (child) { this.childNodes.push(child); return child; },
        insertBefore: function (child) { this.childNodes.unshift(child); return child; },
        replaceWith: function () {},
        setAttribute: function () {}, closest: function () { return null; },
        addEventListener: function (name, call) { this.heard[name] = call; }
    };
}
global.window = { pgUI: null };
global.document = { body: { contains: function () { return shown; } }, createTextNode: function (text) { return el('#text', '', text); } };
global.setTimeout = function (call) { timers.push(call); return timers.length; };
global.clearTimeout = function () { timers = []; };
require(process.argv[2]);

function runs(made) {
    return [{ id: 1, agent: 'claude', assistant: { name: 'A' }, asked_by: 'B', asked_at: '', answer: '', status: 'x', icon: '', label: '', changes: [], made: made || null }];
}
function delegation(open, made, drawing) {
    return { delegate: null, assistants: [], runs: runs(made), open: open, drawing: !!drawing, open_agent: 'claude', can_hand: false, can_stop: open, can_take: false, waiting: 0, max: 100 };
}
function find(node, text) {
    if (node.own === text) { return node; }
    return node.childNodes.reduce(function (hit, child) { return hit || find(child, text); }, null);
}
function wait() { return new Promise(function (done) { setImmediate(done); }); }

// The part of an open task: what the server answers next, how often the
// task was asked to be drawn anew.
function part(first, answer) {
    var seen = { fresh: 0 };
    var h = {
        el: el, t: function (key) { return key; }, icon: function () { return el('i'); }, avatar: function () { return el('img'); },
        button: function (cls, text) { return el('button', cls, text); },
        clear: function (node) { node.childNodes = []; return node; },
        toast: function () {}, fail: function (error) { throw error; },
        ask: function () { return Promise.resolve(true); },
        api: function (action) {
            return Promise.resolve((action === 'ws_task_delegation') ? { delegation: answer } : { task: { assignees: [], delegation: answer } });
        },
        freshTask: function (id) { seen.fresh += id; }, openTask: function () {}
    };
    timers = [];
    seen.part = window.PGWsTaskDelegate.drawer({ id: 1, assignees: [], delegation: first }, h);
    return seen;
}
async function stopped(made) {
    var seen = part(delegation(true), delegation(false, made, true));
    find(seen.part.node, 'dg_stop').heard.click();
    await wait();
    return seen;
}
async function read(first, answer) {
    var seen = part(first, answer);
    timers.pop()();
    await wait();
    return seen;
}

(async function () {
    var canvas = { pictures: [{ id: 5 }] };
    var out = {};
    var seen = await stopped(canvas);

    out.stop_canvas = seen.fresh;
    // The canvas is drawn afterwards: no file more.
    timers.pop()();
    await wait();
    out.stop_later = seen.fresh;
    out.stop_page = (await stopped({ pages: [{ id: 6 }] })).fresh;
    out.stop_video = (await stopped({ videos: [{ id: 7 }] })).fresh;
    out.stop_nothing = (await stopped(null)).fresh;
    out.stop_document = (await stopped({ documents: [{ title: 'D' }] })).fresh;

    seen = part(delegation(true), null);
    seen.part.update(delegation(true, canvas));
    out.note = seen.fresh;
    seen.part.update(delegation(true, canvas));
    out.note_again = seen.fresh;

    out.reading_open = (await read(delegation(true), delegation(true, canvas))).fresh;
    out.reading_ended = (await read(delegation(true), delegation(false, canvas))).fresh;
    out.reading_drawn = (await read(delegation(false, null, true), delegation(false, canvas))).fresh;

    seen = part(delegation(true), null);
    shown = false;
    seen.part.update(delegation(false, canvas));
    out.left_behind = seen.fresh;
    process.stdout.write(JSON.stringify(out));
})().catch(function (error) { process.stdout.write(String(error && error.stack)); });
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgjoin');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_delegate.js') . ' 2>&1', $out, $code);
	unlink($file);

	// How often the open task was drawn anew.
	pg_assert_same(array(
		'stop_canvas'   => 1,
		'stop_later'    => 1,
		'stop_page'     => 1,
		'stop_video'    => 1,
		'stop_nothing'  => 0,
		'stop_document' => 0,
		'note'          => 1,
		'note_again'    => 1,
		'reading_open'  => 1,
		'reading_ended' => 1,
		'reading_drawn' => 1,
		'left_behind'   => 0,
	), json_decode(implode("\n", $out), true), implode("\n", $out));
}
