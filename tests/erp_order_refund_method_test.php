<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the method "Record the refund" opens the payment form with
 * (erp_order_flow_reverse_steps(), includes/erp/order_flow.php): the one the
 * order's money came in with, less what went back by it. The step runs on SQLite in a PHP process of its
 * own, on a cancelled order whose invoice is cancelled too.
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

// Order 9 with invoice 5 of 100.00 on account 3. $receipts: method, amount,
// 'order' (recorded for the order) or 'invoice' (allocated to its invoice).
// $refunds: method, amount already paid back from the order's card.
// Returns the method and the amount in the button's link.
function erp_order_refund_method_test_run(array $receipts, array $order = array(), $status = 'cancelled', array $refunds = array())
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$receipts = ' . var_export($receipts, true) . '; $refunds = ' . var_export($refunds, true) . '; $order = ' . var_export($order + array(
		'id' => 9, 'order_number' => '1009', 'status' => 'cancelled', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'refund_status' => '', 'refunded_amount' => 0,
	), true) . '; $status = ' . var_export($status, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('ERP_FX_ENABLED', 1);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, account_id INTEGER, grand_total INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER, order_id INTEGER, direction TEXT, doc_type TEXT, doc_id INTEGER, doc_date TEXT, amount INTEGER, amount_base INTEGER, currency TEXT, exchange_rate TEXT, payment_method TEXT)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER, account_id INTEGER, kind TEXT, direction TEXT, doc_type TEXT, doc_id INTEGER, amount INTEGER, amount_base INTEGER, currency TEXT, exchange_rate TEXT)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER, invoice_id INTEGER, account_txn_id INTEGER, account_id INTEGER, doc_date TEXT, amount INTEGER, amount_base INTEGER, created_at INTEGER)");
$pdo->exec("CREATE TABLE currencies (id INTEGER, name, code, base)");
$pdo->exec("INSERT INTO erp_invoices VALUES (5, 9, 3, 10000, '$status')");
foreach ($receipts as $i => $r) {
	$id = 40 + $i;
	$pdo->exec("INSERT INTO erp_cash_transactions VALUES ($id, " . (($r[2] === 'order') ? 9 : 0) . ", 'in', 'collection', $id, '2026-11-1$i', {$r[1]}, {$r[1]}, 'USD', '1', '{$r[0]}')");
	$pdo->exec("INSERT INTO erp_account_transactions VALUES (" . (70 + $i) . ", 3, 'collection', 'credit', 'collection', $id, {$r[1]}, {$r[1]}, 'USD', '1')");
	if ($r[2] === 'invoice') { $pdo->exec("INSERT INTO erp_settlements VALUES (" . ($i + 1) . ", 5, " . (70 + $i) . ", 3, '2026-11-1$i', {$r[1]}, {$r[1]}, 0)"); }
}
foreach ($refunds as $i => $r) { $pdo->exec("INSERT INTO erp_cash_transactions VALUES (" . (60 + $i) . ", 9, 'out', 'payment', " . (60 + $i) . ", '2026-11-2$i', {$r[1]}, {$r[1]}, 'USD', '1', '{$r[0]}')"); }
// Without a receipt that names the order, the account's credit stands in.
if (!$receipts) { $pdo->exec("INSERT INTO erp_account_transactions VALUES (70, 3, 'opening', 'credit', 'opening', 0, 10000, 10000, 'USD', '1')"); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function prepare_form_data_for_output($value) { return $value; }
function pg_schema_has() { return false; }
function pg_config_text($name) { return ''; }
function pg_base_move_erp_carried($code) { return false; }
function pg_cash_rounding_of($ids) { return array(); }
// No deposit is marked here.
function erp_overdue_column_exists($table = '', $column = '') { return $column !== 'held_deposit'; }
function erp_lock_refusal($date) { return ''; }
// The invoice is of one order.
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total($id) { return $GLOBALS['status'] === 'cancelled' ? 0 : ($GLOBALS['order']['returned'] ?? 10000); }
function erp_invoice_returns($id) { return ($GLOBALS['status'] === 'cancelled') ? array() : array(array('id' => 6, 'full_number' => 'R-6')); }
function erp_store_credit_posted($id) { return array('amount' => 0, 'base' => 0); }
require_once $pg_dir . '/includes/fn/order_currency.php';
require_once $pg_dir . '/includes/erp/money.php';
require_once $pg_dir . '/includes/erp/fx.php';
require_once $pg_dir . '/includes/erp/held_deposit.php';
require_once $pg_dir . '/includes/fn/erp_settled.php';
require_once $pg_dir . '/includes/fn/erp_notice_texts.php';
require_once $pg_dir . '/includes/fn/refund_money_elsewhere.php';
foreach (array('settlement' => array('erp_order_money_rows'), 'cash_rounding' => array('erp_cash_rounding_exact_rows')) as $file => $names) {
	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'), $m);
		eval($m[0]);
	}
}
$flow = file_get_contents($pg_dir . '/includes/erp/order_flow.php');
preg_match_all('/^function (\w+)\(.*?^\}/ms', $flow, $all);
foreach ($all[0] as $i => $body) {
	if ($all[1][$i] === 'erp_order_flow_can_cash') { $body = 'function erp_order_flow_can_cash() { return empty($GLOBALS["order"]["no_cash_right"]); }'; }
	if ($all[1][$i] === 'erp_order_flow_refund_uncovered') { $body = 'function erp_order_flow_refund_uncovered() { return $GLOBALS["order"]["uncovered"]; }'; }
	eval($body);
}
$steps = erp_order_flow_reverse_steps($order, array('id' => 5, 'order_id' => 9, 'account_id' => 3, 'full_number' => 'A-5', 'issue_date' => '2026-11-05', 'status' => $status,
	'doc_type' => 'invoice', 'currency' => 'USD', 'exchange_rate' => '1', 'grand_total' => 10000, 'grand_total_base' => 10000, 'edoc_status' => 'none'), array(), '');
parse_str((string) parse_url($steps['money']['goto']['url'] ?? '', PHP_URL_QUERY), $query);
echo json_encode(isset($query['method']) ? array($query['method'], (int) $query['amount']) : $steps);
PHP
	);
}

function erp_order_refund_method_test_check($expected, array $receipts, $label, array $order = array(), $status = 'cancelled', array $refunds = array())
{
	$run = erp_order_refund_method_test_run($receipts, $order, $status, $refunds);

	if ($run === null) {
		pg_assert_true(true, 'no SQLite, or PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_erp_order_refund_opens_with_the_receipts_method()
{
	foreach (array('transfer', 'card', 'cash', 'cheque', 'other') as $method) {
		erp_order_refund_method_test_check(array($method, 10000), array(array($method, 10000, 'order')), $method);
	}

	erp_order_refund_method_test_check(array('cash', 10000), array(array('cash', 10000, 'order')), 'the receipt goes before the order\'s own card', array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1'));
	erp_order_refund_method_test_check(array('transfer', 10000), array(array('transfer', 10000, 'invoice')), 'allocated to an invoice taken back by a return', array(), 'paid');
}

function test_erp_order_refund_without_a_receipt_goes_by_the_orders_method()
{
	erp_order_refund_method_test_check(array('cash', 10000), array(), 'offline');
	erp_order_refund_method_test_check(array('card', 10000), array(), 'a card', array('payment_method' => 'Credit/Debit Card'));
}

// The form takes one method: the one most of the money came in with, of two
// alike the later receipt's.
function test_erp_order_refund_of_two_receipts_opens_with_the_larger_ones_method()
{
	erp_order_refund_method_test_check(array('transfer', 10000), array(array('transfer', 7000, 'order'), array('cash', 3000, 'order')), 'the larger, though older');
	erp_order_refund_method_test_check(array('cash', 10000), array(array('cash', 3000, 'order'), array('transfer', 4000, 'order'), array('cash', 3000, 'order')), 'added up by method');
	erp_order_refund_method_test_check(array('card', 10000), array(array('transfer', 5000, 'order'), array('card', 5000, 'order')), 'alike: the later one');
}

// What went back already counts against the method it went back by, so the
// next refund opens with the one whose money is still here.
function test_erp_order_refund_of_the_rest_opens_with_the_method_still_owed()
{
	$receipts = array(array('transfer', 7000, 'order'), array('cash', 3000, 'order'));

	erp_order_refund_method_test_check(array('cash', 3000), $receipts, 'the transfer went back', array(), 'cancelled', array(array('transfer', 7000)));
	erp_order_refund_method_test_check(array('transfer', 7000), $receipts, 'the cash went back', array(), 'cancelled', array(array('cash', 3000)));
	erp_order_refund_method_test_check(array('cash', 2000), $receipts, 'in two payments', array(), 'cancelled', array(array('transfer', 7000), array('cash', 1000)));
	erp_order_refund_method_test_check(array('transfer', 6000), array(array('transfer', 10000, 'invoice')), 'part of it handed back in cash', array(), 'paid', array(array('cash', 4000)));
}

// A refund a cent over the return invoice of the same pieces asked for a
// second one, and the money step waited for it.
function test_erp_order_refund_covered_by_its_pieces_goes_on_to_the_money()
{
	$receipts = array(array('transfer', 10000, 'order'));

	erp_order_refund_method_test_check(array('transfer', 6000), $receipts, 'no piece is without its return invoice', array('status' => 'complete', 'returned' => 6000, 'refunded_amount' => 6001, 'uncovered' => 0), 'paid');
	$run = erp_order_refund_method_test_run($receipts, array('status' => 'complete', 'returned' => 6000, 'refunded_amount' => 6500, 'uncovered' => 500), 'paid');

	if ($run !== null) {
		pg_assert_contains('add_erp_return.php?invoice_id=5', json_encode($run, JSON_UNESCAPED_SLASHES), 'a real extra amount is told');
	}
}

// Who may not record the payment out reads that the refund was made, too.
function test_erp_order_refund_marked_on_the_order_is_told_without_the_cash_right()
{
	$receipts = array(array('cash', 10000, 'order'));
	$told = 'On the order the refund is marked as processed.';
	$run = erp_order_refund_method_test_run($receipts, array('no_cash_right' => true, 'refund_status' => 'refunded'));

	if ($run !== null) {
		pg_assert_same('blocked', $run['money']['state'], 'the step still waits for the cash right');
		pg_assert_contains($told, $run['money']['reason'], 'the refund was made');
		$run = erp_order_refund_method_test_run($receipts, array('no_cash_right' => true, 'refund_status' => 'manual_required'));
		pg_assert_true(strpos($run['money']['reason'], $told) === false, 'nothing is said of a refund that waits');
	}
}
