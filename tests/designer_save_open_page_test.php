<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Save and Ctrl+S in the visual editor
 * (assets/js/style_designer.src.js): to the site they write the page of the
 * tab in front, and the other changed pages on the site are held for
 * Publish. The functions are cut out of the script and run under Node
 * (skipped without Node).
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

// Runs $code after the block of functions, with the editor's tabs in
// `_pages`: { key, page_id, page_draft, changed, ... }. $code fills `out`.
function _test_save_open_page_node($code)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$a = strpos($js, '    // ── Save writes the open page ──');
	$b = ($a !== false) ? strpos($js, '    // ── end of Save writes the open page', $a) : false;
	pg_assert_true($b !== false, 'the functions are in style_designer.src.js');

	if (($b === false) || !function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgsaveopen') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var _sdT = function (s, v) { return s.replace('{var}', v); };\n"
		. "var _pages = [], _activeKey = '', saved = [];\n"
		. "function _pgPageDirty(p) { return !!p.changed; }\n"
		. "function _pgVariantRunning(p) { return !!p.running; }\n"
		. "function _pgScheduleDue(p) { return !!p.due; }\n"
		. "function saveAjax(opts) { saved.push(opts); }\n"
		. substr($js, $a, $b - $a) . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The tab the press came from decides: every other changed page on the site
// is held, the drafts never are.
function test_designer_save_holds_the_other_live_pages()
{
	$out = _test_save_open_page_node("
		var row = function (key, more) { return Object.assign({ key: key, live: true, stored: true, changed: true, locked: false }, more || {}); };
		var rows = [row('p1'), row('p2'), row('p3', { changed: false }), row('p4', { live: false }), row('p5', { live: false }),
			row('new1', { stored: false }), row('p6', { locked: true })];
		var go = function (front) { return _pgSaveHoldKeys(rows, [front]); };
		out = { live: go('p1'), other: go('p2'), clean: go('p3'), draft: go('p4'), fresh: go('new1'), none: _pgSaveHoldKeys([], []) };");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p2'), $out['live'], 'on a page on the site the other changed one waits');
	pg_assert_same(array('p1'), $out['other'], 'the page in front is the one written');
	pg_assert_same(array('p1', 'p2'), $out['clean'], 'an unchanged page in front writes none of the others');
	pg_assert_same(array('p1', 'p2'), $out['draft'], 'a draft in front puts no page on the site; the other draft is saved');
	pg_assert_same(array('p1', 'p2'), $out['fresh'], 'a page never saved has no stored row to keep, so it is never held');
	pg_assert_same(array(), $out['none']);
}

// The rows of the editor's tabs. A page is one of the site when it is on it
// now or was when last saved: a draft switch turned on another tab, either
// way, is a change to the site and waits too.
function test_designer_save_reads_the_tabs()
{
	$out = _test_save_open_page_node("
		var base = function (draft) { return '{\"text\":\"\\\\\"page_draft\\\\\":1\"}|{\"page_name\":\"a\",\"page_draft\":' + draft + ',\"ai_fields\":\"\"}|{}'; };
		_pages = [
			{ key: 'p1', page_id: 1, page_draft: 0, changed: true, baseline: base(0) },
			{ key: 'p2', page_id: 2, page_draft: 1, changed: true, baseline: base(1) },
			{ key: 'p3', page_id: 3, page_draft: 1, changed: true, baseline: base(0) },
			{ key: 'p4', page_id: 4, page_draft: 0, changed: true, baseline: base(1) },
			{ key: 'p5', page_id: 5, page_draft: 0, changed: true, baseline: base(0), access: 'locked' },
			{ key: 'p6', page_id: 6, page_draft: 0, changed: true, baseline: base(0), pickedPending: true },
			{ key: 'p7', page_id: 7, page_draft: 1, changed: true, baseline: null },
			{ key: 'p8', page_id: 8, page_draft: 1, changed: true, baseline: base(1), running: true },
			{ key: 'p9', page_id: 9, page_draft: 1, changed: false, baseline: base(1), running: true },
			{ key: 'n1', page_id: 0, page_draft: 0, changed: true, baseline: null }
		];
		var go = function (front) { _activeKey = front; return _pgSaveHoldNow(); };
		out = { draft: go('p2'), live: go('p1'), off: go('p3'), variant: go('p8') };
		_activeKey = 'p2';
		out.one = _pgSaveHoldNow(['p1']);
		out.two = _pgSaveHoldNow(['p1', 'p4']);
		out.front = (_activeKey = 'p1', _pgSaveHoldNow(['p2']));
		_activeKey = 'p1';
		var opts = { button: 'b' };
		_pgSaveOpenPage(opts);
		out.saved = saved;
		out.opts = opts;
		out.said = [0, 1, 3].map(_pgWaitingText);
		out.count = _pgWaitingCount({ p1: true, p3: true, gone: true });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p1', 'p3', 'p4', 'p8'), $out['draft'], 'a running variant is seen by visitors, so it waits');
	pg_assert_same(array('p3', 'p4', 'p8'), $out['live']);
	pg_assert_same(array('p1', 'p4', 'p8'), $out['off'], 'taken off the site from its own tab');
	pg_assert_same(array('p1', 'p3', 'p4'), $out['variant'], 'a running variant in front is written');
	pg_assert_same(array('p3', 'p4', 'p8'), $out['one'], 'publishing one page holds the others, not that one');
	pg_assert_same(array('p3', 'p8'), $out['two']);
	pg_assert_same(array('p1', 'p3', 'p4', 'p8'), $out['front'], 'the page in front waits when another one is published');
	pg_assert_same(array(array('button' => 'b', 'hold' => array('p3', 'p4', 'p8'))), $out['saved'], 'the save goes with the pages held');
	pg_assert_same(array('button' => 'b'), $out['opts'], 'the caller\'s options stay as given');
	pg_assert_same(array('', '1 changed page waits for Publish.', '3 changed pages wait for Publish.'), $out['said']);
	pg_assert_same(2, $out['count'], 'a page closed meanwhile is not counted');
}

// A draft whose publish time has come goes on the site with the save that
// writes it: changed on another tab it waits, or its unfinished work would
// be published by the open page's Save.
function test_designer_save_holds_a_draft_whose_time_has_come()
{
	$out = _test_save_open_page_node("
		var base = '{}|{\"page_draft\":1}|{}';
		_pages = [
			{ key: 'p1', page_id: 1, page_draft: 1, changed: true, baseline: base },
			{ key: 'p2', page_id: 2, page_draft: 1, changed: true, baseline: base, due: true },
			{ key: 'p3', page_id: 3, page_draft: 1, changed: false, baseline: base, due: true }
		];
		out = {};
		_activeKey = 'p1';
		out.other = _pgSaveHoldNow();
		_activeKey = 'p2';
		out.own = _pgSaveHoldNow();");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p2'), $out['other'], 'the due draft waits, the ordinary draft is saved');
	pg_assert_same(array(), $out['own'], 'on its own tab it is written, as its Page Settings say');
}

// Which draft is due: one with a time that is no longer ahead.
function test_designer_schedule_due()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$a = strpos($js, '    function _pgScheduleDue(p) {');
	$b = ($a !== false) ? strpos($js, "\n    }\n", $a) : false;
	pg_assert_true($b !== false, '_pgScheduleDue() is in style_designer.src.js');
	$out = _test_save_open_page_node(substr($js, (int) $a, (int) $b - (int) $a + 7) . "
		var _pgScheduleReady = function () { return true; }, _pgScheduleAhead = function (v) { return v > '2027-01-01T10:00'; };
		out = [
			{ page_id: 1, page_draft: 1, page_publish_at: '2027-01-01T09:00' },
			{ page_id: 1, page_draft: 1, page_publish_at: '2027-01-01T11:00' },
			{ page_id: 1, page_draft: 1, page_publish_at: '' },
			{ page_id: 1, page_draft: 0, page_publish_at: '2027-01-01T09:00' }
		].map(_pgScheduleDue);");

	if ($out !== null) {
		pg_assert_same(array(true, false, false, false), $out);
	}
}

// Who saves this way, and what a held page keeps after the answer.
function test_designer_save_open_page_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('if (b && !b.disabled) _pgSaveOpenPage({ button: b });', $js, 'Ctrl+S');
	pg_assert_contains('if (_pgActiveIsDraft()) { _pgSaveOpenPage(opts); return; }', $js, 'Save on a draft');
	pg_assert_contains('_pgSaveOpenPage({ button: b, onSuccess: function () { done(); }, onError: function () { done(); } });', $js, 'the phone preview\'s Save');
	pg_assert_contains('saveAjax: _pgSaveOpenPage,', $js, 'the public API');
	pg_assert_contains('hold: hold || _pgSaveHoldNow(list.map(function (p) { return p.key; })),', $js,
		'one page published or taken off the site');
	pg_assert_contains('if (p && typeof m.draft !== \'undefined\' && !_pgSaveHold[p.key]) {', $js,
		'a held page keeps the state the person chose beside a publish time');
}

// A save asked for again after a lost answer sends nothing when what is
// left unsaved is only what it would hold.
function test_designer_save_open_page_dirty_beside_the_held()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('if (!isDirty(opts.hold) && !Object.keys(_sharedDirty).length) {', $js);
	pg_assert_contains('if ((hold || []).indexOf(_pages[i].key) === -1 && _pgPageDirty(_pages[i])) return true;', $js);
}
