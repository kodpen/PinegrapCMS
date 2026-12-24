<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what sales reps on the road meet: a counter sale whose answer was
 * lost on a weak line is shown as the completed sale it is
 * (includes/local_sale.php, add_order.php, assets/js/add_order.js), and the
 * orders list calls a sale on terms unpaid, as its order screen does
 * (includes/fn/counter_sale.php, order_list.php, order_page_list.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(__DIR__ . '/add_order_cash_test.php');

// The sale was written, its answer never arrived. The screen asked for the
// cart again, drew an empty one and said "check it and try again": the order
// was then written a second time.
function test_sales_reps_a_completed_sale_is_told_again()
{
	$session = $_SESSION ?? null;
	$result = array('order_id' => 12, 'order_number' => 1002);

	$_SESSION = array('ecommerce' => array('local_sale_finished' => array('cart_id' => 12, 'result' => $result)));
	pg_assert_same($result, local_sale_finished(12), 'the screen that still shows the completed cart hears of the sale');
	pg_assert_same(null, local_sale_finished(11), 'another cart does not');
	pg_assert_same(null, local_sale_finished(0), 'nor does a screen without a cart');

	$answer = local_sale_complete(array('id' => 7), array('cart_id' => 12, 'pay_method' => 'later'));
	pg_assert_same(true, $answer['ok'], 'pressed again, the sale is not refused as an empty cart');
	pg_assert_same($result, $answer['result'], 'it answers the sale already written');

	pg_assert_contains('(local_sale_order_id() > 0)', pg_test_function_source('local_sale_finished'), 'a cart begun since goes first');

	$_SESSION = array();
	pg_assert_same(null, local_sale_finished(12), 'a session that completed nothing');

	$_SESSION = $session;

	$source = pg_test_function_source('local_sale_complete');
	pg_assert_contains("['local_sale_finished'] = array('cart_id' =>", $source, 'each completed sale is kept');

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_contains("local_sale_finished(is_scalar(\$_GET['cart_id'] ?? null) ? (int) \$_GET['cart_id'] : 0)", $page, 'the reloaded screen is told');
	pg_assert_contains("'cart_id' => (int) (\$_POST['cart_id'] ?? 0),", $page, 'and so is a second press');
}

// The script names the cart it shows, and takes back "try again" where the
// sale is shown.
function test_sales_reps_the_screen_asks_with_its_cart()
{
	$run = add_order_cash_test_run(array('refresh'), '(function () {
		var log = [];
		global.state = { cartId: 12 };
		global.getJson = function (params) { log.push(params); return { then: function (f) { f({}); return { catch: function () {} }; } }; };
		global.apply = function () { log.push("apply"); state.cartId = 0; };
		refresh();
		return log;
	})()');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('request' => 'state', 'cart_id' => 12), 'apply',
	), $run, 'the cart asked about is the one on the screen');
	pg_assert_contains("productError('');", add_order_cash_test_function('showDone'), 'a sale shown leaves no "try again" above it');
}

// A sale on 30 days read "Paid" on the orders list and "Unpaid" on its own
// screen.
function test_sales_reps_counter_sale_pill()
{
	$pill = pg_counter_sale_payment_pill(0, 14816, 'complete');
	pg_assert_same(lang('Unpaid'), $pill[0], 'nothing received');
	pg_assert_same('amber', $pill[1], 'as on the order screen');
	pg_assert_same(lang('Partially paid'), pg_counter_sale_payment_pill(5000, 14816, 'complete')[0], 'a part received');
	pg_assert_same(null, pg_counter_sale_payment_pill(14816, 14816, 'complete'), 'all of it: the pill of any paid order');
	pg_assert_same(null, pg_counter_sale_payment_pill(0, 14816, 'cancelled'), 'a cancelled sale asks for nothing');
	pg_assert_same(null, pg_counter_sale_payment_pill(0, 0, 'complete'), 'nor does one of nothing');

	pg_assert_contains('pg_counter_sale_received(', pg_test_function_source('pg_order_list_row_states'), 'the list reads what the sale received');
}

function test_sales_reps_counter_sale_received_and_search_word()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INTEGER, type TEXT, status TEXT, total INTEGER, erp_invoice_id INTEGER, payment_method TEXT, transaction_id TEXT, erp_on_account INTEGER, refunded_amount INTEGER)');
	$db->exec('CREATE TABLE erp_settlements (invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER)');
	$db->exec('CREATE TABLE erp_account_transactions (id INTEGER, doc_type TEXT, doc_id INTEGER)');
	$db->exec('CREATE TABLE erp_cash_transactions (id INTEGER, doc_type TEXT, doc_id INTEGER)');

	foreach (array(
		1 => array('local', 'complete', 1000, 71),
		2 => array('local', 'complete', 1000, 72),
		3 => array('local', 'complete', 1000, 73),
		4 => array('local', 'complete', 1000, 0),
		5 => array('local', 'cancelled', 1000, 74),
		6 => array('online', 'complete', 1000, 75),
		7 => array('local', 'complete', 1002, 76),
	) as $id => $order) {
		$db->prepare("INSERT INTO orders VALUES (?, ?, ?, ?, ?, '', '', 0, 0)")->execute(array_merge(array($id), $order));
	}

	// Invoice 72 in part, 73 in full, 71 by a receipt cancelled since, 76 in
	// cash rounded down to a coin; a gift card is no receipt.
	$db->exec("INSERT INTO erp_account_transactions VALUES (1, 'collection', 41), (2, 'collection', 42), (3, 'collection', 43), (4, 'collection', 44), (5, 'cash_rounding', 44), (6, 'gift_card', 41)");
	$db->exec("INSERT INTO erp_settlements VALUES (71, 1, 1000), (72, 2, 400), (73, 3, 1000), (76, 4, 1000), (76, 5, 2), (72, 6, 100)");
	$db->exec("INSERT INTO erp_cash_transactions VALUES (41, 'collection', 0), (42, 'collection', 0), (43, 'collection', 0), (44, 'collection', 0), (45, 'cancel', 41)");

	$received = $db->query('SELECT id, ' . pg_counter_sale_received_sql() . ' AS received FROM orders ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
	pg_assert_same(array(1 => 0, 2 => 400, 3 => 1000, 4 => 0, 5 => 0, 6 => 0, 7 => 1002), array_map('intval', $received), 'what the receipts brought');

	$words = array('unpaid' => lang('Unpaid'), 'part' => lang('Partially paid'), 'paid' => null);
	$sql = pg_order_page_list_payment_word_sql(false, 'orders.erp_on_account', 'orders.refunded_amount', '(1 = 0)', '(1 = 0)', '', pg_counter_sale_received_sql());

	foreach ($db->query('SELECT id, type, status, total, ' . pg_counter_sale_received_sql() . ' AS received, ' . $sql . ' AS word FROM orders') as $row) {
		$pill = ($row['type'] === 'local') ? pg_counter_sale_payment_pill((int) $row['received'], (int) $row['total'], (string) $row['status']) : null;
		pg_assert_same(($pill === null) ? null : $pill[0], $words[$row['word']], 'the search finds order ' . $row['id'] . ' by the word its pill says');
	}

	pg_assert_same('', trim(str_replace(pg_order_page_list_payment_word_sql(false, '0', '0', '(1 = 0)', '(1 = 0)'), '', pg_order_page_list_payment_word_sql(false, '0', '0', '(1 = 0)', '(1 = 0)', '', ''))), 'without the ERP the words are as they were');
}
