<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the layout gallery's starters (includes/fn/widgets_starters.php)
 * fit a phone: a number box takes its width from a column, a row holding a
 * box or a button wraps, and a long word in a product's name breaks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function widget_starters_quantity_width_test_classes($node)
{
	$class = isset($node['props']['cssClass']) ? (string) $node['props']['cssClass'] : '';
	return preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY);
}

// Every node of the starter with the node holding it: array(node, parent).
function widget_starters_quantity_width_test_nodes($nodes, $parent = null)
{
	$out = array();
	foreach ($nodes as $node) {
		$out[] = array($node, $parent);
		$out = array_merge($out, widget_starters_quantity_width_test_nodes($node['children'], $node));
	}
	return $out;
}

function widget_starters_quantity_width_test_starter($kind, $key)
{
	foreach (pg_sw_starters($kind) as $item) {
		if ($item['key'] === $key) {
			return widget_starters_quantity_width_test_nodes(isset($item['body']) ? $item['body'] : $item['loop']);
		}
	}
	return array();
}

function widget_starters_quantity_width_test_is_input($node)
{
	return isset($node['props']['tag']) && $node['props']['tag'] === 'input';
}

function widget_starters_quantity_width_test_is_button($node)
{
	return (isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn')
		|| (isset($node['props']['tag']) && $node['props']['tag'] === 'button');
}

// The one quantity box of the starter fills a column of a Bootstrap row.
function widget_starters_quantity_width_test_box($kind, $key)
{
	$boxes = 0;
	foreach (widget_starters_quantity_width_test_starter($kind, $key) as $pair) {
		if (!widget_starters_quantity_width_test_is_input($pair[0])) continue;
		$boxes++;
		$classes = widget_starters_quantity_width_test_classes($pair[0]);
		pg_assert_true(in_array('form-control', $classes, true), $key . ': the box is a form control');
		pg_assert_false(in_array('w-auto', $classes, true), $key . ': the box does not keep the browser\'s own width');
		pg_assert_true((bool) preg_grep('/^col-\d+$/', widget_starters_quantity_width_test_classes($pair[1])),
			$key . ': the box stands in a column with a width on a phone');
	}
	pg_assert_same(1, $boxes, $key . ': one quantity box');
}

// Every element showing the product's name breaks a long word.
function widget_starters_quantity_width_test_name($kind, $key, $token)
{
	$names = 0;
	foreach (widget_starters_quantity_width_test_starter($kind, $key) as $pair) {
		if (!isset($pair[0]['props']['_bindings']['text']) || $pair[0]['props']['_bindings']['text'] !== $token) continue;
		$names++;
		pg_assert_true(in_array('text-break', widget_starters_quantity_width_test_classes($pair[0]), true), $key . ': a long word in the name breaks');
	}
	pg_assert_same(1, $names, $key . ': one product name');
}

function test_widget_starters_quantity_width_cart_cards()
{
	widget_starters_quantity_width_test_box('shopping_cart', 'cards');
	widget_starters_quantity_width_test_name('shopping_cart', 'cards', '__item_short_description');
}

function test_widget_starters_quantity_width_cart_stacked()
{
	widget_starters_quantity_width_test_box('shopping_cart', 'stacked');
	widget_starters_quantity_width_test_name('shopping_cart', 'stacked', '__item_short_description');
}

function test_widget_starters_quantity_width_product_sections()
{
	widget_starters_quantity_width_test_box('catalog_item_view', 'sections');
	widget_starters_quantity_width_test_name('catalog_item_view', 'sections', '__short_description');
}

function test_widget_starters_quantity_width_product_centred()
{
	widget_starters_quantity_width_test_box('catalog_item_view', 'centred');
	widget_starters_quantity_width_test_name('catalog_item_view', 'centred', '__short_description');
}

// In every starter of every kind a flex row holding a box or a button wraps.
function test_widget_starters_quantity_width_rows_wrap()
{
	foreach (pg_sw_starter_kinds() as $kind) {
		foreach (pg_sw_starters($kind) as $item) {
			foreach (widget_starters_quantity_width_test_starter($kind, $item['key']) as $pair) {
				list($node, $parent) = $pair;
				if ($parent === null) continue;
				if (!widget_starters_quantity_width_test_is_input($node) && !widget_starters_quantity_width_test_is_button($node)) continue;
				$classes = widget_starters_quantity_width_test_classes($parent);
				if (!in_array('d-flex', $classes, true) || in_array('flex-column', $classes, true)) continue;
				pg_assert_true(in_array('flex-wrap', $classes, true), $kind . ' / ' . $item['key'] . ': the row holding a box or a button wraps');
			}
		}
	}
}
