<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the Workspace, the assistant's talk and the image editor do
 * with a read or a write that got no answer: the person is told in the
 * product's own words, a failure is not kept in the place of the answer, and
 * the next try asks the server again.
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

// An api() answered by the test when it wants to, and elements that keep
// what was drawn in them.
function failed_read_ground()
{
	return <<<'JS'
var asked = [], said = [], out = [];
function api(action, data) { return new Promise(function (yes, no) { asked.push({ action: action, data: data, yes: yes, no: no }); }); }
function fail(error) { said.push(error.message); }
function t(key) { return key; }
function wait() { return new Promise(function (go) { setImmediate(function () { setImmediate(go); }); }); }
function El(name, text) { this.name = name || ''; this.text = text || ''; this.kids = []; this.on = {}; this.children = []; var self = this; this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
El.prototype = { appendChild: function (kid) { this.kids.push(kid); kid.parentNode = this; return kid; }, setAttribute: function () {}, removeAttribute: function () {}, addEventListener: function (n, run) { this.on[n] = run; }, insertAdjacentHTML: function () {}, querySelector: function () { return null; } };
function el(tag, name, text) { return new El(name, text); }
function clear(node) { node.kids.forEach(function (kid) { kid.parentNode = null; }); node.kids = []; return node; }
function words(node) { return node.text + node.kids.map(words).join('|'); }
var lost = new Error('no answer');
process.on('unhandledRejection', function (error) { out.push('unhandled ' + error.message); });
JS;
}

// Runs $body (an async function's body that fills out) after the ground and
// $code; what it prints as JSON, or null when Node is not here.
function failed_read_run($code, $body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfailed');
	file_put_contents($file, failed_read_ground() . "\n" . $code . "\n;(async function () {\n" . $body . "\nawait wait();\nconsole.log(JSON.stringify(out));\nprocess.exit(0);\n})();");
	$lines = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);

	if ($status === 127) {
		return null;
	}

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), substr(implode("\n", $lines), 0, 800));

	return $out;
}

// The part of a script from $from up to and with the first $to after it.
function failed_read_part($file, $from, $to)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $from);
	$end = strpos($source, $to, $start);
	pg_assert_true($end !== false, $to);

	return substr($source, $start, $end - $start + strlen($to)) . "\n";
}

// One method of the image editor.
function failed_read_method($file, $name)
{
	return failed_read_part($file, 'Editor.prototype.' . $name . ' = function', "\n    };");
}

function test_failed_read_new_task_says_that_its_fields_did_not_come()
{
	$out = failed_read_run('var window = { PGWsTaskFields: {} }, document = { body: { contains: function () { return true; } } }; function newFieldsDraw() {}'
		. failed_read_part('workspace_task_read.js', 'function newFieldsLoad(', "\n    }\n"), <<<'JS'
var ctx = { drawer: { fields: { channel: { value: '1' } } }, h: { api: api, clear: clear, el: el, t: t }, fieldsBox: el('div') };
newFieldsLoad(ctx, null);
asked[0].no(lost);
await wait();
out.push(words(ctx.fieldsBox));
newFieldsLoad(ctx, null);
ctx.fieldChannel = 2;
asked[1].no(lost);
await wait();
out.push(words(ctx.fieldsBox));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('no answer', ''), $out, 'the first says it, a channel left meanwhile says nothing');
	}
}

function test_failed_read_flow_variable_not_kept_is_told()
{
	$out = failed_read_run('var state = { flow: { id: 1, variables: [] } }, K = { api: api, fail: fail, ask: function () { return Promise.resolve(true); } }, drawn = 0; function field() { return el(); } function variableShown(kind, value) { return value; } function variableTyped(kind, value) { return value; } function announce() {} function draw() { drawn++; }'
		. failed_read_part('workspace_flow.js', 'function correct(item, stored) {', "\n        }\n"), <<<'JS'
correct({ name: 'count' }, { kind: 'number', value: '3' });
await wait();
asked[0].no(lost);
await wait();
out.push(said, drawn);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('no answer'), 0), $out);
	}
}

function test_failed_read_saved_replies_are_asked_again_soon()
{
	$out = failed_read_run('var clock = 1000000; Date.now = function () { return clock; }; function conversationOf() { return 0; }'
		. failed_read_part('workspace_replies.js', 'var KEEP_MS', 'var cache = {};')
		. failed_read_part('workspace_replies.js', 'function cached(', "\n    }\n"), <<<'JS'
cached(1, api, null, 0);
asked[0].no(lost);
await wait();
out.push(cached(1, api, null, 0), asked.length);
clock += 6000;
cached(1, api, null, 0);
out.push(asked.length);
asked[1].yes({ items: ['hello'] });
await wait();
out.push(cached(1, api, null, 0));
clock += 61000;
cached(1, api, null, 0);
asked[2].no(lost);
await wait();
out.push(cached(1, api, null, 0), asked.length);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(), 1, 2, array('hello'), array('hello'), 3), $out, 'not at every key, soon again, and what was read stands');
	}
}

function test_failed_read_saved_replies_drawer_does_not_load_for_ever()
{
	$out = failed_read_run('var body = el(), channelId = 1, shown = { view: 0, list: null }, h = { api: api, fail: fail, clear: clear }, footer = el();'
		. failed_read_part('workspace_replies.js', 'function list() {', "\n        }\n"), <<<'JS'
list();
asked[0].no(lost);
await wait();
out.push(words(body));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('no answer'), $out);
	}
}

function test_failed_read_of_a_difference_does_not_say_the_change_is_gone()
{
	$out = failed_read_run('var document = {}; function keepChoices() {} function node() { var parts = {}; return { setAttribute: function () {}, querySelector: function (name) { parts[name] = parts[name] || el(); if (name === ".drawer-header") { parts[name].querySelector = function () { return name2 = name2 || el(); }; } return parts[name]; } }; } var name2 = null, diff = null;'
		. failed_read_part('workspace_assist.js', 'function loadDiff(change) {', "\n    }\n")
		. failed_read_part('workspace_assist.js', 'function fillDiff(answer) {', "\n    }\n"), <<<'JS'
var h = { api: api, el: el, t: t };
diff = { change: 0, turn: 0, node: node(), h: h };
loadDiff(1);
asked[0].no(lost);
await wait();
out.push(words(diff.node.querySelector('.drawer-body')));
diff = { change: 0, turn: 0, node: node(), h: h };
loadDiff(2);
asked[1].yes({});
await wait();
out.push(words(diff.node.querySelector('.drawer-body')));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('no answer', 'assist_gone'), $out);
	}
}

// A gateway that gave up on a long upload does not know whether the file was
// posted: that is a lost answer, as for every other request. A refusal is not.
function test_an_upload_a_gateway_gave_up_on_is_a_lost_answer()
{
	$out = failed_read_run('var CFG = {}, window = {}, sent = []; function FormData() { this.append = function () {}; } function XMLHttpRequest() { var on = this.on = {}; this.upload = { addEventListener: function () {} }; this.addEventListener = function (name, run) { on[name] = run; }; this.open = this.send = function () {}; sent.push(this); }'
		. failed_read_part('workspace.js', 'function noAnswer() {', "\n    }\n")
		. failed_read_part('workspace.js', 'function apiUploadOnce(', "\n    }\n"), <<<'JS'
for (const [status, text] of [[504, '<html>'], [502, ''], [413, '<html>'], [500, 'x'], [502, '{"status":"error","message":"no"}']]) {
    var one = apiUploadOnce('ws_attach', {}, {}, 'a.txt');
    one.xhr.status = status;
    one.xhr.responseText = text;
    one.xhr.on.load();
    await one.done.catch(function (error) { out.push([error.message, !!error.lost]); });
}
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('error_no_answer', true), array('error_no_answer', true), array('upload_too_large_server', false), array('error_generic', false), array('no', false)), $out);
	}
}

// Cancel pressed while a reply is being saved, and another one begun: the
// answer of the first neither clears the second form nor hides its refusal.
function test_late_save_of_a_saved_reply_keeps_the_form_being_written()
{
	$out = failed_read_run('var body = el(), footer = el(), channelId = 1, cache = {}, shown = { view: 0, list: null }, toasts = 0, made = []; El.prototype.focus = function () {}; footer.classList = body.classList;'
		. 'var h = { api: api, fail: fail, clear: function (n) { return clear(n); }, toast: function () { toasts++; }, richField: function () { return null; }, formRow: function (label, field) { return field; }, button: function (name, text) { var b = el("button", name, text); made.push(b); return b; } };'
		. failed_read_part('workspace_replies.js', 'function forget() {', "\n    }\n")
		. failed_read_part('workspace_replies.js', 'function list() {', "\n        }\n")
		. failed_read_part('workspace_replies.js', 'function form(item, scope) {', "\n        }\n"), <<<'JS'
form(null, 'personal');
var cancel = made[0], save = made[1];
save.on.click();
cancel.on.click();
form(null, 'personal');
var kept = body.kids[0];
asked[0].yes({});
await wait();
out.push(body.kids[0] === kept, toasts, asked.length);
made[3].on.click();
form(null, 'personal');
asked[2].no(new Error('taken'));
await wait();
out.push(said);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(true, 1, 2, array('taken')), $out);
	}
}

// The buttons act on the proposal on the screen: not on one still on its way,
// and an earlier answer never takes the place of the one asked for last.
function test_late_read_of_a_difference_is_not_what_the_buttons_act_on()
{
	$out = failed_read_run('var document = {}; function keepChoices() {} function chosen() { return []; } function asksFirst() { return Promise.resolve(true); } function appliedSaid() {} function node() { var parts = {}; return { setAttribute: function () {}, querySelectorAll: function () { return []; }, querySelector: function (name) { parts[name] = parts[name] || el(); if (name === ".drawer-header") { parts[name].querySelector = function () { return el(); }; } return parts[name]; } }; } var diff = null;'
		. failed_read_part('workspace_assist.js', 'function loadDiff(change) {', "\n    }\n")
		. failed_read_part('workspace_assist.js', 'function fillDiff(answer) {', "\n    }\n")
		. failed_read_part('workspace_assist.js', 'function decide(button, action) {', "\n    }\n")
		. failed_read_part('workspace_assist.js', 'function decided(shown', "\n    }\n")
		. failed_read_part('workspace_assist.js', 'function diffClick(event) {', "\n    }\n"), <<<'JS'
var h = { api: api, el: el, t: t, fail: fail };
function press(what, change) {
    var button = { tagName: 'BUTTON', disabled: false, getAttribute: function (name) { return (name === 'data-ws-diff') ? what : String(change || 0); } };
    diffClick({ target: { closest: function () { return button; } } });
}
diff = { change: 0, turn: 0, node: node(), h: h, view: { sync: function () {} } };
loadDiff(1);
asked[0].yes({ body: 'one' });
await wait();
press('go', 2);
press('apply');
await wait();
out.push([diff.node.querySelector('.drawer-body').innerHTML, asked[2].action, asked[2].data.change_id]);
press('go', 3);
asked[3].yes({ body: 'three' });
await wait();
asked[1].yes({ body: 'two' });
await wait();
out.push([diff.node.querySelector('.drawer-body').innerHTML, diff.change]);
asked[2].yes({});
await wait();
out.push([diff.node.querySelector('.drawer-body').innerHTML, asked.length]);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('one', 'ws_ai_change_apply', 1), array('three', 3), array('three', 4)), $out);
	}
}

function test_failed_read_mail_list_keeps_the_answer_asked_for_last()
{
	$out = failed_read_run('var listNode = { innerHTML: "first" }, lineNode = {}, current = 5, w = t, root = { querySelector: function (name) { return (name === ".ws-mail-list") ? listNode : lineNode; } }, window = { location: { search: "?view=open" } }, document = { createTextNode: function (text) { return el("", "", text); } }, h = { api: api, fail: fail, el: el }; function badge() {} function button() { return { getAttribute: function () { return "0"; }, setAttribute: function () {}, removeAttribute: function () {}, appendChild: function (kid) { return el(); } }; }'
		. failed_read_part('workspace_mail.js', "        // After a change made in the pane (status, holder", "h.fail(error);\n            });\n        }\n")
		. failed_read_part('workspace_mail.js', 'function check(button) {', "h.fail(error);\n            });\n        }\n"), <<<'JS'
refresh();
refresh();
asked[1].yes({ list: 'open again' });
await wait();
asked[0].yes({ list: 'closed' });
await wait();
out.push(listNode.innerHTML);
check(button());
refresh();
asked[3].yes({ list: 'held' });
await wait();
asked[2].yes({ list: 'read before', html: '' });
await wait();
out.push(listNode.innerHTML, asked.length, asked[4].action);
asked[4].yes({ list: 'held and new' });
await wait();
out.push(listNode.innerHTML);
check(button());
asked[5].yes({ list: 'checked', html: '' });
await wait();
out.push(listNode.innerHTML, asked.length);
JS
	);

	if ($out !== null) {
		pg_assert_same(array('open again', 'held', 5, 'ws_mail_rows', 'held and new', 'checked', 6), $out);
	}
}

function test_failed_read_of_the_earlier_talk_is_told_under_its_button()
{
	$out = failed_read_run('var words2 = { failed: "failed", unread: "unread" }, assistant = { key: "a" }, lines = [{ id: 9 }], earlier = true, earlierSay = "", drawn = [], sent = []; function send(data) { var one = { done: function (run) { one.yes = run; return one; }, fail: function (run) { one.no = run; return one; } }; sent.push(one); return one; } function draw() { drawn.push(earlierSay); } function designsNow(all) { return all; } function merge(a, b) { return a.concat(b); } function takeQuestions() {}'
		. str_replace(array('words.failed', 'words.unread'), array('words2.failed', 'words2.unread'), failed_read_part('pg_assistant_talk.js', 'function showEarlier() {', "\n        }\n")), <<<'JS'
showEarlier();
if (sent[0].no) { sent[0].no(); }
showEarlier();
sent[1].yes({ status: 'error' });
showEarlier();
sent[2].yes({ status: 'success', data: { lines: [{ id: 1 }], earlier: false } });
out.push(drawn, lines.length);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('unread', 'unread', ''), 2), $out);
	}
}

// New conversation was pressed while the earlier lines were on their way:
// they belong to the talk before it, and so does their failure.
function test_late_read_of_the_earlier_talk_stays_out_of_a_new_conversation()
{
	$out = failed_read_run('var words2 = { failed: "failed", unread: "unread" }, assistant = { key: "a" }, lines = [{ id: 9 }], earlier = true, earlierSay = "", drawn = 0, sent = []; function send(data) { var one = { done: function (run) { one.yes = run; return one; }, fail: function (run) { one.no = run; return one; } }; sent.push(one); return one; } function draw() { drawn++; } function designsNow(all) { return all; } function merge(a, b) { return a.concat(b); } function takeQuestions() {}'
		. str_replace(array('words.failed', 'words.unread'), array('words2.failed', 'words2.unread'), failed_read_part('pg_assistant_talk.js', 'function showEarlier() {', "\n        }\n")), <<<'JS'
showEarlier();
showEarlier();
showEarlier();
sent[0].yes({ status: 'success', data: { lines: [{ id: 1 }], earlier: true } });
sent[1].yes({ status: 'success', data: { lines: [{ id: 1 }], earlier: true } });
out.push(lines.length, drawn);
lines = [];
earlier = false;
showEarlier();
sent[2].no();
lines = [{ id: 20 }];
sent[3].yes({ status: 'success', data: { lines: [{ id: 1 }], earlier: true } });
out.push(lines.length, earlier, drawn);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(2, 1, 1, false, 1), $out);
	}
}

function test_failed_read_of_a_data_layer_is_no_refusal()
{
	$out = failed_read_run('var later = [], DATA_AGAIN_MS = 5000, setTimeout = function (run, ms) { later.push([run, ms]); }, X = { config: function () { return { api: "x" }; } }; function Editor() { this.dataAsked = {}; this.dataReads = {}; this.panels = 0; } Editor.prototype.request = function (data) { return api(data.action, data); }; Editor.prototype.dataRead = function (table, read) { this.dataReads[String(table)] = read; }; Editor.prototype.renderPanel = function () { this.panels++; };'
		. failed_read_method('pg_image_editor_data.js', 'dataLoad'), <<<'JS'
var e = new Editor(), got = [];
e.dataLoad(4, function (read) { got.push(read); });
asked[0].yes(null);
await wait();
e.dataLoad(4);
out.push(got.slice(), Object.keys(e.dataReads), asked.length, later[0][1]);
later.pop()[0]();
e.dataLoad(4, function (read) { got.push(read); });
asked[1].no(lost);
await wait();
out.push(got.length);
later.pop()[0]();
e.dataLoad(4);
asked[2].yes({ status: 'success', read: { state: 'refused' } });
await wait();
out.push(e.dataReads['4']);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array(null), array(), 1, 5000, 2, array('state' => 'refused')), $out);
	}
}

function test_failed_read_of_a_clip_is_fetched_again_when_it_is_picked_again()
{
	$out = failed_read_run('var fetched = 0, fetch = function () { fetched++; return Promise.reject(lost); }, M = { soundSrcOk: function () { return true; } }, X = { video: { message: function () { return "clip failed"; } } }; function origin() { return ""; } function Editor() { this.clipSources = {}; this.clipFailed = {}; } Editor.prototype.showMessage = function (text, bad) { if (bad) { said.push(text); } }; Editor.prototype.renderPanel = function () {};'
		. ((strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_clip.js'), 'clipAgain = function') !== false) ? failed_read_method('pg_image_editor_clip.js', 'clipAgain') : '')
		. failed_read_method('pg_image_editor_clip.js', 'clipSource')
		. failed_read_method('pg_image_editor_clip.js', 'clipOpened')
		. failed_read_method('pg_image_editor_clip.js', 'clipAdd'), <<<'JS'
var e = new Editor();
await e.clipAdd({ url: 'a.mp4' });
await wait();
e.clipSource('a.mp4').then(null, function () {});
await wait();
out.push(fetched, said.length);
await e.clipAdd({ url: 'a.mp4' });
await wait();
out.push(fetched, said.length);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(1, 1, 2, 2), $out, 'the stage does not fetch it again by itself, a press does');
	}
}

function test_failed_read_of_a_sound_is_fetched_again_when_it_is_picked_again()
{
	$out = failed_read_run('var fetched = 0, fetch = function () { fetched++; return Promise.reject(lost); }, window = { fetch: fetch }, M = { soundSrcOk: function () { return true; }, SOUND_MAX: 9 }; function origin() { return ""; } function Editor() { this.soundBufs = {}; this.soundStamp = 0; } Editor.prototype.soundContext = function () { return {}; }; Editor.prototype.sounds = function () { return []; }; Editor.prototype.render = Editor.prototype.soundStop = function () {};'
		. failed_read_method('pg_image_editor_sound.js', 'soundLoad')
		. failed_read_method('pg_image_editor_sound.js', 'addSound'), <<<'JS'
var e = new Editor();
e.addSound({ url: 'a.mp3' });
await wait(); await wait();
out.push(fetched, e.soundNotice);
e.addSound({ url: 'a.mp3' });
await wait(); await wait();
out.push(fetched);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(1, 'soundError', 2), $out);
	}
}

// The Languages button and its box: the reads get $answers in turn, the
// first at opening, the others at a press; what the button, the box and the
// focus say after each.
function failed_read_languages($answers)
{
	return failed_read_run('var M = {}, langNote = function () { return ""; }, button = function () { return { focus: function () {} }; }; el = function (tag, attrs, kids) { var node = new El("", attrs && attrs.text); node.contains = function () { return true; }; Object.defineProperty(node, "textContent", { set: function (text) { node.text = text; node.kids = []; } }); (kids || []).forEach(function (kid) { if (kid && kid.kids) { node.appendChild(kid); } }); return node; };'
		. 'function Editor() { this.opts = {}; this.langBtn = { hidden: true }; this.root = el("div"); this.confirmBox = null; this.langAsk = "de"; } Editor.prototype.openFile = Editor.prototype.save = Editor.prototype.requestClose = function () {}; Editor.prototype.request = function (data) { return api(data.action, data); };'
		. failed_read_part('pg_image_editor_artboard.js', 'var openLanguagesFile = ', "\n    };")
		. failed_read_method('pg_image_editor_artboard.js', 'languagesButton')
		. failed_read_method('pg_image_editor_artboard.js', 'loadLanguages')
		. failed_read_method('pg_image_editor_artboard.js', 'openLanguages')
		. failed_read_part('pg_image_editor_artboard.js', 'Editor.prototype.showLanguages = function', "this.langAll.disabled = true;\n") . '} };'
		. failed_read_part('pg_image_editor_langview.js', "['save', 'requestClose', 'openLanguages'].forEach(", "\n    });"), 'var answers = ' . json_encode($answers) . ';' . <<<'JS'
var e = new Editor();
e.openFile({ canvas: true, file: { id: 3 } });
for (var i = 0; i < answers.length; i++) {
	if (i) { e.openLanguages(); }
	if (answers[i] === 'lost') { asked[i].no(lost); } else { asked[i].yes(answers[i]); }
	await wait();
	out.push([e.langBtn.hidden, i ? words(e.langList) : '', i ? (e.confirmReturn === e.langBtn) : null, e.langAsk]);
}
JS
	);
}

function test_failed_read_of_the_languages_keeps_the_button()
{
	$none = array('status' => 'success', 'words' => 0, 'languages' => array());
	$error = array('status' => 'error', 'message' => 'x');

	foreach (array('lost', null, $error) as $failed) {
		$out = failed_read_languages(array($failed, $failed, $none));

		if ($out !== null) {
			pg_assert_same(array(
				array(false, '', null, 'de'),
				array(false, 'langError', true, ''),
				array(true, 'langNone', false, ''),
			), $out, 'the press reads again and says a failure; a list with no words takes the button away');
		}
	}
}

function test_failed_read_a_picture_with_no_words_has_no_languages_button()
{
	$out = failed_read_languages(array(array('status' => 'success', 'words' => 0, 'languages' => array())));

	if ($out !== null) {
		pg_assert_same(array(array(true, '', null, 'de')), $out);
	}

	$out = failed_read_languages(array(array('status' => 'success', 'words' => 2, 'languages' => array(array('code' => 'de')))));

	if ($out !== null) {
		pg_assert_same(array(array(false, '', null, 'de')), $out);
	}
}

function test_failed_read_of_a_photos_base_is_not_kept()
{
	$out = failed_read_run('var X = { post: function (data) { return api(data.action, data); } }; function Editor() { this.langFileId = 3; }'
		. failed_read_method('pg_image_editor_artboard.js', 'langBaseImage'), <<<'JS'
var e = new Editor();
e.langBaseImage({ base: 7 }).then(null, function (error) { out.push(error.message); });
e.langBaseImage({ base: 7 }).then(null, function () {});
out.push(asked.length);
asked[0].no(lost);
await wait();
e.langBaseImage({ base: 7 }).then(null, function () {});
out.push(asked.length);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(1, 'no answer', 2), $out);
	}
}

function test_failed_read_save_as_template_is_told()
{
	$out = failed_read_run('var made = null; function el(tag, attrs) { made = attrs; return made; } var item ='
		. str_replace('Editor.menuItems.push(Object.assign(', '', failed_read_part('pg_image_editor_artboard.js', "Editor.menuItems.push(Object.assign(function () {\n        var self = this, on = !this.canvasTemplate;", "        } });\n    }")) . ';', <<<'JS'
var e = { canvasTemplate: false, opts: { fileId: 3 }, saveMode: 'replace', toggleSaveMenu: function () {}, request: function (data) { return api(data.action, data); }, showMessage: function (text) { said.push(text); } };
item.call(e);
made.onclick();
asked[0].no(lost);
await wait();
out.push(said, e.canvasTemplate);
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('saveError'), false), $out);
	}
}

function test_failed_read_upload_is_told_in_the_products_words()
{
	$out = failed_read_run('var posts = 0, X = { config: function () { return {}; }, post: function () { posts++; return Promise.reject(new Error("Failed to fetch")); } }, M = { uploadChunked: function () { return false; } }; function Editor() {}'
		. failed_read_part('pg_image_editor_upload.js', 'function send(', "\n    }\n")
		. failed_read_part('pg_image_editor_upload.js', 'function done(', "\n    }\n")
		. failed_read_method('pg_image_editor_upload.js', 'uploadSend'), <<<'JS'
var e = new Editor();
await e.uploadSend({ size: 1 }, 'video', {}, { error: 'clipUploadError' }).then(null, function (error) { out.push(error.message); });
await e.uploadSend({ size: 1 }, 'file', {}).then(null, function (error) { out.push(error.message); });
JS
	);

	if ($out !== null) {
		pg_assert_same(array('clipUploadError', 'uploadError'), $out);
	}
}

// The drawers of workspace.js: one node for each id, as offcanvas() keeps it.
function failed_read_drawers()
{
	return <<<'JS'
var drawers = {}, footer = el(), CFG = { urls: {} }, BOOT = { channels: [{ id: 1, name: 'one', joined: 1 }, { id: 2, name: 'two', joined: 1 }] };
function offcanvas(id) { var body = el(), kept = drawers[id] = drawers[id] || { body: body, querySelector: function (what) { return (what === '.drawer-body') ? kept.body : ((what === '.drawer-footer') ? footer : el()); } }; return kept; }
function showOffcanvas() {} function hideOffcanvas() {} function icon() { return el(); } function toast() {} function save() { return Promise.resolve(); }
function skeleton() { return el('', '', 'waits'); }
function button(name, text) { return el('', name, text); }
function nextId(id) { return id; } function formRow() { return el(); } var made;
function select(items, value) { made = el(); made.value = value; return made; }
function check() { return { box: el(), node: el() }; }
JS
		. "\n" . failed_read_part('workspace.js', 'function listFailed(box, error) {', "\n    }\n");
}

function test_failed_read_workspace_lists_say_why_they_are_empty()
{
	$out = failed_read_run(failed_read_drawers()
		. failed_read_part('workspace.js', 'function openInbox(onChange) {', "\n    }\n")
		. failed_read_part('workspace.js', 'function scheduledMessagesList(', "\n    }\n")
		. 'var app = {' . failed_read_part('workspace.js', "showArchived: function () {", "\n        },") . failed_read_part('workspace.js', "showAudit: function () {", "\n        },") . '};', <<<'JS'
var box = el();
openInbox(); scheduledMessagesList(box, 1); app.showArchived(); app.showAudit();
asked.forEach(function (one) { one.no(lost); });
await wait();
out.push(words(drawers['ws-inbox'].body), words(box), words(drawers['ws-archived'].body), words(drawers['ws-audit'].body));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('no answer', 'no answer', 'no answer', 'audit_help|no answer'), $out);
	}
}

// Opened twice while the line is slow: each channel once.
function test_failed_read_workspace_lists_opened_twice_are_drawn_once()
{
	$out = failed_read_run(failed_read_drawers()
		. 'var app = {' . failed_read_part('workspace.js', "showArchived: function () {", "\n        },") . failed_read_part('workspace.js', "showAudit: function () {", "\n        },") . '};', <<<'JS'
app.showArchived(); app.showArchived(); app.showAudit(); app.showAudit();
asked.forEach(function (one) { one.yes({ archived: [], channels: [] }); });
await wait();
out.push(words(drawers['ws-archived'].body), words(drawers['ws-audit'].body));
JS
	);

	if ($out !== null) {
		pg_assert_same(array('no_archived', 'audit_help|no_private_channels'), $out);
	}
}

function test_failed_read_a_meeting_is_handed_to_the_channel_shown()
{
	$out = failed_read_run(failed_read_drawers() . failed_read_part('workspace.js', 'function meetingTransfer(note) {', "\n        }\n"), <<<'JS'
var none = { decisions: [], actions: [], seen: 'x' };
meetingTransfer({ id: 5 });
await wait();
made.value = 2;
made.on.change();
var body = drawers['ws-meeting-transfer'].body, list = body.kids[2];
asked[1].no(lost);
await wait();
out.push(asked[1].data.channel_id, words(list));
asked[0].yes(none);
await wait();
out.push(words(list));
list.kids[1].on.click();
out.push(asked[2].data.channel_id, words(list));
asked[2].yes(none);
await wait();
out.push(words(list));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(2, 'no answer|meeting_transfer_again', 'no answer|meeting_transfer_again', 2, 'waits', 'meeting_transfer_none'), $out);
	}
}
