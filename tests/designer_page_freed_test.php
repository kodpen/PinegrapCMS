<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page that becomes free in the Page Design Studio
 * (assets/js/style_designer.src.js): a page written while the tab watched it
 * is read again before it opens for editing, one nobody wrote opens as it
 * is, one that cannot be read stays in view mode with the reason, and work
 * not saved goes to History first. A page the server refuses inside a save
 * that went through stays unsaved. The frames without scripts carry the mark
 * that keeps a page's folded parts closed. The functions are cut out of the
 * source and run under Node; on a machine without Node they are skipped.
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

function designer_page_freed_test_source($file = 'style_designer.src.js')
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file));
}

// Runs $steps after the named functions of the editor; null without Node.
function designer_page_freed_test_run($names, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = designer_page_freed_test_source();
	$js = '';

	foreach ($names as $name) {
		$found = preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match);
		pg_assert_same(1, $found, $name . '() is in the editor');
		$js .= $found ? $match[0] : '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfreed');
	file_put_contents($file, $js . "\n" . $steps);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The editor around the functions: one page, a canvas, a server answer.
function designer_page_freed_test_world()
{
	return <<<'JS'
function _sdT(s, v) { return s.replace('{var:1}', v === undefined ? '' : v); }
var canvasDoc = null, tree = { type: 'old' }, saving = false, room = true, snaps = [], modes = [], laid = [], asked = 0;
var page = { key: 'p5', page_id: 5, page_name: 'home', baseHash: 'aaa.x=1', baseline: '', tree: tree };
var stored = { page_id: 5, baseHash: 'bbb.x=1', tree: { type: 'new' } }, answer = null, own = false;
var document = { hidden: false, querySelector: function () { return saving ? {} : null; } };
var _collab = { mayEdit: false, since: {}, fresh: null, why: '' };
function _pgActivePage() { return page; }
function _collabPageId() { return page.page_id; }
function _collabSetMode(may, holder, said, ms) { _collab.mayEdit = may; modes.push([may, may ? (said || '') : _collab.why, ms === undefined ? null : ms]); }
function _pgApiPost(sub) { asked++; return answer === false ? Promise.reject(new Error('line')) : Promise.resolve(answer || { status: 'success', page: stored }); }
function _sdCodeFlush() {}
function _collabOwnWork() { return own; }
function saveSnapshot(name) { if (!room) return false; snaps.push(name); return true; }
function _pgContentLay(p, t, f, force) { laid.push([t.type, f.baseHash, force]); p.baseHash = f.baseHash; }
function createDefaultTree() { return { type: 'blank' }; }
function _pgTabsRender() {}
function _collabSharedAnew() { return Promise.resolve(); }
function _sdIsContentLevel() { return false; }
function show(x) { console.log(JSON.stringify(x)); }
JS;
}

function test_designer_page_freed_opens_with_the_stored_page()
{
	$got = designer_page_freed_test_run(array('_collabOpenPage', '_collabLayStored'), designer_page_freed_test_world() . <<<'JS'

_collabOpenPage(5, { may_edit: true, since: 7, changed: true }).then(function (res) {
	show({ may: res.may_edit, modes: modes, laid: laid, snaps: snaps, since: _collab.since[5] });
});
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(true, $got['may']);
	pg_assert_same(array(array('new', 'bbb.x=1', true)), $got['laid'], 'the stored page, its base included');
	pg_assert_same(1, count($got['modes']), 'it opens once, after it is laid');
	pg_assert_same(true, $got['modes'][0][0]);
	pg_assert_contains('changed meanwhile', $got['modes'][0][1]);
	pg_assert_same(10000, $got['modes'][0][2]);
	pg_assert_same(array(), $got['snaps']);
	pg_assert_same(7, $got['since']);
}

function test_designer_page_freed_nothing_written_opens_as_it_is()
{
	$got = designer_page_freed_test_run(array('_collabOpenPage', '_collabLayStored'), designer_page_freed_test_world() . <<<'JS'

stored.baseHash = 'aaa.x=1';
_collabOpenPage(5, { may_edit: true, since: 7, changed: false }).then(function () {
	// Settings alone do not take unsaved work off the canvas.
	stored.baseHash = 'aaa.x=2'; own = true; _collab.mayEdit = false;
	return _collabOpenPage(5, { may_edit: true, since: 8, changed: false });
}).then(function () {
	var before = asked;
	return _collabOpenPage(5, { may_edit: true, since: 8, changed: false }).then(function () { show({ modes: modes, laid: laid, snaps: snaps, quiet: asked === before }); });
});
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got['laid']);
	pg_assert_same(array(), $got['snaps']);
	pg_assert_same('', $got['modes'][0][1], 'the plain "page is free" line');
	pg_assert_same(true, $got['quiet'], 'an ordinary beat reads no page');
}

function test_designer_page_freed_stays_closed_when_it_cannot_be_read()
{
	$got = designer_page_freed_test_run(array('_collabOpenPage', '_collabLayStored'), designer_page_freed_test_world() . <<<'JS'

var beat = { may_edit: true, since: 7, changed: true }, out = {};
answer = { status: 'error', message: 'Page not found.' };
_collabOpenPage(5, beat).then(function (res) {
	out.refused = [res.may_edit, _collab.mayEdit, _collab.why, _collab.since[5] === undefined];
	answer = false;
	return _collabOpenPage(5, beat);
}).then(function (res) {
	out.line = [res.may_edit, _collab.why];
	answer = null; own = true; room = false;
	return _collabOpenPage(5, beat);
}).then(function (res) {
	out.room = [res.may_edit, _collab.why, laid.length];
	room = true;
	return _collabOpenPage(5, beat);
}).then(function (res) {
	out.last = [res.may_edit, snaps, laid.length, modes[modes.length - 1]];
	show(out);
});
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(false, false, 'The page is free, but its saved version could not be loaded: Page not found.', true), $got['refused']);
	pg_assert_same(false, $got['line'][0]);
	pg_assert_contains('Network error.', $got['line'][1]);
	pg_assert_same(false, $got['room'][0]);
	pg_assert_contains('no room', $got['room'][1]);
	pg_assert_same(0, $got['room'][2], 'unsaved work is never taken off without a copy');
	pg_assert_same(true, $got['last'][0], 'the next beat tries again');
	pg_assert_same(array('Not saved: home'), $got['last'][1]);
	pg_assert_same(0, $got['last'][3][2], 'the line about History stays until closed');
}

// The lock lapsed while the tab was editing, was taken by somebody else
// while the page was read, or a save is on its way.
function test_designer_page_freed_lapse_race_and_save()
{
	$got = designer_page_freed_test_run(array('_collabOpenPage', '_collabLayStored'), designer_page_freed_test_world() . <<<'JS'

var out = {};
_collab.mayEdit = true;
saving = true;
_collabOpenPage(5, { may_edit: true, since: 7, changed: true }).then(function () {
	out.saving = [modes.length, _collab.since[5] === undefined];
	saving = false;
	var run = _collabOpenPage(5, { may_edit: true, since: 7, changed: true });
	out.closed = [_collab.mayEdit, _collab.why !== ''];
	return run;
}).then(function () {
	out.open = [_collab.mayEdit, _collab.why, laid.length];
	page.baseHash = 'aaa.x=1';
	var run = _collabOpenPage(5, { may_edit: true, since: 9, changed: true });
	_collabOpenPage(5, { may_edit: false, holder: { name: 'A' } });
	return run;
}).then(function (res) {
	out.lost = [res.may_edit, _collab.mayEdit];
	show(out);
});
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, true), $got['saving']);
	pg_assert_same(array(false, true), $got['closed'], 'nothing is typed while the stored page is read');
	pg_assert_same(array(true, '', 1), $got['open']);
	pg_assert_same(array(false, false), $got['lost']);
}

function test_designer_page_freed_a_note_is_not_unsaved_work()
{
	$got = designer_page_freed_test_run(array('_collabOwnWork'), <<<'JS'
var now = '';
function _pgPageDirty(p) { return now !== p.baseline; }
function _pgBaselineOf() { return now; }
function t(props) { return JSON.stringify({ type: 'text', props: props }) + '|{}|{}'; }
var p = { baseline: t({ text: 'a' }) }, out = [];
[{ text: 'a' }, { text: 'a', _notes: 'say "b", {,} ok', _notes_by: 'x', _notes_at: 12 }, { _notes: 'first', text: 'a' }, { text: 'b', _notes: 'n' }].forEach(function (props) {
	now = t(props); out.push(_collabOwnWork(p));
});
console.log(JSON.stringify(out));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(false, false, false, true), $got);
}

function test_designer_page_freed_a_refused_page_stays_unsaved()
{
	$got = designer_page_freed_test_run(array('_pgSaveRefused', '_pgSaveHoldWith'), <<<'JS'
var data = { pages: [{ key: 'p1', page_id: 1, draft: 0 }, { key: 'p2', page_id: 2 }, { key: 'p4', page_id: 4, draft: 0, held: 'x' }] };
console.log(JSON.stringify({ refused: _pgSaveRefused(data, ['p1', 'p2', 'p3', 'p4']), none: [_pgSaveRefused(null, ['p1']), _pgSaveRefused({ pages: [] }, ['p1'])], hold: _pgSaveHoldWith({ p9: true }, ['p2']) }));
JS
	);

	if ($got !== null) {
		pg_assert_same(array('p2', 'p3'), $got['refused'], 'no state in the answer, or no row at all');
		pg_assert_same(array(array(), array()), $got['none']);
		pg_assert_same(array('p9' => true, 'p2' => true), $got['hold']);
	}

	$source = designer_page_freed_test_source();
	pg_assert_contains('_pgSaveHold = _pgSaveHoldWith(_asHold, _refused);', $source, 'its baseline stays, so leaving asks');
	pg_assert_contains('_asPageKeys.filter(function (k) { return _refused.indexOf(k) === -1; })', $source, 'its automatic record stays');
	pg_assert_contains('data.saved_by && !_notSaved.length', $source, 'the status line does not say it was saved');

	$screen = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
	pg_assert_contains("\$id_map[] = array('key' => \$key, 'page_id' => (int)\$p['page_id']);\n", $screen, 'the server names a refused page without its state');
}

function test_designer_scriptless_frames_keep_folded_parts_closed()
{
	pg_assert_contains("html.replace(/<html\\b/i, '<html data-pg-still')", designer_page_freed_test_source('style_designer_compare.js'), 'the comparison');
	pg_assert_contains("setAttribute('data-pg-still', '')", designer_page_freed_test_source('style_designer_mirror.js'), 'the other widths beside the canvas');
	pg_assert_contains("html.replace(/<html\\b/i, '<html data-pg-still')", designer_page_freed_test_source('pg_proto_hotspots.js'), 'the Prototype view\'s pictures');
	pg_assert_contains('<html data-pg-still>', designer_page_freed_test_source('style_designer_cleanup.js'), 'a component in Clean up');
}
