<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the Workspace, the assistant's document window and the classic
 * checkout do with an answer that comes after the person moved on, or with
 * one that never comes: nothing is drawn into another task, discussion,
 * channel or version, and what the server did not keep is not shown as kept.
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

// What every script starts with: an api() whose answers the test gives when
// it wants to, and elements that remember what was drawn in them.
function moved_on_ground()
{
	return <<<'JS'
var asked = [], said = [], out = [];
function api(action, data) { return new Promise(function (yes, no) { asked.push({ action: action, data: data, yes: yes, no: no }); }); }
function fail(error) { said.push(error.message); }
function toast(text) { said.push(text); }
function t(key) { return key; }
function wait() { return new Promise(function (go) { setTimeout(go, 5); }); }
function El(tag, name, text) { this.tag = tag; this.name = name || ''; this.text = text || ''; this.kids = []; this.on = {}; this.classes = {}; this.options = []; this.style = { removeProperty: function () {} }; var self = this; this.classList = { add: function (n) { self.classes[n] = 1; }, remove: function (n) { delete self.classes[n]; }, contains: function (n) { return !!self.classes[n]; }, toggle: function (n, on) { if (on) { self.classes[n] = 1; } else { delete self.classes[n]; } } }; }
El.prototype = { appendChild: function (kid) { this.kids.push(kid); return kid; }, setAttribute: function () {}, addEventListener: function (n, run) { this.on[n] = run; }, querySelectorAll: function () { return this.kids.filter(function (kid) { return kid.classes.active || kid.classes['is-active']; }); }, querySelector: function () { return null; }, remove: function () {}, press: function () { return this.on.click.call(this, {}); } };
function el(tag, name, text) { return new El(tag, name, text); }
function clear(node) { node.kids = []; return node; }
function words(node) { return node.text + node.kids.map(words).join(''); }
var document = { createTextNode: function (text) { return el('', '', text); }, querySelector: function () { return null; } };
var window = {}, BOOT = { channels: [], threads: [] }, CFG = { urls: {} };
JS;
}

// Runs $body (an async function's body that fills out) after the ground and
// $code; what it prints as JSON, or null when Node is not here.
function moved_on_run($code, $body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmoved');
	file_put_contents($file, moved_on_ground() . "\n" . $code . "\n;(async function () {\n" . $body . "\nconsole.log(JSON.stringify(out));\n})();");
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	if ($code === 127) {
		return null;
	}

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), substr(implode("\n", $lines), 0, 800));

	return $out;
}

// The part of a source from $from up to and with the first $to after it.
function moved_on_part($file, $from, $to)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $from);
	$end = strpos($source, $to, $start);
	pg_assert_true($end !== false, $to);

	return substr($source, $start, $end - $start + strlen($to));
}

// One method of an object literal of workspace.js, with its comma: the first
// after $after.
function moved_on_method($head, $after = '')
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = ($after === '') ? 0 : strpos($source, $after);
	pg_assert_true($from !== false, $after);
	$start = strpos($source, "\n        " . $head, $from);
	pg_assert_true($start !== false, $head);

	return substr($source, $start, strpos($source, "\n        },", $start) + 11 - $start);
}

function moved_on_drawer()
{
	return 'var drawn = [], hidden = 0;
function showOffcanvas() {}
function hideOffcanvas() { hidden++; }
function ask() { return Promise.resolve(true); }
function warningList() {}
var drawer = {' . moved_on_method('open: function (taskId, defaults, onSaved) {') . moved_on_method('save: function (', "api('ws_task_check', data)") . '
	build: function () { this.node = {}; },
	values: function () { return { title: this.fields.title.value }; },
	render: function (task, defaults) { this.task = task; this.defaults = defaults; this.fields = { title: { value: task ? task.title : "", focus: function () {} } }; drawn.push(task ? task.title : "new"); }
};';
}

function test_moved_on_answer_of_a_task_does_not_take_another_ones_place()
{
	$out = moved_on_run(moved_on_drawer(), <<<'JS'
var told = [];
drawer.open(1, null, function () { told.push('one'); });
drawer.open(2, null, function () { told.push('two'); });
asked[1].yes({ task: { id: 2, title: 'Two' } }); await wait();
asked[0].yes({ task: { id: 1, title: 'One' } }); await wait();
out.push(drawn.slice()); drawer.onSaved(); out.push(told.slice());
drawn = [];
drawer.open(1, null, null); drawer.open(0, {}, null); drawer.fields.title.value = 'typed';
asked[2].yes({ task: { id: 1, title: 'One' } }); await wait();
out.push([drawn.slice(), drawer.fields.title.value]);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('Two'), array('two'), array(array('new'), 'typed')), $out);
	}
}

function test_moved_on_save_of_a_task_leaves_the_next_form_open()
{
	$out = moved_on_run(moved_on_drawer(), <<<'JS'
var told = [];
drawer.open(0, {}, function (id, made) { told.push(['first', id, made]); });
drawer.fields.title.value = 'A'; drawer.save();
drawer.open(0, {}, function () { told.push('second'); });
drawer.fields.title.value = 'B';
asked[0].yes({ task_id: 7 }); await wait();
out.push([hidden, drawer.fields.title.value, told.slice(), said.slice()]);
drawer.save(); drawer.open(3, null, null); asked[2].yes({ task: { id: 3, title: 'Three' } }); await wait();
asked[1].yes({ needs_confirm: true, check: { items: [] } }); await wait();
out.push([asked[3].data.title, asked[3].data.force]);
asked[3].yes({ task_id: 8 }); await wait();
out.push([hidden, told.length, drawer.task.title]);
hidden = 0; drawer.save(); asked[4].yes({ task_id: 3 }); await wait(); out.push(hidden);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(0, 'B', array(array('first', 7, true)), array('task_created')), array('B', 1), array(0, 2, 'Three'), 1), $out);
	}
}

function test_moved_on_answer_of_a_discussion_does_not_take_another_ones_place()
{
	$code = 'var main = { root: el("div"), messages: [], drawSide: function () {}, syncAddress: function () {} }, panel = el("div");
function storedWidth() { return 0; } function endResize() {} function applyWidth() {}
var view = { drawn: [], stop: function () {}, editHoldEnd: function () {}, drawCenter: function () { this.drawn.push(this.channel.id); }, scrollToEnd: function () {}, schedule: function () {} };
' . moved_on_part('assets/js/workspace.js', "        view.drop = function () {", "\n        };");
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	// With what stands before load(), the count of the last one asked for.
	$start = strrpos(substr($source, 0, (int) strpos($source, '        view.load = function (threadId, messageId) {')), "\n        });");
	$code = str_replace('        view.drop =', '(function () { view.drop =', $code);
	$close = strpos($code, '(function () { view.drop =');
	$load = substr($source, $start + 12, strpos($source, "\n        };", $start) + 11 - $start - 12);
	$code = substr($code, 0, $close) . '(function () {' . $load . substr($code, $close + 14) . ' })();';

	$out = moved_on_run($code, <<<'JS'
var answer = function (id) { return { channel: { id: id }, messages: [] }; };
view.load(5, 0); view.load(6, 0);
asked[1].yes(answer(6)); await wait(); asked[0].yes(answer(5)); await wait();
out.push([view.drawn, view.channel.id]);
view.drawn = []; view.load(5, 0); view.load(6, 0);
asked[3].yes(answer(6)); await wait(); asked[2].no({ message: 'no' }); await wait();
out.push([view.channel && view.channel.id, said.slice()]);
view.load(5, 0); view.close(); asked[4].yes(answer(5)); await wait();
out.push(view.channel);
view.drawn = []; view.load(5, 0); view.drop(); asked[5].yes(answer(5)); await wait();
out.push([view.drawn, view.channel]);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(array(6), 6), array(6, array()), null, array(array(), null)), $out);
	}
}

function moved_on_app()
{
	return 'var app = { opened: [], drawSide: function () {}, open: function (id) { this.opened.push(id); } };
Object.assign(app, {' . moved_on_part('assets/js/workspace.js', "\n        reloadHere: function (channelId) {", "\n        showArchived: function () {") . '} });';
}

function test_moved_on_answer_of_a_channels_setting_does_not_pull_back()
{
	$out = moved_on_run(moved_on_app(), <<<'JS'
var list = { channels: [], groups: [] };
app.channel = { id: 2 }; app.reloadHere(2); asked[0].yes(list); await wait(); out.push(app.opened.slice());
app.reloadHere(2); app.channel = { id: 3 }; asked[1].yes(list); await wait(); out.push(app.opened.slice());
app.channel = { id: 2 }; app.openAsked = 3; app.reloadHere(2); asked[2].yes(list); await wait(); out.push(app.opened.slice());
app.reloadChannels(4); asked[3].yes(list); await wait(); out.push(app.opened.slice());
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(2), array(2), array(2), array(2, 4)), $out);
	}

	// The settings of the open channel's menu all go that way.
	$menu = moved_on_part('assets/js/workspace.js', "api('ws_guest_end', { channel_id", "api('ws_channel_leave', { channel_id");
	pg_assert_false(strpos($menu, 'self.reloadChannels(channel.id)'));
}

function test_moved_on_answer_of_a_leave_or_a_summary_keeps_the_open_channel()
{
	$leave = moved_on_part('assets/js/workspace.js', "api('ws_channel_leave', { channel_id: channel.id })", '.catch(fail);');
	$summary = moved_on_part('assets/js/workspace.js', "api('ws_channel_summary', { channel_id: channel.id", '.catch(fail);');
	$out = moved_on_run('var channel = { id: 2 }, rich = null, area = { value: "x" }, drawn = [];
function staysOn() {}
var self = { reloadChannels: function () {}, drawEmptyCenter: function () { drawn.push("empty"); }, drawCenter: function () { drawn.push(this.channel.id); } };
function leave() { ' . $leave . ' } function summary() { ' . $summary . ' }', <<<'JS'
self.channel = { id: 2 }; leave(); summary(); self.channel = { id: 3 };
asked[0].yes({}); asked[1].yes({ channel: { id: 2 } }); await wait(); out.push([drawn.slice(), self.channel.id, said.slice()]);
self.channel = { id: 2 }; summary(); asked[2].yes({ channel: { id: 2, n: 1 } }); await wait(); out.push([drawn.slice(), self.channel.n]);
leave(); asked[3].yes({}); await wait(); out.push([drawn.slice(), self.channel]);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(array(), 3, array('summary_saved')), array(array(2), 1), array(array(2, 'empty'), null)), $out);
	}
}

function test_moved_on_answer_of_a_version_is_not_the_one_put_back()
{
	$steps = <<<'JS'
var draw = function (id) { return { version: { id: id, html: 'v' + id } }; };
press(0); asked[0].yes(draw(1)); await wait(); out.push([shown(), idle(), chosen.id]);
press(1); out.push([idle(), chosen]);
press(0); asked[2].yes(draw(1)); await wait(); asked[1].yes(draw(2)); await wait(); out.push([shown(), idle(), chosen.id]);
press(1); asked[3].no({ message: 'lost' }); await wait(); out.push([shown(), idle(), chosen, said]);
JS;
	$wanted = array(array('v1', false, 1), array(true, null), array('v1', false, 1), array('', true, null, array('lost')));

	$mine = moved_on_part('assets/js/workspace.js', "                    item.addEventListener('click', function () {\n                        Array.prototype.forEach.call(list", "\n                    });");
	$out = moved_on_run('var note = { id: 1 }, list = el("div"), view = el("div"), restore = { disabled: true }, chosen = null, rows = [];
function setHtml(node, html) { node.text = html; } function chipMenus() {}
function shown() { return words(view); } function idle() { return restore.disabled; } function press(i) { rows[i].press(); }
(function () { var asked = 0; [{ id: 1 }, { id: 2 }].forEach(function (version) { var item = el("button"); list.appendChild(item); rows.push(item);
' . $mine . ' }); })();', $steps);

	if ($out !== null) {
		pg_assert_same($wanted, $out);
	}

	$channel = moved_on_part('assets/js/workspace_channel_notes.js', '        var showOne = function (version, row) {', "\n        };");
	$out = moved_on_run('var card = { id: 1 }, list = el("div"), view = el("div"), putBack = { disabled: true }, editable = true, chosen = null, showOne;
var kit = { api: api, fail: fail, clear: clear, el: el }, hooks = { setHtml: function (node, html) { node.text = html; }, chipMenus: function () {} };
function shown() { return words(view); } function idle() { return putBack.disabled; } var rows = [el("div"), el("div")]; list.kids = rows; function press(i) { showOne({ id: i + 1, saved: "" }, rows[i]); }
(function () { var asked = 0; ' . str_replace('var showOne =', 'showOne =', $channel) . ' })();', $steps);

	if ($out !== null) {
		pg_assert_same($wanted, $out);
	}
}

function test_an_order_of_channels_that_was_not_kept_goes_back()
{
	$out = moved_on_run('function byName(a, b) { return a < b ? -1 : 1; }
var app = { drawn: 0, drawSide: function () { this.drawn++; }, ids: [], side: { querySelectorAll: function () { return app.ids.map(function (id) { return { getAttribute: function () { return String(id); } }; }); } },
' . moved_on_method('saveOrder: function () {') . ' };', <<<'JS'
BOOT.channels = [{ id: 1, sort: 1, name: 'a' }, { id: 2, sort: 2, name: 'b' }, { id: 3, sort: 3, name: 'c' }];
var now = function () { return BOOT.channels.map(function (c) { return c.id; }).join(''); };
app.ids = [3, 1, 2]; app.saveOrder(); out.push(now()); asked[0].no({ message: 'lost' }); await wait(); out.push([now(), app.drawn, said.slice()]);
app.ids = [3, 1, 2]; app.saveOrder(); asked[1].yes({}); await wait(); out.push([now(), app.drawn]);
app.ids = [2, 3, 1]; app.saveOrder(); app.ids = [1, 2, 3]; app.saveOrder(); asked[2].no({ message: 'x' }); asked[3].no({ message: 'y' }); await wait(); out.push(now());
JS
	);

	if ($out !== null) {
		pg_assert_same(array('312', array('123', 1, array('lost')), array('312', 1), '312'), $out);
	}
}

function test_a_channel_list_that_was_not_read_is_not_told_as_no_channel()
{
	$out = moved_on_run('var parts, foot, seq = 0, pgUI = { dialog: { show: function () {} } };
function docDialog() { parts = { body: el("div"), root: {} }; return parts; } function field(label, control) { return control; } function docFoot() { return { disabled: false }; }
' . moved_on_part('assets/js/pg_assistant_cards.js', '    function sendDocument(data, words, post) {', "\n    }\n") . '
var line = { doc_no_channel: "none", failed: "not read" };
function run(answer) { sendDocument({ title: "", text: "" }, line, function () { return answer; }); return wait().then(function () { return words(parts.body); }); }', <<<'JS'
out.push(await run(Promise.reject('')), await run(Promise.reject('refused')), await run(Promise.resolve({ channels: [] })), await run(Promise.resolve({ channels: [{ id: 1, name: 'alpha' }] })));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('not read', 'refused', 'none', 'alpha'), $out);
	}
}

// The classic checkout's installment boxes, in the source and in the copy
// the site loads.
function test_classic_checkout_keeps_no_other_cards_installments()
{
	$parts = array(
		'frontend.src.js' => array("    var payment_accept_installment = software_\$('input[name=payment_gateway_installment_option]');", 'software.init_accordions()'),
		'frontend.min.js' => array('if(software_$("input[name=payment_gateway_installment_option]").length)', 'software.init_accordions()'),
	);

	foreach ($parts as $file => $edges) {
		$out = moved_on_run('var console_log = console.log, software_path = "/", software_directory = "pinegrap", card = "5528790", shown = {}, text = {}, single = 0, typed = null, sent = [];
console.log = function (line) { if (typeof line === "string") { console_log(line); } };
var software = { init_accordions: function () {} };
function software_$(selector) {
	var each = String(selector).split(", ");
	var box = { length: 1, click: function () { return box; }, val: function () { return selector === "#card_number" ? card : "100"; }, on: function (names, run) { typed = run; return box; }, prop: function () { if (/value=1/.test(selector)) { single++; } return box; }, html: function (words) { text[selector.slice(1, 4)] = words; return box; }, attr: function (name, value) { each.forEach(function (one) { shown[one] = !/none/.test(value); }); return box; } };
	return box;
}
software_$.ajax = function (request) { sent.push(request); };
' . moved_on_part($file, $edges[0], $edges[1]), <<<'JS'
var good = function (price) { return { two_supported: '1', monthlytwo: price, totaltwo: price, three_supported: '0', six_supported: '0', nine_supported: '0', twelve_supported: '0' }; };
var row = function () { return [!!shown['#twoinstallment'], text.two]; };
sent[0].success(good('A')); out.push(row());
card = '4111111'; typed(); card = '5400000'; typed();
sent[2].success(good('C')); sent[1].success(good('B')); out.push(row());
sent[1].error && sent[1].error(); out.push(row()[0]);
card = '4000000'; typed(); single = 0; if (sent[3].error) { sent[3].error(); } out.push([row()[0], single]);
sent[3].success(good('D')); single = 0; sent[3].success({ status: 'error', message: 'no' }); out.push([row()[0], single]);
sent[3].success(good('D')); sent[3].success('<html>'); out.push(row()[0]);
JS
		);

		if ($out !== null) {
			pg_assert_same(array(array(true, 'A x 2 <br/>A'), array(true, 'C x 2 <br/>C'), true, array(false, 1), array(false, 1), false), $out, $file);
		}
	}
}
