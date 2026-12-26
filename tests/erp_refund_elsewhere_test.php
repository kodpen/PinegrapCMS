<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The money of a refund taken off the other invoice it paid
 * (includes/erp/refund_elsewhere.php): how much comes off which allocation,
 * what is left alone, a closed period, a second press, and the notes on the
 * invoice and on the account. The writes run in a PHP process of their own
 * with a fake db layer.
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

// Allocation 30: 40.00 of receipt 21 on invoice 7 of account 3.
function erp_refund_elsewhere_test_run($case, $steps)
{
	return pg_test_php_run('$case = ' . var_export($case + array(
		'currency' => 'USD', 'rate' => 1, 'amount' => 4000, 'date' => '2026-10-02', 'locked' => '', 'bounced' => false, 'status' => 'paid', 'fail' => '',
	), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('ERP_FX_ENABLED', 1);
$GLOBALS['case'] = $case;
$GLOBALS['row'] = array('id' => 30, 'invoice_id' => 7, 'account_txn_id' => 11, 'cash_id' => 21, 'cash_account_id' => 1, 'source_type' => 'collection', 'doc_date' => $case['date'],
	'amount' => $case['amount'], 'currency' => $case['currency'], 'exchange_rate' => $case['rate'], 'account_id' => 3, 'full_number' => 'INV-7', 'status' => $case['status']);
$GLOBALS['log'] = array();
$GLOBALS['fx'] = 0;
$GLOBALS['locks'] = array();
$GLOBALS['tx'] = array(0, 0, 0);
$GLOBALS['base'] = null;
$GLOBALS['paid'] = array();
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function escape($value) { return (string) $value; }
function pg_send_to_url($fallback = '') { return $GLOBALS['case']['send_to'] ?? $fallback; }
function get_token_field() { return '<input name="token">'; }
function prepare_form_data_for_output($value) { return $value; }
function pg_base_move_erp_carried($code) { return false; }
function erp_lock_date() { return $GLOBALS['case']['locked']; }
function erp_locked($date) { return (erp_lock_date() !== '') && ($date <= erp_lock_date()); }
function erp_can_record_receipt() { return true; }
function erp_db_error() { return 'db'; }
function erp_tx_error() { return 'tx'; }
function erp_tx_begin() { $GLOBALS['tx'][0]++; return true; }
function erp_tx_commit() { $GLOBALS['tx'][1]++; return true; }
function erp_tx_rollback() { $GLOBALS['tx'][2]++; return true; }
function erp_lock_rows($table, array $ids) { $GLOBALS['locks'][$table] = array_values($ids); return $GLOBALS['case']['fail'] !== $table; }
function erp_receipt_series_lock($doc_kind, $date) { $GLOBALS['locks']['series'] = array($doc_kind, $date); return true; }
function erp_cheque_for_cash($id) { return array('id' => $id); }
function erp_cheque_allocation_refusal($cheque) { return $GLOBALS['case']['bounced'] ? 'bounced' : ''; }
function erp_settle($data) { $GLOBALS['row']['amount'] = $data['amount']; $GLOBALS['row']['doc_date'] = $data['doc_date']; $GLOBALS['base'] = $data['amount_base']; return true; }
function erp_unsettle($id) { $GLOBALS['row'] = null; return true; }
function erp_settlement_after_reopen($invoice_id, $currency, $by) { $GLOBALS['fx']++; return true; }
function erp_post_receipt($data) { $GLOBALS['paid'][] = $data['amount']; return array('success' => $GLOBALS['case']['fail'] !== 'post', 'cash_id' => 50, 'error' => 'refused'); }
function db_value($sql) { return ''; }
function db_item($sql) { return null; }
function db_items($sql) { return ((strpos($sql, 'FROM erp_settlements') !== false) && ($GLOBALS['row'] !== null)) ? array($GLOBALS['row']) : array(); }
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/over_allocated.php';
require $pg_dir . '/includes/fn/refund_money_elsewhere.php';
require $pg_dir . '/includes/erp/refund_elsewhere.php';
$take = function ($amount) { return array(array('settlement' => 30, 'id' => 7, 'full_number' => 'INV-7', 'amount' => $amount, 'currency' => $GLOBALS['case']['currency'])); };
$answers = array();

PHP
	. $steps . <<<'PHP'

echo json_encode(array('answers' => $answers, 'row' => $GLOBALS['row'], 'base' => $GLOBALS['base'], 'log' => $GLOBALS['log'], 'fx' => $GLOBALS['fx'],
	'locks' => array_keys($GLOBALS['locks']), 'tx' => $GLOBALS['tx'], 'paid' => $GLOBALS['paid']));
PHP
	);
}

function test_erp_refund_elsewhere_lowers_the_allocation()
{
	$run = erp_refund_elsewhere_test_run(array(), '$answers[] = erp_refund_elsewhere_free($take(1500), 1007, 2);');

	pg_assert_same(true, $run['answers'][0]['success'] ?? json_encode($run));
	pg_assert_same(array(2500, 2500), array($run['row']['amount'], $run['base']), '25.00 of the 40.00 stays on INV-7');
	pg_assert_same(array('erp_cash_accounts', 'erp_cash_transactions', 'erp_invoices', 'erp_accounts', 'erp_account_transactions'), $run['locks'], 'in the order every step takes them');
	pg_assert_same(array(1, 1, 0), $run['tx']);
	pg_assert_same(1, $run['fx']);
	pg_assert_same(1, count($run['log']));

	foreach (array('INV-7', '15.00', '#1007', '#21') as $part) {
		pg_assert_contains($part, $run['log'][0]);
	}

	$whole = erp_refund_elsewhere_test_run(array(), '$answers[] = erp_refund_elsewhere_free($take(4000), 1007, 2);');
	pg_assert_same(null, $whole['row'], 'nothing left: the allocation goes');
}

function test_erp_refund_elsewhere_never_more_than_stands_there()
{
	$run = erp_refund_elsewhere_test_run(array('amount' => 1000), '$answers[] = erp_refund_elsewhere_free($take(4000), 1007); $answers[] = erp_refund_elsewhere_free($take(4000), 1007);');

	pg_assert_same(1000, $run['answers'][0]['rows'][0]['over'] ?? json_encode($run));
	pg_assert_same(false, $run['answers'][1]['success'], 'the second one finds nothing');
	pg_assert_same(1, count($run['log']));

	foreach (array(array('bounced' => true), array('status' => 'cancelled')) as $case) {
		$left = erp_refund_elsewhere_test_run($case, '$answers[] = erp_refund_elsewhere_free($take(4000), 1007);');
		pg_assert_same(array(false, 4000), array($left['answers'][0]['success'], $left['row']['amount']));
	}

	$failed = erp_refund_elsewhere_test_run(array('fail' => 'erp_invoices'), '$answers[] = erp_refund_elsewhere_free($take(4000), 1007);');
	pg_assert_same(array(false, 4000, array(1, 0, 1), array()), array($failed['answers'][0]['success'], $failed['row']['amount'], $failed['tx'], $failed['log']));
}

function test_erp_refund_elsewhere_in_other_currencies()
{
	$euro = erp_refund_elsewhere_test_run(array('currency' => 'EUR', 'rate' => 1.1), '$answers[] = erp_refund_elsewhere_free($take(1000), 1007);');
	pg_assert_same(array(3000, 3300), array($euro['row']['amount'], $euro['base']), 'the rest at the receipt\'s rate');

	$yen = erp_refund_elsewhere_test_run(array('currency' => 'JPY', 'rate' => 0.0067, 'amount' => 400000), '$answers[] = erp_refund_elsewhere_free($take(150000), 1007);');
	pg_assert_same(array(250000, 1675), array($yen['row']['amount'], $yen['base']));
	pg_assert_contains('1,500', $yen['log'][0]);
}

// A filed day reads as it was filed: the allocation stays, whoever asks.
function test_erp_refund_elsewhere_in_a_closed_period()
{
	$run = erp_refund_elsewhere_test_run(array('locked' => '2026-10-31'), '$answers[] = erp_refund_elsewhere_free($take(1500), 1007);');

	pg_assert_same(false, $run['answers'][0]['success'] ?? json_encode($run));
	pg_assert_same(array(4000, '2026-10-02'), array($run['row']['amount'], $run['row']['doc_date']));
	pg_assert_same(array(), $run['log']);

	$open = erp_refund_elsewhere_test_run(array('locked' => '2026-10-01'), '$answers[] = erp_refund_elsewhere_free($take(1500), 1007);');
	pg_assert_same(2500, $open['row']['amount'], 'the first open day is open');
}

function test_erp_refund_elsewhere_a_press_asks_again()
{
	$run = erp_refund_elsewhere_test_run(array(), '$answers[] = erp_refund_elsewhere_free($take(4000), 1007, 2, function () use ($take) { return $take(1000); });
$answers[] = erp_refund_elsewhere_free($take(4000), 1007, 2, function () use ($take) { return $take(4000); });');

	pg_assert_same(false, $run['answers'][0]['success'] ?? json_encode($run), 'another figure under the locks');
	pg_assert_contains('has changed', $run['answers'][0]['error']);
	pg_assert_same(true, $run['answers'][1]['success']);
}

// A payment recorded as the refund and the allocation: both or neither.
function test_erp_refund_elsewhere_with_the_payment()
{
	$run = erp_refund_elsewhere_test_run(array(), '$answers[] = erp_refund_elsewhere_pay($take(4000), 1007, array("amount" => 10000, "cash_account_id" => 2, "created_by" => 4));');
	pg_assert_same(array(true, array(10000), null, array(1, 1, 0)), array($run['answers'][0]['success'] ?? json_encode($run), $run['paid'], $run['row'], $run['tx']));

	$refused = erp_refund_elsewhere_test_run(array('fail' => 'post'), '$answers[] = erp_refund_elsewhere_pay($take(4000), 1007, array("amount" => 10000, "cash_account_id" => 2, "created_by" => 4));');
	pg_assert_same(array(false, 4000, array()), array($refused['answers'][0]['success'], $refused['row']['amount'], $refused['log']));
}

function test_erp_refund_elsewhere_notes()
{
	$run = erp_refund_elsewhere_test_run(array(), <<<'PHP'
$note = array('order_id' => 12, 'order_number' => '1007', 'waits' => false, 'invoice_id' => 7, 'full_number' => 'INV-7', 'account_id' => 3, 'amount' => 4000, 'currency' => 'USD', 'free' => 4000, 'locked' => '');
$answers[] = erp_refund_elsewhere_html(array($note), true, true);
$answers[] = erp_refund_elsewhere_html(array($note), false, true);
$answers[] = erp_refund_elsewhere_html(array(array('waits' => true) + $note), false, false);
$answers[] = erp_refund_elsewhere_html(array(), true, true);
$answers[] = erp_refund_elsewhere_pressed(array('refund_elsewhere' => '12:7:4000'));
$answers[] = erp_refund_elsewhere_pressed(array('refund_elsewhere' => '12:7'));
$answers[] = erp_refund_elsewhere_pressed(array('refund_elsewhere' => array('12:7:4000')));
$answers[] = erp_refund_elsewhere_html(array(array('free' => 0, 'locked' => 'Books are closed.') + $note), false, true);
$answers[] = erp_refund_elsewhere_html(array(array('free' => 1500, 'locked' => 'Books are closed.') + $note), false, true);
PHP
	);
	$html = $run['answers'] ?? array(json_encode($run), '', '');

	pg_assert_contains('value="12:7:4000"', $html[0]);
	pg_assert_contains('#1007', $html[0]);
	pg_assert_contains('40.00', $html[0]);
	pg_assert_contains('data-confirm-content', $html[0]);
	pg_assert_contains('edit_erp_invoice.php?id=7', $html[0], 'the account names the invoice');
	pg_assert_true(strpos($html[1], 'edit_erp_invoice.php?id=7') === false, 'the invoice itself does not');
	pg_assert_true(strpos($html[2], '<button') === false, 'no button without the right');
	pg_assert_contains('cancelled by the customer', $html[2]);
	pg_assert_same('', $html[3]);
	pg_assert_same(array(12, 7, 4000), $html[4]);
	pg_assert_same(null, $html[5]);
	pg_assert_same(null, $html[6]);
	pg_assert_contains(' disabled aria-describedby="erp_refund_elsewhere_locked_12_7"', $html[7], 'a closed period: the button says why it is off');
	pg_assert_contains('id="erp_refund_elsewhere_locked_12_7">Books are closed.', $html[7]);
	pg_assert_true(strpos($html[7], 'data-confirm-content') === false);
	pg_assert_contains('value="12:7:1500"', $html[8], 'only the open part is taken off');
	pg_assert_contains('15.00', $html[8]);
	pg_assert_contains('Books are closed.', $html[8]);
}

function test_erp_refund_elsewhere_form_keeps_send_to()
{
	$steps = '$answers[] = erp_refund_elsewhere_form(5, "invoice");';
	$list = '/pinegrap/erp_invoices.php?account_id=5&bucket=31_60';
	$direct = erp_refund_elsewhere_test_run(array(), $steps);
	$from_list = erp_refund_elsewhere_test_run(array('send_to' => $list), $steps);

	pg_assert_contains('action="edit_erp_account.php"', $direct['answers'][0] ?? json_encode($direct), 'opened directly');
	pg_assert_contains('action="edit_erp_account.php?send_to=' . urlencode($list) . '"', $from_list['answers'][0] ?? json_encode($from_list), 'opened from a filtered list');
}
