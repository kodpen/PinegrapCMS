<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a stock count's line as the ERP API answers it
 * (erp_api_stock_count_item_present()): the difference is the change the
 * apply made, as the count's screen shows it, with its value at the average
 * cost and the pieces orders hold on an open count.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');

// A line as erp_stock_count_items() reads it.
function erp_stock_count_api_answer_row(array $row = array())
{
	return $row + array(
		'product_id' => 7, 'product_sku' => 'MUG', 'product_name' => 'Mug', 'counted' => '9',
		'scan_stock' => '10', 'system_before' => '4', 'inventory' => '1', 'inventory_quantity' => '3',
	);
}

function erp_stock_count_api_answer_context(array $context = array())
{
	return $context + array('bundles' => array(), 'moved' => null, 'costs' => array(7 => array('avg_cost' => '1250')), 'held' => array(), 'currency' => 'USD');
}

function test_erp_stock_count_api_difference_is_what_the_apply_changed()
{
	// 10 on the shelf, 6 of them held by orders, 9 counted: one is missing.
	$line = erp_api_stock_count_item_present(erp_stock_count_api_answer_row(), true, erp_stock_count_api_answer_context());

	pg_assert_same(4, $line['stock_before']);
	pg_assert_same(-1, $line['difference'], 'not 9 - 4');
	pg_assert_same(-1250, $line['difference_value']);
	pg_assert_same('USD', $line['currency']);

	$line = erp_api_stock_count_item_present(erp_stock_count_api_answer_row(array('counted' => '10')), true, erp_stock_count_api_answer_context());
	pg_assert_same(0, $line['difference'], 'the stock did not change');
	pg_assert_same(0, $line['difference_value']);

	$line = erp_api_stock_count_item_present(erp_stock_count_api_answer_row(array('scan_stock' => null)), true, erp_stock_count_api_answer_context());
	pg_assert_same(5, $line['difference'], 'no stock kept at the scan: the counted figure was set');
}

function test_erp_stock_count_api_difference_with_stock_locations()
{
	$row = erp_stock_count_api_answer_row(array('counted' => '3', 'scan_stock' => '10', 'system_before' => '10'));

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('moved' => array(7 => -4))));
	pg_assert_same(-4, $line['difference'], 'the default location held 4: the history knows what was written');
	pg_assert_same(-5000, $line['difference_value']);

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('moved' => array())));
	pg_assert_same(0, $line['difference'], 'no move: nothing was written');

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context());
	pg_assert_same(-7, $line['difference'], 'a count older than the history: what it asked for');
}

function test_erp_stock_count_api_line_the_apply_left_alone()
{
	$row = erp_stock_count_api_answer_row(array('inventory' => '0'));

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context());
	pg_assert_same(null, $line['difference'], 'the screen has a dash');
	pg_assert_same(null, $line['difference_value']);

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('moved' => array(7 => -1))));
	pg_assert_same(-1, $line['difference'], 'changed by the apply, untracked since');

	$line = erp_api_stock_count_item_present(erp_stock_count_api_answer_row(), true, erp_stock_count_api_answer_context(array('bundles' => array(7 => true))));
	pg_assert_same(null, $line['difference'], 'a bundle');
}

function test_erp_stock_count_api_value_by_currency_and_cost()
{
	$row = erp_stock_count_api_answer_row(array('counted' => '7'));

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('costs' => array(7 => array('avg_cost' => '33333')), 'currency' => 'JPY')));
	pg_assert_same(-100000, $line['difference_value'], 'whole yen');
	pg_assert_same('JPY', $line['currency']);

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('costs' => array())));
	pg_assert_same(-3, $line['difference']);
	pg_assert_same(null, $line['difference_value'], 'no cost known is not 0');
}

function test_erp_stock_count_api_open_count_names_the_held_pieces()
{
	$row = erp_stock_count_api_answer_row(array('system_before' => '0', 'inventory_quantity' => '4'));
	$held = array('held' => array(7 => array('sending' => 4, 'paying' => 2)));

	$line = erp_api_stock_count_item_present($row, false, erp_stock_count_api_answer_context($held));
	pg_assert_same(6, $line['kept_for_orders']);
	pg_assert_same(null, $line['stock_before']);
	pg_assert_same(null, $line['difference'], 'nothing is applied yet');
	pg_assert_same(null, $line['difference_value']);

	$line = erp_api_stock_count_item_present(array('scan_stock' => null) + $row, false, erp_stock_count_api_answer_context($held));
	pg_assert_same(null, $line['kept_for_orders'], 'a line without the stock at its scan keeps none');

	$line = erp_api_stock_count_item_present(erp_stock_count_api_answer_row(), true, erp_stock_count_api_answer_context());
	pg_assert_same(null, $line['kept_for_orders'], 'not stored once applied');
}

// A product deleted since has no row to join: its line keeps the figures of the
// apply, as on the count's screen, and has no name, code or stock of its own.
function test_erp_stock_count_api_line_of_a_deleted_product()
{
	$row = array('product_id' => 7, 'counted' => '9', 'scan_stock' => '10', 'system_before' => '4');

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context());
	pg_assert_same(array(
		'product_id' => 7, 'sku' => null, 'name' => null, 'counted' => 9, 'stock_before' => 4, 'stock_now' => null,
		'difference' => -1, 'difference_value' => -1250, 'currency' => 'USD', 'kept_for_orders' => null,
	), $line);

	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context(array('moved' => array(7 => -3))));
	pg_assert_same(-3, $line['difference'], 'what the stock history says was written');

	$held = array('held' => array(7 => array('sending' => 4, 'paying' => 2)));
	$line = erp_api_stock_count_item_present($row, false, erp_stock_count_api_answer_context($held));
	pg_assert_same(null, $line['difference']);
	pg_assert_same(null, $line['stock_before']);
	pg_assert_same(null, $line['kept_for_orders'], 'applying leaves the line out');
}

// Deleted while the count was open: the apply changed nothing, so the applied
// count claims no change for it.
function test_erp_stock_count_line_deleted_before_the_apply()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');
	$apply = substr($source, (int) strpos($source, 'function erp_stock_count_apply('));
	$apply = substr($apply, 0, (int) strpos($apply, "\n}\n"));
	pg_assert_contains('SET i.scan_stock = i.counted', $apply);

	$row = array('product_id' => 7, 'counted' => '12', 'scan_stock' => '12', 'system_before' => '0');
	$line = erp_api_stock_count_item_present($row, true, erp_stock_count_api_answer_context());
	pg_assert_same(0, $line['difference']);
	pg_assert_same(0, $line['difference_value']);
}

function test_erp_stock_count_api_counts_every_line()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	$answer = substr($source, (int) strpos($source, 'function erp_api_stock_count_answer('));
	$answer = substr($answer, 0, (int) strpos($answer, "\n}\n"));
	pg_assert_contains('erp_stock_count_gone_items(', $answer, 'line_count is the list\'s');

	$schema = erp_api_stock_count_item_schema();
	pg_assert_same(array('string?', 'string?', 'integer?'), array($schema['sku'], $schema['name'], $schema['stock_now']));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	$apply = substr($source, (int) strpos($source, 'function erp_api_stock_counts_apply('));
	$apply = substr($apply, 0, (int) strpos($apply, "\n}\n"));
	pg_assert_contains('LEFT JOIN products', $apply, 'the rehearsal counts every line');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');
	$apply = substr($source, (int) strpos($source, 'function erp_stock_count_apply('));
	$apply = substr($apply, 0, (int) strpos($apply, "\n}\n"));
	pg_assert_same(false, strpos($apply, "'lines' => count(\$items)"), 'the message and the log too');
}

function test_erp_stock_count_api_reads_nothing_per_line()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	$answer = substr($source, (int) strpos($source, 'function erp_api_stock_count_answer('));
	$answer = substr($answer, 0, (int) strpos($answer, "\n}\n"));
	$loop = substr($answer, (int) strpos($answer, 'foreach ($rows'));

	pg_assert_contains('erp_stock_count_costs(', $answer);
	pg_assert_same(0, preg_match('/db_|erp_stock_cost\(|pg_stock_count_held/', $loop), 'the loop only presents');
}

function test_erp_stock_count_api_texts()
{
	$texts = erp_webhook_events()['erp.stock_count.applied'];

	foreach (erp_api_routes() as $route) {
		if (strpos($route['id'], 'erp.stock_counts.') === 0) {
			$texts .= ' ' . $route['description'] . ' ' . ($route['details'] ?? '');
		}
	}

	pg_assert_same(false, strpos($texts, 'counted less that'));
	pg_assert_same(false, strpos($texts, 'was set to what was counted. '));
	pg_assert_contains('keeping what orders hold', $texts);
}
