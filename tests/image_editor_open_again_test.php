<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Artifact Canvas when the "open" request or the picture's own request
 * is lost at opening (openRequest(), loadImage() and fail(),
 * assets/js/pg_image_editor.js, under Node): made again once by itself, then "Try again" beside the message; a
 * refusal of the server stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the editor's core loaded; answers its JSON, null
// without Node. asked holds the pictures asked for (load() and miss() answer
// one), timers the waits; editor() is one that is opening, with one tool
// that works, one that was off already and the Close button.
function image_editor_open_again_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgieoa') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor';
	$head = <<<'JS'
global.window = global;
global.navigator = { platform: "Linux" };
global.location = { origin: "https://site.test" };
var asked = [], timers = [], focused = "", wait = global.setTimeout;
global.setTimeout = function (fn, ms) { timers.push({ fn: fn, ms: ms }); return timers.length; };
function el(tag) {
	var set = {}, text = "", kids = [], on = {};
	return { tag: tag, style: {}, disabled: false, kids: kids, className: "",
		get textContent() { return text; }, set textContent(v) { text = v; kids.length = 0; },
		classList: { add: function (c) { set[c] = 1; }, remove: function (c) { delete set[c]; }, contains: function (c) { return !!set[c]; } },
		setAttribute: function () {}, addEventListener: function (k, fn) { on[k] = fn; }, click: function () { on.click(); },
		appendChild: function (c) { kids.push(c); }, insertBefore: function (c) { kids.push(c); }, focus: function () { focused = this.id || this.textContent; } };
}
global.document = { baseURI: "https://site.test/pinegrap/view_folders.php", activeElement: null, addEventListener: function () {}, createElement: el, createElementNS: el, createTextNode: el };
global.Image = function () { var img = el("img"); img.naturalWidth = 60; img.naturalHeight = 40; img.load = function () { img.onload(); }; img.miss = function () { img.onerror(); }; asked.push(img); return img; };
JS;
	$head .= "\n" . 'window.PgImageEditorModel = require(' . json_encode($js . '_model.js') . ');' . "\n"
		. 'require(' . json_encode($js . '.js') . ');' . "\n";
	$head .= <<<'JS'
window.pgImageEditorConfig = { strings: { loading: "Opening", loadError: "Not opened", tryAgain: "Try again" } };
var Editor = window.PgImageEditor.parts.Editor;
function editor(opts) {
	var e = Object.create(Editor.prototype), tool = el("button"), off = el("button");
	off.disabled = true; e.closeBtn = el("button"); e.closeBtn.id = "close"; e.stage = el("main"); e.stage.id = "stage";
	e.opts = opts || {}; e.doc = window.PgImageEditorModel.newDocument({ fileId: 1 }); e.doc.kept = "yes"; e.saveMode = "replace";
	e.notice = el("div"); e.notice.textContent = "Opening"; e.root = el("div"); e.frame = el("div"); e.readies = 0; e.tool_ = tool; e.off_ = off;
	e.root.querySelectorAll = function () { return [tool, off, e.closeBtn]; };
	e.setReady = function () { e.readies++; e.notice.textContent = ""; };
	return e;
}
// An editor whose "open" requests wait in sent: ok() a good answer, say(r)
// any other (null: no JSON), drop() one that never came back.
var sent = [];
function opening(opts) {
	var e = editor(opts || { fileName: "a.jpg" }); e.names = []; e.head = { setName: function (n) { e.names.push(n); } }; e.dialog = el("dialog");
	e.request = function (body) { return new Promise(function (go, no) { sent.push({ body: body, say: go, drop: function () { no(new Error("lost")); },
		ok: function (n) { go({ status: "success", version: 3, file: { id: 7, name: n || "a.jpg", url: "/" + (n || "a.jpg"), replace: true } }); } }); }); };
	return e;
}
function tick() { timers.shift().fn(); }
function rest() { return new Promise(function (go) { wait(go, 5); }); }
function state(e) { return [e.notice.textContent, e.notice.kids.map(function (k) { return k.textContent; }).join(), !!e.failed, e.root.classList.contains("pgie-failed"), e.tool_.disabled, e.off_.disabled, e.closeBtn.disabled]; }
function out(v) { console.log(JSON.stringify(v)); }
JS;

	file_put_contents($file, $head . "\n(async function () {\n" . $script . "\n}()).catch(function (e) { console.log(e.stack); process.exit(1); });\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$r = ($code === 0) ? json_decode(implode("\n", $out), true) : null;
	pg_assert_true(is_array($r), 'runs: ' . implode("\n", array_slice($out, 0, 12)));

	return is_array($r) ? $r : array();
}

// One lost request opens the picture all the same, nothing said.
function test_image_editor_open_again_by_itself()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = editor(); e.loadImage("/a%2Bb.jpg?v=5"); r.first = asked[0].src; asked[0].miss();
r.between = state(e); r.waits = timers.length; tick(); r.count = asked.length; r.second = asked[1].src; asked[1].load();
r.ready = e.readies; r.size = [e.doc.source.width, e.doc.source.height]; r.drawn = e.frame.kids.length; r.failed = !!e.failed;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same('/a%2Bb.jpg?v=5', $r['first'], 'the first request has the plain address');
	pg_assert_same(array('Opening', '', false, false, false, true, false), $r['between'], 'still opening, nothing locked');
	pg_assert_same(array(1, 2), array($r['waits'], $r['count']), 'one wait, one more request');
	pg_assert_same(1, preg_match('~^/a%2Bb\.jpg\?v=5&retry=[\d-]+$~', $r['second']), 'an address of its own: ' . $r['second']);
	pg_assert_same(array(1, array(60, 40), 1, false), array($r['ready'], $r['size'], $r['drawn'], $r['failed']), 'open');
}

// Lost twice: the message with "Try again", pressed until it arrives.
function test_image_editor_open_again_by_hand()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = editor(); e.loadImage("/a.jpg"); asked[0].miss(); tick(); asked[1].miss();
r.failed = state(e); r.focus = focused; r.waits = timers.length;
e.notice.kids[0].click(); r.pressed = state(e); r.stage = focused; r.count = asked.length;
asked[2].miss(); r.again = state(e); r.noWait = timers.length;
e.notice.kids[0].click(); asked[3].load(); r.open = state(e); r.ready = e.readies; r.kept = e.doc.kept;
r.addresses = asked.map(function (a) { return a.src; }).filter(function (s, i, all) { return all.indexOf(s) === i; }).length;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	$locked = array('Not opened', 'Try again', true, true, true, true, false);
	pg_assert_same($locked, $r['failed'], 'the message, "Try again", Close still working');
	pg_assert_same(array('Try again', 0), array($r['focus'], $r['waits']), 'the button has the focus, nothing goes on by itself');
	pg_assert_same(array('Opening', '', false, false, false, true, false), $r['pressed'], 'opening again; what was off before stays off');
	pg_assert_same(array('stage', 3), array($r['stage'], $r['count']), 'one request a press');
	pg_assert_same(array($locked, 0), array($r['again'], $r['noWait']), 'lost again: the same choice');
	pg_assert_same(array('', '', false, false, false, true, false), $r['open'], 'open');
	pg_assert_same(array(1, 'yes', 4), array($r['ready'], $r['kept'], $r['addresses']), 'the document is the same, every request its own address');
}

// Late answers and a closed editor change nothing.
function test_image_editor_open_again_late_answers()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = editor(); e.loadImage("/a.jpg"); e.loadImage("/b.jpg"); asked[1].load(); asked[0].load(); asked[0].miss();
r.late = [e.readies, e.frame.kids.length, e.img === asked[1], timers.length];
e = editor(); e.loadImage("/a.jpg"); asked[2].miss(); e.finished = true; tick(); r.closed = asked.length;
e = editor(); e.loadImage("/a.jpg"); e.finished = true; asked[3].load(); r.after = e.readies;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(1, 1, true, 0), $r['late'], 'the newest request alone draws');
	pg_assert_same(3, $r['closed'], 'nothing asked for after the end');
	pg_assert_same(0, $r['after'], 'nothing drawn after the end');
}

// Asking again would give the same answer: the message and Close alone. An
// address of another site is asked for again unchanged.
function test_image_editor_open_again_not_offered()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = editor({ fileName: "gone.jpg" }); e.request = function () { return Promise.resolve({ status: "error", message: "Not found" }); };
e.load(); await rest(); r.refused = state(e); r.focus = focused; r.asked = asked.length;
e = editor(); e.loadImage("blob:https://site.test/1"); asked[0].miss(); r.blob = state(e);
e = editor(); e.loadImage(""); asked[1].miss(); r.none = state(e); r.waits = timers.length;
e = editor(); e.loadImage("https://cdn.test/a.jpg?sig=x"); asked[2].miss(); tick(); r.other = asked[3].src;
e = editor(); e.loadImage("/a.svg#v"); asked[4].miss(); tick(); r.mark = asked[5].src;
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array('Not found', '', true, true, true, true, false), $r['refused'], 'the server\'s refusal');
	pg_assert_same(array('close', 0), array($r['focus'], $r['asked']), 'Close has the focus');
	pg_assert_same(array('Not opened', '', true, true, true, true, false), $r['blob'], 'a version\'s picture, already here');
	pg_assert_same(array($r['blob'], 0), array($r['none'], $r['waits']), 'no address');
	pg_assert_same('https://cdn.test/a.jpg?sig=x', $r['other'], 'another site');
	pg_assert_same(1, preg_match('~^/a\.svg\?retry=[\d-]+#v$~', $r['mark']), 'before the mark: ' . $r['mark']);
}

// A lost "open" request is made once more by itself, then once a press; the
// picture after it has its own one try, and no more.
function test_image_editor_open_again_open_request()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = opening(); e.load(); sent[0].drop(); await rest();
r.between = state(e); r.wait = timers.map(function (w) { return w.ms; }); tick(); sent[1].ok(); await rest();
r.once = [sent.length, asked.length, e.names, e.opts.fileId, e.fileVersion]; asked[0].load(); r.open = state(e);
sent = []; asked = []; e = opening(); e.load(); sent[0].say(null); await rest(); tick(); sent[1].say(null); await rest();
r.failed = state(e); r.focus = focused; r.waits = timers.length;
e.notice.kids[0].click(); r.pressed = state(e); r.count = sent.length; sent[2].drop(); await rest(); r.again = [state(e), timers.length];
e.notice.kids[0].click(); sent[3].ok(); await rest(); r.bodies = sent.map(function (s) { return JSON.stringify(s.body); });
asked[0].miss(); r.picture = timers.length; tick(); asked[1].miss(); r.chain = [state(e), timers.length, sent.length, asked.length];
e.notice.kids[0].click(); asked[2].load(); r.end = [state(e), e.readies, sent.length, e.doc.kept];
out(r);
JS
	);

	if (!$r) {
		return;
	}

	$opening = array('Opening', '', false, false, false, true, false);
	$locked = array('Not opened', 'Try again', true, true, true, true, false);
	$open = array('', '', false, false, false, true, false);
	pg_assert_same(array($opening, array(800)), array($r['between'], $r['wait']), 'lost once: still opening, one wait');
	pg_assert_same(array(2, 1, array('a.jpg'), 7, 3), $r['once'], 'the second answer opens the file');
	pg_assert_same($open, $r['open'], 'open');
	pg_assert_same(array($locked, 'Try again', 0), array($r['failed'], $r['focus'], $r['waits']), 'no JSON twice: the message and "Try again"');
	pg_assert_same(array($opening, 3), array($r['pressed'], $r['count']), 'one request a press');
	pg_assert_same(array($locked, 0), $r['again'], 'lost after a press: no try by itself');
	pg_assert_same(array_fill(0, 4, '{"action":"open","file_name":"a.jpg"}'), $r['bodies'], 'the same question each time');
	pg_assert_same(1, $r['picture'], 'the picture has its own try');
	pg_assert_same(array($locked, 0, 4, 2), $r['chain'], 'one, and the open request is not made again');
	pg_assert_same(array($open, 1, 4, 'yes'), $r['end'], 'open, the document is the same');
}

// The server's word is final, and an old or late answer changes nothing.
function test_image_editor_open_again_open_answers()
{
	$r = image_editor_open_again_node(<<<'JS'
var r = {}, e = opening(); e.load(); sent[0].say({ status: "error", message: "No right" }); await rest(); r.refused = [state(e), timers.length, focused];
e = opening(); e.load(); sent[1].drop(); await rest(); tick(); sent[2].say({ status: "error" }); await rest(); r.silent = [state(e), timers.length];
sent = []; e = opening(); e.load(); e.load(); sent[1].ok("new.jpg"); await rest(); sent[0].ok("old.jpg"); await rest(); r.late = [e.names, asked.length];
sent = []; e = opening(); e.load(); e.load(); sent[0].say({ status: "error", message: "Old" }); await rest(); r.oldRefusal = state(e);
sent[1].ok("new.jpg"); await rest(); r.newest = e.names;
sent = []; e = opening(); e.load(); e.load(); sent[0].drop(); await rest(); r.oldLost = timers.length;
sent = []; asked = []; e = opening(); e.load(); e.finished = true; sent[0].ok(); await rest(); r.closed = [e.names.length, asked.length];
sent = []; e = opening(); e.load(); sent[0].drop(); await rest(); e.finished = true; tick(); r.closedWait = sent.length;
sent = []; e = opening(); e.load(); e.finished = true; sent[0].say(null); await rest(); r.closedLost = [timers.length, !!e.failed];
out(r);
JS
	);

	if (!$r) {
		return;
	}

	pg_assert_same(array(array('No right', '', true, true, true, true, false), 0, 'close'), $r['refused'], 'a refusal: its message and Close alone');
	pg_assert_same(array(array('Not opened', '', true, true, true, true, false), 0), $r['silent'], 'a refusal after a lost request, without a message');
	pg_assert_same(array(array('new.jpg'), 1), $r['late'], 'the late answer of an old request is thrown away');
	pg_assert_same(array('Opening', '', false, false, false, true, false), $r['oldRefusal'], 'an old refusal says nothing');
	pg_assert_same(array(array('new.jpg'), 0), array($r['newest'], $r['oldLost']), 'the newest opens, an old lost one asks for nothing');
	pg_assert_same(array(0, 0), $r['closed'], 'nothing opened after the end');
	pg_assert_same(1, $r['closedWait'], 'nothing asked for after the end');
	pg_assert_same(array(0, false), $r['closedLost'], 'no wait and no message after the end');
}
