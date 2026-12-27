<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Prototype view's hotspot collector (assets/js/pg_proto_hotspots.js,
 * window.PGProtoHotspots): which nodes of a tree are hotspots, shared
 * components once with the tabs placing them, the map read's request, and
 * each hotspot's mark through the resolver's twin. The links of a piece of
 * markup are the hrefs pg_proto_html_hrefs() reads. Runs in Node; skipped
 * where Node cannot run.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');

// Runs `$code` in Node with window.PGGraphCanvas, window.PGLinkResolve and
// window.PGProtoHotspots loaded (as H and R); its `out` comes back decoded. Null when Node cannot run.
function proto_hotspots_test_node($code)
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

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_graph_canvas.js') . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_link_resolve.js') . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_proto_hotspots.js') . "\n"
		. "var R = window.PGLinkResolve, H = window.PGProtoHotspots, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgproto');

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

function proto_hotspots_test_js($value)
{
	return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// A page of every link kind the designer writes, and of the ones it skips.
function proto_hotspots_test_tree()
{
	return array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'n1', 'type' => 'semantic', 'props' => array('tag' => 'nav'), 'children' => array(
			array('_id' => 'n2', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'About <b>us</b>', 'href' => '/about'), 'children' => array()),
			array('_id' => 'n3', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Shop', '_attrs' => array(array('name' => 'href', 'value' => '/shop'))), 'children' => array()),
			array('_id' => 'n4', 'type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '/blog', '_attrs' => array(array('name' => 'href', 'value' => '/ignored'))), 'children' => array()),
			array('_id' => 'n5', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Menu', '_attrs' => array(array('name' => 'href', 'value' => '#'), array('name' => 'data-bs-toggle', 'value' => 'dropdown'))), 'children' => array()),
			array('_id' => 'n6', 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Toggle', 'href' => '#nav', '_attrs' => array(array('name' => 'data-bs-toggle', 'value' => 'collapse'))), 'children' => array()),
		)),
		array('_id' => 'n7', 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Buy', 'href' => 'mailto:a@example.com'), 'children' => array()),
		array('_id' => 'n8', 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Send', 'btnElement' => 'button', 'href' => '/x'), 'children' => array()),
		array('_id' => 'n9', 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'See <a href="/terms">terms</a> and <a href=\'#top\' data-bs-toggle="tab">tab</a> or <a href=/draft-page target=_blank>draft</a>'), 'children' => array()),
		array('_id' => 'n10', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Bound', 'href' => '/x', '_bindings' => array('href' => '__page_link')), 'children' => array()),
		array('_id' => 'n11', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Empty', 'href' => ''), 'children' => array()),
		array('_id' => 'n12', 'type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array()),
		array('_id' => 'n13', 'type' => 'region', 'props' => array('regionType' => 'menu', 'regionName' => 'Top'), 'children' => array()),
		array('_id' => 'n14', 'type' => 'region', 'props' => array('regionType' => 'common', 'regionName' => 'Footer'), 'children' => array()),
		array('_id' => 'n15', 'type' => 'region', 'props' => array('regionType' => 'dynamic', 'regionName' => 'Calc'), 'children' => array()),
		array('_id' => 'n16', 'type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!-- <a href="/c"> --><script>var a = "<a href=/s>";</script><a href="/x?a=1&amp;b=2">X</a>'), 'children' => array()),
		array('_id' => 'n17', 'type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array()),
	));
}

// Which nodes are hotspots, from where their href is read, in document
// order; toggles, a <button> and region kinds without links are not (a
// link kept by page id with no page is its typed href); shared components, menus and regions are listed once.
function test_proto_hotspots_collect_a_tree()
{
	$result = proto_hotspots_test_node('out = H.collect(' . proto_hotspots_test_js(proto_hotspots_test_tree()) . ');');

	if ($result === null) {
		return;
	}

	$spots = array();

	foreach ($result['hotspots'] as $spot) {
		$spots[] = isset($spot['href'])
			? array($spot['nodeId'], $spot['source'], $spot['href'], $spot['label'], $spot['index'])
			: array($spot['nodeId'], $spot['source'], $spot['name']);
	}

	pg_assert_same(array(
		array('n2', 'href', '/about', 'About us', 0),
		array('n3', 'attrs', '/shop', 'Shop', 0),
		array('n4', 'href', '/blog', '', 0),
		array('n7', 'btn', 'mailto:a@example.com', 'Buy', 0),
		array('n9', 'text', '/terms', 'terms', 0),
		array('n9', 'text', '/draft-page', 'draft', 2),
		array('n10', 'href', '/x', 'Bound', 0),
		array('n11', 'href', '#', 'Empty', 0),
		array('n13', 'menu', 'Top'),
		array('n14', 'region', 'Footer'),
		array('n16', 'text', '/x?a=1&b=2', 'X', 0),
	), $spots, 'the hotspots of the tree');
	pg_assert_same('_blank', $result['hotspots'][5]['target'], 'a text link keeps its target');
	pg_assert_same(array(5), $result['shared'], 'a shared component once');
	pg_assert_same(array('Top'), $result['menus'], 'the menus');
	pg_assert_same(array('Footer'), $result['regions'], 'the regions');
}

// The links of markup carry the hrefs pg_proto_html_hrefs() reads.
function test_proto_hotspots_html_links_as_the_server_reads()
{
	$samples = array(
		'<a href="/a">A</a> <A HREF=\'/b\'>B</A> <a href=/c?x=1>C</a>',
		'<a title="x > y" href="/d">D</a><a data-x=\'<a href="/no">\' href="/e">E</a>',
		'<!-- <a href="/no"> --><a href="/f">F</a><style>a[href="/no"]{}</style><textarea><a href="/no"></textarea>',
		'<a name="x">no href</a><a href>empty</a><a href="">blank</a><a href="/g&amp;h&#47;i&#x2F;j">G</a>',
		'<a\nhref = "/k"\n>K</a><a href="/l" href="/m">L</a><p><a href=\'#top\'>top</a></p>',
		'<a href="/unclosed',
	);
	$expected = array();

	foreach ($samples as $html) {
		$expected[] = pg_proto_html_hrefs($html);
	}

	$result = proto_hotspots_test_node('out = ' . proto_hotspots_test_js($samples) . '.map(function (html) { return H.htmlLinks(html).map(function (l) { return l.href; }); });');

	if ($result === null) {
		return;
	}

	foreach ($samples as $i => $html) {
		pg_assert_same($expected[$i], $result[$i], 'the same hrefs in ' . json_encode($html));
	}
}

// Every tab once, a shared component once with the number of tabs placing
// it (through another shared component too), one not fetched yet marked
// so; the request names every href, menu and region once.
function test_proto_hotspots_design_frames_and_request()
{
	$pages = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => proto_hotspots_test_tree()),
		array('key' => 'p2', 'page_id' => 2, 'page_name' => 'about', 'tree' => array('_id' => 'r', 'type' => 'root', 'children' => array(
			array('_id' => 'a1', 'type' => 'shared_ref', 'props' => array('sharedId' => 6), 'children' => array()),
			array('_id' => 'a2', 'type' => 'shared_ref', 'props' => array('sharedId' => 9), 'children' => array()),
		))),
		array('key' => 'new1', 'page_id' => 0, 'page_name' => '', 'tree' => array('_id' => 'r', 'type' => 'root', 'children' => array(
			array('_id' => 'b1', 'type' => 'content', 'props' => array('contentType' => 'link', 'href' => '/about'), 'children' => array()),
		))),
	);
	$shared = array(
		5 => array('name' => 'Header', 'tree' => array('_id' => 's5', 'type' => 'root', 'children' => array(
			array('_id' => 'h1', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Home', 'href' => '/'), 'children' => array()),
		))),
		6 => array('name' => 'Frame', 'tree' => array('_id' => 's6', 'type' => 'root', 'children' => array(
			array('_id' => 'f1', 'type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array()),
			array('_id' => 'f2', 'type' => 'shared_ref', 'props' => array('sharedId' => 6), 'children' => array()),
		))),
		9 => array('name' => 'Later', 'tree' => null),
	);
	$result = proto_hotspots_test_node('out = H.design(' . proto_hotspots_test_js($pages) . ', ' . proto_hotspots_test_js($shared) . ');');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('p1', 'p2', 'new1'), array_column($result['pages'], 'key'), 'every tab once');
	pg_assert_same(array(5, 6, 9), array_column($result['shared'], 'id'), 'every shared component once');
	pg_assert_same(array(2, 1, 1), array_column($result['shared'], 'pages'), 'the tabs placing each');
	pg_assert_same(array(true, true, false), array_column($result['shared'], 'loaded'), 'one not fetched yet');
	pg_assert_same('/', $result['shared'][0]['hotspots'][0]['href'], 'a shared component holds its own links');
	pg_assert_same(array('/about', '/shop', '/blog', 'mailto:a@example.com', '/terms', '/draft-page', '/x', '#', '/x?a=1&b=2', '/'), $result['request']['hrefs'], 'each href once');
	pg_assert_same(array('Top'), $result['request']['menus'], 'the menus asked');
	pg_assert_same(array('Footer'), $result['request']['regions'], 'the regions asked');
}

// The map read's answer as pg_proto_map() gives it.
function proto_hotspots_test_read()
{
	$maps = array(
		'pages' => array(
			'home' => array('id' => 1, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1),
			'about' => array('id' => 2, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1),
			'shop' => array('id' => 3, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1),
			'draft-page' => array('id' => 4, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 7),
			'old' => array('id' => 5, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 9),
		),
		'files' => array(), 'short_links' => array(), 'products' => array(), 'product_groups' => array(),
		'home_page_id' => 1,
	);

	return array(
		'env' => array('host' => 'example.com', 'path' => '/', 'software_directory' => 'pinegrap'),
		'maps' => pg_link_maps_fold($maps),
		'form_names' => new stdClass(),
		'hidden' => array('Secret'),
		'draft_folder' => 7,
		'bin_folders' => array(9),
		'menus' => array(
			'Top' => array(
				array('id' => 11, 'parent' => 0, 'name' => 'Home', 'href' => '/home', 'target' => '', 'page_id' => 1, 'hidden' => false),
				array('id' => 12, 'parent' => 11, 'name' => 'Private', 'href' => '', 'target' => '', 'page_id' => 0, 'hidden' => true),
			),
			'Gone' => null,
		),
		'regions' => array('Footer' => array('kind' => 'common', 'hrefs' => array('tel:+90', '/old'))),
	);
}

// Each href's mark: a tab by its page id, an unsaved tab by name, a site
// page, a draft, a binned or unknown page broken, a hidden page hidden,
// external, contact and anchor.
function test_proto_hotspots_mark_each_href()
{
	$tabs = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home'),
		array('key' => 'new1', 'page_id' => 0, 'page_name' => 'contact-us'),
	);
	$hrefs = array('/', '/home', '/Contact-Us', '/about', '/draft-page', '/old', '/nothing', '/secret', 'https://other.org/', 'mailto:a@b.c', 'tel:1', '#top', '');
	$result = proto_hotspots_test_node('var read = ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', tabs = ' . proto_hotspots_test_js($tabs) . ';'
		. 'out = ' . proto_hotspots_test_js($hrefs) . '.map(function (h) { var m = H.markHref(h, read, tabs); return [m.mark, m.draft, m.tab, m.pageId]; });');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('tab', false, 'p1', 1),
		array('tab', false, 'p1', 1),
		array('tab', false, 'new1', 0),
		array('page', false, '', 2),
		array('page', true, '', 4),
		array('broken', false, '', 5),
		array('broken', false, '', 0),
		array('hidden', false, '', 0),
		array('external', false, '', 0),
		array('contact', false, '', 0),
		array('contact', false, '', 0),
		array('anchor', false, '', 0),
		array('broken', false, '', 0),
	), $result, 'the mark of each href');
}

// mark() marks every frame's hotspots and expands a menu or region into its
// links; a hidden menu item keeps no address; a name the read does not
// know gets null.
function test_proto_hotspots_mark_a_design()
{
	$pages = array(array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => array('_id' => 'r', 'type' => 'root', 'children' => array(
		array('_id' => 'm', 'type' => 'region', 'props' => array('regionType' => 'menu', 'regionName' => 'Top'), 'children' => array()),
		array('_id' => 'g', 'type' => 'region', 'props' => array('regionType' => 'menu_sequence', 'regionName' => 'Gone'), 'children' => array()),
		array('_id' => 'f', 'type' => 'region', 'props' => array('regionType' => 'designer', 'regionName' => 'Footer'), 'children' => array()),
		array('_id' => 'l', 'type' => 'content', 'props' => array('contentType' => 'link', 'href' => '/draft-page'), 'children' => array()),
	))));
	$result = proto_hotspots_test_node('var read = ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ';'
		. 'var d = H.design(' . proto_hotspots_test_js($pages) . ', {});'
		. 'var m = H.mark(d, read, [{ key: "p1", page_id: 1, page_name: "home" }]);'
		. 'out = { marked: m.pages[0].hotspots, untouched: d.pages[0].hotspots[3].mark === undefined };');

	if ($result === null) {
		return;
	}

	$spots = $result['marked'];

	pg_assert_same(array(array('tab', 'Home', 11, 0), array('hidden', 'Private', 12, 11)), array_map(function ($l) {
		return array($l['mark'], $l['label'], $l['menuItemId'], $l['parent']);
	}, $spots[0]['links']), 'a menu expanded into its marked items');
	pg_assert_same('', $spots[0]['links'][1]['href'], 'a hidden item keeps no address');
	pg_assert_same(null, $spots[1]['links'], 'a menu the read does not know');
	pg_assert_same(array('contact', 'broken'), array_column($spots[2]['links'], 'mark'), 'a region expanded into its links');
	pg_assert_same(array('page', true), array($spots[3]['mark'], $spots[3]['draft']), 'a draft link');
	pg_assert_true($result['untouched'], 'the design handed in is not changed');
}

// layout(): frames as tall as their rows, the shared ones in a column left
// of the pages, a menu expanded into rows, an unknown menu one broken row,
// one chip per mark and href in a column right of them grouped by mark, an
// arrow from each row to its tab frame or chip, saved positions kept.
function test_proto_hotspots_layout()
{
	$marked = array(
		'pages' => array(
			array('key' => 'p1', 'name' => 'home', 'hotspots' => array(
				array('nodeId' => 'a', 'source' => 'href', 'href' => '/about', 'label' => 'About', 'mark' => 'tab', 'tab' => 'p2', 'draft' => false),
				array('nodeId' => 'b', 'source' => 'btn', 'href' => 'https://x.org/', 'label' => '', 'mark' => 'external', 'tab' => '', 'draft' => false),
				array('nodeId' => 'm', 'source' => 'menu', 'name' => 'Top', 'links' => array(
					array('href' => '/home', 'label' => 'Home', 'mark' => 'tab', 'tab' => 'p1'),
					array('href' => '', 'label' => 'Private', 'mark' => 'hidden', 'tab' => ''),
				)),
				array('nodeId' => 'g', 'source' => 'menu', 'name' => 'Gone', 'links' => null),
			)),
			array('key' => 'p2', 'name' => 'about', 'hotspots' => array()),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 2, 'loaded' => true, 'hotspots' => array(
				array('nodeId' => 'h', 'source' => 'href', 'href' => 'https://x.org/', 'label' => 'X', 'mark' => 'external', 'tab' => '', 'draft' => false),
				array('nodeId' => 'i', 'source' => 'href', 'href' => '/old', 'label' => 'Old', 'mark' => 'broken', 'tab' => '', 'draft' => false),
				array('nodeId' => 'j', 'source' => 'text', 'href' => '#top', 'label' => 'Top', 'mark' => 'anchor', 'tab' => '', 'draft' => false),
			)),
		),
	);
	$result = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', { "s:5": { x: 10, y: 900 }, "c:0": { x: "bad" } });'
		. 'out = { frames: l.frames.map(function (f) { return [f.id, f.x, f.y, f.h, f.rows.map(function (r) { return r.port + " " + r.label + " " + r.mark; })]; }),'
		. ' chips: l.chips.map(function (c) { return [c.id, c.mark, c.href, c.x, c.y]; }), edges: l.edges.map(function (e) { return e.id + ">" + e.to; }) };');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('p:p1', 408, 0, 44 + 30 + 10, array('h0 About tab', 'h1 https://x.org/ external', 'h2 Home tab', 'h3 Private hidden', 'h4 Gone broken')),
		array('p:p2', 752, 0, 44 + 30 + 10, array()),
		array('s:5', 10, 900, 44 + 30 + 10, array('h0 X external', 'h1 Old broken', 'h2 Top anchor')),
	), $result['frames'], 'the frames, their rows and places; the rows take no room (the list carries them)');
	pg_assert_same(array(
		array('c:2', 'anchor', '#top', 1160, 0),
		array('c:0', 'external', 'https://x.org/', 1160, 48),
		array('c:1', 'broken', '/old', 1160, 96),
	), $result['chips'], 'one chip per mark and href, grouped by mark; a bad saved place ignored');
	pg_assert_same(array('p:p1|h0>p:p2', 'p:p1|h1>c:0', 'p:p1|h2>p:p1', 's:5|h0>c:0', 's:5|h1>c:1', 's:5|h2>c:2'), $result['edges'], 'an arrow per row that leads somewhere');

	// With the view's labels: a heading over each side column.
	$labelled = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', {}, { shared: "Shared parts", outside: "Outside this design" });'
		. 'out = { at: ["p:p1", "s:5", "c:2", "c:0", "c:1"].map(function (id) { var f = l.frames.concat(l.chips).filter(function (i) { return i.id === id; })[0]; return [f.x, f.y]; }), headings: l.headings, start: l.start };');

	pg_assert_same(array(array(408, 0), array(0, 40), array(1160, 40), array(1160, 88), array(1160, 136)), $labelled['at'], 'shared frames left under their heading, chips right under theirs');
	pg_assert_same(array(
		array('id' => 'shared', 'label' => 'Shared parts', 'x' => 0, 'y' => 0, 'w' => 248, 'kind' => 'side'),
		array('id' => 'outside', 'label' => 'Outside this design', 'x' => 1160, 'y' => 0, 'w' => 200, 'kind' => 'side'),
	), $labelled['headings'], 'the side columns\' headings');
	pg_assert_same('p:p1', $labelled['start'], 'the first tab is the start');
}

// The arrangement of a large design: forty pages in three sections (two
// tab groups and the pages in none) give eight a row in three bands, each
// band headed; inside a band the flow from the first tab, breadth-first,
// the strip's order between equals, unreached pages last; the start frame
// is marked; a saved place wins.
function test_proto_hotspots_layout_arranges_sections_in_flow_order()
{
	$pages = array();

	for ($i = 1; $i <= 40; $i++) {
		$pages[] = array('key' => 't' . $i, 'name' => 'page' . $i, 'hotspots' => array());
	}

	$link = function ($to) {
		return array('nodeId' => 'n' . $to, 'source' => 'href', 'href' => '/page' . $to, 'label' => 'Go', 'mark' => 'tab', 'tab' => 't' . $to, 'draft' => false);
	};
	$pages[0]['hotspots'] = array($link(5), $link(30), $link(1));
	// The start has a tree: its frame, the picture's height, is the tallest.
	$pages[0]['sketch'] = array();
	$pages[4]['hotspots'] = array($link(2));
	$sections = array(
		array('id' => 'g1', 'label' => 'Shop', 'keys' => array_map(function ($i) { return 't' . $i; }, range(1, 20))),
		array('id' => 'g2', 'label' => 'Blog', 'keys' => array_map(function ($i) { return 't' . $i; }, range(21, 32))),
	);
	$result = proto_hotspots_test_node('var d = ' . proto_hotspots_test_js(array('pages' => $pages, 'shared' => array())) . ';'
		. ' var opts = { sections: ' . proto_hotspots_test_js($sections) . ', rest: "Pages" };'
		. ' var l = H.layout(d, { "p:t40": { x: 5, y: 6 } }, opts);'
		. ' var at = {}; l.frames.forEach(function (f) { at[f.id.substr(2)] = [f.x, f.y]; });'
		. ' out = { at: at, headings: l.headings.map(function (h) { return [h.id, h.label, h.x, h.y, h.w]; }), start: l.frames.filter(function (f) { return f.start; }).map(function (f) { return f.id; }),'
		. ' again: JSON.stringify(H.layout(d, {}, opts)) === JSON.stringify(H.layout(d, {}, opts)), plain: H.layout(d, {}).headings.length };');

	if ($result === null) {
		return;
	}

	$at = $result['at'];
	pg_assert_same(array(0, 40), $at['t1'], 'the start first');
	pg_assert_same(array(array(344, 40), array(688, 40), array(1032, 40)), array($at['t5'], $at['t2'], $at['t3']), 'then the flow, then the unreached in the strip\'s order');
	pg_assert_same(array(array(0, 488), array(0, 668)), array($at['t9'], $at['t17']), 'eight a row, a row as high as its tallest frame');
	pg_assert_same(array(array(0, 888), array(344, 888), array(344, 1068)), array($at['t30'], $at['t21'], $at['t29']), 'a page reached from the start leads its own band');
	pg_assert_same(array(0, 1288), $at['t33'], 'the pages in no group last');
	pg_assert_same(array(5, 6), $at['t40'], 'a saved place wins');
	pg_assert_same(array(array('g1', 'Shop', 0, 0, 2656), array('g2', 'Blog', 0, 848, 2656), array('pages', 'Pages', 0, 1248, 2656)), $result['headings'], 'a heading for each band');
	pg_assert_same(array('p:t1'), $result['start'], 'only the first tab is the start');
	pg_assert_true($result['again'], 'the same answer for the same design');
	pg_assert_same(0, $result['plain'], 'without sections one band and no heading');

	// A first tab in no group: the pages in none lead, the start in the
	// grid's first cell; the groups follow in the strip's order.
	$lead = proto_hotspots_test_node('var d = { pages: ["home", "a1", "a2", "about"].map(function (k) { return { key: k, name: k, hotspots: [] }; }), shared: [] };'
		. ' var l = H.layout(d, {}, { sections: [{ id: "g", label: "Group", keys: ["a1", "a2"] }], rest: "Pages" });'
		. ' out = { at: l.frames.map(function (f) { return [f.id, f.x, f.y]; }), headings: l.headings.map(function (h) { return [h.id, h.y]; }) };');
	pg_assert_same(array(array('p:home', 0, 40), array('p:a1', 0, 260), array('p:a2', 344, 260), array('p:about', 344, 40)), $lead['at'], 'the start\'s band first, the start in its first cell');
	pg_assert_same(array(array('pages', 0), array('g', 220)), $lead['headings'], '"Pages" first, then the group');
}

// Many shared parts: fifty shared frames beside forty pages wrap
// into columns no taller than the grid, at least four frames each, under
// one heading; at 1440 that design then fits whole; one too large for the
// smallest zoom fits to the start frame's corner (its band's heading
// included), a small one to the middle;
// the view hands the corner to the core.
function test_proto_hotspots_many_shared_parts()
{
	$result = proto_hotspots_test_node(<<<'JS'
var pages = [], shared = [];
for (var i = 1; i <= 40; i++) { pages.push({ key: 't' + i, name: 'page' + i, sketch: [], hotspots: [] }); }
for (var j = 1; j <= 50; j++) { shared.push({ id: j, name: 'Part ' + j, pages: 2, loaded: true, hotspots: [] }); }
var l = H.layout({ pages: pages, shared: shared }, {}, { shared: 'Shared parts', sections: [{ id: 'g', label: 'Shop', keys: ['t1', 't2'] }], rest: 'Pages' });
var parts = l.frames.filter(function (f) { return f.kind === 'shared'; });
var tabs = l.frames.filter(function (f) { return f.kind === 'page'; });
var xs = {};
parts.forEach(function (f) { xs[f.x] = (xs[f.x] || 0) + 1; });
var gridBottom = Math.max.apply(null, tabs.map(function (f) { return f.y + f.h; }));
var partsBottom = Math.max.apply(null, parts.map(function (f) { return f.y + f.h; }));
function fitOn(layout, width) {
    var state = { view: { x: 0, y: 0, k: 1 } };
    function Box() { this.style = {}; }
    var ui = { viewport: new Box(), layer: new Box(), zoomLabel: new Box() };
    ui.viewport.getBoundingClientRect = function () { return { left: 0, top: 0, width: width, height: 700 }; };
    var view = window.PGGraphCanvas.viewport({
        ui: ui,
        view: function (next) { if (next) { state.view = next; } return state.view; },
        items: function () { return layout.frames.concat(layout.chips); },
        size: function (item) { return { w: item.w, h: item.h }; },
        zoomMin: 0.1,
        start: function () { return H.fitStart(layout); }
    });
    view.fit();
    return [Math.round(state.view.x * 10) / 10, Math.round(state.view.y * 10) / 10, state.view.k];
}
var small = H.layout({ pages: pages.slice(0, 2), shared: [] }, {}, {});
out = {
    columns: Object.keys(xs).map(Number).sort(function (a, b) { return a - b; }).map(function (x) { return xs[x]; }),
    below: partsBottom > gridBottom,
    heading: l.headings.filter(function (h) { return h.id === 'shared'; })[0].w,
    start: l.frames.filter(function (f) { return f.start; }).map(function (f) { return [f.id, f.x, f.y]; })[0],
    corner: H.fitStart(l),
    none: H.fitStart({ frames: [], headings: [] }),
    wide: fitOn(l, 1440),
    phone: fitOn(l, 390),
    small: fitOn(small, 1440)
};
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(count($result['columns']) > 1, 'fifty shared frames go on in further columns');
	pg_assert_true(min($result['columns']) >= 4, 'at least four frames a column');
	pg_assert_false($result['below'], 'no shared frame below the page grid');
	pg_assert_same(count($result['columns']) * 248 + (count($result['columns']) - 1) * 96, $result['heading'], 'one heading over every column');
	$start = $result['start'];
	pg_assert_same(array('x' => $start[1], 'y' => $start[2] - 40), $result['corner'], 'the corner is the start frame\'s, with its band\'s heading');
	pg_assert_same(null, $result['none'], 'no start frame, no corner');
	pg_assert_true($result['wide'][2] > 0.1, 'at 1440 the wrapped design fits whole');
	pg_assert_same(array((int) round(48 - $start[1] * 0.1), (int) round(48 - ($start[2] - 40) * 0.1), 0.1), $result['phone'], 'at 390 too large: the corner 48 px in at 10%');
	pg_assert_same(1.25, $result['small'][2], 'a small design fits as before');
	pg_assert_true($result['small'][0] > 48, 'and stands in the middle');
}

// The list beside the canvas and the problems, from the
// marked design: the selected page's links out with their targets, a
// broken one with why; the links into it, a shared part's said so; the
// shared parts on the page, nested ones too; nothing selected and a chip
// give none; every broken link of the design and each frame's count.
function test_proto_hotspots_list_and_problems()
{
	$tab = function ($node, $label, $key) {
		return array('nodeId' => $node, 'source' => 'href', 'href' => '/' . $key, 'label' => $label, 'mark' => 'tab', 'tab' => $key, 'draft' => false);
	};
	$marked = array(
		'pages' => array(
			array('key' => 'p1', 'name' => 'home', 'shared' => array(5), 'hotspots' => array(
				$tab('a', 'About', 'p2'),
				array('nodeId' => 'b', 'source' => 'btn', 'href' => 'https://x.org/', 'label' => '', 'mark' => 'external', 'tab' => '', 'draft' => false),
				array('nodeId' => 'm', 'source' => 'menu', 'name' => 'Top', 'links' => array(
					array('href' => '/home', 'label' => 'Home', 'mark' => 'tab', 'tab' => 'p1'),
				)),
				array('nodeId' => 'g', 'source' => 'menu', 'name' => 'Gone', 'links' => null),
			)),
			array('key' => 'p2', 'name' => 'about', 'shared' => array(5), 'hotspots' => array()),
			array('key' => 'p3', 'name' => '', 'shared' => array(), 'hotspots' => array($tab('c', 'Back', 'p2'))),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 2, 'loaded' => true, 'shared' => array(6), 'hotspots' => array(
				$tab('h', 'Contact', 'p2'),
				array('nodeId' => 'i', 'source' => 'href', 'href' => '/old', 'label' => 'Old', 'mark' => 'broken', 'tab' => '', 'draft' => false),
				array('nodeId' => 'j', 'source' => 'href', 'href' => '/kept', 'label' => 'Kept', 'mark' => 'broken', 'tab' => '', 'draft' => false, 'bound' => '77'),
				array('nodeId' => 'k', 'source' => 'btn', 'href' => '', 'label' => 'Empty', 'mark' => 'broken', 'tab' => '', 'draft' => false),
			)),
			array('id' => 6, 'name' => 'Logo', 'pages' => 2, 'loaded' => true, 'shared' => array(), 'hotspots' => array()),
		),
	);
	$result = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', {});'
		. ' out = { home: H.listOf(l, "p:p1"), about: H.listOf(l, "p:p2"), header: H.listOf(l, "s:5"), none: H.listOf(l, null), chip: H.listOf(l, "c:0"), gone: H.listOf(l, "p:zz"), broken: H.brokenOf(l) };');

	if ($result === null) {
		return;
	}

	$out = function ($list) {
		return array_map(function ($row) {
			return array($row['port'], $row['label'], $row['mark'], $row['to'], $row['target'], $row['why'], $row['drawable']);
		}, $list['outgoing']);
	};
	pg_assert_same(array('id' => 'p:p1', 'kind' => 'page', 'name' => 'home'), array_intersect_key($result['home'], array('id' => 1, 'kind' => 1, 'name' => 1)), 'the selected frame');
	pg_assert_same(array(
		array('h0', 'About', 'tab', 'p:p2', 'about', '', true),
		array('h1', 'https://x.org/', 'external', 'c:0', 'https://x.org/', '', true),
		array('h2', 'Top › Home', 'tab', 'p:p1', 'home', '', false),
		array('h3', 'Gone', 'broken', '', '', 'menu', false),
	), $out($result['home']), 'outgoing: label, mark, target; a menu link read-only; a menu not read is broken by its menu');
	pg_assert_same(array(), $result['home']['incoming'], 'nothing leads into it but itself');
	pg_assert_same(array(array('id' => 's:5', 'name' => 'Header'), array('id' => 's:6', 'name' => 'Logo')), $result['home']['parts'], 'its shared parts, nested ones too');
	pg_assert_same(array(
		array('frame' => 'p:p1', 'port' => 'h0', 'label' => 'About', 'source' => 'home', 'shared' => false),
		array('frame' => 'p:p3', 'port' => 'h0', 'label' => 'Back', 'source' => '', 'shared' => false),
		array('frame' => 's:5', 'port' => 'h0', 'label' => 'Contact', 'source' => 'Header', 'shared' => true),
	), $result['about']['incoming'], 'incoming: source and label, a shared part said so');
	pg_assert_same(array(), $result['about']['outgoing'], 'a page with no links: none out');
	pg_assert_same(array('page', 'kept', 'address'), array_map(function ($row) { return $row['why']; }, array_slice($result['header']['outgoing'], 1)), 'why each is broken: no page at it, its page gone, no address');
	pg_assert_same(array(), $result['header']['parts'], 'a shared frame lists no parts');
	pg_assert_same(array(null, null, null), array($result['none'], $result['chip'], $result['gone']), 'nothing selected, a chip or no such frame: no list');
	pg_assert_same(array(
		array('frame' => 'p:p1', 'port' => 'h3', 'label' => 'Gone', 'href' => '', 'why' => 'menu'),
		array('frame' => 's:5', 'port' => 'h1', 'label' => 'Old', 'href' => '/old', 'why' => 'page'),
		array('frame' => 's:5', 'port' => 'h2', 'label' => 'Kept', 'href' => '/kept', 'why' => 'kept'),
		array('frame' => 's:5', 'port' => 'h3', 'label' => 'Empty', 'href' => '', 'why' => 'address'),
	), $result['broken']['list'], 'every broken link of the design, in the frames\' order');
	pg_assert_same(array('p:p1' => 1, 's:5' => 3), $result['broken']['count'], 'each frame\'s count');
}

// The view's links panel and problems: an aside beside the
// stage drawn from listOf(), never from the canvas; a frame row and a list
// row pick one link; the target control and "Open in the editor" go through
// today's menu and row opening; "N broken" and its list and each frame's
// badge from brokenOf(); the panel's open state per browser, closed under
// 768 px; Play through _pgPrototypeUrl().
function test_proto_hotspots_view_list_and_problems()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains("ui.side = _sdProtoEl('aside', 'sd-proto-list');", $source, 'the panel is an aside');
	pg_assert_contains("ui.list = _sdProtoEl('div', 'sd-proto-links');", $source, 'the links are its Links tab');
	pg_assert_contains('ui.body.appendChild(ui.stage);', $source, 'beside the stage');
	pg_assert_contains('window.PGProtoHotspots.listOf(_sdProto.layout, canvas.focused())', $source, 'its rows from the marked layout');
	pg_assert_contains("if (done.kind === 'row' && !done.moved && event.type === 'pointerup') _sdProtoPickRow(done.row);", $source, 'a link\'s mark on the picture picks the link');
	pg_assert_contains('var change = function (anchor) { return _sdProtoMenuOpen(data.id, row.port, anchor); };', $source, 'the row\'s target control opens today\'s target menu at the list row, whether or not the picture shows the link');
	pg_assert_contains('_sdProtoOpenRow(data.id, row.port);', $source, '"Open in the editor" opens the element by its frame and port');
	pg_assert_contains('if (other) canvas.view.reveal(other);', $source, 'a picked link\'s other end comes into view');
	pg_assert_contains('_sdProto.issues = H.problemsOf(whole);', $source, 'the broken links and what to check from the marked layout');
	pg_assert_contains("var badge = _sdProtoEl('span', 'sd-proto-badge', String(brokenHere));", $source, 'a frame\'s badge');
	pg_assert_contains("if (broken) parts.push(_sdT('{var:1} broken', broken));", $source, '"N broken" on the bar\'s Problems button');
	pg_assert_contains("window.localStorage.getItem('pg_proto_list')", $source, 'the panel\'s state per browser');
	pg_assert_contains("window.matchMedia('(min-width: 768px)').matches", $source, 'closed by default under 768 px, where it is a drawer');
	pg_assert_contains('if (page && _pgPrototypeUrl(page)) return page;', $source, 'Play opens the viewer at the selected page');
	pg_assert_contains('ui.play.hidden = !_sdProtoPlayUrl();', $source, 'and is not shown without an address');
	pg_assert_contains("show.appendChild(ui.play);", $source, 'Play sits at the right end of the canvas bar\'s Prototype mode, which folds and scrolls by its width, so every tool stays in reach');
	foreach (array('.sd-proto-list-open .sd-proto-list', '.sd-proto-problems-btn', '.sd-proto-problems', '.sd-proto-badge', '.sd-proto-hot.sd-proto-hot-picked', '.sd-proto-edge-picked') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The view turns on the core's right-angle arrows.
function test_proto_hotspots_view_routes_arrows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, '_sdProto.canvas = G.create({');
	$adapter = substr($source, (int) $start, 4000);
	pg_assert_true($start !== false, 'the view makes its canvas');
	pg_assert_contains("route: 'elbow',", $adapter, 'the view asks for right-angle arrows');
	pg_assert_contains('routeMargin: 40,', $adapter, 'arrows keep 40 clear of a frame, room for lanes in a 96 gap');
	pg_assert_contains('size: function (item) { return { w: item.w, h: item.h }; },', $adapter, 'the core knows each frame\'s size to keep clear of it');
}

// The view hands the start corner to the core's fit.
function test_proto_hotspots_view_fits_to_the_start_corner()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('start: function () { return _sdProto.layout ? window.PGProtoHotspots.fitStart(_sdProto.layout) : null; },', $source, 'the view passes the start frame\'s corner');
	pg_assert_contains("before: { id: 'shared', label: str(opts.shared), w: FRAME.w, maxH: 'grid', items: opts.sharedOff ? [] : sharedIds },", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_proto_hotspots.js'), 'the shared column wraps at the grid\'s height');
}

// Which rows an arrow may be drawn from and where it may end: a link of
// the tree (not a classic menu or region), to a tab frame by its page name
// under the site path, or to a chip of a site page, another site or a
// contact address; never to a shared frame, an anchor, a hidden or broken
// chip, or a tab without a name.
function test_proto_hotspots_draw_targets()
{
	$result = proto_hotspots_test_node('var env = { path: "/site/" };'
		. 'out = { rows: ["href", "attrs", "btn", "text", "menu", "region"].map(function (s) { return H.drawable({ source: s, from: (s === "menu" || s === "region") ? "Top" : "" }); }),'
		. ' menuLink: H.drawable({ source: "href", from: "Top" }),'
		. ' to: [{ kind: "page", name: "about" }, { kind: "page", name: "Our Team & Co" }, { kind: "page", name: "" }, { kind: "shared", name: "Header" },'
		. '  { kind: "chip", mark: "page", href: "/shop" }, { kind: "chip", mark: "external", href: "https://x.org/" }, { kind: "chip", mark: "contact", href: "mailto:a@b.c" },'
		. '  { kind: "chip", mark: "anchor", href: "#top" }, { kind: "chip", mark: "hidden", href: "/secret" }, { kind: "chip", mark: "broken", href: "/old" }, null].map(function (t) { return H.hrefTo(t, env); }),'
		. ' bare: H.hrefTo({ kind: "page", name: "about" }, {}) };');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, false, false), $result['rows'], 'links of the tree are drawn, menus and regions stay read-only');
	pg_assert_same(false, $result['menuLink'], 'a row of a menu is read-only');
	pg_assert_same(array('/site/about', '/site/Our%20Team%20%26%20Co', null, null, '/shop', 'https://x.org/', 'mailto:a@b.c', null, null, null, null), $result['to'], 'the href each target gives');
	pg_assert_same('/about', $result['bare'], 'the site root when the read names no path');
}

// The keyboard menu lists the tab frames, then the chips an arrow may end
// on, each href once.
function test_proto_hotspots_draw_target_list()
{
	$laid = array(
		'frames' => array(
			array('id' => 'p:a', 'kind' => 'page', 'name' => 'home'),
			array('id' => 'p:b', 'kind' => 'page', 'name' => ''),
			array('id' => 's:5', 'kind' => 'shared', 'name' => 'Header'),
			array('id' => 'p:c', 'kind' => 'page', 'name' => 'Home'),
		),
		'chips' => array(
			array('id' => 'c:0', 'kind' => 'chip', 'mark' => 'external', 'href' => 'https://x.org/'),
			array('id' => 'c:1', 'kind' => 'chip', 'mark' => 'broken', 'href' => '/old'),
			array('id' => 'c:2', 'kind' => 'chip', 'mark' => 'page', 'href' => '/home'),
		),
	);
	$result = proto_hotspots_test_node('out = H.drawTargets(' . proto_hotspots_test_js($laid) . ', { path: "/" });');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('id' => 'p:a', 'href' => '/home'),
		array('id' => 'p:c', 'href' => '/Home'),
		array('id' => 'c:0', 'href' => 'https://x.org/'),
	), $result, 'frames first, then chips, each href once');
}

// The nth link of a piece of markup gets a new href, in double quotes and
// escaped; the rest of the markup stays byte for byte; a link that is not
// there answers null.
function test_proto_hotspots_set_html_href()
{
	$html = 'See <a href="/terms">terms</a>, <!-- <a href="/c"> --><a href=\'#top\' data-bs-toggle="tab">tab</a> or <A HREF=/draft-page target=_blank>draft</A>';
	$result = proto_hotspots_test_node('var h = ' . proto_hotspots_test_js($html) . ';'
		. 'out = [H.setHtmlHref(h, 0, "/a?x=1&y=\"2\""), H.setHtmlHref(h, 2, "/new"), H.setHtmlHref(h, 3, "/none"), H.htmlLinks(H.setHtmlHref(h, 0, "/a?x=1&y=2"))[0].href];');

	if ($result === null) {
		return;
	}

	pg_assert_same('See <a href="/a?x=1&amp;y=&quot;2&quot;">terms</a>, <!-- <a href="/c"> --><a href=\'#top\' data-bs-toggle="tab">tab</a> or <A HREF=/draft-page target=_blank>draft</A>', $result[0], 'the first link, escaped');
	pg_assert_same('See <a href="/terms">terms</a>, <!-- <a href="/c"> --><a href=\'#top\' data-bs-toggle="tab">tab</a> or <A HREF="/new" target=_blank>draft</A>', $result[1], 'an unquoted href, the comment skipped');
	pg_assert_same(null, $result[2], 'no such link');
	pg_assert_same('/a?x=1&y=2', $result[3], 'the collector reads the new href back');
}

// What a drawn arrow writes into its node: the href prop, the _attrs href
// (other attributes kept), a button's href, or the text or custom HTML with
// the nth link changed; null when the node no longer holds the href the
// map showed, so a stale map never writes over a newer link.
function test_proto_hotspots_href_patch()
{
	$tree = proto_hotspots_test_tree();
	$result = proto_hotspots_test_node('var t = ' . proto_hotspots_test_js($tree) . ', c = t.children, n = c[0].children;'
		. 'out = ['
		. ' H.hrefPatch(n[0], { source: "href", href: "/about", index: 0 }, "/team"),'
		. ' H.hrefPatch(n[1], { source: "attrs", href: "/shop", index: 0 }, "/store"),'
		. ' H.hrefPatch(c[1], { source: "btn", href: "mailto:a@example.com", index: 0 }, "/buy"),'
		. ' H.hrefPatch(c[3], { source: "text", href: "/draft-page", index: 2 }, "/final"),'
		. ' H.hrefPatch(c[10], { source: "text", href: "/x?a=1&b=2", index: 0 }, "/y"),'
		. ' H.hrefPatch(c[5], { source: "href", href: "#", index: 0 }, "/filled"),'
		. ' H.hrefPatch(n[0], { source: "href", href: "/old", index: 0 }, "/team"),'
		. ' H.hrefPatch(c[3], { source: "text", href: "/terms", index: 2 }, "/final"),'
		. ' H.hrefPatch(c[7], { source: "menu", href: "", index: 0 }, "/x"),'
		. ' n[1].props._attrs'
		. '];');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('key' => 'href', 'value' => '/team'), $result[0], 'the href prop');
	pg_assert_same(array('key' => '_attrs', 'value' => array(array('name' => 'href', 'value' => '/store'))), $result[1], 'the _attrs href, a copy');
	pg_assert_same(array(array('name' => 'href', 'value' => '/shop')), $result[9], 'the node itself is not changed');
	pg_assert_same(array('key' => 'href', 'value' => '/buy'), $result[2], 'a button');
	pg_assert_same(array('key' => 'text', 'value' => 'See <a href="/terms">terms</a> and <a href=\'#top\' data-bs-toggle="tab">tab</a> or <a href="/final" target=_blank>draft</a>'), $result[3], 'the nth link of a text');
	pg_assert_same(array('key' => 'html', 'value' => '<!-- <a href="/c"> --><script>var a = "<a href=/s>";</script><a href="/y">X</a>'), $result[4], 'a link of custom HTML');
	pg_assert_same(array('key' => 'href', 'value' => '/filled'), $result[5], 'an empty address shown as #');
	pg_assert_same(null, $result[6], 'a stale href');
	pg_assert_same(null, $result[7], 'a stale text link');
	pg_assert_same(null, $result[8], 'a menu is not written');
}

// The designer prints the canvas core, the resolver and the collector
// without defer before style_designer.min.js, which reads them; the view
// has its toolbar button and reads the prototype_map answer.
function test_proto_hotspots_printed_before_the_designer()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$designer = strpos($screen, "pg_js_bundle_tags('assets/js/style_designer.min.js', false)");

	foreach (array('pg_graph_canvas', 'pg_link_resolve', 'pg_proto_hotspots') as $name) {
		$at = strpos($screen, "pg_js_bundle_tags('assets/js/" . $name . ".min.js', false)");
		pg_assert_true(($at !== false) && ($designer !== false) && ($at < $designer), $name . ' is printed without defer before the designer');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('id="sd-vb-proto"', $source, 'the toolbar button');
	pg_assert_contains("_pgApiPost('prototype_map', designed.request)", $source, 'the view asks the map read');
}

// The view draws arrows through the core's connect drag, on the row's tab,
// and keeps its keys from the editor's document shortcuts.
function test_proto_hotspots_view_draws_arrows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("canConnect: function (from, to, port) { return !!to && to.kind !== 'sketch' && _sdProtoArrowHref(from, to, port) !== null; }", $source, 'the core asks the view where an arrow may end (never a sketch page)');
	pg_assert_contains('connected: function (from, to, port) { _sdProtoConnect(from, to, port); }', $source, 'a drawn arrow writes the link');
	pg_assert_contains("if (e.target.closest && e.target.closest('#sd-proto, .sd-bp-bar.sd-bp-proto')) return;", $source, 'the document shortcuts leave the view and its controls in the canvas bar alone');
	pg_assert_contains('var patch = node ? H.hrefPatch(node, row, href, to) : null;', $source, 'the node gets the collector\'s patch');
	pg_assert_contains('H.applyPatch(node.props, patch);', $source, 'the patch is written with its page binding');
	pg_assert_contains('if (menuKey && row.drawable && change(main)) event.preventDefault();', $source, 'L on a links panel row opens its target menu');
	pg_assert_contains('_sdProtoConnect(item, target, row.port);', $source, 'a menu choice goes the drawn arrow\'s way');
}

// The view hands layout() the tab groups as sections and the side
// columns' headings, says "Start" on the start frame, and Tidy up clears
// the places after a confirmation: the shared ones only for an operator who
// may arrange the tabs, else only this browser's, saying so.
function test_proto_hotspots_view_arrangement_and_tidy_up()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$start = strpos($source, '    function _sdProtoTidy() {');
	$tidy = ($start !== false) ? substr($source, $start, strpos($source, "\n    }\n", $start) - $start) : '';

	pg_assert_contains('var whole = H.layout(marked, _sdProtoSaved(), _sdProtoSections());', $source, 'the view hands the sections');
	pg_assert_contains("byGroup[gid] = { id: gid, label: _pgTabGroupLabel(gid), keys: [] };", $source, 'a section per tab group, named as the strip names it');
	pg_assert_contains("return { sections: sections, rest: _sdT('Pages'), shared: _sdT('Shared parts'), outside: _sdT('Outside this design'), partH: P.partH, openH: openH, sharedOff: !_sdProtoSharedOn(),", $source, 'the headings are translated');
	pg_assert_contains("if (item.start) head.appendChild(_sdProtoEl('span', 'sd-proto-start', _sdT('Start')));", $source, 'the start frame says so');
	pg_assert_contains("var tidy = _sdProtoMenuRow('bi-grid-3x3-gap', _sdT('Tidy up'), false, function () { _sdProtoTidy(); });", $source, 'Tidy up sits in the bar\'s More menu with its name');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains('.sd-bp-bar[data-fold="3"] .sd-vb-txt { display:none; }', $css, 'the name goes only when the canvas bar is too narrow for it');
	pg_assert_contains('var shared = _pgTabLayoutEditable() && !!(_design && _design.styleId) && _collab.mayEdit !== false;', $tidy, 'the shared places only for an operator who may arrange the tabs, never in view mode');
	pg_assert_contains('if (!window.confirm(msg)) return;', $tidy, 'nothing before the confirmation');
	pg_assert_contains("_pgTabProto = {};\n            _pgTabsLayoutSave();", $tidy, 'the shared places cleared through the tab layout save');
	pg_assert_contains('_sdProtoLocalWrite({});', $tidy, 'and this browser\'s');
	pg_assert_contains("if (!shared) sdToast(esc(_sdT('Only the places in this browser were cleared.'))", $tidy, 'anyone else is told only the browser\'s were');
}

// focusOf(): what the selected frame shows. A page: its arrows out, the
// arrows into it from other pages, and a shared part's link into it as no
// arrow but a note and a row mark; the rows on other frames that start a
// drawn arrow. A shared frame: its own arrows out. None: nothing.
function test_proto_hotspots_focus_of_a_frame()
{
	$link = function ($node, $label, $tab) {
		return array('nodeId' => $node, 'source' => 'href', 'href' => '/' . $tab, 'label' => $label, 'mark' => 'tab', 'tab' => $tab, 'draft' => false);
	};
	$marked = array(
		'pages' => array(
			array('key' => 'home', 'name' => 'home', 'hotspots' => array($link('a', 'Shop', 'shop'), $link('b', 'Cart', 'cart'), array('nodeId' => 'x', 'source' => 'href', 'href' => 'https://x.org/', 'label' => 'X', 'mark' => 'external', 'tab' => '', 'draft' => false))),
			array('key' => 'shop', 'name' => 'shop', 'hotspots' => array($link('c', 'Buy', 'cart'), $link('d', 'Self', 'shop'))),
			array('key' => 'cart', 'name' => 'cart', 'hotspots' => array()),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 3, 'loaded' => true, 'hotspots' => array($link('h', 'Cart icon', 'cart'), $link('i', 'Home', 'home'))),
		),
	);
	$out = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', {});'
		. ' out = { cart: H.focusOf(l, "p:cart"), shop: H.focusOf(l, "p:shop"), header: H.focusOf(l, "s:5"), none: H.focusOf(l, null), gone: H.focusOf(l, "p:nope") };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'out' => array(),
		'in' => array('p:home|h1', 'p:shop|h0'),
		'shared' => array(array('frame' => 's:5', 'port' => 'h0', 'edge' => 's:5|h0', 'label' => 'Cart icon', 'to' => 'cart')),
		'lit' => array('p:home' => array('h1'), 'p:shop' => array('h0')),
	), $out['cart'], 'a page: arrows in from pages, a shared part\'s link as a note and no arrow');
	pg_assert_same(array(
		'out' => array('p:shop|h0', 'p:shop|h1'),
		'in' => array('p:home|h0'),
		'shared' => array(),
		'lit' => array('p:home' => array('h0')),
	), $out['shop'], 'its arrows out (a link to itself too) and in');
	pg_assert_same(array('out' => array('s:5|h0', 's:5|h1'), 'in' => array(), 'shared' => array(), 'lit' => array()), $out['header'], 'a shared frame draws its own arrows');
	$empty = array('out' => array(), 'in' => array(), 'shared' => array(), 'lit' => array());
	pg_assert_same($empty, $out['none'], 'nothing selected, nothing drawn');
	pg_assert_same($empty, $out['gone'], 'a frame no longer there, nothing drawn');
}

// The shortest click path: breadth first over the arrows, a shared
// part's links counted on the pages that place it, the fewest clicks and of
// those the first by the arrows' order; none when no arrow leads there or
// an end is no page.
function test_proto_hotspots_path_of_two_pages()
{
	$link = function ($node, $label, $tab) {
		return array('nodeId' => $node, 'source' => 'href', 'href' => '/' . $tab, 'label' => $label, 'mark' => 'tab', 'tab' => $tab, 'draft' => false);
	};
	$marked = array(
		'pages' => array(
			array('key' => 'home', 'name' => 'home', 'shared' => array(5), 'hotspots' => array($link('a', 'Shop', 'shop'), $link('b', 'About', 'about'), array('nodeId' => 'x', 'source' => 'href', 'href' => 'https://x.org/', 'label' => 'X', 'mark' => 'external', 'tab' => '', 'draft' => false))),
			array('key' => 'shop', 'name' => 'shop', 'hotspots' => array($link('c', 'Self', 'shop'), $link('d', 'Item', 'item'))),
			array('key' => 'about', 'name' => 'about', 'hotspots' => array($link('e', 'Item', 'item'))),
			array('key' => 'item', 'name' => 'item', 'hotspots' => array($link('f', 'Pay', 'pay'))),
			array('key' => 'pay', 'name' => 'pay', 'hotspots' => array()),
			array('key' => 'lost', 'name' => 'lost', 'hotspots' => array($link('g', 'Home', 'home'))),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 1, 'loaded' => true, 'hotspots' => array($link('h', 'Cart', 'pay'))),
		),
	);
	$out = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', {});'
		. ' out = { item: H.pathOf(l, "p:home", "p:item"), pay: H.pathOf(l, "p:home", "p:pay"), shopPay: H.pathOf(l, "p:shop", "p:pay"),'
		. ' back: H.pathOf(l, "p:pay", "p:home"), lost: H.pathOf(l, "p:lost", "p:item"), same: H.pathOf(l, "p:shop", "p:shop"),'
		. ' shared: H.pathOf(l, "s:5", "p:pay"), gone: H.pathOf(l, "p:home", "p:nope"), none: H.pathOf(null, "p:home", "p:pay") };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'frames' => array('p:home', 'p:shop', 'p:item'),
		'edges' => array('p:home|h0', 'p:shop|h1'),
		'hops' => array(
			array('from' => 'p:home', 'to' => 'p:shop', 'edge' => 'p:home|h0', 'via' => ''),
			array('from' => 'p:shop', 'to' => 'p:item', 'edge' => 'p:shop|h1', 'via' => ''),
		),
	), $out['item'], 'two clicks; of two such paths the first by the arrows\' order, a link to itself skipped');
	pg_assert_same(array(
		'frames' => array('p:home', 'p:pay'),
		'edges' => array('s:5|h0'),
		'hops' => array(array('from' => 'p:home', 'to' => 'p:pay', 'edge' => 's:5|h0', 'via' => 's:5')),
	), $out['pay'], 'a shared part placed on the page is one click away, through its own arrow');
	pg_assert_same(array('p:shop', 'p:item', 'p:pay'), $out['shopPay']['frames'], 'a page without the part goes the long way');
	pg_assert_same(null, $out['back'], 'no arrow leads back: no path');
	pg_assert_same(array('p:lost', 'p:home', 'p:shop', 'p:item'), $out['lost']['frames'], 'a page nothing leads to still starts a path');
	pg_assert_same(array('frames' => array('p:shop'), 'edges' => array(), 'hops' => array()), $out['same'], 'a page to itself: no click');
	pg_assert_same(null, $out['shared'], 'a shared frame is no end');
	pg_assert_same(null, $out['gone'], 'a frame no longer there is no end');
	pg_assert_same(null, $out['none'], 'no map, no path');
}

// The view's shortest path: Shift+click, Shift+Enter or the bar's
// button and a click pick the page to go to; pathOf() answers, the core's
// trail() draws its arrows, the frames are ringed and the pages named at
// the canvas's foot, "No path" in amber; Esc, Close, another selection and
// closing the view clear it; a redraw draws it again.
function test_proto_hotspots_view_shortest_path()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("if (frame && (event.shiftKey || _sdProto.pathPick) && _sdProtoPathMay(frame.getAttribute('data-node'))) {", $source, 'Shift on a page, or a page while the button waits, is a press of its own');
	pg_assert_contains("if (done.kind === 'path' && !done.moved && event.type === 'pointerup') _sdProtoPathTo(done.to);", $source, 'let go without a move, it asks for the path');
	pg_assert_contains("if (event.key === 'Enter' && event.shiftKey && event.target.classList && event.target.classList.contains('sd-proto-frame')) return _sdProtoPathTo(event.target.getAttribute('data-node'));", $source, 'Shift+Enter on a frame does the same');
	pg_assert_contains("if (event.key === 'Escape') { if (!_sdProtoPathClear() && !_sdProtoFlowDone() && !_sdProtoZoomBack()) _sdProtoClose(); return true; }", $source, 'Esc clears the path first, then closes the open flow');
	pg_assert_contains("[tidy, reload, ui.pathBtn, exportRow]", $source, 'the row sits in the canvas bar\'s More menu');
	pg_assert_contains("var found = window.PGProtoHotspots.pathOf(_sdProtoPathMap(), p.from, p.to);", $source, 'the path comes from pathOf(), over every frame');
	pg_assert_contains("_sdProto.canvas.trail(found ? found.edges : null);", $source, 'its arrows are the core\'s trail');
	pg_assert_contains("_sdT('No path from {var:1} to {var:2}: no link leads there.'", $source, '"No path" said plainly');
	pg_assert_contains("if ((_sdProto.path && _sdProto.path.from !== id) || _sdProto.pathPick) _sdProtoPathClear(true);", $source, 'another selection clears it');
	pg_assert_contains("_sdProtoPathClear(true);\n        _sdProtoRowDragEnd(false);", $source, 'closing the view clears it');
	pg_assert_contains("if (_sdProto.path) _sdProtoPathShow(false);", $source, 'a redraw draws it again');
	pg_assert_contains('<marker id="sd-proto-arrow-path"', $source, 'its arrows have a head of their own');
	pg_assert_contains('.sd-proto .pgc-edge.pgc-edge-trail .pgc-edge-line { stroke: var(--sd-proto-path); stroke-dasharray: none; marker-end: url(#sd-proto-arrow-path); }', $css, 'drawn in green');
	pg_assert_contains('.sd-proto .pgc-edge.pgc-edge-trail.sd-proto-from-shared { display: inline; }', $css, 'a shared part\'s arrow on the path is drawn');
	pg_assert_contains('.sd-proto-pathbar.sd-proto-pathbar-none { border-color: var(--pgc-in); }', $css, '"No path" in amber');
}

// The view draws only the selected frame's arrows: it passes the core's
// focus, hears each change to mark the rows, draws the section headings,
// selects the open tab's frame on opening, keeps "All arrows" per browser,
// hides a shared part's arrow into the selected page and themes the three
// kinds of arrow with their own heads.
function test_proto_hotspots_view_focus_and_all_arrows()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains('focus: true,', $source, 'the view passes the focus');
	pg_assert_contains('focusChanged: function (id) { _sdProtoFocused(id); },', $source, 'a change of focus marks the rows again and draws the links panel');
	pg_assert_contains('groups: function () { return _sdProto.layout ? _sdProtoHeadings(_sdProto.layout.headings) : []; },', $source, 'the section headings come from the layout');
	pg_assert_contains("canvas.groups();", $source, 'and are drawn with each draw');
	pg_assert_contains("var focusOn = (first || _sdProto.focusOpen) ? 'p:' + _activeKey : canvas.focused();", $source, 'opening selects the open tab\'s frame');
	pg_assert_contains("window.localStorage.getItem('pg_proto_all_edges') === '1'", $source, '"All arrows" is kept in this browser');
	pg_assert_contains("_sdProtoMenuRow('bi-diagram-3', _sdT('All arrows')", $source, '"All arrows" sits in the bar\'s View menu');
	pg_assert_contains("if (_sdProto.byId[e.from].kind === 'shared') drawn.group.classList.add('sd-proto-from-shared');", $source, 'a shared part\'s arrows are told apart');
	pg_assert_contains('var f = window.PGProtoHotspots.focusOf(_sdProto.layout, id);', $source, 'the marks come from focusOf()');
	pg_assert_contains('.sd-proto .pgc-edge.pgc-edge-in.sd-proto-from-shared { display: none; }', $css, 'a shared part\'s arrow into the selected page is not drawn');
	pg_assert_contains('.sd-proto .pgc-edge.pgc-edge-in .pgc-edge-line { stroke: var(--pgc-in); stroke-dasharray: 6 4; marker-end: url(#sd-proto-arrow-in); }', $css, 'an arrow in is dashed amber with its head');
	pg_assert_contains('.sd-proto .pgc-edge.sd-proto-edge-broken .pgc-edge-line { marker-end: url(#sd-proto-arrow-broken); }', $css, 'a broken one has its red head');
	foreach (array('sd-proto-arrow', 'sd-proto-arrow-on', 'sd-proto-arrow-in', 'sd-proto-arrow-broken') as $marker) {
		pg_assert_contains('<marker id="' . $marker . '"', $source, 'the ' . $marker . ' head is drawn');
	}
}

// The collector is a bundle of its own.
function test_proto_hotspots_is_bundled()
{
	$bundles = pg_js_bundles();

	pg_assert_same(array('assets/js/pg_proto_hotspots.js'), isset($bundles['assets/js/pg_proto_hotspots.min.js']) ? $bundles['assets/js/pg_proto_hotspots.min.js'] : null, 'the collector has its bundle');
}

// The frame places shared in the design's tab layout read as layout()'s
// `saved`, the twin of pg_designer_tab_layout_proto(), and the key a frame
// is shared under.
function test_proto_hotspots_shared_places()
{
	$proto = array(
		'p12' => array('x' => 10.6, 'y' => -20),
		's5'  => array('x' => '300', 'y' => 40),
		'c:0' => array('x' => 1, 'y' => 1),
		'p13' => array('x' => 'a', 'y' => 1),
		's0'  => array('x' => 1, 'y' => 1),
		'p14' => array('x' => 5e9, 'y' => -5e9),
		's6'  => 'junk',
	);
	$out = proto_hotspots_test_node('out = { places: H.places(' . proto_hotspots_test_js($proto) . '), none: H.places(null), keys: ["p:p12", "s:5", "p:new1_2", "c:0", "s:0", "x"].map(H.placeKey) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'p:p12' => array('x' => 11, 'y' => -20),
		's:5'   => array('x' => 300, 'y' => 40),
		'p:p14' => array('x' => 1000000, 'y' => -1000000),
	), $out['places'], 'the shared places by frame id');
	pg_assert_same(array(), $out['none'], 'no layout, no places');
	pg_assert_same(array('p12', 's5', '', '', '', ''), $out['keys'], 'saved tabs and shared components are shared, the rest not');

	// The PHP normaliser keeps the same places for the design's pages.
	$php = pg_designer_tab_layout_normalize(array('proto' => $proto), array(12, 14));
	$back = array();
	foreach ($php['proto'] as $key => $at) {
		$back[($key[0] === 'p' ? 'p:p' : 's:') . substr($key, 1)] = $at;
	}
	pg_assert_same($back, $out['places'], 'twin of pg_designer_tab_layout_proto()');
}

// The design's flows kept in its tab layout: PGProtoHotspots.flows() is the
// twin of pg_designer_tab_layout_flows(); flowId() and flowPath().
function test_proto_hotspots_flows_twin()
{
	$long = array();
	for ($i = 1; $i <= 35; $i++) {
		$long[] = array('p' => $i, 'note' => str_repeat('ğ', 290) . " \n");
	}
	$flows = array(
		array('id' => 'f1', 'name' => "  Buy\na product  ", 'pages' => array(
			array('p' => 12, 'note' => "Start here.\r\nThen go on."),
			array('p' => 99, 'note' => 'not of the design'),
			array('p' => '14', 'note' => "a\ttab\r"),
			array('p' => 12, 'note' => 'twice'),
			array('p' => 12.5),
			array('p' => '014'),
			array('p' => 0),
			array('p' => "16\n"),
			array('p' => 18.0),
			'junk',
		)),
		array('id' => "f2\n", 'name' => 'an id with a line end'),
		array('id' => 'f1', 'name' => 'repeated id', 'pages' => array()),
		array('id' => 'x2', 'name' => 'bad id'),
		array('id' => 'f0', 'name' => 'bad id'),
		array('id' => 3, 'name' => 'id not a string'),
		array('id' => 'f7', 'name' => 42, 'pages' => 'junk'),
		array('id' => 'f8', 'name' => str_repeat('ş', 70), 'pages' => $long),
		'junk',
	);
	for ($i = 9; $i <= 30; $i++) {
		$flows[] = array('id' => 'f' . $i, 'name' => 'N' . $i);
	}
	$known = range(1, 40);
	$out = proto_hotspots_test_node('var byId = { "p:p12": {}, "p:p14": {}, "p:p20": {} };'
		. ' out = { flows: H.flows(' . proto_hotspots_test_js($flows) . ', ' . proto_hotspots_test_js($known) . '),'
		. ' none: H.flows(null, [12]),'
		. ' ids: [H.flowId([]), H.flowId([{ id: "f2" }, { id: "f9" }, { id: "x" }])],'
		. ' path: H.flowPath({ id: "f1", pages: [{ p: 12, note: "a" }, { p: 13, note: "" }, { p: 14, note: "b" }, { p: 20, note: "" }] }, byId) };');

	if ($out === null) {
		return;
	}

	$php = pg_designer_tab_layout_normalize(array('flows' => $flows), $known);
	pg_assert_same($php['flows'], $out['flows'], 'twin of pg_designer_tab_layout_flows()');
	pg_assert_same(20, count($out['flows']), 'at most 20 flows');
	pg_assert_same(30, count($out['flows'][2]['pages']), 'at most 30 pages a flow');
	pg_assert_same(array(), $out['none'], 'no flows');
	pg_assert_same(array('f1', 'f10'), $out['ids'], 'the next id is one past the highest');
	pg_assert_same(array(
		'steps' => array(
			array('n' => 1, 'frame' => 'p:p12', 'page' => 12, 'note' => 'a'),
			array('n' => 3, 'frame' => 'p:p14', 'page' => 14, 'note' => 'b'),
			array('n' => 4, 'frame' => 'p:p20', 'page' => 20, 'note' => ''),
		),
		'edges' => array(
			array('id' => 'flow-1-3', 'from' => 'p:p12', 'to' => 'p:p14'),
			array('id' => 'flow-3-4', 'from' => 'p:p14', 'to' => 'p:p20'),
		),
	), $out['path'], 'the steps keep their numbers; a page with no frame is passed over by the path');
}

// The Flows tab of the Prototype view: kept in the tab layout, read through
// the twin, a press on a frame adds its page, the path drawn by the core.
function test_proto_hotspots_view_flows_tab()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		"ui.tabFlows = sideTab('flows', 'bi-signpost-2', _sdT('Flows'));" => 'the third tab',
		"ui.tabFlows.hidden = !_pgTabLayoutReady();" => 'only with the tab layout column',
		"if (Array.isArray(layout.flows)) _pgTabFlows = JSON.parse(JSON.stringify(layout.flows));" => 'read from the stored layout',
		"if (_pgTabFlows.length) out.flows = _pgTabFlows;" => 'saved with the layout, left out when none',
		"return window.PGProtoHotspots.flows(_pgTabFlows, _sdProtoFlowKnown());" => 'read through the twin against the saved pages',
		"return _pgTabLayoutEditable() && _collab.mayEdit !== false;" => 'changed only by whoever may arrange the tabs, not in view mode',
		"_sdT('No flows yet.')" => 'the empty state',
		"_sdT('A flow is a path through the pages, with a name and a link of its own.')" => 'the empty state\'s line',
		"_sdT('New flow')" => 'New flow',
		"_sdT('{var:1} pages', n)" => 'a row\'s page count',
		"_sdProtoMenuRow('bi-pencil', _sdT('Rename'), false" => 'Rename',
		"_sdProtoMenuRow('bi-copy', _sdT('Duplicate'), false" => 'Duplicate',
		"_sdProtoMenuRow('bi-trash', _sdT('Delete'), false" => 'Delete',
		"var over = Array.from(name).length - 60;" => 'a copy of a 60-character name keeps its copy words',
		"open.title = _sdProtoFlowName(flow);" => 'a cut name shows whole on hover',
		"variant: 'danger'" => 'delete asks first',
		"name.maxLength = 60;" => 'the name\'s length',
		"_sdT('Click the pages in order.')" => 'the editor\'s line',
		"_sdT('Add a page')" => 'the keyboard\'s way to add a page',
		"note.maxLength = 280;" => 'the note\'s length',
		"note.placeholder = _sdT('Note for the viewer');" => 'the note',
		"_sdT('No pages yet.')" => 'an empty flow',
		"_sdT('Done')" => 'Done',
		"_sdT('Save the page to add it to a flow.')" => 'an unsaved tab cannot be added',
		"if (done.kind === 'move' && !done.moved && event.type === 'pointerup' && done.item && _sdProtoFlowEditing()) _sdProtoFlowAdd(done.item);" => 'a press on a frame adds its page',
		"window.PGProtoHotspots.flowPath(flow, _sdProto.byId)" => 'the steps and the path',
		"canvas.flow(path.edges.map(" => 'the path drawn thick by the core',
		"_sdProtoFlowsDraw();" => 'drawn again after a draw',
	) as $needle => $what) {
		pg_assert_contains($needle, $source, $what);
	}
	// A step's page in a folded branch of the site map, or an e-mail page
	// left out, is drawn first, as a search hit is.
	pg_assert_contains("var id = 'p:p' + row.p;\n            _sdProtoShowFrame(id);", $source, 'a step\'s page left out of the map is drawn before it is shown');
	// A page picked from another design is not this design's until it is
	// saved here: the server's normaliser drops it, so the tab never offers
	// it, a press on its frame says to save it, and it is no known page.
	pg_assert_contains("return !!p && p.page_id > 0 && !p.pickedPending;", $source, 'a flow holds a saved page of this design');
	pg_assert_contains("_pages.forEach(function (p) { if (_sdProtoFlowHolds(p)) out.push(parseInt(p.page_id, 10)); });", $source, 'the known pages leave out a picked page');
	pg_assert_contains("if (!_sdProtoFlowHolds(page)) {", $source, 'a press on a picked page asks to save it');
	pg_assert_contains("if (!_sdProtoFlowHolds(p) || inFlow[parseInt(p.page_id, 10)]) return;", $source, 'the picker leaves out a picked page');
	pg_assert_contains("if (!page || _sdProtoFlowHolds(page) || _sdProto.frameNodes[id].hasAttribute('title')) return;", $source, 'a picked page\'s frame says why while a flow is open');
	// A row plays its flow in the viewer and shares it; both wait for a
	// step that is a saved draft.
	pg_assert_contains("_sdT('Play the flow')", $source, 'a row plays its flow');
	pg_assert_contains("_sdT('Share the flow')", $source, 'a row shares its flow');
	pg_assert_contains("if (!playUrl) { play.disabled = true; play.title = _sdT('This flow has no page to show.'); }", $source, 'Play waits for a saved draft');
	foreach (array('.sd-proto-flows {', '.sd-proto-flows[hidden] {', '.sd-proto-flows-empty {', '.sd-proto-flow-row {', '.sd-proto-flow-step {', '.sd-proto-flow-badge {', '.sd-proto .pgc-edge.pgc-edge-flow .pgc-edge-line {', '.sd-proto-arrowhead-flow {', '.sd-proto .pg-button-ghost {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

function test_proto_hotspots_layout_takes_shared_places()
{
	$out = proto_hotspots_test_node('var d = { pages: [{ key: "p12", name: "home", hotspots: [] }, { key: "p13", name: "about", hotspots: [] }], shared: [] };'
		. ' var l = H.layout(d, H.places({ p13: { x: 900, y: 50 } }));'
		. ' out = l.frames.map(function (f) { return [f.id, f.x, f.y]; });');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('p:p12', 0, 0), array('p:p13', 900, 50)), $out, 'a shared place moves its frame');
}

// A frame's thumbnail: one band per top-level node, through a lone wrapper.
function test_proto_hotspots_sketch_bands()
{
	$tree = array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'w', 'type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
			array('_id' => 'a', 'type' => 'semantic', 'props' => array('tag' => 'nav'), 'children' => array(
				array('_id' => 'a1', 'type' => 'content', 'props' => array('contentType' => 'link', 'href' => '/x'), 'children' => array()),
				array('_id' => 'a2', 'type' => 'content', 'props' => array('contentType' => 'link', 'href' => '/y'), 'children' => array()),
			)),
			array('_id' => 'b', 'type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array()),
			array('_id' => 'c', 'type' => 'shared_ref', 'props' => array('sharedId' => 4), 'children' => array()),
			array('_id' => 'd', 'type' => 'region', 'props' => array('regionType' => 'menu', 'regionName' => 'Top'), 'children' => array()),
			array('_id' => 'e', 'type' => 'component', 'props' => array('componentType' => 'footer-minimal'), 'children' => array()),
		)),
	));
	$many = array('_id' => 'root', 'type' => 'root', 'children' => array());
	for ($i = 0; $i < 14; $i++) {
		$many['children'][] = array('_id' => 'n' . $i, 'type' => 'semantic', 'props' => array('tag' => $i === 0 ? 'header' : 'section'), 'children' => array());
	}

	$out = proto_hotspots_test_node('out = { one: H.sketch(' . proto_hotspots_test_js($tree) . '), many: H.sketch(' . proto_hotspots_test_js($many) . '), none: H.sketch(null), empty: H.sketch({ type: "root", children: [] }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('role' => 'nav', 'weight' => 3, 'links' => 2),
		array('role' => 'block', 'weight' => 1, 'links' => 0),
		array('role' => 'shared', 'weight' => 1, 'links' => 0),
		array('role' => 'region', 'weight' => 1, 'links' => 1),
		array('role' => 'footer', 'weight' => 1, 'links' => 0),
	), $out['one'], 'the wrapper is looked through; roles, nodes and links per band');
	pg_assert_same(12, count($out['many']), 'at most twelve bands');
	pg_assert_same('header', $out['many'][0]['role'], 'header role');
	pg_assert_same(array('role' => 'block', 'weight' => 3, 'links' => 0), $out['many'][11], 'the rest joined into the last band');
	pg_assert_same(null, $out['none'], 'no tree, no sketch');
	pg_assert_same(array(), $out['empty'], 'an empty page has no bands');
}

function test_proto_hotspots_sketch_boxes_fill_the_box()
{
	$out = proto_hotspots_test_node('out = { boxes: H.sketchBoxes([{ role: "nav", weight: 1, links: 2 }, { role: "block", weight: 16, links: 0 }, { role: "footer", weight: 4, links: 1 }], 228, 71), none: H.sketchBoxes([], 228, 71), tight: H.sketchBoxes([{ role: "block", weight: 1, links: 0 }, { role: "block", weight: 100, links: 0 }], 100, 8) };');

	if ($out === null) {
		return;
	}

	$boxes = $out['boxes'];
	pg_assert_same(3, count($boxes), 'one box per band');
	pg_assert_same(0, $boxes[0]['y'], 'first at the top');
	pg_assert_same(71, $boxes[2]['y'] + $boxes[2]['h'], 'last ends at the bottom');
	pg_assert_same($boxes[0]['y'] + $boxes[0]['h'] + 2, $boxes[1]['y'], 'two apart');
	pg_assert_true($boxes[1]['h'] > $boxes[2]['h'] && $boxes[2]['h'] > $boxes[0]['h'], 'heavier bands are taller');
	pg_assert_same(array('nav', 2), array($boxes[0]['role'], $boxes[0]['links']), 'role and links carried');
	pg_assert_same(array(), $out['none'], 'no bands, no boxes');
	pg_assert_true($out['tight'][0]['h'] >= 3 && $out['tight'][1]['h'] >= 3, 'each at least 3 high');
}

// A frame is its head and its picture (1280 wide, cut at 1600, scaled to
// 228 units); a shared part's picture is as tall as the part, at least the
// sketch strip and at most the cut. A frame with no tree is its head and
// one line. No row takes room: the list carries the links.
function test_proto_hotspots_layout_makes_room_for_the_picture()
{
	$out = proto_hotspots_test_node('var d = { pages: [{ key: "p1", name: "a", sketch: [{ role: "block", weight: 1, links: 0 }], hotspots: [{ nodeId: "n", source: "href", href: "/x", label: "X", mark: "page" }] }, { key: "p2", name: "b", sketch: [], hotspots: [] }, { key: "p3", name: "c", sketch: null, hotspots: [] }],'
		. ' shared: [{ id: 4, name: "s", loaded: true, pages: 1, sketch: [{ role: "block", weight: 1, links: 0 }], hotspots: [] }, { id: 5, name: "t", loaded: false, pages: 1, sketch: null, hotspots: [] }, { id: 6, name: "u", loaded: true, pages: 1, sketch: [], hotspots: [] }] };'
		. ' var f = H.layout(d, {}).frames; var g = H.layout(d, {}, { partH: { 4: 800, 6: 99999 } }).frames;'
		. ' out = { size: H.picSize(), pic: f.map(function (x) { return x.pic; }), thumb: f.map(function (x) { return x.thumb; }), h: f.map(function (x) { return x.h; }), part: [g[3].thumb, g[3].h, g[5].thumb],'
		. ' box: [H.picPartBox(0), H.picPartBox(200), H.picPartBox(800), H.picPartBox(5000), H.picPartBox(null)] };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('w' => 228, 'h' => 285, 'scale' => 0.178125, 'box' => 298, 'page' => 1280, 'cut' => 1600), $out['size'], 'the picture: 1280 x 1600 at 228 wide, its box 13 more');
	pg_assert_same(array(true, true, false, true, false, true), $out['pic'], 'a page or a shared part with a tree gets a picture');
	pg_assert_same(array(298, 298, 0, 84, 0, 84), $out['thumb'], 'a page\'s box is the cut\'s; a shared part\'s the sketch strip until measured');
	pg_assert_same(array(44 + 298 + 10, 44 + 298 + 10, 44 + 30 + 10, 44 + 84 + 10, 44 + 30 + 10, 44 + 84 + 10), $out['h'], 'the head, the box and the padding: no rows');
	pg_assert_same(array(156, 44 + 156 + 10, 298), $out['part'], 'a measured part at its own height, at most the cut');
	pg_assert_same(array(84, 84, 156, 298, 84), $out['box'], 'a part\'s box: at least the strip, at most the cut');
}

// A link's rectangle read from the picture, in units of the picture inside
// its box: scaled from page pixels, cut at the cut; the first element seen
// is taken. Not seen: under the cut, of no size, outside the page's width,
// not written (a menu or region has no marker). A page frame reads no
// shared component's marker; a shared frame only its own.
function test_proto_hotspots_mark_rects_in_frame_units()
{
	$rows = array(
		array('port' => 'h0', 'nodeId' => 'a', 'source' => 'href'),
		array('port' => 'h1', 'nodeId' => 't', 'source' => 'text', 'index' => 1),
		array('port' => 'h2', 'nodeId' => 'm', 'source' => 'menu'),
		array('port' => 'h3', 'nodeId' => 'b', 'source' => 'btn'),
		array('port' => 'h4', 'nodeId' => 'c', 'source' => 'href'),
		array('port' => 'h5', 'nodeId' => 'd', 'source' => 'attrs'),
	);
	$marks = array(
		array('pic' => 'a', 'left' => 640, 'top' => 160, 'w' => 320, 'h' => 80),
		array('pic' => 'a', 'left' => 0, 'top' => 0, 'w' => 10, 'h' => 10),
		array('pic' => 't.1', 'left' => 5, 'top' => 5, 'w' => 0, 'h' => 0),
		array('pic' => 't.1', 'left' => 0, 'top' => 1500, 'w' => 100, 'h' => 200),
		array('pic' => 'b', 'left' => 0, 'top' => 1600, 'w' => 80, 'h' => 20),
		array('pic' => 'c', 'left' => -200, 'top' => 10, 'w' => 100, 'h' => 20),
		array('pic' => 's3:d', 'left' => 0, 'top' => 10, 'w' => 100, 'h' => 20),
	);
	$out = proto_hotspots_test_node('out = { page: H.picRects(' . proto_hotspots_test_js($rows) . ', ' . proto_hotspots_test_js($marks) . ', 0),'
		. ' shared: H.picRects([{ port: "h0", nodeId: "d", source: "attrs" }, { port: "h1", nodeId: "a", source: "href" }], ' . proto_hotspots_test_js($marks) . ', 3), none: H.picRects(null, null, 0) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'h0' => array('x' => 114, 'y' => 28.5, 'w' => 57, 'h' => 14.25),
		'h1' => array('x' => 0, 'y' => 267.19, 'w' => 17.81, 'h' => 17.81),
	), $out['page'], 'a and the second element of t.1 (cut at 1600) are seen; the rest are not');
	pg_assert_same(array('h0' => array('x' => 0, 'y' => 1.78, 'w' => 17.81, 'h' => 3.56)), $out['shared'], 'a shared frame reads its own markers only');
	pg_assert_same(array(), $out['none'], 'nothing read');
}

// Where an arrow leaves a frame: by the side facing its target, at the
// mark's height (left, right) or across from it (top, bottom); a link the
// picture cannot show leaves from the foot; before the picture has loaded,
// from the middle of the box.
function test_proto_hotspots_mark_port_side()
{
	$frame = array('x' => 0, 'y' => 0, 'w' => 248, 'h' => 352, 'thumb' => 298);
	$rect = array('x' => 114, 'y' => 28.5, 'w' => 57, 'h' => 14.25);
	$f = proto_hotspots_test_js($frame);
	$r = proto_hotspots_test_js($rect);
	$out = proto_hotspots_test_node('var t = { right: { x: 400, y: 0, w: 248, h: 352 }, left: { x: -400, y: 300, w: 248, h: 352 }, below: { x: 100, y: 500, w: 248, h: 352 }, above: { x: -100, y: -500, w: 200, h: 36 } };'
		. ' out = { right: H.markPort(' . $f . ', ' . $r . ', t.right), left: H.markPort(' . $f . ', ' . $r . ', t.left), below: H.markPort(' . $f . ', ' . $r . ', t.below), above: H.markPort(' . $f . ', ' . $r . ', t.above),'
		. ' self: H.markPort(' . $f . ', ' . $r . ', ' . $f . '), none: H.markPort(' . $f . ', ' . $r . ', null),'
		. ' foot: H.markPort(' . $f . ', null, t.right), footDown: H.markPort(' . $f . ', null, t.below),'
		. ' early: H.markPort(' . $f . ', undefined, t.left), bare: H.markPort({ x: 0, y: 0, w: 248, h: 84, thumb: 0 }, undefined, t.right) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('x' => 248, 'y' => 85.63, 'side' => 'right'), $out['right'], 'right of the frame: from its right edge at the mark\'s middle');
	pg_assert_same(array('x' => 0, 'y' => 85.63, 'side' => 'left'), $out['left'], 'left of it: its left edge');
	pg_assert_same(array('x' => 152.5, 'y' => 352, 'side' => 'bottom'), $out['below'], 'in its column below: the bottom edge under the mark');
	pg_assert_same(array('x' => 152.5, 'y' => 0, 'side' => 'top'), $out['above'], 'in its column above: the top edge over the mark');
	pg_assert_same(array('x' => 248, 'y' => 85.63, 'side' => 'right'), $out['self'], 'to its own frame: right');
	pg_assert_same(array('x' => 248, 'y' => 85.63, 'side' => 'right'), $out['none'], 'no target: right');
	pg_assert_same(array('x' => 248, 'y' => 324, 'side' => 'right'), $out['foot'], 'not seen: from the foot on the fade');
	pg_assert_same(array('x' => 124, 'y' => 352, 'side' => 'bottom'), $out['footDown'], 'the foot\'s middle, down');
	pg_assert_same(array('x' => 0, 'y' => 193, 'side' => 'left'), $out['early'], 'no picture yet: the middle of the box');
	pg_assert_same(array('x' => 248, 'y' => 42, 'side' => 'right'), $out['bare'], 'a frame with no box: its middle');
}

// An arrow's leg inside its frame: from the middle of its link's mark to
// the port markPort() gives on the frame's edge, level with the mark on a
// side edge, under it on the bottom; a link with no mark has none.
function test_proto_hotspots_mark_leg_from_the_mark_to_the_edge()
{
	$frame = proto_hotspots_test_js(array('x' => 0, 'y' => 0, 'w' => 248, 'h' => 352, 'thumb' => 298));
	$r = proto_hotspots_test_js(array('x' => 114, 'y' => 28.5, 'w' => 57, 'h' => 14.25));
	$out = proto_hotspots_test_node('var t = { right: { x: 400, y: 0, w: 248, h: 352 }, below: { x: 100, y: 500, w: 248, h: 352 } };'
		. ' out = { right: H.markLeg(' . $r . ', H.markPort(' . $frame . ', ' . $r . ', t.right)), below: H.markLeg(' . $r . ', H.markPort(' . $frame . ', ' . $r . ', t.below)),'
		. ' foot: H.markLeg(null, H.markPort(' . $frame . ', null, t.right)), early: H.markLeg(undefined, H.markPort(' . $frame . ', undefined, t.right)), noPort: H.markLeg(' . $r . ', null) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('x1' => 152.5, 'y1' => 85.63, 'x2' => 248, 'y2' => 85.63), $out['right'], 'from the mark\'s middle across to the right edge, level with it');
	pg_assert_same(array('x1' => 152.5, 'y1' => 85.63, 'x2' => 152.5, 'y2' => 352), $out['below'], 'down to the bottom edge under it');
	pg_assert_same(null, $out['foot'], 'a link under the cut leaves from the foot: no leg');
	pg_assert_same(null, $out['early'], 'no picture yet: no leg');
	pg_assert_same(null, $out['noPort'], 'no port: no leg');
}

// The view draws the leg of each arrow shown in its frame, in the arrow's
// colour, after the core routes it, and lifts and fades it with the arrow.
function test_proto_hotspots_view_draws_the_leg_on_the_frame()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_graph_canvas.js');

	pg_assert_contains("_sdProtoLegsSoon();\n        return _sdProtoPortAt(item, port);", $source, 'every route of an arrow redraws the legs');
	pg_assert_contains("var leg = H.markLeg(rects[e.port], _sdProtoPortAt(from, e.port));", $source, 'the leg ends where the arrow leaves the frame');
	pg_assert_contains("if (!group || window.getComputedStyle(group).display === 'none') return;", $source, 'only the arrows shown have a leg');
	pg_assert_contains("var state = list.contains('pgc-edge-in') ? 'in' : (list.contains('pgc-edge-faint') ? 'faint' : 'out');", $source, 'the leg takes its arrow\'s state');
	pg_assert_contains("ui.boxes.classList.toggle('sd-proto-lifting', !!group);", $source, 'the pointer lifts the leg with its arrow');
	pg_assert_contains("if (leg) leg.classList.add('sd-proto-leg-lift');", $source, 'the lifted arrow\'s leg is drawn thicker');
	pg_assert_contains("ui.boxes.classList.toggle('sd-proto-drawing', !!on);", $source, 'the legs fade while an arrow is drawn');
	pg_assert_false(strpos($core, 'sd-proto') !== false, 'the core knows nothing of the view');
	foreach (array('.sd-proto-legs {', '.sd-proto-leg-out .sd-proto-leg-line', '.sd-proto-leg-in .sd-proto-leg-line', '.sd-proto-leg.sd-proto-leg-broken .sd-proto-leg-line', '.sd-proto .pgc-boxes.sd-proto-lifting .sd-proto-leg:not(.sd-proto-leg-lift)', '.sd-proto .pgc-boxes.sd-proto-drawing .sd-proto-leg') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The view puts the marks on a loaded picture, starts each arrow at its
// mark (portAt), draws a shared part's own picture and lays the frames out
// again once a part is measured; the link rows are gone from the frames.
function test_proto_hotspots_view_marks_on_the_picture()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains('portAt: function (item, name) { return item.rows ? _sdProtoPort(item, name) : null; },', $source, 'an arrow leaves where markPort() says');
	pg_assert_contains('return window.PGProtoHotspots.markPort(item, rects ? (rects[port] || null) : undefined, to ? _sdProto.byId[to] : null);', $source, 'the mark, the foot or the middle, by the side facing the target');
	pg_assert_contains('var rects = H.picRects(item.rows, pic.marks, item.sharedId, pic.cut);', $source, 'the marks are read from the picture');
	pg_assert_contains('canvas.reroute([item.id]);', $source, 'the frame\'s arrows move to its marks once loaded');
	pg_assert_contains('var mark = window.PGProtoHotspots.markState(_sdProto.layout, id);', $source, 'which marks show follows the selected frame');
	pg_assert_contains("children: [{ _id: 'pic-part', type: 'shared_ref', props: { sharedId: item.sharedId }, children: [] }] };", $source, 'a shared part is drawn alone');
	pg_assert_contains('if (H.picPartBox(height) !== item.thumb) _sdProtoPicSettle();', $source, 'a measured part gets its own height');
	pg_assert_false(strpos($source, "_sdProtoEl('div', 'sd-proto-row ") !== false, 'no link rows on a frame');
	foreach (array('.sd-proto-hots', '.sd-proto-hot.sd-proto-mark-broken', '.sd-proto-hot.sd-proto-hot-shared') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// After a pan or zoom, the pictures near the view come back: a frame in
// view is never left a sketch once the queue is empty while no more frames
// are near than the cap; past the cap, the nearest first, as the cap drops.
function test_proto_hotspots_picture_refill_after_the_view_moves()
{
	$out = proto_hotspots_test_node('var b = [{ id: "far", x: 2000, y: 0, w: 100, h: 100 }, { id: "mid", x: 400, y: 0, w: 100, h: 100 }, { id: "in", x: 0, y: 0, w: 100, h: 100 }, { id: "live", x: 50, y: 0, w: 100, h: 100 }]; var v = { x: 0, y: 0, w: 100, h: 100 };'
		. ' out = { all: H.picRefill(b, v, { live: true }, 48), capped: H.picRefill(b, v, { live: true }, 2), none: H.picRefill(b, v, {}, 0), empty: H.picRefill([], v, {}, 48) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('in', 'mid', 'far'), $out['all'], 'under the cap every frame near the view that is not alive comes back, nearest first');
	pg_assert_same(array('in'), $out['capped'], 'past the cap only the nearest, the alive one counted');
	pg_assert_same(array(), $out['none'], 'a cap of none');
	pg_assert_same(array(), $out['empty'], 'nothing near');
}

// How many pictures live follows the zoom: as many frames as can stand
// within the observer's margin of the view, at most the cap; fewer when each
// is large, none below 15 %, where every frame shows its sketch.
function test_proto_hotspots_pictures_alive_follow_the_zoom()
{
	$out = proto_hotspots_test_node('var v = { w: 1440, h: 900 };'
		. ' out = { one: H.picAlive(1, v, 48, 200), two: H.picAlive(2, v, 48, 200), four: H.picAlive(4, v, 48, 200), half: H.picAlive(0.5, v, 48, 200),'
		. ' edge: H.picAlive(0.15, v, 48, 200), below: H.picAlive(0.149, v, 48, 200), zero: H.picAlive(0, v, 48, 200), bad: H.picAlive("x", v, 48, 200),'
		. ' small: H.picAlive(1, { w: 300, h: 200 }, 48, 0), noView: H.picAlive(1, null, 48, 200), noCap: H.picAlive(1, v, 0, 200), far: H.PIC_FAR };');

	if ($out === null) {
		return;
	}

	pg_assert_same(28, $out['one'], 'at 100 %: seven columns of four rows near a 1440 x 900 view');
	pg_assert_same(12, $out['two'], 'larger frames: fewer alive');
	pg_assert_same(6, $out['four'], 'larger still: fewer still');
	pg_assert_same(48, $out['half'], 'small frames: the cap');
	pg_assert_same(48, $out['edge'], 'at 15 %: still the cap');
	pg_assert_same(0, $out['below'], 'below 15 %: none, every frame shows its sketch');
	pg_assert_same(0, $out['zero'], 'no zoom: none');
	pg_assert_same(0, $out['bad'], 'a zoom that is no number: none');
	pg_assert_same(4, $out['small'], 'a small view without a margin: two columns of two rows');
	pg_assert_same(6, $out['noView'], 'no view: the margin alone, three columns of two rows');
	pg_assert_same(0, $out['noCap'], 'a cap of none');
	pg_assert_same(0.15, $out['far'], 'the zoom below which no picture lives');
}

// The view applies that cap: a picture past it goes back to its sketch as
// soon as the move ends, the refill asks for no more than it, and far away
// no picture starts loading.
function test_proto_hotspots_view_pictures_alive_by_zoom()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));

	$bodies = array();

	foreach (array('_sdProtoPicMax', '_sdProtoPicSoon', '_sdProtoPicPump', '_sdProtoPicCap') as $name) {
		$start = strpos($source, '    function ' . $name . '() {');
		$bodies[$name] = ($start !== false) ? substr($source, $start, strpos($source, "\n    }\n", $start) - $start) : '';
	}

	pg_assert_contains('window.PGProtoHotspots.picAlive(', $bodies['_sdProtoPicMax'], 'the cap is read from the zoom');
	pg_assert_contains('if (ids.length <= max || !_sdProto.ui) return;', $bodies['_sdProtoPicCap'], 'the cap drops past the zoom\'s count');
	pg_assert_contains('order.slice(max)', $bodies['_sdProtoPicCap'], 'the farthest past it go back to their sketch');
	pg_assert_contains("_sdProtoPicCap();\n            });", $bodies['_sdProtoPicSoon'], 'when the move ends the cap applies at once, after the view is written');
	pg_assert_contains('P.live, _sdProtoPicMax());', $bodies['_sdProtoPicSoon'], 'the refill asks for no more than the cap');
	pg_assert_contains('if (_sdProtoMoving() || !_sdProtoPicMax()) return;', $bodies['_sdProtoPicPump'], 'far away no picture starts');
}

// Opening: the pictures' widgets asked for in batches of at most
// PIC_BATCH, each picture's answer read back by its place; the documents
// built in idle time nearest the view first, the ones built skipped.
function test_proto_hotspots_picture_widgets_batched_and_built_in_idle_time()
{
	$out = proto_hotspots_test_node('var b = [{ id: "far", x: 2000, y: 0, w: 100, h: 100 }, { id: "mid", x: 400, y: 0, w: 100, h: 100 }, { id: "in", x: 0, y: 0, w: 100, h: 100 }]; var v = { x: 0, y: 0, w: 100, h: 100 };'
		. ' var ok = { status: "success", batch: [{ "4": "<nav>a</nav>" }, [], "x"] };'
		. ' out = { max: H.PIC_BATCH, split: H.picBatches([1, 2, 3, 4, 5], 2), one: H.picBatches([1, 2], 12), whole: H.picBatches([1, 2, 3], 0).length, none: H.picBatches(null, 2),'
		. ' first: H.picBatchHtml(ok, 0), empty: H.picBatchHtml(ok, 1), bad: H.picBatchHtml(ok, 2), past: H.picBatchHtml(ok, 3), failed: H.picBatchHtml({ status: "error", batch: [{ "4": "a" }] }, 0), nothing: H.picBatchHtml(null, 0),'
		. ' order: H.picPrepOrder(b, v, {}), left: H.picPrepOrder(b, v, { "in": true, far: true }), all: H.picPrepOrder(b, v, { "in": 1, mid: 1, far: 1 }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(12, $out['max'], 'at most twelve pictures a request');
	pg_assert_same(array(array(1, 2), array(3, 4), array(5)), $out['split'], 'cut into batches in the order asked');
	pg_assert_same(array(array(1, 2)), $out['one'], 'fewer than the most: one request');
	pg_assert_same(1, $out['whole'], 'no size given: batches of PIC_BATCH');
	pg_assert_same(array(), $out['none'], 'nothing asked: no request');
	pg_assert_same(array('4' => '<nav>a</nav>'), $out['first'], 'a picture\'s widgets by its place in the batch');
	pg_assert_same(array(), $out['empty'], 'a page whose widgets draw nothing');
	pg_assert_same(null, $out['bad'], 'an answer that is no widget map: the page is drawn without them');
	pg_assert_same(null, $out['past'], 'past the answer');
	pg_assert_same(null, $out['failed'], 'a failed request');
	pg_assert_same(null, $out['nothing'], 'no answer');
	pg_assert_same(array('in', 'mid', 'far'), $out['order'], 'built nearest the view first');
	pg_assert_same(array('mid'), $out['left'], 'a document built is not built again');
	pg_assert_same(array(), $out['all'], 'all built');
}

// The body of a member function of the designer source (empty when it is
// not there).
function proto_hotspots_test_fn_body($source, $name)
{
	$start = strpos($source, '    function ' . $name . '(');
	if ($start === false) {
		return '';
	}

	return substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
}

// A picture whose widget request failed is drawn without its widgets but
// never kept in the cache: made again it asks again (a kept one was drawn
// without its widgets until its markup changed).
function test_proto_hotspots_view_failed_widgets_not_cached()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$make = proto_hotspots_test_fn_body($source, '_sdProtoPicMake');

	pg_assert_contains('var show = function (doc, keep) {', $make, 'show() is told whether to keep the document');
	pg_assert_contains('if (keep !== false) P.cache[item.id] = { key: key, doc: doc };', $make, 'only a kept document goes into the cache');
	pg_assert_contains("show(gen === P.gen ? H.picDoc(_sdPreviewDocHtml(html || {}, raw, null, input.page)) : '', html !== null);", $make, 'a failed widget answer is not kept');
}

// The core reads the view before it writes the layer's transform, so the
// cap after a zoom to a frame or Fit measured the boxes where the old view
// put them and dropped the pictures nearest the new view: it runs once the
// call that moved the view has returned, once for all its reads.
function test_proto_hotspots_view_cap_after_the_view_is_written()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$soon = proto_hotspots_test_fn_body($source, '_sdProtoPicSoon');

	pg_assert_false(strpos($soon, "\n        _sdProtoPicCap();\n") !== false, 'no cap in the middle of the core\'s apply()');
	pg_assert_contains('Promise.resolve().then(function () {', $soon, 'the cap waits for the transform');
	pg_assert_contains('if (gen === P.gen && _sdProto.open && !_sdProtoMoving()) _sdProtoPicCap();', $soon, 'not after a redraw, a close or a new gesture');
}

// A picture of a page that is not the open tab draws its comments widget
// with that page's own comment settings, not the open tab's (the open
// tab's switch turned the thread off or on in every picture).
function test_proto_hotspots_view_picture_comment_settings_of_its_page()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$input = proto_hotspots_test_fn_body($source, '_sdProtoPicInput');
	$payload = proto_hotspots_test_fn_body($source, '_sdPreviewWidgetPayload');
	$values = proto_hotspots_test_fn_body($source, '_sdCommentSettingsValues');

	pg_assert_contains('var tab = item.kind === \'shared\' ? _pgPageByKey(_sdProtoFrameTab(item)) : _pgPageByKey(item.key);', $input, 'the tab the picture draws');
	pg_assert_contains('_sdPreviewWidgetPayload(raw, item.pageId || (tab && tab.page_id) || 0, tab);', $input, 'its settings go with its widgets');
	pg_assert_contains('payload.comment_settings = _sdCommentSettingsValues(tab);', $payload, 'the payload takes the tab\'s settings');
	pg_assert_contains('var own = !!(tab && tab.key !== _activeKey);', $values, 'another tab than the open one');
	pg_assert_contains("out[k] = !own ? _getCmtVal(k) : (_PG_BOOL_FIELDS[k] ? (tab[k] ? '1' : '0') : (tab[k] == null ? '' : String(tab[k])));", $values, 'read from the tab as its hidden fields would hold them, the open tab from its fields');
}

// While the view moves the pictures stand still: no picture starts loading,
// the refill, the marks' reach and sd-proto-farthest wait for the end (the
// core reads the view once more then), and a picture's box is contained.
function test_proto_hotspots_view_pictures_wait_while_moving()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("    function _sdProtoMoving() {\n        return !!(_sdProto.canvas && _sdProto.canvas.view.moving());\n    }", $source, 'the view asks the core whether it moves');

	foreach (array('_sdProtoPicSoon', '_sdProtoPicPump', '_sdProtoZoomSoon') as $name) {
		$start = strpos($source, '    function ' . $name . '() {');
		$body = ($start !== false) ? substr($source, $start, strpos($source, "\n    }\n", $start) - $start) : '';

		pg_assert_contains('if (_sdProtoMoving()', $body, $name . '() waits while the view moves');
	}

	pg_assert_contains("if (ui.viewport && _sdProto.view && !_sdProtoMoving()) ui.viewport.classList.toggle('sd-proto-farthest', _sdProto.view.k < 0.15);", $source, 'the farthest names change when the move ends');
	pg_assert_contains('.sd-proto-pic { position: relative; contain: layout paint style; }', $css, 'a picture\'s box is contained');
}

// A link without words of its own is named by what its children show (a
// logo link: the icon has none, the name's text and a picture's alt do),
// not by its address; its own text, aria-label or alt still come first.
function test_proto_hotspots_link_named_by_its_children()
{
	$logo = array('_id' => 'l', 'type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '/anasayfa'), 'children' => array(
		array('_id' => 'i', 'type' => 'content', 'props' => array('contentType' => 'icon', 'icon' => 'bi-heart'), 'children' => array()),
		array('_id' => 's', 'type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'Clinic <b>Care</b>'), 'children' => array(
			array('_id' => 'g', 'type' => 'content', 'props' => array('contentType' => 'image', 'alt' => 'Logo'), 'children' => array()),
		)),
	));
	$own = $logo;
	$own['props']['ariaLabel'] = 'Home';
	$bare = array('_id' => 'b', 'type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '/x'), 'children' => array());
	$out = proto_hotspots_test_node('out = [H.collect(' . proto_hotspots_test_js(array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array($logo, $own, $bare))) . ').hotspots.map(function (h) { return h.label; })];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Clinic Care Logo', 'Home', ''), $out[0], 'the children\'s words, its own first, nothing for a bare link (the address stands in)');
}

// Drawing from a mark: a press on an arrow's head re-points
// it within 14 screen pixels at any zoom; the keys of a mark.
function test_proto_hotspots_head_and_mark_keys()
{
	$out = proto_hotspots_test_node('var e = { x: 100, y: 100 };'
		. ' out = { near: [H.nearHead(e, { x: 110, y: 100 }, 1), H.nearHead(e, { x: 115, y: 100 }, 1), H.nearHead(e, { x: 120, y: 100 }, 0.5), H.nearHead(e, { x: 110, y: 100 }, 2), H.nearHead(null, e, 1)],'
		. ' keys: [{ key: "Enter" }, { key: " " }, { key: "l" }, { key: "L" }, { key: "l", ctrlKey: true }, { key: "ContextMenu" }, { key: "F10", shiftKey: true }, { key: "F10" }, { key: "x" }, null].map(function (e) { return H.markKey(e); }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, false), $out['near'], 'within 14 screen pixels of the head, by the zoom');
	pg_assert_same(array('pick', 'pick', 'menu', 'menu', '', 'menu', 'menu', '', '', ''), $out['keys'], 'Enter and Space pick, L and the menu key open the target menu');
}

// Drawing from a mark: a mark's drag and an arrow head's
// drag become the core's connect once they move; the selected frame's
// marks take Tab, Enter and L; the pointer on a mark or a row lifts its
// arrow.
function test_proto_hotspots_view_draws_from_a_mark()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("if ((drag.kind !== 'row' && drag.kind !== 'head') || !drag.link) return;", $source, 'a mark or a head turns into a drawn arrow only once it moves');
	pg_assert_contains("drag.kind = 'connect';", $source, 'the core draws it, lights its targets and calls connected()');
	pg_assert_contains("if (done.kind === 'row' && !done.moved && event.type === 'pointerup') _sdProtoPickRow(done.row);", $source, 'a click on a mark still picks its link');
	pg_assert_contains('if (!H.nearHead({ x: end.x, y: end.y }, at, k)) return;', $source, 'a press within reach of an arrow\'s head takes the nearest one');
	pg_assert_contains('var act = hot ? window.PGProtoHotspots.markKey(event, _sdKeyLetter(event)) : \'\';', $source, 'a mark\'s keys');
	pg_assert_contains("return link ? _sdProtoMenuOpen(link.frame, link.port, hot) : false;", $source, 'L on a mark opens its target menu');
	pg_assert_contains("if (el && state === 'own') el.tabIndex = 0;", $source, 'Tab reaches only the selected frame\'s marks');
	pg_assert_contains('_sdProtoLift(id || \'\');', $source, 'the pointer lifts an arrow');
	pg_assert_false(strpos($source, "var dot = canvas.port('out', row.port);") !== false, 'no port dot: the whole mark draws');
	pg_assert_contains('_sdProtoDrawing(true);', $source, 'while an arrow is drawn the others fade');
	pg_assert_contains("window.addEventListener(type, function () { if (_sdProto.drawing) _sdProtoDrawing(false); }, true);", $source, 'and come back when it is let go');
	pg_assert_contains('var at = window.PGProtoHotspots.menuPlace(', $source, 'the target menu is placed inside the canvas');
	pg_assert_contains('.sd-proto .pgc-edges.sd-proto-drawing .pgc-edge-temp {', $css, 'the drawn arrow at full strength');
	foreach (array('.sd-proto-hot:focus-visible', '.sd-proto .pgc-edges.sd-proto-lifting .pgc-edge:not(.sd-proto-edge-lift)') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The target menu stays inside the canvas under the view's bar: under its
// mark when there is room, else above it, else beside it, clamped; never
// over the bar's zoom controls.
function test_proto_hotspots_menu_inside_the_canvas()
{
	$out = proto_hotspots_test_node('var area = { left: 0, top: 40, right: 600, bottom: 440 }, menu = { w: 260, h: 200 };'
		. ' out = { below: H.menuPlace({ left: 100, top: 60, right: 140, bottom: 80 }, menu, area),'
		. ' above: H.menuPlace({ left: 100, top: 300, right: 140, bottom: 320 }, menu, area),'
		. ' beside: H.menuPlace({ left: 100, top: 230, right: 140, bottom: 250 }, menu, area),'
		. ' left: H.menuPlace({ left: 500, top: 230, right: 540, bottom: 250 }, menu, area),'
		. ' edge: H.menuPlace({ left: 480, top: 60, right: 520, bottom: 80 }, menu, area),'
		. ' tall: H.menuPlace({ left: 100, top: 230, right: 140, bottom: 250 }, { w: 260, h: 500 }, area) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('left' => 100, 'top' => 82), $out['below'], 'under the mark when there is room');
	pg_assert_same(array('left' => 100, 'top' => 98), $out['above'], 'above it when not, never above the canvas\'s top');
	pg_assert_same(array('left' => 142, 'top' => 230), $out['beside'], 'beside it when neither fits');
	pg_assert_same(array('left' => 238, 'top' => 230), $out['left'], 'on its left when the right has no room');
	pg_assert_same(array('left' => 336, 'top' => 82), $out['edge'], 'clamped inside the canvas\'s width');
	pg_assert_same(array('left' => 142, 'top' => 44), $out['tall'], 'a menu taller than the canvas starts at its top');
}

// An empty link: its address is empty or '#' alone; '#name' stays an
// anchor, a toggle is no link at all, a link kept by page id reads its page.
// An empty link gets no chip and no arrow.
function test_proto_hotspots_empty_links_marked()
{
	$pages = array(array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => array('_id' => 'r', 'type' => 'root', 'children' => array(
		array('_id' => 'e1', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Blank', 'href' => ''), 'children' => array()),
		array('_id' => 'e2', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Hash', 'href' => '#'), 'children' => array()),
		array('_id' => 'a1', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Top', 'href' => '#top'), 'children' => array()),
		array('_id' => 't1', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Menu', 'href' => '#', '_attrs' => array(array('name' => 'data-bs-toggle', 'value' => 'collapse'))), 'children' => array()),
		array('_id' => 'b1', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Kept', 'href' => '#', '_bindings' => array('href' => '__page_link'), '_bindParams' => array('href' => array('page_id' => 1))), 'children' => array()),
		array('_id' => 'x1', 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'See <a href="#">this</a> and <a href=" # ">that</a>'), 'children' => array()),
	))));
	$out = proto_hotspots_test_node('var read = ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ';'
		. ' var m = H.mark(H.design(' . proto_hotspots_test_js($pages) . ', {}), read, [{ key: "p1", page_id: 1, page_name: "home" }]);'
		. ' var l = H.layout(m, {});'
		. ' out = { marks: m.pages[0].hotspots.map(function (h) { return h.nodeId + (h.source === "text" ? "." + h.index : "") + " " + h.mark; }), edges: l.edges.map(function (e) { return e.id; }), chips: l.chips.map(function (c) { return c.mark; }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('e1 empty', 'e2 empty', 'a1 anchor', 'b1 tab', 'x1.0 empty', 'x1.1 empty'), $out['marks'], 'empty and \'#\' are empty, \'#top\' an anchor, the toggle no link, the kept link its page');
	pg_assert_same(array('p:p1|h2', 'p:p1|h3'), $out['edges'], 'no arrow from an empty link');
	pg_assert_same(array('anchor'), $out['chips'], 'and no chip');
}

// The problems of a design: broken links, empty links with
// each frame's count, the pages nothing reaches. A page reached only by a
// shared part's link is reached; the Start page never counts, linked or
// not; shared parts and chips are never unreached. "To check" is empty
// links plus unreached pages.
function test_proto_hotspots_problems_of_a_design()
{
	$laid = array(
		'start' => 'p:a',
		'frames' => array(
			array('id' => 'p:a', 'kind' => 'page', 'name' => 'Home', 'rows' => array(array('port' => 'h0', 'label' => 'Go', 'href' => '', 'mark' => 'empty'), array('port' => 'h1', 'label' => 'Old', 'href' => '/old', 'mark' => 'broken'), array('port' => 'h2', 'label' => 'B', 'href' => '/b', 'mark' => 'tab'))),
			array('id' => 'p:b', 'kind' => 'page', 'name' => 'B', 'rows' => array(array('port' => 'h0', 'label' => 'More', 'href' => '#', 'mark' => 'empty'), array('port' => 'h1', 'label' => 'Self', 'href' => '/b', 'mark' => 'tab'))),
			array('id' => 'p:c', 'kind' => 'page', 'name' => 'C', 'rows' => array()),
			array('id' => 'p:d', 'kind' => 'page', 'name' => 'D', 'rows' => array(array('port' => 'h0', 'label' => 'To B', 'href' => '/b', 'mark' => 'tab'))),
			array('id' => 's:5', 'kind' => 'shared', 'name' => 'Header', 'rows' => array(array('port' => 'h0', 'label' => 'C', 'href' => '/c', 'mark' => 'tab'), array('port' => 'h1', 'label' => 'Cart', 'href' => '', 'mark' => 'empty'))),
		),
		'chips' => array(array('id' => 'c:0', 'kind' => 'chip', 'mark' => 'broken')),
		'edges' => array(
			array('id' => 'p:a|h1', 'from' => 'p:a', 'port' => 'h1', 'to' => 'c:0'),
			array('id' => 'p:a|h2', 'from' => 'p:a', 'port' => 'h2', 'to' => 'p:b'),
			array('id' => 'p:b|h1', 'from' => 'p:b', 'port' => 'h1', 'to' => 'p:b'),
			array('id' => 'p:d|h0', 'from' => 'p:d', 'port' => 'h0', 'to' => 'p:b'),
			array('id' => 's:5|h0', 'from' => 's:5', 'port' => 'h0', 'to' => 'p:c'),
		),
	);
	$unlinked = $laid;
	$unlinked['edges'] = array($laid['edges'][1]);
	$out = proto_hotspots_test_node('var l = ' . proto_hotspots_test_js($laid) . ', u = ' . proto_hotspots_test_js($unlinked) . ';'
		. ' var p = H.problemsOf(l), q = H.problemsOf(u);'
		. ' out = { unreached: p.unreached, empty: p.empty.list.map(function (e) { return e.frame + "|" + e.port + " " + e.label; }), count: p.empty.count, broken: p.broken.list.length, check: p.check,'
		. ' unlinked: q.unreached, none: H.problemsOf(null) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p:d'), $out['unreached'], 'D: nothing leads there; C is reached by the shared part; B by Home; Home is the start');
	pg_assert_same(array('p:a|h0 Go', 'p:b|h0 More', 's:5|h1 Cart'), $out['empty'], 'every empty link, a shared part\'s too');
	pg_assert_same(array('p:a' => 1, 'p:b' => 1, 's:5' => 1), $out['count'], 'each frame\'s amber count');
	pg_assert_same(1, $out['broken'], 'the broken links as before');
	pg_assert_same(4, $out['check'], '"N to check": three empty links and one page');
	pg_assert_same(array('p:c', 'p:d'), $out['unlinked'], 'without links the pages but the start are unreached; a self link reaches nothing');
	pg_assert_same(array('broken' => array('list' => array(), 'count' => array()), 'empty' => array('list' => array(), 'count' => array()), 'unreached' => array(), 'check' => 0), $out['none'], 'nothing laid out');
}

// What to check in the view: the bar's amber "N to check",
// the problems list's three groups, a frame's amber count and "No link
// leads here", a link without a target saying so in the list; all amber.
function test_proto_hotspots_view_what_to_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("if (issues.check) parts.push(_sdT('{var:1} to check', issues.check));", $source, '"N to check" on the bar\'s Problems button');
	pg_assert_contains("map.appendChild(ui.status);\n        map.appendChild(ui.problemsBtn);", $source, 'after the count in the canvas bar\'s Prototype mode');
	foreach (array("group(_sdT('Broken links'), 'sd-proto-problem-broken'", "group(_sdT('Pages no link leads to'), 'sd-proto-problem-unreached'", "group(_sdT('Links without a target'), 'sd-proto-problem-empty'") as $group) {
		pg_assert_contains($group, $source, 'a group of the problems list');
	}
	pg_assert_contains("if (!rows.length) return;", $source, 'an empty group left out');
	pg_assert_contains("var amber = _sdProtoEl('button', 'sd-proto-badge sd-proto-badge-empty', String(emptyHere));", $source, 'a frame\'s amber count beside the red one');
	pg_assert_contains("head.appendChild(_sdProtoEl('span', 'sd-proto-unreached', _sdT('No link leads here')));", $source, 'a page nothing reaches says so');
	pg_assert_contains("shows.state === 'empty' ? _sdT('No target') : ", $source, 'a read-only list row without a target says so');
	pg_assert_contains('.sd-bp-bar[data-fold="1"] .sd-bp-pcount,', $css, 'a link count that does not fit is left out whole: the bar folds it away first');
	pg_assert_contains('ui.status.parentNode.title = ui.status.textContent;', $source, 'its words stay in its zone\'s title');
	pg_assert_contains('.sd-bp-bar .sd-bp-pcount {', $css, 'never cut with an ellipsis');
	pg_assert_contains('.sd-proto-menu-head.sd-proto-problem-broken { color: #ff6b6b; }', $css, '"Broken links" in its button\'s red');
	foreach (array('.sd-proto-problems-btn.sd-proto-problems-warn {', '.sd-proto-badge.sd-proto-badge-empty', '.sd-proto-unreached {', '.sd-proto-hot.sd-proto-mark-empty', '.sd-proto-li-empty .sd-proto-li-to') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The links the designer's canvas marks (canvasMarks()): of the drawable
// links of a marked design, page frames first, then shared components, in
// document order, the broken ones with why they are broken and the ones
// without a target ('' or '#'). A link kept by a page that is gone is
// broken as 'kept'. A tab, a site page, an anchor, a toggle, a classic
// menu and a region's links get none. Without the map read (`known`
// false) a link cannot be called broken: only the empty ones are marked.
// The read is asked for the addresses but the empty ones and for the kept
// pages (canvasRequest()), never for a menu or a region.
function test_proto_hotspots_canvas_marks()
{
	$link = function ($id, $text, $href) {
		return array('_id' => $id, 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => $text, 'href' => $href), 'children' => array());
	};
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		$link('l1', 'Old', '/old'),
		$link('l2', 'Lost', '/nothing'),
		$link('l3', 'Blank', ''),
		array('_id' => 'l4', 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Buy'), 'children' => array()),
		array('_id' => 'l5', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Top', 'href' => '#top'), 'children' => array()),
		$link('l6', 'About', '/about'),
		$link('l7', 'Home', '/home'),
		array('_id' => 't1', 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'See <a href="/nothing">x</a>, <a href="/about">y</a>, <a href="#" data-bs-toggle="tab">t</a> and <a href="#">z</a>'), 'children' => array()),
		proto_hotspots_test_bound(10),
		array('_id' => 'm', 'type' => 'region', 'props' => array('regionType' => 'menu', 'regionName' => 'Gone'), 'children' => array()),
		array('_id' => 'f', 'type' => 'region', 'props' => array('regionType' => 'common', 'regionName' => 'Footer'), 'children' => array()),
		array('_id' => 's', 'type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array()),
	));
	$shared = array(5 => array('name' => 'Header', 'tree' => array('_id' => 'sr', 'type' => 'root', 'props' => array(), 'children' => array(
		$link('se', 'Cart', ''),
		$link('so', 'Gone', '/old'),
	))));
	$out = proto_hotspots_test_node('var read = ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', tabs = [{ key: "p1", page_id: 1, page_name: "home" }];'
		. ' var d = H.design([{ key: "p1", page_id: 1, page_name: "home", tree: ' . proto_hotspots_test_js($tree) . ' }], ' . proto_hotspots_test_js($shared) . ');'
		. ' var line = function (m) { return m.nodeId + " " + m.source + "." + m.index + " " + m.mark + (m.why ? " " + m.why : "") + (m.sharedId ? " @" + m.sharedId : ""); };'
		. ' var all = H.canvasMarks(H.mark(d, read, tabs), true);'
		. ' out = { known: all.map(line), first: all[0], unknown: H.canvasMarks(H.mark(d, {}, tabs), false).map(line), none: [H.canvasMarks(null, true), H.canvasMarks({ pages: [], shared: [] }, true)],'
		. ' request: H.canvasRequest(d), asked: d.request.menus.concat(d.request.regions), nothing: H.canvasRequest(null) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'l1 href.0 broken page',
		'l2 href.0 broken page',
		'l3 href.0 empty',
		'l4 btn.0 empty',
		't1 text.0 broken page',
		't1 text.3 empty',
		'b10 href.0 broken kept',
		'se href.0 empty @5',
		'so href.0 broken page @5',
	), $out['known'], 'the broken and the empty links, a shared component\'s with its id');
	pg_assert_same(array('nodeId' => 'l1', 'sharedId' => 0, 'source' => 'href', 'index' => 0, 'mark' => 'broken', 'label' => 'Old', 'href' => '/old', 'why' => 'page'), $out['first'], 'what a mark carries');
	pg_assert_same(array('l3 href.0 empty', 'l4 btn.0 empty', 't1 text.3 empty', 'se href.0 empty @5'), $out['unknown'], 'without the read only the empty links');
	pg_assert_same(array(array(), array()), $out['none'], 'nothing marked, nothing drawn');
	pg_assert_same(array('hrefs' => array('/old', '/nothing', '#top', '/about', '/home'), 'page_ids' => array(10), 'menus' => array(), 'regions' => array()), $out['request'], 'the read asked without the empty addresses, menus and regions');
	pg_assert_same(array('Gone', 'Footer'), $out['asked'], 'which the Prototype view asks');
	pg_assert_same(array('hrefs' => array(), 'page_ids' => array(), 'menus' => array(), 'regions' => array()), $out['nothing'], 'no design, nothing asked');
}

// The link counts of a page tab's tip, as the Prototype view's links
// panel counts them: the page's own links (a menu's items each), the links
// of the other pages and of the shared components opening it (never its
// own link to itself), and its own broken links; a shared component's
// links are its own frame's, not a page's.
function test_proto_hotspots_tab_counts()
{
	$tab = function ($node, $label, $key) {
		return array('nodeId' => $node, 'source' => 'href', 'href' => '/' . $key, 'label' => $label, 'mark' => 'tab', 'tab' => $key, 'draft' => false);
	};
	$marked = array(
		'pages' => array(
			array('key' => 'p1', 'name' => 'home', 'shared' => array(5), 'hotspots' => array(
				$tab('a', 'About', 'p2'),
				array('nodeId' => 'b', 'source' => 'btn', 'href' => 'https://x.org/', 'label' => '', 'mark' => 'external', 'tab' => '', 'draft' => false),
				array('nodeId' => 'm', 'source' => 'menu', 'name' => 'Top', 'links' => array(
					array('href' => '/home', 'label' => 'Home', 'mark' => 'tab', 'tab' => 'p1'),
					array('href' => '/about', 'label' => 'About', 'mark' => 'tab', 'tab' => 'p2'),
				)),
				array('nodeId' => 'g', 'source' => 'menu', 'name' => 'Gone', 'links' => null),
				array('nodeId' => 'e', 'source' => 'href', 'href' => '#', 'label' => 'Soon', 'mark' => 'empty', 'tab' => '', 'draft' => false),
			)),
			array('key' => 'p2', 'name' => 'about', 'shared' => array(5), 'hotspots' => array()),
			array('key' => 'p3', 'name' => '', 'shared' => array(), 'hotspots' => array($tab('c', 'Back', 'p2'), $tab('d', 'Lost', 'p9'))),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 2, 'loaded' => true, 'shared' => array(), 'hotspots' => array(
				$tab('h', 'Contact', 'p2'),
				array('nodeId' => 'i', 'source' => 'href', 'href' => '/old', 'label' => 'Old', 'mark' => 'broken', 'tab' => '', 'draft' => false),
			)),
		),
	);
	$link = function ($id, $text, $href) {
		return array('_id' => $id, 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => $text, 'href' => $href), 'children' => array());
	};
	$home = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array($link('x1', 'About', '/about'), $link('x2', 'Old', '/old'), $link('x3', 'Lost', '/nothing'), $link('x4', 'Mail', 'mailto:a@b.c')));
	$about = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array($link('y1', 'Home', '/home'), $link('y2', 'Home again', '/home'), $link('y3', 'Self', '/about')));
	$out = proto_hotspots_test_node('var m = ' . proto_hotspots_test_js($marked) . ', l = H.layout(m, {}), b = H.brokenOf(l);'
		. ' var panel = {}; ["p1", "p2", "p3"].forEach(function (k) { var one = H.listOf(l, "p:" + k); panel[k] = { out: one.outgoing.length, "in": one.incoming.length, broken: b.count["p:" + k] || 0 }; });'
		. ' var tabs = [{ key: "t1", page_id: 1, page_name: "home" }, { key: "t2", page_id: 2, page_name: "about" }];'
		. ' var d = H.design([{ key: "t1", page_id: 1, page_name: "home", tree: ' . proto_hotspots_test_js($home) . ' }, { key: "t2", page_id: 2, page_name: "about", tree: ' . proto_hotspots_test_js($about) . ' }], {});'
		. ' out = { counts: H.tabCounts(m), panel: panel, design: H.tabCounts(H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', tabs)),'
		. ' none: [H.tabCounts(null), H.tabCounts({ pages: [], shared: [] })] };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'p1' => array('out' => 6, 'in' => 0, 'broken' => 1),
		'p2' => array('out' => 0, 'in' => 4, 'broken' => 0),
		'p3' => array('out' => 2, 'in' => 0, 'broken' => 0),
	), $out['counts'], 'a menu\'s items each, no link to itself, the shared part\'s link in and its broken one its own, a link to no tab counted out only');
	pg_assert_same($out['panel'], $out['counts'], 'the counts of the Prototype view\'s links panel and its broken count');
	pg_assert_same(array(
		't1' => array('out' => 4, 'in' => 2, 'broken' => 2),
		't2' => array('out' => 3, 'in' => 1, 'broken' => 0),
	), $out['design'], 'from trees and the map read: a binned and an unknown page broken, two links in from one page counted each');
	pg_assert_same(array(array(), array()), $out['none'], 'no design, no counts');
}

// The editor's key back to the Prototype view: P alone, Shift and
// Caps Lock allowed; never with Ctrl, Alt or Meta, held down, in an IME
// composition or taken already, and never where it is typed or kept: a
// field, a text written in, a dialog, a menu or list, a note, the code
// editor, the view itself.
function test_proto_hotspots_back_key()
{
	$out = proto_hotspots_test_node('function el(tag, inside, editable) { return { tagName: tag, isContentEditable: !!editable, closest: function (sel) { return (inside && sel.split(", ").indexOf(inside) >= 0) ? {} : null; } }; }'
		. ' var body = el("BODY"), keys = function (e) { e.target = e.target || body; return H.backKey(e); };'
		. ' out = { key: H.BACK_KEY, yes: [{ key: "p" }, { key: "P", shiftKey: true }, { key: "p", target: el("DIV", ".sd-panel-left") }, { key: "p", target: { tagName: "DIV" } }].map(keys),'
		. ' no: [{ key: "p", ctrlKey: true }, { key: "p", altKey: true }, { key: "p", metaKey: true }, { key: "p", repeat: true }, { key: "p", isComposing: true }, { key: "p", defaultPrevented: true },'
		. ' { key: "o" }, { key: "n" }, { key: "l" }, { key: "Process" },'
		. ' { key: "p", target: el("INPUT") }, { key: "p", target: el("textarea") }, { key: "p", target: el("SELECT") }, { key: "p", target: el("P", "", true) },'
		. ' { key: "p", target: el("DIV", "dialog") }, { key: "p", target: el("DIV", "[role=\"dialog\"]") }, { key: "p", target: el("BUTTON", "[role=\"menu\"]") }, { key: "p", target: el("LI", "[role=\"listbox\"]") },'
		. ' { key: "p", target: el("DIV", ".sd-note-overlay") }, { key: "p", target: el("DIV", ".cm-editor") }, { key: "p", target: el("SPAN", "#sd-proto") }].map(keys),'
		. ' bad: [H.backKey(null), H.backKey({ key: "p" }), H.backKey({ key: "p", target: null })] };');

	if ($out === null) {
		return;
	}

	pg_assert_same('p', $out['key'], 'the key is P');
	pg_assert_same(array(true, true, true, true), $out['yes'], 'P alone or with Shift, in the editor outside a field');
	pg_assert_same(array_fill(0, 21, false), $out['no'], 'never with a modifier, held, composed, taken, another key, or where it is typed or kept');
	pg_assert_same(array(false, false, false), $out['bad'], 'no event or no target: no key');
}

// Where the key back takes the Prototype view: the selected
// element's row in its frame (a text's link by its index there, else the
// node's first row; a menu's item by its place among the node's rows), its
// frame alone for an element that is no link, nothing for a frame the view
// does not draw. linkSpot() of a row is found again as that row.
function test_proto_hotspots_back_to_the_link()
{
	$tab = function ($id, $href, $label, $tab, $source = 'href', $index = 0) {
		return array('nodeId' => $id, 'source' => $source, 'index' => $index, 'href' => $href, 'label' => $label, 'mark' => $tab === '' ? 'broken' : 'tab', 'tab' => $tab, 'draft' => false);
	};
	$marked = array(
		'pages' => array(
			array('key' => 'p1', 'name' => 'home', 'hotspots' => array(
				$tab('a', '/about', 'About', 'p2'),
				$tab('t', '/about', 'one', 'p2', 'text', 0),
				$tab('t', '/x', 'three', '', 'text', 2),
				array('nodeId' => 'm', 'source' => 'menu', 'name' => 'Top', 'links' => array(
					array('href' => '/home', 'label' => 'Home', 'mark' => 'tab', 'tab' => 'p1'),
					array('href' => '/about', 'label' => 'About us', 'mark' => 'tab', 'tab' => 'p2'),
				)),
			)),
			array('key' => 'p2', 'name' => 'about', 'hotspots' => array()),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 2, 'loaded' => true, 'hotspots' => array($tab('h', '/home', 'Logo', 'p1'))),
		),
	);
	$out = proto_hotspots_test_node('var l = H.layout(' . proto_hotspots_test_js($marked) . ', {});'
		. ' var at = function (frame, nodeId, index, nth) { var to = H.backTo(l, { frame: frame, nodeId: nodeId, index: index, nth: nth }); return to ? to.frame + " " + to.port : to; };'
		. ' var trip = []; l.frames.forEach(function (f) { f.rows.forEach(function (r) { var to = H.backTo(l, H.linkSpot(l, f.id, r.port)); trip.push(f.id + " " + r.port + (to && to.frame === f.id && to.port === r.port ? " ok" : " lost")); }); });'
		. ' out = { rows: l.frames[0].rows.map(function (r) { return r.port + " " + r.nodeId + " " + r.label; }),'
		. ' to: [at("p:p1", "a", -1, -1), at("p:p1", "t", -1, -1), at("p:p1", "t", 2, -1), at("p:p1", "t", 1, -1), at("p:p1", "t", 0, 1),'
		. ' at("p:p1", "m", -1, 1), at("p:p1", "m", -1, 7), at("p:p1", "m", 0, -1), at("s:5", "h", -1, -1)],'
		. ' frameOnly: [H.backTo(l, { frame: "p:p1", nodeId: "zz", index: -1, nth: -1 }), H.backTo(l, { frame: "p:p2", nodeId: "", index: -1, nth: -1 }), H.backTo(l, { frame: "p:p1" })],'
		. ' none: [H.backTo(l, { frame: "p:gone", nodeId: "a" }), H.backTo(l, null), H.backTo(null, { frame: "p:p1", nodeId: "a" }), H.backTo({}, { frame: "p:p1", nodeId: "a" })],'
		. ' spots: [H.linkSpot(l, "p:p1", "h2"), H.linkSpot(l, "p:p1", "h4"), H.linkSpot(l, "s:5", "h0"), H.linkSpot(l, "p:p1", "h9"), H.linkSpot(l, "p:gone", "h0"), H.linkSpot(null, "p:p1", "h0")], trip: trip };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('h0 a About', 'h1 t one', 'h2 t three', 'h3 m Home', 'h4 m About us'), $out['rows'], 'the page frame\'s rows');
	pg_assert_same(array('p:p1 h0', 'p:p1 h1', 'p:p1 h2', 'p:p1 h1', 'p:p1 h1', 'p:p1 h4', 'p:p1 h3', 'p:p1 h3', 's:5 h0'), $out['to'], 'a link, a text\'s first or picked link, a menu\'s item, a shared part\'s link');
	pg_assert_same(array(array('frame' => 'p:p1', 'port' => null), array('frame' => 'p:p2', 'port' => null), array('frame' => 'p:p1', 'port' => null)), $out['frameOnly'], 'an element that is no link: its frame alone');
	pg_assert_same(array(null, null, null, null), $out['none'], 'a frame the view does not draw, or nothing asked: nothing');
	pg_assert_same(array(
		array('frame' => 'p:p1', 'nodeId' => 't', 'index' => 2, 'nth' => 1, 'part' => 0),
		array('frame' => 'p:p1', 'nodeId' => 'm', 'index' => -1, 'nth' => 1, 'part' => 0),
		array('frame' => 's:5', 'nodeId' => 'h', 'index' => -1, 'nth' => 0, 'part' => 0),
		null, null, null,
	), $out['spots'], 'a row\'s spot: its node, a text link\'s index, its place among the node\'s rows');
	pg_assert_same(array('p:p1 h0 ok', 'p:p1 h1 ok', 'p:p1 h2 ok', 'p:p1 h3 ok', 'p:p1 h4 ok', 's:5 h0 ok'), $out['trip'], 'every row is found again from its spot');
}

// The editor's side of the key back: both key listeners (the
// editor's document and the canvas frame's) ask backKey() and open the
// view through _sdProtoBack(); the selection's spot, the link opened in
// the editor from the view kept, the pick once the load it opened draws,
// and the key in the shortcuts sheet.
function test_proto_hotspots_view_back_from_the_editor()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$back = proto_hotspots_test_designer_fn('_sdProtoBack');
	$spot = proto_hotspots_test_designer_fn('_sdProtoBackSpot');
	$pick = proto_hotspots_test_designer_fn('_sdProtoBackPick');
	$draw = proto_hotspots_test_designer_fn('_sdProtoDraw');
	$row = proto_hotspots_test_designer_fn('_sdProtoOpenRow');

	pg_assert_true($back !== '' && $spot !== '' && $pick !== '' && $draw !== '' && $row !== '', 'the functions are found');
	pg_assert_same(2, substr_count($source, 'if (window.PGProtoHotspots && window.PGProtoHotspots.backKey(e, _sdKeyLetter(e)) && _sdProtoBack()) {'), 'the editor\'s document and the canvas frame take the key');
	pg_assert_contains("if (document.body.classList.contains('sd-email-design')) return false;", $back, 'an e-mail design has no Prototype view: the key is left alone');
	pg_assert_contains('if (_sdProto.open) _sdProto.goTo = { spot: spot, seq: _sdProto.seq };', $back, 'the pick waits for the load the key opened');
	pg_assert_contains('_sdProtoBackPick(spot);', $back, 'in an open view the link is picked at once');
	pg_assert_contains('var s = _sdInnerSel();', $spot, 'a link picked inside a text');
	pg_assert_contains("return { frame: sid ? 's:' + sid : 'p:' + _activeKey, nodeId: String(node._id), index: index, nth: -1 };", $spot, 'the open page\'s frame or the shared component\'s');
	pg_assert_contains('window.PGProtoHotspots.backTo(_sdProto.layout, spot)', $pick, 'the row found by the pure module');
	pg_assert_contains('_sdProtoPick(to.frame, to.port, true);', $pick, 'picked as a click on its mark picks it');
	pg_assert_contains('canvas.view.reveal(item);', $pick, 'its frame brought into view');
	pg_assert_contains('if (goTo && goTo.seq === _sdProto.seq) _sdProtoBackPick(goTo.spot);', $draw, 'the drawing of that load picks it');
	pg_assert_contains('_sdProto.back = window.PGProtoHotspots.linkSpot(_sdProto.layout, frameId, port);', $row, 'the link opened in the editor is kept');
	pg_assert_contains("['P',                   _sdT('Show the selected link in the Prototype view')]", $source, 'the key in the shortcuts sheet');
}

// The tab's tip in the editor: counted from the Prototype view's own
// data (design() over every tab, the prototype_map read, mark(),
// tabCounts()), only with the read's answer, never for an e-mail design or
// a page without content rights; the strip keeps the tip without the
// counts as data-title and gets the counts in place; a redraw or a change
// of the strip counts again on the next rest.
function test_proto_hotspots_view_tab_counts()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$run = proto_hotspots_test_designer_fn('_sdTabLinksRun');
	$off = proto_hotspots_test_designer_fn('_sdTabLinksOff');
	$title = proto_hotspots_test_designer_fn('_sdTabLinksTitle');
	$word = proto_hotspots_test_designer_fn('_sdTabLinksWord');
	$tab = proto_hotspots_test_designer_fn('_pgTabHtml');
	$strip = proto_hotspots_test_designer_fn('_pgTabsRender');

	pg_assert_true($run !== '' && $off !== '' && $title !== '' && $word !== '' && $tab !== '' && $strip !== '', 'the functions are found');
	pg_assert_contains('var designed = H.design(tabs, _sharedCache);', $run, 'every tab, as the Prototype view walks them');
	pg_assert_contains("_pgApiPost('prototype_map', request)", $run, 'the Prototype view\'s read, no endpoint of its own');
	pg_assert_contains('H.tabCounts(H.mark(designed, read, tabs))', $run, 'counted by the pure module');
	pg_assert_contains('count(null);', $run, 'a failed read shows no counts');
	pg_assert_contains("document.body.classList.contains('sd-email-design')", $off, 'no counts in an e-mail design');
	pg_assert_contains('!locked', $title, 'none on a page without content rights');
	pg_assert_contains("join('\\n')", $title, 'one line per count under the tip');
	foreach (array('1 outgoing link', '{var:1} outgoing links', 'No outgoing links', '1 incoming link', '{var:1} incoming links', 'No incoming links', '1 broken link', '{var:1} broken links', 'No broken links') as $key) {
		pg_assert_contains("_sdT('" . $key . "'", $word, 'the words: ' . $key);
	}
	pg_assert_contains('data-title="\' + esc(title) + \'" title="\' + esc(_sdTabLinksTitle(title, p.key, locked))', $tab, 'the tab keeps its tip and carries the counts');
	pg_assert_contains('_sdTabLinksStale();', $strip, 'a change of the strip counts again');
	pg_assert_contains("_sdLinkMarksSoon();\n        _sdTabLinksStale();", $source, 'a redraw counts again');
	pg_assert_contains("list.addEventListener('mouseover', counts);\n            list.addEventListener('focusin', counts);", $source, 'counted when the pointer or the focus rests on a tab');
}

// A system widget leads to pages its settings name (the login widget's
// "Giriş Yap" to the login page): those pages are reached as by a shared
// part's link. A form's data page and an e-mail's page are no links; a
// register link that is not shown leads nowhere.
function test_proto_hotspots_widget_settings_reach_pages()
{
	$config = '{"regionType":"login_region","login_page_id":12,"register_page_id":13,"show_register_link":false,"account_page_id":"0","welcome_email_page_id":14,"custom_form_page_id":15,"detail_page_id":16,"redirect_page_id":12}';
	$pages = array();
	foreach (array(10 => 'home', 12 => 'giris', 13 => 'kayit-ol', 14 => 'e-posta', 16 => 'detay') as $id => $name) {
		$pages[] = array('key' => 'p' . $id, 'page_id' => $id, 'page_name' => $name, 'tree' => array('_id' => 'r' . $id, 'type' => 'root', 'children' => $id === 10 ? array(array('_id' => 'w', 'type' => 'shared_ref', 'props' => array('sharedId' => 1), 'children' => array())) : array()));
	}
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', { 1: { name: "login", tree: null, system_region_config: ' . proto_hotspots_test_js($config) . ' } });'
		. ' var l = H.layout(H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', []), {});'
		. ' out = { reaches: d.pages[0].widgets[0].reaches, frame: l.frames.filter(function (f) { return f.id === "p:p10"; })[0].rows.map(function (r) { return r.source + " " + r.label + " " + r.mark; }), unreached: H.problemsOf(l).unreached,'
		. ' none: H.widgetPages(null), object: H.widgetPages({ login_page_id: 7, staff_page_id: 7, my_account_page_id: 8 }), bad: H.widgetPages("{bad") };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(12, 16), $out['reaches'], 'the login page and the detail page; no hidden register link, no e-mail, no data page, no zero');
	pg_assert_same(array('widget giris tab', 'widget detay tab'), $out['frame'], 'placed on one page, the widget\'s pages are rows of that page');
	pg_assert_same(array('p:p13', 'p:p14'), $out['unreached'], 'giris and detay are reached by the widget; the hidden register page and the e-mail page are not');
	pg_assert_same(array(), $out['none'], 'no settings');
	pg_assert_same(array(7, 8), $out['object'], 'settings as an object, each page once');
	pg_assert_same(array(), $out['bad'], 'settings that do not parse');
}

// A link the server fills per request (the account widget's "Profile",
// href bound to __profile_url) leads to the page placing the widget of that
// kind: that page is reached. A field with no such page, or one the map
// does not know, reaches nothing; the link is still no hotspot.
function test_proto_hotspots_bound_fields_reach_widget_pages()
{
	$ref = function ($sid) { return array('_id' => 'r' . $sid, 'type' => 'shared_ref', 'props' => array('sharedId' => $sid), 'children' => array()); };
	$link = function ($id, $field) { return array('_id' => $id, 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => $id, 'href' => '#', '_bindings' => array('href' => $field)), 'children' => array()); };
	$pages = array(
		array('key' => 'p10', 'page_id' => 10, 'page_name' => 'home', 'tree' => array('_id' => 'a', 'type' => 'root', 'children' => array($ref(2)))),
		array('key' => 'p11', 'page_id' => 11, 'page_name' => 'hesabim', 'tree' => array('_id' => 'b', 'type' => 'root', 'children' => array($ref(3)))),
		array('key' => 'p12', 'page_id' => 12, 'page_name' => 'profilim', 'tree' => array('_id' => 'c', 'type' => 'root', 'children' => array($ref(4)))),
		array('key' => 'p13', 'page_id' => 13, 'page_name' => 'cikis', 'tree' => array('_id' => 'd', 'type' => 'root', 'children' => array($ref(5)))),
		array('key' => 'p14', 'page_id' => 14, 'page_name' => 'bulten', 'tree' => array('_id' => 'e', 'type' => 'root', 'children' => array($link('x', '__unknown_url')))),
	);
	$shared = array(
		2 => array('name' => 'Header', 'tree' => array('_id' => 'h', 'type' => 'root', 'children' => array($link('m', '__my_account_url')))),
		3 => array('name' => 'Account', 'tree' => array('_id' => 'w', 'type' => 'root', 'children' => array($link('p', '__profile_url'), $link('q', '__change_password_url'))), 'system_region_config' => '{"regionType":"my_account"}'),
		4 => array('name' => 'Profile', 'tree' => null, 'system_region_config' => '{"regionType":"account_profile"}'),
		5 => array('name' => 'Logout', 'tree' => null, 'system_region_config' => '{"regionType":"logout"}'),
	);
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', ' . proto_hotspots_test_js($shared) . ');'
		. ' var l = H.layout(H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', []), {});'
		. ' var f = {}; l.frames.forEach(function (x) { f[x.id] = x; });'
		. ' out = { urls: f["p:p11"].urls, widget: [f["p:p11"].widgets[0].kind, f["p:p12"].widgets[0].kind, f["s:2"].widget], spots: d.pages[1].widgets[0].hotspots.length, unreached: H.problemsOf(l).unreached };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('__profile_url', '__change_password_url'), $out['urls'], 'the widget\'s fields, each once');
	pg_assert_same(array('my_account', 'account_profile', ''), $out['widget'], 'a system widget\'s kind');
	pg_assert_same(0, $out['spots'], 'a field-bound link is still no hotspot');
	pg_assert_same(array('p:p13', 'p:p14'), $out['unreached'], 'hesabim by the header\'s My account, profilim by the widget\'s Profile; no field leads to cikis; an unknown field leads nowhere');
}

// Which marks a picture shows: the selected frame all of its own;
// another frame those starting an arrow into it; a shared part's link into
// the selected page in amber. Nothing selected shows none.
function test_proto_hotspots_mark_state()
{
	$laid = array(
		'frames' => array(
			array('id' => 'p:a', 'kind' => 'page', 'name' => 'A', 'rows' => array(array('port' => 'h0'), array('port' => 'h1'))),
			array('id' => 'p:b', 'kind' => 'page', 'name' => 'B', 'rows' => array(array('port' => 'h0'), array('port' => 'h1'))),
			array('id' => 's:5', 'kind' => 'shared', 'name' => 'Header', 'rows' => array(array('port' => 'h0', 'label' => 'Cart'))),
		),
		'chips' => array(array('id' => 'c:0', 'kind' => 'chip')),
		'edges' => array(
			array('id' => 'p:a|h0', 'from' => 'p:a', 'port' => 'h0', 'to' => 'p:b'),
			array('id' => 'p:a|h1', 'from' => 'p:a', 'port' => 'h1', 'to' => 'c:0'),
			array('id' => 'p:b|h0', 'from' => 'p:b', 'port' => 'h0', 'to' => 'p:a'),
			array('id' => 'p:b|h1', 'from' => 'p:b', 'port' => 'h1', 'to' => 'c:0'),
			array('id' => 's:5|h0', 'from' => 's:5', 'port' => 'h0', 'to' => 'p:a'),
		),
	);
	$l = proto_hotspots_test_js($laid);
	$out = proto_hotspots_test_node('out = { a: H.markState(' . $l . ', "p:a"), s: H.markState(' . $l . ', "s:5"), none: H.markState(' . $l . ', null), gone: H.markState(' . $l . ', "p:x") };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p:a|h0' => 'own', 'p:a|h1' => 'own', 'p:b|h0' => 'lit', 's:5|h0' => 'shared'), $out['a'], 'its own, the one into it, the shared part\'s in amber');
	pg_assert_same(array('s:5|h0' => 'own'), $out['s'], 'a shared frame selected: its own');
	pg_assert_same(array(), $out['none'], 'nothing selected');
	pg_assert_same(array(), $out['gone'], 'an unknown frame');
}

// The marker of a link's element: the node id, '.n' for the n-th link of a
// text, 's<id>:' inside a shared component; what a node writes.
function test_proto_hotspots_picture_marker()
{
	$text = array('_id' => 't1', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => '<p><a href="/a">A</a> <a href="#" data-bs-toggle="collapse">T</a> <a href="/b">B</a></p>'), 'children' => array());
	$link = array('_id' => 'l1', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Go', 'href' => '/go'), 'children' => array());
	$btn = array('_id' => 'b1', 'type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button'), 'children' => array());
	$out = proto_hotspots_test_node('out = { own: H.picMark("n5"), text: H.picMark(7, 2), shared: H.picMark("n5", null, 12), sharedText: H.picMark("n5", "0", "12"), none: H.picMark(""),'
		. ' marks: [H.picMarks(' . proto_hotspots_test_js($text) . '), H.picMarks(' . proto_hotspots_test_js($link) . '), H.picMarks(' . proto_hotspots_test_js($btn) . ')] };');

	if ($out === null) {
		return;
	}

	pg_assert_same('n5', $out['own'], 'a node\'s own link: its id');
	pg_assert_same('7.2', $out['text'], 'the n-th link of a text');
	pg_assert_same('s12:n5', $out['shared'], 'inside a shared component');
	pg_assert_same('s12:n5.0', $out['sharedText'], 'both');
	pg_assert_same('', $out['none'], 'no id, no marker');
	pg_assert_same(array('own' => false, 'text' => array(0, 2)), $out['marks'][0], 'a text marks its links by htmlLinks() index, the toggle skipped');
	pg_assert_same(array('own' => true, 'text' => array()), $out['marks'][1], 'a link marks its own tag');
	pg_assert_same(array('own' => false, 'text' => array()), $out['marks'][2], 'a button element is no link');
}

// The foot: the links a picture cannot show (under the cut, of no size, not
// written at all, in a menu or region, which has no marker) are counted;
// one element seen is enough; a page frame skips shared markers.
function test_proto_hotspots_picture_foot_counts_links_below_the_cut()
{
	$rows = array(
		array('nodeId' => 'a', 'source' => 'href'),
		array('nodeId' => 'b', 'source' => 'btn'),
		array('nodeId' => 't', 'source' => 'text', 'index' => 0),
		array('nodeId' => 't', 'source' => 'text', 'index' => 1),
		array('nodeId' => 'h', 'source' => 'attrs'),
		array('nodeId' => 'gone', 'source' => 'href'),
		array('nodeId' => 'm', 'source' => 'menu'),
		array('nodeId' => 'a', 'source' => 'href'),
	);
	$marks = array(
		array('pic' => 'a', 'top' => 100, 'w' => 80, 'h' => 20),
		array('pic' => 'b', 'top' => 1600, 'w' => 80, 'h' => 20),
		array('pic' => 't.0', 'top' => 1599, 'w' => 10, 'h' => 10),
		array('pic' => 't.1', 'top' => 1700, 'w' => 10, 'h' => 10),
		array('pic' => 't.1', 'top' => 20, 'w' => 10, 'h' => 10),
		array('pic' => 'h', 'top' => 10, 'w' => 0, 'h' => 0),
		array('pic' => 's3:a', 'top' => 5000, 'w' => 10, 'h' => 10),
	);
	$shared = array(array('nodeId' => 'a', 'source' => 'href'), array('nodeId' => 'z', 'source' => 'href'));
	$out = proto_hotspots_test_node('out = { page: H.picFoot(' . proto_hotspots_test_js($rows) . ', ' . proto_hotspots_test_js($marks) . ', 0),'
		. ' shared: H.picFoot(' . proto_hotspots_test_js($shared) . ', [{ pic: "s3:a", top: 10, w: 5, h: 5 }, { pic: "z", top: 10, w: 5, h: 5 }], 3), none: H.picFoot([], [], 0) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('links' => 7, 'below' => 4), $out['page'], 'b at the cut, h of no size, the unwritten link and the menu\'s count; t.1 is seen once');
	pg_assert_same(array('links' => 2, 'below' => 1), $out['shared'], 'a shared frame reads its own markers only');
	pg_assert_same(array('links' => 0, 'below' => 0), $out['none'], 'nothing to count');
}

// The fade only when the page runs past the cut: a page that ends exactly
// at 1600 (a short min-vh-100 page in the 1600-high frame) gets none.
function test_proto_hotspots_picture_fade_only_past_the_cut()
{
	$out = proto_hotspots_test_node('out = [H.picLong(900), H.picLong(1600), H.picLong(1601), H.picLong("2400"), H.picLong(null)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, true, true, false), $out, 'a short page and one ending at the cut get no fade');
}

// Pictures nearest the view's centre first; the farthest is dropped first.
function test_proto_hotspots_picture_order_by_distance()
{
	$out = proto_hotspots_test_node('out = H.picOrder([{ id: "far", x: 2000, y: 0, w: 100, h: 100 }, { id: "mid", x: 400, y: 0, w: 100, h: 100 }, { id: "in", x: 0, y: 0, w: 100, h: 100 }, { id: "twin", x: 0, y: 0, w: 100, h: 100 }], { x: 0, y: 0, w: 100, h: 100 });');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('in', 'twin', 'mid', 'far'), $out, 'by distance, equals in the given order');
}

// A link kept by page id ('__page_link', #6233): collected with the page it
// opens, asked for by id, marked by the page's current name.
function proto_hotspots_test_bound($id, $href = '/old')
{
	return array('_id' => 'b' . $id, 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Go', 'href' => $href,
		'_bindings' => array('href' => '__page_link'), '_bindParams' => array('href' => array('page_id' => $id, 'params' => array()))), 'children' => array());
}

function test_proto_hotspots_bound_links_collected_and_asked_by_id()
{
	$tree = array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		proto_hotspots_test_bound(7), proto_hotspots_test_bound('7'), proto_hotspots_test_bound('tab:k2', '/new'), proto_hotspots_test_bound('x', '/typed'),
	));
	$result = proto_hotspots_test_node('out = H.design([{ key: "k1", page_id: 1, page_name: "home", tree: ' . proto_hotspots_test_js($tree) . ' }], {});');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('7', '7', 'tab:k2', ''), array_column($result['pages'][0]['hotspots'], 'bound'), 'the page each opens');
	pg_assert_same(array(true, true, true, true), array_column($result['pages'][0]['hotspots'], 'pageLink'));
	pg_assert_same(array(7), $result['request']['page_ids'], 'a saved page asked for by id, once');
	pg_assert_same(array('/new', '/typed'), $result['request']['hrefs'], 'the rest by their typed href');
}

function test_proto_hotspots_bound_links_marked()
{
	$read = array(
		'env' => array('host' => 'example.com', 'path' => '/', 'software_directory' => 'pinegrap'),
		'maps' => array('pages' => array('about-us' => array('id' => 7, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1), 'gone' => array('id' => 8, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 99)), 'files' => array(), 'short_links' => array(), 'products' => array(), 'product_groups' => array(), 'home_page_id' => 0),
		'form_names' => new stdClass(),
		'hidden' => array(),
		'hidden_ids' => array(9),
		'draft_folder' => 0,
		'bin_folders' => array(99),
	);
	$tabs = array(array('key' => 'k1', 'page_id' => 3, 'page_name' => 'Contact'), array('key' => 'k2', 'page_id' => 0, 'page_name' => 'fresh'));
	$code = 'var read = ' . proto_hotspots_test_js($read) . ', tabs = ' . proto_hotspots_test_js($tabs) . ';'
		. 'out = ["7", "3", "tab:k2", "8", "9", "10", "tab:zz"].map(function (b) { var m = H.markBound({ bound: b, href: "/old" }, read, tabs, R); return [m.mark, m.href, m.pageId, m.tab]; });';
	$result = proto_hotspots_test_node($code);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('page', '/about-us', 7, ''),
		array('tab', '/Contact', 3, 'k1'),
		array('tab', '/fresh', 0, 'k2'),
		array('broken', '/gone', 8, ''),
		array('hidden', '/old', 9, ''),
		array('broken', '/old', 10, ''),
		array('broken', '/old', 0, ''),
	), $result, 'current name, tab, binned, hidden, missing');
}

function test_proto_hotspots_arrow_keeps_a_link_by_page_id()
{
	$code = 'var node = ' . proto_hotspots_test_js(array('_id' => 'n', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Go', 'href' => '/old', '_bindings' => array('text' => 'x')), 'children' => array())) . ';'
		. 'var row = { source: "href", index: 0, href: "/old", bound: "" };'
		. 'var tab = { kind: "page", key: "k1", pageId: 3 }, fresh = { kind: "page", key: "k2", pageId: 0 }, chip = { kind: "chip", mark: "external", href: "https://x.org/" };'
		. 'var p1 = H.hrefPatch(node, row, "/Contact", tab); H.applyPatch(node.props, p1);'
		. 'var after = JSON.parse(JSON.stringify(node.props));'
		. 'node.props._bindParams.href.params = [{ name: "a", text: "b" }];'
		. 'var stale = H.hrefPatch(node, row, "/x", tab);'
		. 'var p2 = H.hrefPatch(node, { source: "href", index: 0, href: "/Contact", bound: "3" }, "/fresh", fresh); H.applyPatch(node.props, p2);'
		. 'var kept = JSON.parse(JSON.stringify(node.props._bindParams));'
		. 'var p3 = H.hrefPatch(node, { source: "href", index: 0, href: "/fresh", bound: "tab:k2" }, "https://x.org/", chip); H.applyPatch(node.props, p3);'
		. 'out = { p1: p1, after: after, stale: stale, kept: kept, p3: p3, last: node.props, boundTo: [H.boundTo(tab), H.boundTo(fresh), H.boundTo(chip), H.boundTo(null)] };';
	$out = proto_hotspots_test_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('key' => 'href', 'value' => '/Contact', 'bind' => array('page_id' => 3)), $out['p1'], 'a tab arrow keeps the page by id');
	pg_assert_same(array('text' => 'x', 'href' => '__page_link'), $out['after']['_bindings'], 'other bindings stay');
	pg_assert_same(array('href' => array('page_id' => 3, 'params' => array())), $out['after']['_bindParams']);
	pg_assert_same('/Contact', $out['after']['href'], 'the address is the fallback');
	pg_assert_same(null, $out['stale'], 'a row read before the binding no longer matches');
	pg_assert_same(array('href' => array('page_id' => 'tab:k2', 'params' => array(array('name' => 'a', 'text' => 'b')))), $out['kept'], 'an unsaved tab by key; params kept');
	pg_assert_same(false, $out['p3']['bind'], 'a chip arrow ends the page binding');
	pg_assert_same(array('text' => 'x'), $out['last']['_bindings']);
	pg_assert_same(false, isset($out['last']['_bindParams']), 'no empty spec left');
	pg_assert_same('https://x.org/', $out['last']['href']);
	pg_assert_same(array(3, 'tab:k2', null, null), $out['boundTo']);
}

// The Link panel's note of a link kept by page id, and its way back to a
// typed address.
function test_proto_hotspots_panel_page_link_notice()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("if (tok === '__page_link' && !_sdSystemWidgetCfgOf(node)) return _sdPageLinkNotice(node);", $source, 'outside a widget the note names the page');
	pg_assert_contains("window.PGProtoHotspots.applyPatch(selectedNode.props, { key: 'href', value: selectedNode.props.href || '', bind: false });", $source, 'the button drops the binding, the address stays');
}

// Which nodes Bind Data offers a page for outside a widget: a link of its
// own drawn as <a> (content link, btn drawn as <a>, semantic a), whatever
// its href is bound to now; never a toggle, a <button>, a text or a picture.
function test_proto_hotspots_page_linkable()
{
	$nodes = array(
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '/a')),
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '', '_bindings' => array('href' => '__record__url'))),
		array('type' => 'component', 'props' => array('componentType' => 'btn', 'href' => '/b')),
		array('type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button')),
		array('type' => 'semantic', 'props' => array('tag' => 'A', 'href' => '/c')),
		array('type' => 'semantic', 'props' => array('tag' => 'a')),
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '#m', '_attrs' => array(array('name' => 'data-bs-toggle', 'value' => 'modal')))),
		array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => '<a href="/d">d</a>')),
		array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/x.png')),
		null,
	);
	$out = proto_hotspots_test_node('out = ' . proto_hotspots_test_js($nodes) . '.map(function (n) { return H.pageLinkable(n); });');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, true, false, true, true, false, false, false, false), $out);
}

// Bind Data outside a widget offers a page for a link that may hold one,
// with the page select under it, and starts no value rows there.
function test_proto_hotspots_bind_data_offers_a_page_outside_widgets()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("var linkable = !!(window.PGProtoHotspots && window.PGProtoHotspots.pageLinkable(node));", $source, 'the panel asks the collector which links may be kept by id');
	pg_assert_contains("var extra = (withPage && current === SW_PAGE_LINK_TOKEN) ? _sdPageLinkPageRow(node) : '';", $source, 'the page select sits under the chosen option');
	pg_assert_contains("params: inWidget ? [{ name: '', token: '' }] : []", $source, 'outside a widget no value row is started');
}

// A picture's frame: exactly `allow-same-origin`, no focus, no pointer,
// hidden from screen readers; its document's head locks scripts, plugins,
// frames, media and form posts out and stills every animation, first.
function test_proto_hotspots_picture_frame_and_head()
{
	$out = proto_hotspots_test_node('out = { frame: H.PIC_FRAME, head: H.picHead(), doc: H.picDoc("<!DOCTYPE html><html><head>\n<meta charset=\"utf-8\"><link rel=\"stylesheet\" href=\"/a.css\"><script>var a = \"<\\/script>\";</script></head><body><header>x</header><SCRIPT src=\"/b.js\" defer></SCRIPT></body></html>"), none: H.picDoc("<p>x</p>") };');

	if ($out === null) {
		return;
	}

	pg_assert_same('allow-same-origin', $out['frame']['sandbox'], 'the sandbox allows nothing but reading the document');
	pg_assert_same('-1', $out['frame']['tabindex'], 'no focus');
	pg_assert_same('true', $out['frame']['aria-hidden'], 'hidden from screen readers');
	pg_assert_same('pointer-events:none', $out['frame']['style'], 'no pointer');

	foreach (array("script-src 'none'", "object-src 'none'", "frame-src 'none'", "media-src 'none'", "form-action 'none'") as $directive) {
		pg_assert_true(strpos($out['head'], $directive) !== false, 'the CSP carries ' . $directive);
	}

	pg_assert_true(strpos($out['head'], 'animation:none!important;transition:none!important') !== false, 'the stilling rule');
	pg_assert_same(0, strpos($out['doc'], '<!DOCTYPE html><html data-pg-still><head>' . $out['head'] . "\n<meta charset"), 'the head goes first, before what the page loads');
	pg_assert_same(1, substr_count($out['doc'], 'Content-Security-Policy'), 'once, not into <header>');
	pg_assert_same(0, stripos($out['doc'], '<script') === false ? 0 : 1, 'no script element is left');
	pg_assert_true(strpos($out['doc'], '<header>x</header></body>') !== false, 'the rest of the page stays');
	pg_assert_true(strpos($out['doc'], '<html data-pg-still>') !== false, 'folded parts stay closed, though no script runs');
	pg_assert_same('', $out['none'], 'no head, no picture');
}

// The source of one function of style_designer.src.js (four-space indent).
function proto_hotspots_test_designer_fn($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$at = strpos($source, "\n    function " . $name . '(');

	if ($at === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", $at);

	return ($end === false) ? '' : substr($source, $at, $end + 7 - $at);
}

// The link marker is written only for the picture: set and cleared in
// try/finally around the picture's own build, so a build that throws
// leaves it off, and the emitter writes it only while it is on.
function test_proto_hotspots_picture_marker_flag_never_reaches_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$raw = proto_hotspots_test_designer_fn('_sdProtoPicRaw');
	$mark = proto_hotspots_test_designer_fn('_sdPicMarkHtml');

	pg_assert_true($raw !== '' && $mark !== '', 'both functions found');
	pg_assert_same(1, substr_count($source, '_sdPicMarkers = true'), 'one place turns the marker on');
	pg_assert_true(strpos($source, 'if (_sdPicMarkers && !sink && h) h = _sdPicMarkHtml(n, h);') !== false, 'the emitter marks only while it is on');

	$out = proto_hotspots_test_node('var _sdPreviewWidgetMarkers = false, _sdPicMarkers = false, _sdPicShared = 0, _sharedCache = {}, seen = null;'
		. ' var document = { querySelector: function () { return null; } };'
		. ' function _pgPageByKey() { return { key: "k" }; } function _pgTreeOf() { return { children: [] }; }'
		. ' function generateHTML() { seen = [_sdPicMarkers, _sdPreviewWidgetMarkers]; _sdPicShared = 4; throw new Error("x"); }'
		. ' function esc(s) { return String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;"); }'
		. $raw . $mark
		. ' var threw = false; try { _sdProtoPicRaw({ kind: "page", key: "k" }); } catch (e) { threw = true; }'
		. ' var link = { _id: "l1", type: "content", props: { contentType: "link", href: "/go" } };'
		. ' var text = { _id: "t1", type: "content", props: { contentType: "text", text: "<p><a href=\"/a\">A</a> <a href=\"/b\">B</a></p>" } };'
		. ' var plain = { _id: "p1", type: "content", props: { contentType: "text", text: "Hi" } };'
		. ' var during = _sdPicMarkHtml(link, "  <a class=\"x\" href=\"/go\">Go</a>\n");'
		. ' _sdPicShared = 9; var shared = _sdPicMarkHtml(link, "<a href=\"/go\">Go</a>"); _sdPicShared = 0;'
		. ' out = { threw: threw, seen: seen, after: [_sdPicMarkers, _sdPreviewWidgetMarkers, _sdPicShared], own: during, shared: shared,'
		. ' text: _sdPicMarkHtml(text, "<div class=\"t\"><p><a href=\"/a\">A</a> <a href=\"/b\">B</a></p></div>"),'
		. ' extra: _sdPicMarkHtml(text, "<div><a href=\"/z\">Z</a><p><a href=\"/a\">A</a> <a href=\"/b\">B</a></p></div>"),'
		. ' plain: _sdPicMarkHtml(plain, "<p>Hi</p>") };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['threw'], 'the build threw');
	pg_assert_same(array(true, true), $out['seen'], 'both markers were on during the build');
	pg_assert_same(array(false, false, 0), $out['after'], 'and are off after it threw');
	pg_assert_same("  <a data-pg-pic=\"l1\" class=\"x\" href=\"/go\">Go</a>\n", $out['own'], 'a link\'s own tag');
	pg_assert_same('<a data-pg-pic="s9:l1" href="/go">Go</a>', $out['shared'], 'inside a shared component');
	pg_assert_same('<div class="t"><p><a data-pg-pic="t1.0" href="/a">A</a> <a data-pg-pic="t1.1" href="/b">B</a></p></div>', $out['text'], 'each link of a text by its index');
	pg_assert_same('<div><a href="/z">Z</a><p><a href="/a">A</a> <a href="/b">B</a></p></div>', $out['extra'], 'markup with links the text lacks gets none');
	pg_assert_same('<p>Hi</p>', $out['plain'], 'no link, unchanged');
}

// The target suggested for a link without one: label, page name and
// page title folded (lower case, Turkish letters plain, punctuation to
// spaces, the filler words dropped); sure, unsure with at most three
// candidates best first, or nothing; the link's own page and a page in the
// bin never offered.
function test_proto_hotspots_suggest_targets()
{
	$pages = array(
		array('id' => 'p:home', 'name' => 'anasayfa', 'title' => 'Ana Sayfa'),
		array('id' => 'p:cart', 'name' => 'sepet', 'title' => 'Alışveriş Sepeti'),
		array('id' => 'p:blog', 'name' => 'blog', 'title' => 'Blog'),
		array('id' => 'p:archive', 'name' => 'blog-arsivi', 'title' => 'Blog arşivi'),
		array('id' => 'p:about', 'name' => 'hakkimizda', 'title' => 'Hakkımızda'),
		array('id' => 'p:old', 'name' => 'iletisim', 'title' => 'İletişim', 'bin' => true),
		array('id' => 'p:firm', 'name' => 'ŞİRKET', 'title' => ''),
	);
	$cases = array(
		'sure' => array('label' => 'Sepete git', 'page' => 'p:home'),
		'two' => array('label' => 'Blog', 'page' => 'p:home'),
		'heading' => array('label' => 'Daha fazlası', 'page' => 'p:home', 'heading' => 'Blog'),
		'none' => array('label' => 'Zzz qqq', 'page' => 'p:home'),
		'own' => array('label' => 'Sepet', 'page' => 'p:cart'),
		'bin' => array('label' => 'İletişim', 'page' => 'p:home'),
		'folded' => array('label' => 'HAKKIMIZDA', 'page' => 'p:home'),
		'upper' => array('label' => 'şirket sayfası', 'page' => 'p:home'),
		'title' => array('label' => 'Alışveriş sepeti!', 'page' => 'p:home'),
		'fillers' => array('label' => 'Go to the page', 'page' => 'p:home'),
	);
	$out = proto_hotspots_test_node('var pages = ' . proto_hotspots_test_js($pages) . ', cases = ' . proto_hotspots_test_js($cases) . '; out = { list: H.SUGGEST_FILLER };'
		. ' Object.keys(cases).forEach(function (k) { var s = H.suggest(cases[k], pages); out[k] = { sure: s.sure ? s.sure.id : null, candidates: s.candidates.map(function (p) { return p.id; }) }; });'
		. ' out.fold = H.foldWords("Ödeme, ŞİMDİ git: Sayfa-gör İncele ılık");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('go', 'to', 'the', 'page', 'view', 'see', 'git', 'sayfa', 'gör', 'incele'), $out['list'], 'one list of filler words');
	pg_assert_same(array('sure' => 'p:cart', 'candidates' => array('p:cart')), $out['sure'], '"Sepete git" finds Sepet: its one word begins a word of the label');
	pg_assert_same(array('sure' => null, 'candidates' => array('p:blog', 'p:archive')), $out['two'], '"Blog": two pages match, the equal one first');
	pg_assert_same(array('sure' => null, 'candidates' => array('p:blog', 'p:archive')), $out['heading'], 'no match by the label: the heading above it finds unsure candidates');
	pg_assert_same(array('sure' => null, 'candidates' => array()), $out['none'], 'a label that matches nothing and no heading');
	pg_assert_same(array('sure' => null, 'candidates' => array()), $out['own'], 'the link\'s own page is never a candidate');
	pg_assert_same(array('sure' => null, 'candidates' => array()), $out['bin'], 'a page in the bin is never a candidate');
	pg_assert_same(array('sure' => 'p:about', 'candidates' => array('p:about')), $out['folded'], 'upper case and dotless i fold to the name');
	pg_assert_same(array('sure' => 'p:firm', 'candidates' => array('p:firm')), $out['upper'], 'a page name in Turkish capitals folds too; "sayfası" begins with a filler only as a word');
	pg_assert_same(array('sure' => 'p:cart', 'candidates' => array('p:cart')), $out['title'], 'the page title counts; punctuation is a space');
	pg_assert_same(array('sure' => null, 'candidates' => array()), $out['fillers'], 'filler words alone match nothing');
	pg_assert_same(array('odeme', 'simdi', 'ilik'), $out['fold'], 'folded words: Turkish letters plain, punctuation a space, fillers dropped');
}

// The dialog's rows: one per link without a target in the
// frames' order, a shared part's once; the nearest heading of a link's
// block comes from the tree (headingOf()); the head's three counts.
function test_proto_hotspots_suggest_rows()
{
	$laid = array(
		'frames' => array(
			array('id' => 'p:a', 'kind' => 'page', 'name' => 'anasayfa', 'rows' => array(
				array('port' => 'h0', 'nodeId' => '3', 'source' => 'href', 'label' => 'Sepete git', 'href' => '', 'mark' => 'empty'),
				array('port' => 'h1', 'nodeId' => '4', 'source' => 'href', 'label' => 'Daha fazlası', 'href' => '#', 'mark' => 'empty'),
				array('port' => 'h2', 'nodeId' => '5', 'source' => 'href', 'label' => 'Blog', 'href' => '/blog', 'mark' => 'tab'),
				array('port' => 'h3', 'nodeId' => '6', 'source' => 'href', 'label' => 'Old', 'href' => '/old', 'mark' => 'broken'),
			)),
			array('id' => 'p:b', 'kind' => 'page', 'name' => 'sepet', 'rows' => array()),
			array('id' => 'p:c', 'kind' => 'page', 'name' => 'blog', 'rows' => array()),
			array('id' => 's:7', 'kind' => 'shared', 'name' => 'Header', 'rows' => array(
				array('port' => 'h0', 'nodeId' => '9', 'source' => 'href', 'label' => 'Xyz', 'href' => '', 'mark' => 'empty'),
			)),
		),
		'chips' => array(),
		'edges' => array(),
	);
	$tree = array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => '1', 'type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array(
			array('_id' => '2', 'type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h2', 'text' => 'Son <b>Blog</b> yazıları'), 'children' => array()),
			array('_id' => '10', 'type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
				array('_id' => '4', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Daha fazlası', 'href' => '#'), 'children' => array()),
			)),
		)),
		array('_id' => '11', 'type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array(
			array('_id' => '3', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Sepete git', 'href' => ''), 'children' => array()),
		)),
	));
	$pages = array(
		array('id' => 'p:a', 'name' => 'anasayfa', 'title' => ''),
		array('id' => 'p:b', 'name' => 'sepet', 'title' => ''),
		array('id' => 'p:c', 'name' => 'blog', 'title' => ''),
	);
	$out = proto_hotspots_test_node('var l = ' . proto_hotspots_test_js($laid) . ', t = ' . proto_hotspots_test_js($tree) . ', pages = ' . proto_hotspots_test_js($pages) . ';'
		. ' var heads = { "p:a|h1": H.headingOf(t, "4"), "p:a|h0": H.headingOf(t, "3") };'
		. ' var s = H.suggestRows(l, pages, heads);'
		. ' out = { heads: heads, rows: s.rows.map(function (r) { return r.frame + "|" + r.port + " " + r.label + " " + r.kind + " " + (r.page || "-") + " " + r.candidates.join(","); }), count: s.count, missing: H.headingOf(t, "99"), none: H.suggestRows(null, pages, {}) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p:a|h1' => 'Son Blog yazıları', 'p:a|h0' => ''), $out['heads'], 'the heading above a link in its block; none in a block without one');
	pg_assert_same(array(
		'p:a|h0 Sepete git sure p:b p:b',
		'p:a|h1 Daha fazlası ask - p:c',
		's:7|h0 Xyz none - ',
	), $out['rows'], 'one row per link without a target, the shared part\'s once; a target, a broken link untouched');
	pg_assert_same(array('sure' => 1, 'ask' => 1, 'none' => 1), $out['count'], 'the head\'s counts');
	pg_assert_same('', $out['missing'], 'a node not in the tree has no heading');
	pg_assert_same(array('rows' => array(), 'count' => array('sure' => 0, 'ask' => 0, 'none' => 0)), $out['none'], 'nothing laid out');
}

// Apply's batch: the ticked rows grouped by the tab they are written
// on, a tab once in the order of its first row (one undo entry each); a row
// on a tab closed to the operator, on no tab or with no page chosen stays
// unwritten with its reason.
function test_proto_hotspots_suggest_batch()
{
	$picks = array(
		array('frame' => 'p:a', 'port' => 'h0', 'page' => 'p:c', 'tab' => 'a', 'locked' => false),
		array('frame' => 's:5', 'port' => 'h1', 'page' => 'p:a', 'tab' => 'b', 'locked' => false),
		array('frame' => 'p:a', 'port' => 'h2', 'page' => 'p:b', 'tab' => 'a', 'locked' => false),
		array('frame' => 'p:d', 'port' => 'h0', 'page' => 'p:a', 'tab' => 'd', 'locked' => true),
		array('frame' => 's:6', 'port' => 'h0', 'page' => 'p:a', 'tab' => '', 'locked' => false),
		array('frame' => 'p:a', 'port' => 'h3', 'page' => '', 'tab' => 'a', 'locked' => false),
	);
	$out = proto_hotspots_test_node('var b = H.suggestBatch(' . proto_hotspots_test_js($picks) . ');'
		. ' out = { tabs: b.tabs.map(function (t) { return t.key + ": " + t.picks.map(function (p) { return p.frame + "|" + p.port; }).join(" "); }),'
		. ' refused: b.refused.map(function (r) { return r.pick.frame + "|" + r.pick.port + " " + r.why; }), none: H.suggestBatch(null) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a: p:a|h0 p:a|h2', 'b: s:5|h1'), $out['tabs'], 'three rows on two tabs: two groups, two undo entries');
	pg_assert_same(array('p:d|h0 locked', 's:6|h0 tab', 'p:a|h3 target'), $out['refused'], 'a locked tab\'s row, a row on no tab and one without a page stay unwritten');
	pg_assert_same(array('tabs' => array(), 'refused' => array()), $out['none'], 'nothing ticked');
}

// The Suggest targets view: the bar's button, the dialog from
// the panel's dialog parts without a backdrop, the proposed arrows through
// the core's dashed(), Apply writing one undo entry per tab, and the
// dialog closed with the view.
function test_proto_hotspots_view_suggest_targets()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($source, 'function _sdProtoSuggestOpen()');
	$end = strpos($source, 'function _sdProtoMenuOpen(', (int) $at);
	pg_assert_true($at !== false && $end !== false, 'the dialog\'s functions sit before the target menu');
	$block = substr($source, (int) $at, (int) $end - (int) $at);

	pg_assert_contains("{ text: _sdT('Suggest targets'), go: function () { _sdProtoSuggestOpen(); } }", $source, '"Suggest targets" heads the Problems list\'s links without a target');
	pg_assert_contains('H.suggestRows(_sdProto.layout, pages, _sdProtoSuggestHeadings())', $block, 'the rows come from the pure match');
	pg_assert_contains("el.setAttribute('data-bs-modal', 'false');", $block, 'a dialog without a backdrop: the map stays in sight');
	pg_assert_contains('canvas.dashed(', $block, 'the proposed arrows go through the core');
	pg_assert_false(strpos($block, "G.svgEl('path'") !== false, 'and no arrow is drawn beside it');
	pg_assert_contains('H.suggestBatch(picks)', $block, 'Apply groups its rows by tab');
	$tab = substr($block, (int) strpos($block, 'function _sdProtoSuggestTab('));
	pg_assert_same(1, substr_count($tab, 'saveState();'), 'one undo entry per tab');
	pg_assert_contains("_sdT('{var} links connected', done)", $block, 'the toast counts what was written');
	pg_assert_contains("_sdProtoSuggestClose(false);\n        _sdProto.open = false;", $source, 'closing the view closes the dialog');
	pg_assert_contains("if (_sdProto.suggest) _sdProtoSuggestArrows();", $source, 'another selected frame shows its own proposed arrows');
}

// The links panel as the place to edit: an outgoing row's target is a
// control (a box with a caret) opening today's target menu, "Choose a
// page" for a link without a target; a row that may not be drawn keeps its
// target as text; "Open in the editor" stays an icon.
function test_proto_hotspots_row_target()
{
	$out = proto_hotspots_test_node('out = ['
		. ' H.rowTarget({ drawable: true, mark: "tab", why: "" }),'
		. ' H.rowTarget({ drawable: true, mark: "empty", why: "" }),'
		. ' H.rowTarget({ drawable: true, mark: "broken", why: "gone" }),'
		. ' H.rowTarget({ drawable: false, mark: "tab", why: "" }),'
		. ' H.rowTarget({ drawable: false, mark: "empty", why: "" }),'
		. ' H.rowTarget(null) ];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('control' => true, 'state' => 'set'),
		array('control' => true, 'state' => 'empty'),
		array('control' => true, 'state' => 'broken'),
		array('control' => false, 'state' => 'set'),
		array('control' => false, 'state' => 'empty'),
		array('control' => false, 'state' => 'set'),
	), $out, 'a drawable row\'s target is a control, a read-only row\'s text; empty, broken or set');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$at = strpos($source, 'function _sdProtoListDraw()');
	$end = strpos($source, 'function _sdProtoProblemsOpen(', (int) $at);
	pg_assert_true($at !== false && $end !== false, 'the panel\'s drawing function');
	$block = substr($source, (int) $at, (int) $end - (int) $at);

	pg_assert_contains('var shows = window.PGProtoHotspots.rowTarget(row);', $block, 'each row asks the pure helper how its target shows');
	pg_assert_contains("var pick = _sdProtoEl('button', 'sd-proto-li-target sd-proto-li-target-' + shows.state);", $block, 'the target is a button');
	pg_assert_contains("pick.setAttribute('aria-haspopup', 'menu');", $block, 'that opens a menu');
	pg_assert_contains("pick.addEventListener('click', function () { change(pick); });", $block, 'today\'s target menu, at the control');
	pg_assert_contains("shows.state === 'empty' ? _sdT('Choose a page') : where", $block, 'a link without a target reads "Choose a page"');
	pg_assert_contains("'bi bi-chevron-down sd-proto-li-caret'", $block, 'with a caret');
	pg_assert_contains("if (!shows.control) text.appendChild(_sdProtoEl('span', 'sd-proto-li-to'", $block, 'a read-only row keeps its target as text');
	pg_assert_contains("_sdT('Open in the editor')", $block, '"Open in the editor" stays an icon');
	pg_assert_false(strpos($block, 'bi-signpost-split') !== false, 'no second "Change target" icon beside the control');
	pg_assert_contains('.sd-proto-li-out { flex-wrap: wrap; }', $css, 'the control takes a line of its own');
	pg_assert_contains('display: flex; align-items: center; gap: 4px; flex: 1 1 100%; min-width: 0;', $css, 'as wide as the row, never wider');
	pg_assert_contains('.sd-proto-li-target-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }', $css, 'a long name is cut, not pushed past the panel\'s edge');
}

// The selected page opened whole: as tall as its page between the cut and
// the limit, every link above the limit marked, the frames under it moved
// down, the foot a button only on the selected long page and the open one,
// the viewport heights pinned before the frame grows.
function test_proto_hotspots_page_opened_whole()
{
	$out = proto_hotspots_test_node(<<<'JS'
var pages = [];
for (var i = 0; i < 9; i++) pages.push({ key: "t" + i, name: "P" + i, hotspots: [], sketch: [] });
var d = { pages: pages, shared: [] };
var shut = H.layout(d, {});
var open = H.layout(d, {}, { openH: { "p:t0": 4000 } });
var rows = [{ port: "h0", nodeId: "a", source: "href" }, { port: "h1", nodeId: "b", source: "btn" }, { port: "h2", nodeId: "c", source: "href" }];
var marks = [{ pic: "a", left: 0, top: 100, w: 100, h: 40 }, { pic: "b", left: 0, top: 3000, w: 100, h: 40 }, { pic: "c", left: 0, top: 7000, w: 100, h: 40 }];
out = {
    cut: [H.picOpenCut(4000), H.picOpenCut(900), H.picOpenCut(99999), H.picOpenCut(null), H.picOpenCut("2500.4")],
    box: [H.picOpenBox(1600) === H.picSize().box, H.picOpenBox(4000), H.picOpenBox(99999)],
    thumb: [shut.frames[0].thumb, open.frames[0].thumb, open.frames[1].thumb],
    below: [open.frames[8].y - shut.frames[8].y, open.frames[0].y === shut.frames[0].y],
    rects: [Object.keys(H.picRects(rows, marks, 0)), Object.keys(H.picRects(rows, marks, 0, 6400)), H.picRects(rows, marks, 0, 6400).h1],
    foot: [H.picFoot(rows, marks, 0), H.picFoot(rows, marks, 0, 6400)],
    long: [H.picLong(4000), H.picLong(4000, 4000), H.picLong(7000, 6400)],
    state: [
        H.picFootState({ page: true, selected: true, long: true, below: 2 }),
        H.picFootState({ page: true, selected: false, long: true, below: 2 }),
        H.picFootState({ page: true, selected: true, long: false, below: 0 }),
        H.picFootState({ page: true, open: true, below: 0 }),
        H.picFootState({ page: false, selected: true, long: true, below: 1 }),
        H.picFootState(null)
    ],
    vh: [H.picVh("100vh", 1600), H.picVh("calc(50vh - 10px)", 1600), H.picVh("10svh 20dvh 30lvh 5vmax", 1600), H.picVh(".5vh", 1600), H.picVh("1px 2rem", 1600), H.picVh("min-vh-100", 1600), H.picVh(null, 1600)]
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(4000, 1600, 6400, 1600, 2500), $out['cut'], 'the page\'s height, at least the cut, at most 6400');
	pg_assert_same(array(true, 726, 1153), $out['box'], 'the box is the shown page pixels scaled, with its edge');
	pg_assert_same(array(298, 726, 298), $out['thumb'], 'only the open page grows');
	pg_assert_true($out['below'][0] >= 726 - 298, 'the frames under the open page move down by its growth');
	pg_assert_true($out['below'][1], 'the open page keeps its place');
	pg_assert_same(array(array('h0'), array('h0', 'h1'), array('x' => 0, 'y' => 534.38, 'w' => 17.81, 'h' => 7.13)), $out['rects'], 'opened whole, a link under the cut gets its mark');
	pg_assert_same(array(array('links' => 3, 'below' => 2), array('links' => 3, 'below' => 1)), $out['foot'], 'the foot counts only what lies past what is shown');
	pg_assert_same(array(true, false, true), $out['long'], 'long against what is shown');
	pg_assert_same(array(
		array('hidden' => false, 'action' => 'open', 'below' => 2),
		array('hidden' => false, 'action' => '', 'below' => 2),
		array('hidden' => true, 'action' => '', 'below' => 0),
		array('hidden' => false, 'action' => 'close', 'below' => 0),
		array('hidden' => false, 'action' => '', 'below' => 1),
		array('hidden' => true, 'action' => '', 'below' => 0),
	), $out['state'], 'the selected long page opens, the open page closes, a shared part never');
	pg_assert_same(array('1600px', 'calc(800px - 10px)', '160px 320px 480px 80px', '8px', '1px 2rem', 'min-vh-100', ''), $out['vh'], 'viewport heights become pixels, a class name stays');
}

// The view's side: the foot is a button the canvas leaves alone, one page
// open at a time, closed by another selection and with the view, measured
// at the cut, the frames placed again as for a measured part.
function test_proto_hotspots_view_opens_the_page_whole()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("ownClicks: '.sd-proto-pic-foot-on, ", $source, 'the canvas takes no click from the foot button');
	pg_assert_contains("_sdProtoPicFull(_sdProto.pics.full === item.id ? null : item.id);", $source, 'the foot opens and closes the page');
	pg_assert_contains("if (_sdProto.pics.full && _sdProto.pics.full !== id) _sdProtoPicFull(null);", $source, 'another selection closes it');
	pg_assert_contains("if (all) P.full = null;", $source, 'closing the view closes it; a redraw keeps it');
	pg_assert_contains("if (pic.frame.getAttribute('height') !== H.PIC_FRAME.height) pic.frame.setAttribute('height', H.PIC_FRAME.height);", $source, 'measured at the cut');
	pg_assert_contains("_sdProtoPicPinVh(doc);\n            pic.frame.setAttribute('height', String(pic.cut));", $source, 'viewport heights pinned before the frame grows');
	pg_assert_contains("var rects = H.picRects(item.rows, pic.marks, item.sharedId, pic.cut);", $source, 'the marks down to what is shown');
	pg_assert_contains("partH: P.partH, openH: openH, sharedOff: !_sdProtoSharedOn(),", $source, 'the layout gets the open page\'s height');
	pg_assert_contains("_sdProtoPicSettle();\n    }", $source, 'the frames are placed again');
	pg_assert_contains("if (id === P.full) return;", $source, 'the cap keeps the open picture');
	pg_assert_contains("_sdT('Show the whole page')", $source, 'the open button\'s words');
	pg_assert_contains("_sdT('Show less')", $source, 'the close button\'s words');
	pg_assert_contains('.sd-proto-pic-foot.sd-proto-pic-foot-on {', $css, 'the button is styled');
}

// A mark under 12 screen pixels wide or high (drawn at least 6) takes
// presses 4 screen pixels around it at any zoom: the reach in frame units.
function test_proto_hotspots_mark_reach_for_a_small_mark()
{
	$out = proto_hotspots_test_node('out = [H.markReach({ w: 6, h: 6 }, 1), H.markReach({ w: 57, h: 14 }, 1), H.markReach({ w: 57, h: 14 }, 0.5), H.markReach({ w: 2, h: 2 }, 2),'
		. ' H.markReach({ w: 57, h: 14 }, 0.3), H.markReach({ w: 10, h: 40 }, 1), H.markReach(null, 1), H.markReach({ w: 2, h: 2 }, 0)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(4, 0, 8, 0, 13.33, 4, 0, 4), $out, 'small on screen: 4 screen pixels in frame units; 12 or more: none; drawn at least 6; no zoom reads as 1');
}

// The "+" handle beside a drawable mark: 20 screen pixels and 4 from the
// mark at any zoom (its box in screen pixels, scaled by 1 / k), right of
// the mark, else left when the right runs past the picture's box, else
// under or over it when a neighbour's mark is in the way; level with the
// mark, kept inside the box.
function test_proto_hotspots_mark_grip_beside_the_mark()
{
	$room = proto_hotspots_test_js(array('w' => 228, 'h' => 285));
	$nav = proto_hotspots_test_js(array(array('x' => 20, 'y' => 4, 'w' => 30, 'h' => 6), array('x' => 88, 'y' => 4, 'w' => 30, 'h' => 6)));
	$out = proto_hotspots_test_node('var room = ' . $room . ';'
		. ' out = { right: H.markGrip({ x: 20, y: 40, w: 57, h: 14 }, room, 1, []), edge: H.markGrip({ x: 200, y: 40, w: 20, h: 14 }, room, 1),'
		. ' nav: H.markGrip({ x: 54, y: 4, w: 30, h: 6 }, room, 1, ' . $nav . '),'
		. ' out: H.markGrip({ x: 20, y: 40, w: 57, h: 14 }, room, 0.5, []), in: H.markGrip({ x: 20, y: 40, w: 57, h: 14 }, room, 2, []),'
		. ' top: H.markGrip({ x: 20, y: 0, w: 30, h: 6 }, room, 0.5, []), tiny: H.markGrip({ x: 100, y: 100, w: 2, h: 2 }, room, 1, []),'
		. ' wide: H.markGrip({ x: -10, y: 0, w: 248, h: 285 }, room, 1, []), none: H.markGrip(null, room, 1, []) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('side' => 'right', 'x' => 77, 'y' => 37, 'w' => 24, 'h' => 20, 'scale' => 1), $out['right'], 'right of the mark, level with its middle');
	pg_assert_same(array('side' => 'left', 'x' => 176, 'y' => 37, 'w' => 24, 'h' => 20, 'scale' => 1), $out['edge'], 'at the picture\'s right edge: left of it');
	pg_assert_same(array('side' => 'below', 'x' => 59, 'y' => 10, 'w' => 20, 'h' => 24, 'scale' => 1), $out['nav'], 'between two neighbours in a menu: under it');
	pg_assert_same(array('side' => 'right', 'x' => 77, 'y' => 27, 'w' => 24, 'h' => 20, 'scale' => 2), $out['out'], 'zoomed out: twice as large in frame units, the same on screen');
	pg_assert_same(array('side' => 'right', 'x' => 77, 'y' => 42, 'w' => 24, 'h' => 20, 'scale' => 0.5), $out['in'], 'zoomed in: half as large');
	pg_assert_same(array('side' => 'right', 'x' => 50, 'y' => -6, 'w' => 24, 'h' => 20, 'scale' => 2), $out['top'], 'kept inside the picture\'s box');
	pg_assert_same(array('side' => 'right', 'x' => 106, 'y' => 93, 'w' => 24, 'h' => 20, 'scale' => 1), $out['tiny'], 'beside the mark as drawn, at least 6');
	pg_assert_same(array('side' => 'right', 'x' => 214, 'y' => 132.5, 'w' => 24, 'h' => 20, 'scale' => 1), $out['wide'], 'no room on any side: over the mark\'s right end, inside the box');
	pg_assert_same(null, $out['none'], 'no mark, no handle');
}

// The view's side: the pointer or the focus on a drawable mark of the
// selected frame shows the handle, which stands for its mark (a press on
// it is the mark's: a click picks, a drag draws); the handle and the small
// marks' reach follow the zoom; nothing new is written.
function test_proto_hotspots_view_grip_and_reach()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("var row = grip ? _sdProto.grip.hot : (event.target.closest ? event.target.closest('.sd-proto-hot') : null);", $source, 'a press on the handle is a press on its mark');
	pg_assert_contains("return !!(el && ui && el.classList && el.classList.contains('sd-proto-hot-own') && el.classList.contains('sd-proto-hot-draw') && ui.boxes.contains(el));", $source, 'only a drawable mark of the selected frame gets the handle');
	pg_assert_contains("_sdProtoGrip(_sdProtoGripOk(g.hover) ? g.hover : (_sdProtoGripOk(focus) ? focus : null));", $source, 'the pointer first, else the focus');
	pg_assert_contains("var at = window.PGProtoHotspots.markGrip(_sdProtoHotRect(hot), { w: layer.clientWidth, h: layer.clientHeight }, _sdProto.view.k, others);", $source, 'placed by markGrip() at the zoom');
	pg_assert_contains("el.style.transform = 'scale(' + at.scale + ')';", $source, '20 screen pixels at any zoom');
	pg_assert_contains("var reach = window.PGProtoHotspots.markReach(_sdProtoHotRect(hot), k);", $source, 'the reach of the marks shown');
	pg_assert_contains("_sdProtoZoomSoon();", $source, 'both follow the zoom');
	pg_assert_contains("ui.boxes.addEventListener('focusin', function () { _sdProtoGripFor(); });", $source, 'the focus shows the handle');
	foreach (array('.sd-proto-grip {', '.sd-proto-grip-dot {', '.sd-proto-grip-below {', '.sd-proto-hot.sd-proto-hot-reach::before {', '.sd-proto .pgc-boxes.sd-proto-drawing .sd-proto-grip {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// Two taps zoom to a frame only when both ended on that frame, the second
// less than ZOOM_TAP (450) ms after the first (a tap on a link mark, its
// handle, an arrow or the empty canvas has no id), and only while the frame
// is in the layout; a chip is no frame.
function test_proto_hotspots_zoom_tap_of_a_double_click()
{
	$out = proto_hotspots_test_node('var laid = { frames: [{ id: "p:t1" }, { id: "s:5" }], chips: [{ id: "c:1" }] };'
		. ' function t(id, time) { return { id: id, time: time }; }'
		. ' out = [H.ZOOM_TAP, H.zoomTap(t("p:t1", 1000), t("p:t1", 1300), laid), H.zoomTap(t("s:5", 1000), t("s:5", 1449), laid),'
		. ' H.zoomTap(t("p:t1", 1000), t("p:t1", 1450), laid), H.zoomTap(t("p:t1", 1300), t("p:t1", 1000), laid),'
		. ' H.zoomTap(t("s:5", 1000), t("p:t1", 1100), laid), H.zoomTap(t("", 1000), t("p:t1", 1100), laid), H.zoomTap(t("", 1000), t("", 1100), laid),'
		. ' H.zoomTap(t("c:1", 1000), t("c:1", 1100), laid), H.zoomTap(t("p:gone", 1000), t("p:gone", 1100), laid),'
		. ' H.zoomTap(null, t("p:t1", 1100), laid), H.zoomTap(t("p:t1", 1000), t("p:t1", 1100), null)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(450, 'p:t1', 's:5', null, null, null, null, null, null, null, null, null), $out, 'two taps on one frame of the layout within 450 ms, else none');
}

// The view's side of the zoom to a frame: every release on the
// canvas is a tap or breaks a pair, two taps or Enter on a frame zoom to it
// with the core's zoomTo(), Esc and "All" put back the view from before;
// Fit, a new arrangement and closing the view forget it.
function test_proto_hotspots_view_zooms_to_a_frame()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("_sdProtoTap((done.kind === 'move' && !done.moved && event.type === 'pointerup') ? done.item : null);", $source, 'a frame let go without a move is a tap');
	pg_assert_contains("var id = window.PGProtoHotspots.zoomTap(_sdProto.tap, tap, _sdProto.layout);", $source, 'two taps on the same frame');
	pg_assert_contains("_sdProto.tap = id ? null : tap;", $source, 'a zoom starts a new pair');
	pg_assert_contains("_sdProto.canvas.view.zoomTo(item);", $source, 'the core zooms to the frame');
	pg_assert_contains("if (!_sdProto.zoom) _sdProto.zoom = { id: '', back: { x: v.x, y: v.y, k: v.k } };", $source, 'the view from before the first zoom is kept');
	pg_assert_contains("if (event.key === 'Escape') { if (!_sdProtoPathClear() && !_sdProtoFlowDone() && !_sdProtoZoomBack()) _sdProtoClose(); return true; }", $source, 'Esc goes back first (after a shortest path and an open flow), then closes');
	pg_assert_contains("if (event.key === 'Enter' && event.target.classList && event.target.classList.contains('sd-proto-frame')) {", $source, 'Enter on a frame');
	pg_assert_contains("_sdProtoSelect({ type: 'node', id: _sdProto.byId[zid].id });\n                    }\n                    return _sdProtoZoomTo(zid);", $source, 'selects it, then zooms to it');
	pg_assert_contains("_sdT('All')", $source, 'the "All" control');
	pg_assert_contains("_sdProtoZoomForget();\n            _sdProto.canvas.view.fit();", $source, 'Fit forgets the zoom');
	pg_assert_contains("if (event.key === '0') _sdProtoZoomForget();", $source, 'the 0 key fits and forgets it');
	pg_assert_contains("if (first) {\n            _sdProtoZoomForget();", $source, 'a new arrangement forgets it');
	pg_assert_contains("_sdProtoZoomBack(true);\n        _sdProtoPicReset(true);", $source, 'closing the view puts the view back');
	foreach (array('.sd-proto-zoomed {', '.sd-proto-zoomed[hidden] {', '.sd-proto-zoomed-all {', '.sd-proto .pgc-boxes {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The frames and chips of a layout ({ id, x, y, w, h }) for a drop point.
function proto_hotspots_test_drop_items()
{
	return array(
		array('id' => 'p:a', 'kind' => 'page', 'name' => 'home', 'x' => 0, 'y' => 0, 'w' => 260, 'h' => 340),
		array('id' => 's:5', 'kind' => 'shared', 'name' => 'Header', 'x' => 300, 'y' => 0, 'w' => 260, 'h' => 120),
		array('id' => 'c:0', 'kind' => 'chip', 'mark' => 'external', 'href' => 'https://x.org/', 'x' => 600, 'y' => 0, 'w' => 180, 'h' => 32),
		array('id' => 'c:1', 'kind' => 'chip', 'mark' => 'anchor', 'href' => '#top', 'x' => 600, 'y' => 60, 'w' => 180, 'h' => 32),
		array('id' => 'p:b', 'kind' => 'page', 'name' => 'Our Team', 'x' => 200, 'y' => 300, 'w' => 260, 'h' => 340),
	);
}

// A drop point (canvas units) is on the frame or chip whose box holds it,
// edges included; where two boxes overlap, on the one drawn last; on
// nothing in a gap or for a point that is no point.
function test_proto_hotspots_item_under_a_drop_point()
{
	$items = proto_hotspots_test_js(proto_hotspots_test_drop_items());
	$out = proto_hotspots_test_node('var items = ' . $items . ';'
		. ' function at(x, y) { var it = H.itemAt(items, { x: x, y: y }); return it ? it.id : null; }'
		. ' out = [at(10, 10), at(0, 0), at(260, 120), at(230, 320), at(280, 10), at(700, 16), at(700, 46), at(780, 92), at(460, 640), at(461, 640),'
		. ' H.itemAt(items, null), H.itemAt(null, { x: 10, y: 10 }), H.itemAt(items, { x: "a", y: 10 }), H.itemAt([null, { id: "x" }], { x: 0, y: 0 })];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p:a', 'p:a', 'p:a', 'p:b', null, 'c:0', null, 'c:1', 'p:b', null, null, null, null, null), $out, 'the box under the point, the last drawn where two overlap, none in a gap');
}

// A links panel row dropped on the canvas writes what an arrow drawn to
// the same place writes: a page frame's name under the site path, a chip's
// own href; nothing on a shared part's frame, an anchor's chip or a gap,
// and nothing from a row an arrow may not be drawn from (a classic menu's
// or a region's).
function test_proto_hotspots_row_dropped_on_a_frame()
{
	$items = proto_hotspots_test_js(proto_hotspots_test_drop_items());
	$out = proto_hotspots_test_node('var items = ' . $items . ', env = { path: "/site/" };'
		. ' function drop(row, x, y) { var hit = H.rowDrop(row, items, { x: x, y: y }, env); return hit ? [hit.item.id, hit.href] : null; }'
		. ' var link = { source: "href", from: "" }, text = { source: "text", from: "" };'
		. ' out = [drop(link, 10, 10), drop(text, 230, 320), drop(link, 700, 16), drop(link, 400, 50), drop(link, 700, 70), drop(link, 280, 10),'
		. ' drop({ source: "href", from: "Top" }, 10, 10), drop({ source: "menu", from: "Top" }, 10, 10), drop(null, 10, 10),'
		. ' H.rowDrop(link, items, { x: 10, y: 10 }, {}).href];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('p:a', '/site/home'),
		array('p:b', '/site/Our%20Team'),
		array('c:0', 'https://x.org/'),
		null,
		null,
		null,
		null,
		null,
		null,
		'/home',
	), $out, 'the frame or chip under the point and the href written there, as hrefTo() gives it');
}

// The view's side of a links panel row carried onto the canvas: a row of
// a link that may be pointed elsewhere is carried from the panel past
// 4 px; the frame or chip under the pointer that takes the link lights
// up, a release there writes it through
// _sdProtoConnect() (the arrow's own save, undo and warnings); Esc, a
// release anywhere else and closing the view write nothing.
function test_proto_hotspots_view_drags_a_row_onto_a_frame()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains('if (!to || !_sdProtoMayDraw(from, port)) return null;', $source, 'one rule for who may point a link: the arrow\'s');
	pg_assert_contains('_sdProtoRowDraggable(li, main, data.id, row.port);', $source, 'an outgoing row is carried');
	pg_assert_contains('_sdProtoRowDraggable(li, main, link.frame, link.port);', $source, 'an incoming row is carried');
	pg_assert_contains('if (!_sdProtoMayDraw(_sdProto.byId[frameId], port)) return;', $source, 'only a row whose link may be pointed elsewhere');
	pg_assert_contains('if (Math.abs(event.clientX - d.sx) + Math.abs(event.clientY - d.sy) < 4) return;', $source, 'a drag starts past 4 px, a click still picks');
	pg_assert_contains('var hit = window.PGProtoHotspots.rowDrop(row, _sdProto.items, _sdProto.canvas.view.point(clientX, clientY), _sdProto.env);', $source, 'the frame under the pointer, by the pure hit test');
	pg_assert_contains('return (hit && _sdProtoArrowHref(from, hit.item, d.port) !== null) ? { from: from, to: hit.item } : null;', $source, 'what may take the arrow');
	pg_assert_contains('if (hit) _sdProtoConnect(hit.from, hit.to, d.port);', $source, 'written as an arrow is');
	pg_assert_contains("if (event.key !== 'Escape') return;", $source, 'Esc drops the drag');
	pg_assert_contains("_sdProtoRowDragEnd(false);\n        _sdProtoSuggestClose(false);\n        _sdProto.open = false;", $source, 'closing the view drops the drag');
	pg_assert_contains("_sdT('Drag onto a page to set the target')", $source, 'the row says it can be dragged');
	foreach (array('.sd-proto-li-drag {', '.sd-proto-li-dragged {', '.sd-proto-row-drag,', '.sd-proto-ghost {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// A frame's links without a target (emptyOf()): the rows its amber count
// lists, in the frame's order, from problemsOf()'s answer; none for a frame
// without any or for no answer.
function test_proto_hotspots_empty_links_of_a_frame()
{
	$problems = array('empty' => array('list' => array(
		array('frame' => 'p:a', 'port' => 'h0', 'label' => 'Go', 'href' => ''),
		array('frame' => 'p:b', 'port' => 'h0', 'label' => 'More', 'href' => '#'),
		array('frame' => 'p:a', 'port' => 'h3', 'label' => 'Buy', 'href' => '#'),
	), 'count' => array('p:a' => 2, 'p:b' => 1)));
	$out = proto_hotspots_test_node('var p = ' . proto_hotspots_test_js($problems) . ';'
		. ' var ports = function (list) { return list.map(function (e) { return e.frame + "|" + e.port + " " + e.label; }); };'
		. ' out = { a: ports(H.emptyOf(p, "p:a")), b: ports(H.emptyOf(p, "p:b")), c: H.emptyOf(p, "p:c"), none: H.emptyOf(null, "p:a") };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p:a|h0 Go', 'p:a|h3 Buy'), $out['a'], 'only the frame\'s own, in its order');
	pg_assert_same(array('p:b|h0 More'), $out['b'], 'another frame\'s');
	pg_assert_same(array(), $out['c'], 'a frame without any');
	pg_assert_same(array(), $out['none'], 'no answer');
}

// A frame's amber count is a button: it lists that frame's links
// without a target under itself; a row picks the link, opens the links
// panel and puts the focus on its target box. The canvas leaves the
// button its clicks and keys; Tab reaches it on the selected frame.
function test_proto_hotspots_view_badge_lists_links_without_a_target()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("amber.setAttribute('aria-haspopup', 'dialog');", $source, 'the count says it opens a list');
	pg_assert_contains('if (!again) _sdProtoProblemsOpen(amber, item.id);', $source, 'a press opens the frame\'s list, a second closes it');
	pg_assert_contains("ownClicks: '.sd-proto-pic-foot-on, .sd-proto-badge-empty, .sd-proto-fold, .sd-proto-stack, .sd-sketch-chip, .sd-sketch-input, .sd-sketch-more, .sd-sketch-act',", $source, 'the canvas leaves it its clicks and keys');
	pg_assert_contains('var only = (frameId && issues) ? window.PGProtoHotspots.emptyOf(issues, frameId) : null;', $source, 'only the frame\'s links without a target');
	pg_assert_contains('go: function () { _sdProtoEmptyGo(one.frame, one.port); }', $source, 'a row goes to the link in the panel');
	pg_assert_contains("if (!ui.root.classList.contains('sd-proto-list-open') || _sdProto.side !== 'links') _sdProtoSide('links', true, false);", $source, 'the panel opens at its Links tab, not kept as a choice');
	pg_assert_contains("var to = li ? (li.querySelector('.sd-proto-li-target') || li.querySelector('.sd-proto-li-main')) : null;", $source, 'the focus on the target box, else the row');
	pg_assert_contains("_sdProto.problemsAnchor && _sdProto.problemsAnchor.contains(event.target)", $source, 'a press on the count is no press outside');
	pg_assert_contains("Array.prototype.slice.call(ui.boxes.querySelectorAll('.sd-proto-badge-empty')).forEach(function (b) {", $source, 'Tab reaches the selected frame\'s count');
	pg_assert_contains("head.appendChild(_sdProtoEl('span', 'sd-proto-unreached', _sdT('No link leads here')));", $source, '"No link leads here" stays a label');
	pg_assert_contains("button.sd-proto-badge-empty::after { content: ''; position: absolute; inset: -6px; }", $css, 'a finger\'s reach');
	pg_assert_contains('button.sd-proto-badge-empty:hover, button.sd-proto-badge-empty:focus-visible', $css, 'the focus is seen');
}

// The view's search: page names and link texts, folded as Suggest
// targets folds them (case, accents, Turkish i and ı alike); frames in
// reading order, each frame's own name before its links; a chip by the
// text it shows; the frames to mark; an empty query finds nothing.
function test_proto_hotspots_search_of_a_design()
{
	$laid = array(
		'frames' => array(
			array('id' => 'p:b', 'kind' => 'page', 'name' => 'İletişim', 'x' => 400, 'y' => 0, 'rows' => array(array('port' => 'h0', 'label' => 'Ana sayfa', 'mark' => 'tab'))),
			array('id' => 'p:a', 'kind' => 'page', 'name' => 'Home', 'x' => 0, 'y' => 0, 'rows' => array(
				array('port' => 'h0', 'label' => 'Bize ulaşın', 'mark' => 'tab'),
				array('port' => 'h1', 'label' => 'Kampanya', 'from' => 'Menü', 'mark' => 'tab'),
				array('port' => 'h2', 'label' => 'ILETISIM formu', 'mark' => 'empty'),
			)),
			array('id' => 's:5', 'kind' => 'shared', 'name' => '', 'sharedId' => 5, 'x' => 0, 'y' => 600, 'rows' => array(array('port' => 'h0', 'label' => 'Sepet', 'mark' => 'tab'))),
		),
		'chips' => array(array('id' => 'c:0', 'kind' => 'chip', 'mark' => 'external', 'href' => 'https://iletisim.example', 'x' => 900, 'y' => 0)),
	);
	$out = proto_hotspots_test_node('var l = ' . proto_hotspots_test_js($laid) . ';'
		. ' var ids = function (r) { return r.hits.map(function (h) { return h.kind + " " + h.frame + (h.port ? "|" + h.port : ""); }); };'
		. ' var named = function (item) { return item.kind === "shared" ? (item.name || "Shared component " + item.sharedId) : (item.kind === "chip" ? item.href : item.name); };'
		. ' var a = H.searchOf(l, "  iletişim ");'
		. ' out = { a: ids(a), frames: a.frames, query: a.query, ulas: ids(H.searchOf(l, "ULAS")), menu: ids(H.searchOf(l, "menü › kamp")),'
		. ' shared: ids(H.searchOf(l, "shared comp", named)), noLabel: ids(H.searchOf(l, "shared comp")), empty: H.searchOf(l, "   ").hits, none: H.searchOf(null, "a").hits, text: a.hits[0].text };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('link p:a|h2', 'frame p:b', 'chip c:0'), $out['a'], 'frames in reading order, then chips; capitals, accents and the Turkish i folded both ways');
	pg_assert_same(array('p:a' => true, 'p:b' => true, 'c:0' => true), $out['frames'], 'every frame or chip with a match is marked');
	pg_assert_same('iletisim', $out['query'], 'the query trimmed and folded');
	pg_assert_same('ILETISIM formu', $out['text'], 'a hit carries the text as shown');
	pg_assert_same(array('link p:a|h0'), $out['ulas'], 'ş and ı fold to s and i');
	pg_assert_same(array('link p:a|h1'), $out['menu'], 'a menu item\'s link reads as its row does');
	pg_assert_same(array('frame s:5'), $out['shared'], 'the name the view shows, when it hands one');
	pg_assert_same(array(), $out['noLabel'], 'else the stored name');
	pg_assert_same(array(), $out['empty'], 'an empty query finds nothing');
	pg_assert_same(array(), $out['none'], 'no layout');
}

// Enter and ArrowDown go to the next match, Shift+Enter and ArrowUp to the
// one before, round at either end; none with no matches.
function test_proto_hotspots_search_step()
{
	$out = proto_hotspots_test_node('out = [H.searchStep(3, 0, 1), H.searchStep(3, 2, 1), H.searchStep(3, 0, -1), H.searchStep(3, 5, 1), H.searchStep(0, 0, 1), H.searchStep(1, 0, -1)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 0, 2, 0, -1, 0), $out, 'next, round, back, out of range, none, one');
}

// The search box's keys: Enter and ArrowDown the next match, Shift+Enter and
// ArrowUp the one before; with Ctrl, Alt or Cmd, or any other key, none.
function test_proto_hotspots_search_key()
{
	$out = proto_hotspots_test_node('var k = function (key, mods) { var e = { key: key }; (mods || "").split(" ").forEach(function (m) { if (m) e[m] = true; }); return H.searchKey(e); };'
		. ' out = [k("Enter"), k("Enter", "shiftKey"), k("ArrowDown"), k("ArrowUp"), k("Enter", "ctrlKey"), k("ArrowDown", "altKey"), k("Enter", "metaKey"), k("a"), k("Escape"), H.searchKey(null)];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, -1, 1, -1, 0, 0, 0, 0, 0, 0), $out, 'next, back, next, back, then none');
}

// Ctrl+F in the view: taken only while the view is open and the
// pointer or the focus is in it, never from the tree search or another
// text field; a search button in the bar for a phone; Enter and the arrows
// go through the matches with the zoom to a frame; Esc closes and puts the
// view back; the matching uses searchOf(); the marks are styled.
function test_proto_hotspots_view_search()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_contains("document.addEventListener('keydown', _sdProtoSearchKey);", $source, 'one listener for Ctrl+F');
	pg_assert_contains("if (!_sdProto.open || !ui || event.defaultPrevented) return;", $source, 'only while the view is open, after the tree search');
	pg_assert_contains("var typing = !!(act && act !== document.body && act !== ui.searchInput && (act.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(act.tagName)));", $source, 'never from another text field');
	pg_assert_contains("var zones = [ui.root].concat(Array.prototype.slice.call(document.querySelectorAll('#sd-bp-bar .sd-bp-pv')));", $source, 'the view and its zones of the canvas bar');
	pg_assert_contains("if (typing || (!inside && !over)) return;", $source, 'the pointer or the focus in the view');
	pg_assert_contains("ui.searchBtn = _sdProtoButton('bi-search', _sdT('Search pages and links')", $source, 'a button in the bar');
	pg_assert_contains("find.appendChild(ui.searchBtn);", $source, 'in the canvas bar\'s Prototype mode');
	pg_assert_contains("ui.root.appendChild(_sdProtoSearchBuild(ui));", $source, 'the row over the map');
	pg_assert_contains('s.found = window.PGProtoHotspots.searchOf(_sdProto.searchable || _sdProto.layout, s.typed, function (item) {', $source, 'the pure matcher with the names the view shows');
	pg_assert_contains('var dir = window.PGProtoHotspots.searchKey(event);', $source, 'the box\'s keys');
	pg_assert_contains('_sdProtoZoomTo(item.id);', $source, 'a match is zoomed to');
	pg_assert_contains("_sdProtoSearchClose(false);\n        _sdProtoPathClear(true);\n        _sdProtoRowDragEnd(false);", $source, 'closing the view closes the search');
	pg_assert_contains('if (_sdProto.search) _sdProtoSearchRun(true);', $source, 'a redraw searches again');
	pg_assert_contains('.sd-proto .pgc-node.sd-proto-found-on {', $css, 'the match gone to is seen');
	pg_assert_contains('.sd-proto-search[hidden] { display: none; }', $css, 'the row hides');
}

// Play starts from the selected page when it has an address, else from the
// first tab that has one, and its title names the page it opens.
function test_proto_hotspots_view_play_names_its_start()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));

	pg_assert_contains("var page = (item && item.kind === 'page') ? _pgPageByKey(item.key) : null;\n        if (page && _pgPrototypeUrl(page)) return page;\n        for (var i = 0; i < _pages.length; i++) if (_pgPrototypeUrl(_pages[i])) return _pages[i];\n        return null;", $source, 'the selected page, else the first with an address');
	pg_assert_contains('return _pgPrototypeUrl(_sdProtoPlayStart());', $source, 'the address is the start page\'s');
	pg_assert_contains("_sdT('Play the prototype from {var}', start.page_name || _sdT('New Page'))", $source, 'the title names the start page');
	pg_assert_contains("_sdProto.ui.play.setAttribute('aria-label', label);", $source, 'and so does its accessible name');
	pg_assert_contains("_sdProtoPicked();\n        _sdProtoListDraw();\n        _sdProtoSearchMark();\n        _sdProtoPlayState();", $source, 'a change of selection updates it');
}

// An address the server fills ('^^name^^' anywhere in it) is no hotspot in
// any source of collect(): the content link's href, the Attributes panel's
// href, a button, a link in text and one in custom HTML. Its field is
// listed in `urls` once; an address beside it stays.
function test_proto_hotspots_filled_address_in_each_source()
{
	$tree = array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'a', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'File', 'href' => '^^__field_file_url^^'), 'children' => array()),
		array('_id' => 'b', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Row', '_attrs' => array(array('name' => 'href', 'value' => '/item?id=^^id^^'))), 'children' => array()),
		array('_id' => 'c', 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Open', 'href' => '^^url^^'), 'children' => array()),
		array('_id' => 'd', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => '<a href="^^__field_file_url^^">x</a> <a href="/about">About</a>'), 'children' => array()),
		array('_id' => 'e', 'type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<a href="/p/^^slug^^">y</a>'), 'children' => array()),
		array('_id' => 'f', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Plain', 'href' => '/contact'), 'children' => array()),
	));
	$out = proto_hotspots_test_node('var c = H.collect(' . proto_hotspots_test_js($tree) . ');'
		. ' out = { spots: c.hotspots.map(function (s) { return s.nodeId + " " + s.source + " " + s.href + " " + s.index; }), urls: c.urls };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('d text /about 1', 'f href /contact 0'), $out['spots'], 'only the plain addresses; a text link keeps its index');
	pg_assert_same(array('__field_file_url', 'id', 'url', 'slug'), $out['urls'], 'each filled field once');
}

// The widgets' next pages: a checkout's next step, the cart a
// product goes to, the terms a checkout links are read as the pages a
// widget leads to. A page outside the design is no frame; one that is
// gone, 0, '' and a key ending in '_email_page_id' give nothing; two keys
// naming one page give it once.
function test_proto_hotspots_widget_next_pages()
{
	$keys = array('next_page_id' => 21, 'next_page_id_with_shipping' => 22, 'next_page_id_without_shipping' => 23, 'add_to_cart_next_page_id' => 24,
		'add_button_next_page_id' => 25, 'skip_button_next_page_id' => 26, 'cart_page_id' => 27, 'shop_page_id' => 28, 'catalog_listing_page_id' => 29,
		'catalog_detail_page_id' => 30, 'group_nav_page_id' => 31, 'terms_page_id' => 32, 'card_verification_number_page_id' => 33, 'address_type_page_id' => 34);
	$cart = array('regionType' => 'shopping_cart', 'next_page_id_with_shipping' => 41, 'next_page_id_without_shipping' => '41', 'order_receipt_email_page_id' => 43, 'cart_page_id' => 0, 'terms_page_id' => '', 'shop_page_id' => 99, 'detail_page_id' => 'tab:t44');
	$pages = array();
	foreach (array(40 => 'sepet', 41 => 'odeme', 42 => 'ozet', 43 => 'fis', 44 => 'urun') as $id => $name) {
		$pages[] = array('key' => ($id === 44 ? 't' : 'p') . $id, 'page_id' => ($id === 44 ? 0 : $id), 'page_name' => $name, 'tree' => array('_id' => 'r' . $id, 'type' => 'root', 'children' => $id === 40 ? array(array('_id' => 'w', 'type' => 'shared_ref', 'props' => array('sharedId' => 1), 'children' => array())) : array()));
	}
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', { 1: { name: "Cart", tree: null, system_region_config: ' . proto_hotspots_test_js(json_encode($cart)) . ' } });'
		. ' var l = H.layout(H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', []), {});'
		. ' out = { each: H.widgetPages(' . proto_hotspots_test_js($keys) . '), mail: H.widgetPages({ order_receipt_email_page_id: 5, welcome_email_page_id: 6 }),'
		. ' reaches: d.pages[0].widgets[0].reaches, unreached: H.problemsOf(l).unreached };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array_values($keys), $out['each'], 'every next-page setting is read, in its order');
	pg_assert_same(array(), $out['mail'], 'an e-mail page is no link');
	pg_assert_same(array('tab:t44', 41, 99), $out['reaches'], 'both shipping settings name odeme once; an unsaved tab by its reference; 0 and \'\' give nothing; a page outside the design stays a page id');
	pg_assert_same(array('p:p42', 'p:p43'), $out['unreached'], 'odeme by the cart\'s setting, the unsaved urun by its tab reference; ozet is not; the receipt e-mail is no link');
}

// What counts as a problem: a system widget's own buttons without an
// address are no links without a target; an e-mail page and the Page not
// found page are no pages no link leads to. A button with an address, a
// button outside a widget and an ordinary page nothing reaches stay.
function test_proto_hotspots_problems_only_fixable()
{
	$btn = function ($id, $href) { return array('_id' => $id, 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => $id, 'href' => $href), 'children' => array()); };
	$ref = function ($sid) { return array('_id' => 'r' . $sid, 'type' => 'shared_ref', 'props' => array('sharedId' => $sid), 'children' => array()); };
	$pages = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => array('_id' => 'a', 'type' => 'root', 'children' => array($ref(5), $btn('own', '')))),
		array('key' => 'p2', 'page_id' => 2, 'page_name' => 'hos-geldiniz', 'email' => true, 'tree' => array('_id' => 'b', 'type' => 'root', 'children' => array())),
		array('key' => 'p3', 'page_id' => 3, 'page_name' => 'bulunamadi', 'tree' => array('_id' => 'c', 'type' => 'root', 'children' => array($ref(6)))),
		array('key' => 'p4', 'page_id' => 4, 'page_name' => 'hakkimizda', 'tree' => array('_id' => 'd', 'type' => 'root', 'children' => array())),
	);
	$shared = array(
		5 => array('name' => 'Catalog', 'system_region_config' => '{"regionType":"catalog"}', 'tree' => array('_id' => 'w', 'type' => 'root', 'children' => array($btn('add', ''), $btn('apply', '#'), $btn('more', '/about'),
			array('_id' => 'reply', 'type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Reply', 'href' => '#'), 'children' => array()),
			array('_id' => 'remove', 'type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'Remove', 'href' => '#'), 'children' => array()),
			array('_id' => 'note', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => '<a href="#">see</a>'), 'children' => array())))),
		6 => array('name' => '404', 'system_region_config' => '{"regionType":"error_page"}', 'tree' => array('_id' => 'e', 'type' => 'root', 'children' => array())),
		7 => array('name' => 'Footer', 'tree' => array('_id' => 'f', 'type' => 'root', 'children' => array($btn('insta', '#')))),
	);
	$pages[0]['tree']['children'][] = $ref(7);
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', ' . proto_hotspots_test_js($shared) . ');'
		. ' var l = H.layout(H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', []), {});'
		. ' var p = H.problemsOf(l);'
		. ' out = { widget: d.pages[0].widgets[0].hotspots.map(function (s) { return s.nodeId; }),'
		. ' flags: d.pages.map(function (x) { return x.key + (x.email ? " email" : "") + (x.notFound ? " notFound" : ""); }),'
		. ' empty: p.empty.list.map(function (e) { return e.frame + " " + e.label; }), unreached: p.unreached, check: p.check };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('more', 'note'), $out['widget'], 'the widget keeps its button with an address and a link written in its text; its own buttons and links without one go');
	pg_assert_same(array('p1', 'p2 email', 'p3 notFound', 'p4'), $out['flags'], 'the e-mail page as the view marks it; the Page not found page by its widget');
	pg_assert_same(array('p:p1 own', 'p:p1 Catalog › see', 's:7 insta'), $out['empty'], 'a page\'s and a shared part\'s button without an address stay; the widget placed once counts on its page');
	pg_assert_same(array('p:p4'), $out['unreached'], 'hakkimizda stays; the e-mail page and the Page not found page are left out');
	pg_assert_same(4, $out['check'], 'three links and one page to check');
}

// The Problems list: one list, its groups in the order
// broken, without a target, unreached, each with its count; a link without
// a target has "Set a target"; with none the button still opens and the
// list says so; a long name is cut with an ellipsis.
function test_proto_hotspots_view_problems_one_list()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$broken = strpos($source, "group(_sdT('Broken links')");
	$empty = strpos($source, "if (!only) group(_sdT('Links without a target')");
	$unreached = strpos($source, "if (!only) group(_sdT('Pages no link leads to')");

	pg_assert_true($broken !== false && $empty !== false && $unreached !== false && $broken < $empty && $empty < $unreached, 'broken, without a target, unreached');
	pg_assert_contains("head.appendChild(_sdProtoEl('span', 'sd-proto-menu-head-n', '· ' + rows.length));", $source, 'each group\'s count');
	pg_assert_contains("set: { text: _sdT('Set a target'), go: function () { _sdProtoShowFrame(one.frame); _sdProtoSetTarget(one.frame, one.port); } } };", $source, 'a link without a target: Set a target');
	pg_assert_contains("_sdT('Every link leads to a page, and every page can be reached.')", $source, 'the list with no problem');
	pg_assert_contains("btn.disabled = false;", $source, 'the button opens with none too');
	pg_assert_contains("var email = _sdPageIsEmail(p, tree, _pages, configs) || mailed['tab:' + p.key] === true", $source, 'the view marks the e-mail pages');
	foreach (array('.sd-proto-problem-row {', '.sd-proto-problem-set {', '.sd-proto-problems-ok {', '.sd-proto-problem .sd-proto-li-to { max-width: 100%; overflow: hidden; text-overflow: ellipsis;') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// A system widget placed by one frame is part of it:
// no box of its own, its links are rows of that frame after the widget's
// name, the pages its settings lead to read-only rows with arrows; placed
// on two pages it stays a box; placed once inside a shared part it is part
// of that part. Everything reading rows counts them for the frame.
function test_proto_hotspots_widget_part_of_its_frame()
{
	$ref = function ($id, $sid) { return array('_id' => $id, 'type' => 'shared_ref', 'props' => array('sharedId' => $sid), 'children' => array()); };
	$btn = function ($id, $text, $href) { return array('_id' => $id, 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => $text, 'href' => $href), 'children' => array()); };
	$pages = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => array('_id' => 'a', 'type' => 'root', 'children' => array($ref('r1', 9), $ref('r2', 9), $ref('r3', 7), $ref('r4', 8)))),
		array('key' => 'p2', 'page_id' => 2, 'page_name' => 'about', 'tree' => array('_id' => 'b', 'type' => 'root', 'children' => array($ref('r5', 7), $ref('r6', 8)))),
		array('key' => 'p3', 'page_id' => 3, 'page_name' => 'login', 'tree' => array('_id' => 'c', 'type' => 'root', 'children' => array())),
		array('key' => 'p4', 'page_id' => 4, 'page_name' => 'cart', 'tree' => array('_id' => 'd', 'type' => 'root', 'children' => array())),
	);
	$shared = array(
		9 => array('name' => 'Login', 'system_region_config' => '{"regionType":"login_region","login_page_id":3,"redirect_page_id":77}',
			'tree' => array('_id' => 'w', 'type' => 'root', 'children' => array($btn('a', 'About us', '/about'), array('_id' => 't', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => '<a href="#">Help</a>'), 'children' => array())))),
		8 => array('name' => 'Search', 'system_region_config' => '{"regionType":"search_results"}', 'tree' => array('_id' => 's', 'type' => 'root', 'children' => array($btn('go', 'Go', '/about')))),
		7 => array('name' => 'Header', 'tree' => array('_id' => 'h', 'type' => 'root', 'children' => array($ref('r7', 6), $btn('logo', 'Logo', '/home')))),
		6 => array('name' => 'Mini cart', 'system_region_config' => '{"regionType":"shopping_cart","cart_page_id":4}', 'tree' => array('_id' => 'm', 'type' => 'root', 'children' => array($btn('a', 'Cart', '/cart')))),
	);
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', ' . proto_hotspots_test_js($shared) . ');'
		. ' var m = H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', ' . proto_hotspots_test_js($pages) . ');'
		. ' var l = H.layout(m, { "s:9": { x: 5000, y: 5000 } });'
		. ' var f = {}; l.frames.forEach(function (x) { f[x.id] = x; });'
		. ' var list = H.listOf(l, "p:p1");'
		. ' var bare = H.withoutShared(H.layout(m, {}, { sharedOff: true }));'
		. ' out = { boxes: d.shared.map(function (s) { return s.id; }), frames: l.frames.map(function (x) { return x.id; }),'
		. ' widgets: [d.pages[0].widgets.map(function (w) { return w.id + " " + w.kind; }), d.shared.filter(function (s) { return s.id === 7; })[0].widgets.map(function (w) { return w.id; })],'
		. ' rows: f["p:p1"].rows.map(function (r) { return r.port + " " + r.source + " " + (r.part || 0) + " " + r.label + " " + r.mark + " " + H.drawable(r); }),'
		. ' header: f["s:7"].rows.map(function (r) { return (r.part || 0) + " " + r.label + " " + r.mark; }),'
		. ' edges: l.edges.filter(function (e) { return e.from === "p:p1"; }).map(function (e) { return e.port + ">" + e.to; }),'
		. ' out: list.outgoing.map(function (r) { return r.label + " " + r.part + " " + r.setting + " " + r.drawable; }),'
		. ' parts: [f["p:p1"].parts, f["p:p2"].parts], pageIds: d.request.page_ids,'
		. ' counts: H.tabCounts(m), marks: H.canvasMarks(m, true).map(function (x) { return x.sharedId + " " + x.nodeId + " " + x.mark; }),'
		. ' empty: H.problemsOf(l).empty.list.map(function (e) { return e.frame + " " + e.label; }), unreached: H.problemsOf(l).unreached,'
		. ' back: [H.backTo(l, { frame: "s:9", nodeId: "a", index: -1, nth: -1 }), H.backTo(l, { frame: "s:9", nodeId: "", index: -1, nth: -1 }), H.backTo(l, H.linkSpot(l, "p:p1", "h1"))],'
		. ' rects: Object.keys(H.picRects(f["p:p1"].rows, [{ pic: "s9:a", left: 0, top: 10, w: 100, h: 20 }, { pic: "a", left: 0, top: 500, w: 100, h: 20 }], 0)),'
		. ' bare: [bare.frames.map(function (x) { return x.id; }), bare.edges.filter(function (e) { return e.from.charAt(0) === "s"; }).length, bare.headings.filter(function (h) { return h.id === "shared"; }).length] };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(7, 8), $out['boxes'], 'the login widget (one page, twice) and the mini cart (inside one part) are no boxes; the search on two pages stays one');
	pg_assert_same(array('p:p1', 'p:p2', 'p:p3', 'p:p4', 's:7', 's:8'), $out['frames'], 'a saved place of a widget without a box is ignored');
	pg_assert_same(array(array('9 login_region'), array(6)), $out['widgets'], 'two placements on one page are one; the part holds its widget');
	pg_assert_same(array('h0 btn 9 About us tab true', 'h1 text 9 Help empty true', 'h2 widget 9 login tab false', 'h3 widget 9 77 broken false'), $out['rows'], 'its links after the frame\'s own, then the pages its settings lead to, read-only; a gone page stays broken');
	pg_assert_same(array('0 Logo tab', '6 Cart tab', '6 cart tab'), $out['header'], 'inside a shared part it is part of that part');
	pg_assert_same(array('h0>p:p2', 'h2>p:p3'), $out['edges'], 'arrows from the page to the pages it leads to; no chip for a gone page');
	pg_assert_same(array('Login › About us 9 false true', 'Login › Help 9 false true', 'Login › login 9 true false', 'Login › 77 9 true false'), $out['out'], 'the Links tab names them after the widget, a setting row marked');
	pg_assert_same(array(array('s:7', 's:8'), array('s:7', 's:8')), $out['parts'], 'a widget without a box is no part; the part inside it is');
	pg_assert_same(array(3, 77, 4), $out['pageIds'], 'the pages its settings lead to are asked of the map read');
	pg_assert_same(array('out' => 4, 'in' => 1, 'broken' => 1), $out['counts']['p1'], 'the page counts its widget\'s links; the header\'s logo leads in');
	pg_assert_same(array('9 t empty'), $out['marks'], 'the canvas mark names the widget it is in');
	pg_assert_same(array('p:p1 Login › Help'), $out['empty'], 'a link without a target counts on its page');
	pg_assert_same(array(), $out['unreached'], 'about, login and cart are reached by the widgets and the part');
	pg_assert_same(array(array('frame' => 'p:p1', 'port' => 'h0'), array('frame' => 'p:p1', 'port' => 'h2'), array('frame' => 'p:p1', 'port' => 'h1')), $out['back'], 'the key back finds a widget\'s link on its page');
	pg_assert_same(array('h0'), $out['rects'], 'its mark stands on the page\'s picture by the widget\'s marker');
	pg_assert_same(array(array('p:p1', 'p:p2', 'p:p3', 'p:p4'), 0, 0), $out['bare'], 'Shared parts off: no shared frame, arrow or heading');
}

// The view's side of a widget placed by one frame: a widget's link drawn into the widget's entry, its
// setting rows opening the widget, the Links tab's group, and View ›
// "Shared parts" kept in this browser, the problems counted on every frame.
function test_proto_hotspots_view_widget_part_of_its_frame()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("var sid = row.part || ((from.kind === 'shared') ? from.sharedId : 0);", $source, 'drawing writes into the widget\'s entry');
	pg_assert_contains("var node = (row.source === 'widget') ? _sdProtoWidgetRef(row.part, item) : (root ? findNodeById(row.nodeId, root) : null);", $source, 'a setting row selects the widget');
	pg_assert_contains("_sdT('From this page\\'s widgets · {var:1}', fromWidgets.length)", $source, 'the Links tab\'s group');
	pg_assert_contains("_sdT('Change in the widget\\'s settings')", $source, 'the quiet link of a setting row');
	pg_assert_contains("window.localStorage.getItem('pg_proto_shared') !== '0'", $source, 'Shared parts on unless turned off in this browser');
	pg_assert_contains("var l = (whole.tree || _sdProtoSharedOn()) ? shown : H.withoutShared(shown);", $source, 'off, the column is not drawn');
	pg_assert_contains("_sdProto.issues = H.problemsOf(whole);", $source, 'its links still count');
}

// The e-mail pages' band: with opts.emails the pages marked
// e-mail leave their band and form the last one, headed "E-mail pages · N".
// Folded (the start) no frame is laid for them: the heading carries the
// action "show", the frames are marked folded at the band's chip row, a
// saved place of theirs is ignored, and withoutFolded() leaves them and
// their arrows out. Open, they are frames as in any band. The links and the
// problems count the same either way; without opts.emails nothing changes.
function test_proto_hotspots_email_band()
{
	$btn = function ($id, $href) { return array('_id' => $id, 'type' => 'component', 'props' => array('componentType' => 'btn', 'text' => $id, 'href' => $href), 'children' => array()); };
	$pages = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home', 'tree' => array('_id' => 'a', 'type' => 'root', 'children' => array($btn('go', '/about'), $btn('none', '')))),
		array('key' => 'p2', 'page_id' => 2, 'page_name' => 'about', 'tree' => array('_id' => 'b', 'type' => 'root', 'children' => array())),
		array('key' => 'p3', 'page_id' => 3, 'page_name' => 'welcome', 'email' => true, 'tree' => array('_id' => 'c', 'type' => 'root', 'children' => array($btn('back', '/home')))),
		array('key' => 'p4', 'page_id' => 4, 'page_name' => 'receipt', 'email' => true, 'tree' => array('_id' => 'd', 'type' => 'root', 'children' => array())),
	);
	$out = proto_hotspots_test_node('var d = H.design(' . proto_hotspots_test_js($pages) . ', {});'
		. ' var m = H.mark(d, ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', ' . proto_hotspots_test_js($pages) . ');'
		. ' var plain = H.layout(m, {});'
		. ' var shut = H.layout(m, { "p:p3": { x: 9000, y: 9000 } }, { emails: "E-mail pages" });'
		. ' var open = H.layout(m, {}, { emails: "E-mail pages", emailsOpen: true });'
		. ' var shown = H.withoutFolded(shut);'
		. ' var low = function (l) { return Math.max.apply(null, l.frames.filter(function (f) { return !f.email; }).map(function (f) { return f.y; })); };'
		. ' var row = shut.emails.place;'
		. ' out = { heads: [plain, shut, open].map(function (l) { return l.headings.filter(function (h) { return h.id === "emails"; }).map(function (h) { return h.label + "|" + (h.action || ""); }); }),'
		. ' folded: shut.frames.filter(function (f) { return f.folded; }).map(function (f) { return f.id + " " + (f.x === row.x && f.y === row.y); }),'
		. ' emails: [shut.emails.open, shut.emails.ids, open.emails.open, plain.emails === null],'
		. ' shown: [shown.frames.map(function (f) { return f.id; }), shown.edges.map(function (e) { return e.id; }), shown.headings.filter(function (h) { return h.id === "emails"; }).length],'
		. ' open: [open.frames.filter(function (f) { return f.folded; }).length, open.frames.filter(function (f) { return f.email; }).every(function (f) { return f.y > low(open); })],'
		. ' counts: [plain, shut, open].map(function (l) { var p = H.problemsOf(l); return [l.edges.length, p.check, p.empty.list.length, p.unreached.length]; }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(), array('E-mail pages · 2|show'), array('E-mail pages · 2|')), $out['heads'], 'no band without opts.emails; folded it says Show, open it does not');
	pg_assert_same(array('p:p3 true', 'p:p4 true'), $out['folded'], 'folded: no frame laid, a saved place ignored');
	pg_assert_same(array(false, array('p:p3', 'p:p4'), true, true), $out['emails'], 'the band\'s state and its pages');
	pg_assert_same(array(array('p:p1', 'p:p2'), array('p:p1|h0'), 1), $out['shown'], 'withoutFolded(): the folded frames and their arrows go, the heading stays');
	pg_assert_same(array(0, true), $out['open'], 'open: frames as in any band, the last one');
	pg_assert_same($out['counts'][0], $out['counts'][1], 'folded counts the same links and problems');
	pg_assert_same($out['counts'][0], $out['counts'][2], 'open counts the same links and problems');
}

// The view's side of the e-mail pages' band: the e-mail band behind View ›
// "E-mail pages" and its heading's Show, a folded frame opened first when
// something inside it is gone to, names far away, the legend, the four
// states.
function test_proto_hotspots_view_far_away_and_states()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains("emails: _sdT('E-mail pages'), emailsOpen: _sdProtoEmailsOn()", $source, 'the band\'s label and state handed to layout()');
	pg_assert_contains("window.localStorage.getItem('pg_proto_emails') === '1'", $source, 'E-mail pages folded unless opened in this browser');
	pg_assert_contains("window.localStorage.getItem('pg_proto_legend') !== '0'", $source, 'the legend shown until first closed');
	pg_assert_contains("var shown = H.withoutFolded(whole);", $source, 'the folded frames are not drawn');
	pg_assert_contains("if (item.kind === 'page' && item.email) _sdProtoEmails(true);", $source, 'what is gone to inside the folded band opens it first');
	pg_assert_contains("far: 0.35,", $source, 'names far away below 35%');
	pg_assert_contains("_sdT('Reading the links…')", $source, 'the reading state');
	pg_assert_contains("_sdT('Read again')", $source, 'the failed state');
	pg_assert_contains("_sdT('Add the next page')", $source, 'the one-page card');
	pg_assert_contains("_sdT('Viewing only: links cannot be changed here.')", $source, 'the viewing-only strip');
	foreach (array("_sdT('Page')", "_sdT('Shared part')", "_sdT('Link')", "_sdT('Broken link')", "_sdT('Link without a target')", "_sdT('Start')") as $row) {
		pg_assert_contains($row, $source, 'a row of the legend: ' . $row);
	}
	foreach (array('.sd-proto .pgc-far .sd-proto-head', '.sd-proto-farname {', 'calc(12px / var(--pgc-zoom', '.sd-proto-legend {', '.sd-proto-state {', '.sd-proto-viewonly {', '.sd-proto-email-row {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// layout() as a site map (opts.arrange 'tree'): rows by clicks from the
// start under their headings, a page under the page that first leads to
// it, a shared part's link and a widget's page counted for each page
// placing it, the loop back to the start changing nothing, the e-mail
// page, the shared parts and the chips not drawn, no saved place applied;
// a folded branch stands as one stack; the links count as in the flow.
function test_proto_hotspots_layout_as_a_site_map()
{
	$tab = function ($id, $to) {
		return array('nodeId' => $id, 'source' => 'href', 'href' => '/' . $to, 'label' => $to, 'mark' => 'tab', 'tab' => $to, 'draft' => false);
	};
	$page = function ($key, $hotspots, $shared = array(), $email = false) {
		return array('key' => $key, 'pageId' => (int) substr($key, 1), 'name' => $key, 'hotspots' => $hotspots, 'shared' => $shared, 'email' => $email);
	};
	$marked = array(
		'pages' => array(
			$page('p1', array($tab('a', 'p2'), $tab('b', 'p3'), $tab('c', 'p6'), array('nodeId' => 'x', 'source' => 'btn', 'href' => 'https://x.org/', 'label' => 'X', 'mark' => 'external', 'tab' => '', 'draft' => false))),
			$page('p2', array($tab('a', 'p4')), array(9)),
			$page('p3', array($tab('a', 'p4')), array(5)),
			$page('p4', array($tab('a', 'p1'))),
			$page('p5', array()),
			$page('p6', array(), array(), true),
			$page('p7', array($tab('a', 'p5'))),
			$page('p8', array()),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 1, 'loaded' => true, 'hotspots' => array($tab('h', 'p5'))),
			array('id' => 9, 'name' => 'Cart', 'pages' => 1, 'loaded' => true, 'widget' => 'cart', 'reaches' => array(8), 'hotspots' => array()),
		),
	);
	$opts = '{ arrange: "tree", emails: "E-mail pages", shared: "Shared parts", outside: "Outside this design", levelLabel: function (d) { return d === null ? "No link leads here" : (d === 0 ? "Start" : d + " clicks"); } }';
	$out = proto_hotspots_test_node('var m = ' . proto_hotspots_test_js($marked) . ';'
		. ' var o = ' . $opts . ';'
		. ' var l = H.layout(m, { "p:p1": { x: 9000, y: 9000 } }, o);'
		. ' o.folded = ["p:p2"];'
		. ' var f = H.layout(m, {}, o);'
		. ' var flow = H.layout(m, {}, {});'
		. ' var shown = H.withoutFolded(l);'
		. ' var at = function (lay) { var o = {}; lay.frames.filter(function (x) { return !x.folded; }).forEach(function (x) { o[x.id] = [x.x, x.y]; }); return o; };'
		. ' var counts = function (lay) { var p = H.problemsOf(lay); return [lay.edges.length, p.broken.list.length, p.unreached.length]; };'
		. ' out = { arrange: l.arrange, at: at(l), heads: l.headings.map(function (h) { return h.label + "@" + h.y; }), start: l.start,'
		. ' hidden: l.frames.filter(function (x) { return x.folded; }).map(function (x) { return x.id; }).concat(l.chips.filter(function (c) { return c.folded; }).map(function (c) { return c.id; })),'
		. ' shown: [shown.frames.map(function (x) { return x.id; }), shown.chips.length, shown.edges.map(function (e) { return e.id + ">" + e.to; })],'
		. ' lines: l.tree.lines.map(function (x) { return x.from + ">" + x.to; }), under: [l.tree.under["p:p1"], l.tree.under["p:p2"], l.tree.parent["p:p4"]],'
		. ' fit: [H.fitStart(l), H.fitStart(flow)],'
		. ' folded: [at(f), f.tree.stacks, f.tree.folded], counts: [counts(flow), counts(l), counts(f)], emails: l.emails, flowArrange: flow.arrange === undefined,'
		. ' widgetPath: [H.pathOf(l, "p:p1", "p:p8"), H.pathOf(flow, "p:p1", "p:p8")] };');

	if ($out === null) {
		return;
	}

	pg_assert_same('tree', $out['arrange'], 'the arrangement named');
	pg_assert_same(array(
		'p:p1' => array(344, 40), 'p:p2' => array(172, 308), 'p:p3' => array(688, 308),
		'p:p4' => array(0, 576), 'p:p5' => array(688, 576), 'p:p7' => array(0, 844), 'p:p8' => array(344, 576),
	), $out['at'], 'rows by clicks, room under each row for the names far away, each page under the page that first leads to it; the saved place of the start not applied');
	pg_assert_same(array('Start@0', '1 clicks@268', '2 clicks@536', 'No link leads here@804'), $out['heads'], 'a heading a row, last the pages no link from the start leads to');
	pg_assert_same('p:p1', $out['start'], 'the first tab is the start');
	pg_assert_same(array('p:p6', 's:5', 's:9', 'c:0'), $out['hidden'], 'the e-mail page, the shared parts and the chips are not drawn');
	pg_assert_same(array(array('p:p1', 'p:p2', 'p:p3', 'p:p4', 'p:p5', 'p:p7', 'p:p8'), 0, array('p:p1|h0>p:p2', 'p:p1|h1>p:p3', 'p:p2|h0>p:p4', 'p:p3|h0>p:p4', 'p:p4|h0>p:p1', 'p:p7|h0>p:p5')), $out['shown'], 'withoutFolded(): the pages and the arrows between them');
	pg_assert_same(array('p:p1>p:p2', 'p:p1>p:p3', 'p:p2>p:p4', 'p:p3>p:p5', 'p:p2>p:p8'), $out['lines'], 'a part\'s link and a widget\'s page lead from the page placing it');
	pg_assert_same(array(5, 2, 'p:p2'), $out['under'], 'the branch counts; of two pages leading to one, the first in the strip\'s order is its parent');
	pg_assert_same(array(
		array('p:p1' => array(172, 40), 'p:p2' => array(0, 308), 'p:p3' => array(344, 308), 'p:p5' => array(344, 576), 'p:p7' => array(0, 844)),
		array(array('of' => 'p:p2', 'count' => 2, 'x' => 0, 'y' => 576, 'w' => 248, 'h' => 64)),
		array('p:p2'),
	), $out['folded'], 'a folded branch: one stack under its page, its pages not drawn');
	pg_assert_same($out['counts'][0], $out['counts'][1], 'the site map counts the same links and problems as the flow');
	pg_assert_same($out['counts'][0], $out['counts'][2], 'folded too');
	pg_assert_same(array(array('x' => 0, 'y' => 0), array('x' => 408, 'y' => 0)), $out['fit'], 'Fit on a map too large starts at the site map\'s top left, not at its centred start; the flow at the start frame');
	pg_assert_same(null, $out['emails'], 'no e-mail band in the site map');
	pg_assert_true($out['flowArrange'], 'the flow arrangement is unchanged');
	// The Links tab's "N clicks from Start" and Shortest path read pathOf():
	// a page a system widget's settings lead to is as many clicks away as
	// its row in the site map says, through the part placing the widget.
	$widget = array(
		'frames' => array('p:p1', 'p:p2', 'p:p8'),
		'edges' => array('p:p1|h0', ''),
		'hops' => array(
			array('from' => 'p:p1', 'to' => 'p:p2', 'edge' => 'p:p1|h0', 'via' => ''),
			array('from' => 'p:p2', 'to' => 'p:p8', 'edge' => '', 'via' => 's:9'),
		),
	);
	pg_assert_same(array($widget, $widget), $out['widgetPath'], 'a widget\'s page is reached through the part placing it, in both arrangements');
}

// The view's side of the site map: View › Arrange by with Flow and Site
// map kept in this browser, the folds kept per design, the switches and
// Tidy up the site map does not use disabled with their reason, the lines,
// the stacks, the fold buttons and Unfold all, frames that keep their
// place, a folded page opened first, the Links tab's clicks from Start.
function test_proto_hotspots_view_site_map()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		"_sdT('Arrange by')" => 'the menu\'s title',
		"_sdProtoMenuRow('bi-columns-gap', _sdT('Flow'), false" => 'Flow',
		"_sdProtoMenuRow('bi-diagram-2', _sdT('Site map'), false" => 'Site map',
		"row.setAttribute('role', 'menuitemradio');" => 'one of two',
		"window.localStorage.getItem('pg_proto_arrange') === 'tree'" => 'kept in this browser',
		"'pg_proto_fold_' + ((_design && _design.styleId)" => 'the folds kept per design',
		"arrange: _sdProtoTree() ? 'tree' : 'flow', folded: _sdProtoFolded(), levelLabel: _sdProtoLevelLabel" => 'handed to layout()',
		"_sdT('No link leads here')" => 'the last row\'s heading',
		"_sdT('The site map shows the pages only.')" => 'Shared parts and E-mail pages disabled with their reason',
		"_sdT('Pages are arranged by the site map.')" => 'Tidy up disabled with its tip',
		"ui.tidy.disabled = viewOnly || tree;" => 'Tidy up off in the site map and while viewing only',
		"fixed: function (item) { return !!(_sdProto.layout && _sdProto.layout.tree) && item.kind !== 'sketch'; }," => 'frames are not dragged',
		"if (whole.tree) _sdProtoFoldButton(item, node, whole.tree);" => 'the fold button at a frame\'s foot',
		"_sdProtoTreeDraw(whole);" => 'the lines and stacks drawn',
		"_sdT('Unfold all')" => 'Unfold all',
		"if (item.kind === 'page' && !item.email && _sdProtoUnfoldTo(id)) return;" => 'a page in a folded branch unfolded first',
		"_sdT('{var:1} clicks from Start', n)" => 'the Links tab\'s clicks from Start',
		"_sdT('Show the path')" => 'Show the path',
	) as $needle => $what) {
		pg_assert_contains($needle, $source, $what);
	}
	foreach (array('.sd-proto .sd-proto-tree-line {', '.sd-proto-fold {', '.sd-proto-stack {', '.sd-proto-unfold {', '.sd-proto-list-clicks {', '.sd-vb-menu .sd-vb-row:disabled', '.sd-vb-row-tick') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The Status lens's pure parts: a page's publish state from its tab
// (statusOf), the filter chips with their counts, only those with pages
// (statusChips), and which frames a chip keeps lit (statusMatch).
function test_proto_hotspots_status_of()
{
	$out = proto_hotspots_test_node('out = {'
		. ' of: [H.statusOf({ saved: false, draft: false }), H.statusOf({ saved: true, draft: true }), H.statusOf({ saved: true, draft: true, scheduled: true }),'
		. ' H.statusOf({ saved: true, draft: false, changed: true }), H.statusOf({ saved: true, draft: false }), H.statusOf({ saved: true, draft: false, scheduled: true }),'
		. ' H.statusOf({ saved: false, draft: true, scheduled: true }), H.statusOf(null)],'
		. ' chips: H.statusChips([{ status: "draft", review: "waiting" }, { status: "draft" }, { status: "changed", review: "approved" }, { status: "live", review: "approved" }, { status: "scheduled", review: "changes_requested" }]),'
		. ' none: H.statusChips([]),'
		. ' match: [H.statusMatch({ status: "draft", review: "waiting" }, "all"), H.statusMatch({ status: "draft", review: "waiting" }, "draft"), H.statusMatch({ status: "draft", review: "waiting" }, "waiting"),'
		. ' H.statusMatch({ status: "live", review: "approved" }, "draft"), H.statusMatch({ status: "live" }, ""), H.statusMatch({ status: "live", review: "approved" }, "approved")] };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('draft', 'draft', 'scheduled', 'changed', 'live', 'live', 'draft', 'draft'), $out['of'], 'an unsaved tab is a draft; a draft with a time ahead is scheduled; a live page with a newer draft is changed');
	pg_assert_same(array(
		array('key' => 'all', 'count' => 5),
		array('key' => 'draft', 'count' => 2),
		array('key' => 'changed', 'count' => 1),
		array('key' => 'waiting', 'count' => 1),
		array('key' => 'changes_requested', 'count' => 1),
		array('key' => 'approved', 'count' => 2),
	), $out['chips'], 'All first, then only the chips with pages, in the board\'s order');
	pg_assert_same(array(array('key' => 'all', 'count' => 0)), $out['none'], 'no pages: All alone');
	pg_assert_same(array(true, true, true, false, true, true), $out['match'], 'a chip keeps its pages lit; no chip or All keeps every page');
}

// The Visitors lens's arrows: each element's address resolved
// as a link of the map, its clicks summed by the tab frame it opens; an
// address that opens no tab (a site page not in the design, a draft not a
// tab, an outside address, a button without one) is drawn nowhere but
// counts in the total with "other".
function test_proto_hotspots_visitor_edges()
{
	$tabs = array(
		array('key' => 'p1', 'page_id' => 1, 'page_name' => 'home'),
		array('key' => 'p2', 'page_id' => 3, 'page_name' => 'shop'),
	);
	$page = array('other' => 40, 'elements' => array(
		array('url' => '/shop', 'label' => 'Shop', 'clicks' => 20),
		array('url' => '/', 'label' => 'Logo', 'clicks' => 50),
		array('url' => '/home', 'label' => 'Home', 'clicks' => 30),
		array('url' => '/about', 'label' => 'About', 'clicks' => 5),
		array('url' => '/draft-page', 'label' => 'Soon', 'clicks' => 5),
		array('url' => '//other.org/', 'label' => 'Partner', 'clicks' => 5),
		array('url' => '', 'label' => 'Menu', 'clicks' => 5),
		array('url' => '/shop', 'label' => 'Buy', 'clicks' => 0),
	));
	$out = proto_hotspots_test_node('var read = ' . proto_hotspots_test_js(proto_hotspots_test_read()) . ', tabs = ' . proto_hotspots_test_js($tabs) . ';'
		. 'out = { one: H.visitorEdges(' . proto_hotspots_test_js($page) . ', read, tabs), none: H.visitorEdges(null, read, tabs) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(160, $out['one']['total'], 'every click counts in the total, other included');
	pg_assert_same(array(
		array('frame' => 'p:p1', 'clicks' => 80, 'share' => 0.5, 'weight' => 5),
		array('frame' => 'p:p2', 'clicks' => 20, 'share' => 0.125, 'weight' => 3),
	), $out['one']['frames'], 'the clicks summed by the tab frame each address opens, most first');
	pg_assert_same(array('total' => 0, 'frames' => array()), $out['none'], 'no read: nothing');
}

// The view's side of the Visitors lens: the row only where it is offered,
// the views read and the selected page's clicks, the line under a page's
// name, the arrows' notes through the canvas core, the legend's states.
function test_proto_hotspots_view_visitors_lens()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_graph_canvas.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		"_sdProtoMenuRow('bi-people', _sdT('Visitors'), false" => 'the row',
		"ui.lensVisitors.hidden = !_sdProtoVisitorsOffered();" => 'offered only with sdDesign.protoVisitors',
		"_pgApiPost('prototype_visitors', { style_id: _design.styleId })" => 'the views read',
		"_pgApiPost('page_clicks', { page_id: row.id })" => 'the selected page\'s clicks',
		"window.PGProtoHotspots.visitorEdges(sel.page, _sdProto.read, _sdProto.readTabs)" => 'clicks by the frame they open',
		"canvas.note(e.id, { label: label, weight: one.weight })" => 'the arrow carries its clicks',
		"row.views === 1 ? _sdT('1 view') : _sdT('{var:1} views', _sdProtoVisitorsNum(row.views))" => 'views under the name, one view in the singular',
		"one.clicks === 1 ? _sdT('1 click') : _sdT('{var:1} clicks', _sdProtoVisitorsNum(one.clicks))" => 'clicks on an arrow, one click in the singular',
		"_sdT('Not live yet')" => 'a page not live',
		"_sdT('Last 30 days')" => 'the window',
		"_sdT('No live pages yet.')" => 'no live page',
		"_sdT('No visits in the last 30 days.')" => 'no visit',
		"_sdT('Turn on Clicks and scrolling to see which links visitors press.')" => 'the switch off',
		"_sdT('Open Features')" => 'the link for whoever may turn it on',
	) as $needle => $what) {
		pg_assert_contains($needle, $source, $what);
	}
	pg_assert_contains('note: note,', $core, 'the core puts a note on an arrow');
	pg_assert_contains('noteDraw(one);', $core, 'the note follows the arrow when it is drawn again');
	foreach (array('.sd-proto-vis-bar {', '.sd-proto-vis-fill {', '.sd-proto-vis-note {', '.sd-proto .pgc-edge-label {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// The view's side of the Status lens: View › Show on pages with Nothing
// and Status kept in this browser, the button's words, the review read
// for an operator who may share, the pills, marks and bubbles painted on
// the frames, the filter chips, the legend's colours, the comments part's
// counts a page.
function test_proto_hotspots_view_status_lens()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$comments = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_comments.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		"_sdT('Show on pages')" => 'the menu\'s title',
		"_sdProtoMenuRow('bi-slash-circle', _sdT('Nothing'), false" => 'Nothing',
		"_sdProtoMenuRow('bi-flag', _sdT('Status'), false" => 'Status',
		"(kept === 'status' || (kept === 'visitors' && _sdProtoVisitorsOffered())) ? kept : ''" => 'kept in this browser',
		"_sdT('View · {var:1}', lens === 'visitors' ? _sdT('Visitors') : _sdT('Status'))" => 'the button reads View · Status or View · Visitors',
		"if (_sdProtoLensOn() !== 'status' || !_pgPrototypeShareReady()) return;" => 'the review read only for an operator who may share',
		"_pgApiPost('prototype_status', { style_id: _design.styleId })" => 'the read',
		"window.PGProtoHotspots.statusOf({" => 'the publish state from the tab',
		"H.statusChips(rows)" => 'the chips',
		"H.statusMatch(row, _sdProto.statusFilter)" => 'the filter dims the others',
		"_sdT('Filter by status')" => 'the chips\' toolbar named',
		"_sdT('{var:1} open comments', row.comments)" => 'the bubble',
		"ui.legendStatus.hidden = !on;" => 'the legend\'s colours while the lens is on',
		"_sdProtoStatusPaint();" => 'painted after a draw',
	) as $needle => $what) {
		pg_assert_contains($needle, $source, $what);
	}
	pg_assert_contains('K._sdProtoCommentsMark(openCount(), S.stamp > S.seen, pageCounts());', $comments, 'the comments part hands its counts a page');
	// The top edge is a shadow of the frame: a search hit's ring and the
	// shortest path's ring keep theirs beside it while the lens is on.
	foreach (array('found' => '0 0 0 3px var(--sd-proto-found)', 'found-on' => '0 0 0 6px var(--sd-proto-found)', 'path-on' => '0 0 0 3px var(--sd-proto-path)', 'path-none' => '0 0 0 3px var(--pgc-in)') as $state => $ring) {
		pg_assert_contains('.sd-proto .pgc-node.sd-proto-frame[class*="sd-proto-st-"].sd-proto-' . $state . ' { box-shadow: inset 0 3px 0 var(--sd-st), ' . $ring . ', 0 2px 8px rgba(0,0,0,.35); }', $css, 'the lens keeps the ' . $state . ' ring');
	}
	foreach (array('.sd-proto-head2 {', '.sd-proto-pill {', '.sd-proto-rv {', '.sd-proto-cmb {', '.sd-proto-filter {', '.sd-proto-filter-btn {', '.sd-proto .pgc-node.sd-proto-dim {', '.sd-proto-fardot.sd-proto-fardot-status {', '.sd-proto-legend-status {', '.sd-vb-btn.sd-proto-lens-on {') as $selector) {
		pg_assert_contains($selector, $css, 'styled: ' . $selector);
	}
}

// "Export site map…": the rows both the printed sheet and the
// CSV are built from (siteMapRows), by clicks from the start page, each
// page under the page that first leads to it as in the site map, the
// pages no link leads to last; an e-mail page left out as the site map
// leaves it; the links out and in and the problems a page; the CSV with
// its byte order mark, quoted cells and the formula guard (siteMapCsv).
function test_proto_hotspots_site_map_rows()
{
	$tab = function ($id, $to) {
		return array('nodeId' => $id, 'source' => 'href', 'href' => '/' . $to, 'label' => $to, 'mark' => 'tab', 'tab' => $to, 'draft' => false);
	};
	$page = function ($key, $name, $hotspots, $shared = array(), $email = false) {
		return array('key' => $key, 'pageId' => (int) substr($key, 1), 'name' => $name, 'hotspots' => $hotspots, 'shared' => $shared, 'email' => $email);
	};
	$marked = array(
		'pages' => array(
			$page('p1', '=Home', array($tab('a', 'p2'), $tab('b', 'p3'), $tab('c', 'p6'), array('nodeId' => 'x', 'source' => 'btn', 'href' => 'https://x.org/', 'label' => 'X', 'mark' => 'external', 'tab' => '', 'draft' => false))),
			$page('p2', "Shop, \"best\"\nnew", array($tab('a', 'p4')), array(9)),
			$page('p3', 'About', array($tab('a', 'p4')), array(5)),
			$page('p4', 'Blog', array($tab('a', 'p1'))),
			$page('p5', 'Contact', array()),
			$page('p6', 'Welcome mail', array(), array(), true),
			$page('p7', 'Old', array($tab('a', 'p5'))),
			$page('p8', 'Cart', array(
				array('nodeId' => 'e', 'source' => 'href', 'href' => '', 'label' => 'Soon', 'mark' => 'empty', 'tab' => '', 'draft' => false),
				array('nodeId' => 'g', 'source' => 'href', 'href' => '/gone', 'label' => 'Gone', 'mark' => 'broken', 'tab' => '', 'draft' => false),
			)),
		),
		'shared' => array(
			array('id' => 5, 'name' => 'Header', 'pages' => 1, 'loaded' => true, 'hotspots' => array($tab('h', 'p5'))),
			array('id' => 9, 'name' => 'Cart', 'pages' => 1, 'loaded' => true, 'widget' => 'cart', 'reaches' => array(8), 'hotspots' => array()),
		),
	);
	$status = array(
		'p:p1' => array('saved' => true, 'draft' => false, 'address' => '/', 'title' => 'Welcome'),
		'p:p2' => array('saved' => true, 'draft' => true, 'address' => '/shop', 'title' => ''),
		'p:p3' => array('saved' => true, 'draft' => false, 'changed' => true, 'address' => '/about', 'title' => '+1 deal'),
		'p:p7' => array('saved' => true, 'draft' => true, 'scheduled' => true, 'address' => '/old', 'title' => '@old'),
	);
	$words = array(
		'head' => array('Page', 'Address', 'Title', 'Status', 'Clicks from Start', 'Links out', 'Links in', 'Problems'),
		'status' => array('live' => 'Live', 'draft' => 'Draft', 'changed' => 'Changed', 'scheduled' => 'Scheduled'),
	);
	$out = proto_hotspots_test_node('var m = ' . proto_hotspots_test_js($marked) . ', st = ' . proto_hotspots_test_js($status) . ';'
		. ' var flow = H.layout(m, {}, {}), tree = H.layout(m, {}, { arrange: "tree" });'
		. ' var rows = H.siteMapRows(flow, st);'
		. ' var one = H.siteMapRows(H.layout({ pages: [m.pages[4]], shared: [] }, {}, {}), function (f) { return { saved: true, address: "/contact" }; });'
		. ' out = { rows: rows, same: JSON.stringify(H.siteMapRows(tree, st)) === JSON.stringify(rows), one: one, none: H.siteMapRows(null, null),'
		. ' csv: H.siteMapCsv(rows, ' . proto_hotspots_test_js($words) . '),'
		. ' cells: ["=1+2", "+x", "-y", "@z", "a,b", "say \"hi\"", "two\nlines", "plain", 12, null, "-", " =no", "\t=1+2", "\r=1+2"].map(H.csvCell) };');

	if ($out === null) {
		return;
	}

	$row = function ($id, $name, $address, $title, $status, $clicks, $o, $i, $problems) {
		return array('id' => $id, 'name' => $name, 'address' => $address, 'title' => $title, 'status' => $status, 'clicks' => $clicks, 'out' => $o, 'in' => $i, 'problems' => $problems);
	};
	pg_assert_same(array(
		$row('p:p1', '=Home', '/', 'Welcome', 'live', 0, 4, 1, 0),
		$row('p:p2', "Shop, \"best\"\nnew", '/shop', '', 'draft', 1, 1, 1, 0),
		$row('p:p3', 'About', '/about', '+1 deal', 'changed', 1, 1, 1, 0),
		$row('p:p4', 'Blog', '', '', 'draft', 2, 1, 2, 0),
		$row('p:p8', 'Cart', '', '', 'draft', 2, 2, 0, 2),
		$row('p:p5', 'Contact', '', '', 'draft', 2, 0, 2, 0),
		$row('p:p7', 'Old', '/old', '@old', 'scheduled', null, 1, 0, 1),
	), $out['rows'], 'by clicks from Start, each page under the page that first leads to it (a shared part\'s link and a widget\'s page from the page placing it), the unreached last; the e-mail page left out; a page with no facts a draft');
	pg_assert_true($out['same'], 'the same rows from either arrangement');
	pg_assert_same(array($row('p:p5', 'Contact', '/contact', '', 'live', 0, 0, 0, 0)), $out['one'], 'a design of one page: its start, the facts from a function');
	pg_assert_same(array(), $out['none'], 'no layout: no rows');
	pg_assert_same(array("'=1+2", "'+x", "'-y", "'@z", '"a,b"', '"say ""hi"""', "\"two\nlines\"", 'plain', '12', '', "'-", ' =no', "'\t=1+2", "\"'\r=1+2\""), $out['cells'], 'a cell starting a formula (a leading tab or CR too) gets an apostrophe; a comma, a quote or a line break is quoted');
	pg_assert_same("\xEF\xBB\xBF" . implode("\r\n", array(
		'Page,Address,Title,Status,Clicks from Start,Links out,Links in,Problems',
		"'=Home,/,Welcome,Live,0,4,1,0",
		"\"Shop, \"\"best\"\"\nnew\",/shop,,Draft,1,1,1,0",
		"About,/about,'+1 deal,Changed,1,1,1,0",
		'Blog,,,Draft,2,1,2,0',
		'Cart,,,Draft,2,2,0,2',
		'Contact,,,Draft,2,0,2,0',
		"Old,/old,'@old,Scheduled,,1,0,1",
	)) . "\r\n", $out['csv'], 'the CSV: UTF-8 with a byte order mark, the heads, a row a page, empty clicks for a page no link leads to');
}

// The view's side of "Export site map…": the More menu's row, the dialog,
// the printed sheet built with DOM nodes in a hidden frame (never
// innerHTML), the CSV download.
function test_proto_hotspots_view_export_site_map()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		"_sdProtoMenuRow('bi-file-earmark-arrow-down', _sdT('Export site map…'), false, function () { _sdProtoExportOpen(); });" => 'the More menu\'s row',
		"[tidy, reload, ui.pathBtn, exportRow]" => 'last in More',
		"esc(_sdT('Export site map'))" => 'the dialog\'s title',
		"_sdT('The pages of this design by clicks from the start page.')" => 'the dialog\'s line',
		"esc(_sdT('Print or save as PDF'))" => 'Print or save as PDF',
		"esc(_sdT('Download CSV'))" => 'Download CSV',
		"window.PGProtoHotspots.siteMapRows(map, function (item) {" => 'the rows from the whole layout',
		"var frame = document.createElement('iframe');" => 'a hidden frame, no window opened',
		"box.appendChild(mk('div', 'name', row.name));" => 'a name written as text',
		"break-inside: avoid;" => 'a box never breaks across sheets',
		"win.print();" => 'printed from the frame',
		"window.PGProtoHotspots.siteMapCsv(rows, {" => 'the CSV',
		"a.download = base + '-site-map.csv';" => 'the file\'s name',
		"el.className = 'dialog pg-dialog-centered sd-chrome-dialog sd-proto-export';" => 'centred and drawn on the chrome\'s dark tokens, as Share prototype beside it',
		"el.setAttribute('data-bs-theme', 'dark');" => 'Bootstrap\'s dark controls in it',
	) as $needle => $what) {
		pg_assert_contains($needle, $source, $what);
	}
	$at = strpos($source, 'function _sdProtoExportPrint(');
	$end = strpos($source, 'function _sdProtoExportCsv(');
	pg_assert_true($at !== false && $end !== false && strpos(substr($source, $at, $end - $at), 'innerHTML') === false, 'the printed sheet never uses innerHTML');
	pg_assert_contains('.dialog.sd-proto-export {', $css, 'the dialog styled');
}

// A look, a palette or light/dark changed while the view is open: its
// pictures are drawn again once, after the last change, and the old one
// stays in its box until the new one has loaded. While the view is closed
// nothing is read, timed or drawn.
function test_proto_hotspots_open_view_pictures_follow_the_look()
{
	$code = '';
	foreach (array('_sdProtoPicFollow', '_sdProtoPicNextDrop', '_sdProtoPicPump', '_sdProtoPicMake') as $name) {
		$fn = proto_hotspots_test_designer_fn($name);
		pg_assert_true($fn !== '', $name . ' is found');
		$code .= $fn . "\n";
	}
	$out = proto_hotspots_test_node($code . <<<'JS'

var SD_PROTO_PIC = { loading: 6 }, look = 'a', reads = 0, timers = [], settles = 0;
var setTimeout = function (fn, ms) { timers.push({ fn: fn, ms: ms }); return timers.length; };
var clearTimeout = function (n) { if (n) timers[n - 1] = null; };
var run = function () { var due = timers.filter(function (t) { return t && t.ms === 250; }); timers = timers.map(function (t) { return t && t.ms === 250 ? null : t; }); due.forEach(function (t) { t.fn(); }); return due.length; };
var document = { createElement: function () {
    return { style: {}, on: {}, parentNode: null, setAttribute: function () {}, addEventListener: function (n, fn) { this.on[n] = fn; } };
} };
var made = [];
function box() {
    return { kids: [], get firstChild() { return this.kids[0] || null; },
        insertBefore: function (f) { f.parentNode = this; this.kids.unshift(f); made.push(f); },
        removeChild: function (f) { f.parentNode = null; this.kids.splice(this.kids.indexOf(f), 1); } };
}
var ids = ['p', 'q', 'far'];
var _sdProto = { open: true, byId: {}, pics: { gen: 1, live: {}, near: { p: true, q: true, far: true }, wait: ids.slice(), boxes: {}, cache: {}, loading: 0, full: null, follow: 0 } };
ids.forEach(function (id) { _sdProto.byId[id] = { id: id }; _sdProto.pics.boxes[id] = box(); });
var P = _sdProto.pics;
function _sdProtoMoving() { return false; }
function _sdProtoPicMax() { return 48; }
function _sdProtoPicInput(item) { reads++; return { raw: item.id, payload: null, ask: '', page: null, key: item.id + look }; }
function _sdPreviewDocHtml(html, raw) { return raw + look; }
function _sdProtoPicLoaded() {}
function _sdProtoPicCap() {}
function _sdProtoPicSettle() { settles++; }
H.picDoc = function (doc) { return doc; };
var load = function () { var was = made; made = []; was.forEach(function (f) { if (f.parentNode) f.on.load(); }); return was.length; };
var shown = function () { return ids.map(function (id) { return P.boxes[id].kids.map(function (f) { return f.srcdoc; }).join('+'); }).join(' '); };

out = {};
_sdProtoPicPump();
out.first = [load(), shown(), P.loading];

P.near.far = false;
look = 'b'; _sdProtoPicFollow();
look = 'c'; _sdProtoPicFollow();
look = 'd'; _sdProtoPicFollow();
out.before = [made.length, shown()];
out.timers = run();
out.loading = shown();
P.full = 'q';
out.after = [load(), shown(), P.loading, settles];
P.full = null;

// Coming near, the page left out is drawn.
P.near.far = true; P.wait.push('far'); _sdProtoPicPump();
out.near = [load(), shown()];

// Changed again while loading: the half-loaded ones go, one new each.
look = 'e'; _sdProtoPicFollow(); run();
look = 'f'; _sdProtoPicFollow(); run();
out.twice = shown();
load();
out.twiceAfter = [shown(), P.loading];

// Changed and put back while loading: the old one is right again.
look = 'g'; _sdProtoPicFollow(); run();
look = 'f'; _sdProtoPicFollow(); run();
out.back = [shown(), P.loading, P.wait.length];
made = [];

// Nothing changed; the view closed.
_sdProtoPicFollow(); run();
out.same = made.length;
_sdProto.open = false; look = 'h'; reads = 0; timers = [];
_sdProtoPicFollow();
out.closed = [timers.length, reads, made.length];
JS
	);
	if ($out === null) {
		return;
	}
	pg_assert_same(array(3, 'pa qa fara', 0), $out['first'], 'the view opened');
	pg_assert_same(array(0, 'pa qa fara'), $out['before'], 'nothing is drawn while the changes come');
	pg_assert_same(1, $out['timers'], 'three quick changes, one drawing');
	pg_assert_same('pd+pa qd+qa fara', $out['loading'], 'the new one loads under the old one, a page far from the view waits');
	pg_assert_same(array(2, 'pd qd fara', 0, 1), $out['after'], 'loaded, it takes the old one\'s place; the page opened whole is measured again');
	pg_assert_same(array(1, 'pd qd fard'), $out['near'], 'a page coming near is drawn then');
	pg_assert_same('pf+pd qf+qd farf+fard', $out['twice'], 'a second change drops the one still loading');
	pg_assert_same(array('pf qf farf', 0), $out['twiceAfter'], 'one picture a box, no place of the queue kept');
	pg_assert_same(array('pf qf farf', 0, 0), $out['back'], 'put back before it loaded, the old one stays');
	pg_assert_same(0, $out['same'], 'the same look draws nothing');
	pg_assert_same(array(0, 0, 0), $out['closed'], 'no timer, no key read and no picture while the view is closed');
}

// Every way to change the look tells the pictures.
function test_proto_hotspots_look_changes_tell_the_pictures()
{
	foreach (array('_sdThemeApply', 'applyCanvasTheme') as $name) {
		pg_assert_contains('_sdProtoPicFollow();', proto_hotspots_test_designer_fn($name), $name . '()');
	}
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("document.addEventListener('pg-design-theme-change', _sdProtoPicFollow);", $source, 'Settings › Theme and a version put back');
	pg_assert_contains("_sdThemeFileHint();\n            _sdProtoPicFollow();", str_replace("\r\n", "\n", $source), 'the theme file');
	pg_assert_contains('clearTimeout(P.follow);', proto_hotspots_test_designer_fn('_sdProtoPicReset'), 'a new drawing of the map makes them anyway');
	pg_assert_contains('_sdProtoPicNextDrop(pic);', proto_hotspots_test_designer_fn('_sdProtoPicCap'), 'a picture taken away takes the one loading in its place along');
}
