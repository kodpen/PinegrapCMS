<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Closing a small remainder of an ERP invoice (includes/erp/remainder.php):
 * the limit as typed and shown in each kind of currency, what the limit is
 * compared with, the base value it is booked at, what one press writes, that
 * a second one writes nothing, and what taking it back turns round. The
 * writes run in a PHP process of their own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/php_run.php');

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/remainder.php');

// Runs $steps (PHP) against one account 3 with invoice 5 and hands back what
// was posted, allocated and answered. An entry dated today reads 'today', so
// the entry and that word are of one day.
function erp_remainder_test_run($case, $steps)
{
	$script = '$case = ' . var_export($case + array(
		'limit' => 500, 'direction' => 'sales', 'currency' => 'USD', 'rate' => 1, 'total' => 49995, 'total_base' => 49995,
		'paid' => array(49992), 'paid_base' => array(49992), 'locked' => '', 'fail' => '',
	), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('ERP_FX_ENABLED', 1);
$GLOBALS['case'] = $case;
$GLOBALS['ledger'] = array();
$GLOBALS['settled'] = array();
$GLOBALS['log'] = array();
$GLOBALS['rolled'] = 0;
foreach ($case['paid'] as $key => $amount) {
	$GLOBALS['settled'][$key + 1] = array('id' => $key + 1, 'amount' => $amount, 'amount_base' => $case['paid_base'][$key], 'txn' => 0);
}
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function escape($value) { return (string) $value; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { return ($name === 'erp_remainder_limit') ? (string) $GLOBALS['case']['limit'] : ''; }
function pg_base_move_erp_carried($code) { return false; }
function erp_lock_date() { return $GLOBALS['case']['locked']; }
function erp_locked($date) { return ($GLOBALS['case']['locked'] !== '') && ($date <= $GLOBALS['case']['locked']); }
function erp_lock_refusal($date) { return erp_locked($date) ? 'locked' : ''; }
function erp_lock_refused($message) {}
function erp_db_error() { return 'db'; }
function erp_tx_error() { return 'tx'; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { $GLOBALS['rolled']++; return true; }
function erp_lock_rows($table, array $ids) { return true; }
function paid() { return array_sum(array_column($GLOBALS['settled'], 'amount')); }
function status() { return (paid() >= $GLOBALS['case']['total']) ? 'paid' : ((paid() > 0) ? 'partially_paid' : 'issued'); }
function erp_invoice_returned_total($id) { return 0; }
function erp_invoice_open_amount($invoice) { return max(0, $GLOBALS['case']['total'] - paid()); }
function erp_account_post($movement)
{
	if ($GLOBALS['case']['fail'] === 'post') { return false; }
	$GLOBALS['ledger'][] = $movement;
	return 100 + count($GLOBALS['ledger']);
}
function erp_settle($data)
{
	$GLOBALS['settled'][9] = array('id' => 9, 'amount' => $data['amount'], 'amount_base' => $data['amount_base'], 'txn' => $data['account_txn_id']);
	return true;
}
function erp_unsettle($id) { unset($GLOBALS['settled'][$id]); return true; }
function erp_settlement_after_reopen($invoice_id, $currency, $by) { $GLOBALS['fx'][] = 'reopened'; return true; }
function erp_account_refresh_balance($id) { return true; }
function db_value($sql)
{
	if (strpos($sql, 'SELECT account_id FROM erp_invoices') !== false) { return 3; }
	if (strpos($sql, 'SELECT exchange_rate FROM erp_invoices') !== false) { return $GLOBALS['case']['rate']; }
	return 0;
}
function db_items($sql)
{
	if (strpos($sql, 'UNION ALL') !== false) { return array_map(function ($row) { return $row + array('doc_date' => $row['txn'] ? date('Y-m-d') : '2026-01-20'); }, array_values($GLOBALS['settled'])); }
	return (strpos($sql, 'SELECT s.amount FROM (SELECT') !== false) ? array_values($GLOBALS['settled']) : array();
}
function db_item($sql)
{
	$case = $GLOBALS['case'];
	if (strpos($sql, "t.doc_type = 'remainder'") !== false) {
		if (!isset($GLOBALS['settled'][9])) { return null; }
		return array('id' => 101, 'invoice_id' => 5, 'full_number' => 'INV-5', 'invoice_currency' => $case['currency'], 'settlement_id' => 9) + $GLOBALS['ledger'][0];
	}
	if (strpos($sql, 'SELECT id FROM erp_settlements') !== false) { return isset($GLOBALS['settled'][9]) ? array('id' => 9) : null; }
	if (strpos($sql, 'SUM(e.amount_base), 0) FROM erp_settlements') !== false) {
		return array('amount' => paid(), 'base' => array_sum(array_column($GLOBALS['settled'], 'amount_base')));
	}
	if (strpos($sql, 'AS returned') !== false || strpos($sql, 'parent_invoice_id') !== false) { return array('amount' => 0, 'base' => 0); }
	return array('id' => 5, 'account_id' => 3, 'direction' => $case['direction'], 'doc_type' => 'invoice', 'full_number' => 'INV-5', 'status' => status(), 'issue_date' => '2026-01-05',
		'currency' => $case['currency'], 'exchange_rate' => $case['rate'], 'exchange_rate_date' => '2026-01-05', 'exchange_rate_source' => 'manual',
		'grand_total' => $case['total'], 'grand_total_base' => $case['total_base'], 'paid_total' => paid());
}
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/remainder.php';
$answers = array();

PHP
	. $steps . <<<'PHP'

$entries = array();
foreach ($GLOBALS['ledger'] as $m) {
	$entries[] = implode(' ', array($m['kind'], $m['doc_type'], $m['doc_id'], $m['direction'], $m['amount'], $m['currency'], $m['amount_base'], ($m['doc_date'] === date('Y-m-d')) ? 'today' : $m['doc_date'], (int) ($m['reverses'] ?? 0)));
}
echo json_encode(array('answers' => $answers, 'ledger' => $entries, 'settled' => paid(), 'log' => count($GLOBALS['log']), 'rolled' => $GLOBALS['rolled']));
PHP;

	return pg_test_in_one(PG_TEST_ONE_DAY, function () use ($script) {
		return pg_test_php_run($script);
	});
}

function test_erp_remainder_limit_is_read_as_its_currency_writes_it()
{
	$point = array('decimal' => '.', 'thousands' => ',');
	$comma = array('decimal' => ',', 'thousands' => '.');

	foreach (array(
		array('', 'USD', $point, 0), array('0', 'EUR', $comma, 0),
		array('0.05', 'USD', $point, 5), array('1,250.50', 'USD', $point, 125050), array('1,250', 'USD', $point, 125000),
		array('0,05', 'TRY', $comma, 5), array('1.250,50', 'EUR', $comma, 125050), array('1.250', 'EUR', $comma, 125000), array('0.5', 'EUR', $comma, 50),
		array('50', 'JPY', $point, 5000), array('1,000', 'JPY', $point, 100000), array('0.50', 'JPY', $point, null), array('50.00', 'JPY', $point, 5000),
		array('0.500', 'KWD', $point, 50), array('1.250', 'KWD', $point, 125), array('0.005', 'KWD', $point, null),
		array('0.005', 'USD', $point, null), array('-1', 'USD', $point, null), array('5 USD', 'USD', $point, null), array('1e3', 'USD', $point, null),
		array('42949672.95', 'USD', $point, 4294967295), array('42949672.96', 'USD', $point, null), array(array('5'), 'USD', $point, null),
	) as $case) {
		pg_assert_same($case[3], erp_remainder_limit_read($case[0], $case[1], $case[2]), $case[1] . ' ' . json_encode($case[0]) . ' with ' . $case[2]['decimal']);
	}
}

function test_erp_remainder_limit_is_shown_as_its_currency_writes_it()
{
	$point = array('decimal' => '.', 'thousands' => ',');
	$comma = array('decimal' => ',', 'thousands' => '.');

	pg_assert_same('0.05', erp_remainder_limit_text(5, 'USD', $point));
	pg_assert_same('1.250,50', erp_remainder_limit_text(125050, 'EUR', $comma));
	pg_assert_same('1,000', erp_remainder_limit_text(100000, 'JPY', $point), 'no decimals');
	pg_assert_same('0.500', erp_remainder_limit_text(50, 'KWD', $point), 'three decimals');

	foreach (array('USD', 'JPY', 'KWD', 'TRY') as $code) {
		foreach (array($point, $comma) as $separators) {
			foreach (array(100, 5000, 125000, 123456700) as $minor) {
				pg_assert_same($minor, erp_remainder_limit_read(erp_remainder_limit_text($minor, $code, $separators), $code, $separators), 'a save without a change keeps ' . $minor . ' ' . $code);
			}
		}
	}
}

function test_erp_remainder_is_closed_only_at_or_under_the_limit()
{
	$base = erp_base_currency();
	$other = ($base === 'EUR') ? 'GBP' : 'EUR';
	$invoice = array('doc_type' => 'invoice', 'status' => 'partially_paid', 'currency' => $base, 'exchange_rate' => 1);

	pg_assert_same('', erp_remainder_refusal($invoice, 3, 5));
	pg_assert_same('', erp_remainder_refusal($invoice, 5, 5), 'at the limit');
	pg_assert_true(erp_remainder_refusal($invoice, 6, 5) !== '', 'above it');
	pg_assert_true(erp_remainder_refusal($invoice, 3, 0) !== '', 'no limit, no button');
	pg_assert_true(erp_remainder_refusal($invoice, 0, 5) !== '', 'nothing open');

	foreach (array('draft', 'paid', 'cancelled') as $status) {
		pg_assert_true(erp_remainder_refusal(array('status' => $status) + $invoice, 3, 5) !== '', $status);
	}

	pg_assert_true(erp_remainder_refusal(array('doc_type' => 'return') + $invoice, 3, 5) !== '', 'a return');

	$foreign = array('currency' => $other, 'exchange_rate' => '40.00000000') + $invoice;
	pg_assert_same('', erp_remainder_refusal($foreign, 3, 120), 'worth 1.20 at the booked rate');
	pg_assert_true(erp_remainder_refusal($foreign, 3, 119) !== '', 'compared in the base currency');
	pg_assert_true(erp_remainder_refusal(array('exchange_rate' => 0) + $foreign, 3, 500) !== '', 'no rate, no comparison');
}

function test_erp_remainder_books_what_is_left_of_the_base_total()
{
	// 100.01 at 1.0837 is 108.38; two receipts of 50.00 take 54.19 each (54.185).
	pg_assert_same(10838 - (2 * erp_to_base(5000, 1.0837)), erp_remainder_base(10838, array(5000, 5000), 1.0837));
	pg_assert_same(0, erp_remainder_base(1, array(5000), 1.0), 'never below 0');
}

function test_erp_remainder_goes_when_a_return_leaves_it_spare()
{
	pg_assert_true(erp_remainder_spare(49995, 3, 0), 'all of it came back');
	pg_assert_true(erp_remainder_spare(49995, 3, 49992), 'the money covers the rest');
	pg_assert_false(erp_remainder_spare(49995, 3, 49994), 'a cent came back, two are still missing');
	pg_assert_false(erp_remainder_spare(49995, 0, 0), 'no remainder');
}

function test_erp_remainder_one_entry_for_two_presses()
{
	$run = erp_remainder_test_run(array(), '$answers[] = erp_remainder_close(5, 1, 3); $answers[] = erp_remainder_close(5, 1, 3);');

	pg_assert_true($run['answers'][0]['success']);
	pg_assert_same(3, $run['answers'][0]['amount']);
	pg_assert_false($run['answers'][1]['success'], 'the second press');
	pg_assert_same(array('writeoff remainder 5 credit 3 USD 3 today 0'), $run['ledger']);
	pg_assert_same(49995, $run['settled'], 'nothing is open');
	pg_assert_same(1, $run['log'], 'one line in the audit trail');
}

function test_erp_remainder_supplier_side_is_a_debit()
{
	$run = erp_remainder_test_run(array('direction' => 'purchase'), '$answers[] = erp_remainder_close(5, 1);');

	pg_assert_same(array('writeoff remainder 5 debit 3 USD 3 today 0'), $run['ledger']);
}

function test_erp_remainder_foreign_invoice_makes_no_exchange_difference()
{
	// 100.03 EUR at 1.085 is 108.53; 100.00 came at the same rate (108.50).
	$same = erp_remainder_test_run(array('currency' => 'EUR', 'rate' => '1.08500000', 'total' => 10003, 'total_base' => 10853, 'paid' => array(10000), 'paid_base' => array(10850)),
		'$answers[] = erp_remainder_close(5, 1);');
	pg_assert_same(array('writeoff remainder 5 credit 3 EUR 3 today 0'), $same['ledger'], 'the remainder alone');

	// Received at 1.10: 1.50 is the receipt's own difference, not a cent more.
	$other = erp_remainder_test_run(array('currency' => 'EUR', 'rate' => '1.08500000', 'total' => 10003, 'total_base' => 10853, 'paid' => array(10000), 'paid_base' => array(11000)),
		'$answers[] = erp_remainder_close(5, 1);');
	pg_assert_same(array('writeoff remainder 5 credit 3 EUR 3 today 0', 'fx_diff fx_diff 5 debit 150 USD 150 today 0'), $other['ledger']);
}

function test_erp_remainder_taken_back_turns_the_entry_round_once()
{
	$run = erp_remainder_test_run(array(), '$answers[] = erp_remainder_close(5, 1); $answers[] = erp_remainder_take_back(9, 1); $answers[] = erp_remainder_take_back(9, 1);');

	pg_assert_same(array(true, true, false), array_column($run['answers'], 'success'));
	pg_assert_same(array('writeoff remainder 5 credit 3 USD 3 today 0', 'writeoff cancel 5 debit 3 USD 3 today 101'), $run['ledger']);
	pg_assert_same(49992, $run['settled'], 'the invoice asks for it again');
}

function test_erp_remainder_refuses_before_it_writes()
{
	foreach (array(
		'the period is closed' => array('locked' => '2999-12-31'),
		'above the limit' => array('limit' => 2),
		'switched off' => array('limit' => 0),
		'the entry could not be written' => array('fail' => 'post'),
	) as $why => $case) {
		$run = erp_remainder_test_run($case, '$answers[] = erp_remainder_close(5, 1);');
		pg_assert_false($run['answers'][0]['success'], $why);
		pg_assert_true($run['answers'][0]['error'] !== '', $why . ' is said');
		pg_assert_same(array(), $run['ledger'], $why);
		pg_assert_same(0, $run['log'], $why);
	}

	$changed = erp_remainder_test_run(array(), '$answers[] = erp_remainder_close(5, 1, 7);');
	pg_assert_same(array(), $changed['ledger'], 'the question named another amount');
}

function test_erp_remainder_is_a_cost_of_the_profit_report()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

	$figures = erp_profit_finish(array('sales' => 1000, 'purchase_costs' => 100, 'expenses' => 50, 'given_up' => 3) + erp_profit_blank());
	pg_assert_same(847, $figures['net'], 'what was given up comes off the profit');
	pg_assert_same(1000, $figures['revenue'], 'and not off the sales');
	pg_assert_same(853, erp_profit_finish(array('sales' => 1000, 'purchase_costs' => 100, 'expenses' => 50, 'given_up' => -3) + erp_profit_blank())['net'], 'a supplier\'s is income');

	$report = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
	pg_assert_contains('erp_remainder_profit($totals, $months, $from, $to);', $report, 'the report reads them');
	pg_assert_same(2, substr_count($report, "lang('Small remainders given up')"), 'the workbook\'s summary and its months');
}

function test_erp_remainder_is_taken_back_with_its_allocation()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
	$at = strpos($source, 'function erp_settlement_remove(');
	$body = substr($source, $at, strpos($source, 'erp_tx_begin()', $at) - $at);
	pg_assert_contains('return erp_remainder_take_back($settlement_id, $created_by);', $body, 'before the plain removal, which would leave the credit on the account');

	pg_assert_contains('erp_remainder_after_return($parent_id, $created_by)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/returns.php'), 'a return asks');
}

function test_erp_remainder_earns_no_late_fee()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

	pg_assert_contains('erp_remainder_late_fee_sql($ids)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php'));
	pg_assert_contains("IF(t.doc_type = 'remainder', '1000-01-01', s.doc_date)", erp_remainder_late_fee_sql('5'));

	$gone = array(array('date' => '2026-01-10', 'amount' => 99500), array('date' => '1000-01-01', 'amount' => 500));
	pg_assert_same(0, erp_late_fee_for_invoice(100000, '2026-01-15', $gone, '', '2026-06-15', 5.0)['fee'], '5.00 given up in June costs nothing for the days before');
}
