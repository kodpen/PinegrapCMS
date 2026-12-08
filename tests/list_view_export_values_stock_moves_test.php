<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the Stock Moves list (pg_stock_move_row()):
 * the moment of the move, the signed change and the quantity after it, from
 * the record and not from the shown "+3".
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (array('DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_values_stock_name => $list_view_export_values_stock_value) {
	if (!defined($list_view_export_values_stock_name)) {
		define($list_view_export_values_stock_name, $list_view_export_values_stock_value);
	}
}

function test_list_view_export_values_stock_moves()
{
	$record = array(
		'pg_lt_id' => '5', 'created_at' => '1795000000', 'product_id' => '12', 'product_name' => 'MUG-1', 'product_title' => '',
		'location_id' => '1', 'reason' => 'sale', 'delta' => '-3', 'quantity_after' => '17', 'ref' => '1001', 'note' => '', 'username' => 'ali',
	);
	$cells = pg_stock_move_row($record, array('sale' => 'Sale'), array(1 => 'Main'))['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['created']['export'] ?? null, 'the moment of the move');
	pg_assert_same(array('type' => 'number', 'value' => -3), $cells['delta']['export'] ?? null, 'the change with its sign');
	pg_assert_same(array('type' => 'number', 'value' => 17), $cells['after']['export'] ?? null, 'the quantity after');

	$cells = pg_stock_move_row(array('delta' => '4') + $record, array(), array())['cells'];
	pg_assert_same(array('type' => 'number', 'value' => 4), $cells['delta']['export'] ?? null, 'a rise is a plain number, not "+4"');
	pg_assert_contains('+4', $cells['delta']['html'], 'the screen still shows the sign');
}
