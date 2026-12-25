<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose bank transfer came only in part
 * (includes/fn/order_part_payment.php): what came in and what is still to be
 * paid, on View Order, in the Payment Received question and on My Account's
 * order page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_part_payment_test_order(array $over = array())
{
	return array_merge(array(
		'id' => 5,
		'status' => 'complete',
		'payment_method' => 'Offline Payment',
		'paid_at' => 0,
		'total' => 9764500,
		'refunded_amount' => 0,
		'gift_card_short' => 0,
		'charged_currency' => '',
	), $over);
}

function test_order_part_payment_names_what_came_and_what_is_left()
{
	$order = order_part_payment_test_order();

	pg_assert_same(array('state' => 'waiting', 'received' => 5000000, 'left' => 4764500), pg_order_part_payment($order, 5000000));
	pg_assert_same(null, pg_order_part_payment($order, 0), 'nothing came: only awaiting');
	pg_assert_same(null, pg_order_part_payment($order, 9764500), 'all of it came');
	pg_assert_same(4765500, pg_order_part_payment(order_part_payment_test_order(array('gift_card_short' => 1000)), 5000000)['left'], 'with the part the gift cards left unpaid');
	pg_assert_same(null, pg_order_part_payment(order_part_payment_test_order(array('payment_method' => 'Credit/Debit Card')), 5000000), 'a card payment is not a transfer');
	pg_assert_same(null, pg_order_part_payment(order_part_payment_test_order(array('status' => 'incomplete')), 5000000), 'a cart');
}

function test_order_part_payment_after_payment_received()
{
	$marked = order_part_payment_test_order(array('paid_at' => 1765000000));

	pg_assert_same(array('state' => 'marked', 'received' => 5000000, 'left' => 4764500), pg_order_part_payment($marked, 5000000), 'the invoice still owes');
	pg_assert_same(null, pg_order_part_payment($marked, 0), 'marked without any receipt: as before');
	pg_assert_same(null, pg_order_part_payment(array('refunded_amount' => 4764500) + $marked, 5000000), 'the rest was given back');
	pg_assert_same('', pg_order_part_payment_question($marked, pg_order_part_payment($marked, 5000000)));
	pg_assert_same('', pg_order_part_payment_notice(pg_order_part_payment($marked, 5000000), 'strval'), 'the customer is not asked for it');
	pg_assert_contains('Open on the invoice', pg_order_part_payment_rows($marked, pg_order_part_payment($marked, 5000000)));
}

function test_order_part_payment_of_a_cancelled_order()
{
	$cancelled = order_part_payment_test_order(array('status' => 'cancelled'));
	$part = pg_order_part_payment($cancelled, 5000000);

	pg_assert_same(array('state' => 'cancelled', 'received' => 5000000, 'left' => 0), $part);
	pg_assert_true(strpos(pg_order_part_payment_rows($cancelled, $part), 'Still to be paid') === false, 'nothing more is asked for');
	pg_assert_contains('Received so far', pg_order_part_payment_rows($cancelled, $part));
	pg_assert_same('', pg_order_part_payment_notice($part, 'strval'));
	// "No payment received" would be wrong of it.
	pg_assert_same(null, pg_order_view_states($cancelled + array('part_payment' => $part), array(), '2026-11-22')['payment']);
}

function test_order_part_payment_pill_is_the_counter_sales()
{
	$order = order_part_payment_test_order();
	$part = pg_order_part_payment($order, 5000000);
	$states = pg_order_view_states($order + array('part_payment' => $part), array(), '2026-11-22');
	$counter = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(array('id' => 1, 'amount' => 5000000)), 'total' => 9764500));

	pg_assert_same(array('Partially paid', 'amber'), $states['payment']);
	pg_assert_same($states['payment'], array(lang($counter['pill'][0]), $counter['pill'][1]), 'one rule, one word');
	pg_assert_same(array('Awaiting bank transfer', 'amber'), pg_order_view_states($order, array(), '2026-11-22')['payment'], 'nothing came yet');

	$account = pg_order_view_states(array('erp_on_account' => 1, 'part_payment' => $part) + $order, array(), '2026-11-22');
	pg_assert_same(array('On account', 'amber'), $account['payment'], 'an order on the account stays on it');

	$marked = array('paid_at' => 1765000000) + $order;
	pg_assert_same(array('Paid', 'teal'), pg_order_view_states($marked + array('part_payment' => pg_order_part_payment($marked, 5000000)), array(), '2026-11-22')['payment']);
}

function test_order_part_payment_texts_name_the_amounts_in_the_orders_currency()
{
	$order = order_part_payment_test_order();
	$part = pg_order_part_payment($order, 5000000);
	$question = pg_order_part_payment_question($order, $part);
	$rows = pg_order_part_payment_rows($order, $part);

	foreach (array($question, $rows) as $text) {
		pg_assert_contains(pg_order_money($order, 5000000), html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
		pg_assert_contains(pg_order_money($order, 4764500), html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
	}

	pg_assert_same('', pg_order_part_payment_question($order, null));
	pg_assert_same('', pg_order_part_payment_rows($order, null));

	$notice = pg_order_part_payment_notice($part, function ($minor) {
		return '[' . $minor . ']';
	});
	pg_assert_contains('Received so far: [5000000]', $notice);
	pg_assert_contains('Still to be paid: [4764500]', $notice);
}

function test_order_part_payment_is_read_by_both_screens()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');

	pg_assert_contains("\$head_order['part_payment'] = pg_order_part_payment_of(\$row);", $panel);
	pg_assert_contains('pg_order_part_payment_question($head_order,', $panel);
	pg_assert_contains('pg_order_part_payment_rows($head_order,', $panel);
	pg_assert_contains('pg_order_part_payment_notice(pg_order_part_payment_of($row))', $page);
}

// Print Order names the rest beside the status, and its items scroll in a box
// of their own on a phone; paper keeps the whole table.
function test_order_part_payment_on_the_printed_order()
{
	$print = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php');

	pg_assert_contains('$part_payment = pg_order_part_payment_of($row);', $print);
	pg_assert_contains('@media screen { .print-order-items { overflow-x: auto; } }', $print);
	pg_assert_contains('.print-order-info > tbody > tr > td { display: block;', $print, 'the address columns stand under each other');
	pg_assert_contains('<div class="print-order-items" role="region" tabindex="0"', $print);
}

// The way to record the rest is for who may record a receipt, and only while
// something is open; the receipt that closes the invoice takes it all away.
function test_order_part_payment_record_the_rest()
{
	$url = 'add_erp_receipt.php?direction=collection&invoice_id=7&back_order=5';

	foreach (array(0, 1765000000) as $paid_at) {
		$order = order_part_payment_test_order(array('erp_invoice_id' => 7, 'paid_at' => $paid_at));
		$part = pg_order_part_payment($order, 5000000);

		pg_assert_same($url, pg_order_part_payment_receipt_url($order, $part, true));
		pg_assert_same('', pg_order_part_payment_receipt_url($order, $part, false), 'no right, no link');
		pg_assert_contains('href="' . h($url) . '"', pg_order_part_payment_rows($order, $part, $url));
		pg_assert_true(strpos(pg_order_part_payment_rows($order, $part), 'Record a Receipt') === false);

		$closed = pg_order_part_payment($order, 9764500);
		pg_assert_same(null, $closed, 'closed by a later receipt');
		pg_assert_same('', pg_order_part_payment_rows($order, $closed, pg_order_part_payment_receipt_url($order, $closed, true)));
	}

	$cancelled = order_part_payment_test_order(array('erp_invoice_id' => 7, 'status' => 'cancelled'));
	pg_assert_same('', pg_order_part_payment_receipt_url($cancelled, pg_order_part_payment($cancelled, 5000000), true));
}

/**
 * Orders with receipts on their invoices in SQLite, amounts in a currency
 * without decimals (yen). Null without pdo_sqlite.
 */
function _order_part_payment_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->$define('GREATEST', 'max', 2);
	$db->exec('CREATE TABLE applied_gift_cards (order_id INT, amount INT)');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, refunded_amount INT, gift_card_short INT, erp_on_account INT, erp_invoice_id INT, order_date INT)');
	$db->exec('CREATE TABLE erp_settlements (invoice_id INT, account_txn_id INT, amount INT)');
	$db->exec('CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, doc_type TEXT)');
	$db->exec('CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, parent_invoice_id INT, doc_type TEXT, status TEXT, grand_total INT)');
	$db->exec("INSERT INTO erp_account_transactions VALUES (1, 'collection'), (2, 'gift_card')");
	// status, method, paid_at, total, gift_card_short, on account, receipts, gift card, returned, refunded
	$orders = array(
		1 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 0),
		2 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 0, 0, 0),
		3 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 0, 2000, 0),
		4 => array('exported', 'Offline Payment', 0, 9800, 0, 0, 3000, 2000, 0),
		5 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 9800, 0, 0),
		6 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 6800),
		7 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 800),
		8 => array('complete', 'Offline Payment', 1765000000, 9800, 0, 0, 3000, 0, 0),
		9 => array('cancelled', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 0),
		10 => array('cancelled', 'Offline Payment', 0, 9800, 0, 0, 0, 0, 0),
		11 => array('complete', 'Offline Payment', 0, 9800, 0, 1, 3000, 0, 0),
		12 => array('complete', 'Offline Payment', 0, 9800, 500, 0, 3000, 0, 0),
		13 => array('complete', 'Credit/Debit Card', 1765000000, 9800, 0, 0, 3000, 0, 0),
		14 => array('incomplete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 0),
		15 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 0, 2000),
		16 => array('complete', 'Offline Payment', 0, 9800, 0, 0, 3000, 0, 8800, 2000),
	);

	foreach ($orders as $id => $o) {
		$db->prepare("INSERT INTO orders VALUES (?, ?, ?, '', ?, ?, ?, ?, ?, ?, 1790000000)")->execute(array($id, $o[0], $o[1], $o[2], $o[3], $o[9] ?? 0, $o[4], $o[5], 100 + $id));
		foreach (array(1 => $o[6], 2 => $o[7]) as $txn => $amount) {
			if ($amount) {
				$db->prepare('INSERT INTO erp_settlements VALUES (?, ?, ?)')->execute(array(100 + $id, $txn, $amount));
			}
		}
		if ($o[8]) {
			$db->prepare("INSERT INTO erp_invoices VALUES (?, ?, 'return', 'issued', ?), (?, ?, 'return', 'cancelled', 9999)")->execute(array(200 + $id, 100 + $id, $o[8], 300 + $id, 100 + $id));
		}
	}

	return $db;
}

// The orders list reads the receipts of its rows in one query, and that
// query says of each what the reader of one order says.
function test_order_part_payments_of_a_list_are_those_of_each_order()
{
	$db = _order_part_payment_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$orders = $db->query('SELECT * FROM orders')->fetchAll(PDO::FETCH_ASSOC);
	$many = array();

	foreach ($db->query(pg_order_part_payments_sql(array_column($orders, 'id')))->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$many[(int) $row['id']] = array((int) $row['received'], (int) $row['returned']);
	}

	foreach ($orders as $order) {
		$id = (int) $order['id'];
		$one = array((int) $db->query(pg_order_erp_received_sql($id))->fetchColumn(), (int) $db->query(pg_order_erp_returned_sql($id))->fetchColumn());
		pg_assert_same($one, $many[$id], 'order ' . $id);
	}

	pg_assert_same(array(3000, 0), $many[4], 'a gift card is not a transfer');
	pg_assert_same(array(3000, 800), $many[7], 'a cancelled return is not counted');
}

// The search box finds the word the Payment pill shows.
function test_order_list_payment_search_says_partially_paid_as_the_pill_does()
{
	$db = _order_part_payment_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	$word = pg_order_page_list_payment_word_sql(true, 'orders.erp_on_account', pg_order_refund_state_sql(array('refunded_amount' => true, 'paid_at' => true)), pg_order_gift_card_short_waits_sql('orders'),
		pg_order_list_quick_sql('awaiting_payment', '2026-11-22', true, true, false, false, false, true), '', pg_order_part_payment_unmarked_sql());
	$labels = array('part' => lang('Partially paid'), 'offline' => lang('Awaiting bank transfer'), 'account_waits' => lang('On account'), 'paid' => lang('Paid'), 'not_received' => lang('No payment received'), '' => '');
	$partly = array();

	foreach ($db->query('SELECT orders.*, ' . $word . ' AS word FROM orders')->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$id = (int) $row['id'];
		$row['part_payment'] = pg_order_part_payment(array('returned' => (int) $db->query(pg_order_erp_returned_sql($id))->fetchColumn()) + $row, (int) $db->query(pg_order_erp_received_sql($id))->fetchColumn());
		$pill = pg_order_view_states($row, array(), '2026-11-22')['payment'];

		if ($row['word'] === 'short') {
			pg_assert_same(12, $id, 'the gift cards\' part comes first');
			continue;
		}

		pg_assert_same(($pill === null) ? '' : $pill[0], $labels[$row['word']], 'order ' . $id);

		if ($row['word'] === 'part') {
			$partly[] = $id;
		}
	}

	pg_assert_same(array(1, 4, 7, 15, 16), $partly);
}

// The Order View widget and the printed order summary.
function test_order_part_payment_is_the_customers_state()
{
	$order = order_part_payment_test_order(array('transaction_id' => '', 'order_date' => time()));
	$part = pg_order_part_payment($order, 5000000);

	pg_assert_same(array('text' => lang('Partially paid'), 'stage' => 'pending'), pg_order_customer_state(array('part_payment' => $part) + $order, true));
	pg_assert_same(lang('Awaiting Payment'), pg_order_customer_state($order, true)['text'], 'nothing came');
	pg_assert_same(lang('Awaiting Payment'), pg_order_customer_state(array('part_payment' => $part, 'erp_on_account' => 1) + $order, true)['text'], 'on the customer\'s account');
	pg_assert_same(lang('Complete'), pg_order_customer_state(array('part_payment' => pg_order_part_payment(array('paid_at' => 5) + $order, 5000000), 'paid_at' => 5) + $order, true)['text'], 'marked paid');
	pg_assert_same(lang('Cancelled'), pg_order_customer_state(array('status' => 'cancelled', 'part_payment' => pg_order_part_payment(array('status' => 'cancelled') + $order, 5000000)) + $order, true)['text'], 'cancelled');
}

// One query for a page of rows, never one a row.
function test_order_list_rows_read_the_part_payments_together()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

	pg_assert_same(1, substr_count($source, 'pg_order_part_payments($rows)'));
	pg_assert_same(false, strpos($source, 'pg_order_part_payment_of('), 'not one order at a time');
	pg_assert_same(array(), pg_order_part_payments(array(array('id' => 1, 'payment_method' => 'Credit/Debit Card'))), 'no transfer, no query');
}
