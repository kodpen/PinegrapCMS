<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lists of read_report (includes/workspace/report_ai_lists.php,
 * report_ai_products.php): a list is ranked by the figure asked for before it
 * is cut, a cut list says so in words, the products sold are counted from the
 * orders and carry no cost or profit, and the orders without an invoice are
 * told with their money.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_figures.php');

foreach (array('report_ai_lists.php', 'report_ai_products.php') as $workspace_ai_report_lists_file) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/' . $workspace_ai_report_lists_file)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $workspace_ai_report_lists_file);
	}
}

// A person who reads the orders and not the accounting is offered the
// products sold, never the report that holds cost and profit; asking the
// products by units, or by a figure they have no right to, opens neither.
function test_workspace_ai_report_lists_units_open_no_profit()
{
	$keys = ws_report_ai_keys_for(array('orders:read'), true);

	pg_assert_true(in_array('products_sold', $keys, true), 'the products sold open with the orders');
	pg_assert_false(in_array('profit', $keys, true), 'profit stays with the accounting');
	pg_assert_same('orders:read', ws_report_ai_catalogue()['products_sold']['scope']);

	foreach (array('profit', 'cost', 'margin') as $figure) {
		pg_assert_true(isset(ws_report_ai_order('products_sold', $figure)['error']), $figure . ' is no order of the products sold');
	}

	$answer = ws_report_ai_products_present(array(array('id' => '7', 'name' => 'Mug', 'units' => '3', 'revenue' => '900', 'cost' => '100', 'profit' => '800')), array('products' => '1', 'units' => '3', 'revenue' => '900'), 'units', 20);

	pg_assert_same(array('product_id', 'name', 'units', 'revenue'), array_keys($answer['products'][0]), 'a row holds nothing else');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_products.php');

	pg_assert_same(0, preg_match('/unit_cost|average_cost|cogs|erp_profit_report/i', $source), 'no cost is read');

	// Without the right to the orders the profit report does not point there.
	$profit = array('products' => array(array()), 'products_count' => 1);

	pg_assert_contains('products_sold', implode(' ', ws_report_ai_told('profit', $profit, array(), 'profit', array(), true)));
	pg_assert_same(false, strpos(implode(' ', ws_report_ai_told('profit', $profit, array(), 'profit', array(), false)), 'products_sold'));
}

function test_workspace_ai_report_lists_order()
{
	pg_assert_same(array('word' => 'units', 'query' => array()), ws_report_ai_order('products_sold', ''));
	pg_assert_same(array('word' => 'units', 'query' => array('sort' => 'units')), ws_report_ai_order('products_sold', ' Quantity '));
	pg_assert_same(array('word' => 'units', 'query' => array('sort' => 'quantity')), ws_report_ai_order('profit', 'units'));
	pg_assert_same(array('word' => 'orders', 'query' => array('sort' => 'orders')), ws_report_ai_order('sales', 'orders', 'country'));
	pg_assert_same(array('word' => 'orders', 'query' => array('sort' => 'orders_completed')), ws_report_ai_order('visitors', 'orders'));
	pg_assert_same(array('word' => 'inp', 'query' => array('order' => 'inp')), ws_report_ai_order('vitals', 'inp'));
	pg_assert_same(array('word' => '', 'query' => array()), ws_report_ai_order('traffic', ''));
	pg_assert_same(array('word' => '', 'query' => array()), ws_report_ai_order('sales', ''), 'days are in the order of time');

	pg_assert_contains('clicks, impressions', ws_report_ai_order('search', 'ctr')['error']);
	pg_assert_contains('leave order out', ws_report_ai_order('vat', 'units')['error']);
	pg_assert_contains('products_sold', ws_report_ai_order('sales', 'units')['error'], 'units are in the other report');
	pg_assert_contains('products_sold', ws_report_ai_order('sales', 'units', 'country')['error']);
	pg_assert_true(isset(ws_report_ai_order('sales', 'orders')['error']));
}

// Every value the tool sends is one the route takes.
function test_workspace_ai_report_lists_routes_take_the_order()
{
	$routes = array();

	foreach (array_merge(api_schema(), erp_api_routes()) as $route) {
		$routes[$route['id']] = $route;
	}

	$catalogue = ws_report_ai_catalogue();

	foreach (ws_report_ai_orders() as $key => $choice) {
		if ($key === 'products_sold') {
			continue;
		}

		$params = array_column($routes[$catalogue[$key]['route']]['params'], null, 'name');

		pg_assert_true(isset($params[$choice['param']]), $key . ' has ' . $choice['param']);
		pg_assert_same(array(), array_diff($choice['values'], $params[$choice['param']]['values'] ?? array()), $key . ': the route takes each');
		pg_assert_same(reset($choice['values']), $params[$choice['param']]['default'] ?? '', $key . ': the first is the route\'s default');
	}

	$month = array('from' => '2026-11-01', 'to' => '2026-11-30');

	foreach (array('visitors' => '21', 'search' => '16', 'top_content' => '11', 'page_clicks' => '21', 'vitals' => '11') as $key => $limit) {
		pg_assert_same($limit, ws_report_ai_query($key, $month, '')['limit'] ?? '', $key . ' is asked for one row more than is told');
	}
}

function test_workspace_ai_report_lists_products_sql()
{
	$lines = ws_report_ai_products_lines_sql(100, 200, array(4, 9), " AND (o.follows_kind = '')");

	pg_assert_contains("o.status IN ('complete', 'exported') AND (o.follows_kind = '')", $lines);
	pg_assert_contains('o.order_date BETWEEN 100 AND 200', $lines);
	pg_assert_contains('p.id NOT IN (4,9)', $lines);

	$units = ws_report_ai_products_sql($lines, 'oi.price', 'units', 21);

	pg_assert_same(2, substr_count($units, 'ORDER BY units DESC, revenue DESC, id ASC'));
	pg_assert_true(strpos($units, 'ORDER BY units') < strpos($units, 'LIMIT 21'), 'ranked before it is cut');
	pg_assert_contains('ORDER BY revenue DESC, units DESC, id ASC', ws_report_ai_products_sql($lines, 'oi.price', 'revenue', 21));
}

function test_workspace_ai_report_lists_products_tie()
{
	$row = function ($id, $units) {
		return array('id' => $id, 'name' => 'P' . $id, 'units' => (string) $units, 'revenue' => '100');
	};
	$totals = array('products' => '41', 'units' => '90', 'revenue' => '4100.4');

	$answer = ws_report_ai_products_present(array($row(1, 9), $row(2, 8), $row(3, 8)), $totals, 'units', 2);

	pg_assert_same(2, count($answer['products']));
	pg_assert_true($answer['tied_after_the_list']);
	pg_assert_same(4100, $answer['revenue']);
	pg_assert_false(ws_report_ai_products_present(array($row(1, 9), $row(2, 8), $row(3, 7)), $totals, 'units', 2)['tied_after_the_list']);
	pg_assert_false(ws_report_ai_products_present(array(), array('products' => '0'), 'units', 2)['tied_after_the_list']);

	$told = implode(' ', ws_report_ai_told('products_sold', $answer, array(), 'units', array('limit' => '2'), true));

	pg_assert_contains('2 of 41 products are listed, ranked by units over all of them', $told);
	pg_assert_contains('read the report again with order revenue', $told);
	pg_assert_contains('Products not listed have as much', $told);
	pg_assert_contains('orders completed or exported, by order date', $told);
	pg_assert_contains('other refunds and returns are not taken off', $told);
}

function test_workspace_ai_report_lists_products_less_exchanges()
{
	$row = function ($id, $units, $revenue) {
		return array('id' => (string) $id, 'name' => 'P' . $id, 'units' => (string) $units, 'revenue' => (string) $revenue);
	};
	$rows = array($row(1, 9, 900), $row(2, 8, 1600), $row(3, 7, 700), $row(4, 2, 200));

	pg_assert_same($rows, ws_report_ai_products_less_back($rows, array(), array(), 'units'), 'nothing came back');

	$left = ws_report_ai_products_less_back($rows, array(1 => 3, 4 => 2, 99 => 1), array(1 => 300, 4 => 200, 99 => 50), 'units');
	pg_assert_same(array('2', '3', '1'), array_column($left, 'id'), 'ranked again, and one that all came back is gone');
	pg_assert_same(array(8, 7, 6), array_map('intval', array_column($left, 'units')));
	pg_assert_same(600, (int) $left[2]['revenue']);
	pg_assert_same(array('2', '1', '3', '4'), array_column(ws_report_ai_products_less_back($rows, array(1 => 1), array(1 => 100), 'revenue'), 'id'));
}

function test_workspace_ai_report_lists_cut_is_told()
{
	$rows = array_fill(0, 21, array('value' => 'x', 'visits' => 1));
	$cut = ws_report_ai_lists_cut('visitors', array('rows' => $rows), array('limit' => '21'));

	pg_assert_same(20, count($cut['figures']['rows']));
	pg_assert_contains('The first 20 values are listed, ranked by visits', implode(' ', ws_report_ai_told('visitors', $cut['figures'], $cut['more'], 'visits', array('limit' => '21'), false)));

	$whole = ws_report_ai_lists_cut('visitors', array('rows' => array_slice($rows, 0, 20)), array('limit' => '21'));

	pg_assert_same(20, count($whole['figures']['rows']));
	pg_assert_same(array(), ws_report_ai_told('visitors', $whole['figures'], $whole['more'], 'visits', array('limit' => '21'), false), 'a whole list says nothing');

	$content = ws_report_ai_lists_cut('top_content', array('data' => array_fill(0, 11, array()), 'has_more' => false), array('limit' => '11'));

	pg_assert_true($content['figures']['has_more'], 'the list says it too');
	pg_assert_contains('ranked by views', implode(' ', ws_report_ai_told('top_content', $content['figures'], $content['more'], '', array(), false)));

	$sales = implode(' ', ws_report_ai_told('sales', array('groups_left_out' => 5), array(), 'total', array('limit' => '12'), true));

	pg_assert_contains('12 of 17 values are listed, ranked by total', $sales);
	pg_assert_contains('order orders', $sales);
	pg_assert_same(array(), ws_report_ai_told('sales', array('groups_left_out' => 0), array(), '', array(), true));

	pg_assert_contains('there are more', implode(' ', ws_report_ai_told('not_found', array('data' => array(1), 'has_more' => true), array(), 'hits', array(), false)));
	pg_assert_contains('there are more', implode(' ', ws_report_ai_told('seo_issues', array('data' => array(1), 'has_more' => true), array(), '', array(), false)));
	pg_assert_same(array(), ws_report_ai_told('traffic', array('days' => array(1)), array(), '', array(), true));
}

function test_workspace_ai_report_lists_uninvoiced_told()
{
	$orders = array('included' => false, 'count' => 8, 'net' => '$1,229.70');

	pg_assert_same('8 completed orders of the period ($1,229.70 without tax) have no invoice yet and are in none of these figures. Say so with the answer.', ws_report_ai_uninvoiced_told(array('uninvoiced_orders' => $orders)));
	pg_assert_same('', ws_report_ai_uninvoiced_told(array('uninvoiced_orders' => array('included' => true) + $orders)));
	pg_assert_same('', ws_report_ai_uninvoiced_told(array('uninvoiced_orders' => array('count' => 0) + $orders)));
	pg_assert_same('', ws_report_ai_uninvoiced_told(array()));
	pg_assert_contains('1 completed order of the period ($2.00 of VAT) has', ws_report_ai_uninvoiced_told(array('uninvoiced_orders' => array('count' => 1, 'tax' => '$2.00'))));

	$read = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	pg_assert_contains('ws_report_ai_told($key, $figures,', $read, 'the answer carries it');
}

// The routes rank every row and cut after.
function test_workspace_ai_report_lists_ranked_before_the_cut()
{
	$row = function ($value, $visits, $total) {
		return array('value' => $value, 'visits' => $visits, 'order_total' => $total);
	};
	$lists = array(array($row('a', 9, 1), $row('b', 5, 3)), array($row('c', 1, 7), $row('B', 1, 5)));

	pg_assert_same(array('a', 'b'), array_column(pg_visitor_merge_rows($lists, 2), 'value'));
	pg_assert_same(array('b', 'c'), array_column(pg_visitor_merge_rows($lists, 2, 'order_total'), 'value'), 'a value of both lists is added up first');

	$products = array(
		array('id' => 1, 'quantity' => 1.0, 'revenue' => 50),
		array('id' => 2, 'quantity' => 8.0, 'revenue' => 20),
		array('id' => 3, 'quantity' => 8.0, 'revenue' => 90),
	);

	pg_assert_same(array(1, 2, 3), array_column(erp_api_profit_products_sorted($products, 'profit'), 'id'));
	pg_assert_same(array(2, 3, 1), array_column(erp_api_profit_products_sorted($products, 'quantity'), 'id'), 'equal ones keep their places');
	pg_assert_same(array(3, 1, 2), array_column(erp_api_profit_products_sorted($products, 'revenue'), 'id'));

	$sources = array(
		array('includes/erp/api_reports.php', 'array_slice(erp_api_profit_products_sorted($report[\'products\'], $sort), 0, $limit)'),
		array('includes/fn/visitor_figures.php', 'ORDER BY " . $ranked . "'),
		array('includes/fn/search_console.php', '\'impressions DESC, clicks DESC\''),
	);

	foreach ($sources as $source) {
		pg_assert_contains($source[1], (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $source[0]), $source[0]);
	}
}
