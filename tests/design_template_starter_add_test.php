<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts a design template adds to a starter layout
 * ('starter_add'): where they go, on the server and in the editor, that the
 * Online Store's product page shows the product's code and its attributes
 * with them, and that every other product page keeps the starter as it is.
 * An order page's event lines are read in tests/order_event_lines_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
require_once(__DIR__ . '/helpers/template_threads.php');

function starter_add_test_node($label, $token = '', $children = array())
{
	return array(
		'type' => 'semantic',
		'props' => ($token === '') ? array('customName' => $label) : array('customName' => $label, '_bindings' => array('text' => $token)),
		'children' => $children,
	);
}

// A starter in small: a picture beside a column of name, price and text.
function starter_add_test_tree()
{
	return array('type' => 'root', 'props' => array('id' => 'r'), 'children' => array(
		starter_add_test_node('picture'),
		starter_add_test_node('column', '', array(
			starter_add_test_node('name', '__short_description'),
			starter_add_test_node('price', '', array(starter_add_test_node('amount', '__price_formatted'))),
			starter_add_test_node('text', '__description'),
			starter_add_test_node('name again', '__short_description'),
		)),
	));
}

function starter_add_test_adds()
{
	return array(
		array('after' => '__short_description', 'nodes' => array(starter_add_test_node('code', '__name'))),
		array('after' => '__description', 'nodes' => array(starter_add_test_node('one'), starter_add_test_node('two'))),
		array('after' => '__not_in_the_layout', 'nodes' => array(starter_add_test_node('lost'))),
	);
}

// The names of a tree's nodes, in the order they are drawn.
function starter_add_test_names($node)
{
	$names = isset($node['props']['customName']) ? array($node['props']['customName']) : array();

	foreach ($node['children'] as $child) {
		$names = array_merge($names, starter_add_test_names($child));
	}

	return $names;
}

// Every node of a tree that holds, or is under, one drawn for $token.
function starter_add_test_find($node, $test)
{
	if ($test($node)) {
		return $node;
	}

	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		$found = starter_add_test_find($child, $test);
		if ($found !== null) {
			return $found;
		}
	}

	return null;
}

function test_starter_add_puts_the_parts_after_the_bound_element()
{
	$tree = pg_design_template_starter_add(starter_add_test_tree(), starter_add_test_adds());

	pg_assert_same(
		array('picture', 'column', 'name', 'code', 'price', 'amount', 'text', 'one', 'two', 'name again'),
		starter_add_test_names($tree),
		'after the first element bound to the token; a token not in the layout adds nothing'
	);
	pg_assert_same(array(0, 1, 2, 3, 4, 5, 6), array_keys($tree['children'][1]['children']), 'the children stay a list');
}

function test_starter_add_without_parts_leaves_the_layout()
{
	$tree = starter_add_test_tree();

	foreach (array(null, array(), 'x', array(array('after' => '__description')), array(array('nodes' => array(array())))) as $adds) {
		pg_assert_same($tree, pg_design_template_starter_add($tree, $adds), 'the same layout');
	}

	pg_assert_same(null, pg_design_template_starter_add(null, starter_add_test_adds()), 'a layout nobody handed in stays missing');
}

// The editor builds the starter itself when a template is opened.
function test_starter_add_editor_twin()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, "\n    function _swStarterAdd(");
	pg_assert_true($start !== false, 'the function');
	$body = substr($js, $start, strpos($js, "\n    }\n", $start) - $start + 6);
	$script = $body . "\nprocess.stdout.write(JSON.stringify([_swStarterAdd(" . json_encode(starter_add_test_tree()) . ', ' . json_encode(starter_add_test_adds())
		. '), _swStarterAdd(' . json_encode(starter_add_test_tree()) . ', undefined)]));';
	$file = tempnam(sys_get_temp_dir(), 'pgsa');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same(
		array(pg_design_template_starter_add(starter_add_test_tree(), starter_add_test_adds()), starter_add_test_tree()),
		json_decode(implode("\n", $out), true),
		'the editor and the server draw the same layout'
	);
	pg_assert_true(preg_match('/_swStarterAdd\(_buildStarterTree\(kind, \{ dataView: wcfg \}\), w\.starter_add\)/', $js) === 1, 'opening a template adds the parts');
}

// The Online Store names two parts; the other templates with a product page
// open with the starter as it is.
function test_starter_add_only_the_online_store_names_parts()
{
	$with = array();
	$pages = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);

		foreach ($tpl['widgets'] as $key => $w) {
			if (isset($w['starter_add']) && pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null) !== 'order_view') {
				$with[] = $id . '/' . $key;
			}
		}

		foreach ($tpl['widgets'] as $key => $w) {
			if (pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null) === 'catalog_item_view') {
				$pages++;
				pg_assert_same('starter', $w['tree'], $id . '/' . $key . ': the starter');
			}
		}
	}

	pg_assert_true($pages >= 36, 'the templates with a product page were read');
	pg_assert_same(array('pinegrap-store/product_detail'), $with, 'no other widget but the order pages');

	$starter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($starter, "case 'catalog_item_view': {", strpos($starter, 'function _buildStarterTree('));
	$case = substr($starter, $from, strpos($starter, "\n            case '", $from + 10) - $from);
	pg_assert_false(strpos($case, "text: '__name'"), 'the shared starter itself shows no code');
	pg_assert_false(strpos($case, 'product.attributes'), 'and no attribute list');
	pg_assert_same(1, substr_count($case, "_bindings: { text: '__description' }"), 'the place of the attribute list');
	pg_assert_true(strpos($case, "_bindings: { text: '__short_description' }") !== false, 'the place of the code');
}

function test_design_template_store_product_page_shows_code_and_attributes()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.6.2', '>='), 'the version moved with the page');

	$w = $tpl['widgets']['product_detail'];
	pg_assert_same('starter', $w['tree'], 'the editor\'s layout');
	pg_assert_same(array('__short_description', '__description'), array_column($w['starter_add'], 'after'), 'the code under the name, the list under the text');

	$code = $w['starter_add'][0]['nodes'][0];
	pg_assert_true(preg_match('/\bsmall\b/', $code['props']['cssClass']) === 1, 'small type');
	pg_assert_true(preg_match('/\bpg-hide-if-empty\b/', $code['props']['cssClass']) === 1, 'no label without a code');
	pg_assert_true(strpos(json_encode($code), 'Product ID \/ SKU') !== false || strpos(json_encode($code), json_encode(lang('Product ID / SKU'))) !== false, 'named as the panel names it');
	$value = starter_add_test_find($code, function ($node) {
		return isset($node['props']['_bindings']['text']) && ($node['props']['_bindings']['text'] === '__name');
	});
	pg_assert_true(is_array($value), 'the product\'s code');
	pg_assert_true(preg_match('/\btext-break\b/', $value['props']['cssClass']) === 1 && preg_match('/\bpg-field-value\b/', $value['props']['cssClass']) === 1, 'a long code wraps; the line goes with it');
	pg_assert_same(array(array('name' => 'dir', 'value' => 'ltr')), $value['props']['_attrs'], 'read left to right on a right-to-left site');

	$list = $w['starter_add'][1]['nodes'][0];
	pg_assert_true(preg_match('/\bpg-hide-if-empty\b/', $list['props']['cssClass']) === 1, 'no box for a product without attributes');
	$loop = starter_add_test_find($list, function ($node) {
		return ($node['type'] === 'loop_area') && isset($node['props']['source']) && ($node['props']['source'] === 'product.attributes');
	});
	pg_assert_true(is_array($loop), 'the list of the product\'s attributes');
	pg_assert_same(array('__attr_name', '__attr_value'), array($loop['children'][0]['props']['_bindings']['text'], $loop['children'][1]['props']['_bindings']['text']), 'name and value');

	// Not on the card, not in the cart (their own part of #19417).
	foreach ($tpl['widgets'] as $key => $other) {
		if ($key !== 'product_detail' && is_array($other['tree'])) {
			pg_assert_same(null, starter_add_test_find($other['tree'], function ($node) {
				return isset($node['props']['_bindings']['text']) && in_array($node['props']['_bindings']['text'], array('__name', '__item_name'), true);
			}), $key . ': no code');
		}
	}
}
