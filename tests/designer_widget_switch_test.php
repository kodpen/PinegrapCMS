<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the widget switch of the visual designer's Options panel
 * (assets/js/pg_widget_switch.js, window.PGWidgetSwitch): the system widget
 * an element lies in, the placement its options are shown on, how long the
 * part is remembered, the section a kind of widget opens on, and the copy
 * meant when one is drawn several times; and the
 * places of the editor that draw and use it. The module runs under Node;
 * on a machine without Node that half is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with the module as W over a fixture: page > sec > h
// and the placement ref7; a component 9 in the page holds ref8; component 5
// is shown by another page only. 7 and 8 are system widgets. The heading
// of the page and one of widget 7 share the id 'same'. `out` comes back
// decoded; null when Node cannot run.
function designer_widget_switch_test_node($code)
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

	$fixture = <<<'JS'
function N(id, type, kids, props) { return { _id: id, type: type, props: props || {}, children: kids || [] }; }
function ref(id, sid) { return N(id, 'shared_ref', [], { sharedId: sid }); }
var heading = N('same', 'content'), part = N('part', 'semantic'), inner = N('same', 'content'), link = N('link', 'semantic');
var ref7 = ref('ref7', 7), ref7b = ref('ref7b', '7'), ref8 = ref('ref8', 8), nestedRef = ref('nest', 9);
var page = N('page', 'root', [ref('ref9', 9), N('sec', 'semantic', [heading, ref7]), ref7b]);
var shared = {
    7: { system_region_config: '{}', tree: N('w7', 'root', [N('loop', 'loop_area', [part, inner, nestedRef])]) },
    8: { system_region_config: '{}', tree: N('w8', 'root', [N('leaf', 'content')]) },
    9: { tree: N('c9', 'root', [link, ref8]) },
    5: { tree: N('c5', 'root', [ref('ref6', 6)]) },
    6: { system_region_config: '{}', tree: null }
};
JS;
	$script = "var window = {}, out = null;\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_widget_switch.js') . "\n"
		. "var W = window.PGWidgetSwitch;\n" . $fixture . "\n" . $code . "\n"
		. 'console.log(JSON.stringify(out));';
	$file = @tempnam(sys_get_temp_dir(), 'pgws');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_designer_widget_switch_widget_of()
{
	$res = designer_widget_switch_test_node(<<<'JS'
out = {
    part: W.widgetOf(part, shared), twin: W.widgetOf(inner, shared), page: W.widgetOf(heading, shared),
    root: W.widgetOf(shared[7].tree, shared), component: W.widgetOf(link, shared), placed: W.widgetOf(nestedRef, shared),
    placement: W.widgetOf(ref7, shared), none: W.widgetOf(null, shared), empty: W.widgetOf(part, null)
};
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same(7, $res['part'], 'an element inside a system widget\'s layout');
	pg_assert_same(7, $res['twin'], 'found as the object it is');
	pg_assert_same(0, $res['page'], 'an element of the page with the same id is in no widget');
	pg_assert_same(0, $res['root'], 'the layout\'s root is no part');
	pg_assert_same(0, $res['component'], 'nor is an element of an ordinary component');
	pg_assert_same(7, $res['placed'], 'a component placed in the layout is a part of it');
	pg_assert_same(0, $res['placement'], 'the widget\'s own placement has no switch');
	pg_assert_same(0, $res['none'], 'nothing selected');
	pg_assert_same(0, $res['empty'], 'no component loaded');
}

function test_designer_widget_switch_placement()
{
	$res = designer_widget_switch_test_node(<<<'JS'
var id = function (n) { return n ? n._id : null; };
out = { direct: id(W.placement(page, 7, shared)), nested: id(W.placement(page, 8, shared)), other: id(W.placement(page, 6, shared)), none: id(W.placement(null, 7, shared)) };
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same('ref7', $res['direct'], 'the first placement on the page itself');
	pg_assert_same('ref8', $res['nested'], 'else the one inside a component on the page');
	pg_assert_same(null, $res['other'], 'a component only another page shows is not looked in');
	pg_assert_same(null, $res['none'], 'no page');
}

// Two copies of a widget: the one an element was picked in.
function test_designer_widget_switch_copies()
{
	$res = designer_widget_switch_test_node(<<<'JS'
var id = function (n) { return n ? n._id : null; };
var at = function (path) { return id(W.placement(page, 7, shared, path)); };
shared[9].tree.children.push(ref('ref7n', 7));
var A = [{ id: 'ref7', sid: 7 }], B = [{ id: 'ref7b', sid: 7 }], in9 = [{ id: 'ref9', sid: 9 }, { id: 'ref7n', sid: 7 }];
out = {
    first: at(A), second: at(B), nested: at(in9), none: at(null), page: at([]),
    gone: at([{ id: 'deleted', sid: 7 }]), other: at([{ id: 'ref7b', sid: 8 }]),
    elA: W.nearest([A, B, in9], A), elB: W.nearest([A, B, in9], B), elN: W.nearest([A, B, in9], in9),
    inside: W.nearest([A, B], B.concat([{ id: 'nest', sid: 9 }])),
    twice: W.nearest([[{ id: 'c1', sid: 9 }, { id: 'ref8', sid: 8 }], [{ id: 'c2', sid: 9 }, { id: 'ref8', sid: 8 }]], [{ id: 'c2', sid: 9 }, { id: 'ref8', sid: 8 }]),
    noPick: W.nearest([A, B], null), stale: W.nearest([A, B], [{ id: 'deleted', sid: 7 }]), empty: W.nearest([], A)
};
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same('ref7', $res['first'], 'the copy picked in, the first');
	pg_assert_same('ref7b', $res['second'], 'and the second');
	pg_assert_same('ref7n', $res['nested'], 'and one inside a component on the page');

	foreach (array('none' => 'nothing picked', 'page' => 'the page picked', 'gone' => 'the copy deleted', 'other' => 'another widget picked') as $key => $what) {
		pg_assert_same('ref7', $res[$key], 'the first placement: ' . $what);
	}

	pg_assert_same(array(0, 1, 2), array($res['elA'], $res['elB'], $res['elN']), 'the element drawn in the copy picked');
	pg_assert_same(1, $res['inside'], 'also when the pick lies deeper in the copy');
	pg_assert_same(1, $res['twice'], 'a component placed twice draws its widget under one id: the outer placement tells');
	pg_assert_same(array(0, 0), array($res['noPick'], $res['stale']), 'the first one without a pick that counts');
	pg_assert_same(-1, $res['empty'], 'nothing drawn');
}

function test_designer_widget_switch_memory()
{
	$res = designer_widget_switch_test_node(<<<'JS'
var memo = W.keep(7, 'p1', part, ref7, { tab: 'style', top: 120 });
var now = function (o) { return W.holds(memo, Object.assign({ page: 'p1', selected: ref7, several: false, part: part, place: ref7 }, o)); };
out = {
    memo: memo, fresh: W.keep(7, 'p1', part, ref7, null), nothing: W.keep(7, 'p1', part, null, null),
    holds: now({}), redrawn: now({ selected: JSON.parse(JSON.stringify(ref7)) }),
    other: now({ selected: heading }), second: now({ selected: ref7b }), several: now({ several: true }), none: now({ selected: null }),
    page: now({ page: 'p2' }), partGone: now({ part: null }), placeGone: now({ place: null }),
    twin: now({ selected: N('ref7', 'shared_ref', [], { sharedId: 8 }) }), empty: W.holds(null, {})
};
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same(array('sid' => 7, 'page' => 'p1', 'part' => 'part', 'place' => 'ref7', 'tab' => 'style', 'top' => 120), $res['memo'], 'the ids, the tab and the scroll are kept');
	pg_assert_same(array('content', 0), array($res['fresh']['tab'], $res['fresh']['top']), 'a part whose panel was not shown starts at the top of Content');
	pg_assert_same(null, $res['nothing'], 'nothing is kept without a placement');
	pg_assert_true($res['holds'], 'held while the placement is selected');
	pg_assert_true($res['redrawn'], 'also after an Undo step made new objects');

	foreach (array('other' => 'another element selected', 'second' => 'another placement of the widget', 'several' => 'several selected', 'none' => 'nothing selected',
		'page' => 'another page opened', 'partGone' => 'the part deleted', 'placeGone' => 'the widget deleted', 'twin' => 'another widget under the same id', 'empty' => 'nothing kept') as $key => $what) {
		pg_assert_same(false, $res[$key], 'forgotten: ' . $what);
	}
}

function test_designer_widget_switch_section()
{
	$res = designer_widget_switch_test_node("out = ['comments', 'custom_form', 'data_view', 'toString', ''].map(W.section);");

	if ($res !== null) {
		pg_assert_same(array('sd-cmt-settings', 'sd-sw-cf-source', '', '', ''), $res, 'comments and a custom form open on their own section, the others at the top');
	}
}

// The body of function `$name` in the core, '' when absent.
function designer_widget_switch_test_fn($name)
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	return preg_match('/^    function ' . preg_quote($name, '/') . '\(.*?^    \}$/ms', $js, $m) ? $m[0] : '';
}

function test_designer_widget_switch_hooks()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('_sdIdentityRow(node) + _sdWidgetSwitchRow(node)) + _sdOptTabStrip(', designer_widget_switch_test_fn('_sdPropsHead'), 'the row stands between the identity row and the tabs');
	pg_assert_same(2, substr_count($js, 'e.stopPropagation(); _sdWidgetSwitchOpen(node); }'), 'both toolbar buttons call the switch');
	pg_assert_contains('_sdWidgetSwitchMark();', designer_widget_switch_test_fn('_sdPartSelMark'), 'the canvas marks the part with the selection');
	pg_assert_contains('_sdWidgetSwitchPart()', designer_widget_switch_test_fn('_sdTreeSelectInPlace'), 'the tree marks it on a selection');
	pg_assert_contains('_sdWidgetSwitchPart()', designer_widget_switch_test_fn('buildTreeItems'), 'and when it is drawn');
	pg_assert_contains('if (_sdWsStart)', designer_widget_switch_test_fn('renderProperties'), 'the panel opens on the tab and scroll the switch asks for');
	pg_assert_same(false, strpos($js, 'sd-cmt-open-settings') !== false || strpos($js, 'sd-cf-open-settings') !== false, 'the two old buttons are gone');

	pg_assert_same(false, strpos(designer_widget_switch_test_fn('_sdWidgetSwitchOpen'), "'smooth'"), 'the widget\'s section is reached at once: a redraw while the panel still moves would keep it at the top');
	pg_assert_contains('_sdCopyAtNow()', designer_widget_switch_test_fn('_sdPlacementOnPage'), 'the placement is the copy picked in');
	pg_assert_contains('PGWidgetSwitch.nearest(', designer_widget_switch_test_fn('_findCanvasEl'), 'and so is the element on the canvas');
	pg_assert_contains('PGWidgetSwitch.nearest(', designer_widget_switch_test_fn('_sdTreeRowOf'), 'and its row in the overview');

	pg_assert_contains('_sdCopyOneCanvas();', designer_widget_switch_test_fn('_sdPartSelMark'), 'a canvas drawn whole marks the element in one copy');
	pg_assert_contains('_sdCopyOneTree(list);', designer_widget_switch_test_fn('renderTree'), 'and the overview its row');

	$bundle = pg_js_bundles()['assets/js/style_designer.min.js'];
	$module = array_search('assets/js/pg_widget_switch.js', $bundle, true);
	pg_assert_true($module !== false && $module < array_search('assets/js/style_designer.src.js', $bundle, true), 'the module comes before the core');
}
