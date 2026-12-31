<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a scene over one invoice for tests/workspace_change_erp_invoice_test.php
 * and tests/workspace_change_erp_payment_test.php and prints what it returns as JSON: the real change_erp_invoice.php and the
 * real erp_invoice_issue(), draft digest, line amounts and erp_post_receipt()
 * of the ERP, over a
 * row kept in memory, with the ERP's other readers and writers noted down. A
 * process of its own, as the test runner has the real ones.
 *
 * The scene is PHP with $GLOBALS['invoice'], ['lines'], ['account'],
 * ['mails'] and ['site'] to set, and press() below; it returns a value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('ERP_DRAFT_SERIES', 'DRAFT');
define('ERP_MANUAL_MAX_LINES', 100);

// The bounds of an amount, as the money file sets them.
preg_match_all("/^    define\('(ERP_\w+)', ([\d.]+)\);/m", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/money.php'), $bounds, PREG_SET_ORDER);

foreach ($bounds as $bound) {
	define($bound[1], $bound[2] + 0);
}

require_once(__DIR__ . '/function_text.php');

class db { public static $con = null; }

$invoice = array('id' => 4, 'status' => 'draft', 'direction' => 'sales', 'doc_type' => 'invoice', 'account_id' => 1, 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31',
	'currency' => 'USD', 'exchange_rate' => 1, 'full_number' => '', 'edoc_status' => 'none', 'edoc_provider' => '', 'notes' => '', 'order_id' => 0,
	'exchange_rate_date' => '2026-12-01', 'exchange_rate_source' => 'base', 'grand_total' => 15291, 'grand_total_base' => 15291, 'paid_total' => 0);
$lines = array(
	array('product_id' => 0, 'description' => 'Consulting', 'quantity' => 3, 'unit_price' => 3333, 'discount_rate' => 7, 'tax_rate' => 18),
	array('product_id' => 0, 'description' => 'Cloth', 'quantity' => 2, 'unit_price' => 1999, 'discount_rate' => 0, 'tax_rate' => 8),
);
$account = array('id' => 1, 'status' => 'active', 'kind' => 'customer', 'email' => 'buyer@example.test', 'invoice_mail' => 1);
$mails = array();
$site = array('provider' => '', 'auto' => false, 'credit' => '', 'lock' => '', 'series' => 'ABC', 'missing' => array(), 'send' => '');
$did = array();
$tills = array(
	array('id' => 2, 'name' => 'Till', 'currency' => 'USD', 'kind' => 'cash', 'is_active' => 1),
	array('id' => 3, 'name' => 'Bank', 'currency' => 'USD', 'kind' => 'bank', 'is_active' => 1),
	array('id' => 5, 'name' => 'Euro bank', 'currency' => 'EUR', 'kind' => 'bank', 'is_active' => 1),
);
$rates = array();
// The orders row of an invoice of an order: a counter sale to be collected later.
$order = array('id' => 12, 'order_number' => '1042', 'type' => 'local', 'status' => 'complete', 'payment_method' => '', 'transaction_id' => '', 'paid_at' => 0,
	'total' => 15291, 'order_date' => 1796000000, 'gift_card_short' => 0);

function lang($text)
{
	return is_array($text) ? preg_replace_callback('/\{var:(\d+)\}/', function ($m) use ($text) { return (string) (((array) $text['vars'])[$m[1] - 1] ?? ''); }, $text['string']) : $text;
}
function h($text) { return htmlspecialchars((string) $text); }
function escape($text) { return addslashes((string) $text); }
function did($what) { $GLOBALS['did'][] = $what; }

// The database: the invoice's row and its lines. A press that waited for the
// row's lock finds what $at_lock did to it.
function db_item($sql)
{
	if ((strpos($sql, 'FOR UPDATE') !== false) && isset($GLOBALS['at_lock'])) {
		$then = $GLOBALS['at_lock'];
		unset($GLOBALS['at_lock']);
		$then();
	}

	if (preg_match("/FROM erp_cash_accounts WHERE id = '(\d+)'/", $sql, $m)) {
		return array_column($GLOBALS['tills'], null, 'id')[$m[1]] ?? null;
	}

	if (strpos($sql, 'FROM erp_accounts') !== false) {
		return $GLOBALS['account'];
	}

	if (preg_match("/FROM orders WHERE id = '(\d+)'/", $sql, $m)) {
		return ((int) $m[1] === $GLOBALS['order']['id']) ? $GLOBALS['order'] : null;
	}

	return (strpos($sql, 'FROM erp_invoices') !== false) ? $GLOBALS['invoice'] : null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM erp_cash_accounts') !== false) {
		return $GLOBALS['tills'];
	}

	if (preg_match('/FROM orders WHERE id IN \(([\d,]+)\)/', $sql, $m)) {
		did('orders ' . $m[1]);

		return array_values(array_filter(array_merge(array($GLOBALS['order']), $GLOBALS['orders'] ?? array()), function ($order) use ($m) {
			return in_array((string) $order['id'], explode(',', $m[1]), true);
		}));
	}

	if (preg_match('/FROM erp_invoices WHERE id IN \(([\d,]+)\)/', $sql, $m)) {
		did('invoices ' . $m[1]);

		return array_values(array_filter($GLOBALS['invoices'] ?? array($GLOBALS['invoice']), function ($invoice) use ($m) {
			return in_array((string) $invoice['id'], explode(',', $m[1]), true);
		}));
	}

	return (strpos($sql, 'FROM erp_invoice_items') !== false) ? $GLOBALS['lines'] : array();
}
function pg_order_short_asked($order) { return max(0, (int) ($order['gift_card_short'] ?? 0)); }
function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		did(strtok(substr($sql, 7), '('));

		return empty($GLOBALS['site']['mail_locked']) ? 1 : 0;
	}

	if (preg_match('/^SELECT (\w+) FROM erp_cash_accounts/', $sql, $m)) {
		return db_item($sql)[$m[1]] ?? null;
	}

	return preg_match('/^SELECT (\w+) FROM erp_invoices/', $sql, $m) ? $GLOBALS['invoice'][$m[1]] : '';
}
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_tx_error() { return ''; }
function erp_db_error() { return ''; }

function ws_change_erp_quote_load() { return empty($GLOBALS['site']['off']); }
function ws_change_erp_quote_fill($list) { return $list; }
function ws_change_log($text) { did('log ' . $text); }
function ws_order_document_way_back($action) { return $action . ' has no way back.'; }
function ws_erp_money_out($amount, $currency) { return $amount . ' ' . $currency; }
function pg_currency_minor_step($currency) { return 1; }
function erp_account($id) { return $GLOBALS['account']; }
function erp_waybills_for_invoice($id) { return array(); }
function erp_waybill_account_refusal($waybills, $id) { return ''; }
function erp_edoc_invoice_party_missing($row) { return array('label' => 'Provider', 'fields' => $GLOBALS['site']['missing']); }
function erp_edoc_invoice_document_missing($row) { return array('fields' => array()); }
function erp_edoc_invoice_can_send($row) { return ($row['edoc_status'] === 'none') ? array('ok' => true, 'provider' => 'x') : array('ok' => false, 'reason' => 'Already sent.'); }
function erp_edoc_invoice_send_stalled($row) { return false; }
function erp_edoc_call($operation, $arguments, $provider) { return array('success' => true, 'lost' => !empty($GLOBALS['site']['lost'])); }
function erp_edoc_invoice_submit_refusal($row) { return ''; }
function erp_edoc_active() { return $GLOBALS['site']['provider']; }
function erp_edoc_in_use() { return $GLOBALS['site']['provider'] !== ''; }
function erp_edoc_supports($what, $provider) { return true; }
function erp_edoc_info($provider) { return array('label' => 'Provider'); }
function erp_tax2_name() { return 'Second tax'; }
function erp_lock_refusal($date) { return $GLOBALS['site']['lock']; }
function erp_invoice_series($direction) { return $GLOBALS['site']['series']; }
function erp_base_currency() { return 'USD'; }
function erp_fx_enabled() { return !empty($GLOBALS['site']['fx']); }
function erp_fx_currency_allowed($currency) { return ($currency === 'USD') || (($currency === 'EUR') && erp_fx_enabled()); }
function erp_fx_rate_for($currency, $date) { return $GLOBALS['rates'][$date] ?? false; }
function erp_fx_auto_diff() { return false; }
function prepare_form_data_for_output($text, $type) { return $text; }

// The receipt's own writers: the movement is noted, the invoice falls by what
// is allocated.
function erp_receipt_number_prepare($date) { }
function erp_receipt_number_take($kind, $date) { return array(); }
function erp_lock_rows($table, $ids) { return true; }
function erp_query($sql) { return true; }
function erp_overdue_column_exists($table, $column) { return true; }
function erp_held_deposit_post_refusal($data) { return ''; }
function erp_till_future_date_refusal($date) { return ($date > '2090-12-31') ? 'A day to come.' : ''; }
function erp_home_receipt_base($invoice_id, $account_id, $currency, $amount, $rate) { return (int) round($amount * $rate); }
function erp_home_allocation_read($invoice_id, $amount, $rate, $ledger_id) { return array('base' => (int) round($amount * $rate)); }
function erp_invoice_returned_total($id) { return $GLOBALS['site']['returned'] ?? 0; }
function pg_card_charge_since() { return 0; }
function pg_transfer_payment_limit() { return 0; }
function erp_cash_post($data)
{
	did($data['direction'] . ' ' . $data['amount'] . ' ' . $data['currency'] . ' till ' . $data['cash_account_id'] . ' ' . $data['payment_method'] . ' ' . $data['doc_date']
		. ' at ' . $data['exchange_rate'] . ' ' . $data['exchange_rate_source'] . ' ' . $data['exchange_rate_date'] . ' = ' . $data['amount_base'] . ': ' . $data['description']);

	return 71;
}
function erp_account_post($data) { return 72; }
function erp_settle($data)
{
	did('settled ' . $data['amount']);
	$GLOBALS['invoice']['paid_total'] += $data['amount'];
	$GLOBALS['invoice']['status'] = ($GLOBALS['invoice']['paid_total'] >= $GLOBALS['invoice']['grand_total']) ? 'paid' : 'issued';

	return true;
}
function erp_cash_rounding_post($movement, $cash_id, $exact) { did('rounded ' . $exact); return true; }
function pg_cash_rounding($amount, $currency) { return empty($GLOBALS['site']['rounds']) ? $amount : ((int) round($amount / 5)) * 5; }
function erp_store_credit_catch_up($order_id, $invoice_id, $user_id) { return true; }
function erp_cash_refresh_balance($id) { return true; }
function erp_account_refresh_balance($id) { return true; }
function erp_event_receipt($id, $event, $invoice_id) { did($event); }
function erp_zero_price_refusal($lines, $currency, $direction) { return in_array(0, array_column($lines, 'unit_price'), true) ? 'A line at 0?' : ''; }
function erp_credit_refusal($account, $amount) { return $GLOBALS['site']['credit']; }
function erp_credit_adding($invoice, $total, $total_base) { return $total_base; }
function erp_mail_ready() { return true; }
function erp_mail_auto_on() { return $GLOBALS['site']['auto']; }
function erp_reconciliation_sender() { return 'shop@example.test'; }
function erp_mail_history($kind, $id) { return $GLOBALS['mails']; }
function erp_mail_invoice($id) { return array('invoice_email' => '', 'account_email' => $GLOBALS['account']['email']); }
function erp_mail_invoice_recipient($row) { return ($row['invoice_email'] !== '') ? $row['invoice_email'] : $row['account_email']; }
function erp_mail_invoice_refusal($row) { return ''; }
function erp_mail_addresses($text) { return array('error' => ($text === '') ? 'No address.' : ((strpos($text, '@') === false) ? $text . ' is not an e-mail address.' : '')); }

// A number taken is the invoice issued: the rest of the real write is SQL.
function erp_next_number($series, $kind, $date)
{
	did('number');
	$GLOBALS['invoice']['status'] = 'issued';

	return array('success' => false, 'error' => 'numbered');
}
function erp_edoc_invoice_send($id, $user_id)
{
	did('sent');
	$GLOBALS['invoice']['edoc_status'] = ($GLOBALS['site']['send'] === '') ? 'sent' : $GLOBALS['site']['send'];

	return ($GLOBALS['site']['send'] === '') ? array('success' => true, 'message' => '<b>Sent.</b>') : array('success' => false, 'error' => 'Refused.');
}
function erp_edoc_invoice_submit($id, $user_id) { did('handed over'); return array('success' => true); }
function erp_mail_invoice_send($id, $to, $subject, $message, $user_id)
{
	did('mail ' . $to . ' ' . $subject);
	$GLOBALS['mails'][] = array('id' => count($GLOBALS['mails']) + 1, 'status' => 'sent', 'mode' => 'manual', 'to_address' => $to);

	return array('success' => true);
}

// The functions as they are written, with what they call in these files and
// without the files they load.
pg_test_functions_define(array(
	'includes/workspace/change_erp_invoice.php' => array_keys(pg_test_functions_of_file('includes/workspace/change_erp_invoice.php')),
	'includes/workspace/change_erp_payment.php' => array_keys(pg_test_functions_of_file('includes/workspace/change_erp_payment.php')),
	'includes/erp/cash.php'                     => array('erp_post_receipt', 'erp_receipt_tills_offered', 'erp_till_usual_method', 'erp_till_option_label'),
	'includes/erp/cash_rounding.php'            => array('erp_cash_rounding_exact'),
	'includes/erp/settlement.php'               => array('erp_invoice_open_amount'),
	'includes/erp/fx.php'                       => array('erp_fx_money_currency'),
	'includes/erp/invoice_manual.php'           => array('erp_invoice_issue', 'erp_invoice_draft_digest'),
	'includes/erp/products.php'                 => array(),
	'includes/erp/on_behalf.php'                => array(),
	'includes/erp/invoice_orders.php'           => array(),
	'includes/erp/money.php'                    => array(),
	'includes/fn/order_payment_received.php'    => array('pg_order_payment_received_offered'),
	'includes/fn/ecommerce.php'                 => array('pg_order_awaiting_payment'),
	'includes/fn/card_charge.php'               => array(),
	'includes/fn/transfer_payment_known.php'    => array(),
	'includes/fn/order_currency.php'            => array(),
), '', function ($code) {
	return preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);
});

// A card as it is proposed, and its press later: what ws_change_apply() does
// with an invoice between the two.
function card($action, $values = array())
{
	$list = array();

	foreach ($values as $name => $value) {
		$list[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	return array('action' => $action, 'fields' => ws_erp_invoice_fill($action, $GLOBALS['invoice'], $list));
}

function press($card)
{
	$record = $GLOBALS['invoice'];
	$moved = ws_erp_invoice_moved($card['action'], $record, $card['fields']);

	if ($moved !== '') {
		return $moved;
	}

	$record['seen'] = array_column($card['fields'], 'seen', 'name');
	$done = ws_change_write_erp_invoice(array('id' => 9, 'erp_cash' => empty($GLOBALS['site']['no_cash'])), $card['action'], $record, array_column($card['fields'], 'to', 'name'));

	return $done['ok'] ? $done['told'] : $done['error'];
}

$out = eval($argv[1]);
echo json_encode(array('out' => $out, 'did' => $did));
