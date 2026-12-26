<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order form handler (order_form.php) that the Order Form
 * system widget posts to: only the page's own enabled product group can be
 * ordered, a drop-down donation is priced in the cart's currency, and a
 * quantity past the stock is refused as on the product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The handler's source, with Windows line ends made Unix.
function _order_form_hunt_source()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_form.php'));
}

// The handler's branch of one layout: from its case label to the next one.
function _order_form_hunt_branch($label)
{
	$source = _order_form_hunt_source();
	$start = strpos($source, "case '" . $label . "':");
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n        case '", $start + 10);
	if ($end === false) {
		$end = strlen($source);
	}

	return substr($source, $start, $end - $start);
}

// The drop-down layout reads the posted product only from the page's own
// group, and only while that group is enabled: a product id of another
// group, or of no group, posted to the page is not ordered.
function test_order_form_hunt_dropdown_product_in_page_group()
{
	$branch = _order_form_hunt_branch('drop-down selection');
	pg_assert_true($branch !== '', 'drop-down branch found');
	pg_assert_contains('products_groups_xref.product_group = ?', $branch, 'the product is looked up in the page group');
	pg_assert_contains("product_groups.enabled = '1'", $branch, 'the page group must be enabled');
	pg_assert_contains('(string) $product_group_id', $branch, 'the page group id is bound');
}

// The list layout reads the products of the page's group only while that
// group is enabled, as the page draws them.
function test_order_form_hunt_list_group_enabled()
{
	$branch = _order_form_hunt_branch('list');
	pg_assert_true($branch !== '', 'list branch found');
	pg_assert_contains("product_groups.enabled = '1'", $branch, 'the page group must be enabled');
}

// The drop-down query joins product_groups, which has a name and an enabled
// column of its own: each product column is named with its table, or MySQL
// refuses the query as ambiguous.
function test_order_form_hunt_dropdown_columns_qualified()
{
	$branch = _order_form_hunt_branch('drop-down selection');
	preg_match('/"SELECT(.*?)FROM products\b/s', $branch, $m);
	pg_assert_true(isset($m[1]), 'the product query found');
	$columns = str_replace('" . pg_stock_web_sql(\'products\') . "', 'products.inventory_quantity', trim($m[1] ?? ''));
	foreach (preg_split('/\s*,\s*/', $columns) as $column) {
		pg_assert_same(0, strpos($column, 'products.'), 'column ' . $column . ' names its table');
	}
}

// A drop-down donation's line is the product's price in the cart's
// currency (the market's fixed price or its converted price), as
// add_order_item() prices any other line; the base price was written as is,
// so a cart in another market's currency charged the base figure in it.
function test_order_form_hunt_dropdown_donation_in_cart_currency()
{
	$branch = _order_form_hunt_branch('drop-down selection');
	pg_assert_contains('$donation_amount = pg_market_cart_price($product[\'price\'], $liveform->get_field_value(\'product_id\')) * $actual_quantity;', $branch, 'priced in the cart currency');
	pg_assert_false(strpos($branch, '$donation_amount = $product[\'price\'] * $actual_quantity;') !== false, 'not the base price');
}

// A quantity past the stock of a product that tracks it and takes no back
// orders is refused with the product page's words (pg_cart_add_stock_refusal(),
// catalog_detail.php, add_to_cart.php): the list layout's quantity box and
// check box (the default quantity), and the drop-down layout's quantity.
function test_order_form_hunt_stock_cap()
{
	$list = _order_form_hunt_branch('list');
	pg_assert_same(2, substr_count($list, 'pg_cart_add_stock_refusal('), 'the list layout checks the check box and the quantity box');
	pg_assert_contains("'Not enough stock. Available: {var:1}'", $list, 'the list layout says how many are left');
	$dropdown = _order_form_hunt_branch('drop-down selection');
	pg_assert_same(1, substr_count($dropdown, 'pg_cart_add_stock_refusal('), 'the drop-down layout checks its quantity');
	pg_assert_contains("'Not enough stock. Available: {var:1}'", $dropdown, 'the drop-down layout says how many are left');
}

// The rule the handler applies: a tracked product with no back orders and
// fewer left than asked is short; a donation, an untracked or a backordered
// product never is.
function test_order_form_hunt_stock_rule()
{
	$tracked = array('selection_type' => 'quantity', 'inventory' => '1', 'inventory_quantity' => '2', 'backorder' => '0');
	pg_assert_same('', pg_cart_add_stock_refusal($tracked, 2), 'two of two');
	pg_assert_same('short', pg_cart_add_stock_refusal($tracked, 3), 'three of two');
	pg_assert_same('', pg_cart_add_stock_refusal(array('backorder' => '1') + $tracked, 9), 'backordered');
	pg_assert_same('', pg_cart_add_stock_refusal(array('inventory' => '0') + $tracked, 9), 'not tracked');
}

// The list layout shows its refusals above the whole form: each names the
// product it means. The drop-down layout has one product, the one picked.
function test_order_form_hunt_refusals_name_the_product()
{
	$product = array('name' => 'MUG-1', 'short_description' => 'Mug <white>');

	pg_assert_same('Mug &lt;white&gt;: Not enough stock. Available: 1', pg_of_refusal_named($product, 'Not enough stock. Available: 1'));
	pg_assert_same('MUG-1: Full.', pg_of_refusal_named(array('name' => 'MUG-1', 'short_description' => ''), 'Full.'), 'the SKU of a product without a title');
	pg_assert_same('Full.', pg_of_refusal_named(array(), 'Full.'));

	$list = _order_form_hunt_branch('list');

	pg_assert_same(2, substr_count($list, 'pg_of_refusal_named($product, lang(array(\'string\' => \'Not enough stock.'), 'check box and quantity box');
	pg_assert_same(2, substr_count($list, 'pg_of_refusal_named($product, $preorder_refusal)'), 'the pre-order limit');
	pg_assert_same(1, substr_count($list, 'pg_of_refusal_named($product, h($form_refusal))'), 'the forms of a line');
}
