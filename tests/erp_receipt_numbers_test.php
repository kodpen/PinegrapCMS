<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a receipt and a payment take from the document series
 * (includes/erp/receipt_numbers.php, erp_post_receipt()): which movements of a
 * till get one, that a refused receipt gives its number back, and where the
 * counter is locked. The writes run in a PHP process of their own on SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_numbers.php');

/**
 * Runs $steps against a till, an account and the series table, and hands back
 * what they left in $out with the counters and the tills' movements. $style is
 * the site's number style; without $columns the site has not run the step.
 */
function erp_receipt_numbers_test_run($steps, $style = 'gib', $columns = true, $fiscal = 101)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$style = ' . var_export($style, true) . '; $columns = ' . var_export($columns, true) . '; $fiscal = ' . (int) $fiscal . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('ERP_DEFAULT_SERIES', 'PGF');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['order'] = array();
$GLOBALS['fail'] = '';
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, tax_number)");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER PRIMARY KEY, name, currency, is_active DEFAULT 1, kind DEFAULT 'bank', balance INTEGER DEFAULT 0, opening_balance INTEGER DEFAULT 0, updated_at)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, doc_date, direction, amount INTEGER, currency, exchange_rate, exchange_rate_date, exchange_rate_source, amount_base INTEGER, account_id INTEGER, doc_type, doc_id INTEGER, payment_method, transfer_pair_id INTEGER DEFAULT 0, description, created_by, created_at, order_id INTEGER DEFAULT 0"
	. ($columns ? ", series DEFAULT '', issue_year INTEGER DEFAULT 0, full_number DEFAULT ''" : '') . ")");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, direction, amount INTEGER, amount_base INTEGER, doc_type, doc_id INTEGER)");
$pdo->exec("CREATE TABLE erp_document_series (id INTEGER PRIMARY KEY, series, doc_kind, issue_year INTEGER, last_number INTEGER, prefix, padding INTEGER, UNIQUE (series, doc_kind, issue_year))");
$pdo->exec("INSERT INTO erp_accounts (id, title) VALUES (3, 'Buyer')");
$pdo->exec("INSERT INTO erp_cash_accounts (id, name, currency) VALUES (1, 'Bank', 'TRY'), (2, 'Drawer', 'TRY')");
class fake_result { public $rows; function __construct($rows) { $this->rows = $rows; } }
function fake_fetch($result) { return array_shift($result->rows); }
function fake_errno($con) { return 0; }
function mysqli_last() { return (int) $GLOBALS['pdo']->lastInsertId(); }
class db { public static $con = true; }
function sql($sql) { return preg_replace(array('/ FOR UPDATE| FORCE INDEX \([^)]*\)/', '/ON DUPLICATE KEY UPDATE id = id/', '/\bIF\(/'), array('', 'ON CONFLICT DO NOTHING', 'IIF('), $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function erp_query($sql)
{
	if (preg_match('/^\s*INSERT INTO erp_document_series/', $sql)) { $GLOBALS['order'][] = 'series'; }
	if (($GLOBALS['fail'] !== '') && (strpos($sql, $GLOBALS['fail']) !== false)) { return false; }
	return (stripos(ltrim($sql), 'SELECT') === 0) ? new fake_result(db_items($sql)) : $GLOBALS['pdo']->exec(sql($sql));
}
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function prepare_form_data_for_output($value, $type = '') { return (string) $value; }
function waf_table_has_column($table, $column) { return ($table !== 'erp_cash_transactions') || ($GLOBALS['columns'] && in_array($column, array('series', 'issue_year', 'full_number'), true)); }
function erp_number_style() { return $GLOBALS['style']; }
function erp_base_currency() { return 'TRY'; }
function erp_rate_text($rate) { return (string) $rate; }
function erp_fx_enabled() { return false; }
function erp_fx_currency_allowed($currency) { return true; }
function erp_fx_auto_diff() { return false; }
function erp_exchange_rate_refusal($rate) { return ''; }
function erp_base_amount_fits($amount, $rate) { return true; }
function erp_home_receipt_base($invoice, $account, $currency, $amount) { return $amount; }
function erp_cash_rounding_exact() { return null; }
function erp_cash_rounding_take_back() { return true; }
function erp_store_credit_catch_up() { return true; }
function erp_store_credit_withdraw_difference() { return true; }
function erp_txn_settlements($id) { return array(); }
function erp_invoices_returned_totals($rows) { return array(); }
function erp_lock_refusal($date) { return ($date <= '2025-06-30') ? 'closed period' : ''; }
function erp_lock_refused($message) { $GLOBALS['refused'] = $message; }
function erp_db_error() { $error = $GLOBALS['refused'] ?? ''; $GLOBALS['refused'] = ''; return ($error !== '') ? $error : (($GLOBALS['fail'] !== '') ? 'write failed' : ''); }
function erp_tx_begin() { $GLOBALS['order'][] = 'begin'; return $GLOBALS['pdo']->beginTransaction(); }
function erp_tx_commit() { return $GLOBALS['pdo']->commit(); }
function erp_tx_rollback() { return $GLOBALS['pdo']->rollBack(); }
function erp_tx_error() { return 'tx'; }
function erp_lock_rows($table, array $ids) { if (array_filter($ids)) { $GLOBALS['order'][] = $table; } return true; }
function erp_overdue_column_exists() { return true; }
function erp_event_receipt() {}
function erp_account_refresh_balance() { return true; }
function erp_account_post($m) { if ($GLOBALS['fail'] === 'account') { return false; } $GLOBALS['pdo']->exec("INSERT INTO erp_account_transactions (account_id, direction, amount, amount_base, doc_type, doc_id) VALUES (" . (int) $m['account_id'] . ", '" . $m['direction'] . "', " . (int) $m['amount'] . ", " . (int) ($m['amount_base'] ?? 0) . ", '" . $m['doc_type'] . "', " . (int) $m['doc_id'] . ")"); return mysqli_last(); }
require $pg_dir . '/includes/erp/receipt_numbers.php';
require $pg_dir . '/includes/erp/held_deposit.php';
require $pg_dir . '/includes/erp/invoice_manual.php';
require $pg_dir . '/includes/erp/fiscal_year.php';
erp_fiscal_year_start($GLOBALS['fiscal']);
foreach (array('numbering', 'cash') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	// Its settings are answered above.
	$code = preg_replace(array('/\nfunction erp_number_style\(\)\n\{.*?\n\}\n/s', '/^require_once\(.*fiscal_year\.php.*$/m'), array("\n", ''), $code);
	eval(str_replace(array('mysqli_insert_id(db::$con)', 'mysqli_fetch_assoc(', 'mysqli_errno('), array('mysqli_last()', 'fake_fetch(', 'fake_errno('), $code));
}
function receipt($day, $more = array())
{
	$posted = erp_post_receipt($more + array('account_id' => 3, 'cash_account_id' => 1, 'amount' => 5000, 'doc_date' => $day, 'description' => 'Rent'));
	return $posted['success'] ? (string) (db_item("SELECT * FROM erp_cash_transactions WHERE id = " . (int) $posted['cash_id'])['full_number'] ?? 'no column') : 'refused: ' . $posted['error'];
}
$out = null;

PHP
		. $steps . "\n" . <<<'PHP'
$counters = array();
foreach (db_items("SELECT * FROM erp_document_series ORDER BY id") as $row) { $counters[$row['series'] . ' ' . $row['doc_kind'] . ' ' . $row['issue_year']] = (int) $row['last_number']; }
$rows = db_items("SELECT * FROM erp_cash_transactions ORDER BY id");
echo json_encode(array('out' => $out, 'counters' => $counters, 'rows' => $rows, 'order' => $GLOBALS['order']));
PHP
	);
}

function test_erp_receipt_numbers_each_kind_counts_in_a_series_of_its_own()
{
	$run = erp_receipt_numbers_test_run('$out = array(receipt("2026-03-01"), receipt("2026-03-02"), receipt("2026-03-02", array("direction" => "payment")), receipt("2026-03-03"));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('PGFR2026000000001', 'PGFR2026000000002', 'PGFG2026000000001', 'PGFR2026000000003'), $run['out'] ?? json_encode($run));
	pg_assert_same(array('PGFR collection 2026' => 3, 'PGFG payment 2026' => 1), $run['counters']);
	pg_assert_same(array('PGFR', 2026), array($run['rows'][0]['series'], (int) $run['rows'][0]['issue_year']), 'the series and the counter\'s year stand on the row');
}

// The till's lock first, the account's last: an invoice being issued takes
// its series before the account too, so neither waits for the other.
function test_erp_receipt_numbers_series_is_locked_before_the_account()
{
	$run = erp_receipt_numbers_test_run('$out = receipt("2026-03-01");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('begin', 'erp_cash_accounts', 'series', 'erp_accounts'), array_slice($run['order'] ?? array(json_encode($run)), 0, 4));

	foreach (array('includes/fn/order_payments_bulk.php' => 'pg_order_payments_mark_and_receipt', 'includes/erp/refund_elsewhere.php' => 'erp_refund_elsewhere_lock') as $file => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$body = substr($source, (int) strpos($source, 'function ' . $function . '('));
		$at = array(strpos($body, "erp_lock_rows('erp_invoices'"), strpos($body, 'erp_receipt_series_lock('), strpos($body, "erp_lock_rows('erp_accounts'"));
		pg_assert_true(($at[0] !== false) && ($at[1] > $at[0]) && ($at[2] > $at[1]), $function . ' locks the account itself, so the series before it');
	}
}

function test_erp_receipt_numbers_a_failed_write_gives_the_number_back()
{
	$run = erp_receipt_numbers_test_run('$out = array(receipt("2026-03-01"));
$GLOBALS["fail"] = "account"; $out[] = receipt("2026-03-01"); $GLOBALS["fail"] = "";
$out[] = receipt("2025-06-01"); $out[] = receipt("2026-03-01", array("amount" => 0));
$out[] = receipt("2026-03-02");');

	if ($run === null) {
		return;
	}

	$out = $run['out'] ?? array(json_encode($run), '', '', '', '');
	pg_assert_contains('refused: The receipt was not saved.', $out[1]);
	pg_assert_contains('closed period', $out[2]);
	pg_assert_contains('refused: ', $out[3]);
	pg_assert_same(array('PGFR2026000000001', 'PGFR2026000000002'), array($out[0], $out[4]), 'no hole is left');
	pg_assert_same(array('PGFR collection 2026' => 2), $run['counters'], 'a refused day opens no counter');
}

// A transfer, a reversal and a cheque sent back are movements of a till and no documents.
function test_erp_receipt_numbers_only_receipts_and_payments_take_one()
{
	$run = erp_receipt_numbers_test_run('receipt("2026-03-01");
$moved = erp_post_transfer(array("from_id" => 1, "to_id" => 2, "amount" => 1000, "doc_date" => "2026-03-01"));
$cancelled = erp_receipt_cancel(1, "Entered twice");
receipt("2026-03-02", array("direction" => "payment", "payment_method" => "cheque", "undoes_receipt" => true, "allow_below_zero" => true));
$out = array($moved["error"], $cancelled["error"]);');

	if ($run === null) {
		return;
	}

	$types = array();

	foreach ($run['rows'] ?? array() as $row) {
		$types[] = $row['doc_type'] . ' ' . $row['full_number'];
	}

	pg_assert_same(array('', ''), $run['out'] ?? json_encode($run));
	pg_assert_same(array('collection PGFR2026000000001', 'transfer ', 'transfer ', 'cancel ', 'payment '), $types, 'and a cancelled receipt keeps its number');
	pg_assert_contains('PGFR2026000000001', $run['rows'][3]['description'], 'its reversal names it');
	pg_assert_same(array('PGFR collection 2026' => 1), $run['counters'], 'and none of them spends one');
	pg_assert_contains("'undoes_receipt' => (\$step === 'bounce')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php'), 'a cheque passed on is a payment and takes one');
}

function test_erp_receipt_numbers_follow_the_sites_style_and_year()
{
	$days = '$out = array(receipt("2026-03-31"), receipt("2026-04-01"), receipt("2025-12-30"), receipt("2026-04-02"));';
	$gib = erp_receipt_numbers_test_run($days);

	if ($gib === null) {
		return;
	}

	pg_assert_same(array('PGFR2026000000001', 'PGFR2026000000002', 'PGFR2025000000001', 'PGFR2026000000003'), $gib['out'] ?? json_encode($gib), 'one dated back into last year goes on with that year\'s count');

	$fiscal = erp_receipt_numbers_test_run($days, 'year', true, 401);
	pg_assert_same(array('PGFR-2025-0001', 'PGFR-2026-0001', 'PGFR-2025-0002', 'PGFR-2026-0002'), $fiscal['out'] ?? json_encode($fiscal), 'the fiscal year of its date');

	$continuous = erp_receipt_numbers_test_run($days, 'continuous');
	pg_assert_same(array('PGFR-000001', 'PGFR-000002', 'PGFR-000003', 'PGFR-000004'), $continuous['out'] ?? json_encode($continuous));
	pg_assert_same(0, (int) ($continuous['rows'][0]['issue_year'] ?? -1), 'belongs to no year');

	$changed = erp_receipt_numbers_test_run('$out = array(receipt("2026-03-01")); $GLOBALS["style"] = "year"; $out[] = receipt("2026-03-02");');
	pg_assert_same(array('PGFR2026000000001', 'PGFR-2026-0002'), $changed['out'] ?? json_encode($changed), 'another style goes on with the count');
}

function test_erp_receipt_numbers_before_the_step_receipts_are_recorded_as_ever()
{
	$run = erp_receipt_numbers_test_run('$out = receipt("2026-03-01");', 'gib', false);

	if ($run === null) {
		return;
	}

	pg_assert_same('no column', $run['out'] ?? json_encode($run));
	pg_assert_same(array(), $run['counters'], 'and spend no number');
	pg_assert_same('#12', erp_receipt_name(array('id' => '12')), 'a row without the column');
	pg_assert_same('#12', erp_receipt_name(array('id' => '12', 'full_number' => '')), 'one from before the step');
	pg_assert_same('PGFR2026000000001', erp_receipt_name(array('id' => '12', 'full_number' => 'PGFR2026000000001')));
}

function test_erp_receipt_numbers_series_fits_its_column()
{
	pg_assert_same('ABCDEFGHR', erp_receipt_series('collection', 'ABCDEFGH'), 'the longest the settings take');
	pg_assert_same('ABCDEFGHG', erp_receipt_series('payment', 'ABCDEFGH'));
	pg_assert_same('ABCDEFGHIR', erp_receipt_series('collection', 'ABCDEFGHIJ'), 'one stored before the bound leaves room for the letter');

	$letters = array();

	foreach (array('A', 'I', 'S', 'T', 'P', substr(erp_receipt_series('collection', 'X'), 1), substr(erp_receipt_series('payment', 'X'), 1)) as $letter) {
		$letters[$letter] = true;
	}

	pg_assert_same(7, count($letters), 'no letter another document has');
}

function test_erp_receipt_numbers_on_a_statement()
{
	$rows = erp_statement_receipt_numbers(array(
		array('doc_type' => 'collection', 'doc_id' => '7', 'description' => 'Rent'),
		array('doc_type' => 'payment', 'doc_id' => '8', 'description' => ''),
		array('doc_type' => 'collection', 'doc_id' => '3', 'description' => 'Older'),
		array('doc_type' => 'invoice', 'doc_id' => '7', 'description' => 'PGF2026000000007'),
	), array(7 => 'PGFR2026000000001', 8 => 'PGFG2026000000002'));

	pg_assert_same(array('PGFR2026000000001 · Rent', lang('Payment') . ' PGFG2026000000002', 'Older', 'PGF2026000000007'), array_column($rows, 'description'), 'an invoice with a receipt\'s id is left alone');
	pg_assert_same(array('PGFR2026000000001', 'PGFG2026000000002'), array_column($rows, 'full_number'));
	pg_assert_same('PGFR2026000000001', erp_receipt_line_text('PGFR2026000000001', ' '));
	pg_assert_same('Rent', erp_receipt_line_text('', 'Rent'));
}

// Every row of erp_post_receipt() is a receipt or a payment; the callers that
// write other rows go through erp_cash_post() and hand over no number.
function test_erp_receipt_numbers_are_taken_in_one_place()
{
	$takes = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), 'erp_receipt_number_take($doc_kind, $doc_date)') !== false)) {
			$takes[] = $file->getFilename();
		}
	}

	pg_assert_same(array('cash.php'), $takes);
}
