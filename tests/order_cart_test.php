<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which incomplete orders are carts (includes/fn/order_cart.php):
 * one without a line is counted by no figure and listed on no Orders list,
 * and every reader asks the same condition.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');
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
