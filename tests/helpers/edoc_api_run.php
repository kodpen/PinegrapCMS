<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the API's e-document handlers (includes/erp/api_edocument.php) over
 * the real send, hand-over and status functions and the İşbaşı driver, on an
 * in-memory SQLite copy of the tables, in a PHP of its own. The driver's one
 * request is answered by a stand-in that keeps drafts; no service is reached.
 *
 * First argument, JSON: invoice (columns of invoice 1), line (columns of its
 * line), autosend and steps, each one of
 *   array('send' | 'get' | 'refresh', params, dry run?)
 *   array('fault', name)   what goes wrong from here on, '' for nothing:
 *     'lost' (the work is done and the answer never comes), 'down' (every
 *     answer is a 503), 'refused' (a 400 in the service's words), 'no id'
 *     (a success that names no invoice), 'submit lost' (as lost, the
 *     hand-over and the status question after it alone), 'submit refused',
 *     'login' (the session is refused), 'submit died' (GİB has the document
 *     and the request ends inside the hand-over: nothing after it runs)
 *   array('service', 'send' | 'submit', confirmed?)   the function itself, as
 *     the invoice list and the order's steps call it
 *   array('sql', statement)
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

$case = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('PG_INIT_LOADED', true);
define('PG_API_PANEL', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('ERP_EDOC_AUTOSEND', empty($case['autosend']) ? 0 : 1);

require __DIR__ . '/sqlite.php';

class Edoc_Api_Answer extends Exception
{
	public $said;

	public function __construct($said)
	{
		parent::__construct('answered');
		$this->said = $said;
	}
}

$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE erp_edoc_providers (id INTEGER PRIMARY KEY, provider, is_active INTEGER, credentials_enc, session_enc)");
$pdo->exec("INSERT INTO erp_edoc_providers VALUES (1, 'isbasi', 1, '', '')");
$pdo->exec("CREATE TABLE erp_edoc_log (id INTEGER PRIMARY KEY, provider, doc_type, doc_id INTEGER, method, path, http_code INTEGER, response_excerpt, created_at INTEGER)");
$pdo->exec("CREATE TABLE config (erp_vat_net_withholding INTEGER, erp_vat_exemption_code)");
$pdo->exec("INSERT INTO config VALUES (0, '')");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, is_person INTEGER)");

$rows = array(
	'erp_invoices' => array('id' => 1, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS', 'status' => 'issued', 'full_number' => 'PGF2026000000009',
		'account_id' => 0, 'order_id' => 0, 'issue_date' => '2026-12-26', 'due_date' => '2026-12-26', 'issued_at' => 1790000000, 'currency' => 'TRY', 'exchange_rate' => '1.000000', 'is_internet_sale' => 0,
		'grand_total' => 60000, 'tax2_total' => 0, 'notes' => '', 'account_title' => 'Ayşe Yılmaz', 'account_tax_number' => '11111111110', 'account_tax_office' => '', 'account_email' => 'ayse@example.com',
		'account_address' => 'Atatürk Cad. 1', 'account_district' => 'Kadıköy', 'account_city' => 'İstanbul', 'account_country_code' => 'TR', 'account_postcode' => '34710',
		'edoc_kind' => '', 'edoc_status' => 'none', 'edoc_provider' => '', 'edoc_external_id' => '', 'edoc_error' => '', 'edoc_sent_at' => 0, 'gib_uuid' => '', 'gib_number' => '', 'updated_at' => 1790000000),
	'erp_invoice_items' => array('id' => 1, 'invoice_id' => 1, 'line_no' => 1, 'order_id' => 0, 'product_id' => 0, 'description' => 'Hizmet', 'quantity' => '1.0000', 'unit_price' => 50000, 'discount_rate' => '0.000',
		'discount_amount' => 0, 'tax_rate' => '20.000', 'tax_total' => 10000, 'line_total' => 50000, 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => ''),
);

foreach ($rows as $table => $row) {
	$row = ($case[($table === 'erp_invoices') ? 'invoice' : 'line'] ?? array()) + $row;
	// Without a type SQLite keeps a bound '0' as text, and text is greater than 0.
	$pdo->exec('CREATE TABLE ' . $table . ' (' . str_replace(' order_id,', ' order_id INTEGER,', implode(', ', array_keys($row))) . ')');
	$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}

$changed = 0;

function db_q($sql)
{
	global $pdo, $changed;

	$query = $pdo->query($sql);
	$changed = $query->rowCount();

	return $query;
}
function db($sql) { return db_q($sql); }
function erp_query($sql) { return db_q($sql); }
function erp_db_error() { return ''; }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) ($text['vars'] ?? array()) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { global $logged; $logged[] = $text; }
function waf_table_has_column($table, $column) { return !in_array($table, array('products'), true); }
function pg_schema_has($table, $column = null) { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_claim($name, $old, $new) { return true; }
function pg_privacy_shown_address($email) { return (string) $email; }
function erp_edoc_api_run_changed() { global $changed; return $changed; }
// The lock of a hand-over: nobody else holds it here.
function erp_start_lock($kind, $id, $wait = 10) { return true; }
function erp_start_unlock($kind, $id) {}

function api_time($unix) { return ((int) $unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', (int) $unix) : null; }
function api_ok($data, $status = 200) { throw new Edoc_Api_Answer(array('status' => $status, 'code' => '', 'data' => $data)); }
function api_fail($status, $code, $message, $field = '') { throw new Edoc_Api_Answer(array('status' => $status, 'code' => $code, 'message' => $message)); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_dry_run_stop($would, $resource, $detail = array())
{
	global $dry;

	if ($dry) {
		throw new Edoc_Api_Answer(array('status' => 200, 'code' => '', 'would' => $would, 'detail' => $detail));
	}
}
function erp_api_owner() { return array('id' => 3); }
function erp_api_log($what) { log_activity($what . ' (API)'); }
function erp_api_invoice_for_write($id)
{
	$row = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $id . "'");

	return is_array($row) ? $row : api_fail_not_found('Invoice');
}

/**
 * The stand-in İşbaşı: invoices with an id and an eStatus, 0 for a draft.
 */
function erp_edoc_isbasi_request($method, $path, $body = null, $context = array())
{
	global $held, $asked, $fault;

	$route = $method . ' ' . preg_replace('/\?.*/', '', $path);
	$asked[] = $route;
	$create = ($route === 'POST /api/v1.0/invoices/integrationInvoices');
	$submit = ($route === 'POST /api/v1.0/einvoices/eInvoiceWithJson');
	$on = function ($code, $body) {
		return array('http_code' => $code, 'body' => $body, 'raw' => ($body === null) ? '' : json_encode($body), 'error' => '', 'login_error' => '');
	};
	$lost = array('http_code' => 0, 'body' => null, 'raw' => '', 'error' => 'Operation timed out', 'login_error' => '');

	if ($fault === 'login') {
		return array('http_code' => 0, 'body' => null, 'raw' => '', 'error' => '', 'login_error' => 'The session was refused.');
	}

	if ($fault === 'down') {
		$answer = $on(503, null);
	} elseif (($fault === 'refused') || (($fault === 'submit refused') && $submit)) {
		$answer = $on(400, array('isError' => true, 'message' => 'customer.address is empty', 'code' => 400, 'data' => null));
	} elseif ($create) {
		$id = (string) (1966 + count($held));
		$held[$id] = 0;
		$answer = $on(200, array('isError' => false, 'code' => 200, 'data' => ($fault === 'no id') ? array('other' => 1) : array('invoiceId' => $id, 'uuid' => 'A7E0F552', 'no' => 'REE2026000000172')));
	} elseif ($submit) {
		parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
		$held[$query['invoiceId']] = 1;

		if ($fault === 'submit died') {
			throw new Edoc_Api_Answer(array('status' => 0, 'code' => 'died', 'message' => (string) db_value('SELECT edoc_error FROM erp_invoices')));
		}

		$answer = $on(400, array('isError' => true, 'message' => 'İşlendi', 'code' => 400, 'data' => null));
	} else {
		$id = basename($path);
		$answer = isset($held[$id])
			? $on(200, array('isError' => false, 'code' => 200, 'data' => array('uuId' => 'A7E0F552', 'invoiceNumber' => 'REE2026000000172', 'eGovernmentInvoice' => array('eStatus' => $held[$id], 'description' => $held[$id] ? 'HENÜZ İŞLENMEDİ' : 'GİB\'E GÖNDERİLECEK', 'invoiceTypeForEinvoice' => 2))))
			: $on(404, null);
	}

	if (($fault === 'lost') || (($fault === 'submit lost') && !$create)) {
		$answer = $lost;
	}

	db_q("INSERT INTO erp_edoc_log (provider, doc_type, doc_id, method, path, http_code, response_excerpt, created_at) VALUES ('isbasi', '" . escape($context['doc_type'] ?? '') . "', " . (int) ($context['doc_id'] ?? 0) . ",
		'" . $method . "', '" . escape(preg_replace('/=[^&]*/', '=…', $path)) . "', " . $answer['http_code'] . ", '" . escape(($answer['error'] !== '') ? 'curl: ' . $answer['error'] : $answer['raw']) . "', " . time() . ")");

	return $answer;
}

require_once PG_FUNCTIONS_DIR . '/includes/erp/money.php';
eval('?>' . str_replace('function erp_edoc_drivers(', 'function erp_edoc_drivers_unused(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php')));

foreach (array('waybills', 'document', 'order_bridge', 'invoice_manual', 'rules', 'remainder') as $file) {
	require_once PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php';
}

// The driver, its request answered above: the registry loads a driver by its
// file, so a copy with the request's own function renamed is written.
$driver = tempnam(sys_get_temp_dir(), 'edoc');
register_shutdown_function('unlink', $driver);
file_put_contents($driver, str_replace('function erp_edoc_isbasi_request(', 'function erp_edoc_isbasi_request_unused(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php')));

function erp_edoc_drivers() { global $driver; return array('isbasi' => $driver); }

eval('?>' . str_replace('mysqli_affected_rows(db::$con)', 'erp_edoc_api_run_changed()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php')));

if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/api_edocument.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/erp/api_edocument.php';
}

$held = array();
$fault = '';
$out = array();

foreach ($case['steps'] as $step) {
	$asked = array();
	$logged = array();
	$answer = null;

	if ($step[0] === 'fault') {
		$fault = $step[1];
	} elseif ($step[0] === 'sql') {
		db_q($step[1]);
	} elseif ($step[0] === 'service') {
		if (!empty($step[2])) {
			erp_edoc_invoice_unclear_confirm(1);
		}

		$answer = call_user_func('erp_edoc_invoice_' . $step[1], 1, 3);
	} else {
		$dry = !empty($step[2]);

		try {
			call_user_func('erp_api_invoices_edocument_' . $step[0], ($step[1] ?? array()) + array('id' => 1));
		} catch (Edoc_Api_Answer $said) {
			$answer = $said->said;
		}
	}

	$row = db_item('SELECT edoc_status, edoc_external_id, edoc_error FROM erp_invoices');
	$out[] = array('answer' => $answer, 'asked' => $asked, 'logged' => $logged, 'held' => count($held), 'official' => array_sum($held), 'row' => $row);
}

echo json_encode($out);
