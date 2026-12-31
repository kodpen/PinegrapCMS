<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's like on its record page (includes/fn/record_likes.php,
 * assets/js/pg_record_like.js and the designer): what the tree becomes for a
 * member, for a visitor and with the switch off, the two conditions, the
 * script in Node against a small page, and the names PHP and the designer
 * share.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function record_likes_widget_test_el($tag, $class, $bindings = array(), $children = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_bindings' => $bindings), 'children' => $children);
}

// A record view with every like element: a button, a link, a control in a
// form, the count and an element under each condition, one inside the other.
function record_likes_widget_test_tree()
{
	$el = 'record_likes_widget_test_el';

	return array('type' => 'root', 'props' => array(), 'children' => array(
		$el('button', 'btn like-button', array('action' => 'record_like')),
		$el('a', 'like-link', array('action' => 'record_like')),
		$el('div', 'like-div', array('action' => 'record_like')),
		$el('form', 'other-form', array(), array($el('button', 'like-nested', array('action' => 'record_like')))),
		$el('p', 'has', array('eo_visible_if' => 'record_has_likes'), array(
			$el('span', 'count pg-hide-if-empty', array('text' => 'record_like_count')),
			$el('em', 'mine', array('eo_visible_if' => 'record_liked_by_me')),
		)),
		$el('button', 'like-back', array('action' => 'record_like', 'eo_visible_if' => 'record_liked_by_me')),
	));
}

// The tree as the widget draws it for $mode with the record's likes.
function record_likes_widget_test_draw($mode, $likes)
{
	$tree = record_likes_widget_test_tree();
	pg_record_like_bindings($tree, $mode, 5);
	_pg_sw_mark_visibility($tree);
	$html = _render_tree_node($tree, 0, 0);
	$html = pg_sw_sweep_tokens(pg_sw_apply_tokens($html, array(), array(), array(
		'submitted_form_id' => '7',
		'form_item_view' => '/photo?r=ABC',
		'record_like_count' => pg_record_like_count_shown($likes['count']),
		'pg_record_like_action' => $likes['liked'] ? 'unlike' : 'like',
		'pg_record_like_pressed' => $likes['liked'] ? 'true' : 'false',
	)));
	$html = _pg_sw_resolve_visibility($html, array('pg_record_like_ok' => $likes['ok']));

	return ($mode === '') ? $html : pg_record_like_finish($html, $likes['count'] > 0, $likes['liked'], $mode === 'press' && $likes['ok']);
}

function test_record_likes_widget_switched_off_prints_nothing()
{
	$html = record_likes_widget_test_draw('', array('count' => 0, 'liked' => false, 'ok' => false));

	foreach (array('like-button', 'like-link', 'like-div', 'like-nested', 'like-back', 'class="has"', 'record_like', 'pg-record-like') as $part) {
		pg_assert_false(strpos($html, $part) !== false, $part . ' is not there');
	}

	pg_assert_contains('other-form', $html, 'the rest of the design stays');
	pg_assert_same('', pg_record_like_mode(array('likes' => false), 3, 5, false), 'off');
	pg_assert_same('', pg_record_like_mode(array(), 3, 5, false), 'a widget from before the switch');
	pg_assert_same('', pg_record_like_mode(array('likes' => true), 3, 5, true), 'an e-mail');
	pg_assert_same('', pg_record_like_mode(array('likes' => true), 3, 0, false), 'no page');
}

function test_record_likes_widget_member_sends_the_like_without_a_script()
{
	$html = record_likes_widget_test_draw('press', array('count' => 0, 'liked' => false, 'ok' => true));

	pg_assert_same(3, substr_count($html, 'data-pg-record-like-form="7"'), 'a form for the button, the link and the second button');
	pg_assert_same(3, substr_count($html, 'method="post"'));
	pg_assert_contains('/record_like.php"', $html);

	foreach (array('name="page_id" value="5"', 'name="record_id" value="7"', 'name="action" value="like"', 'name="token"', 'name="send_to"') as $field) {
		pg_assert_contains($field, $html);
	}

	pg_assert_contains('type="submit"', $html, 'the button sends its form');
	pg_assert_contains('aria-pressed="false"', $html);
	pg_assert_false(strpos($html, 'pg-record-liked') !== false, 'not pressed');
	pg_assert_false(strpos($html, 'like-div') !== false, 'neither a link nor a button');
	pg_assert_false(strpos($html, 'like-nested') !== false, 'a form in a form');
	pg_assert_same(1, preg_match('/<!--pg-like:has:(\d+)--><template>.*data-pg-record-like-count="7".*<\/template><!--\/pg-like:\1-->/s', $html), 'the count waits for the first like');
	pg_assert_same(1, preg_match('/<!--pg-like:mine:(\d+)--><template>(?:(?!<!--\/pg-like).)*like-back/s', $html), 'and so does the control shown to who likes it');
}

function test_record_likes_widget_a_liked_record_is_drawn_pressed()
{
	$html = record_likes_widget_test_draw('press', array('count' => 12, 'liked' => true, 'ok' => true));

	pg_assert_contains('name="action" value="unlike"', $html);
	pg_assert_contains('btn like-button pg-record-liked active', $html);
	pg_assert_false(strpos($html, '<template>') !== false, 'everything is shown');
	pg_assert_same(1, preg_match('/data-pg-record-like-count="7"[^>]*>\s*12\s*</', $html));
}

function test_record_likes_widget_the_sender_sees_the_count_alone()
{
	$html = record_likes_widget_test_draw('press', array('count' => 3, 'liked' => false, 'ok' => false));

	pg_assert_false(strpos($html, 'data-pg-record-like-form') !== false, 'no control');
	pg_assert_contains('data-pg-record-like-count="7"', $html);
	pg_assert_false(strpos($html, 'pg-like:') !== false, 'no marks without a control');
	pg_assert_false(strpos($html, 'class="mine') !== false);
}

function test_record_likes_widget_an_ended_vote_says_so_once_and_keeps_the_number()
{
	$html = record_likes_widget_test_draw('ended', array('count' => 12, 'liked' => true, 'ok' => true));

	pg_assert_same(1, substr_count($html, 'Voting has ended.'), 'once, in the first control\'s place');
	pg_assert_true(strpos($html, 'Voting has ended.') < strpos($html, 'other-form'));
	pg_assert_same(1, preg_match('/data-pg-record-like-count="7"[^>]*>\s*12\s*</', $html));
	pg_assert_contains('class="mine', $html, 'who likes it still reads so');

	foreach (array('record_like.php', 'data-pg-record-like-form', 'data-pg-record-like-sign-in', 'like-button', 'like-link', 'like-back', 'pg-like:') as $part) {
		pg_assert_false(strpos($html, $part) !== false, $part . ' is not there');
	}

	$html = record_likes_widget_test_draw('ended', array('count' => 0, 'liked' => false, 'ok' => false));
	pg_assert_false(strpos($html, 'Voting has ended.') !== false, 'no record is shown');
}

function test_record_likes_widget_the_script_is_added_once_to_a_page_with_a_control()
{
	$page = '<body><form data-pg-record-like-form="7"></form></body>';
	$html = pg_record_like_inject($page);

	pg_assert_same('<body></body>', pg_record_like_inject('<body></body>'));
	pg_assert_contains('/assets/js/pg_record_like.js?v=', $html);
	pg_assert_same($html, pg_record_like_inject($html));
}

function test_record_likes_widget_a_form_field_of_that_name_keeps_it()
{
	pg_assert_true(pg_sw_form_field_wins('record_like_count'));

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("var _SW_FORM_FIELD_WINS = ['submitter_name', 'record_like_count'];", $js);
}

// Runs $code in Node, which prints JSON; null when Node cannot run.
function record_likes_widget_test_node($code)
{
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgrl');
	file_put_contents($file, $code);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_record_likes_widget_the_canvas_fades_what_the_site_leaves_out()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, "\n    function _sdRecordLikesEnded(");
	$end = strpos($js, "\n    }\n", strpos($js, "\n    function _sdRecordLikeOff(")) + 7;

	$result = record_likes_widget_test_node('var _sdT = function (t) { return t; }, _formFieldsCache = { 9: [{ name: "record_like_count" }] };'
		. 'var _sdListIsSourced = function (n) { return n.type === "loop_area" && !!(n.props && n.props.source); };'
		. 'var _swStandardYields = function (t, f) { return (f || []).some(function (x) { return x.name === t; }); };'
		. 'function findParent(n, r) { var f = null; (function w(p) { (p.children || []).forEach(function (c) { if (c === n) f = p; else w(c); }); })(r); return f; }'
		. 'var _sysWidgetRenderTreeRoot = null;' . substr($js, $at, $end - $at)
		. 'var el = function (tag, b, kids) { return { type: "semantic", props: { tag: tag, _bindings: b || {} }, children: kids || [] }; };'
		. 'var like = function (tag) { return el(tag, { action: "record_like" }); };'
		. 'var on = { regionType: "form_item_view", likes: true, custom_form_page_id: 1 }, off = { regionType: "form_item_view", custom_form_page_id: 1 };'
		. 'var inForm = like("button"), inList = like("button");'
		. '_sysWidgetRenderTreeRoot = { type: "root", children: [el("form", {}, [inForm]), { type: "loop_area", props: { source: "form_record.values" }, children: [inList] }] };'
		. 'console.log(JSON.stringify({'
		. ' off: [like("button"), el("span", { text: "record_like_count" }), el("p", { eo_visible_if: "record_has_likes" }), el("p", { eo_visible_if: "record_liked_by_me" })].map(function (n) { return _sdRecordLikeOff(n, off); }),'
		. ' on: [like("button"), like("a"), el("span", { text: "record_like_count" }), el("p", { eo_visible_if: "record_has_likes" })].map(function (n) { return _sdRecordLikeOff(n, on); }),'
		. ' div: _sdRecordLikeOff(like("div"), on), form: _sdRecordLikeOff(inForm, on), list: _sdRecordLikeOff(inList, on),'
		. ' own: _sdRecordLikeOff(el("span", { text: "record_like_count" }), { regionType: "form_item_view", custom_form_page_id: 9 }),'
		. ' ended: ["2020-01-31", "2999-12-31", "", "soon"].map(function (d) { return _sdRecordLikeOff(like("button"), { regionType: "form_item_view", likes: true, likes_until: d, custom_form_page_id: 1 }); }),'
		. ' endedCount: _sdRecordLikeOff(el("span", { text: "record_like_count" }), { regionType: "form_item_view", likes: true, likes_until: "2020-01-31", custom_form_page_id: 1 }),'
		. ' other: _sdRecordLikeOff(like("button"), { regionType: "form_list_view" }) }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array_fill(0, 4, 'Off — Likes is off in the widget'), $result['off']);
	pg_assert_same(array('', '', '', ''), $result['on']);
	pg_assert_same('Off — only a link or a button', $result['div']);
	pg_assert_same('Off — a form cannot sit inside another form', $result['form']);
	pg_assert_same('Off — has no place inside a list', $result['list']);
	pg_assert_same('', $result['own'], 'a field of the form has the name');
	pg_assert_same(array('Off — voting has ended', '', '', ''), $result['ended']);
	pg_assert_same('', $result['endedCount'], 'the number stays');
	pg_assert_same('', $result['other']);
}

// The script against a page just large enough for it: a form with its
// button, the count that waits in a <template>, and the answers it gets.
function test_record_likes_widget_the_script_follows_the_answer()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_record_like.js';
	$result = record_likes_widget_test_node('var fs = require("fs"), heard = {}, answer, plain = 0;'
		. 'function N(type, name, attrs, kids) { this.nodeType = type; this.nodeName = name; this.nodeValue = ""; this.attrs = attrs || {}; this.kids = []; this.parentNode = null; this.words = ""; (kids || []).forEach(this.appendChild, this); }'
		. 'N.prototype = {'
		. ' get firstChild() { return this.kids[0] || null; }, get children() { return this.kids.filter(function (k) { return k.nodeType === 1; }); },'
		. ' get nextSibling() { var k = this.parentNode ? this.parentNode.kids : []; return k[k.indexOf(this) + 1] || null; },'
		. ' get textContent() { return this.words + this.kids.map(function (k) { return k.textContent; }).join(""); }, set textContent(t) { this.kids = []; this.words = t; },'
		. ' removeChild: function (c) { this.kids.splice(this.kids.indexOf(c), 1); c.parentNode = null; },'
		. ' appendChild: function (c) { this.insertBefore(c, null); },'
		. ' insertBefore: function (c, at) { if (c.nodeType === 11) { while (c.kids.length) this.insertBefore(c.kids[0], at); return; } if (c.parentNode) c.parentNode.removeChild(c); this.kids.splice(at ? this.kids.indexOf(at) : this.kids.length, 0, c); c.parentNode = this; },'
		. ' getAttribute: function (n) { return n in this.attrs ? this.attrs[n] : null; }, hasAttribute: function (n) { return n in this.attrs; }, setAttribute: function (n, v) { this.attrs[n] = v; }, removeAttribute: function (n) { delete this.attrs[n]; },'
		. ' get classList() { var a = this.attrs; return { add: function (c) { if ((" " + a["class"] + " ").indexOf(" " + c + " ") < 0) a["class"] += " " + c; }, remove: function (c) { a["class"] = a["class"].split(" ").filter(function (x) { return x !== c; }).join(" "); } }; } };'
		. 'function el(name, attrs, kids) { var n = new N(1, name, attrs, kids); if (name === "TEMPLATE") { n.content = new N(11, "", {}, n.kids.slice()); } return n; }'
		. 'function mark(v) { var n = new N(8, "#comment"); n.nodeValue = v; return n; }'
		. 'var button = el("BUTTON", { "data-pg-record-like": "7", "class": "btn", "aria-pressed": "false" });'
		. 'var form = el("FORM", { "data-pg-record-like-form": "7", action: "/record_like.php" }, [button]); form.elements = { action: { value: "like" } };'
		. 'var count = el("SPAN", { "data-pg-record-like-count": "7", "class": "" }), mine = el("EM", { "class": "" });'
		. 'var inner = el("P", { "class": "" }, [count, mark("pg-like:mine:2"), el("TEMPLATE", {}, [mine]), mark("/pg-like:2")]);'
		. 'var body = el("BODY", {}, [form, mark("pg-like:has:1"), el("TEMPLATE", {}, [inner]), mark("/pg-like:1")]);'
		. 'function find(node, out) { node.kids.forEach(function (k) { if (k.nodeType === 1) { out.push(k); find(k, out); } }); return out; }'
		. 'global.document = { body: body, activeElement: body, addEventListener: function (n, f) { heard[n] = f; }, createElement: function (n) { return el(n.toUpperCase(), {}); },'
		. ' querySelectorAll: function (s) { var m = /\[([a-z-]+)="(\d+)"\]/.exec(s); return find(body, []).filter(function (n) { return n.getAttribute(m[1]) === m[2]; }); } };'
		. 'global.HTMLFormElement = function () {}; HTMLFormElement.prototype.submit = function () { plain++; };'
		. 'global.window = { FormData: function () {}, fetch: function () { return Promise.resolve({ ok: !answer.error, json: function () { return Promise.resolve(answer); } }); } }; global.FormData = window.FormData;'
		. 'eval(fs.readFileSync(' . json_encode($file) . ', "utf8"));'
		. 'function shown(n) { return find(body, []).indexOf(n) >= 0; }'
		. 'function press(data) { answer = data; var held = 0; heard.submit({ target: form, preventDefault: function () { held++; } }); return new Promise(function (r) { setTimeout(function () {'
		. ' r({ held: held, action: form.elements.action.value, pressed: button.attrs["aria-pressed"], cls: button.attrs["class"], count: shown(count) ? count.textContent : null, mine: shown(mine), plain: plain, busy: form.hasAttribute("aria-busy") }); }, 10); }); }'
		. 'var out = []; press({ record_id: 7, liked: true, count: "1", shown: "1" }).then(function (r) { out.push(r); return press({ record_id: 7, liked: false, count: "3", shown: "3" }); })'
		. '.then(function (r) { out.push(r); return press({ record_id: 7, liked: false, count: "0", shown: "" }); }).then(function (r) { out.push(r); return press({ error: "off" }); })'
		. '.then(function (r) { out.push(r); console.log(JSON.stringify(out)); });');

	if ($result === null) {
		return;
	}

	$state = function ($action, $pressed, $class, $count, $mine, $plain) {
		return array('held' => 1, 'action' => $action, 'pressed' => $pressed, 'cls' => $class, 'count' => $count, 'mine' => $mine, 'plain' => $plain, 'busy' => false);
	};

	pg_assert_same($state('unlike', 'true', 'btn pg-record-liked active', '1', true, 0), $result[0], 'liked: the count and the words for who likes it come out');
	pg_assert_same($state('like', 'false', 'btn', '3', false, 0), $result[1], 'taken back, others like it: the count stays');
	pg_assert_same($state('like', 'false', 'btn', null, false, 0), $result[2], 'the last like gone: the count is put away');
	pg_assert_same($state('like', 'false', 'btn', null, false, 1), $result[3], 'refused: the form is sent the plain way');
}

// The pressed class is written over the whole drawn record. A long script in
// the design, with a "<" before a letter and no ">" after it, once ran the
// pattern out of its stack, and the record was drawn as nothing.
function test_record_likes_widget_a_long_script_in_the_design_keeps_the_record()
{
	$script = '<script>if(1<w){' . str_repeat('a=b;', 20000) . '}</script>';
	$control = '<button class="btn" data-title="a > b" data-pg-record-like="7" aria-pressed="true">Like</button>';
	$html = pg_record_like_finish('<h1>Photo</h1>' . $control . $script, true, true, true);

	pg_assert_true(is_string($html), 'the record is drawn');
	pg_assert_same('<h1>Photo</h1>' . str_replace('class="btn"', 'class="btn pg-record-liked active"', $control) . $script, $html);
}

// Draws one element of a design for a member, the tokens filled in.
function record_likes_widget_test_one($node, $count, $own_count = false)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($node));
	$said = false;
	pg_record_like_bindings($tree, 'press', 5, true, $said, $own_count);
	_pg_sw_mark_visibility($tree);
	$html = pg_sw_apply_tokens(_render_tree_node($tree, 0, 0), array(), array(), array(
		'submitted_form_id' => '7', 'record_like_count' => pg_record_like_count_shown($count), 'pg_record_like_action' => 'like', 'pg_record_like_pressed' => 'false'));

	return pg_record_like_finish(_pg_sw_resolve_visibility(pg_sw_hide_empty_fields($html), array('pg_record_like_ok' => true)), $count > 0, false, true);
}

function test_record_likes_widget_a_button_that_carries_the_number_follows_it()
{
	$button = record_likes_widget_test_el('button', 'btn heart pg-hide-if-empty', array('action' => 'record_like', 'text' => 'record_like_count'));

	pg_assert_contains('data-pg-record-like="7"', record_likes_widget_test_one($button, 0), 'without a like it is there to be pressed');
	pg_assert_same(1, preg_match('/<button[^>]*data-pg-record-like-count="7"[^>]*>\s*3\s*</', record_likes_widget_test_one($button, 3)), 'the script finds its number');

	$file = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_record_like.js');
	$at = strpos($file, 'function write(');
	$write = substr($file, $at, strpos($file, "\n    }\n", $at) + 6 - $at);
	$result = record_likes_widget_test_node('function T(w) { this.nodeType = 3; this.nodeName = "#text"; this.nodeValue = w; } Object.defineProperty(T.prototype, "textContent", { get: function () { return this.nodeValue; } });'
		. 'function E(name, cls, kids) { this.nodeType = 1; this.nodeName = name; this.className = cls; this.childNodes = kids; }'
		. 'E.prototype = { get children() { return this.childNodes.filter(function (k) { return k.nodeType === 1; }); }, appendChild: function (k) { this.childNodes.push(k); },'
		. ' get textContent() { return this.childNodes.map(function (k) { return k.textContent; }).join(""); }, set textContent(t) { this.childNodes = [new T(t)]; } };'
		. 'var document = { createTextNode: function (t) { return new T(t); } };' . $write
		. 'function draw(n) { return n.nodeType === 3 ? n.nodeValue.trim() : "<" + n.nodeName + ">" + n.childNodes.map(draw).join("") + "</>"; }'
		. 'function run(n, words) { return words.map(function (w) { write(n, w); return draw(n); }); }'
		. 'var svg = function () { return new E("svg", {}, []); };'
		. 'console.log(JSON.stringify({'
		. ' icon: run(new E("BUTTON", "btn", [new T("\n "), svg(), new T("\n 12\n")]), ["13", "", "1"]),'
		. ' bare: run(new E("BUTTON", "btn", [svg()]), ["1"]),'
		. ' font: run(new E("BUTTON", "btn", [new E("I", "bi bi-heart", [])]), ["1"]),'
		. ' strong: run(new E("P", "", [new E("STRONG", "", [new T("12")])]), ["13", "", "1"]),'
		. ' plain: run(new E("SPAN", "", []), ["1", ""]) }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('<BUTTON><svg></>13</>', '<BUTTON><svg></></>', '<BUTTON><svg></>1</>'), $result['icon'], 'the icon stays beside the number');
	pg_assert_same(array('<BUTTON><svg></>1</>'), $result['bare']);
	pg_assert_same(array('<BUTTON><I></>1</>'), $result['font']);
	pg_assert_same(array('<P><STRONG>13</></>', '<P><STRONG></></>', '<P><STRONG>1</></>'), $result['strong']);
	pg_assert_same(array('<SPAN>1</>', '<SPAN></>'), $result['plain']);
}

function test_record_likes_widget_a_count_shown_when_not_empty_comes_with_the_first_like()
{
	$line = record_likes_widget_test_el('p', 'line', array('show_if' => 'record_like_count'), array(
		record_likes_widget_test_el('span', 'number', array('text' => 'record_like_count')),
	));

	pg_assert_same(1, preg_match('/<!--pg-like:has:(\d+)--><template>.*class="line".*<\/template><!--\/pg-like:\1-->/s', record_likes_widget_test_one($line, 0)), 'it waits for the first like');
	pg_assert_false(strpos(record_likes_widget_test_one($line, 2), '<template>') !== false);

	// Another test of the number is the widget's own to decide.
	$line['props']['_bindParams'] = array('show_if' => array('op' => 'gt', 'value' => '9'));
	pg_assert_false(strpos(record_likes_widget_test_one($line, 0), 'pg-like:has') !== false);

	// A form's own field of that name is no number of likes.
	unset($line['props']['_bindParams']);
	$html = record_likes_widget_test_one($line, 0, true);
	pg_assert_false(strpos($html, 'pg-like:has') !== false);
	pg_assert_false(strpos($html, 'data-pg-record-like-count') !== false, 'the script leaves the field alone');
	pg_assert_contains("pg_sw_form_yields(array('record_like_count' => true), \$custom_form_page_id)", pg_test_function_source('_render_system_widget_form_item_view'));
}

function test_record_likes_widget_the_preview_draws_for_its_visitor()
{
	foreach (array('pg_record_like_mode', 'pg_record_like_state') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains('pg_preview_as_viewer()', $source, $name . ' asks who the page is drawn for');
		pg_assert_false(strpos($source, 'USER_LOGGED_IN') !== false, $name . ' does not read the operator');
	}
}
