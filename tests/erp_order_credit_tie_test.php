<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for store credit given for a cancelled order while no receipt is tied
 * to it (includes/erp/order_credit_tie.php): how much stays on the account,
 * which receipts are offered as the order's payment, and that nothing is
 * posted before a person picks one.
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
require_once(__DIR__ . '/helpers/php_run.php');

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

function erp_order_credit_tie_test_body($file, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	return substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function erp_order_credit_tie_test_receipt($id, $amount, $currency = 'TRY', $base = null)
{
	return array('id' => $id, 'cash_account_id' => 1, 'doc_date' => '2026-12-20', 'amount' => $amount, 'currency' => $currency, 'amount_base' => ($base === null) ? $amount : $base, 'description' => '');
}

function test_erp_order_credit_stays()
{
	pg_assert_same(10000, erp_order_credit_stays(-10000, 0, 10000), 'the sale is off the account, its receipt is not');
	pg_assert_same(10000, erp_order_credit_stays(0, 10000, 10000), 'the unpaid invoice still stands against the receipt');
	pg_assert_same(7000, erp_order_credit_stays(3000, 10000, 7000), 'a part of the payment was tied');
	pg_assert_same(0, erp_order_credit_stays(10000, 10000, 10000), 'the payment was never recorded');
	pg_assert_same(0, erp_order_credit_stays(0, 0, 10000), 'no credit');
	pg_assert_same(4000, erp_order_credit_stays(-4000, 0, 10000), 'less credit than was given');
	pg_assert_same(10000, erp_order_credit_stays(-500000, 0, 10000), 'other sales\' credit is left out');
}

function test_erp_order_credit_fitting()
{
	$ids = function ($receipts, $missing, $gap, $currency = 'TRY', $rate = 1.0) {
		return array_column(erp_order_credit_fitting($receipts, $missing, $gap, $currency, $rate), 'id');
	};
	$receipts = array(
		erp_order_credit_tie_test_receipt(9, 4000),
		erp_order_credit_tie_test_receipt(8, 25000),
		erp_order_credit_tie_test_receipt(7, 10000),
		erp_order_credit_tie_test_receipt(6, 7000),
	);

	pg_assert_same(array(7, 9, 6), $ids($receipts, 10000, 10000), 'the exact one first; more than the order took is left out');
	pg_assert_same(array(7, 6, 9), $ids($receipts, 10000, 7000), '30.00 went back in money: the receipt is of the whole payment');
	pg_assert_same(array(), $ids(array($receipts[1]), 10000, 10000), 'none fits');
	pg_assert_same(array(3), $ids(array(erp_order_credit_tie_test_receipt(3, 10000, 'EUR', 360000)), 10000, 10000, 'EUR', 35.0), 'in the order\'s currency');
	pg_assert_same(array(4), $ids(array(erp_order_credit_tie_test_receipt(4, 350000)), 10000, 10000, 'EUR', 35.0), 'collected in the home currency');
	pg_assert_same(array(), $ids($receipts, 10000, 10000, 'EUR', 0.0), 'no rate, no answer');
	pg_assert_same(5, count($ids(array_fill(0, 9, $receipts[0]), 10000, 10000)), 'a handful at most');
}

// A receipt is offered while no invoice has any of its money: an allocation of
// a closed period stays as a row, with what was taken back on a later one.
function test_erp_order_credit_offers_a_receipt_whose_allocation_was_taken_back()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE orders (id INTEGER, status)");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER, line_no INTEGER)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, account_id INTEGER, direction, doc_type, status, currency, exchange_rate, grand_total_base INTEGER)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER, cash_account_id INTEGER, account_id INTEGER, doc_date, direction, amount INTEGER, currency, amount_base INTEGER, doc_type, doc_id INTEGER, order_id INTEGER, description)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER, account_id INTEGER, direction, amount_base INTEGER, doc_type, doc_id INTEGER, held_deposit INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER, invoice_id INTEGER, account_txn_id INTEGER, doc_date, amount INTEGER)");
$pdo->exec("INSERT INTO orders VALUES (9, 'cancelled')");
foreach (array(1, 2, 3, 4) as $id) {
	$pdo->exec("INSERT INTO erp_cash_transactions VALUES ($id, 1, 5, '2026-11-0$id', 'in', 10000, 'EUR', 10000, 'collection', $id, 0, '')");
	$pdo->exec("INSERT INTO erp_account_transactions VALUES (7$id, 5, 'credit', 10000, 'collection', $id, 0)");
}
// 1: never allocated; 2: taken back whole; 3: in part; 4: put back.
$pdo->exec("INSERT INTO erp_settlements VALUES (1, 6, 72, '2026-11-10', 10000), (2, 6, 72, '2026-12-01', -10000),
	(3, 6, 73, '2026-11-10', 10000), (4, 6, 73, '2026-12-01', -4000),
	(5, 6, 74, '2026-11-10', 10000), (6, 6, 74, '2026-12-01', -10000), (7, 6, 74, '2027-01-01', 2500)");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has() { return true; }
function erp_overdue_column_exists() { return true; }
function erp_base_currency() { return 'EUR'; }
function erp_home_value($amount, $rate, $figures = array()) { return (int) round($amount * $rate); }
function erp_order_invoice_currency($order, $base) { return array('currency' => 'EUR', 'rate' => 1); }
function erp_order_invoice_account_id($order) { return 5; }
function erp_store_credit_refunded($order) { return 10000; }
function erp_store_credit_posted($order) { return array('amount' => 0, 'base' => 0); }
function erp_store_credit_receipts($order, $currency, $rate) { return array(); }
function erp_held_deposit_position($account) { return 0; }
function erp_held_deposit_ready() { return true; }
function erp_cheque_for_cash($id) { return null; }
function erp_cheque_allocation_refusal($cheque) { return ''; }
require $pg_dir . '/includes/erp/invoice_orders.php';
require $pg_dir . '/includes/erp/order_credit_tie.php';
$ids = array_map('intval', array_column(erp_order_credit_untied(9)['receipts'], 'id'));
sort($ids);
echo json_encode($ids);
PHP
	);

	pg_assert_same(array(1, 2), $run, 'never allocated, and taken back whole');
}

// The card asks; nothing in the step runs by itself, and a clerk without the
// cash right or a read-only accountant gets no button.
function test_erp_order_credit_step()
{
	$untied = array('account_id' => 5, 'stays' => 10000, 'receipts' => array(array('description' => 'POS 42', 'currency' => '') + erp_order_credit_tie_test_receipt(7, 10000)));

	$step = erp_order_credit_step($untied, true);
	pg_assert_same('ready', $step['state']);
	pg_assert_same('', $step['action'], 'the choice is the person\'s');
	pg_assert_same(array('receipt_tie:7'), array_column($step['choices'], 'action'));
	pg_assert_contains('POS 42', $step['choices'][0]['confirm'], 'what the receipt says of itself');
	pg_assert_same('edit_erp_account.php?id=5', $step['links'][0]['url']);
	pg_assert_same(false, isset(erp_order_flow_readonly_step($step)['choices']), 'read-only');

	$step = erp_order_credit_step($untied, false);
	pg_assert_same('blocked', $step['state'], 'without the cash right');
	pg_assert_same(array(), $step['choices']);

	$step = erp_order_credit_step(array('receipts' => array()) + $untied, true);
	pg_assert_same('blocked', $step['state'], 'no receipt fits');
	pg_assert_same(array(), $step['choices']);
}

// The refund says what stays on the account; the tie locks till, movement and
// account in the order of every ERP write and is one transaction with the entry.
function test_erp_order_credit_tie_is_wired()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	$given = strpos($screen, 'pg_credit_refund_cancelled_order($order_id');
	pg_assert_true(($given !== false) && (strpos($screen, 'erp_order_credit_message($order_id)', (int) $given) !== false), 'said after the refund');

	pg_assert_contains('erp_order_credit_untied($order_id)', erp_order_credit_tie_test_body('includes/erp/order_flow.php', 'erp_order_flow_state'));
	pg_assert_contains('erp_order_credit_tie(', erp_order_credit_tie_test_body('includes/erp/order_flow.php', 'erp_order_flow_run'));

	$body = erp_order_credit_tie_test_body('includes/erp/order_credit_tie.php', 'erp_order_credit_tie');
	$at = 0;

	foreach (array('= erp_order_invoice_lock(', 'erp_tx_begin()', "'erp_cash_accounts'", "'erp_cash_transactions'", "'erp_accounts'", 'erp_order_credit_untied(', 'AND order_id = 0', 'erp_store_credit_catch_up(', 'erp_tx_commit()', 'erp_order_invoice_lock($order_id, false)') as $step) {
		$found = strpos($body, $step, $at);
		pg_assert_true($found !== false, $step . ' in its place');
		$at = (int) $found;
	}
}
