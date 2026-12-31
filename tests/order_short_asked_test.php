<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The unpaid rest an order still asks for (orders.gift_card_short): none once
 * every line was given back, by one rule in PHP and in SQL
 * (pg_order_short_asked(), pg_order_short_asked_sql()), and what the waiting
 * payment, the revenue, the amount to collect and the ERP's reminders make of
 * it.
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

// Orders of two lines, two units and one, with a rest of 12.00. Order 1 kept
// its goods, 2 gave a part back, 3 gave all back by two returns, 4 asked for
// two returns not refunded yet, 5 gave all back and was paid, 6 gave back a
// unit by a return and the others by a refund of its lines, 7 has no line, 8
// has a line kept for later beside those given back. 13 is order 3 made in
// exchange for a return that paid 120.00 of it, 11 order 1 the same.
function order_short_asked_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$own = class_exists('Pdo\\Sqlite');
$class = $own ? 'Pdo\\Sqlite' : 'PDO';
$add = $own ? 'createFunction' : 'sqliteCreateFunction';
$pdo = new $class('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->$add('CONCAT', function () { return implode('', func_get_args()); });
$pdo->$add('GREATEST', function ($a, $b) { return max((int) $a, (int) $b); }, 2);
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT DEFAULT 'complete', total INTEGER DEFAULT 13200, paid_at INTEGER DEFAULT 9, gift_card_short INTEGER DEFAULT 1200, return_paid INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, quantity INTEGER, saved_for_later INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER, refunded_at INTEGER, refund_amount INTEGER, exchange_order_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_return_items (return_id INTEGER, order_item_id INTEGER, quantity INTEGER)");
$pdo->exec("CREATE TABLE order_refunds (order_id INTEGER, refund_type TEXT, notes TEXT)");
foreach (array(1, 2, 3, 4, 5, 6, 7, 8, 11, 13) as $id) {
	$exchange = $id > 10;
	$pdo->exec("INSERT INTO orders (id, return_paid, follows_kind) VALUES (" . $id . ", " . ($exchange ? "12000, 'exchange'" : "0, ''") . ")");
	if ($id !== 7) {
		$pdo->exec("INSERT INTO order_items (id, order_id, quantity) VALUES (" . $id . "1, " . $id . ", 2), (" . $id . "2, " . $id . ", 1)");
	}
}
$pdo->exec("INSERT INTO order_items VALUES (83, 8, 5, 1)");
$pdo->exec("UPDATE orders SET gift_card_short = 0 WHERE id = 5");
$back = function ($return, $refunded_at, $lines) use ($pdo) {
	$pdo->exec("INSERT INTO order_returns (id, refunded_at, refund_amount) VALUES (" . $return . ", " . $refunded_at . ", 100)");
	foreach ($lines as $line => $units) {
		$pdo->exec("INSERT INTO order_return_items VALUES (" . $return . ", " . $line . ", " . $units . ")");
	}
};
$back(20, 9, array(21 => 1, 22 => 1));
$back(30, 9, array(31 => 1)); $back(31, 9, array(31 => 1, 32 => 1));
$back(40, 0, array(41 => 2, 42 => 1));
$back(50, 9, array(51 => 2, 52 => 1));
$back(60, 9, array(61 => 1)); $pdo->exec("INSERT INTO order_refunds VALUES (6, 'refund', 'lines:61=1,62=1')");
$back(80, 9, array(81 => 2, 82 => 1));
$back(130, 9, array(131 => 2, 132 => 1));
$known = true;
function db_items($sql) { return array_map(function ($row) { return array_map('strval', $row); }, $GLOBALS['pdo']->query(str_replace(array(' AS SIGNED)', ' AS UNSIGNED)'), ' AS INTEGER)', $sql))->fetchAll(PDO::FETCH_ASSOC)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function pg_schema_has($table, $column = '') { return (strncmp($table, 'erp_', 4) !== 0) && ($GLOBALS['known'] || !in_array($table, array('order_refunds', 'order_returns'), true)); }
function pg_returns_ready() { return $GLOBALS['known']; }
$out = array();
PHP
	. pg_test_function_source('pg_order_item_active_sql') . pg_test_function_source('pg_order_line_refunded_sql') . pg_test_function_source('pg_order_line_returned_sql')
	. pg_test_function_source('pg_order_line_given_back_sql') . pg_test_function_source('pg_order_gift_card_short_waits') . pg_test_function_source('pg_order_gift_card_short_waits_sql')
	. pg_test_function_source('pg_order_cod_remainder') . pg_test_function_source('erp_overdue_unpaid_documents') . pg_test_function_source('erp_overdue_shared_orders') . pg_test_function_source('erp_overdue_document_at_most')
	. 'require $pg_dir . "/includes/fn/order_return_paid.php";' . "\n" . $steps . "\necho json_encode(\$out);");
}

function order_short_asked_test_check($steps, $expected, $label)
{
	$run = order_short_asked_test_run($steps);

	pg_assert_same(($run === null) ? null : $expected, $run, $label);
}

function test_order_short_asked_php_and_sql_say_the_same()
{
	order_short_asked_test_check('foreach (db_items("SELECT orders.*, " . pg_order_short_asked_sql() . " AS asked, " . pg_order_gift_card_short_waits_sql() . " AS waits FROM orders ORDER BY id") as $row) {
		$out[$row["id"]] = array(pg_order_short_asked($row), (int) $row["asked"], pg_order_gift_card_short_waits($row), (bool) $row["waits"]);
	}', array(
		1 => array(1200, 1200, true, true),
		2 => array(1200, 1200, true, true),
		3 => array(0, 0, false, false),
		4 => array(1200, 1200, true, true),
		5 => array(0, 0, false, false),
		6 => array(0, 0, false, false),
		7 => array(1200, 1200, true, true),
		8 => array(0, 0, false, false),
		11 => array(1200, 1200, true, true),
		13 => array(0, 0, false, false),
	), 'kept, a part back, all back, asked back only, paid, back both ways, no line, one kept for later, and two exchanges');
}

function test_order_short_asked_revenue_leaves_out_what_nobody_pays()
{
	order_short_asked_test_check('foreach (db_items("SELECT orders.*, " . pg_order_revenue_sql() . " AS revenue FROM orders WHERE id IN (1, 3, 11, 13) ORDER BY id") as $row) {
		$out[$row["id"]] = array(pg_order_revenue($row), (int) $row["revenue"], pg_order_revenue(array("id" => $row["id"], "total" => $row["total"])), pg_order_money_asked($row));
	}
	$out["sum"] = (int) db_value("SELECT SUM(" . pg_order_revenue_sql("o") . ") FROM orders o WHERE o.id IN (11, 13) GROUP BY o.status");', array(
		1 => array(13200, 13200, 13200, 13200),
		3 => array(13200, 13200, 13200, 13200),
		11 => array(1200, 1200, 1200, 0),
		13 => array(0, 0, 0, 0),
		'sum' => 1200,
	), 'a gift card\'s rest was never in the total; what came in of an exchange stays as it was');
}

function test_order_short_asked_is_not_collected_or_reminded()
{
	order_short_asked_test_check('foreach (array(1, 3) as $id) {
		$row = db_item("SELECT * FROM orders WHERE id = " . $id);
		$out[] = array(pg_order_cod_remainder($row), pg_order_cod_remainder(array("paid_at" => 0) + $row), count(erp_overdue_unpaid_documents(array(array("order_id" => $id)), array($row))));
	}', array(array(1200, 14400, 1), array(0, 13200, 0)), 'the rest, the whole order unpaid, and the customer\'s reminder');
}

// The invoice of an exchange stays open by the return's part until the return
// invoice is issued; the customer owes the difference alone.
function test_order_short_asked_reminds_of_an_exchange_by_its_difference()
{
	order_short_asked_test_check('$bill = array("open" => 13200, "open_base" => 26400, "money_left" => 13000);
		foreach (array(11, 13, 1) as $id) {
			$out[] = erp_overdue_unpaid_documents(array($bill + array("order_id" => $id)), array(db_item("SELECT * FROM orders WHERE id = " . $id)));
		}
		$out[] = erp_overdue_unpaid_documents(array(array("open" => 700, "open_base" => 1400, "order_id" => 11)), array(db_item("SELECT * FROM orders WHERE id = 11")));', array(
		array(array('open' => 1200, 'open_base' => 2400, 'money_left' => 1200, 'order_id' => 11)),
		array(),
		array(array('open' => 13200, 'open_base' => 26400, 'money_left' => 13000, 'order_id' => 1)),
		array(array('open' => 700, 'open_base' => 1400, 'order_id' => 11)),
	), 'the difference in both currencies, none once the goods are back, a gift card\'s order as before, and an invoice open by less');
}

// The same for what My Invoices, the forecast and the invoice's e-mail ask.
function test_order_short_asked_of_an_exchange_in_the_erp()
{
	order_short_asked_test_check('define("PG_ERP_ENTRY", true); require $pg_dir . "/includes/erp/order_exchange_money.php";
		$asked = erp_exchange_orders_asked(db_items("SELECT * FROM orders WHERE id IN (1, 11, 13)"));
		$out = array($asked, erp_exchange_documents_asked(array(array("open" => 13200, "open_base" => 26400, "order_id" => 11), array("open" => 13200, "open_base" => 26400, "order_id" => 13), array("open" => 50, "order_id" => 1)), $asked),
			erp_exchange_orders_asked(array(array("id" => 11, "paid_at" => 0, "follows_kind" => "exchange", "gift_card_short" => 1200), array("id" => 1, "paid_at" => 5))));', array(
		array('11' => 1200, '13' => 0),
		array(array('open' => 1200, 'open_base' => 2400, 'order_id' => 11), array('open' => 0, 'open_base' => 0, 'order_id' => 13), array('open' => 50, 'order_id' => 1)),
		array(),
	), 'the difference, none once the goods are back, and other orders by their invoice');
}

function test_order_short_asked_where_nothing_records_what_came_back()
{
	order_short_asked_test_check('$known = false; $row = db_item("SELECT * FROM orders WHERE id = 3");
		$out = array(pg_order_short_asked($row), pg_order_short_asked_sql("o"), pg_order_goods_back_sql("1"));
		$known = true; unset($row["id"]); $out[] = pg_order_short_asked($row);', array(1200, 'o.gift_card_short', '', 1200), 'before the returns are there, and a row without its id');
}

// Only the rest is a reason to read the lines.
function test_order_short_asked_reads_no_line_of_a_paid_order()
{
	order_short_asked_test_check('$pdo->exec("DROP TABLE order_items"); $out = array(pg_order_short_asked(array("id" => 5, "gift_card_short" => 0)), pg_order_gift_card_short_waits(array("id" => 1, "status" => "cancelled", "gift_card_short" => 5)));', array(0, false), 'no query');
}

// Payment Received, and any other way to the one that records the rest.
function test_order_short_asked_no_press_records_it()
{
	$paid = pg_test_function_source('pg_order_gift_card_short_paid');

	pg_assert_true(strpos($paid, 'SELECT id, ') !== false, 'the row names its order');
	pg_assert_true(strpos($paid, 'pg_order_short_asked($order) <= 0') < strpos($paid, 'UPDATE orders'), 'refused before anything is written');
	pg_assert_contains('type, id"', pg_test_function_source('pg_order_record_payment'));
}

// "unchanged" would say that the rest had been recorded.
function test_order_short_asked_the_api_records_none()
{
	$steps = 'function lang($text) { return $text; }
		function pg_order_payment_not_arrived($order) { return (int) $order["paid_at"] === 0; }
		' . pg_test_function_source('pg_order_awaiting_payment') . pg_test_function_source('pg_order_record_payment_plan')
		. pg_test_function_source('api_order_payment_awaited') . pg_test_function_source('api_order_payment_decide') . '
		$row = db_item("SELECT * FROM orders WHERE id = 13");
		foreach (array($row, array("paid_at" => 0) + $row) as $order) {
			foreach (array(array("part" => "gift_card_short"), array()) as $params) {
				$answer = api_order_payment_decide($order, $params, "USD");
				$out[] = array($answer["do"], $answer["code"] ?? "", $answer["awaited"]["part"] ?? "");
			}
		}';

	order_short_asked_test_check('function api_order_money_mismatch($params, $amount, $currency) { return null; }' . $steps, array(
		array('refuse', 'not_awaiting_payment', ''),
		array('unchanged', '', ''),
		array('refuse', 'not_awaiting_payment', ''),
		array('record', '', 'payment'),
	), 'the rest, its own payment that is there, and the same while the payment is waited for');
}

// The orders list names the rest as View Order does, and is searched by it.
function test_order_short_asked_the_orders_list_names_an_exchanges_difference()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	$word = pg_order_page_list_payment_word_sql(true, '0', "''", '(1 = 1)', '(1 = 0)', '', '', '', '0', '', "orders.follows_kind = 'exchange'");

	pg_assert_contains("WHEN (1 = 1) THEN CASE WHEN orders.follows_kind = 'exchange' THEN 'difference' ELSE 'short' END", $word);
	pg_assert_contains('orders.follows_kind', pg_test_function_source('pg_order_page_list_source'), 'the row says which it is');
}
