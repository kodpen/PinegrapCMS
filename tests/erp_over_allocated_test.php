<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The money a return leaves on an ERP invoice
 * (includes/erp/over_allocated.php): how much of it is named, on which
 * receipts, what a press takes off, that the ledger, the balance and the till
 * stay as they were, and that a second press writes nothing. The presses run
 * in a PHP process of their own with a fake db layer.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/open_deposits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/over_allocated.php');

function erp_over_allocated_test_row($id, $date, $amount, $type = 'collection', $stays = false)
{
	return array('id' => $id, 'account_txn_id' => $id + 10, 'cash_id' => $id + 20, 'doc_date' => $date, 'amount' => $amount, 'source_type' => $type, 'stays' => $stays);
}

// Invoice 5 of account 3 with its allocations; $steps (PHP) presses.
function erp_over_allocated_test_run($case, $steps)
{
	return pg_test_php_run('$case = ' . var_export($case + array(
		'total' => 100000, 'returned' => 70000, 'waiting' => 20000, 'currency' => 'USD', 'rate' => 1, 'receipt_rate' => 1, 'status' => 'paid',
		'direction' => 'sales', 'locked' => '', 'bounced' => 0, 'rows' => array(array('2026-10-02', 50000, 'collection')),
	), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('ERP_FX_ENABLED', 1);
$GLOBALS['case'] = $case;
$GLOBALS['posted'] = 0;
$GLOBALS['log'] = array();
$GLOBALS['fx'] = 0;
$GLOBALS['locks'] = array();
$GLOBALS['begun'] = array(0, 0, 0);
$GLOBALS['settled'] = array();
$GLOBALS['tied'] = array();
foreach ($case['rows'] as $key => $row) {
	$GLOBALS['settled'][$key + 1] = array('id' => $key + 1, 'account_txn_id' => $key + 11, 'cash_id' => $key + 21, 'doc_date' => $row[0], 'amount' => $row[1],
		'amount_base' => (int) round($row[1] * $case['receipt_rate']), 'source_type' => $row[2], 'currency' => $row[3] ?? $case['currency'], 'exchange_rate' => $case['receipt_rate']);
}
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function escape($value) { return (string) $value; }
function pg_base_move_erp_carried($code) { return false; }
function erp_lock_refusal($date) { return (($GLOBALS['case']['locked'] !== '') && ($date <= $GLOBALS['case']['locked'])) ? 'locked ' . $date : ''; }
function erp_db_error() { return 'db'; }
function erp_tx_error() { return 'tx'; }
function erp_tx_begin() { $GLOBALS['begun'][0]++; return true; }
function erp_tx_commit() { $GLOBALS['begun'][1]++; return true; }
function erp_tx_rollback() { $GLOBALS['begun'][2]++; return true; }
function erp_lock_rows($table, array $ids) { $GLOBALS['locks'][] = $table; return true; }
function erp_account_post($movement) { $GLOBALS['posted']++; return 1; }
function erp_cash_post($movement) { $GLOBALS['posted']++; return 1; }
function erp_account_refresh_balance($id) { $GLOBALS['posted']++; return true; }
function erp_cheque_for_cash($id) { return array('id' => $id); }
function erp_cheque_allocation_refusal($cheque) { return ($cheque['id'] === $GLOBALS['case']['bounced']) ? 'bounced' : ''; }
function erp_invoice_returned_total($id) { return $GLOBALS['case']['returned']; }
function paid() { return array_sum(array_column($GLOBALS['settled'], 'amount')); }
// What waits is on the account: it goes down by what became unallocated.
function erp_account_open_deposits($account_id, $currency, $is_sales)
{
	$gone = array_sum(array_column($GLOBALS['case']['rows'], 1)) - paid();
	return array('total' => $GLOBALS['case']['waiting'], 'named' => min($GLOBALS['case']['waiting'], $gone), 'count' => 0, 'rows' => array());
}
function erp_settle($data)
{
	foreach ($GLOBALS['settled'] as $id => $row) {
		if ($row['account_txn_id'] === $data['account_txn_id']) {
			$GLOBALS['settled'][$id] = array('amount' => $data['amount'], 'amount_base' => $data['amount_base'], 'doc_date' => $data['doc_date']) + $row;
			return true;
		}
	}
	return false;
}
function erp_overdue_column_exists($table, $column) { return true; }
function erp_query($sql) { $GLOBALS['tied'][] = preg_replace('/\s+/', ' ', $sql); return true; }
function erp_unsettle($id) { unset($GLOBALS['settled'][$id]); return true; }
function erp_settlement_after_reopen($invoice_id, $currency, $by) { $GLOBALS['fx']++; return true; }
function db_value($sql) { return (strpos($sql, 'SELECT account_id FROM erp_invoices') !== false) ? 3 : 0; }
function db_item($sql)
{
	$case = $GLOBALS['case'];
	return array('id' => 5, 'account_id' => 3, 'direction' => $case['direction'], 'doc_type' => 'invoice', 'status' => $case['status'], 'currency' => $case['currency'],
		'exchange_rate' => $case['rate'], 'full_number' => 'INV-5', 'grand_total' => $case['total'], 'paid_total' => paid());
}
function db_items($sql)
{
	if (strpos($sql, 'c.cash_account_id') !== false) {
		$rows = array();
		foreach ($GLOBALS['settled'] as $row) {
			if (in_array($row['source_type'], array('collection', 'payment'), true) && ((strpos($sql, 'AND t.id =') === false) || (strpos($sql, "AND t.id = '" . $row['account_txn_id'] . "'") !== false))) {
				$rows[] = array('id' => $row['account_txn_id'], 'cash_id' => $row['cash_id'], 'cash_account_id' => 1);
			}
		}
		return $rows;
	}
	return (strpos($sql, 'FROM currencies') !== false) ? array() : array_values($GLOBALS['settled']);
}
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/over_allocated.php';
$answers = array();
$over = function () { $o = erp_over_allocated(db_item('')); return array($o['over'], $o['free']); };

PHP
	. $steps . <<<'PHP'

echo json_encode(array('answers' => $answers, 'left' => array_map(function ($row) { return array($row['amount'], $row['amount_base']); }, $GLOBALS['settled']),
	'posted' => $GLOBALS['posted'], 'log' => $GLOBALS['log'], 'tied' => $GLOBALS['tied'], 'fx' => $GLOBALS['fx'], 'locks' => $GLOBALS['locks'], 'tx' => $GLOBALS['begun']));
PHP
	);
}

function test_erp_over_allocated_excess_is_money_beyond_what_is_asked()
{
	pg_assert_same(20000, erp_over_allocated_excess(array(erp_over_allocated_test_row(1, '2026-10-02', 50000)), 30000), 'the return left 200.00');
	pg_assert_same(0, erp_over_allocated_excess(array(erp_over_allocated_test_row(1, '2026-10-02', 30000)), 30000), 'nothing too many');
	pg_assert_same(9997, erp_over_allocated_excess(array(erp_over_allocated_test_row(1, '2026-10-02', 49997), erp_over_allocated_test_row(2, '2026-10-05', 3, 'remainder')), 40000), 'a closed remainder is no money');
	pg_assert_same(50000, erp_over_allocated_excess(array(erp_over_allocated_test_row(1, '2026-10-02', 50000)), 0), 'returned in full');
}

function test_erp_over_allocated_pick_takes_the_newest_receipt_first()
{
	$rows = array(erp_over_allocated_test_row(1, '2026-10-02', 60000), erp_over_allocated_test_row(2, '2026-10-03', 40000));
	$picked = erp_over_allocated_pick($rows, 60000);
	pg_assert_same(array(2, 1), array_column($picked, 'id'), 'the earlier money paid the invoice');
	pg_assert_same(array(40000, 20000), array_column($picked, 'over'), 'never more than is wanted');

	$rows = array(erp_over_allocated_test_row(1, '2026-10-02', 20000), erp_over_allocated_test_row(2, '2026-10-03', 30000, 'gift_card'), erp_over_allocated_test_row(3, '2026-10-04', 9000, 'collection', true));
	pg_assert_same(array(1), array_column(erp_over_allocated_pick($rows, 30000), 'id'), 'a gift card and a bounced cheque stay');
}

function test_erp_over_allocated_press_frees_exactly_the_surplus_and_posts_nothing()
{
	$run = erp_over_allocated_test_run(array(), <<<'PHP'
$answers[] = $over();
$r = erp_over_allocated_free(5, 20000, 1);
$answers[] = array($r['success'], $r['freed']);
$answers[] = $over();
$r = erp_over_allocated_free(5, 20000, 1);
$answers[] = array($r['success'], $r['error']);
PHP
	);

	pg_assert_same(array(array(20000, 20000), array(true, 20000), array(0, 0), array(false, 'No money is left to free on this invoice.')), $run['answers'] ?? $run, 'named, freed, gone, and a second press writes nothing');
	pg_assert_same(array(1 => array(30000, 30000)), array(1 => array_values($run['left'])[0]), 'the invoice keeps what it asks for');
	pg_assert_same(0, $run['posted'], 'no movement, no balance worked out again');
	pg_assert_same(1, count($run['log']), 'one audit line');
	pg_assert_contains('INV-5', $run['log'][0], 'it names the invoice');
	pg_assert_same(array(2, 1, 1), $run['tx'], 'the second press rolled back');
	pg_assert_same(array('erp_cash_accounts', 'erp_cash_transactions', 'erp_invoices', 'erp_accounts', 'erp_account_transactions'), array_slice($run['locks'], 0, 5), 'the lock order of an allocation');
}

function test_erp_over_allocated_never_frees_money_that_is_gone()
{
	$run = erp_over_allocated_test_run(array('waiting' => 0), '$answers[] = $over(); $answers[] = erp_over_allocated_free(5, 20000, 1)["success"];');
	pg_assert_same(array(array(0, 0), false), $run['answers'] ?? $run, 'paid back or given as store credit');

	$run = erp_over_allocated_test_run(array('waiting' => 5000), '$answers[] = $over(); $answers[] = erp_over_allocated_free(5, 20000, 1)["success"]; $answers[] = erp_over_allocated_free(5, 5000, 1)["freed"];');
	pg_assert_same(array(array(5000, 5000), false, 5000), $run['answers'] ?? $run, 'a part of it paid back: the amount asked about has changed');
	pg_assert_same(array(array(45000, 45000)), array_values($run['left']), 'only what the account holds comes off');
}

function test_erp_over_allocated_closed_period_holds_its_receipts()
{
	$rows = array(array('2026-10-02', 30000, 'collection'), array('2026-11-05', 20000, 'collection'));
	$run = erp_over_allocated_test_run(array('total' => 50000, 'returned' => 40000, 'waiting' => 40000, 'locked' => '2026-10-31', 'rows' => $rows), <<<'PHP'
$answers[] = $over();
$answers[] = erp_over_allocated_free(5, 20000, 1, 11)['error'];
$answers[] = erp_over_allocated_free(5, 20000, 1)['freed'];
$answers[] = erp_over_allocated_free(5, 20000, 1)['error'];
PHP
	);
	pg_assert_same(array(array(40000, 20000), 'locked 2026-10-02', 20000, 'locked 2026-10-02'), $run['answers'] ?? $run, 'the open one is freed, the filed one is named and stays');
	pg_assert_same(array(array(30000, 30000)), array_values($run['left']), 'an allocation with nothing left goes');
	pg_assert_same(1, count($run['tied']), 'the receipt freed whole keeps the order of its invoice, the other none');
	pg_assert_contains("SET c.order_id = i.order_id WHERE c.id = '22' AND COALESCE(c.order_id, 0) = 0 AND c.amount = '20000'", $run['tied'][0], 'only one that names no order and stood here with all of it');
}

function test_erp_over_allocated_one_receipt_frees_its_own_share()
{
	$rows = array(array('2026-10-02', 60000, 'collection'), array('2026-10-03', 40000, 'collection'));
	$run = erp_over_allocated_test_run(array('returned' => 60000, 'waiting' => 60000, 'rows' => $rows), '$answers[] = erp_over_allocated_free(5, 20000, 1, 11)["freed"]; $answers[] = $over();');
	pg_assert_same(array(20000, array(40000, 40000)), $run['answers'] ?? $run, 'the other receipt keeps its part');
	pg_assert_same(array(array(40000, 40000), array(40000, 40000)), array_values($run['left']), 'each by itself');
}

function test_erp_over_allocated_foreign_invoice_keeps_the_receipts_rate()
{
	$run = erp_over_allocated_test_run(array('total' => 50000, 'returned' => 20000, 'currency' => 'EUR', 'rate' => 1.1, 'receipt_rate' => 1.2), '$answers[] = erp_over_allocated_free(5, 20000, 1)["freed"];');
	pg_assert_same(array(20000), $run['answers'] ?? $run, 'freed in the invoice\'s currency');
	pg_assert_same(array(array(30000, 36000)), array_values($run['left']), 'what is left is worth the receipt\'s rate');
	pg_assert_same(1, $run['fx'], 'the exchange difference is worked out again');

	$run = erp_over_allocated_test_run(array('currency' => 'EUR', 'rate' => 1.1, 'rows' => array(array('2026-10-02', 50000, 'collection', 'USD'))), '$answers[] = $over();');
	pg_assert_same(array(array(0, 0)), $run['answers'] ?? $run, 'money of another currency is not freed by the invoice\'s figure');
}

function test_erp_over_allocated_what_names_nothing()
{
	foreach (array('a bounced cheque' => array('bounced' => 21), 'a cancelled invoice' => array('status' => 'cancelled'), 'an invoice short of money' => array('returned' => 0)) as $what => $case) {
		$run = erp_over_allocated_test_run($case, '$answers[] = $over(); $answers[] = erp_over_allocated_free(5, 20000, 1)["success"];');
		pg_assert_same(array(array(0, 0), false), $run['answers'] ?? $run, $what);
	}
}

function test_erp_over_allocated_note_and_question()
{
	$run = erp_over_allocated_test_run(array(), <<<'PHP'
$invoice = db_item('');
$over = erp_over_allocated($invoice);
$answers = array(
	erp_over_allocated_question($over, $invoice),
	erp_over_allocated_html($over, $invoice, '', '<form>'),
	erp_over_allocated_html($over, $invoice, '', ''),
	erp_over_allocated_html(array('free' => 0, 'locked' => 'why') + $over, $invoice, '', '<form>'),
	erp_over_allocated_html(array('over' => 0) + $over, $invoice, '', '<form>'),
);
PHP
	);
	list($question, $note, $reader, $locked, $nothing) = $run['answers'];

	pg_assert_contains('$200.00 on invoice INV-5', $question, 'the question names the amount and the invoice');
	pg_assert_contains('Receipt #21', $question, 'and where it becomes free');
	pg_assert_contains('$200.00 more than the invoice asks for', $note, 'the note says how much');
	pg_assert_contains('name="over_allocated" value="20000"', $note, 'the press carries the amount asked about');
	pg_assert_true(strpos($reader, '<button') === false, 'no button without the right');
	pg_assert_contains(' disabled ', $locked, 'a closed period presses nothing');
	pg_assert_contains('>why<', $locked, 'and says why');
	pg_assert_same('', $nothing, 'nothing waits, nothing said');
}

function test_erp_over_allocated_later_invoice_names_where_the_money_stands()
{
	$held = erp_open_deposits_answer(20000, array()) + array('invoices' => array(array('id' => 7, 'full_number' => 'INV-7', 'over' => 20000)));
	$html = erp_open_deposits_html($held, array('id' => 8, 'account_id' => 3, 'direction' => 'sales', 'order_id' => 0), '', true, true);
	pg_assert_contains('edit_erp_invoice.php?id=7', $html, 'a link to the invoice that holds it');
	pg_assert_true(strpos($html, 'erp_open_deposits_rest') === false, 'it is not told as money without a receipt');
}

function test_erp_over_allocated_screens_ask_for_the_right()
{
	foreach (array('erp_receipt.php', 'edit_erp_invoice.php') as $file) {
		$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(preg_match("/=== 'free'\) \{\s*if \(!erp_can_record_receipt\(\)\)/", $screen) === 1, $file . ' refuses who may not allocate');
	}
}

function test_erp_over_allocated_order_does_not_owe_what_another_invoice_took()
{
	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	pg_assert_contains('c.amount - COALESCE(a.amount, 0) AS amount', $flow, 'the order\'s receipt counts without what went to other invoices');
}
