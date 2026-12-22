<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asking a customer to approve a task from its page: the form of
 * assets/js/workspace_task_approval.js run in Node on a small stand-in
 * document, and what the server says of an e-mail that did not go. The Node
 * parts are skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with the file loaded as A and the helpers as h: find()
// gives the nodes with a tag or a class, drawer() a new part of the task.
// What `out` holds 30 ms later comes back; null when Node cannot run.
function workspace_task_approval_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = <<<'JS'
var document = { createTextNode: function (text) { return make('#text', '', text); }, activeElement: null };
var window = {};
function make(tag, cls, text) {
	var classes = String(cls || '').split(' ').filter(Boolean);
	var node = {
		tag: tag, children: [], parentNode: null, value: '', disabled: false, textContent: text || '', on: {}, style: {},
		classList: {
			add: function (c) { if (classes.indexOf(c) === -1) { classes.push(c); } },
			remove: function (c) { classes = classes.filter(function (x) { return x !== c; }); },
			contains: function (c) { return classes.indexOf(c) !== -1; }
		},
		appendChild: function (child) { child.parentNode = node; node.children.push(child); return child; },
		insertBefore: function (child) { child.parentNode = node; node.children.unshift(child); return child; },
		remove: function () { if (node.parentNode) { node.parentNode.children = node.parentNode.children.filter(function (x) { return x !== node; }); node.parentNode = null; } },
		addEventListener: function (type, fn) { (node.on[type] = node.on[type] || []).push(fn); },
		fire: function (type) { for (var at = node; at; at = at.parentNode) { (at.on[type] || []).forEach(function (fn) { fn({ target: node }); }); } },
		focus: function () { document.activeElement = node; },
		setAttribute: function () {}
	};
	Object.defineProperty(node, 'firstChild', { get: function () { return node.children[0] || null; } });
	Object.defineProperty(node, 'isConnected', { get: function () { for (var at = node; at; at = at.parentNode) { if (at === page) { return true; } } return false; } });
	return node;
}
var page = null; page = make('main');
var ids = 0, calls = [], toasts = [], fails = [], answer = function () { return Promise.resolve({ approvals: task.approvals }); };
var h = {
	t: function (key, a) { return key + (a !== undefined ? '(' + a + ')' : ''); }, el: make, icon: function (name) { return make('i', name); },
	button: function (cls, label, icon, title) { var b = make('button', cls); b.label = label || title; return b; },
	avatar: function () { return make('span'); }, nextId: function (p) { return p + (++ids); }, dateField: function (input) { return input; },
	clear: function (node) { node.children.slice().forEach(function (child) { child.remove(); }); return node; },
	toast: function (text, kind) { toasts.push([text, kind || '']); }, fail: function (error) { fails.push(error.message); },
	api: function (action, data) { calls.push([action, data]); return answer(action, data); }
};
var waiting = { id: 7, title: 'Logo', open: true, state: 'Waiting', closes: '', people: [{ name: 'Ada', guest: true, guest_id: 2, decision: 'pending', can_resend: true }] };
var task = { id: 5, title: 'Poster', approvals: { can_ask: true, items: [waiting] } };
function find(test, from) { var got = []; (function walk(node) { if (test(node)) { got.push(node); } node.children.forEach(walk); }(from || page)); return got; }
function press(label) { var b = find(function (n) { return n.tag === 'button' && n.label === label; })[0]; b.fire('click'); return b; }
function fields() { return find(function (n) { return n.tag === 'input' || n.tag === 'textarea'; }); }
function values() { return fields().map(function (n) { return n.value; }); }
function type(index, text) { fields()[index].value = text; fields()[index].fire('input'); }
function drawer(which) { h.clear(page); page.appendChild(window.PGWsTaskApproval.drawer(which || task, h)); }
var out = null;
JS;
	$script .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_approval.js') . "\nvar A = window.PGWsTaskApproval;\n" . $code
		. "\nsetTimeout(function () { console.log(JSON.stringify(out)); }, 30);";
	$file = @tempnam(sys_get_temp_dir(), 'pgtap');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The words typed stay while the task is drawn again (a note saved, a link
// sent again, the page closed with Esc and opened again), until they are
// sent or cancelled; another task's form does not get them.
function test_workspace_task_approval_keeps_the_words()
{
	$out = workspace_task_approval_node(<<<'JS'
out = {};
drawer();
press('tap_ask');
type(0, 'The poster'); type(1, 'Ada'); type(2, 'ada@example.test'); type(3, 'Please look'); type(4, '2027-01-05');
drawer();
out.redrawn = values();
press('apv_guest_resend');
setTimeout(function () {
	out.resent = values();
	drawer({ id: 9, title: 'Other', approvals: { can_ask: true, items: [] } });
	out.other = values().length;
	drawer();
	out.back = values();
	press('cancel');
	out.cancelled = values().length;
	out.focus = document.activeElement && document.activeElement.label;
	press('tap_ask');
	out.fresh = values();
}, 5);
JS
	);

	if ($out === null) {
		return;
	}

	$typed = array('The poster', 'Ada', 'ada@example.test', 'Please look', '2027-01-05');

	pg_assert_same($typed, $out['redrawn'], 'the task drawn again');
	pg_assert_same($typed, $out['resent'], 'a link sent again beside the open form');
	pg_assert_same(0, $out['other'], 'another task opens with no form');
	pg_assert_same($typed, $out['back'], 'the task opened again');
	pg_assert_same(0, $out['cancelled'], 'Cancel closes the form');
	pg_assert_same('tap_ask', $out['focus'], 'and gives the focus back to its button');
	pg_assert_same(array('Poster', '', '', '', ''), $out['fresh'], 'and lets the words go');
}

// Sent while the task is drawn again: the form that took its place closes
// too, so the request is not sent twice; refused, its words are still there.
function test_workspace_task_approval_answer_after_a_redraw()
{
	$out = workspace_task_approval_node(<<<'JS'
out = {};
var settle = null;
answer = function () { return new Promise(function (resolve, reject) { settle = { yes: resolve, no: reject }; }); };
drawer();
press('tap_ask');
type(1, 'Ada');
press('tap_send');
drawer();
out.waits = press('tap_send').disabled;
settle.no(new Error('refused'));
setTimeout(function () {
	out.kept = values()[1];
	out.fails = fails.slice();
	out.again = find(function (n) { return n.label === 'tap_send'; })[0].disabled;
	press('tap_send');
	drawer();
	settle.yes({ approvals: task.approvals });
	setTimeout(function () { out.closed = values().length; out.focus = document.activeElement && document.activeElement.label; }, 5);
}, 5);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['waits'], 'the form drawn meanwhile waits for the answer');
	pg_assert_same('Ada', $out['kept'], 'refused: the words stay');
	pg_assert_same(array('refused'), $out['fails'], 'and the reason is said');
	pg_assert_same(false, $out['again'], 'and it can be sent again');
	pg_assert_same(0, $out['closed'], 'sent: the form on the page closes');
	pg_assert_same('tap_ask', $out['focus'], 'the focus is on the button that opens it');
}

// The deadline is 18:00 of the day chosen: from then on today is a day the
// server refuses, so the calendar starts at tomorrow.
function test_workspace_task_approval_first_day()
{
	$out = workspace_task_approval_node("out = [A.firstDay(new Date(2026, 11, 22, 9, 0)), A.firstDay(new Date(2026, 11, 22, 17, 57)), A.firstDay(new Date(2026, 11, 22, 17, 58)), A.firstDay(new Date(2026, 11, 31, 20, 0))];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('2026-12-22', '2026-12-22', '2026-12-23', '2027-01-01'), $out, 'today until the deadline is a minute away, then tomorrow');
}

// An e-mail that could not be handed over: the request stands in the
// channel, but the person asking reads that no link went.
function test_workspace_task_approval_says_when_no_link_went()
{
	$out = workspace_task_approval_node(<<<'JS'
answer = function () { return Promise.resolve({ approvals: task.approvals, unsent: 'Ada' }); };
drawer(); press('tap_ask'); press('tap_send');
setTimeout(function () { out = toasts; }, 5);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('tap_unsent(Ada)', 'warning')), $out, 'a warning in the place of "sent"');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
	$resend = substr($source, (int) strpos($source, 'function ws_approval_guest_resend('), 3600);

	pg_assert_true((bool) preg_match('/if \(!ws_approval_guest_mail\(/', $resend), 'a new link that did not go is not said to be sent');
	pg_assert_same(array('Ada', 'Can'), ws_approval_guests_unsent(array(array('name' => 'Ada', 'sent' => false), array('name' => 'Bo', 'sent' => true), array('name' => 'Can', 'sent' => false))), 'the names no link went to');
}
