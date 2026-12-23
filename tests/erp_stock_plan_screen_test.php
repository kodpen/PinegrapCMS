<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Stock Planning screen (erp_stock_plan.php): its filters, the three
 * settings, the per-supplier purchase orders, and the quantities a plan
 * sends to New purchase order (includes/erp/purchase_orders.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

// A state and a supplier are read from the address; anything else is all.
function test_erp_stock_plan_screen_filters()
{
	pg_assert_same(array('state' => 'order_now', 'supplier' => 12), erp_stock_plan_filters(array('state' => 'order_now', 'supplier' => '12')));
	pg_assert_same(array('state' => 'dead', 'supplier' => 0), erp_stock_plan_filters(array('state' => 'dead')));
	pg_assert_same(array('state' => 'all', 'supplier' => 0), erp_stock_plan_filters(array('state' => 'x', 'supplier' => '-3')));
	pg_assert_same(array('state' => 'all', 'supplier' => 0), erp_stock_plan_filters(array('state' => array('soon'), 'supplier' => array(4))));
}

// A row matches the state filter by its state, dead stock by its own reading.
function test_erp_stock_plan_screen_row_matches()
{
	$row = array('state' => 'soon', 'supplier_id' => 5, 'dead' => false);

	pg_assert_same(true, erp_stock_plan_row_matches($row, array('state' => 'all', 'supplier' => 0)));
	pg_assert_same(true, erp_stock_plan_row_matches($row, array('state' => 'soon', 'supplier' => 5)));
	pg_assert_same(false, erp_stock_plan_row_matches($row, array('state' => 'soon', 'supplier' => 6)));
	pg_assert_same(false, erp_stock_plan_row_matches($row, array('state' => 'dead', 'supplier' => 0)));
	pg_assert_same(true, erp_stock_plan_row_matches(array('state' => 'fine', 'supplier_id' => 0, 'dead' => true), array('state' => 'dead', 'supplier' => 0)));
}

// Stored settings are read with their defaults and kept in range.
function test_erp_stock_plan_screen_settings_parse()
{
	pg_assert_same(array('safety' => 7, 'cover' => 30, 'dead' => 90), erp_stock_plan_settings_parse(''));
	pg_assert_same(array('safety' => 7, 'cover' => 30, 'dead' => 90), erp_stock_plan_settings_parse('not json'));
	pg_assert_same(array('safety' => 3, 'cover' => 45, 'dead' => 120), erp_stock_plan_settings_parse('{"safety":3,"cover":45,"dead":120}'));
	pg_assert_same(array('safety' => 0, 'cover' => 365, 'dead' => 1), erp_stock_plan_settings_parse('{"safety":-2,"cover":9999,"dead":0}'));
	pg_assert_same(array('safety' => 7, 'cover' => 30, 'dead' => 60), erp_stock_plan_settings_parse('{"dead":"60"}'));
}

// The card refuses what is not a whole number in range; empty is the default.
function test_erp_stock_plan_screen_settings_refusals()
{
	pg_assert_same(array(), erp_stock_plan_settings_refusals(array('stock_plan_safety_days' => '7', 'stock_plan_cover_days' => '', 'stock_plan_dead_days' => '90')));

	$refused = erp_stock_plan_settings_refusals(array('stock_plan_safety_days' => '1.5', 'stock_plan_cover_days' => '366', 'stock_plan_dead_days' => '0'));
	pg_assert_same(array('stock_plan_safety_days', 'stock_plan_cover_days', 'stock_plan_dead_days'), array_keys($refused));

	pg_assert_same(array('stock_plan_safety_days'), array_keys(erp_stock_plan_settings_refusals(array('stock_plan_safety_days' => array('3')))));
}

// The posted card becomes the stored value; empty boxes take the defaults.
function test_erp_stock_plan_screen_settings_value()
{
	pg_assert_same('{"safety":3,"cover":30,"dead":120}', erp_stock_plan_settings_value(array('stock_plan_safety_days' => '3', 'stock_plan_cover_days' => '', 'stock_plan_dead_days' => '120')));
}

// One order per supplier, with the products that have something to order.
function test_erp_stock_plan_screen_supplier_orders()
{
	$rows = array(
		array('product_id' => 4, 'supplier_id' => 2, 'supplier_name' => 'B Ltd', 'quantity' => 10),
		array('product_id' => 5, 'supplier_id' => 1, 'supplier_name' => 'A Ltd', 'quantity' => 3),
		array('product_id' => 6, 'supplier_id' => 2, 'supplier_name' => 'B Ltd', 'quantity' => 0),
		array('product_id' => 7, 'supplier_id' => 0, 'supplier_name' => '', 'quantity' => 8),
		array('product_id' => 8, 'supplier_id' => 2, 'supplier_name' => 'B Ltd', 'quantity' => 1),
	);

	pg_assert_same(array(
		array('supplier_id' => 1, 'name' => 'A Ltd', 'quantities' => array(5 => 3)),
		array('supplier_id' => 2, 'name' => 'B Ltd', 'quantities' => array(4 => 10, 8 => 1)),
	), erp_stock_plan_supplier_orders($rows));
}

// A purchase order takes at most ERP_MANUAL_MAX_LINES lines and the form
// drops the rest of a post: a supplier with more products to order gets one
// press per order's worth, so no product is left out unseen.
function test_erp_stock_plan_screen_supplier_orders_split()
{
	$rows = array();
	for ($id = 1; $id <= ERP_MANUAL_MAX_LINES + 3; $id++) {
		$rows[] = array('product_id' => $id, 'supplier_id' => 4, 'supplier_name' => 'C Ltd', 'quantity' => 2);
	}

	$orders = erp_stock_plan_supplier_orders($rows);
	pg_assert_same(2, count($orders), 'two presses for one supplier');
	pg_assert_same(ERP_MANUAL_MAX_LINES, count($orders[0]['quantities']), 'the first is a full order');
	pg_assert_same(array(ERP_MANUAL_MAX_LINES + 1 => 2, ERP_MANUAL_MAX_LINES + 2 => 2, ERP_MANUAL_MAX_LINES + 3 => 2), $orders[1]['quantities'], 'the second has the rest');
	pg_assert_same(4, $orders[1]['supplier_id'], 'on the same supplier');
}

// The plan's quantities arrive by POST: product id => whole units above 0.
function test_erp_stock_plan_screen_posted_quantities()
{
	pg_assert_same(array(4 => 10, 8 => 1), erp_purchase_order_plan_quantities(array('4' => '10', '8' => '1')));
	pg_assert_same(array(), erp_purchase_order_plan_quantities('5'));
	pg_assert_same(array(9 => 2), erp_purchase_order_plan_quantities(array('0' => '3', '-1' => '2', 'x' => '1', '7' => '0', '6' => array('5'), '9' => '2', '3' => '1.5')));
	pg_assert_same(1000000, erp_purchase_order_plan_quantities(array('2' => '99999999'))[2]);
	pg_assert_same(ERP_MANUAL_MAX_LINES, count(erp_purchase_order_plan_quantities(array_fill(1, ERP_MANUAL_MAX_LINES + 5, '1'))));
}

// A product with a plan quantity takes it; the others keep the minimum's.
function test_erp_stock_plan_screen_line_quantity()
{
	pg_assert_same(12, erp_purchase_order_product_quantity(array(4 => 12), 4, 10, 2));
	pg_assert_same(8, erp_purchase_order_product_quantity(array(4 => 12), 5, 10, 2));
	pg_assert_same(1, erp_purchase_order_product_quantity(array(), 5, 0, 2));
}

// A day not known (no history, no lead time) sorts after every real day,
// as an unknown days left does: the list's sort puts an empty value first,
// and sorting by Order by showed every unplanned product above the urgent.
function test_erp_stock_plan_screen_day_sort_value()
{
	pg_assert_same('2026-12-05', erp_stock_plan_day_sort_value('2026-12-05'));
	pg_assert_same('9999-12-31', erp_stock_plan_day_sort_value(null));
	pg_assert_same('9999-12-31', erp_stock_plan_day_sort_value(''));
}

// The order-by column has its own key: 'Order by' is the order report's
// sort label ("Sırala") and read as "Sort" over the column of dates.
function test_erp_stock_plan_screen_order_by_heading()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_plan.php');
	pg_assert_contains("'heading' => lang('Order by date')", $source, 'the column names a day');
	pg_assert_false(strpos($source, "lang('Order by')") !== false, 'not the sort label');
	// 'State' is the address field ("Eyalet/İl"): the plan's state is a status.
	pg_assert_false(strpos($source, "lang('State')") !== false, 'the state column and filter are not the province');
	pg_assert_contains("'heading' => lang('Status')", $source, 'the column reads Status');
}

// The screen lists only products that still track stock and are not
// bundles: a product switched off since the night's rebuild is not offered
// for ordering until the rebuild drops its row.
function test_erp_stock_plan_screen_sql_tracked_only()
{
	$sql = erp_stock_plan_screen_sql(" AND p.recycled = '0'", true);
	pg_assert_true(strpos($sql, "p.inventory = '1'") !== false, 'tracked products only');
	pg_assert_true(strpos($sql, "p.bundle = '0'") !== false, 'no bundle');
	pg_assert_true(strpos($sql, "p.recycled = '0'") !== false, 'Recycle Bin filter kept');

	pg_assert_true(strpos(erp_stock_plan_screen_sql('', false), 'p.bundle') === false, 'no bundle column before bundles');
}

// A product off sale is not ordered again: it stays in the list with its
// stock, but New purchase order leaves it out, as the low stock bell does.
function test_erp_stock_plan_screen_off_sale_not_ordered()
{
	$rows = array(
		array('product_id' => 1, 'supplier_id' => 7, 'supplier_name' => 'A', 'quantity' => 5, 'enabled' => '1'),
		array('product_id' => 2, 'supplier_id' => 7, 'supplier_name' => 'A', 'quantity' => 9, 'enabled' => '0'),
		array('product_id' => 3, 'supplier_id' => 8, 'supplier_name' => 'B', 'quantity' => 4, 'enabled' => '0'),
	);

	pg_assert_same(array(array('supplier_id' => 7, 'name' => 'A', 'quantities' => array(1 => 5))), erp_stock_plan_supplier_orders($rows));
	pg_assert_contains("lang('Not on sale')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_plan.php'), 'the list says it is off sale');
}
