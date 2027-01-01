<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the deposit of a cancelled order (pg_order_cancel_received(),
 * includes/fn/order_part_payment.php): what came in is owed back in full,
 * marked paid or not, before and after its invoice is cancelled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * What the books say of one order of 1,545.00, invoice 100, over an SQLite
 * twin of the tables. Null without pdo_sqlite.
 *
 * @param array $order    orders columns that differ
 * @param array $receipts each: amount, settled (on the order's invoice),
 *                        other (on another invoice), tied, currency, base,
 *                        undone, doc_type; one with 'returned' is a return
 *                        invoice of that amount on the order's, made 'at'
 *                        (absent: after the payment)
 * @param string $sql     '' for what came in, or an expression of the orders row
 * @return int|null|false null: the books name nothing; false: no pdo_sqlite
 */
function _order_cancel_deposit(array $order, array $receipts, $sql = '')
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return false;
	}

	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	// MySQL's own: NULL as soon as one of the two is.
	$db->$define('GREATEST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : max($a, $b); }, 2);
	$db->$define('LEAST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : min($a, $b); }, 2);
	$db->exec('CREATE TABLE orders (id INT, status TEXT, type TEXT, payment_method TEXT, paid_at INT, total INT, refunded_amount INT, gift_card_short INT, erp_on_account INT, erp_invoice_id INT)');
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT, direction TEXT, doc_type TEXT, currency TEXT, exchange_rate REAL, parent_invoice_id INT, status TEXT, grand_total INT, created_at INT)');
	$db->exec('CREATE TABLE erp_settlements (invoice_id INT, account_txn_id INT, amount INT, amount_base INT)');
	$db->exec('CREATE TABLE erp_account_transactions (id INT, doc_type TEXT, doc_id INT)');
	$db->exec('CREATE TABLE erp_cash_transactions (id INT, order_id INT, direction TEXT, doc_type TEXT, doc_id INT, currency TEXT, amount INT, amount_base INT, doc_date TEXT)');
	$db->exec('CREATE TABLE currency_rates (id INT, rate_date TEXT, base_code TEXT, currency_code TEXT, rate REAL)');
	$db->exec("INSERT INTO currency_rates VALUES (1, '2026-12-01', 'USD', 'EUR', 1.20), (2, '2026-12-20', 'USD', 'EUR', 1.15), (3, '2026-12-20', 'GBP', 'EUR', 0.85), (4, '2026-12-20', 'USD', 'JPY', 0.00666667)");

	$db->exec('CREATE TABLE order_refunds (order_id INT, amount_cents INT, refund_type TEXT, notes TEXT)');

	if (isset($order['rest'])) {
		$db->prepare("INSERT INTO order_refunds VALUES (7, 0, 'gift_card_rest_paid', ?)")->execute(array(pg_order_gift_card_rest_note($order['rest'])));
	}

	$order += array('type' => 'web', 'payment_method' => 'Offline Payment', 'paid_at' => 0, 'total' => 154500, 'refunded_amount' => 0, 'gift_card_short' => 0, 'erp_on_account' => 0, 'erp_invoice_id' => 100, 'currency' => 'USD', 'rate' => 1);
	$db->prepare("INSERT INTO orders VALUES (7, 'cancelled', ?, ?, ?, ?, ?, ?, ?, ?)")->execute(array($order['type'], $order['payment_method'], $order['paid_at'], $order['total'], $order['refunded_amount'], $order['gift_card_short'], $order['erp_on_account'], $order['erp_invoice_id']));
	$db->prepare("INSERT INTO erp_invoices VALUES (100, 7, 'sales', 'invoice', ?, ?, 0, 'issued', 154500, 1), (101, 7, 'sales', 'return', 'USD', 1, 0, 'issued', 0, 1), (200, 8, 'sales', 'invoice', 'USD', 1, 0, 'issued', 0, 1)")->execute(array($order['currency'], $order['rate']));

	foreach ($receipts as $n => $r) {
		$id = $n + 1;
		if (isset($r['returned'])) {
			$db->prepare("INSERT INTO erp_invoices VALUES (?, 7, 'sales', 'return', 'USD', 1, 100, ?, ?, ?)")->execute(array(300 + $id, $r['status'] ?? 'issued', $r['returned'], $r['at'] ?? 1765000001));
			continue;
		}
		$r += array('settled' => 0, 'other' => 0, 'tied' => false, 'currency' => 'USD', 'base' => $r['amount'], 'undone' => false, 'doc_type' => 'collection', 'day' => '2026-11-01');
		$db->prepare('INSERT INTO erp_account_transactions VALUES (?, ?, ?)')->execute(array($id, $r['doc_type'], $id));
		if ($r['doc_type'] === 'collection') {
			$db->prepare("INSERT INTO erp_cash_transactions VALUES (?, ?, 'in', 'collection', 0, ?, ?, ?, ?)")->execute(array($id, $r['tied'] ? 7 : 0, $r['currency'], $r['amount'], $r['base'], $r['day']));
		}
		if ($r['undone']) {
			$db->prepare("INSERT INTO erp_cash_transactions VALUES (?, 0, 'out', 'cancel', ?, 'USD', ?, ?, '')")->execute(array(50 + $id, $id, $r['amount'], $r['base']));
		}
		foreach (array(100 => $r['settled'], 200 => $r['other']) as $invoice => $amount) {
			if ($amount) {
				$db->prepare('INSERT INTO erp_settlements VALUES (?, ?, ?, ?)')->execute(array($invoice, $id, $amount, $amount));
			}
		}
	}

	$value = $db->query('SELECT ' . (($sql !== '') ? $sql : pg_order_cancel_received_sql()) . ' FROM orders')->fetchColumn();

	return ($value === null) ? null : intval($value);
}

function test_order_cancel_deposit_is_what_came_in()
{
	$deposit = array('amount' => 46350, 'settled' => 46350);

	if (_order_cancel_deposit(array(), array($deposit)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(46350, _order_cancel_deposit(array(), array($deposit)));
	pg_assert_same(46350, _order_cancel_deposit(array('paid_at' => 1765000000), array($deposit)), 'marked paid: no more than came in');
	pg_assert_same(56350, _order_cancel_deposit(array(), array($deposit, array('amount' => 10000, 'settled' => 10000))), 'every receipt');
	pg_assert_same(null, _order_cancel_deposit(array(), array()), 'nothing came in');
	pg_assert_same(null, _order_cancel_deposit(array(), array(array('amount' => 2000, 'settled' => 2000, 'doc_type' => 'gift_card'))), 'a gift card is not a transfer');
	pg_assert_same(46350, _order_cancel_deposit(array(), array($deposit, array('amount' => 50, 'settled' => 50, 'doc_type' => 'remainder'))), 'what the shop closed never came');
	pg_assert_same(null, _order_cancel_deposit(array('erp_on_account' => 1), array($deposit)), 'on account: the account holds it');
	pg_assert_same(null, _order_cancel_deposit(array('payment_method' => 'Credit/Debit Card'), array($deposit)), 'the payment service has it');
	pg_assert_same(46350, _order_cancel_deposit(array('payment_method' => 'Credit/Debit Card', 'type' => 'local'), array($deposit)), 'a counter sale, whatever it was paid with');
}

// Goods credited on the account before it was paid: the customer paid that much less.
function test_order_cancel_paid_on_account_owes_what_was_paid()
{
	$paid = array('erp_on_account' => 1, 'paid_at' => 1765000000);
	$short = array('amount' => 124500, 'settled' => 124500);
	$back = array('returned' => 30000);

	if (_order_cancel_deposit($paid, array($short, $back)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(124500, _order_cancel_deposit($paid, array($short, $back)), 'credited first, the rest paid');
	pg_assert_same(124500, _order_cancel_deposit($paid, array($short, $back, array('returned' => 20000))), 'what came back after the payment was paid for');
	pg_assert_same(154500, _order_cancel_deposit($paid, array(array('amount' => 154500, 'settled' => 154500), $back)), 'paid in full, credited later');
	pg_assert_same(154500, _order_cancel_deposit($paid, array($short, array('status' => 'cancelled') + $back)), 'a cancelled return invoice credits nothing');
	pg_assert_same(154500, _order_cancel_deposit($paid, array($back)), 'no receipt in the books: its mark decides');
	pg_assert_same(null, _order_cancel_deposit(array('erp_on_account' => 1), array($short, $back)), 'not paid: the account holds it');
	$left = 'GREATEST(0, ' . pg_order_cancel_received_sql() . ' - orders.refunded_amount)';
	$refunded = array('refunded_amount' => 30000) + $paid;
	$earlier = array('at' => 1764900000) + $back;
	pg_assert_same(94500, _order_cancel_deposit($refunded, array($short, $earlier), $left), 'less what was given back');
	pg_assert_same(94500, _order_cancel_deposit($refunded, array($short, $earlier, $back), $left), 'and once the refunded goods have their return invoice');

	// Marked paid with only a part receipted: goods whose money went back had been paid for.
	$part = array('amount' => 10000, 'settled' => 10000);
	pg_assert_same(124500, _order_cancel_deposit($refunded, array($part, $back), $left), 'a refunded return is taken off once');
	pg_assert_same(124500, _order_cancel_deposit($paid, array($part, $back), $left), 'credited without a refund');

	pg_assert_contains('- pg_order_credited_unpaid($order)', pg_test_function_source('pg_return_refund_plan'), 'a return gives back no more either');
}

// The shop pressed Payment Received and wrote no receipt: a credit made before
// that press was not paid for, whoever carried the money.
function test_order_cancel_owes_the_rest_when_no_receipt_names_the_payment()
{
	$paid = array('paid_at' => 1765000000);
	$before = array('returned' => 30000, 'at' => 1764900000);

	if (_order_cancel_deposit($paid, array($before)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(124500, _order_cancel_deposit($paid, array($before)), 'paid at the door');
	pg_assert_same(124500, _order_cancel_deposit(array('erp_on_account' => 1) + $paid, array($before)), 'on account');
	pg_assert_same(124500, _order_cancel_deposit($paid, array($before, array('returned' => 20000))), 'the later credit had been paid for');
	pg_assert_same(null, _order_cancel_deposit($paid, array(array('returned' => 20000))), 'credited after the payment: its mark decides');
	pg_assert_same(null, _order_cancel_deposit($paid, array(array('status' => 'cancelled') + $before)), 'a cancelled return invoice');
	pg_assert_same(null, _order_cancel_deposit(array(), array($before)), 'nothing was paid');
	pg_assert_same(null, _order_cancel_deposit(array('payment_method' => 'Credit/Debit Card') + $paid, array($before)), 'the payment service has the whole');
	pg_assert_same(100000, _order_cancel_deposit($paid, array(array('amount' => 100000, 'settled' => 100000), $before)), 'a receipt says it, as before');
}

// 100.00 EUR charged at 1.20 and paid with 115.00 USD on a day at 1.15 came in
// whole, as the order's ERP card counts it.
function test_order_cancel_deposit_in_another_currency_at_its_days_rate()
{
	$paid = array('amount' => 11500, 'tied' => true, 'day' => '2026-12-24');
	$euro = array('currency' => 'EUR', 'rate' => 1.2, 'total' => 10000);
	$came = pg_order_cancel_received_sql('USD');

	if (_order_cancel_deposit($euro, array($paid), $came) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(10000, _order_cancel_deposit($euro, array($paid), $came));
	pg_assert_same(5000, _order_cancel_deposit($euro, array(array('amount' => 5750) + $paid), $came), 'half of it');
	pg_assert_same(9583, _order_cancel_deposit($euro, array(array('day' => '2026-12-05') + $paid), $came), 'the last rate before its day');
	pg_assert_same(9583, _order_cancel_deposit($euro, array(array('day' => '2026-11-01') + $paid), $came), 'no rate recorded: the invoice\'s');
	pg_assert_same(11500, _order_cancel_deposit(array('rate' => 1) + $euro, array($paid), $came), 'an invoice booked one to one');

	// Yen: whole ones, and a cent cannot name the last of them.
	$yen = array('currency' => 'JPY', 'rate' => 0.0075, 'total' => 330000);
	pg_assert_same(330000, _order_cancel_deposit($yen, array(array('amount' => 2200) + $paid), $came));
	pg_assert_same(116600, _order_cancel_deposit($yen, array(array('amount' => 777) + $paid), $came), '1,165.50 yen');
	pg_assert_same(330200, _order_cancel_deposit(array('total' => 330200) + $yen, array(array('amount' => 2201) + $paid), $came), '3,302 yen are 22.01 dollars, which read as 3,301');
}

// Cancelling the invoice takes the receipt off it and ties it to the order.
function test_order_cancel_deposit_outlives_its_invoice()
{
	$tied = array('amount' => 46350, 'tied' => true);
	$gone = array('erp_invoice_id' => 0);

	if (_order_cancel_deposit($gone, array($tied)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(46350, _order_cancel_deposit($gone, array($tied)));
	pg_assert_same(46350, _order_cancel_deposit(array(), array(array('settled' => 46350) + $tied)), 'tied and still on the invoice: counted once');
	pg_assert_same(36350, _order_cancel_deposit($gone, array(array('other' => 10000) + $tied)), 'less what pays another invoice');
	pg_assert_same(null, _order_cancel_deposit($gone, array(array('undone' => true) + $tied)), 'a receipt taken back');
	pg_assert_same(null, _order_cancel_deposit($gone, array(array('amount' => 46350))), 'a receipt nothing ties to the order');
	pg_assert_same(10000, _order_cancel_deposit(array('currency' => 'EUR', 'rate' => 1.12) + $gone, array(array('amount' => 11200, 'tied' => true))), 'another currency, at the invoice\'s rate');

	// The payment pill and its search: "No payment received" beside a refund that waits was false.
	pg_assert_same(1, _order_cancel_deposit($gone, array($tied), pg_order_part_payment_unmarked_sql(false, true)));
	pg_assert_same(46350, _order_cancel_deposit($gone, array($tied), pg_order_part_payment_received_sql(true)));
	pg_assert_same(46350, _order_cancel_deposit(array('erp_on_account' => 1), array(array('amount' => 46350, 'settled' => 46350)), pg_order_part_payment_received_sql(true)), 'on account: its invoice says it, as before');
}

// The deposit of a cancelled counter sale moved to the sale made in its place
// (dearer cloth), or its receipt cancelled: nothing of it is left to give back.
function test_order_cancel_deposit_moved_to_another_sale_is_not_owed()
{
	$sale = array('type' => 'local', 'payment_method' => '', 'total' => 96343);
	$gone = array('erp_invoice_id' => 0) + $sale;
	$owed = pg_order_cancel_nothing_left_sql();
	$tied = array('amount' => 30000, 'tied' => true);

	if (_order_cancel_deposit($gone, array($tied)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(1, _order_cancel_deposit($gone, array(array('other' => 30000) + $tied), $owed), 'the whole deposit pays another invoice');
	pg_assert_same(1, _order_cancel_deposit($sale, array(array('undone' => true) + $tied), $owed), 'its receipt was cancelled');
	pg_assert_same(0, _order_cancel_deposit($gone, array($tied), $owed), 'still there');
	pg_assert_same(0, _order_cancel_deposit($gone, array(array('other' => 10000) + $tied), $owed), 'a part still there');
	pg_assert_same(0, _order_cancel_deposit(array('paid_at' => 1765000000) + $sale, array(), $owed), 'paid at the till without a receipt');
	pg_assert_same(0, _order_cancel_deposit(array('erp_invoice_id' => 0), array(array('other' => 30000) + $tied), $owed), 'a transfer: its mark and the question before a refund decide');

	pg_assert_contains('pg_order_cancel_nothing_left($order)', pg_test_function_source('pg_order_cancel_refund_owed'), 'the screen');
	pg_assert_contains('pg_order_cancel_nothing_left_sql()', pg_test_function_source('pg_order_cancel_refund_owed_sql'), 'the sums');
}

function test_order_cancel_deposit_is_at_most_what_was_asked()
{
	$least = pg_order_cancel_came_sql();
	$over = array(array('amount' => 170000, 'settled' => 170000));

	if (_order_cancel_deposit(array(), $over, $least) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(154500, _order_cancel_deposit(array(), $over, $least));
	pg_assert_same(164500, _order_cancel_deposit(array('gift_card_short' => 10000), $over, $least), 'the part the gift cards left short is asked too');
	pg_assert_same(null, _order_cancel_deposit(array(), array(), $least), 'no receipt: paid_at decides');

	// A payment made in the gift cards' place is owed back with theirs, so its
	// receipt is no money of the transfer that has not arrived.
	$rest = array(array('amount' => 21653, 'settled' => 21653));
	pg_assert_same(0, _order_cancel_deposit(array('rest' => 21653), $rest, $least), 'the receipt is of that payment alone');
	pg_assert_same(10000, _order_cancel_deposit(array('rest' => 21653), array(array('amount' => 31653, 'settled' => 31653)), $least), 'and a deposit beside it');
	pg_assert_same(154500, _order_cancel_deposit(array('rest' => 21653), array(array('amount' => 176153, 'settled' => 176153)), $least), 'both paid in full');
	pg_assert_same(154500, _order_cancel_deposit(array('rest' => 21653, 'paid_at' => 1765000000), array(array('amount' => 176153, 'settled' => 176153)), $least), 'and the transfer marked');
	pg_assert_contains('$came = pg_order_cancel_received($order)', pg_test_function_source('pg_order_cancel_refund_owed'));
	pg_assert_contains("'COALESCE(GREATEST(0, ' . pg_order_cancel_came_sql()", pg_test_function_source('pg_order_cancel_refund_owed_sql'), 'the sums read the same');
	pg_assert_contains('pg_order_cancel_came_sql()', pg_test_function_source('pg_order_cancel_received'));
}

function test_order_cancel_deposit_plan_leaves_it_to_staff()
{
	$plan = function ($received, $refunded = 0, $paid_at = 0) {
		return pg_order_cancel_payment_plan(154500, $refunded, 'Offline Payment', '', '', true, $paid_at, false, $received);
	};

	pg_assert_same(array('action' => 'manual', 'remaining' => 46350, 'refunded' => 0, 'part' => true), $plan(46350));
	pg_assert_same($plan(46350), $plan(46350, 0, 1765000000), 'marked paid or not');
	pg_assert_same(array('manual', 26350), array($plan(46350, 20000)['action'], $plan(46350, 20000)['remaining']));
	pg_assert_same('none', $plan(46350, 46350)['action'], 'all of it went back');
	pg_assert_same(array('action' => 'manual', 'remaining' => 154500, 'refunded' => 0), $plan(154500), 'all of it came');
	pg_assert_same('none', $plan(null)['action'], 'no receipt: the transfer never came');
	pg_assert_same('manual', $plan(null, 0, 1765000000)['action']);

	pg_assert_same('manual', pg_order_cancel_payment_plan(154500, 0, '', '', '', true, 0, false, 46350)['action'], 'a counter sale names no method');
	pg_assert_same(lang('The payment was NOT refunded automatically. Give the amount back to the customer.'), pg_order_refund_instruction(''));

	pg_assert_contains('pg_order_cancel_received($order)', pg_test_function_source('pg_order_cancel_settle'));
	pg_assert_contains('pg_order_cancel_received($head_order)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'));
}

function test_order_cancel_deposit_box_names_the_amount()
{
	$line = function ($received, $refunded = 0) {
		$effects = pg_order_cancel_effects(array('payment' => pg_order_cancel_payment_plan(154500, $refunded, 'Offline Payment', '', '', true, 0, false, $received),
			'transfer' => true, 'refunded_text' => '$100.00', 'remaining_text' => '$463.50'));

		return ($effects[0]['key'] === 'payment') ? lang($effects[0]['text']) : '';
	};

	pg_assert_same(lang(array('string' => '{var:1} came in for this order and is owed back in full. It will NOT be refunded automatically. Send it back to the customer.', 'vars' => array('$463.50'))), $line(46350));
	pg_assert_contains('$463.50', $line(56350, 10000), 'after a refund: what is left');
	pg_assert_same('', $line(null), 'nothing came in, nothing is said');
}

// The Payment card said "No payment recorded" beside the refund that waits.
function test_order_cancel_deposit_of_a_counter_sale_is_named_on_its_card()
{
	$gone = array('type' => 'local', 'payment_method' => '', 'erp_invoice_id' => 0);
	$tied = array('amount' => 46350, 'tied' => true);
	$listed = str_replace('SELECT * FROM (', 'SELECT SUM(tied.amount) FROM (', substr(pg_order_view_counter_tied_sql(7), 0, -strlen('ORDER BY tied.id')));
	$listed = '(' . str_replace(array('ca.name AS till', 'LEFT JOIN erp_cash_accounts ca ON ca.id = c.cash_account_id', 'c.payment_method AS method'), array("'' AS till", '', "'' AS method"), $listed) . ')';

	if (_order_cancel_deposit($gone, array($tied)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$cases = array(array($tied), array(array('other' => 10000) + $tied), array(array('undone' => true) + $tied), array(array('amount' => 46350)));
	foreach (array(46350, 36350, null, null) as $n => $expected) {
		pg_assert_same($expected, _order_cancel_deposit($gone, $cases[$n], $listed), 'the rows of case ' . $n);
		pg_assert_same($expected, _order_cancel_deposit($gone, $cases[$n]), 'what is owed back agrees in case ' . $n);
	}

	$card = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(array('id' => 9, 'method' => 'cash', 'till' => '', 'amount' => 46350)), 'total' => 154500, 'cancelled' => true));
	pg_assert_same('Paid at the counter', $card['title']['string']);
	foreach (array('/view_order.php', '/print_order.php') as $file) {
		// A sale that stands reads them too, once its invoice is cancelled.
		pg_assert_true(preg_match('/pg_order_view_counter_receipts\(\$\w+, \$id\);/', (string) file_get_contents(PG_FUNCTIONS_DIR . $file)) === 1, $file);
	}
}

/**
 * View Order's card, the orders list and a return's refund, asked about one
 * counter sale of 1,545.00 that stands, three pieces of 515.00.
 */
function test_order_cancel_deposit_three_screens_read_a_standing_counter_sale_alike()
{
	$tied = array('amount' => 46350, 'tied' => true);
	$gone = array('erp_invoice_id' => 0);
	$euro = array('currency' => 'EUR', 'rate' => 1.12) + $gone;
	// order, receipts, came in, the pill, given back for one piece and for all
	$cases = array(
		'all came in' => array($gone, array(array('amount' => 154500) + $tied), 154500, null, 154500, 154500),
		'a part came in' => array($gone, array($tied), 46350, 'Partially paid', 0, 46350),
		'more than the kept goods came in' => array($gone, array(array('amount' => 120000) + $tied), 120000, 'Partially paid', 17000, 120000),
		'nothing came in' => array($gone, array(), 0, 'Unpaid', 0, 0),
		'a receipt taken back' => array($gone, array(array('undone' => true) + $tied), 0, 'Unpaid', 0, 0),
		'part of it pays another invoice' => array($gone, array(array('other' => 10000) + $tied), 36350, 'Partially paid', 0, 36350),
		'invoiced again, the receipt moved there: once' => array(array(), array(array('settled' => 46350) + $tied), 46350, 'Partially paid', 0, 46350),
		'invoiced again, the receipt not put on it' => array(array(), array($tied), 0, 'Unpaid', 0, 0),
		'a receipt in another currency' => array($euro, array(array('amount' => 11200, 'tied' => true)), 10000, 'Partially paid', 0, 10000),
	);
	$card = str_replace('SELECT * FROM (', 'SELECT SUM(tied.amount) FROM (', substr(pg_order_view_counter_tied_sql(7), 0, -strlen('ORDER BY tied.id')));
	$card = '(' . str_replace(array('ca.name AS till', 'LEFT JOIN erp_cash_accounts ca ON ca.id = c.cash_account_id', 'c.payment_method AS method'), array("'' AS till", '', "'' AS method"), $card) . ')';

	if (_order_cancel_deposit($gone, array($tied)) === false) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	foreach ($cases as $name => $case) {
		$order = array('type' => 'local', 'payment_method' => '') + $case[0];
		pg_assert_same($case[2], _order_cancel_deposit($order, $case[1], pg_counter_sale_received_sql(true)), 'the list and the return: ' . $name);

		// While an invoice stands the card lists the receipts on it instead.
		if (isset($order['erp_invoice_id'])) {
			pg_assert_same($case[2], (int) _order_cancel_deposit($order, $case[1], $card), 'the card: ' . $name);
			pg_assert_same($case[2], (int) _order_cancel_deposit($order, $case[1]), 'the refund: ' . $name);
		}

		$pill = pg_counter_sale_payment_pill($case[2], 154500, 'complete');
		pg_assert_same(($case[3] === null) ? null : lang($case[3]), $pill[0] ?? null, 'the pill: ' . $name);

		$waits = erp_auto_receipt_waits_again(array('type' => 'local', 'total' => 154500), $case[2]);
		pg_assert_same($case[3] !== null, $waits, 'the ERP card warns only while the pill does: ' . $name);

		if ($case[2] < 154500) {
			$sale = array('total' => 154500, 'refunded_amount' => 0, 'gift_card_short' => 0);
			$money = array('received' => $case[2], 'closed' => 0, 'returned' => 0, 'gift_card' => 0, 'gift_card_owed' => 0);
			pg_assert_same($case[4], pg_return_refund_most($sale, $money, 51500)['remaining'], 'one piece back: ' . $name);
			pg_assert_same($case[5], pg_return_refund_most($sale, $money, 154500)['remaining'], 'all back: ' . $name);
		}
	}
}

// Its Payment Received taken back, a web order waits whatever its receipt says.
function test_order_cancel_deposit_erp_card_warning_of_a_web_order_stays()
{
	pg_assert_same(true, erp_auto_receipt_waits_again(array('type' => 'web', 'total' => 154500), 154500));
	pg_assert_same(true, erp_auto_receipt_waits_again(array('total' => 154500), 154500));
	pg_assert_same(true, erp_auto_receipt_waits_again(array('type' => 'local', 'total' => 154500), null), 'the money is not known');
	pg_assert_contains('erp_auto_receipt_waits_again($order', pg_test_function_source('erp_auto_receipt_card_note'));
}

function test_order_cancel_deposit_bulk_cancel_names_the_till()
{
	$entry = function ($id, $method) {
		return array('order' => array('id' => $id, 'order_number' => (string) $id, 'payment_method' => $method, 'total' => 154500, 'refunded_amount' => 0, 'paid_at' => 1765000000, 'gift_card_owed' => 0), 'refund_status' => 'manual_required', 'payment_by_hand' => true);
	};
	$groups = pg_order_bulk_cancel_refunds(array($entry(1, 'Offline Payment'), $entry(2, ''), $entry(3, 'Credit/Debit Card'), $entry(4, '')));

	pg_assert_same(array(array('1'), array('2', '4'), array('3')), array($groups['transfer'], $groups['counter'], $groups['provider']));
}
