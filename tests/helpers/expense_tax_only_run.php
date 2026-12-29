<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Books expenses whose whole amount is tax, paid at customs, through the
 * ERP's own files over a fake erp_expenses table, and prints as JSON what the
 * API answers, what is stored, what the tax report and the accountant's
 * workbook say, and what a repeat answers.
 *
 * Usage: php expense_tax_only_run.php TRY [tax name]   the home currency, then
 *                                                      the store's tax name
 *
 * Not a test file: tests/erp_expense_tax_only_test.php runs it as a process of
 * its own, because it stands in for the database and the API's answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '1');
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('PG_API_ENTRY', true);
define('BASE_CURRENCY_CODE', (string) ($argv[1] ?? 'TRY'));
define('BASE_CURRENCY_SYMBOL', '');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', 'EUR');

$GLOBALS['tax_name'] = (string) ($argv[2] ?? '');
$GLOBALS['rows'] = array();
$GLOBALS['last'] = 0;
$GLOBALS['dry'] = false;

class db { public static $con = null; }
class Answered extends Exception { public $body; }

function answered($body)
{
	$answer = new Answered();
	$answer->body = $body;
	throw $answer;
}

function lang($text)
{
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function escape($value) { return addslashes((string) $value); }
function prepare_form_data_for_output($value, $type = '', $escape = true) { return (string) $value; }
function waf_table_has_column($table, $column) { return $table !== 'orders'; }
function pg_config_text($name) { return ''; }
function pg_schema_has($table, $column = null) { return false; }
function erp_lock_refusal($date) { return ''; }
function erp_tax_number_check($value) { return array('error' => '', 'value' => (string) $value); }
function erp_tax_id_label() { return 'Tax number'; }
function erp_event_expense($id, $event) { }
function erp_db_error() { return ''; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }

function api_current_app() { return array('id' => 1, 'name' => 'Test', 'owner' => array('id' => 1, 'username' => 'admin', 'role' => 0)); }
function api_money($amount) { return (int) $amount; }
function api_time($unix) { return ((int) $unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', (int) $unix) : null; }
function api_ok($data, $status = 200) { answered($data); }
function api_fail_validation($message, $field = null) { answered(array('error' => $message, 'field' => $field)); }
function api_dry_run_stop($would, $resource, $detail = array()) { if ($GLOBALS['dry']) { answered(array('would' => $would, 'detail' => $detail)); } }
function api_idempotency_written($function, $args) { }
function log_activity($what, $who = '') { }

// The one table that holds anything: rows written by INSERT, changed by UPDATE.
function erp_query($sql)
{
	preg_match_all("/(\w+) = '((?:[^'\\\\]|\\\\.)*)'/", $sql, $pairs, PREG_SET_ORDER);
	$set = array();
	foreach ($pairs as $pair) { $set[$pair[1]] = stripslashes($pair[2]); }

	if (strpos($sql, 'INSERT INTO erp_expenses') === 0) {
		$id = count($GLOBALS['rows']) + 1;
		$GLOBALS['rows'][$id] = array('id' => $id) + $set + array('paid_date' => '0000-00-00', 'cash_account_id' => 0, 'payment_method' => '', 'cash_id' => 0,
			'cancel_reason' => '', 'cancelled_at' => 0, 'recurrence_id' => 0, 'category_name' => 'Import', 'category_code' => '191', 'till_name' => '', 'cash_account_name' => '');
		$GLOBALS['last'] = $id;
	} elseif (strpos($sql, 'UPDATE erp_expenses') === 0) {
		$id = (int) $set['id'];
		unset($set['id']);
		$GLOBALS['rows'][$id] = $set + $GLOBALS['rows'][$id];
	}

	return true;
}
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_expense_categories') !== false) { return array('id' => 2, 'is_active' => 1); }
	if (preg_match("/FROM erp_expenses\b.*?\bid = '(\d+)'/s", $sql, $match)) { return $GLOBALS['rows'][(int) $match[1]] ?? null; }
	return null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM currencies') !== false) { return array(array('name' => 'Euro', 'code' => 'EUR')); }
	return (strpos($sql, 'FROM erp_expenses e') !== false) ? array_values($GLOBALS['rows']) : array();
}
function db_value($sql)
{
	if (strpos($sql, 'SELECT erp_tax_name') === 0) { return $GLOBALS['tax_name']; }
	if (strpos($sql, 'SELECT tax_deductible') === 0) { return 1; }
	if (strpos($sql, 'GET_LOCK') !== false) { return 1; }
	return '';
}
function db($sql) { return true; }

// mysqli_insert_id() has no connection to ask here.
$source = str_replace('mysqli_insert_id(db::$con)', '$GLOBALS[\'last\']', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php'));

foreach (array('money', 'fx', 'withholding', 'products', 'archive', 'export') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}
eval('?>' . $source);
foreach (array('expense_recurring', 'accountant', 'profit', 'rules', 'vat_report', 'api_resources') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/xlsx_write.php');

// The parts of the accountant's pack that read other tables.
function erp_remainder_sheet($from, $to) { return null; }
function erp_cash_rounding_sheet($from, $to) { return null; }
function pg_base_move_erp_note($from, $base, $move) { return ''; }

$ask = function ($handler, $params, $dry = false) {
	$GLOBALS['dry'] = $dry;
	try {
		$handler($params);
	} catch (Answered $answer) {
		return $answer->body;
	}
	return null;
};
$day = strtotime('2026-11-05 12:00:00');
$paper = array('date' => $day, 'category_id' => 2, 'supplier' => 'Customs', 'document_no' => 'IM-77', 'amount' => 200000, 'tax_rate' => 20.0, 'tax_only' => true);
$out = array();

$out['dry'] = $ask('erp_api_expenses_create', $paper, true);
$out['dry_rate'] = $ask('erp_api_expenses_create', array('tax_rate' => 0.0) + $paper, true);
$out['refused_rate'] = $ask('erp_api_expenses_create', array('tax_rate' => 0.0) + $paper);
$out['refused_plain'] = $ask('erp_api_expenses_create', array('tax_only' => false, 'tax_amount' => 200000) + $paper);
$out['stored_after_refusals'] = count($GLOBALS['rows']);

$out['created'] = $ask('erp_api_expenses_create', $paper);
$out['ordinary'] = $ask('erp_api_expenses_create', array('tax_only' => false, 'amount' => 120000, 'document_no' => 'R-1') + $paper);
$out['other_rate'] = $ask('erp_api_expenses_create', array('tax_only' => false, 'amount' => 110000, 'tax_rate' => 10.0, 'document_no' => 'R-2') + $paper);
$out['foreign'] = $ask('erp_api_expenses_create', array('currency' => 'EUR', 'exchange_rate' => 40.5, 'amount' => 10001, 'document_no' => 'IM-78') + $paper);
$out['read'] = $ask('erp_api_expenses_get', array('id' => 1));

// A copy: the figures of the stored one, written as a new expense.
$first = $GLOBALS['rows'][1];
$copy = erp_expense_save(array(
	'expense_date' => $first['expense_date'], 'category_id' => 2, 'supplier' => $first['supplier'], 'document_no' => 'IM-79', 'currency' => $first['currency'],
	'exchange_rate' => 1, 'amount' => (int) $first['total_amount'], 'includes_tax' => true, 'tax_rate' => (float) $first['tax_rate'],
	'tax_only' => function_exists('erp_expense_tax_only') && erp_expense_tax_only($first), 'tax_amount' => null, 'tax_deductible' => true,
), 1);
$out['copy'] = array($copy['error'], $GLOBALS['rows'][(int) $copy['id']]['net_amount'] ?? null, $GLOBALS['rows'][(int) $copy['id']]['tax_amount'] ?? null);

$out['repeat'] = erp_expense_recurrence_create(1, array('every_months' => 1), 1);

$report = erp_vat_report('2026-11-01', '2026-11-30');
$out['rates'] = $report['rates'];
$out['deductible'] = $report['totals']['deductible_expenses'];
$out['api_rates'] = array_map('erp_api_vat_rate_present', $report['rates']);

// The sheets as they reach the workbook's writer.
$book = sys_get_temp_dir() . '/pg_tax_only_' . getmypid() . '.xlsx';
$out['workbook'] = class_exists('ZipArchive') ? (erp_vat_workbook($report, $book) ? array() : null) : null;
if (is_array($out['workbook'])) {
	$zip = new ZipArchive();
	$zip->open($book);
	for ($i = 0; $i < $zip->numFiles; $i++) {
		$out['workbook'][] = html_entity_decode(strip_tags(str_replace('</c>', "</c>\n", (string) $zip->getFromIndex($i))), ENT_QUOTES, 'UTF-8');
	}
	$zip->close();
}
@unlink($book);

$pack = erp_accountant_collect('2026-11-01', '2026-11-30', array('cash' => false));
$out['pack_vat'] = $pack['sheets']['vat']['rows'];
$out['pack_expense'] = $pack['sheets']['expenses']['rows'][0];

// A change of the amount alone keeps the mark; taking it off splits the total.
$out['changed'] = $ask('erp_api_expenses_update', array('id' => 1, 'amount' => 300000));
$out['words_only'] = $ask('erp_api_expenses_update', array('id' => 1, 'description' => 'November'));
$out['refused_change'] = $ask('erp_api_expenses_update', array('id' => 1, 'tax_rate' => 0.0), true);
$out['taken_off'] = $ask('erp_api_expenses_update', array('id' => 1, 'tax_only' => false));
$out['put_on'] = $ask('erp_api_expenses_update', array('id' => 2, 'tax_only' => true));

echo json_encode($out);
