<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the products list's cells
 * (pg_product_list_row()): a price, a stock count, a figure and a moment
 * are written to "Export this view to Excel" from the product's record,
 * never parsed back from the shown text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Behind their gates these files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_values_products_name => $list_view_export_values_products_value) {
	if (!defined($list_view_export_values_products_name)) {
		define($list_view_export_values_products_name, $list_view_export_values_products_value);
	}
}

// A products row as pg_product_list_select() reads it, every column of the
// views below filled.
function list_view_export_values_products_record($values = array())
{
	return array_merge(array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => '', 'inventory' => '1', 'inventory_quantity' => '4',
		'short_description' => 'Mug', 'price' => '125050', 'compare_at_price' => '150000', 'taxable' => '1', 'form_name' => '',
		'seo_score' => '40', 'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => '57', 'seo_views' => '9',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '3', 'custom_field_1' => '', 'custom_field_2' => '',
		'custom_field_3' => '', 'custom_field_4' => '', 'recurring' => '0', 'recurring_start' => '0', 'number_of_payments' => '6',
		'payment_period' => 'Monthly', 'recurring_schedule_editable_by_customer' => '0', 'barcode_count' => '0', 'user' => 'ali',
		'out_of_stock' => '0', 'out_of_stock_timestamp' => '1796000000', 'timestamp' => '1795000000',
		'weight' => '0', 'primary_weight_points' => '2', 'secondary_weight_points' => '5', 'length' => '0', 'width' => '0', 'height' => '0',
		'container_required' => '0', 'preparation_time' => '7', 'free_shipping' => '0', 'extra_shipping_cost' => '990',
	), $values);
}

function list_view_export_values_products_row($filter, $values = array())
{
	$_SESSION['software']['list_state']['view_products'] = array();
	$view = pg_product_list_view($filter, true, true, false, array(1 => 'Colour', 2 => '', 3 => '', 4 => ''), true);
	// The view's every column, so each typed one is in the row.
	$view['columns'] = array_values(array_unique(array_merge($view['columns'], array('compare_at_price', 'inventory_quantity', 'default_quantity', 'pwp', 'swp', 'prep', 'extra_ship', 'number_of_payments', 'impact', 'last_modified', 'out_of_stock_date'))));
	$context = array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array());

	return pg_product_list_row(list_view_export_values_products_record($values), $view, $context);
}

function test_list_view_export_values_products_money_and_numbers()
{
	$cells = list_view_export_values_products_row('all_products')['cells'];

	pg_assert_same(array('type' => 'money', 'value' => 125050), $cells['price']['export'] ?? null, 'the price in minor units');
	pg_assert_same(array('type' => 'money', 'value' => 150000), $cells['compare_at_price']['export'] ?? null, 'the "was" price');
	pg_assert_same(array('type' => 'money', 'value' => 990), $cells['extra_ship']['export'] ?? null, 'the extra shipping cost');
	pg_assert_same(array('type' => 'number', 'value' => 4), $cells['inventory_quantity']['export'] ?? null, 'a tracked stock count');
	pg_assert_same(array('type' => 'number', 'value' => 3), $cells['default_quantity']['export'] ?? null, 'the default quantity');
	pg_assert_same(array('type' => 'number', 'value' => 2), $cells['pwp']['export'] ?? null, 'the primary weight points');
	pg_assert_same(array('type' => 'number', 'value' => 5), $cells['swp']['export'] ?? null, 'the secondary weight points');
	pg_assert_same(array('type' => 'number', 'value' => 7), $cells['prep']['export'] ?? null, 'the preparation days');
	pg_assert_same(array('type' => 'number', 'value' => 6), $cells['number_of_payments']['export'] ?? null, 'the number of payments');
	pg_assert_same(array('type' => 'number', 'value' => 57), $cells['impact']['export'] ?? null, 'the SEO impact');
	pg_assert_contains('data-pg-edit="price"', pg_list_table_row_html(list_view_export_values_products_row('all_products'), pg_list_table_columns(array('price' => array('heading' => 'Price', 'kind' => 'money')))), 'the cell is drawn as before');
}

function test_list_view_export_values_products_dates()
{
	$cells = list_view_export_values_products_row('all_products')['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['last_modified']['export'] ?? null, 'the last change, a moment in the site time zone');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1796000000)), $cells['out_of_stock_date']['export'] ?? null, 'the moment it ran out');

	$cells = list_view_export_values_products_row('all_products', array('out_of_stock_timestamp' => '0'))['cells'];
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['out_of_stock_date']['export'] ?? null, 'never out of stock: an empty cell');
}

function test_list_view_export_values_products_without_a_figure_keep_their_text()
{
	$cells = list_view_export_values_products_row('all_products', array('inventory' => '0', 'number_of_payments' => '0', 'seo_impact' => null, 'compare_at_price' => null))['cells'];

	pg_assert_false(isset($cells['inventory_quantity']['export']), 'no stock tracking: the shown "-"');
	pg_assert_false(isset($cells['number_of_payments']['export']), 'unlimited payments: the shown word');
	pg_assert_false(isset($cells['impact']['export']), 'no impact measured: the shown dash');
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['compare_at_price']['export'] ?? null, 'no "was" price: an empty cell');
}

// A check column (Enabled, Taxable, Shippable, ...) shows an icon with no
// text: the file writes "Yes" for a ticked one and leaves the cell empty
// otherwise, as pg_list_table_check_cell() does on the other lists.
function test_list_view_export_values_products_check_columns()
{
	$view = pg_product_list_view('all_products', true, true, false, array(1 => '', 2 => '', 3 => '', 4 => ''), true);
	$codes = array('enabled', 'taxable', 'shippable', 'cont_req', 'free_ship', 'recurring_payment', 'allow_to_schedule', 'order_receipt_message');
	$on = array('enabled' => '1', 'taxable' => '1', 'shippable' => '1', 'container_required' => '1', 'free_shipping' => '1', 'recurring' => '1', 'recurring_schedule_editable_by_customer' => '1', 'order_receipt_message' => 'Thanks');
	$off = array('enabled' => '0', 'taxable' => '0', 'shippable' => '0', 'container_required' => '0', 'free_shipping' => '0', 'recurring' => '0', 'recurring_schedule_editable_by_customer' => '0', 'order_receipt_message' => '');
	$view['columns'] = array_values(array_unique(array_merge($view['columns'], $codes)));
	$context = array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array());
	$ticked = pg_product_list_row(list_view_export_values_products_record($on), $view, $context)['cells'];
	$clear = pg_product_list_row(list_view_export_values_products_record($off), $view, $context)['cells'];

	foreach ($codes as $code) {
		pg_assert_same(array('t' => 's', 'v' => 'Yes'), pg_list_view_export_cell($ticked[$code], array('kind' => 'check')), $code . ' ticked: "Yes"');
		pg_assert_same(null, pg_list_view_export_cell($clear[$code], array('kind' => 'check')), $code . ' not ticked: an empty cell');
	}
}
