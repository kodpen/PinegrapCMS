<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a cancelled counter sale says about its payment: the pill
 * of View Order and the orders list (pg_order_view_states()) and the word
 * the list is searched by (pg_order_page_list_payment_word_sql()) both read
 * what came in (pg_counter_sale_cancel_received_sql()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

/**
 * Orders of 1,000 and what came in for them, over an SQLite twin of the
 * tables. Null without pdo_sqlite.
 *
 * @param array $cases order id => orders columns that differ, with
 *                     'came' (settled on its invoice, 100 + id) and
 *                     'tied' (its invoice cancelled, the receipt on the order)
 * @return PDO|null
 */
function _cancelled_counter_sale_db(array $cases)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	// MySQL's own: NULL as soon as one of the two is.
	$db->$define('GREATEST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : max($a, $b); }, 2);
	$db->$define('LEAST', function ($a, $b) { return (($a === null) || ($b === null)) ? null : min($a, $b); }, 2);
	$db->exec('CREATE TABLE applied_gift_cards (order_id INT, amount INT)');
	$db->exec('CREATE TABLE orders (id INT, type TEXT, status TEXT, total INT, erp_invoice_id INT, payment_method TEXT, transaction_id TEXT, erp_on_account INT, refunded_amount INT, paid_at INT, order_date INT, gift_card_short INT)');
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT, direction TEXT, doc_type TEXT, currency TEXT, exchange_rate REAL, parent_invoice_id INT, status TEXT, grand_total INT, created_at INT)');
	$db->exec('CREATE TABLE erp_settlements (invoice_id INT, account_txn_id INT, amount INT, amount_base INT)');
	$db->exec('CREATE TABLE erp_account_transactions (id INT, doc_type TEXT, doc_id INT)');
	$db->exec('CREATE TABLE erp_cash_transactions (id INT, order_id INT, direction TEXT, doc_type TEXT, doc_id INT, currency TEXT, amount INT, amount_base INT)');

	foreach ($cases as $id => $case) {
		$case = _cancelled_counter_sale_order($id, $case);
		$db->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)')->execute(array($id, $case['type'], $case['status'], $case['total'],
			$case['tied'] ? 0 : 100 + $id, $case['payment_method'], $case['transaction_id'], $case['erp_on_account'], $case['refunded_amount'], $case['paid_at'], $case['order_date']));
		$db->prepare("INSERT INTO erp_invoices VALUES (?, ?, 'sales', 'invoice', 'USD', 1, 0, 'issued', 0, 1)")->execute(array(100 + $id, $id));

		if ($case['came'] > 0) {
			$db->prepare("INSERT INTO erp_account_transactions VALUES (?, 'collection', ?)")->execute(array($id, $id));
			$db->prepare("INSERT INTO erp_cash_transactions VALUES (?, ?, 'in', 'collection', 0, 'USD', ?, ?)")->execute(array($id, $case['tied'] ? $id : 0, $case['came'], $case['came']));

			if (!$case['tied']) {
				$db->prepare('INSERT INTO erp_settlements VALUES (?, ?, ?, ?)')->execute(array(100 + $id, $id, $case['came'], $case['came']));
			}
		}
	}

	return $db;
}

function _cancelled_counter_sale_order($id, array $case)
{
	return $case + array('id' => $id, 'type' => 'local', 'status' => 'cancelled', 'total' => 1000, 'payment_method' => '', 'transaction_id' => '',
		'erp_on_account' => 0, 'refunded_amount' => 0, 'paid_at' => 0, 'order_date' => 1798000000, 'gift_card_short' => 0, 'came' => 0, 'tied' => false);
}

/** The word of the list's search for each order, id => word. */
function _cancelled_counter_sale_words($db, $cancelled_received, $returned = '')
{
	$sql = pg_order_page_list_payment_word_sql(true, 'orders.erp_on_account', pg_order_refund_state_sql(array('refunded_amount' => true, 'paid_at' => true)), '(1 = 0)', '(1 = 0)', '', '',
		($cancelled_received !== '') ? pg_counter_sale_received_sql(true) : '', '0', $cancelled_received, '', $returned);

	return $db->query('SELECT id, ' . $sql . ' AS word FROM orders ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** The text of the pill, '' for none. */
function _cancelled_counter_sale_pill(array $order)
{
	$pill = pg_order_view_states($order, array(), '2026-12-25')['payment'];

	return is_array($pill) ? $pill[0] : '';
}

function test_cancelled_counter_sale_says_what_came_in()
{
	$cases = array(
		1 => array('word' => 'not_received'),
		2 => array('came' => 400, 'word' => ''),
		3 => array('came' => 1000, 'word' => 'paid'),
		4 => array('paid_at' => 1798000000, 'word' => 'paid'),
		5 => array('came' => 1000, 'refunded_amount' => 1000, 'word' => 'refunded'),
		6 => array('erp_on_account' => 1, 'word' => 'account'),
		7 => array('type' => 'web', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => 1798000000, 'word' => 'paid'),
		// The invoice is cancelled too: the receipt stands on the order alone.
		8 => array('came' => 400, 'tied' => true, 'word' => ''),
		9 => array('came' => 1000, 'tied' => true, 'word' => 'paid'),
		// Its receipts decide, whatever method it was completed with.
		10 => array('payment_method' => 'Offline Payment', 'word' => 'not_received'),
		11 => array('payment_method' => 'Offline Payment', 'came' => 1000, 'word' => 'paid'),
	);
	$labels = array('not_received' => lang('No payment received'), '' => '', 'paid' => lang('Paid'), 'refunded' => lang('Refunded'), 'account' => lang('Put on account'));
	$db = _cancelled_counter_sale_db($cases);
	$words = array();
	$received = array();

	if ($db !== null) {
		$words = _cancelled_counter_sale_words($db, pg_counter_sale_cancel_received_sql(true));
		$received = array_map('intval', $db->query('SELECT id, ' . pg_counter_sale_cancel_received_sql(true) . ' FROM orders')->fetchAll(PDO::FETCH_KEY_PAIR));
	}

	foreach ($cases as $id => $case) {
		$order = _cancelled_counter_sale_order($id, $case);

		if ($order['type'] === 'local') {
			$order['counter_received'] = $order['came'];
		}

		pg_assert_same($labels[$case['word']], _cancelled_counter_sale_pill($order), 'the pill of case ' . $id);

		if ($db !== null) {
			pg_assert_same($case['word'], $words[$id], 'the search word of case ' . $id);

			if ($order['type'] === 'local') {
				pg_assert_same($order['came'], $received[$id], 'what came in of case ' . $id);
			}
		}
	}

	pg_assert_same('gray', pg_order_view_states(_cancelled_counter_sale_order(1, array('counter_received' => 0)), array(), '2026-12-25')['payment'][1]);
}

function test_cancelled_counter_sale_without_the_erp_is_as_before()
{
	$cases = array(1 => array(), 2 => array('came' => 400));

	foreach ($cases as $id => $case) {
		pg_assert_same(lang('Paid'), _cancelled_counter_sale_pill(_cancelled_counter_sale_order($id, $case) + array('counter_received' => null)), 'nothing records its payment');
	}

	$db = _cancelled_counter_sale_db($cases);

	if ($db !== null) {
		pg_assert_same(array(1 => 'paid', 2 => 'paid'), _cancelled_counter_sale_words($db, ''));
	}
}

function test_a_counter_sale_that_stands_keeps_its_words()
{
	$db = _cancelled_counter_sale_db(array(
		1 => array('status' => 'complete'),
		2 => array('status' => 'complete', 'came' => 400),
		3 => array('status' => 'complete', 'came' => 1000),
		// Its invoice was cancelled in the ERP: the receipts stand on the order.
		4 => array('status' => 'complete', 'tied' => true),
		5 => array('status' => 'complete', 'came' => 400, 'tied' => true),
		6 => array('status' => 'complete', 'came' => 1000, 'tied' => true),
	));

	pg_assert_same(lang('Unpaid'), pg_counter_sale_payment_pill(0, 1000, 'complete')[0]);
	pg_assert_same(lang('Paid'), _cancelled_counter_sale_pill(_cancelled_counter_sale_order(1, array('status' => 'complete', 'counter_received' => 0))), 'the rule is a cancelled sale\'s alone');

	if ($db !== null) {
		pg_assert_same(array(1 => 'unpaid', 2 => 'part', 3 => 'paid', 4 => 'unpaid', 5 => 'part', 6 => 'paid'), _cancelled_counter_sale_words($db, pg_counter_sale_cancel_received_sql(true)));
	}
}

// Goods on a return invoice are not owed: the receipts that cover the rest
// close the sale. One that took nothing is not called paid by it.
function test_a_counter_sale_owes_nothing_for_goods_credited()
{
	$cases = array(
		1 => array('came' => 800, 'returned' => 200, 'word' => 'paid', 'pill' => ''),
		2 => array('came' => 700, 'returned' => 200, 'word' => 'part', 'pill' => 'Partially paid'),
		3 => array('returned' => 200, 'word' => 'unpaid', 'pill' => 'Unpaid'),
		4 => array('returned' => 1000, 'word' => 'unpaid', 'pill' => 'Unpaid'),
		5 => array('came' => 800, 'returned' => 200, 'undone' => true, 'word' => 'part', 'pill' => 'Partially paid'),
		6 => array('came' => 800, 'returned' => 200, 'paid_at' => 1798000000, 'word' => 'paid', 'pill' => ''),
		7 => array('came' => 700, 'returned' => 200, 'paid_at' => 1798000000, 'word' => 'to_record', 'pill' => 'Payment to record'),
		8 => array('returned' => 1000, 'paid_at' => 1798000000, 'word' => 'paid', 'pill' => ''),
	);

	foreach ($cases as $id => $case) {
		$cases[$id]['status'] = 'complete';
		$pill = pg_counter_sale_payment_pill($case['came'] ?? 0, 1000, 'complete', !empty($case['paid_at']), empty($case['undone']) ? $case['returned'] : 0);
		pg_assert_same($case['pill'] === '' ? null : lang($case['pill']), is_array($pill) ? $pill[0] : null, 'the pill of case ' . $id);
	}

	$db = _cancelled_counter_sale_db($cases);

	if ($db !== null) {
		foreach ($cases as $id => $case) {
			$db->prepare("INSERT INTO erp_invoices VALUES (?, 0, 'sales', 'return', 'USD', 1, ?, ?, ?, 1)")->execute(array(200 + $id, 100 + $id, empty($case['undone']) ? 'issued' : 'cancelled', $case['returned']));
		}

		pg_assert_same(array_combine(array_keys($cases), array_column($cases, 'word')), _cancelled_counter_sale_words($db, pg_counter_sale_cancel_received_sql(true), pg_order_erp_returned_amount_sql()));
	}

	pg_assert_contains('pg_counter_sale_returned(', pg_test_function_source('pg_order_list_row_states'), 'the list reads what was credited');
	pg_assert_contains('pg_order_erp_returned_amount_sql()', pg_test_function_source('pg_order_page_list_pill_search'), 'and so does its search');

	foreach (array('view_order.php', 'print_order.php') as $file) {
		pg_assert_contains("'returned' => ", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// A site that cannot tie a receipt to an order has the invoice alone.
function test_cancelled_counter_sale_receipts_without_the_order_column()
{
	pg_assert_same(pg_counter_sale_received_sql(), pg_counter_sale_cancel_received_sql(false));
	pg_assert_contains(pg_order_cancel_received_sql(), pg_counter_sale_cancel_received_sql(true));
}

function test_cancelled_counter_sale_is_read_by_both_screens()
{
	$list = pg_test_function_source('pg_order_list_row_states');
	pg_assert_contains('pg_counter_sale_cancel_received($cancelled)', $list, 'the list asks for cancelled sales alone');
	pg_assert_true(strpos($list, "\$row['counter_received']") < strpos($list, 'pg_order_view_states('), 'before the pills are made');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_true(strpos($screen, "\$head_order['counter_received'] = ") < strpos($screen, 'pg_order_view_states($head_order'), 'before the head\'s pills');
	pg_assert_contains('pg_counter_sale_cancel_received_sql(', pg_test_function_source('pg_order_page_list_pill_search'), 'the search asks the same');
	pg_assert_same(array(), pg_counter_sale_cancel_received(array()), 'no such sale on the page: nothing is asked');
}

function test_the_list_search_reads_the_receipts_of_a_sale_without_its_invoice()
{
	pg_assert_contains('pg_counter_sale_received_sql(pg_order_cancel_received_ready())', pg_test_function_source('pg_order_page_list_pill_search'));
}
