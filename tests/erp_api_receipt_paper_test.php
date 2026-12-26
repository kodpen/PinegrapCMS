<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the paper of a receipt or a payment over the external API
 * (erp.receipts.document and erp.receipts.email): who may call them, which
 * movement has no paper or is not sent, what a dry run leaves alone, what a
 * send records, and that the paper's file is loaded by these calls alone. The
 * handlers run in a PHP process of their own over the real paper; the
 * database, the PDF and the outgoing mail are stand-ins.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs a call and returns {status, code, field, message, body, warnings,
// mails, writes, log, loaded}; null when PHP cannot be started again.
// $case: receipt, cheque, account, deposit, cash (the owner's right), dry,
// sent (the mail server takes it).
function erp_api_receipt_paper_test_run($handler, array $params, array $case = array())
{
	$run = pg_test_php_run('$handler = ' . var_export($handler, true) . '; $params = ' . var_export($params + array('id' => 12), true) . '; $case = ' . var_export($case, true) . ";\n" . <<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('PG_API_ENTRY', true);
define('SOFTWARE_LANGUAGE', 'en');
define('ORGANIZATION_NAME', 'Harbour & Co.');
define('ORGANIZATION_COUNTRY', 'US');
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('DATE_FORMAT', 'month_day');
$GLOBALS['case'] = $case + array('cash' => 1, 'dry' => false, 'sent' => true, 'cheque' => null, 'deposit' => array(), 'account' => array(), 'receipt' => array());
$GLOBALS['mails'] = $GLOBALS['writes'] = $GLOBALS['log'] = $GLOBALS['warnings'] = array();

function answer($status, $body, $code = '', $message = '', $field = '')
{
	echo json_encode(array('status' => $status, 'code' => $code, 'message' => $message, 'field' => (string) $field, 'body' => $body, 'warnings' => $GLOBALS['warnings'],
		'mails' => $GLOBALS['mails'], 'writes' => $GLOBALS['writes'], 'log' => $GLOBALS['log'], 'loaded' => $GLOBALS['loaded']));
	exit(0);
}
function api_current_app() { return array('name' => 'Bank feed', 'api_key' => 'k', 'owner' => array('id' => 9, 'username' => 'ada', 'role' => 3, 'manage_erp' => 1, 'manage_erp_cash' => $GLOBALS['case']['cash'])); }
function api_fail($status, $code, $message, $field = null) { answer($status, null, $code, $message, $field); }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_ok($data, $status = 200) { answer($status, $data); }
function api_answer_warnings($add = null) { $GLOBALS['warnings'] = array_merge($GLOBALS['warnings'], (array) $add); }
function api_dry_run_stop($would, $resource, $detail = array()) { if ($GLOBALS['case']['dry']) { answer(200, array('would' => $would, 'resource' => $resource, 'detail' => $detail)); } }

function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function db($sql) { $GLOBALS['writes'][] = $sql; return true; }
function db_items($sql) { return array(); }
function db_item($sql) { return null; }
function db_values($sql) { return array(); }
function db_value($sql)
{
	if (strpos($sql, 'SELECT held_deposit FROM erp_account_transactions') === 0) { return (string) ($GLOBALS['case']['deposit']['mark'] ?? 0); }
	if (strpos($sql, 'FROM erp_cash_transactions') !== false) { return '2026-03-09'; }

	return (strpos($sql, 'default_selected') !== false) ? 'US' : '';
}
function waf_table_has_column($table, $column) { return ($table === 'erp_document_mails'); }
function pg_schema_has($table, $column = '') { return false; }
function erp_overdue_column_exists($table, $column) { return ($column === 'held_deposit'); }
function prepare_form_data_for_output($value, $type, $html = true, $format = '') { return (string) $value; }
function pg_sw_default_date_format($type) { return ''; }
function log_activity($what, $who = '') { $GLOBALS['log'][] = $who . ': ' . $what; }
function email($mail) { $GLOBALS['mails'][] = array('to' => $mail['to'], 'subject' => $mail['subject'], 'body' => $mail['body'], 'file' => $mail['attachments'][0]['name']); return $GLOBALS['case']['sent']; }
function pg_mail_failure_sentence($text) { return $text; }

function erp_receipt($id)
{
	if ((int) $id !== 12) { return null; }

	return $GLOBALS['case']['receipt'] + array('id' => '12', 'doc_type' => 'collection', 'full_number' => 'PGFR2026000000012', 'doc_date' => '2026-03-04', 'payment_method' => 'transfer', 'amount' => '50000',
		'amount_base' => '50000', 'currency' => 'USD', 'exchange_rate' => '1.00000000', 'account_id' => '7', 'account_title' => 'Northwind Books', 'account_tax_number' => '', 'cash_account_name' => 'Secret drawer',
		'description' => 'Secret words', 'reversal_id' => null, 'ledger_id' => '40', 'created_at' => '1772600000');
}
function erp_account($id)
{
	return $GLOBALS['case']['account'] + array('title' => 'Northwind Books', 'email' => 'books@example.com', 'invoice_email' => 'invoices@example.com', 'tax_office' => '', 'address' => '44 Elm Avenue',
		'district' => '', 'city' => 'Portland', 'state' => 'ME', 'country_code' => 'US', 'postcode' => '04101', 'phone' => '');
}
function erp_account_language($id) { return ''; }
function erp_outsider_lang($language, callable $build) { return $build(); }
function erp_outsider_statement_rows($rows) { return $rows; }
function erp_cheque_for_cash($id) { return $GLOBALS['case']['cheque']; }
function erp_txn_settlements($id) { return array(); }
function erp_txn_unallocated($id) { return 50000; }
function erp_invoices_returned_totals($documents) { return array(); }
function erp_invoice_pdf($html) { return 'PDF of ' . html_entity_decode(strip_tags(preg_replace('~<style.*?</style>|<!--.*?-->~s', '', $html)), ENT_QUOTES, 'UTF-8'); }
function erp_mail_record($type, $id, $mode, $to, $subject, $message, $user_id) { $GLOBALS['writes'][] = 'mail of ' . $type . ' ' . $id . ' to ' . $to . ' by ' . $user_id; return 5; }
function erp_mail_settle($id, $sent, $file, $error) { if ($id > 0) { $GLOBALS['writes'][] = 'mail ' . $id . ($sent ? ' sent' : ' failed'); } }
function erp_reconciliation_sender() { return 'shop@example.com'; }

foreach (array('lang_files', 'lang', 'translate', 'content', 'geo', 'list_paging', 'order_view', 'country_states', 'address_order', 'text_direction', 'pdf_rtl', 'pdf_merge', 'pdf_letters', 'privacy', 'config_text', 'currency', 'software_languages', 'pasted_address') as $module) {
	if (is_file($pg_dir . '/includes/fn/' . $module . '.php')) { require_once $pg_dir . '/includes/fn/' . $module . '.php'; }
}
require $pg_dir . '/includes/sales_map.php';
// A file whose functions above stand in for its own.
foreach (array('accounts' => 'erp_account|erp_account_language|erp_outsider_lang', 'document' => 'erp_invoice_pdf', 'cheques' => 'erp_cheque_for_cash', 'mail' => 'erp_mail_record|erp_mail_settle') as $module => $names) {
	eval('?>' . preg_replace('/^function (' . $names . ')\(/m', 'function real_$1(', (string) file_get_contents($pg_dir . '/includes/erp/' . $module . '.php')));
}
foreach (array('money', 'fx', 'receipt_numbers', 'api_resources') as $module) {
	require_once $pg_dir . '/includes/erp/' . $module . '.php';
}
$GLOBALS['loaded'] = function_exists('erp_receipt_paper');
$handler($params);
PHP
	);

	pg_assert_true(($run === null) || !isset($run['error']), 'the run answers: ' . substr((string) ($run['error'] ?? ''), 0, 900));

	return isset($run['error']) ? null : $run;
}

function erp_api_receipt_paper_test_cases()
{
	$cheque = array('kind' => 'cheque', 'serial_no' => 'A-1', 'bank_name' => 'Harbor Bank', 'status' => 'bounced', 'due_date' => '2026-05-06', 'closed_date' => '2026-05-07', 'open_cash_id' => '12', 'close_cash_id' => '13');

	return array(
		'receipt' => array(),
		'payment' => array('receipt' => array('doc_type' => 'payment', 'full_number' => 'PGFG2026000000003')),
		'deposit' => array('deposit' => array('mark' => 1, 'left' => 50000)),
		'bounced' => array('receipt' => array('payment_method' => 'cheque'), 'cheque' => $cheque),
		'bounce_row' => array('receipt' => array('doc_type' => 'payment', 'payment_method' => 'cheque'), 'cheque' => array('open_cash_id' => '11', 'close_cash_id' => '12') + $cheque),
		'cancelled' => array('receipt' => array('reversal_id' => '14')),
	);
}

function erp_api_receipt_paper_test_route($id)
{
	foreach (erp_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return array('scope' => '', 'params' => array(), 'description' => '', 'returns' => null, 'dry_run' => false, 'method' => '', 'path' => '');
}

function test_erp_api_receipt_paper_routes()
{
	$document = erp_api_receipt_paper_test_route('erp.receipts.document');
	$email = erp_api_receipt_paper_test_route('erp.receipts.email');

	pg_assert_same(array('GET', '/erp/receipts/{id}/document', 'erp_cash:read', 'ErpDocument'), array($document['method'], $document['path'], $document['scope'], $document['returns']));
	pg_assert_same(array('POST', '/erp/receipts/{id}/email', 'erp_cash:write', true), array($email['method'], $email['path'], $email['scope'], !empty($email['dry_run'])));
	pg_assert_same(array('id', 'to', 'subject', 'message'), array_column($email['params'], 'name'));
	pg_assert_contains('409 receipt_not_sendable', $email['description']);
	pg_assert_same('Addresses, separated by commas. The account\'s main address, or its invoice address when it has no other, when left out.', $email['params'][1]['description'] ?? '', 'the default the paper has on its screen');
	pg_assert_same(false, !empty($email['moves_money']), 'no till moves');
}

// Neither cash scope without the owner's cash right, as on the screen; the
// accountant reads the paper and sends none.
function test_erp_api_receipt_paper_scopes_follow_the_owner()
{
	$read = erp_api_receipt_paper_test_route('erp.receipts.document')['scope'];
	$write = erp_api_receipt_paper_test_route('erp.receipts.email')['scope'];

	foreach (array(
		'no cash right' => array(array('manage_erp' => 1), false, false),
		'cash right' => array(array('manage_erp' => 1, 'manage_erp_cash' => 1), true, true),
		'accountant' => array(array('manage_erp' => 1, 'manage_erp_cash' => 1, 'manage_erp_readonly' => 1), true, false),
	) as $case => $one) {
		$scopes = erp_owner_scopes(array('role' => 3) + $one[0]);
		pg_assert_same(array($one[1], $one[2]), array(in_array($read, $scopes, true), in_array($write, $scopes, true)), $case);
	}
}

function test_erp_api_receipt_paper_document_of_each_movement()
{
	$cases = erp_api_receipt_paper_test_cases();

	foreach (array(
		'receipt' => array('PGFR2026000000012', 'RECEIPT'),
		'payment' => array('PGFG2026000000003', 'PAYMENT VOUCHER'),
		'deposit' => array('PGFR2026000000012', 'Held as a deposit, to be given back'),
		'bounced' => array('PGFR2026000000012', 'The cheque was returned unpaid on 2026-05-07.'),
		'cancelled' => array('PGFR2026000000012', 'Cancelled on 2026-03-09'),
	) as $case => $says) {
		$run = erp_api_receipt_paper_test_run('erp_api_receipts_document', array(), $cases[$case]);

		if ($run === null) {
			continue;
		}

		pg_assert_same(array(200, $says[0] . '.pdf', 'application/pdf'), array($run['status'], $run['body']['filename'] ?? '', $run['body']['content_type'] ?? ''), $case);
		$page = (string) base64_decode((string) ($run['body']['content_base64'] ?? ''));
		pg_assert_contains($says[1], $page, $case);
		pg_assert_same(false, strpos($page, 'Secret'), $case . ': no till and no words of the staff');
		pg_assert_same(array(array(), array(), array(), array()), array($run['mails'], $run['writes'], $run['log'], $run['warnings']), $case . ' is only read');
		pg_assert_same(false, $run['loaded'], 'the paper\'s file is loaded by the call, not with the API');
	}
}

// The row that sends a bounced cheque back, and a movement that is not there.
function test_erp_api_receipt_paper_without_a_paper()
{
	foreach (array('erp_api_receipts_document', 'erp_api_receipts_email') as $handler) {
		$run = erp_api_receipt_paper_test_run($handler, array(), erp_api_receipt_paper_test_cases()['bounce_row']);
		$gone = erp_api_receipt_paper_test_run($handler, array('id' => 99));

		if (($run === null) || ($gone === null)) {
			continue;
		}

		pg_assert_same(array(404, 'not_found', array()), array($run['status'], $run['code'], $run['mails']), $handler);
		pg_assert_contains('pays nobody', $run['message']);
		pg_assert_same(array(404, 'not_found', 'Receipt'), array($gone['status'], $gone['code'], $gone['message']), $handler);
	}
}

function test_erp_api_receipt_paper_letters_are_warned_of()
{
	foreach (array('erp_api_receipts_document' => false, 'erp_api_receipts_email' => true) as $handler => $dry) {
		$run = erp_api_receipt_paper_test_run($handler, array(), array('dry' => $dry, 'receipt' => array('account_title' => '青空書店')));

		if ($run !== null) {
			pg_assert_same(array(200, 1), array($run['status'], count($run['warnings'])), $handler);
			pg_assert_contains('PGFR2026000000012: the PDF shows empty boxes', $run['warnings'][0] ?? '', $handler);
		}
	}
}

// The scope is asked by the router; the right once more by the call.
function test_erp_api_receipt_paper_email_asks_the_cash_right()
{
	$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', array(), array('cash' => 0));

	if ($run !== null) {
		pg_assert_same(array(403, 'forbidden', array(), array()), array($run['status'], $run['code'], $run['mails'], $run['writes']));
	}
}

function test_erp_api_receipt_paper_email_refusals()
{
	foreach (array(
		'cancelled' => array(array(), erp_api_receipt_paper_test_cases()['cancelled'], array(409, 'receipt_not_sendable', '')),
		'a cancelled one is refused before its address' => array(array('to' => 'nope'), erp_api_receipt_paper_test_cases()['cancelled'], array(409, 'receipt_not_sendable', '')),
		'a bad address' => array(array('to' => 'nope'), array(), array(422, 'validation_failed', 'to')),
		'one bad of two' => array(array('to' => 'a@example.com, nope'), array(), array(422, 'validation_failed', 'to')),
		'no address' => array(array(), array('account' => array('email' => '', 'invoice_email' => '')), array(422, 'validation_failed', 'to')),
	) as $case => $one) {
		foreach (array(false, true) as $dry) {
			$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', $one[0], $one[1] + array('dry' => $dry));

			if ($run !== null) {
				pg_assert_same($one[2], array($run['status'], $run['code'], $run['field']), $case . ($dry ? ', rehearsed' : ''));
				pg_assert_same(array(array(), array(), array()), array($run['mails'], $run['writes'], $run['log']), $case . ' writes nothing');
			}
		}
	}
}

function test_erp_api_receipt_paper_email_rehearsed()
{
	foreach (array('to' => array('a@example.com, b@example.com', array('a@example.com', 'b@example.com')), 'left out' => array('', array('books@example.com'))) as $case => $one) {
		$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', array('to' => $one[0]), array('dry' => true));

		if ($run !== null) {
			pg_assert_same(array('would' => 'sent', 'resource' => 'erp_receipt_email', 'detail' => array('receipt_id' => 12, 'to' => $one[1])), $run['body'], $case);
			pg_assert_same(array(array(), array(), array()), array($run['mails'], $run['writes'], $run['log']), $case . ' writes and sends nothing');
		}
	}
}

function test_erp_api_receipt_paper_email_sent()
{
	$cases = erp_api_receipt_paper_test_cases();

	foreach (array('receipt' => 'PGFR2026000000012', 'payment' => 'PGFG2026000000003', 'deposit' => 'PGFR2026000000012', 'bounced' => 'PGFR2026000000012') as $case => $number) {
		$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', array(), $cases[$case]);

		if ($run === null) {
			continue;
		}

		pg_assert_same(array(200, array('receipt_id' => 12, 'to' => array('books@example.com'))), array($run['status'], $run['body']), $case);
		pg_assert_same(1, count($run['mails']), $case . ' goes out once');
		pg_assert_same(array(array('books@example.com'), $number . '.pdf'), array($run['mails'][0]['to'] ?? null, $run['mails'][0]['file'] ?? null), $case);
		pg_assert_contains($number, $run['mails'][0]['subject'] ?? '', $case);
		pg_assert_same(array('mail of receipt 12 to books@example.com by 9', 'mail 5 sent'), $run['writes'], $case . ' is kept with the movement');
		pg_assert_same('ada: ERP receipt ' . $number . ' was e-mailed to books@example.com through the API. (API: Bank feed, k)', end($run['log']), $case);
	}

	$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', array('to' => 'a@example.com', 'subject' => 'Your receipt', 'message' => 'Thank you, Ann.'));

	if ($run !== null) {
		pg_assert_same('Your receipt', $run['mails'][0]['subject'] ?? null);
		pg_assert_contains('Thank you, Ann.', $run['mails'][0]['body'] ?? '');
	}
}

function test_erp_api_receipt_paper_email_the_server_refused()
{
	$run = erp_api_receipt_paper_test_run('erp_api_receipts_email', array(), array('sent' => false));

	if ($run !== null) {
		pg_assert_same(array(503, 'service_unavailable'), array($run['status'], $run['code']));
		pg_assert_same(array(), $run['log'], 'no line says that it was sent');
		pg_assert_same(array('mail of receipt 12 to books@example.com by 9', 'mail 5 failed'), $run['writes'], 'and the list says that it failed');
	}
}

// The line of a send names an address: an erasure finds it, in English and in
// the site's language, and the trail reads it.
function test_erp_api_receipt_paper_line_is_erased()
{
	$key = 'ERP receipt {var:1} was e-mailed to {var:2} through the API.';

	foreach (array('en', 'tr') as $language) {
		$line = lang(array('string' => $key, 'vars' => array('PGFR2026000000012', 'jane@example.com'), 'language' => $language)) . ' (API: Bank feed, k)';
		$read = erp_audit_erase_mail_sentence($line, array('receipt' => array('PGFR2026000000012')), function () { return 'gone'; }, erp_audit_sentences(erp_audit_mail_sentence_keys(), $language));
		pg_assert_same(false, strpos($read['line'], 'jane@'), $language);
	}
}
