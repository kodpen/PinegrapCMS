<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a scene over one invoice for tests/workspace_change_erp_invoice_test.php
 * and prints what it returns as JSON: the real change_erp_invoice.php and the
 * real erp_invoice_issue(), draft digest and line amounts of the ERP, over a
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
	'currency' => 'USD', 'exchange_rate' => 1, 'full_number' => '', 'edoc_status' => 'none', 'edoc_provider' => '', 'notes' => '');
$lines = array(
	array('product_id' => 0, 'description' => 'Consulting', 'quantity' => 3, 'unit_price' => 3333, 'discount_rate' => 7, 'tax_rate' => 18),
	array('product_id' => 0, 'description' => 'Cloth', 'quantity' => 2, 'unit_price' => 1999, 'discount_rate' => 0, 'tax_rate' => 8),
);
$account = array('id' => 1, 'status' => 'active', 'kind' => 'customer', 'email' => 'buyer@example.test', 'invoice_mail' => 1);
$mails = array();
$site = array('provider' => '', 'auto' => false, 'credit' => '', 'lock' => '', 'series' => 'ABC', 'missing' => array(), 'send' => '');
$did = array();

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

	return (strpos($sql, 'FROM erp_invoices') !== false) ? $GLOBALS['invoice'] : null;
}
function db_items($sql) { return (strpos($sql, 'FROM erp_invoice_items') !== false) ? $GLOBALS['lines'] : array(); }
function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		did(strtok(substr($sql, 7), '('));

		return empty($GLOBALS['site']['mail_locked']) ? 1 : 0;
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
function erp_fx_currency_allowed($currency) { return $currency === 'USD'; }
function erp_zero_price_refusal($lines, $currency, $direction) { return in_array(0, array_column($lines, 'unit_price'), true) ? 'A line at 0?' : ''; }
function erp_credit_refusal($account, $amount) { return $GLOBALS['site']['credit']; }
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
	'includes/erp/invoice_manual.php'           => array('erp_invoice_issue', 'erp_invoice_draft_digest'),
	'includes/erp/products.php'                 => array(),
	'includes/erp/on_behalf.php'                => array(),
	'includes/erp/money.php'                    => array(),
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
	$done = ws_change_write_erp_invoice(array('id' => 9), $card['action'], $record, array_column($card['fields'], 'to', 'name'));

	return $done['ok'] ? $done['told'] : $done['error'];
}

$out = eval($argv[1]);
echo json_encode(array('out' => $out, 'did' => $did));
