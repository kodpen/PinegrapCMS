<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Compare's reading of the components a page places: which
 * changed ones both sides hold, nested ones included, what the draft's
 * picture is sent, the stored trees lent for the Code tab, and the Publish
 * sheet's rows after a mere selection. The helpers are cut out of
 * assets/js/style_designer.src.js and run under Node; skipped without it.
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

// Runs $body (ending in `return <value>;`) with a header (1) placing a badge
// (4), an event widget (2) and a footer (3); null without Node.
function designer_compare_parts_test_run($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = 'var _sharedCache = {}, _sharedDirty = {}, _sharedSnapshots = {};'
		. 'function ref(sid) { return { _id: "ref" + sid, type: "shared_ref", props: { sharedId: sid }, children: [] }; }'
		. 'function text(id, t) { return { _id: id, type: "content", props: { text: t }, children: [] }; }'
		. 'function root(kids) { return { _id: "r", type: "root", props: {}, children: kids }; }'
		. 'function put(sid, name, kids, cfg) { _sharedCache[sid] = { name: name, tree: root(kids), system_region_config: cfg || null }; _sharedSnapshots[sid] = _sdSharedTreeJSON(_sharedCache[sid].tree); }'
		. 'function names(l) { return l.map(function (x) { return x.name; }); }';

	foreach (array('_pgBaselineTreeKey', '_sdSharedTreeJSON', '_sdSharedChanged', '_sdSharedCatchEdits', '_sdCompareChanged', '_sdCompareStored', '_sdCompareReach', '_sdCompareParts', '_sdCompareSend', '_sdSharedAsStored') as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		pg_assert_true($from !== false, 'the designer has ' . $name . '()');

		if ($from === false) {
			return null;
		}

		$script .= substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
	}

	$script .= 'put(1, "Header", [text("h", "Old"), ref(4)]); put(2, "Event", [text("e", "Old")], "{}"); put(3, "Footer", [text("f", "Old")]); put(4, "Badge", [text("b", "Old")]);'
		. 'var page = root([ref(1), ref(2), ref(3)]);'
		. 'function edit(sid) { _sharedCache[sid].tree.children[0].props.text = "New"; _sharedDirty[sid] = true; }'
		. 'console.log(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgcmpparts');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A changed widget and a changed component inside the header are found, each
// with its stored tree and the editor's; an unchanged one is not.
function test_designer_compare_parts_are_the_changed_ones()
{
	$res = designer_compare_parts_test_run('edit(2); edit(4); var l = _sdCompareParts(page, page);'
		. ' return [names(l), l[0].before.children[0].props.text, l[0].after.children[0].props.text];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('Badge', 'Event'), 'Old', 'New'), $res);
}

// A selection marks a component without a change; a component one side
// alone places is the page's own added or removed row.
function test_designer_compare_parts_leave_out_a_mark_and_a_new_place()
{
	$res = designer_compare_parts_test_run('_sharedDirty[2] = true; edit(3); var before = root([ref(1), ref(2)]);'
		. ' return [names(_sdCompareParts(page, page)), names(_sdCompareParts(before, page)), _sdCompareParts(null, page)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('Footer'), array(), array()), $res);
}

// A marked component whose stored tree is not known is still told.
function test_designer_compare_parts_tell_an_unknown_stored_tree()
{
	$res = designer_compare_parts_test_run('delete _sharedSnapshots[3]; _sharedDirty[3] = true;'
		. ' return _sdCompareParts(page, page).map(function (x) { return [x.name, x.before]; });');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('Footer', null)), $res);
}

// The draft's picture takes the plain components that changed and those
// holding one; the system widgets have their own way there.
function test_designer_compare_send_the_plain_components()
{
	$res = designer_compare_parts_test_run('edit(2); edit(4); return _sdCompareSend(page).map(function (x) { return [x.id, JSON.parse(x.tree_json).children[0].props.text, x.system_region_config]; });');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(1, 'Old', ''), array(4, 'New', '')), $res);
}

// The stored trees are lent for one call and given back, also when it fails.
function test_designer_compare_stored_trees_are_lent_and_given_back()
{
	$res = designer_compare_parts_test_run('edit(3); var t = _sharedCache[3].tree;'
		. ' var said = _sdSharedAsStored(function () { return _sharedCache[3].tree.children[0].props.text; });'
		. ' var threw = false; try { _sdSharedAsStored(function () { throw new Error("x"); }); } catch (e) { threw = true; }'
		. ' return [said, threw, _sharedCache[3].tree === t, t.children[0].props.text];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('Old', true, true, 'New'), $res);
}

// The Publish sheet drops a selection's mark before it says "Changed".
function test_designer_publish_rows_drop_a_selections_mark()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _pgPublishRows(');
	$rows = substr($source, $from, strpos($source, "\n    }\n", $from) - $from);
	$catch = strpos($rows, '_sdSharedCatchEdits();');

	pg_assert_true($catch !== false && $catch < strpos($rows, '_pgPageUnchanged('), 'the marks are checked before the pages are');
}
