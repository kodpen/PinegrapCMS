<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the commerce lists on the list table driver
 * (includes/fn/commerce_list.php): orders, gift cards, key codes and
 * shipping methods. Their columns carry the screens' sort codes, their
 * quick edit columns are keyed by their edit fields, and shipping methods is
 * one of the printed lists whose sort the session keeps.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/key_code_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/key_code_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');

function commerce_list_driver_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_commerce_list_specs_follow_the_sort_menu_and_quick_edit()
{
	$specs = pg_commerce_list_specs(
		array('name' => array('heading' => 'Name'), 'zones' => array('heading' => 'Zones'), 'rate' => array('heading' => 'Rate', 'kind' => 'money')),
		array('name' => 'Name', 'rate' => 'Rate'),
		array('rate' => array('type' => 'money'), 'name' => array('type' => 'colour')));

	pg_assert_false(isset($specs['name']['sortable']), 'a sort menu column keeps its sort');
	pg_assert_same(false, $specs['zones']['sortable'], 'a column the menu does not offer does not sort');
	pg_assert_same('money', $specs['rate']['editable'], 'a quick edit field gets its input');
	pg_assert_false(isset($specs['name']['editable']), 'an input the driver lacks is left out');
}

function test_commerce_lists_columns_name_their_record_first()
{
	$lists = array(
		'orders' => pg_order_list_columns(true, 'Member ID'),
		'gift cards' => pg_gift_card_list_columns(),
		'key codes' => pg_key_code_list_columns(),
		'shipping methods' => pg_shipping_method_list_columns(true),
	);

	foreach ($lists as $name => $specs) {
		$first = reset($specs);
		pg_assert_same('link', $first['kind'], $name . ': the first column is the record\'s link');
		pg_assert_same(count($specs), count(pg_list_table_columns($specs)), $name . ': every key is a valid column key');
	}

	pg_assert_false(isset(pg_order_list_columns(false, 'Member ID')['affiliate_code']), 'no affiliate code without the program');
	pg_assert_same('Member ID', pg_order_list_columns(false, 'Member ID')['member_id']['heading'], 'the member id keeps the site\'s label');
	pg_assert_false(isset(pg_order_list_columns(true, 'Member ID')['profit']), 'no profit column without ERP access');
	$with_profit = pg_order_list_columns(true, 'Member ID', true);
	pg_assert_same('money', $with_profit['profit']['kind'], 'the profit column with ERP access, as money');
	pg_assert_same(count($with_profit), count(pg_list_table_columns($with_profit)), 'the profit key is a valid column key');
	$shipping = pg_shipping_method_list_columns(false);
	pg_assert_false(isset($shipping['service']) || isset($shipping['realtime_rate']), 'no service columns without a service');
}

function test_commerce_lists_quick_edit_columns_are_columns()
{
	$pairs = array(
		array(pg_order_list_columns(true, 'Member ID'), pg_order_quick_edit_columns(), 'select'),
		array(pg_gift_card_list_columns(), pg_gift_card_edit_columns(), null),
		array(pg_key_code_list_columns(), pg_key_code_edit_columns(), null),
		array(pg_shipping_method_list_columns(true), pg_shipping_method_edit_columns(), null),
	);

	foreach ($pairs as $pair) {
		$specs = pg_commerce_list_specs($pair[0], array(), $pair[1]);

		foreach (array_keys($pair[1]) as $field) {
			pg_assert_true(isset($specs[$field]), $field . ' is a column');
			// null: each field's own type, an integer drawn as a number box.
			$type = ($pair[2] !== null) ? $pair[2] : str_replace('integer', 'number', $pair[1][$field]['type']);
			pg_assert_same($type, $specs[$field]['editable'], $field . ' changes in place');
		}
	}
}

function test_commerce_lists_sort_codes_are_columns()
{
	// Every sort code a screen's menu offers is a column, so a heading
	// click and the menu keep the same sort (pg_list_table_printed_sort()).
	$screens = array(
		'view_shipping_methods.php' => pg_shipping_method_list_columns(true),
	);

	foreach ($screens as $file => $specs) {
		$source = commerce_list_driver_test_source($file);
		$start = strpos($source, '$sort_columns = array(');
		$block = substr($source, $start, strpos($source, ');', $start) - $start);
		preg_match_all("/'([a-z_]+)'\s*=>/", $block, $matches);

		pg_assert_true(count($matches[1]) > 3, $file . ': the sort menu is read');

		foreach ($matches[1] as $code) {
			pg_assert_true(isset($specs[$code]), $file . ': sort code ' . $code . ' is a column');
		}

		pg_assert_contains('pg_list_table_printed(array(', $source, $file . ' prints its list whole');
		pg_assert_contains("pg_js_bundle_tags('assets/js/pg_list_table.min.js')", $source, $file . ' loads the driver');
	}

	pg_assert_true(in_array('view_shipping_methods', pg_list_table_printed_lists(), true), 'a heading\'s sort is kept');

	// Read a batch at a time: the source carries the sorts
	// (tests/gift_card_key_code_paged_test.php).
	foreach (array('view_gift_cards.php' => 'pg_gift_card_list_source(', 'view_key_codes.php' => 'pg_key_code_list_source(') as $file => $call) {
		$source = commerce_list_driver_test_source($file);
		pg_assert_contains($call, $source, $file . ' prints the first batch of its source');
		pg_assert_contains("pg_js_bundle_tags('assets/js/pg_list_table.min.js')", $source, $file . ' loads the driver');
	}
}

// A quick edit column drawn as a percentage or a rate gets a number input by
// itself; a column the screen gives no definition for, as a reader's list
// does, stays text.
function test_commerce_list_specs_draw_a_decimal_as_a_number_input()
{
	$columns = array('product' => array('heading' => 'Product'), 'price' => array('heading' => 'Price', 'kind' => 'money'), 'discount' => array('heading' => 'Discount %', 'kind' => 'number'), 'net' => array('heading' => 'Net', 'kind' => 'money'));
	$specs = pg_commerce_list_specs($columns, array(), erp_account_price_edit_columns());

	pg_assert_same('number', $specs['discount']['editable'] ?? null, 'the discount of an account price opens as a number');
	pg_assert_same('money', $specs['price']['editable'] ?? null, 'the price stays an amount');
	pg_assert_false(isset($specs['product']['editable']) || isset($specs['net']['editable']), 'the columns without a field stay text');

	foreach (pg_commerce_list_specs($columns, array(), array()) as $key => $spec) {
		pg_assert_false(isset($spec['editable']), $key . ' is text for a reader');
	}
}

// Every quick edit definition of the panel that takes a decimal: its list
// either goes through pg_commerce_list_specs() or marks the column itself,
// so none is a field the list never opens.
function test_every_decimal_quick_edit_column_opens_as_a_field()
{
	$found = array();
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/forms/*.php'));

	foreach ($files as $file) {
		// The label tells a quick edit definition from an API parameter.
		if (preg_match_all("/'([a-z_]+)'\\s*=>\\s*(?:\\\$field\\([^,]*,[^,]*,\\s*)?array\\('type' => 'decimal', 'label'/", (string) file_get_contents($file), $matches)) {
			$found[basename($file)] = $matches[1];
		}
	}

	ksort($found);
	$lists = array(
		'container_list_edit.php' => array('length', 'width', 'height', 'weight'),
		'currency_list_edit.php'  => array('exchange_rate'),
		'price_lists.php'         => array('discount'),
		'product_builder.php'     => array('weight'),
		'tax_zone_list_edit.php'  => array('tax_rate'),
	);
	pg_assert_same($lists, $found, 'a new decimal column is looked at here');

	foreach (array('container_list_edit.php', 'currency_list_edit.php', 'tax_zone_list_edit.php') as $file) {
		$source = commerce_list_driver_test_source('includes/fn/' . $file);

		foreach ($lists[$file] as $key) {
			pg_assert_same(1, preg_match("/'" . $key . "' => array\\('heading' => .*'editable' => 'number'\\)/", $source), $file . ': ' . $key);
		}
	}

	pg_assert_contains("'columns' => pg_commerce_list_specs(array(", commerce_list_driver_test_source('erp_account_prices.php'), 'the account prices take theirs from the specs');
}

function test_orders_bulk_actions_post_the_selected_ids()
{
	$source = commerce_list_driver_test_source('view_orders.php');

	pg_assert_contains('<input type="hidden" name="selection"', $source, 'the selection is posted inside the bulk form');
	pg_assert_contains('pg-list-table:selection', $source, 'as the list hands it over');
	pg_assert_contains("\$_POST['orders'] = ", $source, 'and read back as the orders the bulk action works on');
	pg_assert_false(strpos($source, 'name="orders[]" value=') !== false, 'no row checkbox is left');
	pg_assert_false(strpos($source, 'class="chart ') !== false, 'no DataTable is left');
}

function test_erp_lists_on_the_driver()
{
	$specs = pg_commerce_list_specs(array('min_quantity' => array('heading' => 'Minimum')), array('min_quantity' => 1), array('min_quantity' => array('type' => 'integer')));
	pg_assert_same('number', $specs['min_quantity']['editable'], 'a whole-number field gets a number input');

	foreach (array('erp_account_prices.php', 'erp_stock_minimums.php', 'erp_stock.php') as $file) {
		$source = commerce_list_driver_test_source($file);
		pg_assert_contains('pg_list_table_printed(array(', $source, $file . ' prints its list whole');
		pg_assert_contains("pg_js_bundle_tags('assets/js/pg_list_table.min.js')", $source, $file . ' loads the driver');
		pg_assert_false(strpos($source, 'class="chart ') !== false || strpos($source, 'data-pg-sort' . "'") !== false, $file . ': no DataTable or plain sorted table is left for the list');
	}

	// The quick edit answers name the product and stock cells by these keys.
	pg_assert_contains("'product' => pg_list_cell(\$cells['product']['html']", commerce_list_driver_test_source('erp_account_prices.php'));
	pg_assert_contains("'stock' => pg_list_cell(\$cells['stock']['html']", commerce_list_driver_test_source('erp_stock_minimums.php'));
	pg_assert_contains('form.elements.products.value = ids.join(",");', commerce_list_driver_test_source('erp_stock_minimums.php'), 'the selection opens a purchase order');
}

function test_commerce_quick_edit_answers_carry_the_new_sort_values()
{
	// A cell changed in place sorts by the value the answer gives with it;
	// without one it keeps its old place when the list is sorted again.
	$cells = array(
		'balance' => pg_list_cell('$5.00', 'align-middle', array('data-pg-sort-value' => '500', 'data-pg-edit' => 'balance', 'data-pg-edit-value' => '5.00')),
		'last_modified' => pg_list_cell('now', 'align-middle', array('data-pg-sort-value' => '1765000000')),
		'notes' => pg_list_cell('x', 'align-middle'),
	);

	foreach (array('pg_gift_card_quick_saved', 'pg_shipping_method_quick_saved', 'pg_key_code_quick_saved') as $saved) {
		$answer = $saved($cells, 'balance');
		pg_assert_same('500', $answer['sort'] ?? null, $saved . ': the edited cell\'s sort value');
		pg_assert_same('1765000000', $answer['cells']['last_modified']['sort'] ?? null, $saved . ': the other cells\' sort values');
		pg_assert_false(isset($answer['cells']['notes']['sort']), $saved . ': none for a cell sorted by its text');
	}

	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains("'sort'  => (string) \$order['status'],", $order, 'an order\'s status answer sorts by the new status');
}

function test_order_total_sorts_by_the_amount_it_shows()
{
	pg_assert_contains("'total' => pg_order_page_list_amount_sql(),", commerce_list_driver_test_source('includes/fn/order_page_list.php'), 'a cart sorts by its shown total');
}

function test_key_code_list_joins_one_offer_per_key_code()
{
	// Offers may share a code: a plain join printed the key code once for each.
	$sql = pg_key_code_list_sql();
	pg_assert_false(strpos($sql, 'LEFT JOIN offers ON key_codes.offer_code = offers.code') !== false, 'not every offer with the code');
	pg_assert_contains('LIMIT 1)', $sql, 'one offer');
	pg_assert_contains('candidate.status = \'enabled\'', $sql, 'a running one first');
}
