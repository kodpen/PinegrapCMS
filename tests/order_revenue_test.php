<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order brings in (pg_order_revenue() and its SQL twin in
 * includes/fn/order_return_paid.php) and the lines an exchange took back
 * (includes/fn/order_exchange_lines.php): the figures by order and by product
 * of an exchange say the same, and no sum of the orders' totals goes round
 * the one expression.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report.php');
require_once(__DIR__ . '/helpers/php_run.php');

// First order 5: product 70 at 100.00 and its tax of 8.25. Order 6 was made on
// day 200 for its return: product 72 at 110.00 and its tax of 9.08, of which
// the return paid 108.25. $rate is the lira of one unit of the orders' money.
function order_revenue_test_run($steps, $rate = 0)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$rate = ' . (int) $rate . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('BASE_CURRENCY_CODE', 'TRY');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, order_date INTEGER, subtotal INTEGER, discount INTEGER DEFAULT 0, tax INTEGER, total INTEGER, refunded_amount INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '', prices_include_tax INTEGER DEFAULT 0, charged_currency TEXT DEFAULT '', charged_rate REAL DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, quantity INTEGER, price INTEGER, tax_total INTEGER, recurring_payment_period TEXT DEFAULT '', recurring_start_date TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE order_item_components (order_item_id INTEGER, product_id INTEGER, quantity INTEGER)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER, order_id INTEGER, exchange_order_id INTEGER)");
$pdo->exec("CREATE TABLE order_return_items (id INTEGER, return_id INTEGER, order_item_id INTEGER, quantity INTEGER)");
$pdo->exec("CREATE TABLE order_return_item_parts (return_item_id INTEGER, product_id INTEGER, quantity INTEGER, kept_quantity INTEGER, kept_amount INTEGER)");
$pdo->exec("INSERT INTO orders (id, status, order_date, subtotal, tax, total) VALUES (5, 'complete', 100, 10000, 825, 10825)");
$pdo->exec("INSERT INTO orders (id, status, order_date, subtotal, tax, total, gift_card_short, return_paid, follows_order_id, follows_kind) VALUES (6, 'complete', 200, 11000, 908, 11908, 1083, 10825, 5, 'exchange')");
$pdo->exec("INSERT INTO order_items (id, order_id, product_id, quantity, price, tax_total) VALUES (50, 5, 70, 1, 10000, 825), (60, 6, 72, 1, 11000, 908)");
$pdo->exec("INSERT INTO order_returns VALUES (1, 5, 6)");
$pdo->exec("INSERT INTO order_return_items VALUES (1, 1, 50, 1)");
if ($rate > 0) {
	$pdo->exec("UPDATE orders SET charged_currency = 'EUR', charged_rate = " . $rate);
}
$ready = true;
function sqlite_sql($sql) { return str_replace(array('GREATEST(', 'LEAST(', ' AS SIGNED)'), array('MAX(', 'MIN(', ' AS INTEGER)'), $sql); }
function db_items($sql) { return array_map(function ($row) { return array_map('strval', $row); }, $GLOBALS['pdo']->query(sqlite_sql($sql))->fetchAll(PDO::FETCH_ASSOC)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function db($sql) { $GLOBALS['pdo']->exec(sqlite_sql($sql)); }
function pg_schema_has($table, $column = '') { return ($table !== 'erp_invoices') && ($GLOBALS['ready'] || !in_array($column, array('return_paid', 'exchange_order_id'), true)); }
function escape($text) { return addslashes($text); }
function pg_order_line_given_back_sql($line) { return ''; }
function pg_site_time_sql($sql) { return $sql; }
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/fn/order_return_paid.php';
require $pg_dir . '/includes/fn/order_exchange_lines.php';
require $pg_dir . '/includes/fn/customer_values.php';
// What came in, by PHP and by SQL, less the refunds on the orders.
$money = function () {
	$php = 0;
	foreach (db_items("SELECT * FROM orders WHERE status = 'complete'") as $row) {
		$php += pg_order_base_amount(pg_order_revenue($row), $row);
	}
	return array($php, (int) round(db_value("SELECT SUM(" . pg_order_revenue_base_sql() . ") FROM orders WHERE status = 'complete'")),
		(int) round(db_value("SELECT SUM(" . pg_order_base_sql(pg_customer_value_order_amount_sql('orders', true)) . ") FROM orders WHERE status = 'complete'")));
};
$goods = function ($product_id) {
	$sold = (int) round(db_value("SELECT SUM(" . pg_order_base_sql('order_items.price * order_items.quantity') . ") FROM order_items INNER JOIN orders ON orders.id = order_items.order_id WHERE status = 'complete' AND product_id = " . $product_id));
	return $sold - array_sum(array_column(pg_order_exchange_lines('order_items.product_id = ' . $product_id), 'line'));
};
$out = array();
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function order_revenue_test_check($steps, $expected, $label, $rate = 0)
{
	$run = order_revenue_test_run($steps, $rate);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_order_revenue_an_exchange_counts_the_difference()
{
	$steps = '$out = array($money(), $goods(70), $goods(72), pg_order_revenue(db_item("SELECT * FROM orders WHERE id = 5")), pg_order_revenue(db_item("SELECT * FROM orders WHERE id = 6")), pg_order_revenue(array("id" => 6, "total" => 11908)));';

	order_revenue_test_check($steps, array(array(11908, 11908, 11908), 0, 11000, 10825, 1083, 1083), 'the shop kept 119.08, its goods 110.00 and their tax');
	order_revenue_test_check($steps, array(array(476320, 476320, 476320), 0, 440000, 10825, 1083, 1083), 'in the base, each order at its own rate', 40);
}

function test_order_revenue_goods_that_cost_less_and_their_refund_count_once()
{
	// New goods of 80.00: the return paid 80.00 of them, 28.25 went back.
	$steps = 'db("UPDATE orders SET subtotal = 7390, tax = 610, total = 8000, return_paid = 8000, gift_card_short = 0 WHERE id = 6");
		db("UPDATE order_items SET price = 7390, tax_total = 610 WHERE id = 60");
		db("UPDATE orders SET refunded_amount = 2825 WHERE id = 5");
		$out = array($money(), $goods(70), $goods(72));';

	order_revenue_test_check($steps, array(array(10825, 10825, 8000), 0, 7390), 'the refund alone takes 28.25 off');
	order_revenue_test_check($steps, array(array(433000, 433000, 320000), 0, 295600), 'and in another currency', 40);
}

function test_order_revenue_equal_worth_brings_nothing_in()
{
	order_revenue_test_check('db("UPDATE orders SET subtotal = 10000, tax = 825, total = 10825, gift_card_short = 0 WHERE id = 6");
		db("UPDATE order_items SET price = 10000, tax_total = 825 WHERE id = 60");
		$out = array($money(), $goods(70), $goods(72));',
		array(array(10825, 10825, 10825), 0, 10000), 'the first order alone');
}

function test_order_revenue_an_exchange_given_back_whole_leaves_nothing()
{
	order_revenue_test_check('db("UPDATE orders SET gift_card_short = 0, refunded_amount = 11908 WHERE id = 6"); $out = $money();',
		array(11908, 11908, 0), 'its refund holds what the return paid too');
}

function test_order_revenue_a_cancelled_exchange_and_its_return_count_once()
{
	order_revenue_test_check('db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		$out = array($money(), $goods(70), pg_order_exchange_pieces(70, "1 = 1"));
		db("UPDATE orders SET refunded_amount = 10825 WHERE id = 5");
		$out[] = $money();',
		array(array(10825, 10825, 10825), 10000, 0, array(10825, 10825, 0)), 'the first order stands until its return is refunded, once');
}

function test_order_exchange_lines_of_some_lines_and_pieces()
{
	// Two of three pieces came back, the other line stayed; 10% was off.
	order_revenue_test_check('db("UPDATE orders SET subtotal = 35000, discount = 3500 WHERE id = 5");
		db("UPDATE order_items SET quantity = 3, tax_total = 2229 WHERE id = 50");
		db("INSERT INTO order_items (id, order_id, product_id, quantity, price, tax_total) VALUES (51, 5, 71, 1, 5000, 400)");
		db("UPDATE order_return_items SET quantity = 2");
		$out = pg_order_exchange_lines("1 = 1");',
		array(array('order_id' => 6, 'order_date' => 200, 'order_item_id' => 50, 'product_id' => 70, 'units' => 2, 'line' => 20000, 'net' => 18000, 'net_charged' => 18000)), 'only what came back');
}

function test_order_exchange_lines_of_a_set_the_buyer_kept_a_part_of()
{
	// The set of 100.00 and tax 8.25 held two of 80 and one of 81; one 80
	// worth 43.30 with its tax was kept, so the return paid 64.95.
	$set = 'db("INSERT INTO order_item_components VALUES (50, 80, 2), (50, 81, 1)");
		db("INSERT INTO order_return_item_parts VALUES (1, 80, 2, 1, 4330), (1, 81, 1, 0, 0)");
		db("UPDATE orders SET return_paid = 6495, gift_card_short = 5413 WHERE id = 6");';

	order_revenue_test_check($set . '$out = array($money(), $goods(70), pg_order_exchange_pieces(80, "1 = 1"), pg_order_exchange_pieces(81, "1 = 1"));',
		array(array(16238, 16238, 16238), 4000, 1, 1), 'the kept part stays sold: 119.08 + 43.30');
	order_revenue_test_check($set . 'db("UPDATE order_return_item_parts SET kept_quantity = quantity"); $out = array(pg_order_exchange_lines("1 = 1"), pg_order_exchange_pieces(80, "1 = 1"));',
		array(array(), 0), 'a set kept whole did not come back');
}

function test_order_exchange_line_amounts_take_the_tax_out_of_the_price()
{
	$row = array('price' => 12000, 'sold' => 2, 'tax_total' => 4000, 'units' => 1, 'subtotal' => 24000, 'discount' => 2400, 'prices_include_tax' => 1, 'kept_amount' => 0);

	// 120.00 with 20.00 of tax inside, 10 % off: the buyer paid 108.00, of it 90.00 for the goods.
	pg_assert_same(array('line' => 10000, 'net' => 9000), pg_order_exchange_line_amounts($row));
	pg_assert_same(array('line' => 12000, 'net' => 10800), pg_order_exchange_line_amounts(array('tax_total' => 4800, 'prices_include_tax' => 0) + $row), 'tax on top');
	pg_assert_same(array('line' => 0, 'net' => 0), pg_order_exchange_line_amounts(array('kept_amount' => 99999) + $row), 'never below nothing');
	pg_assert_same(array('line' => 0, 'net' => 0), pg_order_exchange_line_amounts(array('price' => 0, 'tax_total' => 0) + $row), 'a free line');
}

function test_order_exchange_lines_rank_moves_the_others_up()
{
	$rows = array(array('id' => '1', 'units' => '9', 'money' => '900'), array('id' => '2', 'units' => '5', 'money' => '500'), array('id' => '3', 'units' => '4', 'money' => '400'));
	$lines = array(array('order_id' => 6, 'product_id' => 1, 'units' => 6, 'line' => 600), array('order_id' => 7, 'product_id' => 2, 'units' => 5, 'line' => 500));

	pg_assert_same(array(array('id' => '3', 'units' => '4', 'money' => '400'), array('id' => '1', 'units' => 3, 'money' => 300)), pg_order_exchange_lines_rank($rows, $lines, 2, 'id', 'units', 'money'));
	pg_assert_same(array_slice($rows, 0, 2), pg_order_exchange_lines_rank($rows, array(), 2, 'id', 'units', 'money'), 'without an exchange the rows are as read');
}

function test_order_revenue_before_the_column_every_order_is_as_it_was()
{
	order_revenue_test_check('$ready = false;
		$out = array(pg_order_revenue_sql(), pg_order_revenue(array("id" => 6, "total" => 11908)), pg_order_exchange_lines("1 = 1"), pg_order_exchange_pieces(70, "1 = 1"));',
		array('orders.total', 11908, array(), 0), 'nothing asks for a column that is not there');
	pg_assert_same('o.total', pg_order_revenue_sql('o', false));
}

function test_order_revenue_order_report_row_still_makes_its_total()
{
	$row = array('id' => 6, 'status' => 'complete', 'order_date' => 200, 'subtotal' => 11000, 'discount' => 0, 'tax' => 908, 'shipping' => 0, 'gift_card_discount' => 0,
		'surcharge' => 0, 'installment_charges' => 0, 'total' => 11908, 'return_paid' => 10825, 'follows_kind' => 'exchange');
	$order = pg_order_report_order($row, null, 0, 10000);

	pg_assert_same(10825, $order['return_paid']);
	pg_assert_same(1083, $order['total']);
	pg_assert_same($order['total'], $order['subtotal'] - $order['discount'] + $order['tax'] + $order['shipping'] - $order['return_paid']);
	pg_assert_same(1000, $order['net_sales'], 'the new goods less the ones taken back');
	pg_assert_same(11908, pg_order_report_order(array('return_paid' => 0, 'follows_kind' => '') + $row)['total'], 'an order of its own keeps its total');
}

// A sum or an average of orders.total, or its reading in base for one. A new
// place asks pg_order_revenue_sql(); one that must not is named here with why.
function test_order_revenue_no_sum_of_the_totals_goes_round_it()
{
	$left = array(
		'add_erp_invoice.php'                          => 'counts the orders that wait for their payment, no money',
		'includes/dashboard/widgets/widget_9.php'      => 'the worth of the goods in waiting orders',
		'includes/erp/profit.php'                      => 'sales with no invoice yet: the accounting counts documents',
		'includes/erp/storefront.php'                  => 'what an account owes for orders with no invoice yet',
		'includes/fn/erp_order_invoice_list.php'       => 'sorts a list by the order\'s own total',
		'includes/fn/order_completion.php'             => 'a visit\'s own order; an exchange names no visit',
		'includes/fn/tax_report.php'                   => 'the tax report reads the exchanged goods itself',
		'includes/workspace/bulk_orders.php'           => 'what the invoices of the chosen orders come to, an exchange its whole total',
		'includes/workspace/search_ai.php'             => 'one order\'s own total in a list',
	);
	$sum = '/(?:\bSUM|\bAVG)\s*\((?:(?!\bFROM\b)[^;]){0,220}?\b(?:orders|o|follower)\.total\b|(?:\bSUM|\bAVG)\s*\(\s*total\s*\)'
		. '|(?:pg_order_base_sql|\$base)\(\s*[\'"](?:orders|o)\.total\b|pg_order_base_amount\([^;]{0,60}\[\'total\'\]/';

	foreach (array("SUM(orders.total)", "AVG(CASE WHEN 1 THEN o.total END)", "\$base('orders.total')", "pg_order_base_sql('o.total', 'o')") as $code) {
		pg_assert_same(1, preg_match($sum, $code), $code . ' is seen');
	}

	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return $file->isDir() ? !in_array($file->getFilename(), array('vendor', 'node_modules', 'data'), true) : ($file->getExtension() === 'php');
		}));

	foreach ($files as $file) {
		$source = (string) file_get_contents($file->getPathname());

		// The comments are taken out only where there is something to look at.
		if (preg_match($sum, $source) && preg_match($sum, php_strip_whitespace($file->getPathname()))) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(rtrim(PG_FUNCTIONS_DIR, '/')) + 1));
		}
	}

	sort($found);
	pg_assert_same(array(), array_values(array_diff($found, array_keys($left))), 'sums the totals past pg_order_revenue_sql()');
	pg_assert_same(array(), array_values(array_diff(array_keys($left), $found)), 'named here and no longer there');
}
