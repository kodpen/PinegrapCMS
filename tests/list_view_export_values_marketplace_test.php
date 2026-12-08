<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the marketplace repricing lists
 * (mp_repricing_product_list_row(), mp_repricing_log_list_row()): the
 * amounts in minor units, the rank and the moment of a log line; a dash
 * stays a dash.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_repricing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_values_mp_name => $list_view_export_values_mp_value) {
	if (!defined($list_view_export_values_mp_name)) {
		define($list_view_export_values_mp_name, $list_view_export_values_mp_value);
	}
}

function test_list_view_export_values_marketplace_repricing()
{
	$listing = array(
		'product_id' => '12', 'code' => 'MUG-1', 'title' => 'Mug', 'price' => '125050', 'buybox_price' => '119900', 'floor' => '90000',
		'buybox_ours' => '2', 'by' => 'robot', 'strategy' => MP_PRICING_STRATEGY_FIXED, 'change' => null,
	);
	$account = array('id' => '3', 'provider' => 'trendyol');
	$cells = mp_repricing_product_list_row($account, $listing)['cells'];

	pg_assert_same(array('type' => 'money', 'value' => 125050), $cells['price']['export'] ?? null, 'our price in minor units');
	pg_assert_same(array('type' => 'money', 'value' => 119900), $cells['buybox']['export'] ?? null, 'the buybox price');
	pg_assert_same(array('type' => 'money', 'value' => 90000), $cells['floor']['export'] ?? null, 'the floor price');
	pg_assert_same(array('type' => 'number', 'value' => 2), $cells['rank']['export'] ?? null, 'the rank');
	pg_assert_false(isset($cells['change']['export']), 'the last change keeps its prices and reason as text');

	$cells = mp_repricing_product_list_row($account, array('buybox_price' => '0', 'floor' => null, 'buybox_ours' => '0') + $listing)['cells'];
	pg_assert_false(isset($cells['buybox']['export']), 'no buybox price: the shown dash');
	pg_assert_false(isset($cells['floor']['export']), 'no cost: the shown words');
	pg_assert_false(isset($cells['rank']['export']), 'no rank: the shown dash');
}

function test_list_view_export_values_marketplace_repricing_log()
{
	$entry = array('id' => '9', 'product_id' => '12', 'name' => null, 'old_price' => '125050', 'new_price' => '0', 'reason' => 'robot', 'sent' => '1', 'at' => '1795000000');
	$cells = mp_repricing_log_list_row($entry)['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['time']['export'] ?? null, 'the moment of the change');
	pg_assert_same(array('type' => 'money', 'value' => 125050), $cells['old']['export'] ?? null, 'the old price');
	pg_assert_false(isset($cells['new']['export']), 'no amount: the shown dash');
}
