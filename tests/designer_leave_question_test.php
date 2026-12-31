<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer's question on leaving: a new design nobody changed,
 * a template's pages as they were opened and a blank page a link asked for
 * are left without one, while the smallest edit asks and an untouched new
 * page still counts as unsaved for the save. _pgLeaveAsks() and the page
 * dirty check are cut out of assets/js/style_designer.src.js and run under
 * Node; on a machine without Node the test is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/designer_blocks_test.php';

// Runs $script after the leave check and the page dirty check, on a new
// design with one blank page, and returns the JSON it prints; null without
// Node.
function designer_leave_question_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$dirty = _test_blocks_slice('    function _pgPageDirty(p) {', '    // ── end of lazy dirty checks');
	$leave = _test_blocks_slice('    var _pgLeaveStart = null;', '    // ── end of leaving');
	$switches = _test_blocks_slice('    // ── Switches of a page', '    // ── end of switches of a page');
	$is_dirty = _test_blocks_slice('    function isDirty(hold) {', '    // ── Leaving');
	pg_assert_true(($dirty !== '') && ($leave !== '') && ($is_dirty !== ''), 'the designer has the leave check beside isDirty()');

	$js = 'var _sdEditEpoch = 1, _activeKey = "new1", tree = { type: "root", children: [] };'
		. 'var _design = { styleId: 0 }, componentOnly = false, sketch = false, flushed = 0;'
		. 'var _pages = [{ key: "new1", page_id: 0, page_name: "", tree: tree, baseline: null }];'
		. 'var _pgTabGroups = {}, _pgTabProto = {}, _pgTabFlows = [], _swFormColl = {}, _swTrField = {};'
		. 'var _sharedCache = {}, _sharedDirty = {}, _sharedSnapshots = {};'
		. 'var style = { name: "" }, _styleBaseline = null;'
		. 'function _sdComponentOnly() { return componentOnly; }'
		. 'function _sdSketchNewHeld() { return sketch; }'
		. 'function _sdCodeFlush() { flushed++; }'
		. 'var field = { folder: 0 };'
		. 'function _pgReadFieldsIntoPage(p) { if (p) p.page_folder = field.folder; }'
		. 'function _pgActivePage() { return _pages.filter(function (p) { return p.key === _activeKey; })[0]; }'
		. 'function _pgStyleJSON() { return JSON.stringify(style); }'
		. 'function _pgTreeOf(p) { return p.key === _activeKey ? tree : p.tree; }'
		. 'function _pgSettingsJSON(p) { return JSON.stringify({ name: p.page_name || "", folder: p.page_folder || 0 }); }'
		. 'function _pgBaselineOf(p) { return JSON.stringify(_pgTreeOf(p)) + "|" + _pgSettingsJSON(p); }'
		. 'function _sdSharedTreeJSON(t) { return t ? JSON.stringify(t) : "{}"; }'
		. 'function _sdSharedCatchEdits() { Object.keys(_sharedSnapshots).forEach(function (k) {'
		. ' var changed = _sdSharedTreeJSON(_sharedCache[k].tree) !== _sharedSnapshots[k];'
		. ' if (changed) _sharedDirty[k] = true; else delete _sharedDirty[k]; }); }'
		. 'function out(v) { console.log(JSON.stringify(v)); }'
		. $dirty . $switches . $is_dirty . $leave
		. '_styleBaseline = _pgStyleJSON(); _pgLeaveStartTake();'
		// Makes a change, asks, takes it back: [asks with it, asks without].
		. 'function tried(change, back) { change(); _sdEditEpoch++; var a = _pgLeaveAsks(); back(); _sdEditEpoch++; return [a, _pgLeaveAsks()]; }'
		. $script;

	$file = tempnam(sys_get_temp_dir(), 'pgleave');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The untouched new design is left without a question and is still unsaved
// for the save; every kind of edit asks, and taking it back does not.
function test_designer_leave_question_new_design()
{
	$answer = designer_leave_question_run(
		'out({ untouched: _pgLeaveAsks(), unsaved: isDirty(), flushed: flushed > 0,'
		. ' block: tried(function () { tree.children.push({ type: "text" }); }, function () { tree.children.pop(); }),'
		. ' page: tried(function () { _pages[0].page_name = "a"; }, function () { _pages[0].page_name = ""; }),'
		. ' setting: tried(function () { field.folder = 4; }, function () { field.folder = 0; }),'
		. ' name: tried(function () { style.name = "a"; }, function () { style.name = ""; }),'
		. ' tab: tried(function () { _pages.push({ key: "new2", page_id: 0, tree: {} }); }, function () { _pages.pop(); }),'
		. ' group: tried(function () { _pgTabGroups.g1 = { name: "A" }; }, function () { delete _pgTabGroups.g1; }),'
		. ' sketch: tried(function () { sketch = true; }, function () { sketch = false; }),'
		. ' coll: tried(function () { _swFormColl[4] = 1; }, function () { delete _swFormColl[4]; }),'
		. ' field: tried(function () { _swTrField[4] = { 9: 0 }; }, function () { delete _swTrField[4]; }) });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, $answer['untouched'], 'an untouched new design is left without a question');
	pg_assert_same(true, $answer['unsaved'], 'and still counts as unsaved for a save');
	pg_assert_same(true, $answer['flushed'], 'what the code view holds goes into the tree first');

	foreach (array('block', 'page', 'setting', 'name', 'tab', 'group', 'sketch', 'coll', 'field') as $edit) {
		pg_assert_same(array(true, false), $answer[$edit], 'an edit asks, taken back it does not: ' . $edit);
	}
}

// A template's tabs, name and widgets are the editor's own start: left
// without a question until one of them changes. Work done before a step of
// the start stays work.
function test_designer_leave_question_template()
{
	$answer = designer_leave_question_run(
		'function template() {'
		. ' style.name = "Cafe"; tree = { type: "root", children: [{ type: "text" }] }; _activeKey = "t1";'
		. ' _pages = [{ key: "t1", page_id: 0, page_name: "home", tree: tree }, { key: "t2", page_id: 0, page_name: "menu", tree: { a: 1 } }];'
		. ' _sharedCache = { 7: { name: "List", tree: { s: 1 }, system_region_config: "{}" }, 8: { name: "Header", tree: { h: 1 } } };'
		. ' _sharedDirty = { 7: true }; _sharedSnapshots = { 7: "empty" }; }'
		. '_pgLeaveFill(template);'
		. 'var r = { untouched: _pgLeaveAsks(), unsaved: isDirty() };'
		. 'var t2 = _pages[1];'
		. 'r.other = tried(function () { t2.tree.a = 2; }, function () { t2.tree.a = 1; });'
		. 'r.closed = tried(function () { _pages.pop(); }, function () { _pages.push(t2); });'
		. 'r.widget = tried(function () { _sharedCache[7].tree.s = 2; }, function () { _sharedCache[7].tree.s = 1; });'
		. 'r.settings = tried(function () { _sharedCache[7].system_region_config = "{1}"; }, function () { _sharedCache[7].system_region_config = "{}"; });'
		. '_sharedSnapshots[8] = _sdSharedTreeJSON(_sharedCache[8].tree);'
		. 'r.header = tried(function () { _sharedCache[8].tree.h = 2; }, function () { _sharedCache[8].tree.h = 1; });'
		. 'style.name = "Mine"; _pgLeaveFill(function () { tree.children.push({}); }); r.before = _pgLeaveAsks();'
		. 'out(r);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, $answer['untouched'], 'a template as it was opened is left without a question');
	pg_assert_same(true, $answer['unsaved'], 'and still counts as unsaved for a save');

	foreach (array('other', 'closed', 'widget', 'settings', 'header') as $edit) {
		pg_assert_same(array(true, false), $answer[$edit], 'an edit asks, taken back it does not: ' . $edit);
	}

	pg_assert_same(true, $answer['before'], 'an edit made before a step of the start still asks');
}

// A saved design: untouched it is left, an edit of a page or of a shared
// component asks; a page kept as it was before a save is no start any more.
function test_designer_leave_question_saved_design()
{
	$answer = designer_leave_question_run(
		'_design.styleId = 3; _pages[0].page_id = 5; _pages[0].baseline = _pgBaselineOf(_pages[0]);'
		. '_sharedCache = { 8: { name: "Header", tree: { h: 1 } } }; _sharedSnapshots = { 8: _sdSharedTreeJSON({ h: 1 }) };'
		. '_pgLeaveStartTake();'
		. 'var r = { untouched: _pgLeaveAsks() };'
		. 'r.block = tried(function () { tree.children.push({}); }, function () { tree.children.pop(); });'
		. 'r.header = tried(function () { _sharedCache[8].tree.h = 2; }, function () { _sharedCache[8].tree.h = 1; });'
		. '_pages.push({ key: "new2", page_id: 0, tree: {} }); r.tab = _pgLeaveAsks();'
		. '_pages.pop();'
		// A stored widget without a layout, given one when it was loaded.
		. '_sharedCache[9] = { name: "List", tree: { s: 1 } }; _sharedSnapshots[9] = "{}"; _sharedDirty[9] = true; _pgLeaveOwnMark(9);'
		. 'r.filled = _pgLeaveAsks(); r.filledDirty = !!_sharedDirty[9];'
		. 'r.filledEdit = tried(function () { _sharedCache[9].tree.s = 2; }, function () { _sharedCache[9].tree.s = 1; });'
		. '_sharedSnapshots[9] = _sdSharedTreeJSON({ s: 2 }); r.filledSaved = _pgLeaveAsks(); _sharedSnapshots[9] = "{}";'
		. 'componentOnly = true; r.component = _pgLeaveAsks(); _sharedCache[8].tree.h = 2; r.componentEdit = _pgLeaveAsks();'
		. 'out(r);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, $answer['untouched'], 'an untouched saved design is left without a question');
	pg_assert_same(array(true, false), $answer['block'], 'an edited page asks');
	pg_assert_same(array(true, false), $answer['header'], 'an edited shared component asks');
	pg_assert_same(true, $answer['tab'], 'a page added and not saved asks');
	pg_assert_same(false, $answer['filled'], 'a layout the editor gave a stored widget is no edit');
	pg_assert_same(true, $answer['filledDirty'], 'and is still written by the next save');
	pg_assert_same(array(true, false), $answer['filledEdit'], 'an edit of that layout asks');
	pg_assert_same(true, $answer['filledSaved'], 'after a save the layout given before is a change');
	pg_assert_same(false, $answer['component'], 'a component opened alone and not changed is left');
	pg_assert_same(true, $answer['componentEdit'], 'and asks once it is changed');
}

// The three ways out ask the leave check, never isDirty(): the browser's own
// question, "Exit" and the step back of a design without an exit address.
function test_designer_leave_question_ways_out()
{
	$js = _test_blocks_js();
	pg_assert_same(1, substr_count($js, 'if (!_pgLeaveAsks()) { go(); return; }'), 'Exit');
	pg_assert_same(1, substr_count($js, 'if (!_pgLeaveAsks()) { goBack(); return; }'), 'the step back');
	pg_assert_same(1, substr_count($js, 'if (!_pgLeaveAsks()) return;'), 'beforeunload');
}
