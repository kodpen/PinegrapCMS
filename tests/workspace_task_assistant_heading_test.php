<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant part of a task's drawer (workspace_task_delegate.js): under
 * a heading of the place that draws it, it leaves its own head out and gives
 * Stop to that heading's row; drawn anywhere else it keeps its head. The
 * Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_task_assistant_heading_of_the_drawer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');

	pg_assert_true(strpos($source, "section(ctx, 'assistant', t('tr_assistant'), '', drawer.delegatePart.node, drawer.delegatePart.underHeading())") !== false,
		'the read drawer puts the Assistant part under its own heading');
}

function test_workspace_task_assistant_heading_once()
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
function el(tag, cls, text) {
    return {
        tag: tag, cls: cls || '', own: text || '', childNodes: [], rows: 0,
        classList: { add: function () {}, toggle: function () {}, contains: function () { return false; } },
        appendChild: function (child) { this.childNodes.push(child); return child; },
        insertBefore: function (child) { this.childNodes.unshift(child); return child; },
        setAttribute: function () {}, addEventListener: function () {}, closest: function () { return null; },
        get text() { return this.own + this.childNodes.map(function (c) { return c.text; }).join(' '); }
    };
}
global.window = { pgUI: null };
global.document = { body: { contains: function () { return false; } }, createTextNode: function (text) { return el('#text', '', text); } };
global.setTimeout = function () { return 1; };
global.clearTimeout = function () {};
require(process.argv[2]);

var h = {
    el: el,
    t: function (key) { return key; },
    icon: function () { return el('i'); },
    button: function (cls, text) { return el('button', cls, text); },
    clear: function (node) { node.childNodes = []; }
};
function delegation(open) {
    return { delegate: null, assistants: [], runs: [], open: open, open_agent: 'claude', can_hand: false, can_stop: open, can_take: false, waiting: 0, max: 100 };
}
function count(node, word) { return node.text.split(' ').filter(function (w) { return w === word; }).length; }
function seen(part, bar) { return [count(part.node, 'dg_title'), count(part.node, 'dg_stop'), bar ? count(bar, 'dg_title') : null, bar ? count(bar, 'dg_stop') : null]; }

var alone = window.PGWsTaskDelegate.drawer({ id: 1, delegation: delegation(true) }, h);
var part = window.PGWsTaskDelegate.drawer({ id: 2, delegation: delegation(true) }, h);
var bar = part.underHeading();
var out = { alone: seen(alone), open: seen(part, bar) };

part.update(delegation(false));
out.ended = seen(part, bar);
part.update(delegation(true));
out.again = seen(part, bar);
out.same = part.underHeading() === bar;
process.stdout.write(JSON.stringify(out));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgasst');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_delegate.js') . ' 2>&1', $out, $code);
	unlink($file);

	// Counts of the heading and of Stop in the part, then in the heading's row.
	pg_assert_same(array(
		'alone' => array(1, 1, null, null),
		'open'  => array(0, 0, 0, 1),
		'ended' => array(0, 0, 0, 0),
		'again' => array(0, 0, 0, 1),
		'same'  => true,
	), json_decode(implode("\n", $out), true), implode("\n", $out));
}
