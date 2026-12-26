<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the routes that match recorded money with invoices
 * (includes/erp/api_allocations.php): a list is written whole or not at all,
 * the refusals are the receipt screen's, a rehearsal writes nothing and the
 * answer names what stays open. The handlers run in a PHP process of their
 * own over a small ledger kept in arrays; the writes of settlement.php and
 * over_allocated.php are replaced by recorders, its checks are the real ones.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

// The ledger of a company in the United States: receipt 7 of 1,000.00 USD
// (ledger row 70) on account 3 and three open invoices of 600.00, 300.00 and
// 200.00. $change replaces parts of it.
function erp_api_allocations_test_ledger($change = array())
{
	$invoice = function ($id, $total, $more = array()) {
		return array_merge(array('id' => $id, 'account_id' => 3, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued',
			'currency' => 'USD', 'exchange_rate' => '1', 'full_number' => 'INV-' . $id, 'grand_total' => $total, 'paid_total' => 0), $more);
	};

	return array_replace_recursive(array(
		'base' => 'USD',
		'fx' => true,
		'cash_right' => true,
		'dry_run' => false,
		'bounced' => false,
		'locked_until' => '2026-11-30',
		'receipt' => array('id' => 7, 'ledger_id' => 70, 'reversal_id' => 0, 'doc_type' => 'collection', 'direction' => 'in', 'doc_date' => '2026-12-01',
			'amount' => 100000, 'amount_base' => 100000, 'currency' => 'USD', 'exchange_rate' => '1', 'account_id' => 3, 'account_title' => 'Acme Inc.',
			'cash_account_id' => 4, 'cash_account_name' => 'Bank', 'payment_method' => 'transfer', 'description' => '', 'created_at' => 1764547200),
		'invoices' => array(11 => $invoice(11, 60000), 12 => $invoice(12, 30000), 13 => $invoice(13, 20000)),
		'settlements' => array(),
		'over' => array('over' => 0, 'free' => 0, 'locked' => '', 'rows' => array()),
		'fail_on' => 0,
	), $change);
}

// Runs a handler over the ledger and returns {status, code, field, message,
// body, calls, settlements}. Null when PHP cannot be started again.
function erp_api_allocations_test_run($handler, $params, $ledger)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgallocate');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('PG_API_ENTRY', true);

$GLOBALS['calls'] = array();
$GLOBALS['l'] = $ledger;

function answer($status, $body, $code = '', $field = '', $message = '')
{
	echo json_encode(array('status' => $status, 'code' => $code, 'field' => (string) $field, 'message' => $message, 'body' => $body,
		'calls' => $GLOBALS['calls'], 'settlements' => $GLOBALS['l']['settlements'], 'open_transaction' => !empty($GLOBALS['before'])));
	exit(0);
}

function lang($text)
{
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach ((array) $text['vars'] as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out); }
	return $out;
}
function pg_log_lang($text) { return lang($text); }
function escape($text) { return addslashes((string) $text); }
function log_activity($what) { $GLOBALS['calls'][] = 'log ' . $what; }

function api_current_app() { return array('name' => 'Bank feed', 'api_key' => 'k', 'owner' => array('id' => 9, 'username' => 'ada', 'role' => 3, 'manage_erp_cash' => $GLOBALS['l']['cash_right'] ? 1 : 0)); }
function api_fail($status, $code, $message, $field = null) { answer($status, null, $code, $field, $message); }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_ok($data, $status = 200) { answer($status, $data); }
function api_money($amount) { return (int) $amount; }
function api_time($time) { return (string) $time; }
function api_dry_run_stop($would, $resource, $detail = array()) { if ($GLOBALS['l']['dry_run']) { answer(200, array('would' => $would, 'resource' => $resource, 'detail' => $detail)); } }

function erp_base_currency() { return $GLOBALS['l']['base']; }
function erp_fx_enabled() { return $GLOBALS['l']['fx']; }
function erp_fx_money_currency($row) { return strtoupper(trim((string) $row['currency'])); }
function erp_money_out_currency($amount, $currency) { return $amount . ' ' . $currency; }
function erp_invoice_returned_total($invoice_id) { return 0; }
function erp_cheque_for_cash($cash_id) { return $GLOBALS['l']['bounced'] ? array('status' => 'bounced') : null; }
function erp_cheque_allocation_refusal($cheque) { return is_array($cheque) ? 'bounced' : ''; }
function erp_lock_refusal($date) { return ($date <= $GLOBALS['l']['locked_until']) ? 'The books are closed.' : ''; }
function erp_db_error() { return ''; }

// The gate's file is not loaded: the gate alone is read out of it below.
function gate_is_loaded($code)
{
	return str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');", '', $code);
}

// The caller an app connected by sign-in is, and the gate as it is written.
function pg_order_gift_cards_caller_closed() { return !empty($GLOBALS['l']['sign_in']); }
function pg_order_gift_cards_waiting($order_id) { return $GLOBALS['l']['cards'][$order_id] ?? array(); }
function pg_mcp_money_closed_refusal() { return array(403, 'moves_money_closed', 'closed', null); }
function pg_order_gift_card_redeemed_sql($id) { return 'redeemed ' . $id; }
foreach (array('includes/api/resources/order_payment_refund.php' => 'api_orders_payment_cards_gate', 'includes/erp/api_documents.php' => 'erp_api_order_invoice_cards_gate') as $path => $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/' . $path)), $found);
	eval(gate_is_loaded($found[0] ?? ''));
}
function run_return_gate($params) { erp_api_invoice_cards_gate($params['invoice_id'], 0, $params['returned'], 'id'); api_dry_run_stop('created', 'erp_invoice_return'); answer(201, 'returned'); }
function run_order_gate($params) { erp_api_order_invoice_cards_gate(90, $params['total'], 'order_id'); answer(201, 'invoiced'); }

function erp_tx_error() { return ''; }

// A rollback gives the allocations back, as the database does.
function erp_tx_begin() { $GLOBALS['calls'][] = 'begin'; $GLOBALS['before'] = array($GLOBALS['l']['settlements'], $GLOBALS['l']['invoices']); return true; }
function erp_tx_rollback() { $GLOBALS['calls'][] = 'rollback'; if (!empty($GLOBALS['before'])) { list($GLOBALS['l']['settlements'], $GLOBALS['l']['invoices']) = $GLOBALS['before']; } $GLOBALS['before'] = null; return true; }
function erp_tx_commit() { $GLOBALS['calls'][] = 'commit'; $GLOBALS['before'] = null; return true; }
function erp_lock_rows($table, array $ids) { $GLOBALS['calls'][] = 'lock ' . $table . ' ' . implode(',', $ids); return true; }

function held($invoice_id) { return (int) ($GLOBALS['l']['settlements'][$invoice_id] ?? 0); }

function db_item($sql)
{
	$l = $GLOBALS['l'];
	if (strpos($sql, 'AS cash_account_name') !== false) { return (strpos($sql, "c.id = '" . $l['receipt']['id'] . "'") !== false) ? $l['receipt'] : null; }
	if (strpos($sql, 'FROM erp_account_transactions t') !== false) { return array('id' => 70) + $l['receipt']; }
	if (preg_match("/FROM erp_invoices i WHERE i\.id = '(\d+)'/", $sql, $m)) { return $l['invoices'][(int) $m[1]] ?? null; }
	if (preg_match("/SELECT order_id, grand_total, paid_total FROM erp_invoices WHERE id = '(\d+)'/", $sql, $m)) { return ($l['invoices'][(int) $m[1]] ?? array()) + array('order_id' => 0); }
	if (preg_match("/live_account_title.*WHERE i\.id = '(\d+)'/s", $sql, $m)) { return $l['invoices'][(int) $m[1]] ?? null; }
	if (preg_match("/FROM erp_settlements s.*s\.invoice_id = '(\d+)'/s", $sql, $m)) {
		return held($m[1]) ? array('id' => 500 + $m[1], 'amount' => held($m[1]), 'doc_date' => $l['receipt']['doc_date'], 'status' => $l['invoices'][(int) $m[1]]['status']) : null;
	}
	if (strpos($sql, 'SELECT * FROM erp_account_transactions') === 0) { return array('id' => 70) + $l['receipt']; }
	throw new Exception('unexpected db_item: ' . $sql);
}

function db_value($sql)
{
	$l = $GLOBALS['l'];
	if (preg_match("/FROM erp_settlements\s+WHERE account_txn_id = '70' AND invoice_id = '(\d+)'/", $sql, $m)) { return held($m[1]); }
	if (strpos($sql, 'SUM(amount), 0) FROM erp_settlements WHERE account_txn_id') !== false) { return array_sum($l['settlements']); }
	if (strpos($sql, 'redeemed ') !== false) { return $l['redeemed']; }
	if (strpos($sql, 'SELECT doc_id FROM erp_account_transactions') !== false) { return 0; }
	if (strpos($sql, 'SELECT amount FROM erp_account_transactions') !== false) { return $l['receipt']['amount']; }
	if (strpos($sql, 'SELECT id FROM erp_account_transactions') !== false) { return (strpos($sql, "doc_id = '7'") !== false) ? 70 : 0; }
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_items($sql)
{
	$l = $GLOBALS['l'];
	$rows = array();
	if (strpos($sql, 'FROM erp_settlements s') !== false) {
		foreach ($l['settlements'] as $id => $amount) { $rows[] = array('account_txn_id' => 70, 'invoice_id' => $id, 'amount' => $amount, 'full_number' => $l['invoices'][$id]['full_number']); }
		return $rows;
	}
	if (preg_match('/FROM erp_invoices i\s+WHERE i\.id IN \(([\d,]+)\)/', $sql, $m)) {
		foreach (explode(',', $m[1]) as $id) { $rows[] = $l['invoices'][(int) $id]; }
		return $rows;
	}
	throw new Exception('unexpected db_items: ' . $sql);
}

// The deposit's mark is not in this schema.
function erp_overdue_column_exists($table, $column) { return false; }

// What the writes leave behind, without their own locks and events.
function put($invoice_id, $amount)
{
	$l = &$GLOBALS['l'];
	$l['invoices'][$invoice_id]['paid_total'] += $amount - held($invoice_id);
	$l['settlements'][$invoice_id] = $amount;
	if ($amount <= 0) { unset($l['settlements'][$invoice_id]); }
	$paid = $l['invoices'][$invoice_id]['paid_total'];
	$l['invoices'][$invoice_id]['status'] = ($paid <= 0) ? 'issued' : (($paid >= $l['invoices'][$invoice_id]['grand_total']) ? 'paid' : 'partially_paid');
}
function erp_settlement_allocate($data)
{
	$GLOBALS['calls'][] = 'allocate ' . $data['invoice_id'] . ' ' . $data['amount'] . ' by ' . $data['created_by'];
	if ($data['invoice_id'] === $GLOBALS['l']['fail_on']) { return array('success' => false, 'allocated' => 0, 'error' => 'not saved'); }
	put($data['invoice_id'], $data['amount']);
	return array('success' => true, 'allocated' => $data['amount'], 'error' => '');
}
function erp_settlement_remove($id, $by, $owner)
{
	$GLOBALS['calls'][] = 'remove ' . $id . ' of ' . $owner['account_txn_id'];
	put($id - 500, 0);
	return array('success' => true, 'invoice_id' => $id - 500, 'error' => '');
}
function erp_txn_orders_to_wait($ledger_id) { return array(511 => array('id' => 90, 'order_number' => '1045'), 512 => array('id' => 91, 'order_number' => '1046')); }
function erp_orders_put_back(array $orders) { return array_values($orders); }

function erp_over_allocated_columns() { return 'i.id'; }
function erp_over_allocated($invoice) { return $GLOBALS['l']['over']; }
function erp_over_allocated_receipts($ids) { return array(); }
function erp_over_allocated_free($invoice_id, $seen, $by, $txn_id)
{
	$GLOBALS['calls'][] = 'free ' . $invoice_id . ' ' . $seen . ' by ' . $by . ' txn ' . $txn_id;
	put($invoice_id, held($invoice_id) - $seen);
	$rows = $GLOBALS['l']['over']['rows'];
	$GLOBALS['l']['over'] = array('over' => 0, 'free' => 0, 'locked' => '', 'rows' => array());
	return array('success' => true, 'freed' => $seen, 'rows' => $rows, 'error' => '');
}

// The real checks: only the functions stubbed above are left out.
foreach (array('held_deposit.php', 'settlement.php', 'cash.php', 'over_allocated.php', 'api_resources.php') as $name) {
	$code = (string) file_get_contents($pg_dir . '/includes/erp/' . $name);
	$code = preg_replace_callback('/^function (\w+)\(/m', function ($m) {
		return 'function ' . (function_exists($m[1]) ? 'real_' : '') . $m[1] . '(';
	}, $code);
	eval('?>' . strtr($code, array('__DIR__' => var_export($pg_dir . '/includes/erp', true), '__FILE__' => var_export($pg_dir . '/includes/erp/' . $name, true))));
}

eval('?>' . gate_is_loaded(strtr((string) file_get_contents($pg_dir . '/includes/erp/api_allocations.php'), array('__FILE__' => var_export($pg_dir . '/includes/erp/api_allocations.php', true)))));

$handler($params);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$handler = ' . var_export($handler, true) . ";\n"
		. '$params = ' . var_export($params, true) . ";\n"
		. '$ledger = ' . var_export($ledger, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['status'])) {
		return array('error' => implode("\n", $lines), 'status' => 0, 'code' => '', 'field' => '', 'message' => '', 'body' => null, 'calls' => array(), 'settlements' => array());
	}

	return $result;
}

function erp_api_allocations_test_allocate($allocations, $ledger)
{
	return erp_api_allocations_test_run('erp_api_receipts_allocate', array('id' => 7, 'allocations' => $allocations), $ledger);
}

// The writes among the calls: nothing may be left of a refused request.
function erp_api_allocations_test_writes($run)
{
	return array_values(array_filter($run['calls'], function ($call) {
		return (preg_match('/^(allocate|remove|free|commit|log)/', $call) === 1);
	}));
}

// One payment in dollars pays three invoices in one request; the answer says
// what is open on the receipt and on each of them.
function test_erp_api_allocations_one_receipt_over_three_invoices()
{
	$run = erp_api_allocations_test_allocate(array(
		array('invoice_id' => 11, 'amount' => 60000),
		array('invoice_id' => 12, 'amount' => 30000),
		array('invoice_id' => 13, 'amount' => 5000),
	), erp_api_allocations_test_ledger());

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('', $run['error'] ?? '');
	pg_assert_same(200, $run['status'], $run['message']);
	pg_assert_same(5000, $run['body']['receipts'][0]['unallocated'], 'what stays open on the receipt');
	pg_assert_same('USD', $run['body']['receipts'][0]['currency']);
	pg_assert_same(array(
		array('id' => 11, 'number' => 'INV-11', 'status' => 'paid', 'currency' => 'USD', 'open' => 0, 'over_allocated' => 0),
		array('id' => 12, 'number' => 'INV-12', 'status' => 'paid', 'currency' => 'USD', 'open' => 0, 'over_allocated' => 0),
		array('id' => 13, 'number' => 'INV-13', 'status' => 'partially_paid', 'currency' => 'USD', 'open' => 15000, 'over_allocated' => 0),
	), $run['body']['invoices']);

	// Every lock of the list before the first write, in the order the ERP keeps.
	pg_assert_same(array('begin', 'lock erp_cash_accounts 4', 'lock erp_cash_transactions 7', 'lock erp_invoices 11,12,13', 'lock erp_accounts 3',
		'lock erp_account_transactions 70', 'allocate 11 60000 by 9', 'allocate 12 30000 by 9', 'allocate 13 5000 by 9', 'commit'), array_slice($run['calls'], 0, 10));
}

// The amount comes on top of what the receipt already holds on the invoice.
function test_erp_api_allocations_an_amount_adds_to_what_is_held()
{
	$run = erp_api_allocations_test_allocate(array(array('invoice_id' => 11, 'amount' => 25000)), erp_api_allocations_test_ledger(array(
		'settlements' => array(11 => 20000), 'invoices' => array(11 => array('paid_total' => 20000, 'status' => 'partially_paid')))));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_true(in_array('allocate 11 45000 by 9', $run['calls'], true), json_encode($run));
	pg_assert_same(55000, $run['body']['receipts'][0]['unallocated']);
	pg_assert_same(15000, $run['body']['invoices'][0]['open']);
}

// One refused line and nothing of the list is written; the refusal names it.
function test_erp_api_allocations_a_list_is_all_or_nothing()
{
	$ledger = erp_api_allocations_test_ledger();
	$first = array('invoice_id' => 11, 'amount' => 60000);

	foreach (array(
		'a draft' => array(array('status' => 'draft'), 1000, 'A draft is not a document yet; issue it first.', '.invoice_id'),
		'a return' => array(array('doc_type' => 'return'), 1000, 'That document is not an invoice; a receipt does not close it.', '.invoice_id'),
		'another account' => array(array('account_id' => 8), 1000, 'That invoice does not belong to this account.', '.invoice_id'),
		'a purchase invoice' => array(array('direction' => 'purchase'), 1000, 'That invoice cannot be closed by this kind of movement.', '.invoice_id'),
		'a cancelled one' => array(array('status' => 'cancelled'), 1000, 'That invoice has been cancelled.', '.invoice_id'),
		'a paid one' => array(array('status' => 'paid', 'paid_total' => 30000), 1000, 'That invoice is already closed.', '.invoice_id'),
		'more than it is short of' => array(array(), 30001, 'That amount is more than the invoice is short of.', '.amount'),
		'more than the receipt has left' => array(array('grand_total' => 90000), 40001, 'That amount is more than is unallocated on this receipt.', '.amount'),
	) as $what => $expect) {
		$changed = $ledger;
		$changed['invoices'][12] = array_merge($changed['invoices'][12], $expect[0]);
		$run = erp_api_allocations_test_allocate(array($first, array('invoice_id' => 12, 'amount' => $expect[1])), $changed);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same($expect[2], $run['message'], $what . ' ' . ($run['error'] ?? ''));
		pg_assert_same(422, $run['status'], $what);
		pg_assert_same('allocations[1]' . $expect[3], $run['field'], $what);
		pg_assert_same(array(), erp_api_allocations_test_writes($run), $what . ': nothing written');
	}

	// The database refusing the second line takes the first one back.
	$run = erp_api_allocations_test_allocate(array($first, array('invoice_id' => 12, 'amount' => 1000)), erp_api_allocations_test_ledger(array('fail_on' => 12)));
	pg_assert_same('not saved', $run['message']);
	pg_assert_same(array(), $run['settlements'], 'the first line is gone too');
	pg_assert_false($run['open_transaction'], 'no transaction is left open');
	pg_assert_false(in_array('commit', $run['calls'], true));
}

// Euros are not put on an invoice in pounds, whether or not foreign
// currencies are switched on.
function test_erp_api_allocations_another_currency_is_refused()
{
	foreach (array(true, false) as $fx) {
		$run = erp_api_allocations_test_allocate(array(array('invoice_id' => 11, 'amount' => 1000)), erp_api_allocations_test_ledger(array(
			'base' => 'EUR', 'fx' => $fx, 'receipt' => array('currency' => 'EUR'), 'invoices' => array(11 => array('currency' => 'GBP', 'exchange_rate' => '1.15')))));

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same('Invoice INV-11 is in GBP; record the receipt in that currency.', $run['message'], $run['error'] ?? '');
		pg_assert_same(array(), erp_api_allocations_test_writes($run));
	}
}

// A payment to a supplier in yen: the figures are carried as they are.
function test_erp_api_allocations_a_payment_in_yen()
{
	$run = erp_api_allocations_test_allocate(array(array('invoice_id' => 11, 'amount' => 60000)), erp_api_allocations_test_ledger(array(
		'base' => 'JPY', 'fx' => false, 'receipt' => array('currency' => 'JPY', 'doc_type' => 'payment', 'direction' => 'out'),
		'invoices' => array(11 => array('currency' => 'JPY', 'direction' => 'purchase')))));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(200, $run['status'], ($run['error'] ?? '') . $run['message']);
	pg_assert_same(40000, $run['body']['receipts'][0]['unallocated']);
	pg_assert_same('JPY', $run['body']['invoices'][0]['currency']);
	pg_assert_same(0, $run['body']['invoices'][0]['open']);
}

// A cancelled receipt and a bounced cheque's hold nothing to allocate.
function test_erp_api_allocations_a_receipt_with_nothing_to_give()
{
	foreach (array(
		'That receipt has been cancelled.' => array('receipt' => array('reversal_id' => 99)),
		'That payment has been cancelled.' => array('receipt' => array('reversal_id' => 99, 'doc_type' => 'payment')),
		'bounced' => array('bounced' => true, 'receipt' => array('payment_method' => 'cheque')),
	) as $message => $change) {
		$run = erp_api_allocations_test_allocate(array(array('invoice_id' => 11, 'amount' => 1000)), erp_api_allocations_test_ledger($change));

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same($message, $run['message'], $run['error'] ?? '');
		pg_assert_same('id', $run['field']);
	}
}

// A rehearsal answers with what would stay and begins no transaction.
function test_erp_api_allocations_a_rehearsal_writes_nothing()
{
	$held = array('dry_run' => true, 'settlements' => array(11 => 60000), 'invoices' => array(11 => array('paid_total' => 60000, 'status' => 'paid')));
	$free = $held + array('over' => array('over' => 500, 'free' => 500, 'rows' => array(array('account_txn_id' => 70, 'cash_id' => 7, 'over' => 500, 'locked' => ''))));

	foreach (array(
		array('erp_api_receipts_allocate', array('id' => 7, 'allocations' => array(array('invoice_id' => 12, 'amount' => 30000))), $held, 'allocated',
			array('id' => 7, 'currency' => 'USD', 'amount' => 30000, 'unallocated' => 10000, 'invoice_ids' => array(12))),
		array('erp_api_receipts_unallocate', array('id' => 7, 'invoice_id' => 11), $held, 'unallocated',
			array('id' => 7, 'invoice_id' => 11, 'currency' => 'USD', 'amount' => 60000, 'order_ids_to_wait' => array(90))),
		array('erp_api_invoices_free_over_allocated', array('id' => 11, 'amount' => 500), $free, 'freed',
			array('id' => 11, 'currency' => 'USD', 'amount' => 500, 'receipt_ids' => array(7))),
	) as $case) {
		$run = erp_api_allocations_test_run($case[0], $case[1], erp_api_allocations_test_ledger($case[2]));

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same($case[3], $run['body']['would'] ?? '', $case[0] . ' ' . ($run['error'] ?? '') . $run['message']);
		pg_assert_same($case[4], $run['body']['detail'], $case[0]);
		pg_assert_same(array(), $run['calls'], $case[0]);
	}
}

// Taking an allocation off leaves the receipt with its money and names the
// order that waits for its payment again, that invoice's alone.
function test_erp_api_allocations_unallocate()
{
	$held = array('settlements' => array(11 => 60000, 12 => 30000), 'invoices' => array(11 => array('paid_total' => 60000, 'status' => 'paid'), 12 => array('paid_total' => 30000, 'status' => 'paid')));
	$run = erp_api_allocations_test_run('erp_api_receipts_unallocate', array('id' => 7, 'invoice_id' => 11), erp_api_allocations_test_ledger($held));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(200, $run['status'], ($run['error'] ?? '') . $run['message']);
	pg_assert_same(70000, $run['body']['receipts'][0]['unallocated']);
	pg_assert_same(60000, $run['body']['invoices'][0]['open']);
	pg_assert_same(array(array('id' => 90, 'order_number' => '1045')), $run['body']['orders_waiting']);

	$run = erp_api_allocations_test_run('erp_api_receipts_unallocate', array('id' => 7, 'invoice_id' => 13), erp_api_allocations_test_ledger($held));
	pg_assert_same('The allocation could not be found.', $run['message']);
	pg_assert_same('invoice_id', $run['field']);

	// The last day of the closed period is refused, the day after it is not.
	foreach (array('2026-11-30' => 422, '2026-12-01' => 200) as $day => $status) {
		$run = erp_api_allocations_test_run('erp_api_receipts_unallocate', array('id' => 7, 'invoice_id' => 11), erp_api_allocations_test_ledger($held + array('receipt' => array('doc_date' => $day))));
		pg_assert_same($status, $run['status'], $day);
		pg_assert_same(($status === 422) ? 'period_locked' : '', $run['code'], $day);
		pg_assert_same(($status === 422) ? array() : 'written', ($status === 422) ? erp_api_allocations_test_writes($run) : 'written', $day);
	}
}

// Freeing takes the figure that can be freed now: a part in the closed period
// stays, and another figure is refused with the right one.
function test_erp_api_allocations_free_over_allocated()
{
	$row = function ($over, $locked) {
		return array('account_txn_id' => 70, 'cash_id' => 7, 'over' => $over, 'locked' => $locked);
	};
	$held = array('settlements' => array(11 => 60000), 'invoices' => array(11 => array('paid_total' => 60000, 'status' => 'paid')));
	$free = function ($params, $over) use ($held) {
		return erp_api_allocations_test_run('erp_api_invoices_free_over_allocated', array('id' => 11) + $params, erp_api_allocations_test_ledger($held + array('over' => $over)));
	};
	$part = array('over' => 9000, 'free' => 5000, 'locked' => 'closed', 'rows' => array($row(5000, '')));

	$run = $free(array('amount' => 5000), $part);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(200, $run['status'], ($run['error'] ?? '') . $run['message']);
	pg_assert_true(in_array('free 11 5000 by 9 txn 0', $run['calls'], true));
	pg_assert_same(45000, $run['body']['receipts'][0]['unallocated']);

	$run = $free(array('amount' => 9000), $part);
	pg_assert_same('What can be freed on this invoice is 5000 USD.', $run['message']);
	pg_assert_same('amount', $run['field']);

	$run = $free(array('amount' => 9000), array('over' => 9000, 'free' => 0, 'locked' => 'closed', 'rows' => array($row(9000, 'closed'))));
	pg_assert_same('period_locked', $run['code']);

	$run = $free(array('amount' => 9000), array('over' => 0, 'free' => 0, 'locked' => '', 'rows' => array()));
	pg_assert_same('No money is left to free on this invoice.', $run['message']);

	$run = $free(array('amount' => 5000, 'receipt_id' => 7), $part);
	pg_assert_true(in_array('free 11 5000 by 9 txn 70', $run['calls'], true), $run['message']);

	$run = $free(array('amount' => 5000, 'receipt_id' => 8), $part);
	pg_assert_same('receipt_id', $run['field']);
}

// The right the panel asks for recording a receipt is asked first.
function test_erp_api_allocations_ask_the_cash_right()
{
	foreach (array('erp_api_receipts_allocate', 'erp_api_receipts_unallocate', 'erp_api_invoices_free_over_allocated') as $handler) {
		$run = erp_api_allocations_test_run($handler, array('id' => 7, 'invoice_id' => 11, 'amount' => 1, 'allocations' => array()), erp_api_allocations_test_ledger(array('cash_right' => false)));

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(403, $run['status'], $handler . ' ' . ($run['error'] ?? ''));
	}
}

// A line is read strictly: a half cent, a text or an invoice named twice is
// refused, never rounded or joined.
function test_erp_api_allocations_lines()
{
	$read = erp_api_allocations_lines(array(array('invoice_id' => 5, 'amount' => 1250), array('invoice_id' => '6', 'amount' => '300')));
	pg_assert_same(array(
		array('invoice_id' => 5, 'amount' => 1250, 'field' => 'allocations[0]'),
		array('invoice_id' => 6, 'amount' => 300, 'field' => 'allocations[1]'),
	), $read['lines']);

	foreach (array(
		'allocations' => array(),
		'allocations[0]' => array(5),
		'allocations[0].amount' => array(array('invoice_id' => 5, 'amount' => 12.5)),
		'allocations[0].invoice_id' => array(array('amount' => 5)),
		'allocations[0].note' => array(array('invoice_id' => 5, 'amount' => 5, 'note' => 'x')),
		'allocations[1].invoice_id' => array(array('invoice_id' => 5, 'amount' => 5), array('invoice_id' => 5, 'amount' => 6)),
		'allocations[1].amount' => array(array('invoice_id' => 5, 'amount' => 5), array('invoice_id' => 6, 'amount' => 0)),
	) as $field => $items) {
		$read = erp_api_allocations_lines($items);
		pg_assert_same($field, $read['field']);
		pg_assert_true($read['error'] !== '', $field);
		pg_assert_same(array(), $read['lines'], $field);
	}
}

// Bookkeeping, not a money movement: no money mark, the cash scope, a dry run.
function test_erp_api_allocations_routes()
{
	$routes = array();

	foreach (erp_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('erp.receipts.allocate', 'erp.receipts.unallocate', 'erp.invoices.free_over_allocated') as $id) {
		pg_assert_true(isset($routes[$id]), $id);
		pg_assert_same('erp_cash:write', $routes[$id]['scope'], $id);
		pg_assert_true($routes[$id]['dry_run'], $id);
		pg_assert_false(isset($routes[$id]['moves_money']), $id . ' moves no money');
		pg_assert_true(function_exists($routes[$id]['handler']), $id);
	}
}

// What a receipt's reads say is open: nothing on a cancelled one.
function test_erp_api_allocations_receipt_says_what_is_open()
{
	$row = array('id' => 7, 'ledger_id' => 70, 'reversal_id' => 0, 'amount' => 1000, 'payment_method' => 'transfer');

	pg_assert_same(400, erp_api_receipt_unallocated($row, array(array('amount' => 600))));
	pg_assert_same(0, erp_api_receipt_unallocated($row, array(array('amount' => 1000))));
	pg_assert_same(0, erp_api_receipt_unallocated(array('reversal_id' => 9) + $row, array()));
	pg_assert_same('integer', erp_api_receipt_schema()['unallocated']);
}

// Invoice 11 is the one of order 90, two of whose gift cards are not made.
function erp_api_allocations_test_cards($change = array())
{
	return erp_api_allocations_test_ledger(array_replace_recursive(array('sign_in' => true, 'redeemed' => 0,
		'cards' => array(90 => array(1 => array('cards' => 2, 'amount' => 10000, 'paid' => false))),
		'invoices' => array(11 => array('order_id' => 90))), $change));
}

// The money that would pay an order's invoice while its gift cards are not
// made is refused to an app connected by sign-in, on a dry run too, and
// nothing of the list is written; the REST API goes on.
function test_erp_api_allocations_a_sign_in_app_does_not_pay_an_order_with_gift_cards()
{
	$whole = array(array('invoice_id' => 12, 'amount' => 30000), array('invoice_id' => 11, 'amount' => 60000));

	foreach (array(false, true) as $dry_run) {
		$run = erp_api_allocations_test_allocate($whole, erp_api_allocations_test_cards(array('dry_run' => $dry_run)));

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same('', $run['error'] ?? '');
		pg_assert_same(array(403, 'moves_money_closed', 'allocations[1].invoice_id'), array($run['status'], $run['code'], $run['field']));
		pg_assert_same(array(), erp_api_allocations_test_writes($run));
	}

	$passes = array(
		'the REST API' => array($whole, array('sign_in' => false)),
		'a part of it' => array(array(array('invoice_id' => 11, 'amount' => 59999)), array()),
		'no card waits' => array($whole, array('cards' => array(90 => array(1 => array('paid' => true))))),
		'no order' => array($whole, array('invoices' => array(11 => array('order_id' => 0)))),
	);

	foreach ($passes as $name => $case) {
		$run = erp_api_allocations_test_allocate($case[0], erp_api_allocations_test_cards($case[1]));
		pg_assert_same(200, $run['status'], $name . ': ' . ($run['error'] ?? $run['message']));
	}

	$rest = erp_api_allocations_test_allocate($whole, erp_api_allocations_test_cards(array('sign_in' => false, 'dry_run' => true)));
	pg_assert_same(array(200, 'allocated'), array($rest['status'], $rest['body']['would']), 'its dry run too');
}

// A return leaves less to pay, and an invoice the redeemed gift cards cover
// is paid as it is issued: both ask the same gate.
function test_erp_api_allocations_a_return_and_an_issue_ask_the_same_gate()
{
	$gate = function ($handler, $params, $change = array()) {
		$run = erp_api_allocations_test_run($handler, $params, erp_api_allocations_test_cards($change));

		return ($run === null) ? null : (($run['error'] ?? '') . $run['status'] . ' ' . $run['code']);
	};
	$part = array('invoices' => array(11 => array('paid_total' => 40000, 'status' => 'partially_paid')));

	if (($refused = $gate('run_return_gate', array('invoice_id' => 11, 'returned' => 20000), $part)) === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('403 moves_money_closed', $refused, 'the part paid covers what is left');
	pg_assert_same('403 moves_money_closed', $gate('run_return_gate', array('invoice_id' => 11, 'returned' => 20000), $part + array('dry_run' => true)), 'a dry run');
	pg_assert_same('201 ', $gate('run_return_gate', array('invoice_id' => 11, 'returned' => 19999), $part), 'something is still owed');
	pg_assert_same('201 ', $gate('run_return_gate', array('invoice_id' => 11, 'returned' => 60000)), 'returned in full and never paid is not paid');
	pg_assert_same('201 ', $gate('run_return_gate', array('invoice_id' => 11, 'returned' => 20000), $part + array('sign_in' => false)), 'the REST API');

	pg_assert_same('403 moves_money_closed', $gate('run_order_gate', array('total' => 60000), array('redeemed' => 60000)), 'covered by gift cards');
	pg_assert_same('201 ', $gate('run_order_gate', array('total' => 60000), array('redeemed' => 59999)), 'not wholly');
	pg_assert_same('201 ', $gate('run_order_gate', array('total' => 60000), array('redeemed' => 60000, 'sign_in' => false)), 'the REST API');
}
