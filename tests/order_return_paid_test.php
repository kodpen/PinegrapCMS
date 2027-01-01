<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a return paid of its exchange order (includes/fn/
 * order_return_paid.php): how much of an order was asked in money, what the
 * first order has given away, when the return is free again, and what the
 * affiliate earns (includes/fn/return_exchange_press.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');
require_once(__DIR__ . '/helpers/php_run.php');

// First order 5 (100.00 and its tax of 8.25). Order 6 was made in exchange
// for its return 1: 119.08, of which the return paid 108.25 and 10.83 is due.
function order_return_paid_test_run($steps)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, total INTEGER, refunded_amount INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '', order_date INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER, exchange_order_id INTEGER, refund_amount INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_return_items (id INTEGER, return_id INTEGER)");
$pdo->exec("CREATE TABLE order_return_item_parts (return_item_id INTEGER, kept_amount INTEGER)");
$pdo->exec("CREATE TABLE commissions (order_id INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE products (id INTEGER, commissionable INTEGER, commission_rate_limit TEXT, selection_type TEXT)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, quantity INTEGER, price INTEGER, tax_total INTEGER)");
$pdo->exec("INSERT INTO products VALUES (70, 1, '0', 'quantity'), (72, 1, '0', 'quantity')");
$pdo->exec("INSERT INTO orders (id, status, total) VALUES (5, 'complete', 10825)");
$pdo->exec("INSERT INTO orders VALUES (6, 'complete', 11908, 0, 1083, 10825, 5, 'exchange', 100)");
$pdo->exec("INSERT INTO order_returns (id, exchange_order_id) VALUES (1, 6)");
$pdo->exec("INSERT INTO order_items VALUES (50, 5, 70, 1, 10000, 825), (60, 6, 72, 1, 11000, 908)");
$ready = true;
function sqlite_sql($sql) { return str_replace(array('GREATEST(', 'LEAST(', ' AS SIGNED)'), array('MAX(', 'MIN(', ' AS INTEGER)'), $sql); }
function db_items($sql) { return array_map(function ($row) { return array_map('strval', $row); }, $GLOBALS['pdo']->query(sqlite_sql($sql))->fetchAll(PDO::FETCH_ASSOC)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function db($sql) { $GLOBALS['pdo']->exec(sqlite_sql($sql)); }
function pg_schema_has($table, $column = '') { return $GLOBALS['ready']; }
// A test that needs the kept parts of a return brings its own stand-in.
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');", '', file_get_contents($pg_dir . '/includes/fn/order_return_paid.php')));
$order = function ($id) { return db_item('SELECT * FROM orders WHERE id = ' . (int) $id); };
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function order_return_paid_test_check($steps, $expected, $label)
{
	$run = extension_loaded('pdo_sqlite') ? order_return_paid_test_run($steps) : null;

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_order_return_paid_only_the_difference_was_asked_in_money()
{
	order_return_paid_test_check('
		$sql = function ($id) { return (int) db_value("SELECT " . pg_order_money_asked_sql() . " FROM orders WHERE id = " . $id); };
		$out = array(pg_order_money_asked($order(5)), pg_order_money_asked($order(6)), $sql(5), $sql(6));
		db("UPDATE orders SET gift_card_short = 0 WHERE id = 6");
		array_push($out, pg_order_money_asked($order(6)), pg_order_money_asked(array("id" => 6, "total" => 11908)), $sql(6), pg_order_return_paid($order(6)), pg_order_return_paid($order(5)));',
		array(10825, 0, 10825, 0, 1083, 1083, 1083, 10825, 0),
		'nothing while the difference is due, the difference once it is paid; a row without the columns is read');
}

function test_order_return_paid_first_order_gave_it_away_until_the_cancel()
{
	order_return_paid_test_check('
		$out = array(pg_order_exchanged_away($order(5)), pg_order_return_paid_now(6), pg_order_return_paid_freed(6, 100));
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		array_push($out, pg_order_exchanged_away($order(5)), pg_order_return_paid_now(6), pg_order_return_paid_freed(6, 100));
		db("UPDATE orders SET status = \'incomplete\' WHERE id = 6");
		$out[] = pg_order_exchanged_away($order(5));',
		array(10825, 10825, false, 0, 0, true, 0),
		'a cancelled exchange order and one half written hold nothing');
}

// The 108.25 the exchange order had are the return's again, and no other
// refund of the order takes them off its suggestion.
function test_order_return_paid_freed_return_keeps_its_worth()
{
	order_return_paid_test_check('
		function pg_return_exchange_freed($return) { return pg_order_return_paid_freed((int) $return["exchange_order_id"], (int) $return["refunded_at"]); }
		$return = array("id" => 1, "exchange_order_id" => 6, "refunded_at" => 100);
		$out = array(pg_order_return_freed_worth($return));
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		$out[] = pg_order_return_freed_worth($return);
		db("UPDATE orders SET status = \'complete\', order_date = 200 WHERE id = 6");
		$out[] = pg_order_return_freed_worth($return);',
		array(null, 10825, null),
		'nothing while the exchange order stands, or one made in its place does');
}

function test_order_return_paid_what_was_given_back_of_it_stays_taken()
{
	// The difference was paid; 20.00 went back before the cancel: 10.83 of
	// them came in money, 9.17 are the return's.
	order_return_paid_test_check('
		db("UPDATE orders SET gift_card_short = 0, refunded_amount = 2000, status = \'cancelled\' WHERE id = 6");
		$out = array(pg_order_return_paid_now(6));
		db("UPDATE orders SET refunded_amount = 1083 WHERE id = 6");
		$out[] = pg_order_return_paid_now(6);',
		array(917, 0),
		'no part of the return is given twice');
}

/**
 * Order 6's goods came back and paid order 7. Cancelling 6 frees return 1 only
 * for what 7 does not hold of the same money.
 */
function test_order_return_paid_goods_exchanged_again_hold_the_first_return()
{
	order_return_paid_test_check('
		db("UPDATE orders SET gift_card_short = 0 WHERE id = 6");
		db("INSERT INTO orders VALUES (7, \'complete\', 13000, 0, 1092, 11908, 6, \'exchange\', 200)");
		db("INSERT INTO order_returns (id, exchange_order_id) VALUES (2, 7)");
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		$out = array(pg_order_return_paid_now(6), pg_order_exchanged_away($order(5)), pg_order_freed_return(6));
		db("UPDATE orders SET return_paid = 5000 WHERE id = 7");
		array_push($out, pg_order_return_paid_now(6), pg_order_freed_return(6));
		db("UPDATE orders SET return_paid = 11908, status = \'cancelled\' WHERE id = 7");
		array_push($out, pg_order_return_paid_now(6), pg_order_freed_return(6), pg_order_freed_return(7));
		db("INSERT INTO orders VALUES (8, \'complete\', 13000, 0, 0, 13000, 7, \'exchange\', 300)");
		array_push($out, pg_order_return_paid_now(7), pg_order_return_paid_now(6), pg_order_freed_return(7));',
		array(10825, 10825, 0, 3917, 1, 0, 1, 2, 11908, 10825, 0),
		'one return is worth its money once, however long the chain of exchanges is');
}

/**
 * A return worth nothing holds nothing, and its goods can be exchanged again.
 */
function test_order_return_paid_a_return_without_worth_is_free_after_the_cancel()
{
	order_return_paid_test_check('
		db("UPDATE orders SET return_paid = 0, total = 0, gift_card_short = 0 WHERE id = 6");
		$out = array(pg_order_freed_return(6));
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		$out[] = pg_order_freed_return(6);',
		array(0, 1),
		'the note on the cancelled order still names it');
}

function test_order_return_paid_a_later_order_frees_the_refund_before_it()
{
	order_return_paid_test_check('
		$out = array(pg_order_return_paid_freed(6, 50), pg_order_return_paid_freed(6, 100), pg_order_return_paid_freed(6, 200), pg_order_return_paid_freed(5, 0));',
		array(true, false, false, false),
		'the refund of a return is of the exchange order that stood on that day');
}

function test_order_return_paid_a_spent_return_holds_the_cancelled_order_back()
{
	order_return_paid_test_check('
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		$out = array(pg_order_return_paid_spent(6), pg_order_return_paid_spent(5));
		db("UPDATE order_returns SET exchange_order_id = 0");
		$out[] = pg_order_return_paid_spent(6);
		$ready = false;
		$out[] = pg_order_return_paid_spent(6);',
		array(false, false, true, false),
		'refunded or exchanged again meanwhile');
}

function test_order_return_paid_is_written_once()
{
	order_return_paid_test_check('
		db("INSERT INTO orders VALUES (7, \'incomplete\', 9743, 0, 0, 0, 5, \'exchange\', 0), (8, \'incomplete\', 9743, 0, 0, 0, 5, \'resend\', 0)");
		$out = array(pg_order_return_paid_write(7, 9743), pg_order_return_paid_write(7, 5000), pg_order_return_paid($order(7)),
			pg_order_return_paid_write(6, 1), pg_order_return_paid($order(6)), pg_order_return_paid_write(8, 500), pg_order_return_paid_write(0, 500));',
		array(true, false, 9743, false, 10825, false, false),
		'on an exchange order being made, never again and on no other');
}

function test_order_return_paid_before_the_column_every_order_is_as_it_was()
{
	order_return_paid_test_check('
		$ready = false;
		$out = array(pg_order_money_asked(array("id" => 5, "total" => 10825)), pg_order_money_asked_sql(), pg_order_exchanged_away($order(5)), pg_order_return_paid_now(6), pg_order_return_paid_write(6, 1));',
		array(10825, 'orders.total', 0, 0, false),
		'nothing asks for a column that is not there');
}

function test_order_money_kept_takes_the_payment_before_the_cards()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

	pg_assert_same(array(5000, 2000), pg_order_money_kept(5000, 2000, 0));
	pg_assert_same(array(1000, 2000), pg_order_money_kept(5000, 2000, 4000));
	pg_assert_same(array(0, 1000), pg_order_money_kept(5000, 2000, 6000));
	pg_assert_same(array(0, 0), pg_order_money_kept(5000, 2000, 9000));

	$plan = array('remaining' => 5000, 'action' => 'void');
	pg_assert_same($plan, pg_order_cancel_plan_kept($plan, 0));
	pg_assert_same(array('remaining' => 1000, 'action' => 'manual'), pg_order_cancel_plan_kept($plan, 4000), 'a void would give back the whole payment');
	pg_assert_same(array('remaining' => 0, 'action' => 'none'), pg_order_cancel_plan_kept($plan, 5000));
}

function test_order_short_reason_tells_the_card_from_the_exchange()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

	$exchange = array('follows_kind' => 'exchange', 'gift_card_short' => '1083');

	pg_assert_same(array('gift_card', 'exchange'), array(pg_order_short_reason(array()), pg_order_short_reason($exchange)));
	pg_assert_same(500, pg_order_short_beside_total(array('gift_card_short' => '500')), 'the cards\' part stands beside the total');
	pg_assert_same(0, pg_order_short_beside_total($exchange), 'the difference is inside it');
}

// 100.00 sold with 10 %, exchanged for a variant of 110.00.
function order_return_paid_test_commission($steps)
{
	return '
		define("AFFILIATE_PROGRAM", true);
		function pg_order_affiliate_rate($code, $buyer) { return ($code === "ADA") ? 10 : null; }
		' . pg_test_function_source('pg_line_amount_without_tax') . '
		' . pg_test_function_source('pg_order_commission_rate') . '
		' . pg_test_function_source('pg_order_commission_amount') . '
		' . pg_test_function_source('pg_order_commission') . '
		' . pg_test_function_source('pg_return_exchange_commission') . '
		' . pg_test_function_source('pg_return_exchange_commission_lines') . '
		db("INSERT INTO commissions VALUES (5, \'pending\')");
		$first = array("order" => array("id" => 5, "affiliate_code" => "ADA", "user_id" => 0, "contact_id" => 0, "billing_email_address" => "", "discount" => 0, "subtotal" => 10000, "gift_card_discount" => 0, "total" => 10825, "surcharge" => 0));
		$sums = array("discount" => 0, "subtotal" => 11000, "total" => 11908);
		$earned = function ($worth, $left, $code = "ADA") use ($first, $sums) {
			$first["order"]["affiliate_code"] = $code;
			$got = pg_return_exchange_commission(6, $first, array("return_id" => 0, "worth" => $worth, "plan" => array("credit_remaining" => $left), "lines" => array(array("id" => 50, "quantity" => 1))), $sums);
			return array($got["affiliate_code"], $got["commission"], $got["taken_back"]);
		};
		' . $steps;
}

function test_return_exchange_affiliate_ends_with_the_new_goods_commission()
{
	order_return_paid_test_check(order_return_paid_test_commission('
		$out = array($earned(10825, 10825), $earned(10825, 21650));
		db("UPDATE commissions SET status = \'paid\'");
		$out[] = $earned(10825, 10825);
		db("UPDATE commissions SET status = \'ineligible\'");
		$out[] = $earned(10825, 21650);
		$out[] = $earned(10825, 10825, "");
		$out[] = $earned(10825, 10825, "FRIEND");'),
		array(
			array('ADA', 1100, true),
			array('ADA', 100, false),
			array('ADA', 100, true),
			array('ADA', 1100, false),
			array('', 0, true),
			array('', 0, true),
		),
		'11.00 with the first 10.00 taken back; 1.00 beside a 10.00 that stands or was paid out; 11.00 again where it was taken back before; nobody without an affiliate');
}

/**
 * Two lines of 100.00 with 10 %, one exchanged: the first order keeps its
 * 20.00, the exchange order earns the difference alone and never less than 0.
 */
function test_return_exchange_affiliate_of_two_lines_earns_the_difference()
{
	order_return_paid_test_check(order_return_paid_test_commission('
		$two = $first;
		$two["order"]["subtotal"] = 20000;
		$two["order"]["total"] = 21650;
		$read = array("return_id" => 0, "worth" => 10825, "plan" => array("credit_remaining" => 21650), "lines" => array(array("id" => 50, "quantity" => 1)));
		$out = array(pg_return_exchange_commission(6, $two, $read, $sums)["commission"]);
		db("UPDATE order_items SET price = 9000, tax_total = 743 WHERE order_id = 6");
		$cheaper = pg_return_exchange_commission(6, $two, $read, array("discount" => 0, "subtotal" => 9000, "total" => 9743));
		$out[] = $cheaper["commission"];
		$out[] = $cheaper["taken_back"];'),
		array(100, 0, false),
		'20.00 and 1.00 are 21.00; for something cheaper the 20.00 stays, as after a refund in part');
}

/**
 * An exchange order that is cancelled, or whose lines came back, gives up its
 * own commission; the first order's stays as it was.
 */
function test_return_exchange_order_undone_gives_up_its_own_commission_alone()
{
	order_return_paid_test_check('
		$pdo->exec("DROP TABLE commissions");
		$pdo->exec("CREATE TABLE commissions (order_id INTEGER, amount INTEGER, status TEXT, status_before_cancel TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)");
		$pdo->exec("CREATE TABLE recurring_commission_profiles (order_id INTEGER, enabled INTEGER, disabled_by_cancel INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)");
		$pdo->exec("INSERT INTO commissions (order_id, amount, status) VALUES (5, 2000, \'pending\'), (6, 100, \'payable\')");
		' . str_replace(array('mysqli_affected_rows(db::$con)', 'UNIX_TIMESTAMP()'), array('1', '100'), pg_test_function_source('pg_order_cancel_commissions')) . '
		pg_order_cancel_commissions(6, 7);
		$out = db_items("SELECT order_id, amount, status FROM commissions ORDER BY order_id");',
		array(
			array('order_id' => '5', 'amount' => '2000', 'status' => 'pending'),
			array('order_id' => '6', 'amount' => '100', 'status' => 'ineligible'),
		),
		'the cancellation and the return in full share this function');

	// The return pays as much of the money as the buyer did: with both given
	// back by hand the order counts as returned in full.
	$plan = array('remaining' => 11908, 'gift_card_owed' => 0, 'payment_waiting' => false);
	pg_assert_same(true, pg_return_refund_completes_order($plan, pg_return_refund_split('manual', 11908, 11908, 0)));
	pg_assert_same(false, pg_return_refund_completes_order($plan, pg_return_refund_split('manual', 1083, 11908, 0)), 'the difference alone is not all of it');
}

/**
 * A kept part of the returned set came back after the exchange order was
 * cancelled and was refunded: restored, the order would take it once more.
 */
function test_order_return_paid_a_refunded_part_holds_the_cancelled_order_back()
{
	order_return_paid_test_check('
		db("UPDATE orders SET status = \'cancelled\' WHERE id = 6");
		db("INSERT INTO order_return_items VALUES (3, 1)");
		db("INSERT INTO order_return_item_parts VALUES (3, 1760)");
		function pg_return_kept_of_exchange($return_id) { return $GLOBALS["sets"]; }
		$sets = array("changed" => array(), "worth" => 10825, "later" => 0);
		$out = array(pg_order_return_paid_spent(6));
		$sets["later"] = 1760;
		$out[] = pg_order_return_paid_spent(6);
		db("UPDATE orders SET return_paid = 9065 WHERE id = 6");
		$out[] = pg_order_return_paid_spent(6);',
		array(false, true, false),
		'not when the order had left that part out from the start');
}
