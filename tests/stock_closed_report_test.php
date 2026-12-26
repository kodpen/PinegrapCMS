<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units at stock locations closed to sale in the reports
 * (includes/fn/stock_closed_report.php) and for what returns brought back
 * (includes/fn/returns_goods_report.php): counted and shown apart in what the
 * stock is worth, left out and named in what can be sold or ordered, and
 * nothing at all on a site without them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/shop.php');

function stock_closed_report_test_locations($closed)
{
	return array(
		array('id' => 1, 'name' => 'Warehouse', 'enabled' => 1, 'closed_to_sale' => 0),
		array('id' => 2, 'name' => 'Old shop', 'enabled' => 0, 'closed_to_sale' => 0),
		array('id' => 3, 'name' => 'Repairs', 'enabled' => 1, 'closed_to_sale' => $closed ? 1 : 0),
	);
}

function test_stock_closed_report_worth_counts_and_parts_them()
{
	$row = array('inventory' => '1', 'inventory_quantity' => '10', 'closed_quantity' => 3, 'avg_cost' => '250');

	pg_assert_same(array('units' => 10, 'closed_units' => 3, 'sale' => 2500, 'closed' => 750, 'total' => 3250), erp_stock_worth($row));
	pg_assert_same(0, erp_stock_worth(array('inventory' => '0') + $row)['total'], 'a product that does not track stock is worth nothing here');

	$cells = array_fill_keys(array('product', 'stock', 'avg_cost', 'last_cost', 'value', 'closed', 'value_sale', 'value_closed'), array('html' => 'x'));
	$export = erp_list_export_stock($cells, $row + array('last_cost' => 0), 3250, erp_stock_worth($row));
	pg_assert_true($export['value_closed'] !== $cells['value_closed'], 'the Excel file takes the closed value as money');
	pg_assert_true($export['closed'] !== $cells['closed'], 'and the closed units as a number');
}

function test_stock_closed_report_dashboard_value_is_the_sum()
{
	$summary = pg_dashboard_stock_summary_from_row(array('product_count' => 4, 'quantity_total' => 20, 'stock_value' => 100000, 'out_of_stock_count' => 0), array('pieces' => 5, 'value' => 25000));

	pg_assert_same(125000, $summary['value']);
	pg_assert_same(20, $summary['pieces'], 'the pieces are the ones for sale');

	$tiles = pg_dashboard_v2_shop_stock($summary, false)['tiles'];
	pg_assert_same(pg_dashboard_v2_money(125000), $tiles[1]['text']);
	pg_assert_same(pg_stock_closed_split_text(pg_dashboard_v2_money(100000), pg_dashboard_v2_money(25000), 5), $tiles[1]['note']);
	pg_assert_contains(lang(array('string' => '{var:1} more closed to sale', 'vars' => '5')), $tiles[0]['note']);
}

// The site without a closed location and without a return: every text, cell
// and column is the one it had.
function test_stock_closed_report_changes_nothing_without_them()
{
	pg_assert_same('', pg_stock_closed_from_sql(stock_closed_report_test_locations(false)), 'no stock row is read');
	pg_assert_same('', pg_stock_closed_note(0));
	pg_assert_same('', pg_stock_closed_split_text('1', '0', 0));
	pg_assert_same(array(1 => 'Warehouse', 2 => 'Old shop', 3 => 'Repairs'), pg_stock_move_location_names(stock_closed_report_test_locations(false)));

	$row = array('inventory' => '1', 'inventory_quantity' => '7', 'closed_quantity' => 0, 'avg_cost' => '333');
	pg_assert_same((int) round(333 * 7), erp_stock_worth($row)['total']);

	$tiles = pg_dashboard_v2_shop_stock(pg_dashboard_stock_summary_from_row(array('product_count' => 4, 'quantity_total' => 20, 'stock_value' => 100000), array('pieces' => 0, 'value' => 0)), false)['tiles'];
	pg_assert_same(lang('At the current selling price'), $tiles[1]['note']);
	pg_assert_same(lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => '20', 'suffix' => 's')), $tiles[0]['note']);

	// The columns, the lines and the cards are asked for only when something is there.
	$stock = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock.php');
	pg_assert_contains("if (\$closed_units > 0) {\n    \$columns = array(", $stock);
	pg_assert_contains("(\$closed_units > 0) ? \$worth : array()", $stock);
	pg_assert_contains("if ((\$goods['came'] <= 0) && (\$goods['not_back']['units'] <= 0)) {\n        return '';", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php'));

	$window = array('period' => '30d', 'unit' => 'day');
	$sales = array('units' => 1, 'revenue' => 1, 'orders' => 1, 'before' => null, 'chart' => array());
	$views = array('views' => null, 'before' => null, 'since' => '');
	$before = pg_product_insights_figures($window, $sales, 0, $views, 0, false, array(), array(), 1);
	pg_assert_same($before, pg_product_insights_figures($window, $sales, 0, $views, 0, false, array(), array(), 1, pg_return_goods_fold(array(), array(), array())), 'a product nothing came back of');
}

function test_stock_closed_report_names_what_it_leaves_out()
{
	$from = pg_stock_closed_from_sql(stock_closed_report_test_locations(true));
	pg_assert_contains('location_id IN (3)', $from, 'the closed location alone');
	pg_assert_contains("products.inventory = '1'", $from, 'tracked products alone');
	pg_assert_contains('7', pg_stock_closed_note(7));

	$names = pg_stock_move_location_names(stock_closed_report_test_locations(true));
	pg_assert_same('Repairs (' . lang('Closed to sale') . ')', $names[3], 'the history says it');
	pg_assert_same('Old shop', $names[2], 'one turned off is named as before');

	foreach (array('erp_stock.php', 'erp_stock_plan.php', 'erp_stock_minimums.php', 'view_products.php', 'includes/dashboard/widgets/widget_9.php') as $file) {
		pg_assert_contains("pg_stock_closed_note(pg_stock_closed_sum()['pieces'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// Every place that turns stock into money: a new one counts the closed units.
function test_stock_closed_report_every_reader_of_the_value()
{
	$accountant = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	pg_assert_contains('$worth = erp_stock_worth($product);', $accountant);
	pg_assert_contains("lang('Value closed to sale'), \$money(\$stock_closed)", $accountant, 'the Summary sheet parts it');
	pg_assert_contains('erp_stock_worth($row)', pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock.php'));

	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) === '.php') && !preg_match('#/(vendor|data|local)/#', $path)
			&& preg_match('/(price|avg_cost)[\'\]"]* *\* *[^;\n]{0,24}inventory_quantity/', (string) file_get_contents($path))) {
			$found[] = basename($path);
		}
	}

	pg_assert_same(array('widget_9.php'), $found, 'the dashboard aggregate, which adds pg_stock_closed_sum()');
	pg_assert_contains('+ ($closed[(int) $product[\'id\']] ?? 0) + $pending', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock.php'), 'the average is taken over the closed units too');
}

function test_returns_goods_report_fold()
{
	$sums = array('came' => '10', 'unsaid' => '3');
	$line = array('return_id' => 5, 'order_id' => 4, 'received_at' => 1000);
	$plain = array($line + array('product_id' => 70, 'units' => '3', 'cost' => '400'), $line + array('product_id' => 71, 'units' => '1', 'cost' => '0'));
	$moves = array(
		array('return_id' => 5, 'item_id' => 9, 'fit' => false, 'product_id' => 70, 'units' => 3),
		array('return_id' => 5, 'item_id' => 9, 'fit' => true, 'product_id' => 70, 'units' => 3),
	);

	pg_assert_same(array('came' => 10, 'fit' => 3, 'unfit' => 4, 'kept' => 3, 'unsaid' => 3, 'lost' => 1200, 'uncosted' => 1, 'sets' => false, 'lines' => array(
		$line + array('product_id' => 70, 'units' => 3, 'cost' => 400, 'lost' => 1200),
		$line + array('product_id' => 71, 'units' => 1, 'cost' => 0, 'lost' => 0),
	)), pg_return_goods_fold($sums, array(), $moves, $plain));

	// Two sets of two cups and a pot, one complete: one cup went to repairs.
	$part = array('return_id' => 6, 'item_id' => 8, 'quantity' => 2, 'fit_quantity' => 1);
	$parts = array($part + array('product_id' => 72, 'each_set' => 2, 'cost' => 100), $part + array('product_id' => 73, 'each_set' => 1, 'cost' => 0));
	$set = pg_return_goods_fold(array(), $parts, array(
		array('return_id' => 6, 'item_id' => 8, 'fit' => true, 'product_id' => 72, 'units' => 3),
		array('return_id' => 6, 'item_id' => 8, 'fit' => true, 'product_id' => 73, 'units' => 2),
		array('return_id' => 6, 'item_id' => 8, 'fit' => false, 'product_id' => 72, 'units' => 1),
	));
	pg_assert_same(array(6, 5, 1, 1, 100), array($set['came'], $set['fit'], $set['unfit'], $set['kept'], $set['lost']), 'the parts from the moves');

	// Without locations there are no moves: the complete sets are what is known.
	$set = pg_return_goods_fold(array(), $parts, array());
	pg_assert_same(array(6, 3, 3, 0, 200, 1), array($set['came'], $set['fit'], $set['unfit'], $set['kept'], $set['lost'], $set['uncosted']));

	$parts[0]['fit_quantity'] = $parts[1]['fit_quantity'] = null;
	pg_assert_same(6, pg_return_goods_fold(array(), $parts, array())['unsaid'], 'nobody has said');

	// A set with rows: of four cups the buyer kept one, two are fit and one is
	// broken; of two pots one is kept, which is no loss. No move is needed.
	$row = array('return_id' => 6, 'item_id' => 8);
	$set = pg_return_goods_fold(array(), array(
		$row + array('product_id' => 72, 'quantity' => '4', 'kept_quantity' => '1', 'row_fit' => '2', 'cost' => '100'),
		$row + array('product_id' => 73, 'quantity' => '2', 'kept_quantity' => '1', 'row_fit' => '1', 'cost' => '900'),
	), array(array('return_id' => 6, 'item_id' => 8, 'fit' => true, 'product_id' => 72, 'units' => 1)));
	pg_assert_same(array(4, 3, 1, 0, 100), array($set['came'], $set['fit'], $set['unfit'], $set['unsaid'], $set['lost']), 'the parts from their rows');
}

function test_returns_goods_report_cells()
{
	$goods = pg_return_goods_fold(array('came' => 10, 'unsaid' => 0), array(), array(), array(array('return_id' => 5, 'product_id' => 70, 'units' => 4, 'cost' => 300)));

	pg_assert_same(3, substr_count(pg_return_goods_cells($goods, true, '$'), 'pg-figure-grid-cell'));
	pg_assert_contains(lang('Lost on unfit goods'), pg_return_goods_cells($goods, true, '$'));
	pg_assert_false(strpos(pg_return_goods_cells($goods, false, '$'), lang('Lost on unfit goods')) !== false, 'no cost for who may not see costs');
	pg_assert_contains(lang('Not said yet'), pg_return_goods_cells(array('unsaid' => 2) + $goods, false, '$'));
}
