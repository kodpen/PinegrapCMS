<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual designer's half of parts placed outside their detail
 * widget: the widget kinds equal the server's (pg_sw_away_kinds()), and
 * _sdPartOf(), _sdPartRefusal() and _sdPartNode() (run under Node) answer as
 * pg_sw_away_of() and pg_sw_away_read_only() do, so the editor refuses what
 * the server would not draw and writes the node shape the server reads.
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

function _wpad_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The pure helpers, from SD_PART_KINDS to the end of _sdPartNode().
function _wpad_block()
{
	$js = _wpad_js();
	$start = strpos($js, "\n    var SD_PART_KINDS = ");
	$fn = ($start === false) ? false : strpos($js, "\n    function _sdPartNode(", $start);
	$end = ($fn === false) ? false : strpos($js, "\n    }\n", $fn);
	return ($start === false || $end === false) ? '' : substr($js, $start, $end - $start + 6);
}

// $script run under Node after the helpers: its JSON answer, or null when
// Node is missing.
function _wpad_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgwpad');
	file_put_contents($file, _wpad_block() . "\n" . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return json_decode(implode("\n", $out), true);
}

function _wpad_el($tag, $children = array(), $props = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
}

// The editor offers parts of the same widget kinds the server draws.
function test_widget_parts_anywhere_designer_kinds_twin()
{
	pg_assert_true(_wpad_block() !== '', 'the helpers are found');
	pg_assert_true(preg_match("/var SD_PART_KINDS = \\[(.*?)\\];/", _wpad_js(), $m) === 1, 'SD_PART_KINDS is found');
	preg_match_all("/'([a-z_]+)'/", $m[1], $kinds);
	pg_assert_same(pg_sw_away_kinds(), $kinds[1]);
}

// Each node: the editor's refusal is '' exactly where the server draws the
// part, with the reason the editor names; partOf reads alike.
function test_widget_parts_anywhere_designer_refusal_twin()
{
	$price = _wpad_el('div', array(), array('_bindings' => array('text' => '__price_formatted')));
	$cases = array(
		array($price, ''),
		array(_wpad_el('div', array($price, _wpad_el('img', array(), array('_bindings' => array('src' => '__image_url'))))), ''),
		array(_wpad_el('nav', array(_wpad_el('ol', array(_wpad_el('li'))))), ''),
		array(_wpad_el('div', array(_wpad_el('input'))), 'control'),
		array(_wpad_el('FORM'), 'control'),
		array(_wpad_el('div', array(_wpad_el('span'), _wpad_el('button'))), 'control'),
		array(_wpad_el('select'), 'control'),
		array(_wpad_el('script'), 'control'),
		array(array('type' => 'content', 'props' => array('contentType' => 'messages'), 'children' => array()), 'messages'),
		array(array('type' => 'content', 'props' => array('contentType' => 'Custom_PHP'), 'children' => array()), 'code'),
		array(array('type' => 'content', 'props' => array('contentType' => 'variant_attr'), 'children' => array()), 'control'),
		array(array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Hi'), 'children' => array()), ''),
		array(_wpad_el('div', array(), array('_bindings' => array('action' => 'add_to_cart'))), 'action'),
		array(_wpad_el('div', array(), array('_bindings' => array('section' => 'eo_totals'))), 'action'),
		array(_wpad_el('div', array(), array('_bindings' => array('action' => ''))), ''),
		array(_wpad_el('div', array(), array('_bindings' => array('action' => '0'))), ''),
		array(_wpad_el('div', array(), array('_bindings' => array('section' => array()))), ''),
		array(array('type' => 'shared_ref', 'props' => array('sharedId' => 4), 'children' => array()), 'shared'),
		array(array('type' => 'region', 'props' => array(), 'children' => array()), 'region'),
		array(array('type' => 'loop_area', 'props' => array(), 'children' => array()), 'loop'),
		array(array('type' => 'loop_area', 'props' => array('source' => ''), 'children' => array()), 'loop'),
		array(array('type' => 'loop_area', 'props' => array('source' => 'product.images'), 'children' => array($price)), ''),
		array(array('type' => 'recipient_loop_area', 'props' => array(), 'children' => array()), 'loop'),
		array(array('type' => 'semantic', 'children' => array()), ''),
	);
	$of = array(
		array('props' => array('partOf' => 12)),
		array('props' => array('partOf' => '12')),
		array('props' => array('partOf' => '007')),
		array('props' => array('partOf' => '')),
		array('props' => array('partOf' => 'x1')),
		array('props' => array('partOf' => -3)),
		array('props' => array('partOf' => 0)),
		array('props' => array('partOf' => 1.5)),
		array('props' => array()),
		array('type' => 'semantic'),
	);
	$nodes = array();
	foreach ($cases as $c) {
		$nodes[] = $c[0];
	}
	$res = _wpad_node('console.log(JSON.stringify({ why: ' . json_encode($nodes) . '.map(_sdPartRefusal), of: '
		. json_encode($of) . '.map(_sdPartOf) }));');
	if ($res === null) {
		return;
	}
	if (!pg_assert_true(is_array($res) && isset($res['why'], $res['of']), 'the script answers')) {
		return;
	}
	foreach ($cases as $i => $c) {
		pg_assert_same($c[1], $res['why'][$i], 'reason of case ' . $i);
		pg_assert_same(pg_sw_away_read_only($c[0]), $res['why'][$i] === '', 'server agrees on case ' . $i);
	}
	foreach ($of as $i => $node) {
		pg_assert_same(pg_sw_away_of($node), $res['of'][$i], 'partOf of case ' . $i);
	}
}

// The placed node carries partOf as the server reads it, fresh ids, and no
// partOf below it; the server writes its marker without partOf.
function test_widget_parts_anywhere_designer_node_shape()
{
	$inner = _wpad_el('span', array(), array('partOf' => 9, '_bindings' => array('text' => '__price_formatted')));
	$inner['_id'] = 'a2';
	$node = _wpad_el('div', array($inner), array('cssClass' => 'price'));
	$node['_id'] = 'a1';
	$res = _wpad_node('var n = 0; var src = ' . json_encode($node) . ';'
		. 'var part = _sdPartNode(src, "31", function () { return "n" + (++n); });'
		. 'console.log(JSON.stringify({ part: part, src: src }));');
	if ($res === null) {
		return;
	}
	if (!pg_assert_true(is_array($res) && isset($res['part']), 'the script answers')) {
		return;
	}
	$part = $res['part'];
	pg_assert_same(31, $part['props']['partOf']);
	pg_assert_same(31, pg_sw_away_of($part));
	pg_assert_same('n1', $part['_id']);
	pg_assert_same('n2', $part['children'][0]['_id']);
	pg_assert_false(isset($part['children'][0]['props']['partOf']), 'no partOf below the part');
	pg_assert_same('price', $part['props']['cssClass']);
	pg_assert_same($node, $res['src'], 'the source node is left as it was');
	$marker = pg_sw_away_marker($part);
	pg_assert_contains('<!--pg-wpart:31:', $marker);
	pg_assert_false(strpos(base64_decode(strtr(substr($marker, strlen('<!--pg-wpart:31:'), -3), '-_', '+/')), 'partOf') !== false, 'the marker holds no partOf');
}

// A top-level member of the designer source, from its start to its closing
// brace at four spaces.
function _wpad_member($start)
{
	$js = _wpad_js();
	$from = strpos($js, "\n    " . $start);
	if ($from === false) {
		return '';
	}
	if (strpos($start, 'var ') === 0) {
		// A one-line list ends on its line, a longer one at its brace.
		$eol = strpos($js, "\n", $from + 1);
		if (substr(rtrim(substr($js, $from, $eol - $from)), -1) === ';') {
			return substr($js, $from, $eol - $from + 1);
		}
		$end = strpos($js, "\n    };\n", $from);
		return ($end === false) ? '' : substr($js, $from, $end - $from + 7);
	}
	$end = strpos($js, "\n    }\n", $from);
	return ($end === false) ? '' : substr($js, $from, $end - $from + 6);
}

// The part markers the site writes for page tree $node: one per part node
// outside a widget, none below a part.
function _wpad_markers($node)
{
	if (!is_array($node) || (isset($node['type']) && $node['type'] === 'shared_ref')) {
		return '';
	}
	if (pg_sw_away_of($node) > 0) {
		return pg_sw_away_marker($node);
	}
	$html = '';
	foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
		$html .= _wpad_markers($child);
	}
	return $html;
}

// The load's loop tails under Node: a block the open page places as a part
// of the widget is not added back into the widget's tree, and the editor
// adds a tail exactly where the server does once it has handed the page's
// parts to the widget (pg_sw_away_hand() before pg_sw_default_loop_tails()).
function test_widget_parts_anywhere_designer_loop_tail_part()
{
	$members = array('var SD_COND_NAMES = ', 'function _sdListIsSourced(', 'function _sdPartPlaced(',
		'var SW_DEFAULT_LOOP_TAILS = ', 'function _sdMainLoop(', 'function _sdPagePartsOf(',
		'function _sdDefaultLoopTails(', 'function _sdLoopBlocksInRows(');
	$code = '';
	foreach ($members as $m) {
		$part = _wpad_member($m);
		if (!pg_assert_true($part !== '', 'the designer source has ' . trim($m, ' (='))) {
			return;
		}
		$code .= $part . "\n";
	}
	$stubs = '';
	foreach (array('_sdPartOrderItemForm', '_sdPartOrderItemGiftCard', '_sdPartCartItemForm', '_sdPartCartItemGiftCard',
		'_sdPartCartItemSchedule', '_sdPartCatalogCrossSell') as $fn) {
		$stubs .= 'function ' . $fn . '() { return [{ type: "semantic", props: { tag: "div", tail: "' . $fn . '" }, children: [] }]; }' . "\n";
	}
	$sid = 7;
	$price = _wpad_el('div', array(), array('_bindings' => array('text' => '__price_formatted')));
	$loop = array('type' => 'loop_area', 'props' => array(), 'children' => array($price));
	$with_loop = array('type' => 'root', 'props' => array(), 'children' => array(_wpad_el('section', array($loop))));
	$no_loop = array('type' => 'root', 'props' => array(), 'children' => array($price));
	$related = array('type' => 'loop_area', 'props' => array('source' => 'product.related', 'partOf' => $sid), 'children' => array($price));
	$legacy = _wpad_el('div', array(), array('partOf' => $sid, '_bindings' => array('html' => '__cross_sell_html')));
	$refused = _wpad_el('div', array(_wpad_el('input')), array('partOf' => $sid, '_bindings' => array('html' => '__cross_sell_html')));
	$other = $related;
	$other['props']['partOf'] = 8;
	$nested = _wpad_el('div', array(_wpad_el('div', array($related))));
	$page = function ($nodes) {
		return array('type' => 'root', 'props' => array(), 'children' => array_merge(
			array(array('type' => 'shared_ref', 'props' => array('sharedId' => 7), 'children' => array())), $nodes));
	};
	// [widget tree, page tree, the Cross-sell is added]
	$cases = array(
		array($with_loop, $page(array()), true),
		array($with_loop, $page(array($related)), false),
		array($with_loop, $page(array($legacy)), false),
		array($with_loop, $page(array($nested)), false),
		array($no_loop, $page(array($related)), false),
		array($no_loop, $page(array()), true),
		array($with_loop, $page(array($other)), true),
		array($with_loop, $page(array($refused)), true),
	);
	$js = $stubs . $code . 'var cases = ' . json_encode($cases) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { var t = c[0];'
		. ' var added = _sdDefaultLoopTails(t, "catalog_item_view", {}, _sdPagePartsOf(c[1], ' . $sid . '));'
		. ' return { added: added, tails: JSON.stringify(t).split("_sdPartCatalogCrossSell").length - 1 }; })));';
	$res = _wpad_node($js);
	if ($res === null) {
		return;
	}
	if (!pg_assert_true(is_array($res) && count($res) === count($cases), 'the script answers')) {
		return;
	}
	foreach ($cases as $i => $c) {
		pg_assert_same($c[2], $res[$i]['added'], 'Cross-sell added in case ' . $i);
		pg_assert_same($c[2] ? 1 : 0, $res[$i]['tails'], 'Cross-sell blocks in the widget tree, case ' . $i);
		// The server, handed the page's markers first, agrees.
		$html = _wpad_markers($c[1]);
		$configs = array($sid => array('regionType' => 'catalog_item_view', '_tree_json' => json_encode($c[0])));
		pg_sw_away_hand($html, $configs, 't.');
		$tree = json_decode($configs[$sid]['_tree_json'], true);
		pg_assert_same($c[2], pg_sw_default_loop_tails($tree, 'catalog_item_view', array()), 'server agrees on case ' . $i);
	}
}

// An element standing in a list row of the widget (a crumb, a related
// product's card) is not offered as a part: outside its widget it stands
// after the main loop, where no row fills its values, and moving it out
// took it off the list. The list itself, and an element of the record, are.
function test_widget_parts_anywhere_designer_row_element_not_offered()
{
	$code = '';
	foreach (array('var SD_PART_KINDS = ', 'function _sdListIsSourced(', 'function _sdListsAbove(', 'function _sdPartOffered(') as $m) {
		$part = _wpad_member($m);
		if (!pg_assert_true($part !== '', 'the designer source has ' . trim($m, ' (='))) {
			return;
		}
		$code .= $part . "\n";
	}
	$card = _wpad_el('a', array(_wpad_el('span', array(), array('_bindings' => array('text' => '__related_name')))));
	$list = array('type' => 'loop_area', 'props' => array('source' => 'product.related'), 'children' => array(_wpad_el('div', array($card))));
	$price = _wpad_el('span', array(), array('_bindings' => array('text' => '__price')));
	$box = _wpad_el('div', array($list));
	$main = array('type' => 'loop_area', 'props' => array(), 'children' => array($price, $box));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($main));
	// Paths of child indexes from the widget's root.
	$cases = array(
		array(array(0, 0), 7),          // the price, a value of the record
		array(array(0, 1), 7),          // the box holding the list
		array(array(0, 1, 0), 7),       // the list itself
		array(array(0, 1, 0, 0), 0),    // a row's column
		array(array(0, 1, 0, 0, 0), 0), // the card in the row
		array(array(0, 1, 0, 0, 0, 0), 0),
	);
	$js = 'var widget = ' . json_encode($tree) . ";\n"
		. 'var _sharedCache = { 7: { tree: widget } };' . "\n"
		. 'function _isInsideSystemWidget(n) { return n === widget ? 0 : 7; }' . "\n"
		. 'function _sdComponentOnly() { return false; }' . "\n"
		. 'function _sdPartKindOf(sid) { return "catalog_item_view"; }' . "\n"
		. 'function _sdAnyParent(node) { var hit = null; (function walk(p) { (p.children || []).forEach(function (c) { if (c === node) hit = p; else walk(c); }); })(widget); return hit ? { parent: hit, sid: 7 } : null; }' . "\n"
		. $code
		. 'var cases = ' . json_encode(array_map(function ($c) { return $c[0]; }, $cases)) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (path) { var n = widget; path.forEach(function (i) { n = n.children[i]; }); return _sdPartOffered(n); })));';
	$res = _wpad_node($js);
	if ($res === null) {
		return;
	}
	foreach ($cases as $i => $c) {
		pg_assert_same($c[1], isset($res[$i]) ? $res[$i] : null, 'offered as a part, case ' . $i);
	}
}

// The editor's _sdPartPlaced() agrees with pg_sw_placed() on every token: a
// list's name holds a dot, which matches only a dot ('order.returns' is not
// placed by a field named order_returns).
function test_widget_parts_anywhere_designer_placed_twin()
{
	$code = _wpad_member('var SD_COND_NAMES = ') . _wpad_member('function _sdPartPlaced(');
	$bound = function ($token) {
		return array('type' => 'root', 'props' => array(), 'children' => array(_wpad_el('span', array(), array('_bindings' => array('text' => $token)))));
	};
	$list = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array('source' => 'order.returns'), 'children' => array())));
	$cases = array(
		array($bound('order_returns'), array('order.returns')),
		array($bound('orderXreturns'), array('order.returns')),
		array($list, array('order.returns')),
		array($list, array('order.return')),
		array($bound('__returns_list'), array('__returns')),
		array($bound('__returns'), array('__returns')),
	);
	$res = _wpad_node($code . 'var cases = ' . json_encode($cases) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return _sdPartPlaced(c[0], c[1]); })));');
	if ($res === null) {
		return;
	}
	foreach ($cases as $i => $c) {
		pg_assert_same(pg_sw_placed($c[0], $c[1]), isset($res[$i]) ? $res[$i] : null, 'editor and server agree, case ' . $i);
	}
}
