<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which incomplete orders are carts (includes/fn/order_cart.php):
 * one without a line is counted by no figure or report and listed on no
 * Orders list, GET /orders leaves it out only when asked, and every reader
 * asks the same condition.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

// The API's resources declare only functions behind these gates.
if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/reports.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

function _order_cart_test_db()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INTEGER, status TEXT, order_date INTEGER)');
	$db->exec('CREATE TABLE order_items (id INTEGER, order_id INTEGER, saved_for_later INTEGER)');
	$db->exec("INSERT INTO orders VALUES (1, 'incomplete', 1000), (2, 'incomplete', 1000), (3, 'incomplete', 1000), (4, 'complete', 1000), (5, 'cancelled', 1000), (6, 'incomplete', 10)");
	$db->exec('INSERT INTO order_items VALUES (1, 1, 0), (2, 1, 0), (3, 3, 1), (4, 6, 0)');

	return $db;
}

function test_order_cart_leaves_an_open_order_without_a_line_out()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$kept = _order_cart_test_db()->query('SELECT id FROM orders WHERE ' . pg_order_cart_lines_sql() . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

	pg_assert_same(array(1, 3, 4, 5, 6), array_map('intval', $kept), 'the empty one goes; a saved line and a placed order without a line stay');
}

function test_order_cart_pipeline_counts_carts_with_a_line()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$left = _order_cart_test_db()->query(pg_dashboard_v2_pipeline_left_sql(500))->fetchColumn();

	pg_assert_same(2, (int) $left, 'the open carts of the period that hold a line');
}

// The ids the orders of the test shop come to under a WHERE.
function _order_cart_test_ids($where)
{
	return array_map('intval', _order_cart_test_db()->query('SELECT id FROM orders ' . $where . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
}

function test_order_cart_order_report_counts_the_carts_of_the_orders_list()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	pg_assert_same(array(1, 3, 4, 5, 6), _order_cart_test_ids(pg_order_report_where_carts('')), 'a report without a filter');
	pg_assert_same(array(1, 3, 6), _order_cart_test_ids(pg_order_report_where_carts("WHERE (orders.status = 'incomplete') ")), 'a report of incomplete orders');
	pg_assert_same(array(1, 3, 4, 5), _order_cart_test_ids(pg_order_report_where_carts('WHERE (orders.order_date >= 500) AND (orders.order_date <= 2000)')), 'a period');
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order_report.php'), '$where = pg_order_report_where_carts($where);'), 'the screen asks it once, over every query it runs');
}

function test_order_cart_sales_report_counts_the_carts_of_the_orders_list()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	pg_assert_same(array(1, 3), _order_cart_test_ids(api_reports_sales_where(array('incomplete'), 500, 2000)), 'carts');
	pg_assert_same(array(4), _order_cart_test_ids(api_reports_sales_where(array('complete', 'exported'), 500, 2000)), 'placed orders');
	pg_assert_same(false, strpos(api_reports_sales_where(array('complete', 'exported'), 500, 2000), 'order_items'), 'and their query reads no line');
	pg_assert_true(strpos(pg_test_function_source('api_reports_sales'), 'api_reports_sales_where($statuses, $from, $to)') !== false, 'the report asks it');
}

function test_order_cart_orders_route_leaves_it_out_only_when_asked()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$ids = function ($params) {
		return _order_cart_test_ids('WHERE ' . implode(' AND ', api_orders_list_where($params, array('incomplete'))));
	};

	pg_assert_same(array(1, 2, 3, 6), $ids(array()), 'every record, as before');
	pg_assert_same(array(1, 2, 3, 6), $ids(array('empty_carts' => 'include')), 'the default');
	pg_assert_same(array(1, 3, 6), $ids(array('empty_carts' => 'exclude')), 'the carts of the Orders list');

	$declared = null;

	foreach (api_schema() as $route) {
		foreach (($route['id'] === 'orders.list') ? $route['params'] : array() as $param) {
			$declared = ($param['name'] === 'empty_carts') ? $param : $declared;
		}
	}

	pg_assert_same(array('include', 'exclude'), $declared['values'], 'the values the route takes');
	pg_assert_same('include', $declared['default'], 'and the one it takes unasked');
}

// The figures and the Orders list they open ask the one condition.
function test_order_cart_every_figure_and_the_list_ask_it()
{
	foreach (array(
		'includes/dashboard/brief.php' => 1,
		'includes/dashboard/widgets/widget_8.php' => 1,
		'includes/dashboard/v2/cards/pipeline.php' => 2,
		'includes/fn/order_page_list.php' => 1,
	) as $path => $times) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_same($times, preg_match_all('/\. pg_order_cart_lines_sql\(\)|= pg_order_cart_lines_sql\(\)/', $source), $path);
	}
}
