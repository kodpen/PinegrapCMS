<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tabs of a designed product page that have no content
 * (includes/fn/widgets_catalog.php, assets/js/pg_civ_variants.js): the
 * Details pane of a page saved before the mark, a tab set with nothing left,
 * the tab of a pane that waits for a variant, and the link to the shop when
 * the product is gone.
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

function product_empty_tabs_test_el($tag, $class, $children = array(), $extra = array())
{
	return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag, 'cssClass' => $class), $extra), 'children' => $children);
}

// The starter's tab section as pages saved it: no mark on the Details pane.
// $panes: id suffix => the pane's children; the first is the open one.
function product_empty_tabs_test_tree($panes, $prefix = 'civtab_ab12c_')
{
	$nav = array();
	$frame = array();
	foreach (array_keys($panes) as $i => $n) {
		$nav[] = product_empty_tabs_test_el('li', 'nav-item', array(array('type' => 'content', 'props' => array(
			'contentType' => 'heading', 'tag' => 'button', 'text' => 'Tab ' . $n, 'cssClass' => 'nav-link' . ($i === 0 ? ' active' : ''),
			'_attrs' => array(array('name' => 'data-bs-toggle', 'value' => 'tab'), array('name' => 'data-bs-target', 'value' => '#' . $prefix . $n)),
		), 'children' => array())));
		$frame[] = product_empty_tabs_test_el('div', 'tab-pane fade' . ($i === 0 ? ' show active' : ''), $panes[$n], array('id' => $prefix . $n));
	}

	return array('type' => 'root', 'props' => array(), 'children' => array(
		product_empty_tabs_test_el('h1', '', array(), array('text' => 'Name')),
		product_empty_tabs_test_el('div', 'mt-5', array(
			product_empty_tabs_test_el('ul', 'nav nav-tabs', $nav),
			product_empty_tabs_test_el('div', 'tab-content p-3 border border-top-0', $frame),
		)),
	));
}

function product_empty_tabs_test_details()
{
	return array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Sample', '_bindings' => array('text' => '__details')), 'children' => array());
}

function product_empty_tabs_test_region()
{
	return array('type' => 'region', 'props' => array('regionType' => 'comments_block', 'regionName' => ''), 'children' => array());
}

function product_empty_tabs_test_pane_class($tree)
{
	return $tree['children'][1]['children'][1]['children'][0]['props']['cssClass'];
}

function test_product_empty_tabs_saved_details_pane_is_marked()
{
	$tree = product_empty_tabs_test_tree(array(0 => array(product_empty_tabs_test_details()), 1 => array()));
	_pg_civ_mark_details_pane($tree);
	pg_assert_same('tab-pane fade show active pg-hide-if-empty', product_empty_tabs_test_pane_class($tree));

	$once = $tree;
	_pg_civ_mark_details_pane($tree);
	pg_assert_same($once, $tree, 'a marked pane stays as it is');
}

// Anything the designer added to the pane, and a tab set made by hand, stays.
function test_product_empty_tabs_other_panes_are_left_alone()
{
	$more = product_empty_tabs_test_tree(array(0 => array(product_empty_tabs_test_details(), product_empty_tabs_test_el('div', 'x', array(), array('id' => 'size-guide')))));
	$own = product_empty_tabs_test_tree(array(0 => array(product_empty_tabs_test_details())), 'mytab_');
	$other = product_empty_tabs_test_tree(array(0 => array(product_empty_tabs_test_el('p', '', array(), array('_bindings' => array('text' => '__description'))))));

	foreach (array($more, $own, $other) as $tree) {
		$before = $tree;
		_pg_civ_mark_details_pane($tree);
		pg_assert_same($before, $tree);
	}
}

// The last tab the tree gives up takes the menu, the frame and their holder.
function test_product_empty_tabs_nothing_left_in_the_tree()
{
	$tree = product_empty_tabs_test_tree(array(2 => array(product_empty_tabs_test_region())));
	_pg_civ_drop_comments_frame($tree);
	pg_assert_same(1, count($tree['children']), 'only the name is left');

	$tree = product_empty_tabs_test_tree(array(2 => array(product_empty_tabs_test_region())));
	$tree['children'][1]['children'][] = product_empty_tabs_test_el('p', '', array(), array('text' => 'Note'));
	_pg_civ_drop_comments_frame($tree);
	pg_assert_same(1, count($tree['children'][1]['children']), 'menu and frame gone');
	pg_assert_same('Note', $tree['children'][1]['children'][0]['props']['text'], 'what stood beside them stays');
}

function test_product_empty_tabs_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains('_pg_civ_mark_details_pane($tree_decoded);', $source, 'the pane is marked before the widget is drawn');
	pg_assert_contains("h(\$not_found_message), 'warning', pg_catalog_item_gone_link_html(pg_wishlist_widget_shop_url(0)))", $source, 'a gone product leads to the shop');
	pg_assert_contains("/includes/fn/mail_link_gone.php');", $source, 'the link\'s module is loaded');
}

// The variant chooser's tabs under Node: a small DOM, the script's own
// settleTab(). Returns what is shown after each state of the Details pane.
function product_empty_tabs_test_run($states, $others)
{
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_civ_variants.js');
	$from = strpos($source, '    function settleTab(');
	pg_assert_true($from !== false, 'the script has settleTab()');
	$to = strpos($source, "\n    }\n", $from);
	$script = substr($source, $from, $to - $from + 7) . <<<'JS'

function el(cls, attrs, kids) {
	var e = { cls: cls.split(' '), attrs: attrs || {}, kids: kids || [], hidden: false, parentNode: null, id: (attrs || {}).id || '' };
	e.kids.forEach(function (k) { k.parentNode = e; });
	e.classList = {
		contains: function (c) { return e.cls.indexOf(c) !== -1; },
		add: function (c) { if (e.cls.indexOf(c) === -1) e.cls.push(c); },
		remove: function (c) { e.cls = e.cls.filter(function (x) { return x !== c; }); },
		toggle: function (c, on) { on ? e.classList.add(c) : e.classList.remove(c); }
	};
	e.getAttribute = function (n) { return n in e.attrs ? e.attrs[n] : null; };
	e.setAttribute = function (n, v) { e.attrs[n] = String(v); };
	e.removeAttribute = function (n) { delete e.attrs[n]; };
	Object.defineProperty(e, 'tagName', { value: (attrs || {}).tag || 'DIV' });
	e.closest = function (s) { var c = s.slice(1), n = e; while (n && n.cls.indexOf(c) === -1) n = n.parentNode; return n; };
	e.querySelectorAll = function () {
		var found = [];
		(function walk(n) { n.kids.forEach(function (k) { if (k.attrs['data-bs-toggle']) found.push(k); walk(k); }); })(e);
		return found;
	};
	return e;
}
var panes = [], items = [];
for (var i = 0; i <= OTHERS; i++) {
	// As the server leaves it: Details waits, the first other tab is open.
	var on = OTHERS ? i === 1 : false;
	items.push(el('nav-item', { tag: 'LI' }, [el('nav-link' + (on ? ' active' : ''), { tag: 'BUTTON', 'data-bs-toggle': 'tab', 'data-bs-target': '#t_' + i })]));
	panes.push(el('tab-pane fade' + (on ? ' show active' : ''), { id: 't_' + i }));
}
items[0].hidden = panes[0].hidden = true;
var nav = el('nav nav-tabs', {}, items), frame = el('tab-content', {}, panes), scope = el('', {}, [nav, frame]);
scope.querySelector = function () { return null; };
var document = { getElementById: function (id) { return panes.filter(function (p) { return p.id === id; })[0] || null; } };
console.log(JSON.stringify(STATES.map(function (full) {
	if (full === 'press') {
		items.forEach(function (li, n) { li.kids[0].classList.toggle('active', n === 0); });
		panes.forEach(function (p, n) { p.classList.toggle('active', n === 0); p.classList.toggle('show', n === 0); });
		return null;
	}
	panes[0].hidden = !full;
	settleTab(scope, panes[0]);
	return [
		items.map(function (li) { return li.hidden ? '-' : (li.kids[0].classList.contains('active') ? 'open' : 'tab'); }).join(),
		panes.map(function (p) { return p.classList.contains('active') && p.classList.contains('show') ? 'open' : '-'; }).join(),
		nav.hidden || frame.hidden
	];
})));
JS;
	$script = strtr($script, array('OTHERS' => (string) $others, 'STATES' => json_encode($states)));
	$file = tempnam(sys_get_temp_dir(), 'pgcivtabs');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$text = implode("\n", $out);
	$data = json_decode($text, true);
	pg_assert_true(is_array($data), 'the script runs: ' . $text);

	return $data;
}

function test_product_empty_tabs_follow_the_variant()
{
	$r = product_empty_tabs_test_run(array(false, true, 'press', false), 2);
	if ($r === null) {
		return;
	}
	pg_assert_same(array('-,open,tab', '-,open,-', false), $r[0], 'no details: no tab');
	pg_assert_same(array('tab,open,tab', '-,open,-', false), $r[1], 'details: the tab comes, the open one stays');
	pg_assert_same(array('-,open,tab', '-,open,-', false), $r[3], 'the open tab goes: the first one left opens');
}

function test_product_empty_tabs_alone_follow_the_variant()
{
	$r = product_empty_tabs_test_run(array(false, true, false), 0);
	if ($r === null) {
		return;
	}
	pg_assert_same(true, $r[0][2], 'nothing to show: menu and frame hidden');
	pg_assert_same(array('open', 'open', false), $r[1], 'the only tab opens');
	pg_assert_same(true, $r[2][2], 'and goes again');
}
