<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the paper of a receipt and a payment (includes/erp/receipt_paper.php):
 * what it says of money that was set against documents, was not, was held as
 * a deposit, taken back or bounced; what it never says; which movement has
 * none; the browser's print of a paper read from right to left; the reader of
 * the figures; and the screen, the file and the e-mail around it.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_letters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');

// Every paper of the tests, drawn once in a process of its own: a store in
// US dollars, an account in Maine. case => page (its words), html, data, no
// (why it has no paper), unsent (why it is not e-mailed), file, mail (what an
// e-mail starts with) and body (the e-mail). Null when PHP cannot be started.
function erp_receipt_paper_test_run()
{
	static $run = null;

	if ($run !== null) {
		return $run;
	}

	$run = pg_test_php_run(<<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('SOFTWARE_LANGUAGE', 'en');
define('ORGANIZATION_NAME', 'Harbour & Co.');
define('ORGANIZATION_COUNTRY', 'US');
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('DATE_FORMAT', 'month_day');
function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function db_items($sql) { return (strpos($sql, 'FROM currencies') !== false) ? array(array('code' => 'EUR', 'symbol' => '€')) : array(); }
function db_item($sql) { return null; }
function db_value($sql) { return (strpos($sql, 'default_selected') !== false) ? 'US' : ''; }
function db_values($sql) { return array(); }
function waf_table_has_column($table, $column) { return false; }
function pg_schema_has($table, $column = '') { return false; }
function prepare_form_data_for_output($value, $type, $html = true, $format = '') { return (string) $value; }
function pg_sw_default_date_format($type) { return ''; }
foreach (array('lang_files', 'lang', 'translate', 'content', 'geo', 'list_paging', 'order_view', 'country_states', 'address_order', 'text_direction', 'pdf_rtl', 'pdf_letters', 'privacy', 'config_text', 'currency', 'software_languages') as $module) {
	if (is_file($pg_dir . '/includes/fn/' . $module . '.php')) { require_once $pg_dir . '/includes/fn/' . $module . '.php'; }
}
require $pg_dir . '/includes/sales_map.php';
foreach (array('money', 'fx', 'accounts', 'document', 'cheques', 'receipt_numbers', 'mail', 'receipt_paper') as $module) {
	require_once $pg_dir . '/includes/erp/' . $module . '.php';
}

$paper = function (array $receipt = array(), array $more = array()) {
	return $more + array(
		'receipt' => $receipt + array('id' => '12', 'doc_type' => 'collection', 'full_number' => 'PGFR2026000000012', 'doc_date' => '2026-03-04', 'payment_method' => 'transfer', 'amount' => '50000', 'amount_base' => '50000',
			'currency' => 'USD', 'exchange_rate' => '1.00000000', 'account_id' => '7', 'account_title' => 'Northwind Books', 'account_tax_number' => '98-7654321', 'cash_account_name' => 'Secret drawer',
			'description' => 'Secret words', 'reversal_id' => null, 'ledger_id' => '40', 'created_at' => '1772600000'),
		'account' => array('title' => 'Northwind Books', 'email' => 'books@example.com', 'invoice_email' => '', 'tax_office' => '', 'address' => '44 Elm Avenue', 'district' => '', 'city' => 'Portland', 'state' => 'ME',
			'country_code' => 'US', 'postcode' => '04101', 'phone' => '+1 207 555 0100', 'notes' => 'Secret note'),
		'cheque' => null, 'description' => 'June rent', 'reversed_on' => '', 'rounding' => 0, 'settled' => array(), 'unallocated' => 0,
		'deposit' => array('mark' => 0, 'left' => 0, 'given' => array(), 'gives_back' => 0, 'gives_back_name' => ''), 'as_of' => '2026-04-05',
	);
};
$settled = function ($number, $amount, $open, $currency = 'USD', $theirs = '') {
	return array('full_number' => $number, 'supplier_invoice_no' => $theirs, 'issue_date' => '2026-03-01', 'amount' => (string) $amount, 'amount_base' => (string) ($amount * 2), 'open_amount' => $open, 'invoice_currency' => $currency);
};
$cheque = function ($status, $close_id, $kind = 'cheque') {
	return array('kind' => $kind, 'serial_no' => 'A-1', 'bank_name' => 'Harbor Bank', 'drawer' => 'Secret drawer', 'notes' => 'Secret note', 'status' => $status, 'due_date' => '2026-05-06', 'closed_date' => '2026-05-07', 'open_cash_id' => '12', 'close_cash_id' => (string) $close_id);
};
$payment = array('id' => '13', 'doc_type' => 'payment', 'full_number' => 'PGFG2026000000003');
$deposit = array('mark' => 1, 'left' => 30000, 'given' => array(array('id' => '20', 'amount' => '20000')), 'gives_back' => 0, 'gives_back_name' => '');
$token = str_repeat('a1', 32);
$template = (string) file_get_contents($pg_dir . '/includes/erp/templates/receipt.html');
$out = array();

foreach (array(
	'advance' => $paper(array(), array('unallocated' => 50000)),
	'full' => $paper(array(), array('settled' => array($settled('PGF1', 50000, 0)))),
	'three' => $paper(array(), array('unallocated' => 5000, 'settled' => array($settled('PGF1', 10000, 0), $settled('PGF2', 20000, 0), $settled('PGF3', 15000, 15001)))),
	'euro' => $paper(array('currency' => 'EUR', 'exchange_rate' => '2.00000000', 'amount_base' => '100000'), array('settled' => array($settled('PGF1', 30000, 700, 'EUR')))),
	'no_number' => $paper(array('full_number' => '')),
	'cancelled' => $paper(array('reversal_id' => '13'), array('reversed_on' => '2026-03-09', 'unallocated' => 50000)),
	'cheque' => $paper(array('payment_method' => 'cheque'), array('cheque' => $cheque('portfolio', 0), 'unallocated' => 50000)),
	'bounced' => $paper(array('payment_method' => 'cheque'), array('cheque' => $cheque('bounced', 13), 'unallocated' => 50000)),
	'bounced_note' => $paper(array('payment_method' => 'other'), array('cheque' => $cheque('bounced', 13, 'note'))),
	'bounce_row' => $paper(array('full_number' => '') + $payment, array('cheque' => $cheque('bounced', 13))),
	'passed_on' => $paper($payment, array('cheque' => $cheque('endorsed', 13))),
	'supplier' => $paper($payment, array('settled' => array($settled('PGFA1', 20000, 5000, 'USD', 'PM-7781')))),
	'refund' => $paper($payment, array('description' => 'Refund of a returned book', 'unallocated' => 50000)),
	'deposit' => $paper(array(), array('unallocated' => 30000, 'deposit' => $deposit)),
	'gives_back' => $paper($payment, array('deposit' => array('mark' => 2, 'given' => array(), 'gives_back' => 12, 'gives_back_name' => 'PGFR2026000000012') + $deposit)),
	'rounded' => $paper(array('amount' => '25780', 'payment_method' => 'cash'), array('rounding' => 4)),
	'erased' => $paper(array('account_title' => 'Deleted customer', 'account_tax_number' => '', 'payment_method' => 'cheque'), array(
		'account' => array('title' => 'Deleted customer', 'email' => $token, 'invoice_email' => ''), 'cheque' => $cheque('portfolio', 0), 'description' => 'Rent of Jane Doe', 'unallocated' => 50000)),
) as $case => $one) {
	$data = erp_receipt_paper_data($one);
	$html = erp_template_render($template, $data);
	$out[$case] = array(
		'html' => $html, 'data' => $data,
		'page' => html_entity_decode(strip_tags(preg_replace('~<style.*?</style>|<!--.*?-->~s', '', $html)), ENT_QUOTES, 'UTF-8'),
		'no' => erp_receipt_paper_refusal($one), 'unsent' => erp_receipt_mail_refusal($one),
		'file' => erp_receipt_file_name($one['receipt']), 'mail' => erp_receipt_mail_defaults($one), 'body' => erp_receipt_mail_html($one, 'x', ''),
	);
}

$out['arabic'] = array('html' => erp_template_render($template, array('language' => 'ar') + $out['advance']['data']));
$out['odd_name'] = array('file' => erp_receipt_file_name(array('full_number' => 'PGFR/1') + $paper()['receipt']));
echo json_encode($out);
PHP
	);

	pg_assert_true(($run === null) || !isset($run['error']), 'the run answers: ' . substr((string) ($run['error'] ?? ''), 0, 900));
	$run = isset($run['error']) ? array() : (array) $run;

	return $run;
}

function erp_receipt_paper_test_says($case, array $says, array $never = array())
{
	$run = erp_receipt_paper_test_run();

	if (!isset($run[$case])) {
		return;
	}

	foreach ($says as $words) {
		pg_assert_contains($words, $run[$case]['page'], $case);
	}
	foreach (array_merge($never, array('Secret', '{{')) as $words) {
		pg_assert_same(false, strpos($run[$case]['page'], $words), $case . ' never says: ' . $words);
	}
}

function test_erp_receipt_paper_of_an_advance()
{
	erp_receipt_paper_test_says('advance',
		array('Harbour & Co.', 'RECEIPT', 'PGFR2026000000012', '2026-03-04', 'RECEIVED FROM', 'Northwind Books', '44 Elm Avenue', '98-7654321', '$500.00', 'Bank transfer', 'June rent', 'Not set against any document', 'as of 2026-04-05'),
		array('The receipt was set against', 'CANCELLED'));
}

function test_erp_receipt_paper_names_its_documents()
{
	erp_receipt_paper_test_says('full', array('The receipt was set against', 'PGF1', 'Left to pay on it', '$0.00'), array('Not set against any document'));
	erp_receipt_paper_test_says('three', array('PGF1', 'PGF2', 'PGF3', '$100.00', '$200.00', '$150.00', '$150.01', 'Not set against any document', '$50.00', 'as of 2026-04-05'));

	// What is left of three documents is told for each and never added.
	$run = erp_receipt_paper_test_run();
	pg_assert_same(array('$0.00', '$0.00', '$150.01'), array_column($run['three']['data']['documents'] ?? array(), 'open'));
}

// Each amount in its own currency with the home value beside it.
function test_erp_receipt_paper_in_another_currency()
{
	erp_receipt_paper_test_says('euro', array('€500.00', '$1,000.00', 'Exchange Rate (USD)', '2.0000', '€300.00', '$600.00', '€7.00'));
}

function test_erp_receipt_paper_without_a_number()
{
	$run = erp_receipt_paper_test_run();

	erp_receipt_paper_test_says('no_number', array('Receipt 2026-03-04', 'Bank transfer'), array('Receipt No', '#12'));
	pg_assert_same('receipt_2026-03-04', $run['no_number']['file'] ?? null);
	pg_assert_same('PGFR_1', $run['odd_name']['file'] ?? null, 'safe in a header');
	pg_assert_same('Harbour & Co. - Receipt 2026-03-04', $run['no_number']['mail']['subject'] ?? null);
}

function test_erp_receipt_paper_of_money_taken_back()
{
	$run = erp_receipt_paper_test_run();

	erp_receipt_paper_test_says('cancelled', array('PGFR2026000000012', 'CANCELLED', 'Cancelled on 2026-03-09'), array('Not set against any document', 'as of'));
	pg_assert_same('A cancelled document is not sent.', $run['cancelled']['unsent'] ?? null);

	erp_receipt_paper_test_says('cheque', array('Cheque A-1 · Harbor Bank · Due Date 2026-05-06', 'Not set against any document'), array('returned unpaid', 'June rent'));
	erp_receipt_paper_test_says('bounced', array('PGFR2026000000012', 'The cheque was returned unpaid on 2026-05-07.'), array('CANCELLED', 'Not set against any document'));
	erp_receipt_paper_test_says('bounced_note', array('The promissory note was returned unpaid on 2026-05-07.'));
	pg_assert_same('', $run['bounced']['unsent'] ?? null, 'its giver may be told by e-mail');
	pg_assert_contains('The cheque was returned unpaid on 2026-05-07.', $run['bounced']['body'] ?? '');

	// The row that sends the cheque back pays nobody.
	pg_assert_true(($run['bounce_row']['no'] ?? '') !== '', 'it has no paper');
	pg_assert_same($run['bounce_row']['no'] ?? null, $run['bounce_row']['unsent'] ?? null, 'and is not e-mailed');
	pg_assert_same('', $run['passed_on']['no'] ?? null, 'a cheque passed on pays a supplier');
}

function test_erp_receipt_paper_of_a_payment()
{
	$never = array('RECEIVED FROM', 'Amount received', 'The receipt was set against', 'Receipt No');

	erp_receipt_paper_test_says('supplier', array('PAYMENT VOUCHER', 'PAID TO', 'Amount paid', 'The payment was set against', 'PGFA1', 'Your document number: PM-7781', '$50.00'), $never);
	erp_receipt_paper_test_says('refund', array('PAID TO', 'Refund of a returned book', 'Not set against any document'), $never);
	pg_assert_contains('We have made a payment to you.', erp_receipt_paper_test_run()['refund']['mail']['message'] ?? '');
}

function test_erp_receipt_paper_of_a_deposit()
{
	erp_receipt_paper_test_says('deposit', array('Held as a deposit, to be given back', '$300.00', 'Given back so far', '$200.00', 'The deposit still held'), array('The receipt was set against', 'Not set against any document'));
	erp_receipt_paper_test_says('gives_back', array('Gives back the deposit of PGFR2026000000012'), array('Held as a deposit', 'Not set against any document'));
}

function test_erp_receipt_paper_rounded_cash()
{
	erp_receipt_paper_test_says('rounded', array('$257.80', 'Cash rounding', '$257.84'));
	erp_receipt_paper_test_says('advance', array(), array('Cash rounding'));
}

function test_erp_receipt_paper_of_an_erased_person()
{
	erp_receipt_paper_test_says('erased', array('Deleted customer', 'Cheque', '$500.00'), array('Jane', str_repeat('a1', 32), 'A-1', 'Harbor Bank'));
	pg_assert_same('', erp_receipt_paper_test_run()['erased']['mail']['to'] ?? null, 'there is nobody to write to');
}

// The paper's template is one of the shipped ones, which are turned round for
// a language read from right to left: by the PDF, and by the browser's print.
function test_erp_receipt_paper_from_right_to_left()
{
	$run = erp_receipt_paper_test_run();

	if (!isset($run['arabic'])) {
		return;
	}

	pg_assert_contains('data-pg-mirror="1"', $run['arabic']['html']);
	$print = erp_document_print_page($run['arabic']['html']);

	foreach (array('<html dir="rtl" data-pg-mirror="1"', '.doc { text-align: left; }', 'margin-right: auto;', '.doc td { padding: 2px 12px 2px 0;', 'padding: 10px 12px; margin: 16px 0 12px 0;', 'window.print()') as $part) {
		pg_assert_contains($part, $print);
	}

	pg_assert_same($run['advance']['html'], erp_document_mirrored_page($run['advance']['html']), 'any other language prints as it did');
}

// The gathered figures over a copy of the tables: the receipt's allocations
// from their one reader, one taken back whole left out, returns counted.
function test_erp_receipt_paper_reads_the_allocations()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function waf_table_has_column($table, $column) { return true; }
function db_items($sql) { return $GLOBALS['pdo']->query(preg_replace('/\bIF\(/', 'IIF(', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function erp_account($id) { return db_item("SELECT * FROM erp_accounts WHERE id = " . (int) $id); }
function erp_receipt($id) { return db_item("SELECT c.*, 'Northwind' AS account_title, '' AS account_tax_number, (SELECT l.id FROM erp_account_transactions l WHERE l.doc_type = c.doc_type AND l.doc_id = c.id) AS ledger_id,
	(SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id) AS reversal_id FROM erp_cash_transactions c WHERE c.id = " . (int) $id); }
function erp_cheque_for_cash($id) { return null; }
function erp_outsider_statement_rows(array $rows) { return $rows; }
function erp_held_deposit_state($receipt) { return array('mark' => 0, 'left' => 0, 'given' => array(), 'gives_back' => 0); }
function erp_held_deposit_gone($txn) { return 0; }
foreach (array(
	'CREATE TABLE erp_accounts (id INT, title TEXT)',
	'CREATE TABLE erp_cash_transactions (id INT, doc_type TEXT, doc_id INT, doc_date TEXT, direction TEXT, amount INT, account_id INT)',
	'CREATE TABLE erp_account_transactions (id INT, account_id INT, doc_type TEXT, doc_id INT, direction TEXT, amount INT, amount_base INT, description TEXT, held_deposit INT DEFAULT 0)',
	'CREATE TABLE erp_invoices (id INT, parent_invoice_id INT, doc_type TEXT, full_number TEXT, status TEXT, currency TEXT, grand_total INT, paid_total INT, issue_date TEXT, supplier_invoice_no TEXT)',
	'CREATE TABLE erp_settlements (id INT, invoice_id INT, account_txn_id INT, amount INT, amount_base INT, doc_date TEXT, created_at INT)',
	"INSERT INTO erp_accounts VALUES (7, 'Northwind')",
	"INSERT INTO erp_cash_transactions VALUES (12, 'collection', 0, '2026-03-04', 'in', 50000, 7), (13, 'collection', 0, '2026-03-05', 'in', 900, 7), (14, 'cancel', 13, '2026-03-06', 'out', 900, 7)",
	"INSERT INTO erp_account_transactions VALUES (40, 7, 'collection', 12, 'credit', 50000, 50000, 'June rent', 0), (41, 7, 'collection', 13, 'credit', 900, 900, 'x', 0)",
	"INSERT INTO erp_invoices VALUES (1, 0, 'invoice', 'F1', 'paid', 'USD', 10000, 10000, '2026-03-01', ''), (2, 0, 'invoice', 'F2', 'partially_paid', 'USD', 30000, 20000, '2026-03-02', ''), (3, 0, 'invoice', 'F3', 'issued', 'USD', 5000, 0, '2026-03-03', ''), (4, 2, 'return', 'R1', 'issued', 'USD', 4000, 0, '2026-03-04', '')",
	// F2 took 25,000 and gave 5,000 of it back on another day; F3 gave all back.
	"INSERT INTO erp_settlements VALUES (1, 1, 40, 10000, 10000, '2026-03-04', 1), (2, 2, 40, 25000, 25000, '2026-03-04', 1), (3, 2, 40, -5000, -5000, '2026-04-01', 2), (4, 3, 40, 5000, 5000, '2026-03-04', 1), (5, 3, 40, -5000, -5000, '2026-04-01', 2)",
) as $statement) { $pdo->exec($statement); }
require $pg_dir . '/includes/fn/erp_settled.php';
require $pg_dir . '/includes/erp/settlement.php';
require $pg_dir . '/includes/erp/receipt_paper.php';
$paper = erp_receipt_paper(12);
$gone = erp_receipt_paper(13);
echo json_encode(array(
	'documents' => array_map(function ($row) { return array($row['full_number'], (int) $row['amount'], $row['open_amount'], $row['issue_date']); }, $paper['settled']),
	'unallocated' => $paper['unallocated'], 'missing' => erp_receipt_paper(99),
	'gone' => array($gone['reversed_on'], $gone['settled'], $gone['unallocated']),
));
PHP
	);

	pg_assert_true(is_array($run) && !isset($run['error']), 'the run answers: ' . substr((string) ($run['error'] ?? ''), 0, 700));

	if (!is_array($run) || isset($run['error'])) {
		return;
	}

	pg_assert_same(array(array('F1', 10000, 0, '2026-03-01'), array('F2', 20000, 6000, '2026-03-02')), $run['documents'], 'what stands, less what a return gave back');
	pg_assert_same(20000, $run['unallocated']);
	pg_assert_same(null, $run['missing']);
	pg_assert_same(array('2026-03-06', array(), 0), $run['gone'], 'a cancelled one says its day alone');
}

// Who may open the receipt may print it; the paper's e-mails are recorded as
// the movement's, and an erasure finds them and their lines in the log.
function test_erp_receipt_paper_doors()
{
	$file = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_erp_receipt_pdf.php');
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_receipt.php');
	$privacy = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

	pg_assert_contains("validate_erp_access(\$user, 'cash')", $file);
	pg_assert_contains("validate_erp_access(\$user, 'cash')", $screen);
	pg_assert_true(strpos($screen, 'erp_receipt_mail_posted(') > strpos($screen, 'validate_token_field();'), 'the form\'s token is asked first');
	pg_assert_contains("'receipt' => 'erp_cash_transactions'", $privacy);

	$types = array_column(erp_audit_mail_sentence_keys(), 'type');
	pg_assert_same(3, count(array_keys($types, 'receipt', true)), 'a receipt, a payment, and either through the API');
	$line = lang(array('string' => 'erp payment {var:1} was e-mailed to {var:2}', 'vars' => array('#13', 'jane@example.com')));
	$read = erp_audit_erase_mail_sentence($line, array('receipt' => array('#13')), function () { return 'gone'; }, erp_audit_sentences(erp_audit_mail_sentence_keys(), defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'en'));
	pg_assert_same(false, strpos($read['line'], 'jane@'), 'one without a number too');
}
