<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an allocation of a closed period that changes later
 * (erp_settlement_write(), includes/erp/settlement.php; the reader
 * includes/fn/erp_settled.php): the aging and the ledger as of the lock date
 * stay the same to the cent, and the change is a row of the first open day.
 * The module's own functions run on SQLite in a PHP process of their own.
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

// Account 3 has invoice 5 (100.00, 5 November) and 6 (40.00, 20 November) and
// one receipt of 100.00 from 10 November, ledger row 70, whose whole amount
// is on invoice 5. The books are closed up to 30 November.
function erp_settlement_change_day_test_run($steps, $case = array())
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$case = ' . var_export($case + array('base' => 'TRY', 'currency' => 'TRY', 'rate' => 1, 'paid_rate' => 1, 'column' => true, 'lock' => '2026-11-30'), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', $case['base']);
define('BASE_CURRENCY_SYMBOL', '');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', $case['currency']);
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$add_function = ($driver === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->$add_function('IF', function ($a, $b, $c) { return $a ? $b : $c; });
$pdo->$add_function('GREATEST', function ($a, $b) { return max($a, $b); });
$pdo->exec("CREATE TABLE config (erp_lock_date)");
$pdo->exec("INSERT INTO config VALUES ('" . $case['lock'] . "')");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, balance INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER PRIMARY KEY, name)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, doc_date, direction, amount INTEGER, currency, exchange_rate, amount_base INTEGER, account_id INTEGER, doc_type, doc_id INTEGER, order_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_date, kind, direction, amount INTEGER, currency, exchange_rate, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', amount_base INTEGER, held_deposit INTEGER DEFAULT 0, doc_type, doc_id INTEGER, description DEFAULT '', created_by, created_at, opening_number DEFAULT '', opening_date DEFAULT '0000-00-00', opening_due_date DEFAULT '0000-00-00')");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER, account_txn_id INTEGER, account_id INTEGER, doc_date, " . ($case['column'] ? "changed_on DEFAULT '0000-00-00', opening_txn_id INTEGER DEFAULT 0, " : '') . "amount INTEGER, amount_base INTEGER, created_by, created_at, UNIQUE (invoice_id, account_txn_id" . ($case['column'] ? ', changed_on, opening_txn_id' : '') . "))");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, account_title DEFAULT '', direction DEFAULT 'sales', doc_type DEFAULT 'invoice', full_number, currency, exchange_rate, issue_date, due_date, payment_date DEFAULT '0000-00-00', grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER DEFAULT 0, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0, is_internet_sale DEFAULT 0, updated_at)");
$pdo->exec("CREATE TABLE currencies (id INTEGER PRIMARY KEY, name, code, symbol, base DEFAULT 0, exchange_rate)");
$GLOBALS['refused'] = '';
$GLOBALS['tx'] = array();
function sql($sql) { return preg_replace(array('/ FOR UPDATE/', '/STRAIGHT_JOIN/'), '', $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function erp_query($sql)
{
	if (preg_match('/^INSERT INTO (\w+) SET(.*?)(ON DUPLICATE KEY UPDATE(.*))?$/s', $sql, $m)) {
		preg_match_all("/(\w+) = '((?:[^']|'')*)'/", $m[2], $set);
		$sql = 'INSERT INTO ' . $m[1] . ' (' . implode(',', $set[1]) . ") VALUES ('" . implode("','", $set[2]) . "')" . (isset($m[4]) ? ' ON CONFLICT DO UPDATE SET ' . $m[4] : '');
	}
	return $GLOBALS['pdo']->exec(sql($sql));
}
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach (array_values((array) ($text['vars'] ?? array())) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) {}
function h($text) { return htmlspecialchars((string) $text); }
function prepare_form_data_for_output($value) { return (string) $value; }
function waf_table_has_column() { return true; }
function pg_schema_has($table, $column = '') { return !in_array($column, array('changed_on', 'opening_txn_id'), true) || $GLOBALS['case']['column']; }
function pg_config_text($name) { return ''; }
function pg_base_move_erp_carried($code) { return false; }
function pg_order_cod_on_road_sql() { return ''; }
function pg_cash_rounding_of($ids) { return array(); }
function erp_cash_rounding_take_back() { return true; }
function erp_db_error() { return $GLOBALS['_erp_refusal'] ?? ''; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_overdue_column_exists() { return true; }
function erp_event_invoice($id, $event) {}
function erp_invoice_returned_total($id) { return 0; }
function erp_account_refresh_balance($id) { return true; }
function erp_account_post($m)
{
	$GLOBALS['pdo']->exec("INSERT INTO erp_account_transactions (account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id) VALUES ('" . implode("','", array($m['account_id'], $m['doc_date'], $m['kind'], $m['direction'], $m['amount'], $m['currency'], $m['exchange_rate'], $m['amount_base'], $m['doc_type'], $m['doc_id'])) . "')");
	return (int) $GLOBALS['pdo']->lastInsertId();
}
require $pg_dir . '/includes/fn/order_currency.php';
require_once $pg_dir . '/includes/fn/erp_settled.php';
$shop = file_get_contents($pg_dir . '/includes/fn/ecommerce.php');
foreach (array('pg_erp_overdue_day', 'pg_erp_returns_join_sql') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', $shop, $m);
	eval($m[0]);
}
foreach (array('money', 'fx', 'home_figures', 'lock', 'aging', 'held_deposit', 'settlement') as $file) {
	require_once $pg_dir . '/includes/erp/' . $file . '.php';
}
$cash = file_get_contents($pg_dir . '/includes/erp/cash.php');
foreach (array('erp_txn_reopened_ids', 'erp_txn_unsettle_all') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', $cash, $m);
	eval(str_replace('erp_store_credit_withdraw_difference(', 'withdraw_difference(', $m[0]));
}
function withdraw_difference() { return true; }
$base = function ($minor, $rate) { return erp_home_value($minor, $rate, array()); };
$pdo->exec("INSERT INTO erp_accounts (id, title) VALUES (3, 'Buyer')");
$add = "INSERT INTO erp_invoices (id, account_id, full_number, currency, exchange_rate, issue_date, due_date, grand_total, grand_total_base) VALUES ";
$pdo->exec($add . "(5, 3, 'A-5', '{$case['currency']}', '{$case['rate']}', '2026-11-05', '2026-11-05', 10000, " . $base(10000, $case['rate']) . ")");
$pdo->exec($add . "(6, 3, 'A-6', '{$case['currency']}', '{$case['rate']}', '2026-11-20', '2026-11-20', 4000, " . $base(4000, $case['rate']) . ")");
$row = array('account_id' => 3, 'currency' => $case['currency'], 'exchange_rate' => $case['rate']);
erp_account_post($row + array('doc_date' => '2026-11-05', 'kind' => 'invoice', 'direction' => 'debit', 'amount' => 10000, 'amount_base' => $base(10000, $case['rate']), 'doc_type' => 'invoice', 'doc_id' => 5));
erp_account_post($row + array('doc_date' => '2026-11-20', 'kind' => 'invoice', 'direction' => 'debit', 'amount' => 4000, 'amount_base' => $base(4000, $case['rate']), 'doc_type' => 'invoice', 'doc_id' => 6));
$paid = $base(10000, $case['paid_rate']);
$pdo->exec("INSERT INTO erp_cash_transactions (id, cash_account_id, doc_date, direction, amount, currency, exchange_rate, amount_base, account_id, doc_type, doc_id) VALUES (40, 1, '2026-11-10', 'in', 10000, '{$case['currency']}', '{$case['paid_rate']}', $paid, 3, 'collection', 40)");
$pdo->exec("INSERT INTO erp_account_transactions (id, account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id) VALUES (70, 3, '2026-11-10', 'collection', 'credit', 10000, '{$case['currency']}', '{$case['paid_rate']}', $paid, 'collection', 40)");
$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, account_id, doc_date, amount, amount_base) VALUES (9, 5, 70, 3, '2026-11-10', 10000, $paid)");
erp_invoice_refresh_paid(5);
erp_fx_post_difference(db_item('SELECT * FROM erp_invoices WHERE id = 5'), 1);
// The aging and the ledger as they stood on a day.
$as_of = function ($day) {
	$open = array();
	foreach (erp_aging_invoices('sales', $day) as $row) {
		$open[$row['full_number']] = array($row['open'], $row['open_base'], $row['open_ledger'], $row['paid_as_of'], $row['bucket']);
	}
	return array($open, db_items("SELECT direction, SUM(amount) AS amount, SUM(amount_base) AS base, COUNT(*) AS n FROM erp_account_transactions WHERE doc_date <= '" . $day . "' GROUP BY direction ORDER BY direction"));
};
$open_on = function ($day) use ($as_of) { return array_map(function ($row) { return $row[0]; }, $as_of($day)[0]); };
$rows = function () { return array_map(function ($r) { return implode('|', $r); }, db_items("SELECT invoice_id, doc_date, changed_on, amount FROM erp_settlements ORDER BY id")); };
$put = function ($invoice, $amount) { return erp_settlement_allocate(array('invoice_id' => $invoice, 'account_txn_id' => 70, 'amount' => $amount, 'created_by' => 1))['error']; };
$state = function ($invoice) { return implode('|', db_item('SELECT status, paid_total FROM erp_invoices WHERE id = ' . $invoice)); };
$out = array();
PHP
		. "\n" . $steps . "\necho json_encode(\$out);\n");
}

function erp_settlement_change_day_test_check($expected, $steps, $case = array(), $label = '')
{
	$run = erp_settlement_change_day_test_run($steps, $case);

	if ($run === null) {
		pg_assert_true(true, 'no SQLite, or PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

// What the person does: takes it off, puts part on another invoice of the
// closed period and the rest back, and a month later, that one closed too,
// takes the rest off.
const ERP_SETTLEMENT_CHANGE_DAY_STEPS = '
	$filed = $as_of("2026-11-30");
	$same = array();
	$removed = erp_settlement_remove(9, 1);
	$same[] = ($as_of("2026-11-30") === $filed);
	$out["off"] = array($removed["error"], $rows(), $state(5), erp_txn_unallocated(70), $open_on("2026-12-01"));
	$out["other"] = array($put(6, 4000), $state(6));
	$same[] = ($as_of("2026-11-30") === $filed);
	$out["back"] = array($put(5, 6000), $rows(), $state(5), erp_txn_unallocated(70));
	$same[] = ($as_of("2026-11-30") === $filed);
	erp_lock_date("2026-12-31");
	$december = $as_of("2026-12-31");
	$out["later"] = array(erp_settlement_remove(9, 1)["error"], $rows(), $state(5), $open_on("2027-01-01"));
	$same[] = ($as_of("2026-12-31") === $december);
	$same[] = ($as_of("2026-11-30") === $filed);
	$out["same"] = $same;';

function test_erp_settlement_of_a_closed_period_changes_on_the_first_open_day()
{
	$expected = array(
		'off' => array('', array('5|2026-11-10|0000-00-00|10000', '5|2026-12-01|2026-12-01|-10000'), 'issued|0', 10000, array('A-5' => 10000, 'A-6' => 4000)),
		'other' => array('', 'paid|4000'),
		'back' => array('', array('5|2026-11-10|0000-00-00|10000', '5|2026-12-01|2026-12-01|-4000', '6|2026-12-01|0000-00-00|4000'), 'partially_paid|6000', 0),
		'later' => array('', array('5|2026-11-10|0000-00-00|10000', '5|2026-12-01|2026-12-01|-4000', '6|2026-12-01|0000-00-00|4000', '5|2027-01-01|2027-01-01|-6000'), 'issued|0', array('A-5' => 10000)),
		'same' => array(true, true, true, true, true),
	);
	$cases = array(
		'the home currency' => array(),
		'a foreign one, paid at another rate' => array('currency' => 'EUR', 'rate' => 41.5377, 'paid_rate' => 43.1193),
		'a foreign one in a home currency without cents' => array('base' => 'JPY', 'currency' => 'EUR', 'rate' => 163.417, 'paid_rate' => 171.093),
		'a home currency without cents' => array('base' => 'JPY', 'currency' => 'JPY'),
		'one without cents, in a home currency with them' => array('currency' => 'JPY', 'rate' => 0.2734, 'paid_rate' => 0.2811),
	);

	foreach ($cases as $label => $case) {
		erp_settlement_change_day_test_check($expected, ERP_SETTLEMENT_CHANGE_DAY_STEPS, $case, $label);
	}
}

function test_erp_settlement_base_figures_come_to_nothing_with_the_allocation()
{
	erp_settlement_change_day_test_check(array(0, 0, true), '
		erp_settlement_remove(9, 1);
		$whole = (int) db_value("SELECT amount_base FROM erp_settlements WHERE id = 9");
		$out[] = (int) db_value("SELECT SUM(amount_base) FROM erp_settlements");
		$put(5, 3333);
		$put(5, 6666);
		$put(5, 10000);
		$out[] = (int) db_value("SELECT SUM(amount_base) FROM erp_settlements") - $whole;
		$out[] = (count($rows()) === 1);', array('currency' => 'EUR', 'rate' => 41.5377, 'paid_rate' => 43.1193), 'a change undone leaves the row as it was filed');
}

function test_erp_settlement_of_an_open_day_is_corrected_in_place()
{
	erp_settlement_change_day_test_check(array('', array('5|2026-11-10|0000-00-00|6000', '6|2026-11-10|0000-00-00|4000'), array('6|2026-11-10|0000-00-00|4000')), '
		$pdo->exec("UPDATE erp_settlements SET amount = 5000, amount_base = 5000");
		erp_invoice_refresh_paid(5);
		$out[] = $put(5, 6000);
		$put(6, 4000);
		$out[] = $rows();
		erp_settlement_remove(9, 1);
		$out[] = $rows();', array('lock' => '0000-00-00'));
}

// Lifting the lock opens the closed days, yet the last change is what moves.
function test_erp_settlement_change_made_under_the_lock_stands_once_it_is_lifted()
{
	erp_settlement_change_day_test_check(array(array('5|2026-11-10|0000-00-00|10000', '5|2026-12-01|2026-12-01|-7000')), '
		erp_settlement_remove(9, 1);
		erp_lock_date("");
		$put(5, 3000);
		$out[] = $rows();');
}

// The money behind a closed allocation is withdrawn on an open day: a cheque
// that bounces.
function test_erp_settlements_of_a_bounced_cheque_are_taken_back_on_the_open_day()
{
	erp_settlement_change_day_test_check(array(array(5), true, array('5|2026-11-10|0000-00-00|10000', '5|2026-12-01|2026-12-01|-10000'), 0, 0), '
		$filed = $as_of("2026-11-30");
		$out[] = erp_txn_unsettle_all(70, 1, "2026-12-20");
		$out[] = ($as_of("2026-11-30") === $filed);
		$out[] = $rows();
		$out[] = erp_invoice_receipt_count(5);
		$out[] = count(erp_txn_settlements(70));');
}

// The files stand before the software update has run: the period lock keeps
// the allocation as it did, and an open one is written as before.
function test_erp_settlement_write_before_the_update_has_run()
{
	erp_settlement_change_day_test_check(array(array(true, 1, 10000), array('', 4000)), '
		$out[] = array(erp_settlement_remove(9, 1)["error"] === erp_lock_refusal("2026-11-10"), (int) db_value("SELECT COUNT(*) FROM erp_settlements"), (int) db_value("SELECT paid_total FROM erp_invoices WHERE id = 5"));
		$pdo->exec("UPDATE erp_settlements SET amount = 5000 WHERE id = 9");
		$out[] = array($put(6, 4000), (int) db_value("SELECT paid_total FROM erp_invoices WHERE id = 6"));', array('column' => false));
}

function test_erp_settlement_changes_stand_under_their_allocation()
{
	erp_settlement_change_day_test_check(array(array(9), array(array(0, '2026-11-10')), 0,
		'<div class="small fg-secondary">2026-12-01: 10000 taken back</div>',
		'<div class="small fg-secondary">2026-12-01: 25 added</div>',
		'The books of its day are closed, so it stays there as it was filed and is taken back on 2026-12-01.', ''), '
		erp_settlement_remove(9, 1);
		$changes = erp_settlement_changes("e.invoice_id = 5");
		$out[] = array_keys($changes);
		$out[] = array_map(function ($row) { return array((int) $row["amount"], $row["doc_date"]); }, erp_txn_settlements(70, true));
		$out[] = count(erp_txn_settlements(70));
		$money = function ($minor) { return (string) $minor; };
		$out[] = erp_settlement_changes_html($changes[9], $money);
		$out[] = erp_settlement_changes_html(array(array("doc_date" => "2026-12-01", "amount" => 25)), $money);
		$out[] = erp_settlement_closed_note("2026-11-10");
		$out[] = erp_settlement_closed_note("2026-12-01");');
}

// One row says nothing alone, so the table is read in one file and written
// in one function.
function test_erp_settlements_have_one_reader_and_one_writer()
{
	$other = array();
	$writes = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (preg_match('#^(data|includes/migrations|vendor)/#', $path) === 1)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'erp_settlements') !== false) && ($path !== 'includes/fn/erp_settled.php')) {
			if (preg_match_all('/\b(?:FROM|JOIN)\s+erp_settlements\b/', $source, $found)) {
				$other[$path] = count($found[0]);
			}

			if (preg_match_all('/\b(?:INSERT INTO|UPDATE|DELETE FROM|REPLACE INTO)\s+erp_settlements\b/', $source, $found)) {
				$writes[$path] = count($found[0]);
			}
		}
	}

	pg_assert_same(array('includes/erp/settlement.php' => 3), $writes, 'erp_settlement_write() alone writes');

	// Each asks for rows, for a pair the reader has weighed, or for the whole
	// of one pair or one receipt.
	ksort($other);
	pg_assert_same(array(
		'includes/erp/fx.php' => 1,
		'includes/erp/held_money.php' => 1,
		'includes/erp/refund_elsewhere.php' => 1,
		'includes/erp/remainder.php' => 1,
		'includes/erp/settlement.php' => 4,
	), $other, 'every other reader takes its SQL from includes/fn/erp_settled.php');
}

/**
 * The account's opening balance in two lines beside the receipt of 100.00
 * that is on the invoice: 60.00 the account owes, 20.00 owed to it.
 */
const ERP_SETTLEMENT_OPENING_LINE_STEPS = <<<'PHP'
require_once $pg_dir . '/includes/fn/erp_opening_lines.php';
$pdo->exec("INSERT INTO erp_account_transactions (id, account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id, opening_number, opening_date, opening_due_date) VALUES
	(90, 3, '2026-10-31', 'opening', 'debit', 6000, 'TRY', 1, 6000, '', 0, 'OLD-1', '2026-09-01', '2026-10-01'),
	(91, 3, '2026-10-31', 'opening', 'credit', 2000, 'TRY', 1, 2000, '', 0, 'OLD-2', '2026-09-01', '2026-10-01')");
$line = function ($id, $amount) { return erp_opening_line_allocate(array('opening_txn_id' => $id, 'account_txn_id' => 70, 'amount' => $amount, 'created_by' => 1))['error']; };
$paid = function () { return (int) erp_opening_lines_rows(' AND t.id = 90')[0]['paid']; };
PHP;

function test_erp_settlement_names_an_invoice_or_an_opening_line_never_both()
{
	erp_settlement_change_day_test_check(array('both' => false, 'neither' => false, 'rows' => 1), ERP_SETTLEMENT_OPENING_LINE_STEPS . <<<'PHP'

$row = array('account_txn_id' => 70, 'account_id' => 3, 'doc_date' => '2026-12-02', 'created_by' => 1);
$out['both'] = erp_settlement_write($row + array('invoice_id' => 6, 'opening_txn_id' => 90), 100, 100);
$out['neither'] = erp_settlement_write($row, 100, 100);
$out['rows'] = count($rows());
PHP
	, array('lock' => '0000-00-00'));
}

function test_erp_opening_line_takes_money_as_an_invoice_does()
{
	erp_settlement_change_day_test_check(array(
		'nothing left' => 'That amount is more than is unallocated on this receipt.',
		'other side' => 'That line cannot be closed by this kind of movement.',
		'no line' => 'That line does not belong to this account.',
		'too much' => 'That amount is more than the line is short of.',
		'part' => array('', 2500),
		'raised' => array('', 6000),
		'invoice untouched' => 'issued|0',
		'named' => array('OLD-1', 'paid', 'opening', 6000),
		'taken off' => array(true, 0),
		'withdrawn' => array(array(), 0),
	), ERP_SETTLEMENT_OPENING_LINE_STEPS . <<<'PHP'

$out['nothing left'] = $line(90, 100);
erp_unsettle(9, 1);
$out['other side'] = $line(91, 100);
$out['no line'] = $line(1, 100);
$out['too much'] = $line(90, 6001);
$out['part'] = array($line(90, 2500), $paid());
$out['raised'] = array($line(90, 6000), $paid());
$out['invoice untouched'] = $state(6);
$settled = erp_txn_settlements(70)[0];
$out['named'] = array($settled['full_number'], $settled['invoice_status'], $settled['invoice_doc_type'], (int) $settled['amount']);
$out['taken off'] = array(erp_settlement_remove((int) $settled['id'], 1)['success'], $paid());
$line(90, 4000);
$out['withdrawn'] = array(erp_txn_unsettle_all(70, 1, '2026-12-05'), $paid());
PHP
	, array('lock' => '0000-00-00'));
}
