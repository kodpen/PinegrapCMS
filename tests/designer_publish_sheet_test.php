<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual designer's Publish sheet (assets/js/
 * pg_designer_publish.js): which pages come checked when it opens, and what
 * "Publish selected" does with the checked ones — the drafts go on the
 * site, the unchecked changed pages on the site are held out of the save.
 * The script runs under Node; on a machine without Node the runs are
 * skipped.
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

// The decoded JSON `$expr` prints after the sheet script is loaded; null
// without Node.
function designer_publish_sheet_test_eval($expr)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsdpub');

	if ($file === false) {
		return null;
	}

	$rows = 'var rows = ['
		. '{ key: "a", name: "Home", state: "live", changed: false, home: true },'
		. '{ key: "b", name: "About", state: "live", changed: true },'
		. '{ key: "c", name: "New", state: "draft", changed: true },'
		. '{ key: "d", name: "Spring", state: "scheduled", changed: false },'
		. '{ key: "e", name: "Variant", state: "held", changed: true },'
		. '{ key: "f", name: "Team", state: "live", changed: true, locked: true },'
		. '{ key: "g", name: "Old draft", state: "draft", changed: false }'
		. '];';

	file_put_contents($file, pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js')
		. "\n" . $rows . "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Drafts and changed pages on the site come checked; a page waiting for its
// publish time, an experiment's variant and a locked page do not.
function test_designer_publish_sheet_defaults()
{
	$got = designer_publish_sheet_test_eval('PgDesignerPublish.defaults(rows)');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('b', 'c', 'g'), $got, 'the changed live page and the two drafts');
}

// The defaults publish both drafts and hold nothing back.
function test_designer_publish_sheet_plan_defaults()
{
	$got = designer_publish_sheet_test_eval('PgDesignerPublish.plan(rows, PgDesignerPublish.defaults(rows))');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('publish' => array('c', 'g'), 'hold' => array(), 'versions' => array(), 'save' => true, 'reasons' => array(), 'checks' => array(), 'missing' => false, 'waiting' => false), $got, 'the default selection');
}

// An unchecked changed page on the site is held out of the save; a checked
// scheduled page is published now; the variant and the locked page are
// never touched, checked or not.
function test_designer_publish_sheet_plan_choices()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.plan(rows, ["d", "e", "f"]),'
		. 'PgDesignerPublish.plan(rows, []),'
		. 'PgDesignerPublish.plan(rows, ["a"])'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('publish' => array('d'), 'hold' => array('b'), 'versions' => array(), 'save' => true, 'reasons' => array(), 'checks' => array(), 'missing' => false, 'waiting' => false), $got[0], 'a scheduled page checked, the changed page unchecked');
	pg_assert_same(array('publish' => array(), 'hold' => array('b'), 'versions' => array(), 'save' => false, 'reasons' => array(), 'checks' => array(), 'missing' => false, 'waiting' => false), $got[1], 'nothing checked: nothing to do');
	pg_assert_same(array('publish' => array(), 'hold' => array('b'), 'versions' => array(), 'save' => true, 'reasons' => array(), 'checks' => array(), 'missing' => false, 'waiting' => false), $got[2], 'an unchanged live page checked saves the design');
}

// A draft whose publish time has come (`due`) goes on the site with the save
// that writes it. Left unticked, or held back by a blocking finding, its
// changes are held; ticked it is published; unchanged it is not written.
function test_designer_publish_sheet_plan_due_draft()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var due = [{ key: "x", name: "Due", state: "draft", changed: true, due: true }, { key: "y", name: "Kept", state: "draft", changed: false, due: true }, { key: "z", name: "Live", state: "live", changed: true }];'
		. 'return [PgDesignerPublish.plan(due, ["z"]), PgDesignerPublish.plan(due, ["x", "z"]), PgDesignerPublish.plan(due, ["z"], null, { blocked: { x: true } })]'
		. '.map(function (p) { return [p.publish, p.hold]; }); })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(), array('x')), $got[0], 'unticked');
	pg_assert_same(array(array('x'), array()), $got[1], 'ticked');
	pg_assert_same(array(array(), array('x')), $got[2], 'blocked');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("due: p.page_id > 0 && !p.pickedPending && _pgScheduleDue(p),", $js, 'the editor says which draft is due');
}

// A page changed only by a shared component it shows (`shared`: 'only') has
// nothing a save could hold: the component is on the site with any save.
// Unticked it is written with it and listed as on the site; a page with a
// change of its own as well ('too') is held.
function test_designer_publish_sheet_shared_component_change()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var r = [{ key: "a", name: "A", state: "live", changed: true, shared: "only" }, { key: "b", name: "B", state: "live", changed: true, shared: "too" }, { key: "c", name: "C", state: "live", changed: true, shared: "" }];'
		. 'var p = PgDesignerPublish.plan(r, ["c"]), none = PgDesignerPublish.plan(r, []), bad = PgDesignerPublish.plan(r, ["c"], null, { blocked: { a: true } });'
		. 'var o = PgDesignerPublish.outcome(r, [{ key: "a", draft: 0 }, { key: "b", draft: 0 }, { key: "c", draft: 0 }], p.hold);'
		. 'return [p.hold, p.save, none.save, bad.hold, o.live, o.kept]; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('b'), true, false, array('b'), array('A', 'C'), array('B')), $got);

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("shared: (p.page_id > 0 && _pgShowsChangedShared(t)) ? (_pgPageDirty(p) ? 'too' : 'only') : '',", $js, 'the editor says why the page is listed');
	pg_assert_contains("text('shared-shows')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js'), 'the row says it');
	pg_assert_contains("'shared-shows'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
}

// Only the design's styles or settings changed (User Styles, the theme): the
// sheet does not say that nothing has changed, and Publish saves them, with
// no page ticked too.
function test_designer_publish_sheet_design_alone()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var r = [{ key: "a", name: "A", state: "live", changed: false }], c = [{ key: "b", name: "B", state: "live", changed: true }];'
		. 'return [PgDesignerPublish.plan(r, []).save, PgDesignerPublish.plan(r, [], null, null, true).save, PgDesignerPublish.plan(c, [], null, null, true),'
		. ' PgDesignerPublish.countLine(0, 0, 0, true).text, PgDesignerPublish.countLine(0, 0, 0, false).text, PgDesignerPublish.countLine(1, 1, 0, true).text]; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(false, $got[0], 'nothing changed: nothing to publish');
	pg_assert_same(true, $got[1], 'the design alone is published');
	pg_assert_same(array(true, array('b')), array($got[2]['save'], $got[2]['hold']), 'the unticked page stays held');
	pg_assert_same(array('count-design', 'count-none', 'count-1'), array_slice($got, 3));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	foreach (array("'count-design'", "'design-live'", 'data-sdp-design-note') as $part) {
		pg_assert_contains($part, $screen);
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('design: function () { return !!(_design && _design.styleId) && _styleBaseline !== null && _pgStyleJSON() !== _pgStyleStart(); },', $js, 'what the editor filled in by itself is no change');
}

// A draft waiting for approval: held, unless an administrator checked it
// with "Publish anyway" and a reason; without a reason the button stays off.
function test_designer_publish_sheet_plan_publish_anyway()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var held = [{ key: "w", name: "Spring", state: "held", changed: false, override: true },'
		. '{ key: "x", name: "Variant", state: "held", changed: false }];'
		. 'return ['
		. 'PgDesignerPublish.defaults(held),'
		. 'PgDesignerPublish.plan(held, ["w", "x"]),'
		. 'PgDesignerPublish.plan(held, ["w", "x"], { w: "  " , x: "no" }),'
		. 'PgDesignerPublish.plan(held, ["w"], { w: " Client said yes " }),'
		. 'PgDesignerPublish.plan(held, [], { w: "Client said yes" })'
		. '];})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got[0], 'held rows never come checked');
	pg_assert_same(array(), $got[1]['publish'], 'without Publish anyway nothing goes');
	pg_assert_true($got[2]['missing'], 'a reason is needed');
	pg_assert_false($got[2]['save'], 'nothing to do without the reason');
	pg_assert_same(array(), $got[2]['publish'], 'a row the person may not override stays held');
	pg_assert_same(array('w'), $got[3]['publish']);
	pg_assert_same(array('w' => 'Client said yes'), $got[3]['reasons']);
	pg_assert_true($got[3]['save'], 'published with the reason');
	pg_assert_same(array(), $got[4]['publish'], 'unchecked, it stays held');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('rec.approval_override = p._approvalOverride;', $js, 'the reason goes with the page');
	// The editor hands the held entry's override to the sheet's row, or the
	// button never shows.
	pg_assert_contains('override: !!(hold && hold.override),', $js, 'the row carries the override');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("'anyway'          => lang('Publish anyway'),", $screen, 'the button text');
}

// The editor's side: Publish opens the sheet, a held page is sent as
// unchanged and keeps its changes after the save, Ctrl+S still saves.
function test_designer_publish_sheet_editor_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('publish: _pgPublishClick,', $js, 'StyleDesigner.publish');
	pg_assert_contains("if (_pgActiveIsDraft()) { _pgSaveOpenPage(opts); return; }", $js, 'a draft tab\'s main button saves');
	pg_assert_contains("pubPage.addEventListener('click', function () { _pgPublishSheet({ button: pubPage }); });", $js, 'the draft\'s Publish opens the sheet');
	pg_assert_contains("if ((_pgSaveHold[p.key] && p.page_id > 0 && !p.pickedPending) || _pgPageUnchanged(p, t, vr)) rec.unchanged = 1;", $js, 'a held page goes as unchanged');
	pg_assert_true(substr_count($js, 'if (_pgSaveHold[p.key]) return;') === 2, 'a held page keeps its name and baseline after the save');
	pg_assert_contains("if (b && !b.disabled) _pgSaveOpenPage({ button: b });", $js, 'Ctrl+S saves without the sheet');
	pg_assert_false(strpos($js, 'data-sd-status') !== false, 'the publishing menu is gone from the editor');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains('StyleDesigner.publish({ button: _saveBtn });', $screen, 'the main button goes through publish');
	pg_assert_contains('id="sdPublishSheet"', $screen, 'the sheet markup');
	pg_assert_false(strpos($screen, 'data-sd-status') !== false, 'the publishing menu is gone from the toolbar');
	foreach (array('page-draft', 'all-draft', 'publish') as $act) {
		pg_assert_contains('data-sdp-act="' . $act . '"', $screen, 'the sheet action ' . $act);
	}
	// "Select all" stands in the head of "Going on the site", drawn by the sheet.
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains("all.setAttribute('data-sdp-act', 'all');", $sheet, 'the sheet action all');
}

// After the save the sheet lists where each page ended up, from the
// server's reply: on the site, a draft, or not saved (held back by the
// sheet, or a page another user holds, which comes back without a state).
// A page the reply does not name is left out.
function test_designer_publish_sheet_outcome()
{
	$got = designer_publish_sheet_test_eval('PgDesignerPublish.outcome(rows, ['
		. '{ key: "a", draft: 0 }, { key: "b", draft: 0 }, { key: "c", draft: 0 },'
		. '{ key: "d", draft: 1 }, { key: "e", draft: 1 }, { key: "f", page_id: 9 },'
		. '{ key: "zz", draft: 0 }'
		. '], ["b"])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'live'  => array('New'),
		'variant' => array(),
		'draft' => array('Spring', 'Variant'),
		'kept'  => array('About', 'Team'),
		'views' => array(array('key' => 'c', 'id' => 0)),
	), $got, 'the pages grouped by where the save left them');

	$none = designer_publish_sheet_test_eval('PgDesignerPublish.outcome(rows, null, null)');
	pg_assert_same(array('live' => array(), 'variant' => array(), 'draft' => array(), 'kept' => array(), 'views' => array()), $none, 'no reply: nothing to list');

	$fresh = designer_publish_sheet_test_eval('PgDesignerPublish.outcome(rows, [{ key: "c", page_id: 41, draft: 0 }], [])');
	pg_assert_same(array(array('key' => 'c', 'id' => 41)), $fresh['views'], 'a new page is found by the id the reply gave it');
}

// The reply names every page of the design, the unchanged ones too (sent as
// `unchanged`, written nowhere): one changed page of many is the result's
// one page, with "View page", not a list of every page as on the site now.
function test_designer_publish_sheet_outcome_leaves_out_unchanged()
{
	$got = designer_publish_sheet_test_eval('PgDesignerPublish.outcome(['
		. '{ key: "p1", name: "Home", state: "live", changed: false, home: true },'
		. '{ key: "p2", name: "About", state: "live", changed: true },'
		. '{ key: "p3", name: "Team", state: "live", changed: false }'
		. '], [{ key: "p1", page_id: 1, draft: 0 }, { key: "p2", page_id: 2, draft: 0 }, { key: "p3", page_id: 3, draft: 0 }], [])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('live' => array('About'), 'variant' => array(), 'draft' => array(), 'kept' => array(), 'views' => array(array('key' => 'p2', 'id' => 2))),
		$got, 'only the page the save put on the site is listed');
}

// The sheet stays open during the save: its button shows progress, the
// editor reports the reply back instead of a toast, and a save that did
// not run hands the selection back.
function test_designer_publish_sheet_save_feedback_wiring()
{
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains('bridge.publish(p.publish, p.hold, report, p.reasons, p.checks)', $sheet, 'the sheet passes its report to the save');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('if (keys.length) _pgSetDraft(keys, false, hold, report);', $js, 'the drafts go on the site with the report');
	pg_assert_contains('else saveAjax({ hold: hold, reportSaved: report, onError: function () { report(null); } });', $js, 'a plain save reports too');
	pg_assert_contains("if (_redir || !(typeof opts.reportSaved === 'function' && opts.reportSaved(data)))", $js, 'the toast only when the sheet did not show the result');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains('data-sdp-act="done"', $screen, 'the Done button');
	pg_assert_contains('data-sdp-result', $screen, 'the result list');
	foreach (array('busy', 'result-live', 'result-draft', 'result-kept') as $k) {
		pg_assert_contains("'" . $k . "'", $screen, 'the text ' . $k);
	}
}

// The Publish check's results in the plan: a ticked page still being
// checked keeps Publish selected off; a blocking page is not selectable and
// goes only with "Publish anyway" and its reason, which travels apart from
// a held draft's approval reason; a blocking page on the site left out is
// held out of the save, a blocking draft left out stays a draft.
function test_designer_publish_sheet_plan_check_results()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var ck = { blocked: { b: true, c: true }, pending: { d: true } };'
		. 'return ['
		. 'PgDesignerPublish.plan(rows, ["d"], {}, ck),'
		. 'PgDesignerPublish.plan(rows, ["b", "c"], {}, ck),'
		. 'PgDesignerPublish.plan(rows, ["b", "c"], { b: "Fixed tomorrow", c: " " }, ck),'
		. 'PgDesignerPublish.plan(rows, ["b", "c"], { b: " Fixed tomorrow ", c: "Agreed" }, ck),'
		. 'PgDesignerPublish.plan(rows, [], {}, ck),'
		. 'PgDesignerPublish.defaults(rows, ck)'
		. '];})()');

	if ($got === null) {
		return;
	}

	pg_assert_true($got[0]['waiting'], 'a page being checked keeps the button off');
	pg_assert_same(array(), $got[1]['publish'], 'a blocking page is not selectable without Publish anyway');
	pg_assert_same(array('b'), $got[1]['hold'], 'a blocking changed page on the site is held out');
	pg_assert_false($got[1]['save'], 'nothing to save but the drafts left out');
	pg_assert_true($got[2]['missing'], 'a blocking page published anyway needs its reason');
	pg_assert_same(array('b' => 'Fixed tomorrow', 'c' => 'Agreed'), $got[3]['checks'], 'the reasons, trimmed');
	pg_assert_same(array(), $got[3]['reasons'], 'apart from the approval reasons');
	pg_assert_same(array('c'), $got[3]['publish'], 'the blocking draft goes on the site');
	pg_assert_same(array(), $got[3]['hold']);
	pg_assert_true($got[3]['save']);
	pg_assert_false($got[3]['missing']);
	pg_assert_false($got[3]['waiting']);
	pg_assert_same(array('b'), $got[4]['hold'], 'left out, the blocking page stays as the site has it');
	pg_assert_same(array('g'), $got[5], 'a blocking page never comes checked');
}

// What a row's result says: busy, Ready, n to look at, n blocking (with the
// looks inside), or not checked; a check without an answer shows beside
// them and is never Ready.
function test_designer_publish_sheet_result_label()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.result(null, true),'
		. 'PgDesignerPublish.result({ state: "ready", block: 0, look: 0, failed: 0 }),'
		. 'PgDesignerPublish.result({ state: "look", block: 0, look: 3 }),'
		. 'PgDesignerPublish.result({ state: "block", block: 2, look: 4 }),'
		. 'PgDesignerPublish.result({ state: "failed" }),'
		. 'PgDesignerPublish.result(null, false),'
		. 'PgDesignerPublish.result(null, "wait"),'
		. 'PgDesignerPublish.result({ state: "unread", block: 0, look: 0, failed: 2, unread: 2, unrendered: 0 }),'
		. 'PgDesignerPublish.result({ state: "unread", block: 0, look: 0, failed: 1, unread: 0, unrendered: 1 }),'
		. 'PgDesignerPublish.result({ state: "look", block: 0, look: 3, failed: 1, unread: 1, unrendered: 0 })'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('kind' => 'run', 'text' => 'checking', 'n' => 0, 'gap' => ''), $got[0]);
	pg_assert_same(array('kind' => 'ok', 'text' => 'result-ready', 'n' => 0, 'gap' => ''), $got[1]);
	pg_assert_same(array('kind' => 'warn', 'text' => 'result-look', 'n' => 3, 'gap' => ''), $got[2]);
	pg_assert_same(array('kind' => 'bad', 'text' => 'result-block', 'n' => 2, 'gap' => ''), $got[3]);
	pg_assert_same(array('kind' => 'gap', 'text' => 'result-failed', 'n' => 0, 'gap' => 'result-failed'), $got[4]);
	pg_assert_same(null, $got[5], 'a page not ticked has no result');
	pg_assert_same(array('kind' => 'wait', 'text' => 'waiting', 'n' => 0, 'gap' => ''), $got[6], 'its turn has not come');
	pg_assert_same(array('kind' => 'gap', 'text' => 'result-failed', 'n' => 0, 'gap' => 'result-failed'), $got[7], 'no answer');
	pg_assert_same(array('kind' => 'gap', 'text' => 'result-unrendered', 'n' => 0, 'gap' => 'result-unrendered'), $got[8], 'the draft did not render');
	pg_assert_same(array('kind' => 'warn', 'text' => 'result-look', 'n' => 3, 'gap' => 'result-failed'), $got[9], 'suggestions, and a check without an answer');
}

// The reason a blocking page is published anyway: plain text on one line,
// at most 500 characters, '' without one; the save logs it.
function test_designer_publish_sheet_check_reason()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/designer.php';
	pg_assert_same('', pg_designer_publish_check_reason(array()));
	pg_assert_same('', pg_designer_publish_check_reason(array('publish_check_reason' => array('x'))));
	pg_assert_same('Fixed <b>tomorrow</b> & more', pg_designer_publish_check_reason(array('publish_check_reason' => "  Fixed\n &lt;b&gt;tomorrow&lt;/b&gt; <i>&amp;</i>   more ")));
	pg_assert_same(500, mb_strlen(pg_designer_publish_check_reason(array('publish_check_reason' => str_repeat('ş', 600))), 'UTF-8'));

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("'page ({var:1}) was published with a blocking Publish check finding: {var:2}'", $save, 'the Site Log line');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('rec.publish_check_reason = p._publishCheckReason;', $js, 'the reason goes with the page');
}

// A live page's new version is no held row: it comes checked on its own tab
// only, and checked it goes to `versions` (its bundle publishes it after the
// save), never to the drafts put on the site.
function test_designer_publish_sheet_version_row()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var v = rows.concat([{ key: "v", name: "about-copy", state: "version", changed: false, replaces: "About", label: "Replaces About" },'
		. '{ key: "w", name: "team-copy", state: "version", changed: false, replaces: "Team", active: true }]);'
		. 'return ['
		. 'PgDesignerPublish.defaults(v),'
		. 'PgDesignerPublish.plan(v, ["v"]),'
		. 'PgDesignerPublish.plan(v, ["c", "w"])'
		. ']; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('b', 'c', 'g', 'w'), $got[0], 'the version of the open tab comes checked, another does not');
	pg_assert_same(array('v'), $got[1]['versions']);
	pg_assert_same(array(), $got[1]['publish'], 'a version is not put on the site by the save');
	pg_assert_true($got[1]['save'], 'a checked version alone saves the design first');
	pg_assert_same(array('w'), $got[2]['versions']);
	pg_assert_same(array('c'), $got[2]['publish']);
}

// The result lists a published version under its live page's name, on the
// site, and not its live page's row again; a version that stays a draft
// (cancelled or refused) under its own name.
function test_designer_publish_sheet_version_outcome()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var v = [{ key: "p12", name: "About", state: "live", changed: true }, { key: "p13", name: "Team", state: "live", changed: true }, { key: "c", name: "New", state: "draft" },'
		. '{ key: "v", name: "about-copy", state: "version", replaces: "About", replacesKey: "p12" },'
		. '{ key: "w", name: "team-copy", state: "version", replaces: "Team", replacesKey: "p13" }];'
		. 'return PgDesignerPublish.outcome(v, [{ key: "p12", draft: 0 }, { key: "p13", draft: 0 }, { key: "c", draft: 0 }, { key: "v", draft: 1 }, { key: "w", draft: 1 }], [], { v: "live", w: "draft" });'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('live' => array('Team', 'New', 'About'), 'variant' => array(), 'draft' => array('team-copy'), 'kept' => array(),
		'views' => array(array('key' => 'p13', 'id' => 0), array('key' => 'c', 'id' => 0), array('key' => 'p12', 'id' => 0))),
		$got, 'a replaced page is listed once, by its version, its address the live page\'s');
}

// A version whose draft the save did not write (held by another editor,
// written by somebody else since it was opened, refused) is not published:
// its bundle would put the stored draft on the site and close the tab with
// the changes the save left out. It is listed as kept.
function test_designer_publish_sheet_version_not_saved()
{
	$got = designer_publish_sheet_test_eval('(function () {'
		. 'var v = [{ key: "v", name: "about-copy", state: "version", replaces: "About", replacesKey: "p12" },'
		. '{ key: "w", name: "team-copy", state: "version", replaces: "Team", replacesKey: "p13" },'
		. '{ key: "x", name: "faq-copy", state: "version", replaces: "FAQ", replacesKey: "p14" }];'
		. 'var pages = [{ key: "v", page_id: 21, draft: 1 }, { key: "w", page_id: 22 }];'
		. 'var s = PgDesignerPublish.saved(["v", "w", "x"], pages);'
		. 'return [s, PgDesignerPublish.outcome(v, pages, [], s.done)];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('todo' => array('v'), 'done' => array('w' => 'kept', 'x' => 'kept')), $got[0]);
	pg_assert_same(array('team-copy', 'faq-copy'), $got[1]['kept']);
	pg_assert_same(array(), $got[1]['live']);

	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains('var vs = saved(p.versions, reply.pages);', $sheet);
	pg_assert_contains('todo: vs.todo', $sheet);
}

// After the save the checked versions are handed to the editor one by one;
// a changed live page is asked in the row's place.
function test_designer_publish_sheet_version_wiring()
{
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('bridge.version.publish(key, !!vrun.replace[key]', $sheet);
	pg_assert_contains('setTimeout(versionsNext, 0)', $sheet, 'after the editor took the reply in');
	pg_assert_contains("if (vrun && has(vrun.ask, r.key)) { into.appendChild(askEl(r)); return; }", $sheet, 'the ask in the row\'s place');
	pg_assert_contains("_sdPartCall('versions', 'publish', [key, replace])", $js);
	pg_assert_contains("texts: { replace: _sdT('Replace anyway'), cancel: _sdT('Cancel') }", $js);
	pg_assert_contains("(ver ? 'version' : (_pgExperimentHeld(p) ? 'held'", $js, 'a version is no held row; a plain bundle\'s draft stays held');
	pg_assert_contains("(!_pgExperimentHeld(a) || _pgVersionDraft(a))", $js, 'the version\'s tab has Publish');
}

// The pick view: a card for every page going on the site (drafts,
// scheduled, held and new version rows, changed and new pages), the pages
// on the site that did not change folded into one line; one main button
// and a "More" menu holding the actions that keep pages off the site.
function test_designer_publish_sheet_pick_view()
{
	$got = designer_publish_sheet_test_eval('rows.concat([{ key: "n", name: "Fresh", state: "live", changed: true, fresh: true },'
		. '{ key: "v", name: "about-copy", state: "version", changed: false }])'
		. '.filter(PgDesignerPublish.going).map(function (r) { return r.key; })');

	if ($got !== null) {
		pg_assert_same(array('b', 'c', 'd', 'e', 'f', 'g', 'n', 'v'), $got, 'only the unchanged page on the site is folded');
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	foreach (array('going', 'still-n', 'still-1', 'show-all', 'show-less', 'chip-new', 'chip-version', 'publish-1', 'publish-n', 'see-them', 'count-none', 'count-1', 'count-n', 'count-held') as $k) {
		pg_assert_contains("'" . $k . "'", $screen, 'the text ' . $k);
	}
	pg_assert_contains("'result-ready'    => lang('Ready to publish'),", $screen, 'the green result');
	pg_assert_contains("'result-look'     => lang('{n} suggestions'),", $screen, 'the quiet link');
	pg_assert_contains('data-sdp-more', $screen, 'the More menu');
	pg_assert_contains('data-sdp-count', $screen, 'the head\'s line that counts');
	pg_assert_false(strpos($screen, "The checked pages go on the site with one save.") !== false, 'the old sentence under the title goes');
	pg_assert_contains('class="menu-item sd-menu-item-danger" data-sdp-act="all-draft"', $screen, 'taking every page off the site in the danger colour');
	pg_assert_false(strpos($screen, "lang('Publish selected')") !== false, 'one main button');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('fresh: !(p.page_id > 0),', $js, 'a never-saved page says New page');
}

// After publishing: one page put on the site gets its address with "Copy
// link" and "View page" (a new tab, rel="noopener"); several pages a "View"
// on each row now on the site. The address is the editor's
// _pgPageViewUrl(), read after the tabs took the reply in; a page that
// shows a record gets none, and the save's toast gets "View page".
function test_designer_publish_sheet_view_page()
{
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains("a.rel = 'noopener';", $sheet);
	pg_assert_contains("a.target = '_blank';", $sheet);
	pg_assert_contains("var one = out.live.length === 1 && !out.draft.length && !out.kept.length && !out.variant.length;", $sheet);
	pg_assert_contains("timer = setTimeout(function () { words.textContent = text('copy'); }, 2000);", $sheet);

	$ed = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("return (p && !p.page_draft && !_pgShowsRecord(p)) ? _pgPageViewUrl(p) : '';", $ed);
	pg_assert_contains("return wrote ? _pgPageViewUrl(p) : '';", $ed);
	$after = strpos($ed, "_pgTabsAfterSave(data);\n            _pgKeepUnsaved(_changedOn);\n            _pgSaveHold = {};");
	$toast = strpos($ed, 'opts.reportSaved(data)');
	pg_assert_true($after !== false && $toast !== false && $toast > $after && strpos($ed, 'if (take) take(data);') < $toast, 'the sheet and the toast hear of the save after the tabs took the reply in');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	foreach (array("'one-live'", "'copy'", "'copied'", "'view-page'", "'view'", 'data-sdp-result-count') as $needle) {
		pg_assert_contains($needle, $screen);
	}
}

// The suggestions view: "{n} suggestions" opens the window's second view
// with Back and the page's counting line ("16 suggestions · none of them
// blocks publishing", "1 blocking, 15 suggestions"); its texts and the Back
// buttons are printed with the sheet, and the check's listing is asked for
// every group when the pick view shows a page's first blocking finding.
function test_designer_publish_sheet_suggestions_view()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.sugCount({ state: "look", block: 0, look: 16 }),'
		. 'PgDesignerPublish.sugCount({ state: "look", block: 0, look: 1 }),'
		. 'PgDesignerPublish.sugCount({ state: "block", block: 1, look: 15 }),'
		. 'PgDesignerPublish.sugCount({ state: "block", block: 2, look: 0 }),'
		. 'PgDesignerPublish.sugCount({ state: "ready", block: 0, look: 0 }),'
		. 'PgDesignerPublish.sugCount({ state: "failed" }),'
		. 'PgDesignerPublish.sugCount(null),'
		. 'PgDesignerPublish.sugCount({ state: "unread", block: 0, look: 0, failed: 2, unread: 2 }),'
		. 'PgDesignerPublish.sugCount({ state: "look", block: 0, look: 2, failed: 1, unread: 1 }),'
		. 'PgDesignerPublish.sugCount({ state: "unread", block: 0, look: 0, failed: 1, unrendered: 1 }),'
		. 'PgDesignerPublish.sugCount(undefined, "wait")'
		. ']');

	if ($got !== null) {
		pg_assert_same(array('text' => 'sug-n', 'n' => 16, 'b' => 0, 'gap' => ''), $got[0]);
		pg_assert_same(array('text' => 'sug-1', 'n' => 1, 'b' => 0, 'gap' => ''), $got[1]);
		pg_assert_same(array('text' => 'sug-block', 'n' => 15, 'b' => 1, 'gap' => ''), $got[2]);
		pg_assert_same(array('text' => 'result-block', 'n' => 2, 'b' => 2, 'gap' => ''), $got[3], 'blocking findings alone');
		pg_assert_same(array('text' => 'sug-none', 'n' => 0, 'b' => 0, 'gap' => ''), $got[4], 'everything put right');
		pg_assert_same(array('text' => 'result-failed', 'n' => 0, 'b' => 0, 'gap' => ''), $got[5]);
		pg_assert_same(array('text' => 'result-failed', 'n' => 0, 'b' => 0, 'gap' => ''), $got[6]);
		pg_assert_same(array('text' => 'result-failed', 'n' => 0, 'b' => 0, 'gap' => ''), $got[7], 'never "Nothing left to look at"');
		pg_assert_same(array('text' => 'sug-n', 'n' => 2, 'b' => 0, 'gap' => 'sug-gap'), $got[8], 'the suggestions are not everything');
		pg_assert_same(array('text' => 'result-unrendered', 'n' => 0, 'b' => 0, 'gap' => ''), $got[9]);
		pg_assert_same(array('text' => 'waiting', 'n' => 0, 'b' => 0, 'gap' => ''), $got[10]);
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("'sug-n'           => lang('{n} suggestions · none of them blocks publishing'),", $screen, 'the counting line');
	pg_assert_contains("'sug-block'       => lang('{b} blocking, {n} suggestions'),", $screen, 'the counting line with a blocking finding');
	pg_assert_same(2, substr_count($screen, 'data-sdp-act="back" data-sdp-sug'), 'Back in the head and in the foot');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains('}, { all: true });', $js, 'the first blocking finding is read from every group');
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('api.findings(key, retry, opts)', $core, 'the bridge hands the view\'s options to the part');
}

// A page's suggestions stay the second view while the page is checked
// again ("Back to Publish" after a change in Options, "Try again"): the
// view says "Checking…" in its place instead of falling back to the pick
// view and jumping back to the suggestions when the answer comes.
function test_designer_publish_sheet_suggestions_while_checked()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.sugShows("a", {}, { a: true }),'
		. 'PgDesignerPublish.sugShows("a", { a: { state: "look" } }, {}),'
		. 'PgDesignerPublish.sugShows("a", {}, {}),'
		. 'PgDesignerPublish.sugShows("", {}, { a: true }),'
		. 'PgDesignerPublish.sugCount(undefined, true)'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_true($got[0], 'a page being checked keeps its suggestions view');
	pg_assert_true($got[1], 'a checked page shows it');
	pg_assert_false($got[2], 'a page neither checked nor being checked has none');
	pg_assert_false($got[3], 'no page open, no view');
	pg_assert_same(array('text' => 'checking', 'n' => 0, 'b' => 0, 'gap' => ''), $got[4], 'the counting line says Checking…');
}

// The head's counting line: one ticked page of several going on the site
// reads "1 page to publish", never "1 pages to publish".
function test_designer_publish_sheet_count_line()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.countLine(0, 0, 0),'
		. 'PgDesignerPublish.countLine(1, 1, 0),'
		. 'PgDesignerPublish.countLine(3, 3, 0),'
		. 'PgDesignerPublish.countLine(3, 1, 0),'
		. 'PgDesignerPublish.countLine(3, 2, 1),'
		. 'PgDesignerPublish.countLine(3, 1, 2)'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('text' => 'count-none', 'n' => 0, 'b' => 0), $got[0]);
	pg_assert_same(array('text' => 'count-1', 'n' => 1, 'b' => 0), $got[1]);
	pg_assert_same(array('text' => 'count-n', 'n' => 3, 'b' => 0), $got[2]);
	pg_assert_same(array('text' => 'count-one', 'n' => 1, 'b' => 0), $got[3], 'one ticked of three');
	pg_assert_same(array('text' => 'count-held', 'n' => 2, 'b' => 1), $got[4]);
	pg_assert_same(array('text' => 'count-held-1', 'n' => 1, 'b' => 2), $got[5], 'one ticked, two held back');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("'count-one'", $screen);
	pg_assert_contains("'count-held-1'", $screen);
}

// "Back to Publish": the ticks the person set by hand and the pages
// published anyway come back over the default ones. A page unticked by hand
// stays unticked, a page that is gone or cannot go is left out.
function test_designer_publish_sheet_comes_back_with_its_choices()
{
	$got = designer_publish_sheet_test_eval('['
		. 'PgDesignerPublish.cameBack(rows, {}, {}),'
		. 'PgDesignerPublish.cameBack(rows, { b: false, a: true, f: true, zz: true }, {}),'
		. 'PgDesignerPublish.cameBack(rows, { c: false }, { d: "why" })'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('b', 'c', 'g'), $got[0], 'nothing chosen: the default ticks');
	pg_assert_same(array('a', 'c', 'g'), $got[1], 'ticked and unticked by hand');
	pg_assert_same(array('b', 'd', 'g'), $got[2], 'a page published anyway is ticked');
}

// "Publish anyway" on the way back stays while the page's blocking findings
// are the ones the reason was written for, or fewer of them. A new one takes
// it away; a page without a block needs it no more, a held one still does.
function test_designer_publish_sheet_anyway_after_coming_back()
{
	$got = designer_publish_sheet_test_eval('['
		. '["draft", ["t"], ["t"]], ["draft", ["t"], ["t", "l"]], ["draft", ["t", "n"], ["t"]], ["draft", ["n"], ["t"]],'
		. '["draft", ["t"], []], ["draft", [], ["t"]], ["held", [], []], ["held", ["n"], []]'
		. '].map(function (c) { return PgDesignerPublish.anywayStays({ state: c[0] }, c[1], c[2]); })');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('stay', 'stay', 'new', 'new', 'new', 'done', 'stay', 'new'), $got);
}

// The foot's line once nothing is being checked: how many of the ticked
// pages have a check without an answer.
function test_designer_publish_sheet_unread_pages()
{
	$got = designer_publish_sheet_test_eval('PgDesignerPublish.unreadKeys('
		. '{ a: { state: "ready" }, b: { state: "unread", unread: 2 }, c: { state: "failed" }, d: { state: "look", look: 1, unread: 1 }, e: { state: "failed" }, f: { state: "unread", unread: 0, unrendered: 1 } },'
		. '{ a: true, b: true, c: true, d: true, f: true })');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('b', 'c', 'd'), $got, 'an unticked page and a draft that did not render are not counted');
}

// The rows of a design whose running experiment's variant changed: `v` the
// variant, `u` a second one that did not change, `s` a changed variant of an
// experiment that does not run, `b` a changed page on the site.
function designer_publish_sheet_test_variants($expr)
{
	return designer_publish_sheet_test_eval('(function () {'
		. 'var P = PgDesignerPublish;'
		. 'var v = { key: "v", name: "Offer B", state: "held", changed: true, running: true };'
		. 'var u = { key: "u", name: "Offer C", state: "held", changed: false, running: true };'
		. 'var s = { key: "s", name: "Offer D", state: "held", changed: true, running: false };'
		. 'var b = { key: "b", name: "About", state: "live", changed: true };'
		. 'return ' . $expr . '; })()');
}

// A running experiment's changed variant is ticked and Publish is on for it
// alone. It is written by the save, never handed over as a page to put on
// the site, which the server refuses.
function test_designer_publish_sheet_running_variant_is_ticked()
{
	$got = designer_publish_sheet_test_variants('[P.defaults([v, u, s]), P.plan([v, u, s], P.defaults([v, u, s])), P.cameBack([v, b], { v: false }, {}), P.cameBack([v, b], {}, {})]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('v'), $got[0], 'the changed one alone; the others stay held');
	pg_assert_true($got[1]['save'], 'Publish is on with only the variant changed');
	pg_assert_false($got[1]['missing'], 'no reason is asked');
	pg_assert_same(array(), $got[1]['publish'], 'not put on the site');
	pg_assert_same(array(), $got[1]['reasons']);
	pg_assert_same(array(), $got[1]['hold']);
	pg_assert_same(array('b'), $got[2], 'unticked by hand, it stays so after coming back');
	pg_assert_same(array('v', 'b'), $got[3]);
}

// Unticked while another page is published, the variant is held out of the
// save; the other held rows are neither written nor held, as before.
function test_designer_publish_sheet_running_variant_is_held_unticked()
{
	$got = designer_publish_sheet_test_variants('[P.plan([v, u, s, b], ["b"]), P.plan([v, u, s, b], ["b", "s", "u"]),'
		. 'P.plan([v], [], {}, { blocked: { v: true } }), P.plan([v], ["v"], { v: "" }, { blocked: { v: true } }), P.plan([v], ["v"], { v: "Agreed" }, { blocked: { v: true } }),'
		. 'P.anywayStays(v, [], []), P.anywayStays(s, [], [])]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('v'), $got[0]['hold']);
	pg_assert_true($got[0]['save']);
	pg_assert_same(array('v'), $got[1]['hold'], 'a variant that is not running is not in the plan');
	pg_assert_same(array(), $got[1]['publish']);
	pg_assert_same(array('v'), $got[2]['hold'], 'a blocking finding holds it, like a page on the site');
	pg_assert_true($got[3]['missing'], 'it goes with a reason only');
	pg_assert_same(array('v' => 'Agreed'), $got[4]['checks']);
	pg_assert_same(array(), $got[4]['publish']);
	pg_assert_true($got[4]['save']);
	pg_assert_same('done', $got[5], 'without a blocking finding it needs no reason');
	pg_assert_same('stay', $got[6]);
}

// After the save the variant is not told to be on the site, nor off it: its
// visitors see the change. Held, its changes stay in the editor.
function test_designer_publish_sheet_running_variant_outcome()
{
	$got = designer_publish_sheet_test_variants('[P.outcome([v, s, b], [{ key: "v", draft: 1 }, { key: "s", draft: 1 }, { key: "b", draft: 0 }], []),'
		. 'P.outcome([v, b], [{ key: "v", draft: 1 }, { key: "b", draft: 0 }], ["v"]), P.outcome([v], [{ key: "v", page_id: 7 }], [])]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Offer B'), $got[0]['variant']);
	pg_assert_same(array('About'), $got[0]['live']);
	pg_assert_same(array('Offer D'), $got[0]['draft']);
	pg_assert_same(array(), $got[1]['variant']);
	pg_assert_same(array('Offer B'), $got[1]['kept']);
	pg_assert_same(array('Offer B'), $got[2]['kept'], 'another user holds it');
}

// The editor marks the row, the row says what its tick does, and a reason
// given for a variant's blocking finding reaches the Site Log.
function test_designer_publish_sheet_running_variant_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("running: state === 'held' && _pgVariantRunning(p),", $js, 'the row carries the mark');
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains("if (variantChanged(r)) sub.appendChild(node('span', 'sd-publish-block-text', text('variant-sees')));", $sheet, 'the row\'s sentence');
	pg_assert_contains("var one = out.live.length === 1 && !out.draft.length && !out.kept.length && !out.variant.length;", $sheet);
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("'variant-sees'", $screen);
	pg_assert_contains("'result-variant'", $screen);
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("'variant page ({var:1}) was saved with a blocking Publish check finding: {var:2}'", $save, 'the Site Log line');
}
