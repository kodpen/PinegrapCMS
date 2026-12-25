<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units a stock plan product owes on back order
 * (includes/erp/stock_plan.php): what a sale asked less what it really took
 * from stock (tests/stock_waiting_test.php has the lines themselves).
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

// The owed units are those of the lines that goods coming in are given to: one
// reader, so a unit given leaves the stock and the units owed together.
function test_erp_stock_plan_owed_reads_the_waiting_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');
	$from = strpos($source, 'function erp_stock_plan_owed_units(');
	$body = substr($source, $from, strpos($source, "\n}", $from) - $from);

	pg_assert_contains('pg_stock_waiting_lines($product_ids', $body, 'the one reader');
	pg_assert_same(false, strpos($body, 'SELECT'), 'and no second one');
}

// The forecast is handed the stock less the owed units and orders them.
function test_erp_stock_plan_owed_reaches_the_quantity()
{
	$settings = array('safety' => 7, 'cover' => 30, 'dead' => 90);
	$in = array('speed' => 1.0, 'season' => 1.0, 'stock' => 0 - 5, 'open' => 4, 'lead' => 10, 'today' => '2026-12-18');

	pg_assert_same(48, erp_stock_plan_forecast($in, $settings)['quantity'], '47 − 4 open + 5 owed');
}
