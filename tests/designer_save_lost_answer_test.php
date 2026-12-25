<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Page Design Studio save whose answer was lost after the server
 * had stored it: the next save asks for that answer first, takes the ids of
 * the design and its pages from it and saves only what was changed since
 * (pg_designer_screen_post_once() in includes/designer_screen.php,
 * _sdSaveLostAsk() in assets/js/style_designer.src.js). The Node part is
 * skipped without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

function _test_dsla_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function _test_dsla_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', _test_dsla_source(), $match) ? $match[0] : '';
}

// Presses Save once with a lost save on file and the server answering
// $answer (a JavaScript expression: a reply, or null for a lost line).
function _test_dsla_press($answer, $dirty)
{
	$source = _test_dsla_source();
	$from = strpos($source, '    // ── A save whose answer was lost');
	$to = strpos($source, '    // ── end of a save whose answer was lost');
	pg_assert_true(($from !== false) && ($to > $from), 'the part is found');

	return workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });
var window = { crypto: globalThis.crypto };
function _sdT(s) { return s; }
function esc(s) { return s; }
function _sdSaveButtonBusy(b, on) { busy = on; }
function _sdSharedCatchEdits() {}
function sdToast(t) { toasts.push(t); }
function isDirty() { return ' . ($dirty ? 'true' : 'false') . '; }
var _sharedDirty = {}, toasts = [], busy = null, sent = null, seen = { took: 0, told: null, went: null, failed: 0 };
' . substr($source, $from, $to - $from) . _test_dsla_function('_sdSaveReply') . _test_dsla_function('_sdSaveRefusal') . '
var fields = { token: { value: "t" }, id: { value: "0" } };
var form = { action: "add", querySelector: function (s) { return fields[/name="(\w+)"/.exec(s)[1]]; } };
var answer = ' . $answer . ';
globalThis.fetch = function (url, o) {
	sent = [url, o.body.get("token"), o.body.get("send_key"), o.body.get("sent_before"), o.body.has("pages_json")];
	return answer ? Promise.resolve({ ok: true, status: 200, text: function () { return Promise.resolve(JSON.stringify(answer)); } }) : Promise.reject(new Error("line"));
};
_sdSaveLost = { key: "k1", take: function () { seen.took++; }, tell: function (data) { seen.told = data.style_id; } };
_sdSaveLostAsk({ button: {}, hold: ["new1", "p3"], onError: function () { seen.failed++; }, onSuccess: function (d) { seen.keys = d.pages.map(function (m) { return m.key; }); } }, form, function (opts) {
	seen.went = opts.hold;
	opts.onSuccess({ pages: [{ key: "p9" }, { key: "p3" }] });
});
setTimeout(function () {
	console.log(JSON.stringify({ sent: sent, seen: seen, toasts: toasts.length, busy: busy, lost: !!_sdSaveLost, move: _sdSaveMove && [_sdSaveMove.url, _sdSaveMove.ids, _sdSaveMove.warnings], action: form.action, id: String(fields.id.value) }));
}, 20);');
}

function test_designer_save_lost_answer_nothing_changed_since()
{
	$r = _test_dsla_press('{ status: "success", style_id: 7, redirect_url: "edit?id=7", pages: [{ key: "new1", page_id: 9 }] }', false);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('add', 't', 'k1', '1', false), $r['sent'], 'only the lost answer is asked for, no page is sent');
	pg_assert_same(1, $r['seen']['took'], 'the ids are taken in');
	pg_assert_same(7, $r['seen']['told'], 'and told as the save itself');
	pg_assert_same(null, $r['seen']['went'], 'nothing is saved twice');
	pg_assert_same(false, $r['lost'], 'the answer is no longer missing');
	pg_assert_same(false, $r['busy'], 'the button is free again');
}

function test_designer_save_lost_answer_later_changes_go_to_the_stored_design()
{
	$r = _test_dsla_press('{ status: "success", style_id: 7, redirect_url: "edit?id=7", pages: [{ key: "new1", page_id: 9 }], warnings: ["w"] }', true);

	if ($r === null) {
		return;
	}

	pg_assert_same(1, $r['seen']['took'], 'the ids are taken in first');
	pg_assert_same(null, $r['seen']['told'], 'the later save tells');
	pg_assert_same(array('p9', 'p3'), $r['seen']['went'], 'a page held back goes by its new key');
	pg_assert_same(array('new1', 'p3'), $r['seen']['keys'], 'the caller reads the key it knows');
	pg_assert_same(array('edit?id=7', '7'), array($r['action'], $r['id']), 'the stored design is saved');
	pg_assert_same(array('edit?id=7', array('new1' => 9), array('w')), $r['move'], 'then opened, with the first save\'s messages');
}

function test_designer_save_lost_answer_never_stored_or_still_no_line()
{
	$never = _test_dsla_press('{ status: "error", code: "not_stored" }', true);

	if ($never === null) {
		return;
	}

	pg_assert_same(array('new1', 'p3'), $never['seen']['went'], 'the save runs as it is now');
	pg_assert_same(array(0, 'add', true), array($never['seen']['took'], $never['action'], $never['lost']), 'as a new design, under the same key');

	foreach (array('null', '{ status: "error", code: "still_running", message: "m" }') as $answer) {
		$r = _test_dsla_press($answer, true);
		pg_assert_same(array(null, 1, 1, true, false), array($r['seen']['went'], $r['seen']['failed'], $r['toasts'], $r['lost'], $r['busy']), 'nothing is sent and the next press asks again');
	}
}

function test_designer_save_lost_answer_is_remembered_with_its_key()
{
	$save = _test_dsla_function('_saveAjaxImpl');

	pg_assert_contains("fd.append('send_key', _asSendKey);", $save);
	pg_assert_contains('_sdSaveLost ? _sdSaveLost.key : _sdSaveKey()', $save, 'a save that never arrived keeps its key');
	pg_assert_same(2, substr_count($save, '_sdSaveLost = { key: _asSendKey, take: _take, tell: _tell };'), 'a broken line and a gateway that gave up');
	pg_assert_contains('if (_sdSaveLost) _sdSaveLostAsk(opts, form, _go);', _test_dsla_function('saveAjax'));
}

function test_designer_save_lost_answer_server_side()
{
	pg_assert_true(pg_panel_sent_once_slot('design_save', array('send_key' => str_repeat('a', 32)), 7) !== '', 'the save takes part');

	foreach (array('add', 'edit') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen . '_system_style.php');
		pg_assert_contains('pg_designer_screen_post_once(array(', $source, $screen);
		pg_assert_true(strpos($source, 'validate_token_field()') < strpos($source, 'pg_designer_screen_post_once('), 'the form token is asked first');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("\$ask ? array('status' => 'error', 'code' => 'not_stored') : pg_designer_screen_post(\$ctx)", $source, 'the question writes nothing');
	$back = strpos($source, "if (!empty(\$ctx['return_reply'])) return \$reply;");
	pg_assert_true(($back !== false) && ($back < strpos($source, 'echo encode_json($reply);')), 'the reply is kept before it is sent');
}
