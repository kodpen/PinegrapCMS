<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The frame a new page of a design starts with (includes/fn/design_frame.php):
 * which shared components count, on which side of the main content they stand
 * and in what order, and how the editor, the API and the start action use it.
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

function design_frame_test_ref($id, $props = array())
{
	return array('_id' => 'sd_' . $id, 'type' => 'shared_ref', 'props' => array('sharedId' => $id, 'sharedName' => 'old ' . $id) + $props, 'children' => array());
}

function design_frame_test_main()
{
	return array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => array());
}

function design_frame_test_page($children, $class = '')
{
	return array('_id' => 'root', 'type' => 'root', 'props' => array('cssClass' => $class), 'children' => $children);
}

// The ids of a frame's side, in order.
function design_frame_test_ids($nodes)
{
	return array_map(function ($n) { return $n['props']['sharedId']; }, $nodes);
}

// The components on more than half of the pages count.
function test_design_frame_more_than_half_counts()
{
	$names = array(1 => 'Account bar', 2 => 'Header', 3 => 'Footer', 4 => 'Join band');
	$framed = design_frame_test_page(array(design_frame_test_ref(1), design_frame_test_ref(2), design_frame_test_main(), design_frame_test_ref(3)));
	$band = design_frame_test_page(array(design_frame_test_ref(1), design_frame_test_ref(2), design_frame_test_main(), design_frame_test_ref(4), design_frame_test_ref(3)));

	// 31 of 38 pages carry the three, 19 of 38 the band: exactly half is not more.
	$trees = array_merge(array_fill(0, 12, $framed), array_fill(0, 19, $band));
	$frame = pg_design_frame_of($trees, 38, $names);
	pg_assert_same(array(1, 2), design_frame_test_ids($frame['before']), 'the account bar and the header stand before the main');
	pg_assert_same(array(3), design_frame_test_ids($frame['after']), 'the footer after it, the band left out');
	pg_assert_same(array('Account bar', 'Header', 'Footer'), $frame['names'], 'the names as the components are called now');

	$frame = pg_design_frame_of($trees, 37, $names);
	pg_assert_same(array(4, 3), design_frame_test_ids($frame['after']), '19 of 37 is more than half');

	$frame = pg_design_frame_of($trees, 62, $names);
	pg_assert_same(array(), $frame['names'], '31 of 62 is not');
	pg_assert_same(null, pg_design_frame_tree($frame), 'a page of such a design starts blank');
	pg_assert_same(null, pg_design_frame_tree(pg_design_frame_of(array(), 0, $names)), 'so does one of a design without pages');
}

// Only a component at the top level counts, and only one that may.
function test_design_frame_top_level_only()
{
	$names = array(2 => 'Header');
	$inside = design_frame_test_page(array(array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => array(design_frame_test_ref(2)))));
	pg_assert_same(array(), pg_design_frame_of(array($inside), 1, $names)['names'], 'a component inside the main is the page\'s content');

	$page = design_frame_test_page(array(design_frame_test_ref(2), design_frame_test_ref(9), design_frame_test_main()));
	pg_assert_same(array('Header'), pg_design_frame_of(array($page), 1, $names)['names'], 'a system widget or a deleted component (not among the names) is left out');

	$twice = design_frame_test_page(array(design_frame_test_ref(2), design_frame_test_ref(2), design_frame_test_main()));
	$frame = pg_design_frame_of(array($twice, design_frame_test_page(array())), 2, $names);
	pg_assert_same(array(), $frame['names'], 'placed twice on one of two pages it is still on one page');
}

// The side and the order are those of most pages.
function test_design_frame_side_and_order()
{
	$names = array(1 => 'A', 2 => 'B', 3 => 'C');
	$section = array('type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array());
	$ab = design_frame_test_page(array(design_frame_test_ref(1), design_frame_test_ref(2), $section, design_frame_test_ref(3)));
	$ba = design_frame_test_page(array(design_frame_test_ref(2), design_frame_test_ref(1), $section, design_frame_test_ref(3)));
	$frame = pg_design_frame_of(array($ab, $ba, $ba), 3, $names);
	pg_assert_same(array(2, 1), design_frame_test_ids($frame['before']), 'the order most pages have');
	pg_assert_same(array(3), design_frame_test_ids($frame['after']), 'without a main element the first own part parts the sides');

	// A header section of the page itself before the main does not move the sides.
	$own = design_frame_test_page(array($section, design_frame_test_ref(1), design_frame_test_main(), design_frame_test_ref(3)));
	$frame = pg_design_frame_of(array($own), 1, $names);
	pg_assert_same(array(1), design_frame_test_ids($frame['before']), 'the main element parts them where there is one');

	$bare = design_frame_test_page(array(design_frame_test_ref(3)));
	$frame = pg_design_frame_of(array($bare, $bare, $ab), 3, $names);
	pg_assert_same(array(3), design_frame_test_ids($frame['after']), 'a page of shared components only says nothing about the side');
}

// A component comes as most pages place it, the page as most are.
function test_design_frame_props_and_class()
{
	$names = array(2 => 'Header');
	$dark = design_frame_test_page(array(design_frame_test_ref(2, array('variant' => 'dark', '_sketchId' => 'b1')), design_frame_test_main()), 'd-flex min-vh-100');
	$plain = design_frame_test_page(array(design_frame_test_ref(2), design_frame_test_main()));
	$tree = pg_design_frame_tree(pg_design_frame_of(array($plain, $dark, $dark), 3, $names));
	$ref = $tree['children'][0];
	pg_assert_same('dark', isset($ref['props']['variant']) ? $ref['props']['variant'] : '', 'the variant of most pages');
	pg_assert_same(false, isset($ref['props']['_sketchId']) || isset($ref['_id']), 'no sketch section and no editor id of another page');
	pg_assert_same('Header', $ref['props']['sharedName'], 'the name the component has now');
	pg_assert_same('d-flex min-vh-100', $tree['props']['cssClass'], 'the root\'s class of most pages');
	pg_assert_same('main', $tree['children'][1]['props']['tag'], 'an empty main follows');
	pg_assert_same(array(), $tree['children'][1]['children'], 'with nothing in it');
	pg_assert_same('', pg_design_frame_tree(pg_design_frame_of(array($plain, $dark), 2, $names))['props']['cssClass'], 'half of the pages is not most of them');
}

// A page made with content of its own gets the frame round that content.
function test_design_frame_around_a_made_page()
{
	$names = array(1 => 'Header', 2 => 'Footer');
	$frame = pg_design_frame_of(array(design_frame_test_page(array(design_frame_test_ref(1, array('variant' => 'slim')), design_frame_test_main(), design_frame_test_ref(2)), 'shop')), 1, $names);
	$kinds = function ($tree) {
		return array_map(function ($n) { return $n['type'] === 'shared_ref' ? $n['props']['sharedId'] : (isset($n['props']['tag']) ? $n['props']['tag'] : $n['type']); }, $tree['children']);
	};
	$row = array('type' => 'row', 'props' => array(), 'children' => array());

	// A form page: its widget alone, no main of its own.
	$tree = pg_design_frame_around($frame, array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array($row, design_frame_test_ref(9))));
	pg_assert_same(array(1, 'main', 2), $kinds($tree), 'the header and the footer round a main');
	pg_assert_same(array('container'), $kinds($tree['children'][1]), 'in a container, off the screen\'s edge');
	pg_assert_same(array('row', 9), $kinds($tree['children'][1]['children'][0]), 'which holds what the page had, in its order');
	pg_assert_same('slim', $tree['children'][0]['props']['variant'], 'the header as the design places it');
	pg_assert_same('shop', $tree['props']['cssClass'], 'the class most pages have');
	pg_assert_same('root', $tree['_id'], 'the root stays the root');

	// A page with a main keeps it: no main inside a main.
	$own = design_frame_test_page(array($row, design_frame_test_main(), $row), 'mine');
	$tree = pg_design_frame_around($frame, $own);
	pg_assert_same(array(1, 'row', 'main', 'row', 2), $kinds($tree), 'the frame goes round the parts the page has');
	pg_assert_same('mine', $tree['props']['cssClass'], 'its own class stays');

	// A component the page places already is not placed a second time.
	$tree = pg_design_frame_around($frame, design_frame_test_page(array(design_frame_test_ref(1), design_frame_test_main())));
	pg_assert_same(array(1, 'main', 2), $kinds($tree), 'one header, not two');
	$inside = design_frame_test_page(array(array('type' => 'container', 'props' => array(), 'children' => array(design_frame_test_ref(2)))));
	$tree = pg_design_frame_around($frame, $inside);
	pg_assert_same(array(1, 'main'), $kinds($tree), 'nor one that stands inside a section');
	pg_assert_same($inside['children'], $tree['children'][1]['children'], 'content with a container of its own gets no second one');
	$section = array('type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($row))));
	$tree = pg_design_frame_around($frame, design_frame_test_page(array($section)));
	pg_assert_same(array($section), $tree['children'][1]['children'], 'nor does a section that holds one');

	// A design whose pages share nothing changes nothing.
	$none = pg_design_frame_of(array(), 3, $names);
	pg_assert_same($own, pg_design_frame_around($none, $own), 'no frame, the page as it was made');
}

// The doors that write a page on the server with content of their own.
function test_design_frame_server_doors()
{
	// The Workspace assistant's new form and the collection's pages:
	// tests/collection_pages_frame_test.php.
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');
	pg_assert_true(preg_match('/pg_design_frame_around\(.*pg_designer_save_page\(/s', $src) === 1, 'a page an import writes is framed before it is saved');
}

// The designer's own rules, cut out of its source and run in Node.
function design_frame_test_node($code)
{
	$js = str_replace("\r", '', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$cut = '';

	foreach (array('_sdFrameMain', '_sdDropInMain', '_sdEmptyTarget', '_sdFrameTree', '_sdFrameAround', '_sdRefId', '_sdTopParts', '_sdMostOf', '_sdFrameOf', '_sdFrameBare', '_sdDesignFrame', '_sdFramePut', '_sdAiSiteAll') as $name) {
		$found = preg_match('/^    function ' . $name . '\([^\n]*\) \{(?:[^\n]*\}\n|\n.*?^    \}\n)/ms', $js, $m);
		pg_assert_same(1, $found, $name . '() is in the designer');
		$cut .= $found ? $m[0] : '';
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$tmp = tempnam(sys_get_temp_dir(), 'pgdf');
	file_put_contents($tmp, "var tree = null, out = {}, next = 1;\n"
		. "var _sharedCache = {}, _systemWidgetItems = [{ id: '88' }];\n"
		. "function gid() { return 'new_' + (next++); }\n"
		. "function cloneTree(t) { return JSON.parse(JSON.stringify(t)); }\n"
		. "function _sdTreeObjects(t) { return t; }\n"
		. "function _sdT(s) { return " . json_encode(lang('Main Content')) . "; }\n"
		. "function ref(id) { return { _id: 'r' + id, type: 'shared_ref', props: { sharedId: id, sharedName: 'c' + id }, children: [] }; }\n"
		. "function main(kids) { return { _id: 'm', type: 'semantic', props: { tag: 'main' }, children: kids || [] }; }\n"
		. "function page(kids) { return { _id: 'root', type: 'root', props: {}, children: kids }; }\n"
		. "function text(id) { return { _id: id, type: 'text', props: {}, children: [] }; }\n"
		. "function ids(list) { return list.map(function (n) { return (n.props && n.props.sharedId) || n.id || n._id; }); }\n"
		. $cut . $code . "\nsetTimeout(function () { console.log(JSON.stringify(out)); }, 0);");
	$out = array();
	exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	unlink($tmp);
	pg_assert_same(0, $status, 'Node ran: ' . implode("\n", $out));

	return json_decode(implode('', $out), true);
}

// A collection's own page, closed to visitors with its form alone, is no
// page that lacks the header; one that carries it counts as any other.
function test_design_frame_leaves_a_collections_bare_page_out()
{
	$names = array(1 => 'Header');
	$bare = design_frame_test_page(array(design_frame_test_ref(9)));
	pg_assert_true(_pg_design_frame_bare($bare, $names), 'its widget alone');
	pg_assert_true(_pg_design_frame_bare(null, $names), 'a page that cannot be read');
	pg_assert_same(false, _pg_design_frame_bare(design_frame_test_page(array(design_frame_test_ref(1), design_frame_test_ref(9))), $names), 'one that carries the header');

	$out = design_frame_test_node(
		"var _sharedCache = { 1: { name: 'Header' }, 9: { name: 'w', system_region_config: '{}' } }, _pages;\n"
		. "function _pgTreeOf(p) { return p.tree; }\n"
		. "function coll(kids, on) { return { page_id: 5, tree: page(kids), formSettings: { collection: on } }; }\n"
		. "function ask(key, pages) { _pages = pages; _sdDesignFrame(function (f) { out[key] = f ? ids(f.children)[0] : null; }); }\n"
		. "var home = { page_id: 4, tree: page([ref(1), main()]) };\n"
		. "ask('bare', [home, coll([ref(9)], '1')]);\n"
		. "ask('form', [home, coll([ref(9)], 0)]);\n"
		. "ask('carries', [coll([ref(1), ref(9)], 1)]);\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(1, $out['bare'], 'the first collection of a design with one page leaves the frame');
	pg_assert_same(null, $out['form'], 'a form that is no collection counts');
	pg_assert_same(1, $out['carries'], 'so does a collection\'s page with the header');
}

// A page with nothing but the design's parts round an empty main is empty.
function test_design_frame_designer_empty_page()
{
	$out = design_frame_test_node(
		"out.blank = _sdEmptyTarget(page([])).type;\n"
		. "out.framed = _sdEmptyTarget(page([ref(1), main(), ref(2)]))._id;\n"
		. "out.filled = _sdEmptyTarget(page([ref(1), main([text('t')]), ref(2)]));\n"
		. "out.own = _sdEmptyTarget(page([ref(1), main(), text('t')]));\n"
		. "out.onlyRefs = _sdEmptyTarget(page([ref(1), ref(2)]));\n"
		. "out.onlyMain = _sdEmptyTarget(page([main()]));\n"
		. "var t = _sdFrameTree(page([ref(1), main(), ref(2)]));\n"
		. "out.ids = t.children.map(function (n) { return n._id; });\n"
		. "out.none = [_sdFrameTree(null), _sdFrameTree(page([]))];\n");

	if ($out === null) {
		return;
	}

	pg_assert_same('root', $out['blank'], 'a page with nothing takes the first element itself');
	pg_assert_same('m', $out['framed'], 'a framed one takes it in its main');
	pg_assert_same(array(null, null, null, null), array($out['filled'], $out['own'], $out['onlyRefs'], $out['onlyMain']), 'any other page has content');
	pg_assert_same(array('new_1', 'new_2', 'new_3'), $out['ids'], 'each part gets an id no other tab has');
	pg_assert_same(array(null, null), $out['none'], 'no frame, no tree');
}

// A system widget is a shared component too, but it is the page's content:
// beside the empty main it ends the empty page (#22069).
function test_design_frame_designer_widget_is_content()
{
	$out = design_frame_test_node(
		"_sharedCache = { 1: { name: 'Header' }, 2: { name: 'Footer', system_region_config: '' }, 9: { name: 'w', system_region_config: '{}' } };\n"
		. "out.widget = _sdEmptyTarget(page([ref(1), ref(9), main(), ref(2)]));\n"
		. "out.alone = _sdEmptyTarget(page([ref(9), main()]));\n"
		. "out.framed = _sdEmptyTarget(page([ref(1), main(), ref(2)]))._id;\n"
		. "out.unread = _sdEmptyTarget(page([ref(1), main(), ref(5)]))._id;\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(null, null), array($out['widget'], $out['alone']), 'a page with a widget is not empty');
	pg_assert_same('m', $out['framed'], 'the design\'s parts alone are');
	pg_assert_same('m', $out['unread'], 'so is a part whose row was not read yet');
}

// What is dropped next to the empty main, 0 px high on the canvas, goes into
// it; a drop away from it and a part of the frame stay where they were put.
function test_design_frame_designer_drop_beside_the_empty_main()
{
	$out = design_frame_test_node(
		"function el(tag) { return { _id: tag, type: 'semantic', props: { tag: tag }, children: [] }; }\n"
		. "_sharedCache = { 3: { tree: el('footer') }, 4: { tree: page([el('section')]) }, 6: { tree: page([el('nav')]) }, 9: { system_region_config: '{}', tree: page([]) } };\n"
		. "function drop(at, after, n, kids) { tree = page(kids || [ref(1), main(), ref(2)]); var m = _sdDropInMain(tree, at === null ? null : { sibling: tree.children[at], after: after }, n); return m ? m._id : null; }\n"
		. "out.into = [drop(0, true, null), drop(2, false, null), drop(1, false, null), drop(1, true, el('section')), drop(null, false, el('section')), drop(0, true, ref(4)), drop(0, true, ref(9)), drop(0, true, ref(88))];\n"
		. "out.away = [drop(0, false, null), drop(2, true, el('section'))];\n"
		. "out.frame = [drop(0, true, el('nav')), drop(1, true, el('footer')), drop(1, true, ref(3)), drop(1, true, ref(6)), drop(1, true, ref(77)), drop(null, false, ref(3), [ref(1), main()])];\n"
		. "out.filled = drop(0, true, null, [ref(1), main([text('t')]), ref(2)]);\n"
		. "out.blank = drop(null, false, null, []);\n"
		. "tree = page([ref(1), main(), ref(2)]); out.other = _sdDropInMain(el('div'), null, null);\n"
		. "tree.children[1].props._locked = true; out.locked = _sdDropInMain(tree, null, null);\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array_fill(0, 8, 'm'), $out['into']);
	pg_assert_same(array(null, null), $out['away'], 'above the header and under the footer stay');
	pg_assert_same(array(null, null, null, null, null, null), $out['frame'], 'a header, a footer or a menu is not the page\'s content');
	pg_assert_same(array(null, null, null, null), array($out['filled'], $out['blank'], $out['other'], $out['locked']));
}

// The Blocks list's own parts, and the sketch's header and footer.
function test_design_frame_designer_top_parts()
{
	$out = design_frame_test_node(
		"var pages = [page([ref(1), ref(2), main(), ref(3)]), page([ref(1), ref(2), main(), ref(4), ref(3)]), page([text('x')]), null];\n"
		. "out.before = _sdTopParts(pages, 'before').map(function (o) { return [o.id, o.n]; });\n"
		. "out.after = _sdTopParts(pages, 'after').map(function (o) { return [o.id, o.n]; });\n"
		. "tree = page([ref(1), ref(2), main(), ref(3)]);\n"
		. "out.around = ids(_sdFrameAround([ref(2), text('a'), text('b')]));\n"
		. "tree = page([]);\n"
		. "out.blank = ids(_sdFrameAround([ref(2), text('a')]));\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(2, 2), array(1, 2)), $out['before'], 'of two on as many pages the one next to the content is first');
	pg_assert_same(array(array(3, 2), array(4, 1)), $out['after'], 'the one on more pages is first');
	pg_assert_same(array(1, 2, 'a', 'b', 3), $out['around'], 'a drawn header is not placed twice');
	pg_assert_same(array(2, 'a'), $out['blank'], 'a blank page adds nothing');
}

// The editor's own count, for the "+" of its page strip, says what the
// server's says for the design chooser.
function test_design_frame_designer_counts_as_the_server()
{
	$names = array(1 => 'Account bar', 2 => 'Header', 3 => 'Footer');
	$ref = 'design_frame_test_ref';
	$main = design_frame_test_main();
	$text = array('type' => 'text', 'props' => array(), 'children' => array());
	$framed = design_frame_test_page(array($ref(1), $ref(2), $main, $ref(3)), 'd-flex');
	$cases = array(
		'most pages'       => array($framed, $framed, design_frame_test_page(array($text))),
		'half is not more' => array($framed, design_frame_test_page(array($text))),
		'one page'         => array($framed),
		'no main'          => array(design_frame_test_page(array($ref(2), $text, $ref(3)))),
		'sides and order'  => array($framed, design_frame_test_page(array($ref(2), $ref(1), $main, $ref(3))), design_frame_test_page(array($ref(2), $main, $ref(1), $ref(3))), $framed),
		'most fields'      => array(
			design_frame_test_page(array($ref(2, array('variant' => 'dark', '_notes' => array('a'))), $main)),
			design_frame_test_page(array($ref(2, array('variant' => 'dark')), $main)),
			design_frame_test_page(array($ref(2), $main)),
		),
		'a system widget'  => array(design_frame_test_page(array($ref(9), $main))),
		'only components'  => array(design_frame_test_page(array($ref(2), $ref(3)))),
		'nothing shared'   => array(design_frame_test_page(array($main))),
		'no pages'         => array(),
	);
	$out = design_frame_test_node('var names = ' . json_encode($names) . ', cases = ' . json_encode($cases) . ";\n"
		. "Object.keys(cases).forEach(function (k) { out[k] = _sdFrameOf(cases[k], names); });\n"
		. "function bare(n) { delete n._id; (n.children || []).forEach(bare); }\n"
		. "Object.keys(out).forEach(function (k) { if (out[k]) { bare(out[k]); out[k].props.cssClass = out[k].props.cssClass || ''; } });\n");

	if ($out === null) {
		return;
	}

	foreach ($cases as $case => $trees) {
		$server = json_decode(json_encode(pg_design_frame_tree(pg_design_frame_of($trees, count($trees), $names))), true);
		pg_assert_same($server, $out[$case], $case);
	}

	pg_assert_same(4, count($out['most pages']['children']), 'a design with a frame gives one');
	pg_assert_same(null, $out['nothing shared'], 'a design without one gives a blank page');
}

// A page Pinegrap AI adds gets the frame as the server gives it to a page it
// makes, whichever page is open.
function test_design_frame_designer_puts_it_as_the_server()
{
	$ref = 'design_frame_test_ref';
	$main = design_frame_test_main();
	$frame = pg_design_frame_of(array(design_frame_test_page(array($ref(1, array('variant' => 'slim')), $ref(2), $main, $ref(3)), 'shop')), 1, array(1 => 'Bar', 2 => 'Header', 3 => 'Footer'));
	$within = array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => array($ref(2)));
	$cases = array(
		'a plain page'          => design_frame_test_page(array($main)),
		'a class of its own'    => design_frame_test_page(array($main), 'mine'),
		'a header already'      => design_frame_test_page(array($ref(2), $main)),
		'one inside its main'   => design_frame_test_page(array($within)),
	);
	$out = design_frame_test_node('var frame = ' . json_encode(pg_design_frame_tree($frame)) . ', cases = ' . json_encode($cases) . ";\n"
		. "Object.keys(cases).forEach(function (k) { out[k] = _sdFramePut(frame, cases[k]); });\n"
		. "out.none = _sdFramePut(null, page([main()]));\n"
		. "var a = _sdFramePut(frame, page([main()])), b = _sdFramePut(frame, page([main()]));\n"
		. "out.shared = a.children[0]._id === b.children[0]._id;\n");

	if ($out === null) {
		return;
	}

	foreach ($cases as $case => $tree) {
		$server = json_decode(json_encode(pg_design_frame_around($frame, $tree)), true);
		pg_assert_same(json_encode(design_frame_test_bare($server)), json_encode(design_frame_test_bare($out[$case])), $case);
	}

	pg_assert_same(1, count($out['none']['children']), 'no frame, the page as it came');
	pg_assert_same(false, $out['shared'], 'two pages never share an element id');
}

// A tree without its ids, an empty class as one that is not there.
function design_frame_test_bare($node)
{
	unset($node['_id']);
	if (isset($node['props']['cssClass']) && $node['props']['cssClass'] === '') unset($node['props']['cssClass']);
	ksort($node);
	if (isset($node['props'])) ksort($node['props']);
	$node['children'] = array_map('design_frame_test_bare', isset($node['children']) ? $node['children'] : array());
	return $node;
}

function test_design_frame_designer_ai_pages()
{
	// The design's three pages carry a header and a footer, one of them a
	// newsletter widget too; an added page is a main, an e-mail page its own.
	$out = design_frame_test_node(
		"var _pages, _activeKey, _sdSiteKitParts = null, asked = [], applied;\n"
		. "var _sharedCache = { 1: { name: 'Header' }, 2: { name: 'Footer' }, 7: { name: 'News', system_region_config: '{}' } };\n"
		. "function _pgTreeOf(p) { return p.key === _activeKey ? tree : p.tree; }\n"
		. "function _pgActivePage() { return _pages[0]; }\n"
		. "function _sdSketchRef(id, name) { return ref(id); }\n"
		. "function prefetchShared(missing, cb) { asked = missing; missing.forEach(function (id) { _sharedCache[id] = { name: 'c' + id }; }); cb(); }\n"
		. "function sdToast() {} function esc(s) { return s; }\n"
		. "function _pgApiPost(a, d) { return Promise.resolve({ status: 'success', email_pages: ['mail'], pages: [{ key: d.add.kind, tree: page([main([text('t')])]) }, { key: 'mail', tree: page([text('mail')]) }] }); }\n"
		. "function _pgTemplateApply(res, opts) { res.pages.forEach(function (sp) { applied.push([sp.key, ids(opts.frame(sp.tree, sp).children)]); }); }\n"
		. "function run(name, open, pages) { tree = open; _activeKey = 'a'; applied = [];\n"
		. "  _pages = [{ key: 'a', page_id: 5, tree: null }].concat(pages.map(function (t, i) { return { key: 'p' + i, page_id: i === 0 ? 0 : 10 + i, tree: t }; }));\n"
		. "  var mine = applied;\n"
		. "  return _sdAiSiteAll([{ add: { kind: 'page' } }, { add: { kind: 'form' } }]).then(function (missed) { out[name] = { missed: missed, pages: mine }; }); }\n"
		. "var framed = function () { return page([ref(1), main([text('x')]), ref(2)]); };\n"
		. "run('framed', page([ref(1), main([text('x')]), ref(7), ref(2)]), [framed(), framed()])\n"
		. "  .then(function () { return run('empty', page([]), [framed(), framed()]); })\n"
		. "  .then(function () { return run('differ', page([ref(1), main([text('x')]), ref(2)]), [page([text('y')]), page([text('z')])]); })\n"
		. "  .then(function () { return run('unread', page([ref(8), main([text('x')])]), [page([ref(8), main([text('y')])])]); })\n"
		. "  .then(function () { out.asked = asked; });\n");

	if ($out === null) {
		return;
	}

	$pages = function ($around) {
		return array(array('page', $around), array('mail', array('mail')), array('form', $around), array('mail', array('mail')));
	};
	pg_assert_same(array('missed' => 0, 'pages' => $pages(array(1, 'm', 2))), $out['framed'], 'the header and the footer once, not the open page\'s own widget');
	pg_assert_same(array('missed' => 0, 'pages' => $pages(array(1, 'm', 2))), $out['empty'], 'an empty page open gives the same');
	pg_assert_same(array('missed' => 0, 'pages' => $pages(array('m'))), $out['differ'], 'pages that differ give no frame, whatever the open one carries');
	pg_assert_same(array('missed' => 0, 'pages' => $pages(array(8, 'm'))), $out['unread'], 'a component not read yet is asked for');
	pg_assert_same(array(8), $out['asked']);
}

// The assistant is told, so that it adds no second header.
function test_design_frame_assistant_is_told()
{
	$said = array();
	foreach (pg_design_ai_site_add_tools() as $tool) $said[$tool['function']['name']] = $tool['function']['description'];
	foreach (array('add_page', 'add_form') as $name) {
		pg_assert_true(strpos($said[$name], 'the header and footer most of the design\'s pages carry') !== false, $name);
	}
}

// Both doors of the "+" ask for the frame.
function test_design_frame_designer_plus_asks_for_it()
{
	$js = str_replace("\r", '', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$ask = '_sdDesignFrame(function (frame) { _pgTabsAddNew({ frame: frame }); });';
	pg_assert_same(2, substr_count($js, $ask), 'the strip\'s New Page and the Pages window\'s Add Page');
	pg_assert_same(0, substr_count($js, '_pgTabsAddNew();'), 'no door left that starts blank by itself');
}
