<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a stock cost finer than a hundredth over the API: a stock move's
 * unit_cost_exact beside unit_cost, and the value of dead stock worked out
 * from the exact average cost.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_stock_plan.php');

// A row of erp_stock_moves as the list reads it.
function erp_api_fine_stock_cost_move($more)
{
	return erp_api_stock_move_present($more + array(
		'id' => '5', 'doc_date' => '2026-12-26', 'product_id' => '29', 'product_sku' => 'S-1', 'product_name' => 'Screw',
		'kind' => 'purchase', 'direction' => 'in', 'quantity' => '10000.0000', 'unit_cost' => '1', 'cost_total' => '8500',
		'stock_wanted' => '1', 'stock_applied' => '1', 'stock_after' => '10000', 'invoice_id' => '1', 'full_number' => 'A1',
		'document_direction' => 'purchase', 'document_type' => 'invoice', 'reverses_id' => '0', 'created_at' => '1798000000',
	));
}

// A product of the plan that sold nothing for longer than the dead-stock days.
function erp_api_fine_stock_cost_dead($stock, $average, $unit = 1)
{
	return erp_api_stock_plan_present(array(
		'product_id' => 29, 'product_sku' => 'S-1', 'product_name' => 'Screw', 'inventory_quantity' => $stock,
		'units_day' => '0.000', 'season' => '1.00', 'supplier_id' => 0, 'supplier_title' => null,
		'lead_days' => null, 'lead_source' => 'none', 'days_left' => null, 'runout_day' => null,
		'order_by_day' => null, 'quantity' => 0, 'state' => 'no_history', 'last_sale' => '2026-01-05', 'avg_cost' => $average,
	), array('today' => '2026-12-26', 'history_from' => '2025-09-16', 'dead_days' => 90, 'unit' => $unit))['dead_value'];
}

function test_erp_api_fine_stock_cost_of_a_move()
{
	$out = erp_api_fine_stock_cost_move(array('unit_cost_fine' => '8500'));

	pg_assert_same(array_keys(erp_api_stock_move_schema()), array_keys($out), 'every field of the schema, in its order');
	pg_assert_same(1, $out['unit_cost'], 'an older caller gets the hundredths it got before');
	pg_assert_same('0.0085', $out['unit_cost_exact']);
	pg_assert_same(8500, $out['cost_total']);

	$exact = function ($cost, $fine) {
		return erp_api_fine_stock_cost_move(array('unit_cost' => $cost, 'unit_cost_fine' => $fine))['unit_cost_exact'];
	};

	pg_assert_same('0.004', $exact('0', '4000'), 'unit_cost is 0 and the cost is known');
	pg_assert_same('0', $exact('0', '0'));
	pg_assert_same('12.5', $exact('1250', '0'), 'whole hundredths, written as unit_price_exact is');
	pg_assert_same('33.333333', $exact('3333', '33333333'), 'as it is kept, past the decimals a screen shows');
	pg_assert_same('0.02', $exact('2', '8500'), 'a fine column out of date is not read');
}

function test_erp_api_fine_stock_cost_before_the_update()
{
	pg_assert_same('0.01', erp_api_fine_stock_cost_move(array())['unit_cost_exact'], 'a site without the fine column');
}

function test_erp_api_fine_stock_cost_of_dead_stock()
{
	// The average comes from the query as hundredths with decimals.
	pg_assert_same(8500, erp_api_fine_stock_cost_dead(10000, '0.8500'), '10,000 screws at 0.0085');
	pg_assert_same(4000, erp_api_fine_stock_cost_dead(10000, '0.4000'), 'at 0.004 the cost is known');
	pg_assert_same(10000, erp_api_fine_stock_cost_dead(3, '3333.3333'), 'rounded once');
	pg_assert_same(12500, erp_api_fine_stock_cost_dead(10, '1250'));
	pg_assert_same(null, erp_api_fine_stock_cost_dead(10, null), 'no cost row');
	pg_assert_same(null, erp_api_fine_stock_cost_dead(10, '0.0000'), 'no cost known');
	pg_assert_same(10000, erp_api_fine_stock_cost_dead(3, '3333.3333', 100), 'a currency without decimals');

	foreach (array(array(10000, 1, 8500), array(10000, 0, 4000), array(3, 3333, 33333333), array(7, 1250, 0)) as $product) {
		$worth = erp_stock_worth(array('inventory' => 1, 'inventory_quantity' => $product[0], 'avg_cost' => $product[1], 'avg_cost_fine' => $product[2]));
		$average = ($product[2] > 0) ? sprintf('%.4F', $product[2] / 10000) : (string) $product[1];

		pg_assert_same($worth['total'], erp_api_fine_stock_cost_dead($product[0], $average), 'the value the Stock screen shows');
	}
}

function test_erp_api_fine_stock_cost_the_plan_reads_the_exact_average()
{
	$list = pg_test_function_source('erp_api_stock_plan_list');

	pg_assert_contains("pg_stock_cost_sql('avg_cost', 'c')", $list, 'the cost the screen reads');
	pg_assert_false(strpos($list, "'c.avg_cost'"), 'not the hundredths alone');
}

// A cost of one unit in hundredths alone is what this file is about, so none
// is given without its exact figure.
function test_erp_api_fine_stock_cost_no_unit_cost_stands_alone()
{
	$found = 0;

	foreach (erp_openapi_objects() as $name => $schema) {
		$fields = is_callable($schema) ? call_user_func($schema) : $schema;

		foreach (array('unit_cost', 'avg_cost', 'average_cost', 'last_cost') as $field) {
			if (isset($fields[$field])) {
				$found++;
				pg_assert_same('string', rtrim((string) ($fields[$field . '_exact'] ?? ''), '?'), $name . '.' . $field);
			}
		}
	}

	pg_assert_true($found > 0, 'the stock move has one');
}

function test_erp_api_fine_stock_cost_the_routes_say_it()
{
	$said = array_column(erp_api_routes(), 'description', 'id');

	pg_assert_contains('unit_cost_exact', $said['erp.stock.moves']);
	pg_assert_contains('dead_value', $said['erp.stock_plan.list']);
}
