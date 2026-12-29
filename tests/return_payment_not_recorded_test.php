<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund date of a return whose order's payment is not recorded
 * (includes/fn/return_payment.php): recorded means what View Order's pill
 * says, staff read what is to be done, the customer is shown no date and the
 * API says it beside the date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function return_payment_order(array $changes = array())
{
	return $changes + array('status' => 'complete', 'type' => 'online', 'total' => '6000', 'gift_card_discount' => '0', 'gift_card_short' => '0',
		'refunded_amount' => '0', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'order_date' => (string) time(), 'paid_at' => '0', 'erp_on_account' => '0');
}

function test_return_payment_state_of_each_payment()
{
	$cases = array(
		'a transfer or cash on delivery not arrived' => array('none', array()),
		'the same, recorded' => array('', array('paid_at' => '1792731600')),
		'on the customer\'s account' => array('none', array('erp_on_account' => '1')),
		'on the account, paid' => array('', array('erp_on_account' => '1', 'paid_at' => '1792731600')),
		'a card charged' => array('', array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => '1792731600')),
		'a card payment pending at the service' => array('none', array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1')),
		'gift cards alone' => array('', array('total' => '0', 'gift_card_discount' => '6000', 'payment_method' => '')),
		'gift cards that gave a part of all' => array('part', array('total' => '0', 'gift_card_discount' => '6000', 'gift_card_short' => '2000', 'payment_method' => '')),
		'gift cards that gave nothing' => array('none', array('total' => '0', 'gift_card_discount' => '6000', 'gift_card_short' => '6000', 'payment_method' => '')),
		'a card charged, the gift cards short' => array('', array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => '1792731600', 'gift_card_discount' => '4000', 'gift_card_short' => '1000')),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[0], pg_return_payment_state(return_payment_order($case[1])), $name);
	}

	$without = return_payment_order();
	unset($without['paid_at']);
	pg_assert_same('', pg_return_payment_state($without), 'a site that keeps no payment');
}

// The awaiting, paid and part pills of View Order and the state agree.
function test_return_payment_state_says_what_the_order_screen_says()
{
	foreach (array(array(), array('paid_at' => '1792731600'), array('erp_on_account' => '1'), array('payment_method' => 'PayPal Checkout')) as $changes) {
		$order = return_payment_order($changes);
		$pill = pg_order_view_states($order, array(), date('Y-m-d'))['payment'];
		pg_assert_same($pill[1] === 'amber', pg_return_payment_state($order) === 'none', json_encode($changes) . ' reads ' . $pill[0]);
	}
}

function test_return_payment_state_paid_in_part()
{
	$order = return_payment_order();
	pg_assert_same('part', pg_return_payment_state($order, pg_order_part_payment($order, 2000)), 'a part of the transfer came');

	$marked = return_payment_order(array('paid_at' => '1792731600'));
	pg_assert_same('', pg_return_payment_state($marked, pg_order_part_payment($marked, 2000)), 'marked paid');
}

function test_return_payment_state_counter_sale()
{
	$sale = array('type' => 'local', 'payment_method' => '');
	pg_assert_same('', pg_return_payment_state(return_payment_order($sale)), 'nothing records it: the ERP is off');
	pg_assert_same('none', pg_return_payment_state(return_payment_order($sale), null, 0), 'collected later');
	pg_assert_same('part', pg_return_payment_state(return_payment_order($sale), null, 2000));
	pg_assert_same('', pg_return_payment_state(return_payment_order($sale), null, 6000));
	pg_assert_same('', pg_return_payment_state(return_payment_order($sale + array('paid_at' => '1792731600')), null, 0), 'paid at the till, its receipt still to be written');
	pg_assert_same('', pg_return_payment_state(return_payment_order(array('total' => '0') + $sale), null, 0), 'nothing to pay');
}

function test_return_payment_state_counter_sale_without_its_invoice()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->$define('GREATEST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : max($a, $b); }, 2);
	$db->$define('LEAST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : min($a, $b); }, 2);
	$db->exec('CREATE TABLE orders (id INT, type TEXT, payment_method TEXT, erp_on_account INT, erp_invoice_id INT, total INT, refunded_amount INT, paid_at INT, gift_card_short INT)');
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT, direction TEXT, doc_type TEXT, currency TEXT, exchange_rate REAL, parent_invoice_id INT, status TEXT, grand_total INT, created_at INT)');
	$db->exec('CREATE TABLE erp_settlements (invoice_id INT, account_txn_id INT, amount INT, amount_base INT)');
	$db->exec('CREATE TABLE erp_account_transactions (id INT, doc_type TEXT, doc_id INT)');
	$db->exec('CREATE TABLE erp_cash_transactions (id INT, order_id INT, direction TEXT, doc_type TEXT, doc_id INT, currency TEXT, amount INT, amount_base INT)');

	// id => came, on its invoice, tied to the order, the state
	$cases = array(
		1 => array(6000, true, false, ''),
		2 => array(2000, true, false, 'part'),
		3 => array(0, true, false, 'none'),
		// Its invoice was cancelled: the receipt stands on the order alone.
		4 => array(6000, false, true, ''),
		5 => array(2000, false, true, 'part'),
		6 => array(0, false, false, 'none'),
		// Money on the order that its standing invoice was not given: the
		// order screen says unpaid too.
		7 => array(6000, true, true, 'none'),
	);

	foreach ($cases as $id => $case) {
		$db->exec("INSERT INTO orders VALUES ($id, 'local', '', 0, " . ($case[1] ? 100 + $id : 0) . ', 6000, 0, 0, 0)');
		$db->exec("INSERT INTO erp_invoices VALUES (100 + $id, $id, 'sales', 'invoice', 'USD', 1, 0, 'issued', 0, 1)");

		if ($case[0] > 0) {
			$db->exec("INSERT INTO erp_account_transactions VALUES ($id, 'collection', $id)");
			$db->exec("INSERT INTO erp_cash_transactions VALUES ($id, " . ($case[2] ? $id : 0) . ", 'in', 'collection', 0, 'USD', {$case[0]}, {$case[0]})");
		}

		if (($case[0] > 0) && !$case[2]) {
			$db->exec("INSERT INTO erp_settlements VALUES (100 + $id, $id, {$case[0]}, {$case[0]})");
		}
	}

	$received = $db->query('SELECT id, ' . pg_counter_sale_received_sql(true) . ' FROM orders')->fetchAll(PDO::FETCH_KEY_PAIR);

	foreach ($cases as $id => $case) {
		pg_assert_same($case[3], pg_return_payment_state(return_payment_order(array('type' => 'local', 'payment_method' => '')), null, (int) $received[$id]), 'sale ' . $id);
	}

	pg_assert_same(false, strpos(pg_counter_sale_received_sql(false), 'cash.order_id'), 'a site that ties no receipt to an order');
	pg_assert_contains('pg_counter_sale_received_sql(pg_order_cancel_received_ready())', pg_test_function_source('pg_counter_sale_received'), 'the list and the return read it');
	pg_assert_contains('pg_counter_sale_received($ids)', pg_test_function_source('pg_return_order_payments'));
}

// A part gives money back once it is more than what the goods kept come to.
function test_return_payment_unrecorded_of_a_part_reads_the_refund_plan()
{
	$return = array('id' => 1, 'items' => array());
	pg_assert_same(true, pg_return_payment_unrecorded($return, 'none'));
	pg_assert_same(false, pg_return_payment_unrecorded($return, ''));
	pg_assert_same(true, pg_return_payment_unrecorded($return, 'part', array('credit_remaining' => 0)));
	pg_assert_same(false, pg_return_payment_unrecorded($return, 'part', array('credit_remaining' => 1)));
}

function test_return_payment_nothing_is_read_while_no_refund_falls_due()
{
	pg_assert_same(array(), pg_return_payments_of_returns(array(array('order_id' => 5, 'status' => 'requested', 'shipped_at' => 0, 'received_at' => 0))));
}

function test_return_payment_bell_words()
{
	$bell = pg_notification_display(array('action' => 'order_return', 'title' => '1044', 'order_total' => 'refund_unrecorded', 'order_id' => '9', 'form_id' => '3'));
	pg_assert_same(lang('Payment not recorded: check it, then refund or close the return'), $bell['title']);
	pg_assert_contains('1044', $bell['short']);
	pg_assert_same('view_return.php?id=3', $bell['url']);
	pg_assert_contains("'refund_unrecorded'), true)", pg_test_function_source('pg_return_notify_staff'));
	pg_assert_contains('pg_return_payment_unrecorded($row,', pg_test_function_source('pg_return_remind_refunds'));
}

function test_return_payment_customer_is_shown_no_date()
{
	$view = pg_test_function_source('pg_return_customer_view');
	pg_assert_true((bool) preg_match('/if \(pg_return_payment_unrecorded\(\$return, \$payment\)\) \{\s+\$shown\[\'refund_deadline\'\] = \'\';/', $view));
}

function test_return_payment_api_says_it_beside_the_date()
{
	$row = array('id' => 3, 'order_id' => 9, 'ship_to_id' => 0, 'status' => 'received', 'reason' => 'damaged', 'customer_note' => '', 'decision_note' => '', 'source' => 'api', 'carrier' => '',
		'carrier_code' => '', 'tracking_number' => '', 'requested_at' => 0, 'decided_at' => 0, 'shipped_at' => strtotime('2026-10-10 12:00:00'), 'received_at' => 0, 'refunded_at' => 0, 'closed_at' => 0);
	$told = function ($payment, $status = 'complete') use ($row) {
		$shown = api_order_return_present($row, array(), array(), array(9 => array('status' => $status, 'money' => 6000, 'payment' => $payment)));

		return array($shown['refund_deadline'], $shown['payment_recorded']);
	};

	pg_assert_same(array('2026-10-24', false), $told('none'), 'the date stays');
	pg_assert_same(array('2026-10-24', true), $told('part'));
	pg_assert_same(array('2026-10-24', true), $told(''));
	pg_assert_same(array(null, null), $told('none', 'cancelled'), 'no refund falls due');

	// A withdrawal's day stands before its goods are sent, and may wait.
	$payments = array(9 => array('status' => 'complete', 'money' => 6000, 'payment' => ''));
	$stated = array('withdrawal_id' => '4', 'stated_at' => strtotime('2026-10-01 12:00:00'), 'goods_waived_at' => 0);
	$keys = array('refund_deadline' => 0, 'refund_may_wait' => 0);
	pg_assert_same(array('refund_deadline' => '2026-10-15', 'refund_may_wait' => true), array_intersect_key(api_order_return_present(array('status' => 'approved', 'shipped_at' => 0) + $stated + $row, array(), array(), $payments), $keys));
	pg_assert_same(array('refund_deadline' => '2026-10-15', 'refund_may_wait' => false), array_intersect_key(api_order_return_present($stated + $row, array(), array(), $payments), $keys), 'sent on the 10th');
	pg_assert_same(array('refund_deadline' => null, 'refund_may_wait' => null), array_intersect_key(api_order_return_present(array('status' => 'closed') + $stated + $row, array(), array(), $payments), $keys));
}

// Every answer that shows a return prepares the orders' payments.
function test_return_payment_every_api_answer_is_prepared()
{
	foreach (array('orders', 'returns') as $file) {
		$source = (string) preg_replace('~^\s*//.*$~m', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file . '.php'));
		preg_match_all('/(?<!function )api_order_return_present\(.*$/m', $source, $calls);
		pg_assert_true(count($calls[0]) > 0);

		foreach ($calls[0] as $call) {
			pg_assert_true((strpos($call, '$payments)') !== false) || (strpos($call, 'api_order_return_payments(') !== false), $call);
		}
	}
}
