<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the value of a stock count's differences at the average cost
 * (includes/erp/stock_count_value.php): a line's figure, the totals, a
 * product without a cost, and a currency without decimals.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_value.php');

function test_erp_stock_count_value_of_a_line()
{
	$cost = array('avg_cost' => '1250');

	pg_assert_same(-3750, erp_stock_count_value($cost, -3, 'EUR'), 'three missing at 12.50');
	pg_assert_same(2500, erp_stock_count_value($cost, 2, 'EUR'), 'two more');
	pg_assert_same(0, erp_stock_count_value($cost, 0, 'EUR'), 'no difference');
	pg_assert_same(null, erp_stock_count_value(null, -3, 'EUR'), 'never bought: not 0');
	pg_assert_same(null, erp_stock_count_value(array('avg_cost' => '0'), -3, 'EUR'), 'a cost row without a cost');
	pg_assert_same(-100000, erp_stock_count_value(array('avg_cost' => '33333'), -3, 'JPY'), 'a yen shop: whole yen');
	pg_assert_same(-99999, erp_stock_count_value(array('avg_cost' => '33333'), -3, 'EUR'), 'a euro shop: cents');
}

function test_erp_stock_count_value_totals()
{
	$lines = array(
		array('diff' => -3, 'value' => -3750),
		array('diff' => 2, 'value' => 2500),
		array('diff' => -1, 'value' => -50),
		array('diff' => 4, 'value' => null),
		array('diff' => 0, 'value' => null),
		array('diff' => 0, 'value' => 0),
	);

	pg_assert_same(array('missing' => -3800, 'more' => 2500, 'net' => -1300, 'uncosted' => 1), erp_stock_count_value_totals($lines), 'a product without a cost is named, one without a difference is not');
	pg_assert_same(array('missing' => 0, 'more' => 0, 'net' => 0, 'uncosted' => 0), erp_stock_count_value_totals(array()), 'an empty count');
}

function test_erp_stock_count_value_is_written_in_its_currency()
{
	$digits = function ($text) {
		return preg_replace('/[^0-9]/', '', $text);
	};
	$yen = erp_stock_count_value_format(-100000, array('symbol' => '¥', 'suffix' => ''), pg_currency_decimals('JPY'));
	$euro = erp_stock_count_value_format(250050, array('symbol' => '€', 'suffix' => ''), pg_currency_decimals('EUR'));

	pg_assert_true((strpos($yen, '-¥') === 0) && ($digits($yen) === '1000'), 'yen without decimals: ' . $yen);
	pg_assert_true((strpos($euro, '+€') === 0) && ($digits($euro) === '250050'), 'euro with cents: ' . $euro);
	pg_assert_same('0 CHF', erp_stock_count_value_format(0, array('symbol' => '', 'suffix' => ' CHF'), 0), 'zero has no sign');
}

function test_erp_stock_count_value_cell_and_note()
{
	pg_assert_contains('&ndash;', erp_stock_count_value_cell(-3, null), 'no cost: a dash');
	pg_assert_contains('&ndash;', erp_stock_count_value_cell(0, 0), 'no difference: a dash');
	pg_assert_same('', erp_stock_count_value_summary(erp_stock_count_value_totals(array()), false, false), 'no difference, no rows');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_value.php');
	pg_assert_true(preg_match('/\b(INSERT|UPDATE|DELETE|erp_query)\b/', $source) === 0, 'nothing is stored or booked');
}
