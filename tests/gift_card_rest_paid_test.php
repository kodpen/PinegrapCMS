<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer pays afterwards for the part an order's gift
 * cards left short: Payment Received keeps the amount in an order_refunds
 * record row, and a cancellation, a return and Restore Order count it once,
 * never as money a payment service could give back.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php';

// An order of 480.70: 240.42 by card, 240.28 asked of a gift card that gave
// 23.75, so 216.53 waits. The stories run the functions of ecommerce.php on
// SQLite; $steps is the code of one, and what it returns is the answer.
function gift_card_rest_story($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$steps = ' . var_export($steps, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/function_text.php';
$pdo = pg_test_sqlite(array('GREATEST' => 'max', 'LEAST' => 'min', 'NOW' => function () { return '2027-01-01 12:00:00'; }));
$changed = 0;
$said = array();
class db { public static $con = null; }
function rest_run($sql, $with = array()) { $done = $GLOBALS['pdo']->prepare($sql); $done->execute($with); $GLOBALS['changed'] = $done->rowCount(); return $done; }
function rest_affected() { return $GLOBALS['changed']; }
function db($sql) { rest_run($sql); return true; }
function db_q($sql, $with = array()) { rest_run($sql, $with); return true; }
function db_value($sql) { return rest_run($sql)->fetchColumn(); }
function db_item($sql) { return rest_run($sql)->fetch(PDO::FETCH_ASSOC) ?: null; }
function pg_schema_has($table, $column = '') { return in_array($table, array('orders', 'order_refunds'), true) && !in_array($column, array('charged_currency', 'return_paid'), true); }
function pg_order_charged_ready() { return false; }
function pg_order_touch_sql() { return 'id = id'; }
function pg_order_short_waited($order) { return (int) $order['gift_card_short']; }
function pg_order_short_text($order, $text, $amount = null) { return $text . ' ' . $amount; }
function log_activity($text) { $GLOBALS['said'][] = $text; }
function output_error($text) { throw new RuntimeException($text); }
function pg_order_gift_card_short_paid_runs_steps($order) { return false; }
function pg_order_cancel_received($order) { return null; }
function pg_order_cancel_nothing_left($order) { return false; }
function pg_order_card_uncharged($order) { return false; }
function pg_order_payment_may_pend($method, $id) { return false; }
function pg_order_money_asked($order) { return (int) $order['total']; }
function pg_order_exchanged_away($order) { return 0; }
function pg_order_money_kept($payment, $cards, $away) { return array($payment, $cards); }
function pg_credit_refund_cancel_owed($order, $owed) { return $owed + array('sent' => 0); }
$code = '';
foreach (array(
	'includes/fn/ecommerce.php' => array('pg_order_gift_card_short_ready', 'pg_order_gift_card_short_paid', 'pg_order_gift_card_rest_note', 'pg_order_gift_card_rest_sql', 'pg_order_gift_card_rest',
		'pg_order_gift_card_came_sql', 'pg_order_gift_card_redeemed_sql', 'pg_order_gift_card_owed_sql', 'pg_order_gift_card_owed', 'pg_order_cancel_refund_owed', 'pg_order_refunded_in_full'),
	'includes/fn/order_return_paid.php' => array('pg_order_short_reason'),
	'includes/fn/store_credit_refunds.php' => array('pg_credit_refund_cancel_rows'),
	'includes/fn/returns.php' => array('pg_return_refund_split', 'pg_return_refund_completes_order'),
	'includes/fn/order_refund_state.php' => array('pg_order_refund_state', 'pg_order_refund_cards_gave', 'pg_order_refund_cards_select_sql'),
) as $file => $names) {
	foreach ($names as $name) {
		$there = pg_test_functions_of_file($file);
		$code .= ($there[$name] ?? '') . "\n";
	}
}
eval(strtr(preg_replace('/^\s*require_once.*$/m', '', $code), array('mysqli_affected_rows(db::$con)' => 'rest_affected()')));
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, status TEXT, total INT, paid_at INT, gift_card_short INT, gift_card_discount INT, follows_kind TEXT, refunded_amount INT, refund_status TEXT, payment_method TEXT, transaction_id TEXT)");
$pdo->exec("CREATE TABLE applied_gift_cards (order_id INT, amount INT)");
$pdo->exec("CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, amount_cents INT, refund_type TEXT, notes TEXT, created_at TEXT)");
$pdo->exec("INSERT INTO orders VALUES (9, '1009', 'complete', 24042, 1790000000, 21653, 24028, '', 0, '', 'Credit/Debit Card', 'ch_1')");
$pdo->exec("INSERT INTO applied_gift_cards VALUES (9, 2375), (10, 7700)");
function order() { return db_item('SELECT orders.*, ' . pg_order_refund_cards_select_sql() . ' FROM orders WHERE id = 9'); }
function owed() { $order = order(); unset($order['gift_card_owed']); return pg_order_cancel_refund_owed($order); }
function rows() { return rest_run('SELECT CAST(amount_cents AS TEXT), refund_type, notes FROM order_refunds ORDER BY id')->fetchAll(PDO::FETCH_NUM); }
function give($amount, $payment) { foreach (pg_credit_refund_cancel_rows($amount, $payment) as $row) { db_q("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes) VALUES (9, ?, ?, 'Store credit #4')", $row); } db('UPDATE orders SET refunded_amount = refunded_amount + ' . (int) $payment); }
echo json_encode(eval($steps));
PHP
	);
}

// Cancelled, the order owes the whole 480.70: the card payment, what the gift
// card gave and what the customer paid in its place.
function test_gift_card_rest_paid_is_owed_by_a_cancellation()
{
	$told = gift_card_rest_story('$before = owed(); $paid = pg_order_gift_card_short_paid(9); db("UPDATE orders SET status = \'cancelled\'"); return array($before, $paid, owed(), rows(), db_value("SELECT total FROM orders"));');

	if ($told === null) {
		return;
	}

	pg_assert_same(array('payment' => 24042, 'gift_card' => 2375, 'total' => 26417), $told[0], 'not paid yet: not owed');
	pg_assert_same(21653, $told[1], 'the payment is recorded');
	pg_assert_same(array('payment' => 24042, 'gift_card' => 24028, 'total' => 48070), $told[2], 'all of it is owed');
	pg_assert_same(array(array('0', 'gift_card_rest_paid', 'Gift card rest paid: 21653')), $told[3], 'a record row with no money of its own');
	pg_assert_same(24042, (int) $told[4], 'the total stays what the payment service took');
}

// A second click changes no order row, so it writes no second record.
function test_gift_card_rest_paid_is_written_once()
{
	$told = gift_card_rest_story('$first = pg_order_gift_card_short_paid(9); return array($first, pg_order_gift_card_short_paid(9), count(rows()), pg_order_gift_card_owed(9), $said);');

	if ($told !== null) {
		pg_assert_same(array(21653, 0, 1, 24028, array('log 21653')), $told);
	}
}

// The rest of an exchange is inside the order's total and is counted there.
function test_gift_card_rest_paid_not_of_an_exchange()
{
	$told = gift_card_rest_story('db("UPDATE orders SET follows_kind = \'exchange\'"); return array(pg_order_gift_card_short_paid(9), rows(), pg_order_gift_card_owed(9));');

	if ($told !== null) {
		pg_assert_same(array(21653, array(), 2375), $told);
	}
}

// A return gives a part back; the payment service stops at what it took, and
// what the return gave is not owed again by the cancellation after it.
function test_gift_card_rest_paid_goes_back_with_a_return()
{
	$told = gift_card_rest_story('pg_order_gift_card_short_paid(9); $owed = pg_order_gift_card_owed(9);
		$out = array(pg_return_refund_split("driver", 24043, 24042, $owed), pg_return_refund_split("driver", 24042, 24042, $owed), pg_return_refund_split("credit", 48071, 24042, $owed), pg_return_refund_split("credit", 30000, 24042, $owed), pg_return_refund_split("manual", 48070, 24042, $owed));
		give(30000, 24042);
		return array_merge($out, array(owed(), pg_order_refund_state(order())));');

	if ($told === null) {
		return;
	}

	pg_assert_same(null, $told[0], 'the service gives back no more than it took');
	pg_assert_same(array('payment' => 24042, 'gift_card' => 0), $told[1]);
	pg_assert_same(null, $told[2], 'store credit stops at all that was paid');
	pg_assert_same(array('payment' => 24042, 'gift_card' => 5958), $told[3], 'a part');
	pg_assert_same(array('payment' => 24042, 'gift_card' => 24028), $told[4], 'the whole');
	pg_assert_same(array('payment' => 0, 'gift_card' => 18070, 'total' => 18070), $told[5], 'the rest alone is left');
	pg_assert_same('partly', $told[6]);
}

// Given as store credit, restored and cancelled again: the record stays, and
// nothing is owed a second time.
function test_gift_card_rest_paid_not_owed_twice()
{
	$told = gift_card_rest_story('pg_order_gift_card_short_paid(9); db("UPDATE orders SET status = \'cancelled\'"); $open = pg_order_refunded_in_full(order()); $none = pg_order_refund_state(order());
		give(48070, 24042); $closed = pg_order_refunded_in_full(order()); db("UPDATE orders SET status = \'complete\'"); $again = pg_order_gift_card_short_paid(9);
		return array($none, $open, $closed, $again, owed()["total"], pg_order_refund_state(order()), count(rows()));');

	if ($told !== null) {
		pg_assert_same(array('', false, true, 0, 0, 'refunded', 3), $told);
	}
}

// The cancel's texts name the cards for what they gave and the payment apart;
// what went back came off the payment first, as the site log names the cards.
function test_gift_card_rest_paid_has_its_own_part()
{
	$card = array(array('amount' => 2375, 'givex' => 0, 'card_id' => 3));
	$parts = pg_order_cancel_parts(array('payment' => 24042, 'gift_card' => 24028), $card, 0, '2027-01-01', 1798800000, 21653);
	pg_assert_same(array(2375, 2375, 21653, 0), array($parts['gift_card'], $parts['cards'], $parts['rest'], $parts['refunded']));

	$money = function ($cents) { return number_format($cents / 100, 2); };
	pg_assert_same(2, count(pg_order_cancel_parts_lines($parts, $money, true)));
	pg_assert_same(array('216.53'), pg_order_cancel_parts_lines($parts, $money, false)[1]['vars']);
	pg_assert_contains('216.53', pg_order_cancel_parts_mail_html($parts, $money));

	$parts = pg_order_cancel_parts(array('payment' => 0, 'gift_card' => 18070), $card, 24042, '2027-01-01', 1798800000, 21653);
	pg_assert_same(array(2375, 15695, 30000), array($parts['cards'], $parts['rest'], $parts['refunded']));

	// No card gave anything: the customer paid all that was asked of them.
	$parts = pg_order_cancel_parts(array('payment' => 0, 'gift_card' => 500), array(), 0, '2027-01-01', 1798800000, 500);
	pg_assert_same(array(0, 500), array($parts['cards'], $parts['rest']));
	pg_assert_same(1, count(pg_order_cancel_parts_lines($parts, $money, true)));
	pg_assert_true(pg_order_cancel_cards_text($parts) !== '', 'the customer is told too');
}

// The record is no refund: what asks whether an order has one leaves it out,
// and an erased person's order keeps the amount.
function test_gift_card_rest_paid_is_no_refund()
{
	$left_out = "refund_type NOT IN ('points', 'gift_card_rest_paid')";
	pg_assert_contains($left_out, file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_status.php'));
	pg_assert_contains($left_out, file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_changes.php'));
	pg_assert_contains("'where' => \"(refund_type <> 'gift_card_rest_paid')\"", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'));
	pg_assert_true(strlen('gift_card_rest_paid') <= 20, 'the column holds 20 characters');
}
