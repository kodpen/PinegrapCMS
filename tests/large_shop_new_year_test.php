<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a large shop waits for on orders with many lines and on
 * customers with many orders: a query reads what it is asked about, not a
 * whole table for each row (docs/memory/ui/large-shop-new-year-hunt.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

// The line of a subscription is in no index, its order is: by the line alone
// View Order read every subscription twice for each of the order's lines.
function test_large_shop_a_line_finds_its_subscription_by_the_order()
{
	$sql = pg_test_function_source('pg_pack_line_states_sql');

	pg_assert_same(2, preg_match_all('/FROM subscriptions\b.*?WHERE subscriptions\.order_id = order_items\.order_id AND subscriptions\.order_item_id = order_items\.id\)/s', $sql), 'whether it has one, and whether that was charged');
}

// The access an order's lines give asks whether their subscription ended, for each
// order completed, cancelled or opened as a pre-order.
function test_large_shop_ended_access_finds_the_subscription_by_the_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

	pg_assert_contains('((s.order_id IN (" . implode(\', \', array_keys($orders)) . ")) AND (s.order_item_id IN (" . implode(\', \', $items) . ")))',
		pg_test_function_source('pg_subscription_folder_access_ended_lines'));
}

// A name two products of an order share is looked for once an order. The
// products table has a column "title" of its own, which a GROUP BY of that
// name would take.
function test_large_shop_shared_names_are_found_once_an_order()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
function pg_schema_has($table, $column = '') { return true; }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
$GLOBALS['pdo'] = $pdo;
$pdo->exec("CREATE TABLE products (id INT, name TEXT, title TEXT, short_description TEXT)");
$pdo->exec("CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT)");
$pdo->exec("INSERT INTO products VALUES (1, 'S', 'One', 'Shirt'), (2, 'M', 'Two', 'Shirt'), (3, 'B', 'One', 'Brush'), (4, 'X', '', NULL), (5, 'Y', '', NULL)");
$pdo->exec("INSERT INTO order_items VALUES (1, 9, 1, 'S', ''), (2, 9, 2, 'M', ''), (3, 9, 3, 'B', ''), (4, 9, 4, 'X', ''), (5, 9, 5, 'Y', ''), (6, 8, 1, 'S', ''), (7, 8, 1, 'S', ''), (8, 8, 3, 'B', '')");
require $pg_dir . '/includes/fn/order_line_apart.php';
$codes = pg_order_line_apart_codes(array(1, 2, 3, 4, 5, 6, 7));
ksort($codes);
echo json_encode(array('codes' => $codes, 'one' => pg_order_line_apart_codes(array(2)), 'none' => pg_order_line_apart_codes(array()), 'pairs' => strpos($GLOBALS['asked'][0], 'EXISTS')));
PHP
	);

	pg_assert_true(isset($out['codes']), (string) json_encode($out));

	pg_assert_same(array(1 => 'S', 2 => 'M'), $out['codes'], 'the two shirts, no product without a name and no product on two lines');
	pg_assert_same(array(2 => 'M'), $out['one'], 'a line asked for alone is told apart from one not asked for');
	pg_assert_same(array(), $out['none']);
	pg_assert_same(false, $out['pairs'], 'no line is compared with every other one');
}
