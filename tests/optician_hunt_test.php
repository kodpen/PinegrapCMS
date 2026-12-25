<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of one order followed from the cart to its papers: the gift card row
 * a saved order page is given (pg_ov_add_gift_card_row()), the pickup place
 * after its shipping method (pg_ov_shipping_method_text()) and the product
 * name of units refunded before they were picked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A totals row as the design templates write it.
function _optician_row($label, $token, $flag = '', $class = '')
{
	return array('id' => 'n' . $token, 'type' => 'semantic',
		'props' => array('tag' => 'tr', 'cssClass' => $class, 'customName' => $label) + ($flag !== '' ? array('_bindings' => array('eo_visible_if' => $flag)) : array()),
		'children' => array(
			array('id' => 'l' . $token, 'type' => 'semantic', 'props' => array('tag' => 'td'), 'children' => array(
				array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => $label)),
			)),
			array('id' => 'v' . $token, 'type' => 'semantic', 'props' => array('tag' => 'td'), 'children' => array(
				array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => '$34.00', '_bindings' => array('text' => $token))),
			)),
		),
	);
}

// A template file runs in the scope that includes it.
function _optician_template($_optician_path)
{
	return include $_optician_path;
}

function _optician_totals($rows)
{
	return array('type' => 'root', 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Thank you'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'tbody'), 'children' => $rows),
	));
}

// 300 + 5 less a card of 150 is 155: the page says so between the last
// figure and the total.
function test_optician_order_page_gets_a_gift_card_row()
{
	$tree = _optician_totals(array(
		_optician_row('Subtotal', '__order_subtotal'),
		_optician_row('Discount', '__order_discount', 'has_discount', 'text-success'),
		_optician_row('Shipping', '__order_shipping', 'has_shipping'),
		_optician_row('Total', '__order_total', '', 'fw-bold'),
	));
	$saved = $tree;
	pg_ov_add_gift_card_row($tree);
	$rows = $tree['children'][1]['children'];

	pg_assert_same(5, count($rows), 'one row more');
	pg_assert_same($saved['children'][1]['children'][2], $rows[2], 'the shipping row is left as it was');
	pg_assert_same($saved['children'][1]['children'][3], $rows[4], 'the total stays last');
	pg_assert_same('has_gift_card_discount', $rows[3]['props']['_bindings']['eo_visible_if'], 'only where a card paid');
	pg_assert_same(lang('Gift card'), $rows[3]['children'][0]['children'][0]['props']['text'], 'its label');
	$value = $rows[3]['children'][1]['children'][0]['props'];
	pg_assert_same('-^^__order_gift_card_discount^^', $value['text'], 'the amount with its sign');
	pg_assert_false(isset($value['_bindings']['text']), 'no longer the figure it was copied from');
	pg_assert_false(isset($rows[3]['id']) || isset($rows[3]['children'][0]['id']), 'a copy carries no second id');
}

// A separator between the figures and the total stays above the total.
function test_optician_gift_card_row_stands_above_the_separator()
{
	$line = array('type' => 'semantic', 'props' => array('tag' => 'hr'), 'children' => array());
	$tree = _optician_totals(array(_optician_row('Subtotal', '__order_subtotal'), _optician_row('Tax', '__order_tax'), $line, _optician_row('Total', '__order_total')));
	pg_ov_add_gift_card_row($tree);
	$rows = $tree['children'][1]['children'];

	pg_assert_contains('__order_gift_card_discount', json_encode($rows[2]), 'after the last figure');
	pg_assert_same($line, $rows[3], 'before the line');
}

// A design that shows the card itself, or draws no figures beside the total,
// is left alone.
function test_optician_gift_card_row_leaves_other_designs()
{
	foreach (array(
		'its own row' => array(_optician_row('Shipping', '__order_shipping'), _optician_row('Card', '__order_gift_card_discount'), _optician_row('Total', '__order_total')),
		'the total alone' => array(_optician_row('Total', '__order_total')),
		'no total' => array(_optician_row('Shipping', '__order_shipping'), _optician_row('Tax', '__order_tax')),
	) as $what => $rows) {
		$tree = _optician_totals($rows);
		$saved = $tree;
		pg_ov_add_gift_card_row($tree);
		pg_assert_same($saved, $tree, $what);
	}
}

// Every design template's order page and receipt that draws figures above a
// total gets the row.
function test_optician_every_template_order_page_gets_the_row()
{
	$checked = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $_optician_path) {
		$tpl = _optician_template($_optician_path);

		foreach ((array) ($tpl['widgets'] ?? array()) as $key => $widget) {
			$tree = $widget['tree'] ?? null;

			if (!is_array($tree) || (strpos((string) json_encode($tree), '"__order_total"') === false)
				|| !preg_match('/"__order_(subtotal|tax|shipping)"/', (string) json_encode($tree))) {
				continue;
			}

			pg_ov_add_gift_card_row($tree);
			pg_assert_same(1, substr_count((string) json_encode($tree), '^^__order_gift_card_discount^^'), basename($_optician_path) . ' ' . $key);
			$checked++;
		}
	}

	pg_assert_true($checked > 20, 'the templates were read: ' . $checked);
}

// The row is put in before the page's conditions are read: the flag it stands
// on is worked out only for a tree that names it.
function test_optician_gift_card_row_before_the_flags()
{
	$body = pg_test_function_source('_render_system_widget_order_view');
	$row = strpos($body, 'pg_ov_add_gift_card_row($tree_decoded)');

	pg_assert_true($row !== false && $row < strpos($body, 'pg_ov_layout_flags_named('), 'the row, then the flags');
}

// A pickup is named with its place, a delivery by its method alone.
function test_optician_shipping_method_names_the_pickup_place()
{
	pg_assert_same('An Post', pg_ov_shipping_method_text(array('shipping_method' => 'An Post', 'shipping_method_id' => 0)));
	pg_assert_same('', pg_ov_shipping_method_text(array('shipping_method' => null)), 'no method');

	$body = pg_test_function_source('_render_system_widget_order_view');
	pg_assert_same(2, substr_count($body, 'pg_ov_shipping_method_text('), 'the order\'s own address and the recipients\' list');
	pg_assert_contains('if ($has_shipping) $ship_to[', $body, 'an order that ships nothing keeps its empty recipient');
	pg_assert_same(2, substr_count($body, 'ship_tos.shipping_method_id, shipping_methods.name AS shipping_method'), 'both read the method\'s id');
}

// A product refunded whole before it was picked is told by its name.
function test_optician_refunded_units_keep_their_name()
{
	$body = pg_test_function_source('pg_pick_wave_lines');

	pg_assert_contains("\$titles[\$product_id] = \$shown['name'];", $body, 'the name the list shows');
	pg_assert_false(strpos($body, '$name') !== false && preg_match('/\$name\b/', $body) === 1, 'no name nothing sets');
}
