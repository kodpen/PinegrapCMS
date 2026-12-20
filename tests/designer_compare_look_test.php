<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pure rules of Compare's Look tab (assets/js/pg_compare_look.js,
 * window.PgCompareLook): the stored tree out of a page's baseline, the
 * remembered form and width, what the window shows for each reader state,
 * the handle's keys, the scale, the sides and their chooser values, the
 * foot's sentence and the base of a server-drawn picture. Runs in Node;
 * skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PgCompareLook loaded as L; its `out`
// comes back decoded. Null when Node cannot run.
function compare_look_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_compare_look.js';
	pg_assert_true(is_file($file), 'pg_compare_look.js exists');

	if (!is_file($file)) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents($file) . "\n"
		. "var L = window.PgCompareLook, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgcl');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The baseline is the tree's JSON, then the settings: a "|" inside a text
// of the tree does not cut it.
function test_compare_look_live_tree()
{
	$res = compare_look_test_node('var t = { _id: "r", type: "root", props: { text: "a|b" }, children: [] };'
		. ' out = [L.liveTree(JSON.stringify(t) + "|{\"a\":1}|{}"), L.liveTree("null|{}|{}"), L.liveTree(""), L.liveTree(undefined), L.liveTree("{broken|x")];');

	if ($res === null) {
		return;
	}

	pg_assert_same('a|b', $res[0]['props']['text'], 'a | in a text stays in the tree');
	pg_assert_same('r', $res[0]['_id'], 'the tree is the part before the settings');
	pg_assert_same(null, $res[1], 'no stored tree');
	pg_assert_same(null, $res[2], 'an empty baseline');
	pg_assert_same(null, $res[3], 'no baseline');
	pg_assert_same(null, $res[4], 'a broken baseline');
}

// The remembered form and width; anything else falls back to the defaults.
function test_compare_look_prefs()
{
	$res = compare_look_test_node('out = [L.prefs(null), L.prefs("{\"form\":\"side\",\"width\":\"phone\"}"), L.prefs("{\"form\":\"x\",\"width\":7}"), L.prefs("nope"),'
		. ' L.prefsText({ form: "side", width: "phone", pos: 30 })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('form' => 'slider', 'width' => 'desktop'), $res[0], 'nothing stored: the slider at desktop width');
	pg_assert_same(array('form' => 'side', 'width' => 'phone'), $res[1], 'what was chosen last');
	pg_assert_same(array('form' => 'slider', 'width' => 'desktop'), $res[2], 'unknown values');
	pg_assert_same(array('form' => 'slider', 'width' => 'desktop'), $res[3], 'not JSON');
	pg_assert_same('{"form":"side","width":"phone"}', $res[4], 'the handle\'s place is not kept');
}

// What the window shows for each state of the reader, and in a narrow window.
function test_compare_look_layout()
{
	$res = compare_look_test_node('var p = { form: "side", width: "desktop" };'
		. ' out = { changed: L.layout("changed", p, false), slider: L.layout("changed", { form: "slider", width: "phone" }, false),'
		. ' fresh: L.layout("new", p, false), same: L.layout("same", p, false), unreadable: L.layout("unreadable", p, false),'
		. ' narrow: L.layout("changed", p, true), narrowNew: L.layout("new", p, true) };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('form' => 'side', 'width' => 'desktop', 'only' => '', 'handle' => false, 'forms' => true, 'widths' => true, 'note' => ''), $res['changed'], 'side by side: two pictures, no handle');
	pg_assert_same(array('form' => 'slider', 'width' => 'phone', 'only' => '', 'handle' => true, 'forms' => true, 'widths' => true, 'note' => ''), $res['slider'], 'the slider at a phone width');
	pg_assert_same(array('form' => 'slider', 'width' => 'desktop', 'only' => 'after', 'handle' => false, 'forms' => false, 'widths' => true, 'note' => 'new'), $res['fresh'], 'a page never on the site: the draft alone, the width chooser stays');
	pg_assert_same(array('form' => 'slider', 'width' => 'desktop', 'only' => 'before', 'handle' => false, 'forms' => false, 'widths' => true, 'note' => 'same'), $res['same'], 'nothing changed: one picture');
	pg_assert_same(array('form' => 'side', 'width' => 'desktop', 'only' => '', 'handle' => false, 'forms' => true, 'widths' => true, 'note' => ''), $res['unreadable'], 'an unreadable list costs the list only');
	pg_assert_same(array('form' => 'slider', 'width' => 'phone', 'only' => '', 'handle' => true, 'forms' => false, 'widths' => false, 'note' => ''), $res['narrow'], 'narrow: the slider alone at a phone width');
	pg_assert_same('after', $res['narrowNew']['only'], 'narrow and new: the draft alone');
	pg_assert_same(false, $res['narrowNew']['handle'], 'narrow and new: no handle');
}

// The handle's keys, its clamp and the scale of a picture in its room.
function test_compare_look_handle_and_scale()
{
	$res = compare_look_test_node('out = { keys: [L.key(50, "ArrowLeft", false), L.key(50, "ArrowRight", true), L.key(1, "ArrowLeft", false), L.key(99, "ArrowRight", true),'
		. ' L.key(40, "Home", false), L.key(40, "End", false), L.key(40, "a", false)],'
		. ' clamp: [L.clamp(-5), L.clamp(105), L.clamp("x"), L.clamp(33.3)],'
		. ' widths: [L.width("desktop"), L.width("phone"), L.width("x")],'
		. ' scale: [L.scale(640, 1280), L.scale(2000, 1280), L.scale(0, 390), L.scale(300, 390)] };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(48, 60, 0, 100, 0, 100, null), $res['keys'], 'arrows move by 2, with Shift by 10; Home and End; any other key is not the handle\'s');
	pg_assert_same(array(0, 100, 50, 33.3), $res['clamp'], 'the place stays between the two ends');
	pg_assert_same(array(1280, 390, 1280), $res['widths'], 'desktop 1280 px, phone 390 px');
	pg_assert_same(array(0.5, 1, 1, 300 / 390), $res['scale'], 'scaled down to the room, never up');
}

// A side and its chooser value; the chooser's values from the revisions.
function test_compare_look_sides()
{
	$res = compare_look_test_node('out = { parse: [L.side("now"), L.side("live"), L.side("rev:14"), L.side("rev:0"), L.side("x"), L.side({ kind: "rev", no: 3 })],'
		. ' value: [L.sideValue({ kind: "rev", no: 14 }), L.sideValue({ kind: "live" }), L.sideValue(null)],'
		. ' values: [L.sideValues([{ revision_no: 14 }, { revision_no: 13 }], true, true), L.sideValues([], false, false)],'
		. ' same: [L.sameSide({ kind: "rev", no: 2 }, { kind: "rev", no: 2 }), L.sameSide({ kind: "live" }, { kind: "now" })] };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('kind' => 'now', 'no' => 0), $res['parse'][0], 'the page now');
	pg_assert_same(array('kind' => 'live', 'no' => 0), $res['parse'][1], 'the page on the site');
	pg_assert_same(array('kind' => 'rev', 'no' => 14), $res['parse'][2], 'a revision');
	pg_assert_same(null, $res['parse'][3], 'no revision 0');
	pg_assert_same(null, $res['parse'][4], 'an unknown side');
	pg_assert_same(array('kind' => 'rev', 'no' => 3), $res['parse'][5], 'a side object');
	pg_assert_same(array('rev:14', 'live', ''), $res['value'], 'chooser values');
	pg_assert_same(array('now', 'live', 'rev:14', 'rev:13'), $res['values'][0], 'the page now, on the site, then the revisions newest first');
	pg_assert_same(array(), $res['values'][1], 'a page not open and never on the site, no revisions');
	pg_assert_same(array(true, false), $res['same'], 'the same side twice');
}

// The foot's sentence for each state and count.
function test_compare_look_foot()
{
	$res = compare_look_test_node('out = [L.foot("changed", 7, true), L.foot("changed", 1, true), L.foot("changed", 3, false), L.foot("changed", 1, false),'
		. ' L.foot("same", 0, true), L.foot("new", 0, true), L.foot("unreadable", 0, true)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('live_many', 'live_one', 'many', 'one', 'same', 'new', 'unreadable'), $res, 'a sentence code per state and count');
}

// A picture drawn by the server is shown in a frame of the panel's origin:
// its own addresses must resolve against the site, so a base is put first in
// its head, and only when it has none.
function test_compare_look_with_base()
{
	$res = compare_look_test_node('var b = "https://ex.test/site/";'
		. ' out = [L.withBase("<!DOCTYPE html><html><head><title>x</title></head><body></body></html>", b),'
		. ' L.withBase("<html><HEAD lang=\"en\"><base href=\"/a/\"></HEAD></html>", b),'
		. ' L.withBase("<p>no head</p>", b), L.withBase("<head></head>", "\"><script>")];');

	if ($res === null) {
		return;
	}

	pg_assert_same('<!DOCTYPE html><html><head><base href="https://ex.test/site/"><title>x</title></head><body></body></html>', $res[0], 'the base first in the head');
	pg_assert_same('<html><HEAD lang="en"><base href="/a/"></HEAD></html>', $res[1], 'a page with its own base keeps it');
	pg_assert_same('<base href="https://ex.test/site/"><p>no head</p>', $res[2], 'no head: the base first');
	pg_assert_same('<head><base href="&quot;&gt;&lt;script&gt;"></head>', $res[3], 'the base is escaped');
}

// "What changed": a row's icon by its kind, the picture its place is on,
// where the handle goes, the two pictures lined up on the element, a name
// in an opened row and the old and new words of a text row.
function test_compare_look_list_rules()
{
	$res = compare_look_test_node('function R(kind, code, sides, extra) { return { kind: kind, code: code, changes: sides.map(function (s) { var c = { kind: kind, code: code, side: s }; for (var k in extra || {}) c[k] = extra[k]; return c; }) }; }'
		. ' out = { icons: [R("added", "added", ["after"]), R("removed", "removed_named", ["before"]), R("moved", "moved_up", ["both"]), R("moved", "moved_down", ["both"]),'
		. ' R("moved", "moved_into", ["both"]), R("moved", "moved_top", ["both"]), R("words", "alt", ["both"]), R("look", "look_rows", ["both"]), R("odd", "odd", ["both"])].map(L.icon),'
		. ' sides: [L.sideOf(R("added", "added", ["after"])), L.sideOf(R("removed", "removed", ["before"])), L.sideOf(R("look", "look_rows", ["both", "both"])), L.sideOf(R("other", "other_rows", ["after", "before"]))],'
		. ' handle: [L.handleFor("after", 50), L.handleFor("before", 30), L.handleFor("both", 30)],'
		. ' align: [L.align(100, 340), L.align(500, 200), L.align(null, 80), L.align(90, null), L.align(null, null)],'
		. ' names: [L.nameOf({ what: "Text", words: "Full" }), L.nameOf({ what: "Button", words: "" })],'
		. ' words: [L.wordsOf(R("words", "words", ["both"], { before: "Rest.", after: "Rest well." })), L.wordsOf(R("picture", "picture", ["both"], { before: "a.jpg", after: "b.jpg" })), L.wordsOf({ kind: "look", changes: [] })] };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('bi-plus-circle', 'bi-dash-circle', 'bi-arrow-up', 'bi-arrow-down', 'bi-arrow-return-right', 'bi-arrow-return-left', 'bi-fonts', 'bi-palette', 'bi-three-dots'), $res['icons'], 'an icon per kind');
	pg_assert_same(array('after', 'before', 'both', 'both'), $res['sides'], 'the picture a row is on');
	pg_assert_same(array(0, 100, 30), $res['handle'], 'added: the draft shows; removed: the page on the site shows');
	pg_assert_same(array(
		array('before' => 240, 'after' => 0, 'top' => 340),
		array('before' => 0, 'after' => 300, 'top' => 500),
		array('before' => 0, 'after' => 0, 'top' => 80),
		array('before' => 0, 'after' => 0, 'top' => 90),
		null,
	), $res['align'], 'the element stands at the same height in both');
	pg_assert_same(array('Text “Full”', 'Button'), $res['names'], 'names in an opened row');
	pg_assert_same(array(array('before' => 'Rest.', 'after' => 'Rest well.'), null, null), $res['words'], 'only a text row opens into its words');
}

// The element a change's key names in a picture: an id, the n-th element
// carrying a doubled id ("d#2"), and no id for a key by place ("#0.2").
function test_compare_look_node_of_key()
{
	$res = compare_look_test_node('out = ["h1", "d#2", "d#10", "#0.2", "#", "", null, "a#b", "x#0"].map(L.nodeOf);');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array('id' => 'h1', 'nth' => 1),
		array('id' => 'd', 'nth' => 2),
		array('id' => 'd', 'nth' => 10),
		array('id' => '', 'nth' => 1),
		array('id' => '', 'nth' => 1),
		array('id' => '', 'nth' => 1),
		array('id' => '', 'nth' => 1),
		array('id' => 'a#b', 'nth' => 1),
		array('id' => 'x#0', 'nth' => 1),
	), $res, 'the id and which of the elements carrying it');
}

// "Load this revision" loads the revision whose row opened Compare, on
// whichever side it stands (History: left; Activity: right, n-1 on the
// left), else the left side when it is a revision, else nothing.
function test_compare_look_load_side()
{
	$res = compare_look_test_node('function S(a, b) { return { before: L.side(a), after: L.side(b) }; }'
		. ' out = [L.loadSide(S("rev:4", "now"), 4), L.loadSide(S("rev:6", "rev:7"), 7), L.loadSide(S("rev:3", "live"), 7),'
		. ' L.loadSide(S("now", "rev:7"), 2), L.loadSide(S("live", "now"), 7), L.loadSide(null, 3)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('before', 'after', 'before', '', '', ''), $res, 'the side the chosen revision stands on');
}

// An outline's tag stands over the element, inside the outline when the
// element is at the picture's top: the picture's box cuts what is above it.
function test_compare_look_tag_inside()
{
	$res = compare_look_test_node('out = [L.tagInside(0), L.tagInside(17.5), L.tagInside(18), L.tagInside(240), L.tagInside(NaN)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, true), $res, 'the tag goes inside within its own height of the top');
}

// Choosing a row of "What changed": the open row chosen again closes it;
// a name opens its element; another row opens that row.
function test_compare_look_next_chosen()
{
	$res = compare_look_test_node('out = ['
		. ' L.nextChosen(null, 2, ""),'
		. ' L.nextChosen({ i: 2, node: "" }, 2, ""),'
		. ' L.nextChosen({ i: 2, node: "h1" }, 2, ""),'
		. ' L.nextChosen({ i: 2, node: "" }, 2, "h1"),'
		. ' L.nextChosen({ i: 2, node: "h1" }, 2, "h1"),'
		. ' L.nextChosen({ i: 2, node: "" }, 3, "")'
		. '];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('i' => 2, 'node' => ''), $res[0], 'a row opens');
	pg_assert_same(null, $res[1], 'the open row chosen again closes');
	pg_assert_same(array('i' => 2, 'node' => ''), $res[2], 'the row of a chosen name goes back to all its elements');
	pg_assert_same(array('i' => 2, 'node' => 'h1'), $res[3], 'a name opens its element');
	pg_assert_same(array('i' => 2, 'node' => 'h1'), $res[4], 'the same name stays chosen');
	pg_assert_same(array('i' => 3, 'node' => ''), $res[5], 'another row opens');
}

// A side handed to the window as a tree (an Assistant proposal): its name,
// its second line and its widgets; no chooser value; a missing tree is a
// side with no picture.
function test_compare_look_given_side()
{
	$res = compare_look_test_node('var t = { _id: "r", type: "root", children: [] };'
		. ' var g = L.side({ tree: t, name: "After", detail: "with the proposal applied", widgets: [{ a: 1 }] });'
		. ' out = { given: g, bare: L.side({ tree: null }), odd: L.side({ tree: 5, name: 7, widgets: "x" }),'
		. ' value: L.sideValue(g), again: L.side(g) === null ? null : L.side(g).name,'
		. ' has: [L.hasGiven({ before: L.side("now"), after: g }), L.hasGiven({ before: L.side("live"), after: L.side("now") }), L.hasGiven(null)],'
		. ' keys: [L.pictureKey(g, "after"), L.pictureKey(L.side({ tree: t }), "before"), L.pictureKey(L.side("rev:4"), "before")],'
		. ' load: L.loadSide({ before: L.side("rev:4"), after: g }, 4) };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('kind' => 'given', 'no' => 0, 'tree' => array('_id' => 'r', 'type' => 'root', 'children' => array()),
		'name' => 'After', 'detail' => 'with the proposal applied', 'widgets' => array(array('a' => 1))), $res['given'], 'a given side');
	pg_assert_same(array('kind' => 'given', 'no' => 0, 'tree' => null, 'name' => '', 'detail' => '', 'widgets' => array()), $res['bare'], 'a given side without a tree');
	pg_assert_same(array('kind' => 'given', 'no' => 0, 'tree' => null, 'name' => '7', 'detail' => '', 'widgets' => array()), $res['odd'], 'what is not a tree or a list is dropped');
	pg_assert_same('', $res['value'], 'a given side has no chooser value');
	pg_assert_same('After', $res['again'], 'a given side read again stays itself');
	pg_assert_same(array(true, false, false), $res['has'], 'a pair with a given side');
	pg_assert_same(array('given:after', 'given:before', 'rev:4'), $res['keys'], 'a picture is kept per side');
	pg_assert_same('', $res['load'], 'no revision is loaded from a pair with a given side');
}

// The foot of a pair with a given side: its own sentence (a text, or one
// worded from the reader's state and count) and its one action button.
function test_compare_look_given_foot()
{
	$res = compare_look_test_node('var f = { text: function (state, count) { return state + ":" + count; }, action: { label: "Apply", run: function () {}, off: "Not on this page" } };'
		. ' out = [L.footOf(f, "changed", 3), L.footOf({ text: "Fixed.", action: { label: "Apply", run: function () {} } }, "same", 0),'
		. ' L.footOf({ action: { label: "", run: function () {} } }, "changed", 1), L.footOf({ action: { label: "Go" } }, "changed", 1), L.footOf(null, "new", 0)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('text' => 'changed:3', 'action' => array('label' => 'Apply', 'off' => true, 'title' => 'Not on this page')), $res[0], 'a worded sentence; the button off with its reason');
	pg_assert_same(array('text' => 'Fixed.', 'action' => array('label' => 'Apply', 'off' => false, 'title' => '')), $res[1], 'a plain sentence; the button on');
	pg_assert_same(array('text' => '', 'action' => null), $res[2], 'a button without a label is none');
	pg_assert_same(array('text' => '', 'action' => null), $res[3], 'a button that runs nothing is none');
	pg_assert_same(array('text' => '', 'action' => null), $res[4], 'no foot: the window words its own');
}

// A proposal that cannot be applied: the Now picture alone, with the
// reason as the note; narrow the same.
function test_compare_look_refused_layout()
{
	$res = compare_look_test_node('var p = { form: "side", width: "desktop" };'
		. ' out = { wide: L.layout("refused", p, false), narrow: L.layout("refused", p, true) };');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('form' => 'slider', 'width' => 'desktop', 'only' => 'before', 'handle' => false, 'forms' => false, 'widths' => true, 'note' => 'refused'), $res['wide'], 'refused: Now alone, the reason over it');
	pg_assert_same(array('form' => 'slider', 'width' => 'phone', 'only' => 'before', 'handle' => false, 'forms' => false, 'widths' => false, 'note' => 'refused'), $res['narrow'], 'refused and narrow: Now alone at a phone width');
}

// The details rows handed to the window: a field's name, before and after,
// as texts; a row without a name is left out.
function test_compare_look_fields()
{
	$res = compare_look_test_node('out = [L.fields([{ name: "Title", before: "Old", after: "New" }, { name: "", before: "x", after: "y" }, null, { name: "Site map", before: 1, after: null }, "x"]),'
		. ' L.fields(null), L.fields("nope")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('name' => 'Title', 'before' => 'Old', 'after' => 'New'), array('name' => 'Site map', 'before' => '1', 'after' => '')), $res[0], 'named rows, as texts');
	pg_assert_same(array(), $res[1], 'no rows');
	pg_assert_same(array(), $res[2], 'not a list: no rows');
}


// A revision that could not be read (deleted, refused) is an unreadable
// side, not a page never published: "This page is not on the site yet"
// is said only of the page on the site of a page that has none.
function test_compare_look_readable_side()
{
	$res = compare_look_test_node('var t = { _id: "r", type: "root" };'
		. ' out = [L.readable({ kind: "rev", no: 4 }, null, true), L.readable({ kind: "live", no: 0 }, null, true),'
		. ' L.readable({ kind: "live", no: 0 }, null, false), L.readable({ kind: "given", tree: null }, null, true),'
		. ' L.readable({ kind: "rev", no: 4 }, t, true)._id, L.readable({ kind: "now", no: 0 }, null, true)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(false, $res[0], 'a revision not read is unreadable');
	pg_assert_same(false, $res[1], 'the page on the site not read, while it is there, is unreadable');
	pg_assert_same(null, $res[2], 'a page never published: no tree, the page is new');
	pg_assert_same(null, $res[3], 'a given side without a tree keeps its null');
	pg_assert_same('r', $res[4], 'a tree read is the tree');
	pg_assert_same(false, $res[5], 'the draft missing on the left is unreadable');
}

// Slider / Side by side and Desktop / Phone redraw the pictures at another
// scale: the scroll box keeps the same part of the page in view.
function test_compare_look_keep_scroll()
{
	$res = compare_look_test_node('out = [L.keepScroll(500, 1000, 3000), L.keepScroll(0, 1000, 3000), L.keepScroll(800, 2000, 400),'
		. ' L.keepScroll(300, 0, 900), L.keepScroll(-5, 1000, 900), L.keepScroll(500, 1000, "x")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(1500, $res[0], 'halfway down stays halfway down in a taller scroll');
	pg_assert_same(0, $res[1], 'the top stays the top');
	pg_assert_same(160, $res[2], 'a shorter scroll keeps the same share');
	pg_assert_same(0, $res[3], 'no height before: the top');
	pg_assert_same(0, $res[4], 'never above the top');
	pg_assert_same(0, $res[5], 'no height after: the top');
}
