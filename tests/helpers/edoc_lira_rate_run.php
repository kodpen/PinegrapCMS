<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds and sends invoices of a shop with the home currency given through
 * the Paraşüt and İşbaşı drivers, its recorded rates on an in-memory SQLite
 * copy of currency_rates, in a PHP of its own. Every request is noted and
 * answered by a stand-in; no service is reached. For
 * tests/erp_edoc_lira_rate_test.php.
 *
 * First argument, JSON: base, rates (rows of rate_date, base_code,
 * currency_code, rate, and source for one no feed gave) and invoices (columns, over a usual invoice). Prints
 * for each invoice what each driver's body holds and what a send did.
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
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_CODE', $shop['base']);
define('PARASUT_DEFAULT_PRODUCT_ID', '99');
define('PARASUT_COMPANY_ID', '1');

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite();
$pdo->exec('CREATE TABLE currency_rates (rate_date, base_code, currency_code, rate REAL, source DEFAULT \'frankfurter\')');
$pdo->exec('CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, parasut_invoice_id, parasut_edoc_id, parasut_job_id, parasut_job_expires_at INTEGER)');
$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name, short_description, price INTEGER, tax_rate, parasut_product_id)');
$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name, calendar_event_id INTEGER)');

foreach ($shop['rates'] as $rate) {
	$pdo->prepare('INSERT INTO currency_rates (rate_date, base_code, currency_code, rate, source) VALUES (?, ?, ?, ?, ?)')->execute(array_pad($rate, 5, 'frankfurter'));
}

function db_q($sql, $params = array())
{
	global $pdo;

	$query = $pdo->prepare($sql);
	$query->execute($params);

	return $query;
}
function db($sql) { return db_q($sql); }
function erp_query($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) ($text['vars'] ?? array())) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { global $logged; $logged[] = $text; }
function pg_schema_has($table, $column = null) { return false; }
function waf_table_has_column($table, $column) { return false; }
function pg_config_text($name) { return ''; }
function pg_config_text_claim($name, $old, $new) { return true; }
function pg_order_include_tax($order_id) { return 0; }
function erp_tax2_enabled() { return false; }

function edoc_lira_rate_run_answer($method, $path, $body)
{
	global $asked, $sent;

	$asked[] = $method . ' ' . preg_replace('/\?.*/', '', $path);
	$answer = array('http_code' => 200, 'raw' => '', 'error' => '', 'login_error' => '');

	if (strpos($path, '/sales_invoices') === 0) {
		$sent = $body['data']['attributes']['exchange_rate'] ?? null;

		return $answer + array('body' => array('data' => array('id' => '501', 'attributes' => array('net_total' => '120.0'))));
	}

	if (strpos($path, 'integrationInvoices') !== false) {
		$sent = $body['exchangeRate'];

		return $answer + array('body' => array('isError' => false, 'code' => 200, 'data' => array('invoiceId' => '1966')));
	}

	return $answer + array('body' => array('data' => ($method === 'GET') ? array() : array('id' => '7')));
}
function erp_edoc_parasut_request($method, $path, $body = null, $context = array()) { return edoc_lira_rate_run_answer($method, $path, $body); }
function erp_edoc_isbasi_request($method, $path, $body = null, $context = array()) { return edoc_lira_rate_run_answer($method, $path, $body); }

require_once PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php';

foreach (array('fx', 'document', 'order_bridge', 'edoc/registry') as $file) {
	require_once PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php';
}

// The drivers, their requests answered above.
$drivers = '';

foreach (array('isbasi', 'parasut') as $code) {
	$drivers .= '?>' . str_replace('function erp_edoc_' . $code . '_request(', 'function erp_edoc_' . $code . '_request_unused(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/' . $code . '.php')) . "\n";
}

eval($drivers);

$line = array('id' => 1, 'invoice_id' => 1, 'line_no' => 1, 'order_id' => 0, 'product_id' => 0, 'description' => 'Hizmet', 'quantity' => '1.0000', 'unit_price' => 10000, 'discount_rate' => '0.000',
	'discount_amount' => 0, 'tax_rate' => '20.000', 'tax_total' => 2000, 'line_total' => 10000, 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => '');
$party = array('title' => 'Ayşe Yılmaz', 'is_person' => true, 'tax_number' => '', 'tax_office' => '', 'email' => 'ayse@example.com', 'phone' => '', 'address' => 'Atatürk Cad. 1',
	'district' => 'Kadıköy', 'city' => 'İstanbul', 'country_code' => 'TR', 'postcode' => '34710');
$out = array();

foreach ($shop['invoices'] as $invoice) {
	$invoice += array('id' => 1, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS', 'full_number' => 'PGF2026000000009', 'account_id' => 7, 'order_id' => 0,
		'issue_date' => '2026-12-26', 'due_date' => '2026-12-26', 'exchange_rate_date' => '0000-00-00', 'subtotal' => 10000, 'discount_total' => 0, 'tax_total' => 2000, 'withholding_total' => 0,
		'grand_total' => 12000, 'is_internet_sale' => 0, 'notes' => '', 'payment_method' => '', 'edoc_external_id' => '', 'parasut_invoice_id' => '');
	$parasut = erp_edoc_parasut_invoice_payload($invoice, array($line), '555');
	$isbasi = erp_edoc_isbasi_invoice_payload($invoice, array($line), array('party' => $party));
	$row = array(
		'parasut' => $parasut['error'] ?? array($parasut['data']['attributes']['currency'], $parasut['data']['attributes']['exchange_rate'] ?? null),
		'parasut_error' => $parasut['error'] ?? '',
		'isbasi_error' => $isbasi['error'] ?? '',
		'parasut_lines' => $parasut['data']['relationships']['details'] ?? null,
		'isbasi' => $isbasi['error'] ?? array($isbasi['currency'], $isbasi['exchangeRate']),
	);

	foreach (array('parasut', 'isbasi') as $code) {
		$asked = array();
		$logged = array();
		$sent = null;
		$answer = call_user_func('erp_edoc_' . $code . '_send_invoice', $invoice, array($line), array('party' => $party));
		$row[$code . '_send'] = array('success' => $answer['success'], 'error' => $answer['error'], 'asked' => $asked, 'sent' => $sent, 'logged' => $logged);
	}

	$out[] = $row;
}

echo json_encode($out);
