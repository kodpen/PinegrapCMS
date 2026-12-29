<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name and tax number a receipt, a payment, a cheque and a note
 * keep (includes/erp/account_copy.php): written with the row, shown after the
 * account is renamed or gone, handed on by a cancellation and a bounce, read
 * from the account while the copy is empty, and never covered by the
 * account's present name in a read of the two tables.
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

// Runs $body over an in-memory copy of the tables, in a process of its own.
// Accounts 4 (a German firm), 5 (a US firm without a tax number) and 6 (a UK
// firm). post(account, more) saves a movement and returns its row, cheque()
// a cheque of account 4 with id 1; named(table, id) is the name and number a
// document prints; rename() gives account 4 its present ones. $body fills
// $out. Null when PHP or SQLite is not there.
function erp_receipt_cheque_kept_run($body)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$has_copy = true;
$receipts = array();

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function prepare_form_data_for_output($value, $type, $prepare_for_html = true) { return (string) $value; }
function waf_table_has_column($table, $column) { return $GLOBALS['has_copy'] || (strpos($column, 'account_t') !== 0); }
function erp_base_currency() { return 'EUR'; }
function erp_rate_text($rate) { return (string) $rate; }
function erp_lock_refusal($date) { return ''; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_db_error() { return 'stopped'; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_txn_settlements($ledger_id) { return array(); }
function erp_store_credit_withdraw_difference($ledger_id, $created_by, $left) { return true; }
function erp_fx_enabled() { return false; }
function erp_invoices_returned_totals($ids) { return array(); }
function erp_cash_rounding_take_back($cash_id, $user_id) { return true; }
function erp_account($id) { return db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $id . "'"); }
function sql_of($sql) {
	// As MySQL reads INSERT ... SET and the words SQLite has no name for.
	if (preg_match('/^\s*INSERT INTO (\w+) SET(.*)$/s', $sql, $parts)) {
		preg_match_all("/(\w+) = ('(?:[^']|'')*'|UNIX_TIMESTAMP\(\))/", $parts[2], $pairs);
		$sql = 'INSERT INTO ' . $parts[1] . ' (' . implode(', ', $pairs[1]) . ') VALUES (' . implode(', ', $pairs[2]) . ')';
	}
	return str_replace(array('UNIX_TIMESTAMP()', 'FOR UPDATE'), array('1', ''), $sql);
}
// The row is written and the write then refused, so nothing after it needs a
// database connection.
function erp_query($sql) { $GLOBALS['pdo']->exec(sql_of($sql)); return false; }
function db_items($sql) { return $GLOBALS['pdo']->query(sql_of($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
class db { public static $con = null; }

foreach (array(
	'CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title TEXT, tax_number TEXT, status TEXT)',
	'CREATE TABLE erp_cash_accounts (id INTEGER PRIMARY KEY, name TEXT, currency TEXT, is_active INT)',
	"CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INT, doc_date TEXT, direction TEXT, amount INT, currency TEXT, exchange_rate TEXT, exchange_rate_date TEXT, exchange_rate_source TEXT, amount_base INT, account_id INT, doc_type TEXT, doc_id INT, payment_method TEXT, transfer_pair_id INT, description TEXT, created_by INT, created_at INT, order_id INT, account_title TEXT NOT NULL DEFAULT '', account_tax_number TEXT NOT NULL DEFAULT '')",
	"CREATE TABLE erp_cheques (id INTEGER PRIMARY KEY, kind TEXT, direction TEXT, account_id INT, amount INT, currency TEXT, amount_base INT, doc_date TEXT, due_date TEXT, serial_no TEXT, bank_name TEXT, branch TEXT, drawer TEXT, status TEXT, portfolio_till_id INT, bank_till_id INT DEFAULT 0, endorsed_account_id INT DEFAULT 0, open_cash_id INT, close_cash_id INT DEFAULT 0, closed_date TEXT, notes TEXT, created_by INT, created_at INT, updated_at INT, account_title TEXT NOT NULL DEFAULT '', account_tax_number TEXT NOT NULL DEFAULT '')",
	'CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INT, doc_type TEXT, doc_id INT, direction TEXT, amount INT, amount_base INT)',
	"INSERT INTO erp_accounts VALUES (4, 'Müller Papier GmbH', 'DE123456789', 'active'), (5, 'O''Neil & Sons, Inc.', '', 'active'), (6, 'Harbour Books Ltd', 'GB123456789', 'active')",
	"INSERT INTO erp_cash_accounts VALUES (2, 'Drawer', 'EUR', 1), (3, 'Bank', 'EUR', 1)",
) as $statement) { $pdo->exec($statement); }

$last = function ($table) { return db_item("SELECT * FROM " . $table . " ORDER BY id DESC LIMIT 1"); };
$post = function ($account_id, $more = array()) use ($last) {
	erp_cash_post($more + array('cash_account_id' => 2, 'doc_date' => '2030-02-01', 'direction' => 'in', 'amount' => 5000, 'account_id' => $account_id, 'doc_type' => 'collection'));
	return $last('erp_cash_transactions');
};
$rename = function () { db_items("UPDATE erp_accounts SET title = 'Weber Papier AG', tax_number = 'DE999999999' WHERE id = 4"); };
$named = function ($table, $id) {
	$row = db_item("SELECT c.*, " . erp_account_copy_select($table, 'c', 'a') . " FROM " . $table . " c LEFT JOIN erp_accounts a ON a.id = c.account_id WHERE c.id = '" . $id . "'");
	return array($row['account_title'], $row['account_tax_number']);
};
$out = array();
PHP
	. "\n" . $body . "\necho json_encode(\$out);");

	pg_assert_true(is_array($run) && !isset($run['error']), 'the run answers: ' . substr((string) ($run['error'] ?? ''), 0, 700));

	return (is_array($run) && !isset($run['error'])) ? $run : null;
}

function erp_receipt_cheque_kept_cash($body)
{
	// The deposit's mark is not in this schema.
	return erp_receipt_cheque_kept_run("function erp_overdue_column_exists(\$table, \$column) { return false; }\nrequire \$pg_dir . '/includes/erp/held_deposit.php';\nrequire \$pg_dir . '/includes/erp/cash.php';\n" . $body);
}

// The cheque's functions, with the receipt behind each step kept in $receipts.
function erp_receipt_cheque_kept_cheque($body)
{
	return erp_receipt_cheque_kept_run(<<<'PHP'
function erp_post_receipt($data) { $GLOBALS['receipts'][] = $data; return array('success' => empty($GLOBALS['stop']), 'cash_id' => 1, 'amount_base' => $data['amount'], 'error' => 'stopped'); }
function erp_receipt($id) { return null; }
function erp_cash_till_refusal($id, $inactive = false) { return ''; }
function erp_till_id_money_currency($id) { return erp_base_currency(); }
function erp_till_future_date_refusal($date) { return ''; }
require $pg_dir . '/includes/erp/cheques.php';
$cheque = function ($more = array()) use ($last) {
	$made = erp_cheque_create($more + array('direction' => 'received', 'kind' => 'cheque', 'account_id' => 4, 'amount' => 5000, 'doc_date' => '2030-02-01', 'due_date' => '2030-03-01', 'serial_no' => 'A1', 'till_id' => 2), 1);
	$row = $last('erp_cheques');
	if (!$row) { echo 'not saved: ' . $made['error']; }
	return $row;
};
$step = function ($id, $name, $options = array()) {
	$GLOBALS['stop'] = true;
	$GLOBALS['receipts'] = array();
	erp_cheque_step($id, $name, $options + array('date' => '2030-02-10'), 1);
	return $GLOBALS['receipts'][0];
};

PHP
	. $body);
}

function test_erp_receipt_keeps_the_name_it_was_written_to()
{
	$run = erp_receipt_cheque_kept_cash('$row = $post(4); $rename(); $out["row"] = array($row["account_title"], $row["account_tax_number"]);'
		. ' $out["after"] = $named("erp_cash_transactions", 1); $screen = erp_receipt(1); $out["screen"] = array($screen["account_title"], $screen["account_tax_number"]);'
		. ' $post(4); $out["next"] = $named("erp_cash_transactions", 2); db_items("DELETE FROM erp_accounts"); $out["gone"] = $named("erp_cash_transactions", 1);');

	if ($run === null) {
		return;
	}

	$kept = array('Müller Papier GmbH', 'DE123456789');

	pg_assert_same($kept, $run['row'], 'the copy is in the INSERT');
	pg_assert_same($kept, $run['after'], 'and is read after the rename');
	pg_assert_same($kept, $run['screen'], 'on the receipt too');
	pg_assert_same(array('Weber Papier AG', 'DE999999999'), $run['next'], 'a receipt saved after the rename');
	pg_assert_same($kept, $run['gone'], 'with the account gone');
}

// The name and the number come from one source.
function test_erp_receipt_name_and_number_come_from_one_source()
{
	$run = erp_receipt_cheque_kept_cash('$post(5); $post(6); $post(0); db_items("UPDATE erp_accounts SET tax_number = \'12-3456789\', title = \'New Name, Inc.\' WHERE id = 5");'
		. ' $out["us"] = $named("erp_cash_transactions", 1); $out["uk"] = $named("erp_cash_transactions", 2); $none = $last("erp_cash_transactions"); $out["none"] = array($none["account_title"], $none["account_tax_number"]);'
		. ' db_items("UPDATE erp_cash_transactions SET account_title = \' \', account_tax_number = \'X\' WHERE id = 2"); $out["blank"] = $named("erp_cash_transactions", 2);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array("O'Neil & Sons, Inc.", ''), $run['us'], 'a copy without a number does not take today\'s');
	pg_assert_same(array('Harbour Books Ltd', 'GB123456789'), $run['uk'], 'a number of letters');
	pg_assert_same(array('', ''), $run['none'], 'a movement without an account keeps nothing');
	pg_assert_same(array('Harbour Books Ltd', 'GB123456789'), $run['blank'], 'a copy without a name is no copy');
}

// A row saved before the copy was written, and a site whose update has not
// added the columns yet.
function test_erp_receipt_without_a_copy_reads_the_account()
{
	$run = erp_receipt_cheque_kept_cash('$has_copy = false; $row = $post(4); $out["row"] = $row["account_title"]; $rename(); $out["bare"] = $named("erp_cash_transactions", 1);'
		. ' $out["sql"] = erp_account_copy_select("erp_cash_transactions", "c", "a"); $out["search"] = erp_account_copy_search_columns("erp_cash_transactions", "c", "a");'
		. ' $has_copy = true; $out["old"] = $named("erp_cash_transactions", 1); $out["both"] = erp_account_copy_search_columns("erp_cash_transactions", "c", "a");');

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['row']);
	pg_assert_same(array('Weber Papier AG', 'DE999999999'), $run['bare']);
	pg_assert_same($run['bare'], $run['old'], 'an older row follows the account');
	pg_assert_same(false, strpos($run['sql'], 'c.'), 'no column is named that is not there');
	pg_assert_same(array('a.title'), $run['search']);
	pg_assert_same(array('a.title', 'c.account_title'), $run['both'], 'found by the present name and the old one');
}

function test_erp_receipt_cancellation_carries_the_receipts_copy()
{
	$ledger = 'db_items("INSERT INTO erp_account_transactions VALUES (70, 4, \'collection\', 1, \'credit\', 5000, 5000)"); ';
	$cancel = '$rename(); erp_receipt_cancel(1, "Entered twice", 1); $row = $last("erp_cash_transactions"); $out = array($row["doc_type"], $row["account_title"], $row["account_tax_number"]);';

	$kept = erp_receipt_cheque_kept_cash('$post(4); ' . $ledger . $cancel);
	$old = erp_receipt_cheque_kept_cash('$has_copy = false; $post(4); $has_copy = true; ' . $ledger . $cancel);

	if (($kept === null) || ($old === null)) {
		return;
	}

	pg_assert_same(array('cancel', 'Müller Papier GmbH', 'DE123456789'), $kept);
	pg_assert_same(array('cancel', '', ''), $old, 'both rows of an older receipt go on reading the account');
}

function test_erp_cheque_keeps_the_name_it_was_taken_from()
{
	$run = erp_receipt_cheque_kept_cheque('$row = $cheque(); $rename(); $out["row"] = array($row["account_title"], $row["account_tax_number"]);'
		. ' $one = erp_cheque(1); $out["one"] = array($one["account_title"], $one["account_tax_number"]);'
		. ' db_items("DELETE FROM erp_accounts"); $gone = erp_cheque(1); $out["gone"] = array($gone["account_title"], $gone["account_tax_number"]);');

	if ($run === null) {
		return;
	}

	$kept = array('Müller Papier GmbH', 'DE123456789');

	pg_assert_same($kept, $run['row']);
	pg_assert_same($kept, $run['one']);
	pg_assert_same($kept, $run['gone'], 'with the account gone');
}

function test_erp_cheque_bounce_carries_the_cheques_copy()
{
	$run = erp_receipt_cheque_kept_cheque('$cheque(); $rename(); $out["bounce"] = $step(1, "bounce")["account_copy"]; $out["endorse"] = $step(1, "endorse", array("account_id" => 6))["account_copy"];'
		. ' db_items("UPDATE erp_cheques SET account_title = \'\', account_tax_number = \'\'"); $out["old"] = $step(1, "bounce")["account_copy"];');
	$posted = erp_receipt_cheque_kept_cash('$post(4, array("account_copy" => array("account_title" => "Old", "account_tax_number" => ""))); $post(4, array("account_copy" => array())); $post(4, array("account_copy" => null));'
		. ' $out = array_map(function ($row) { return $row["account_title"]; }, db_items("SELECT account_title FROM erp_cash_transactions ORDER BY id"));');

	if (($run === null) || ($posted === null)) {
		return;
	}

	pg_assert_same(array('account_title' => 'Müller Papier GmbH', 'account_tax_number' => 'DE123456789'), $run['bounce']);
	pg_assert_same(array(), $run['old'], 'an older cheque hands on an empty copy');
	pg_assert_same(null, $run['endorse'], 'a cheque passed on is a new paper to the second account');
	pg_assert_same(array('Old', '', 'Müller Papier GmbH'), $posted, 'the till keeps what it is handed, and copies the account when nothing is');
	pg_assert_contains("'account_copy' => \$data['account_copy'] ?? null", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cash.php'), 'a receipt passes it to the till');
}

function test_erp_cheque_search_finds_the_old_name_and_the_present_one()
{
	$run = erp_receipt_cheque_kept_run('function erp_receipt($id) { return null; } require $pg_dir . "/includes/erp/cheques.php"; $out = array(erp_cheque_where_sql(array("search" => "Mül"))); $has_copy = false; $out[] = erp_cheque_where_sql(array("search" => "Mül"));');

	if ($run === null) {
		return;
	}

	pg_assert_contains("a.title LIKE '%Mül%' OR c.account_title LIKE '%Mül%')", $run[0]);
	pg_assert_same(false, strpos($run[1], 'account_title'), 'before the update');
}

// PHP keeps the last column of a name, so a read of these tables that calls
// the account's present name account_title hides the row's own copy.
function test_erp_receipt_and_cheque_reads_do_not_hide_the_copy()
{
	$tables = 'erp_cash_transactions|erp_cheques';
	$readers = array();

	foreach (erp_receipt_cheque_kept_sources() as $file => $source) {
		// To the statement's end: a query may be put together of several strings.
		preg_match_all('/"SELECT [^;]*;/', $source, $reads);

		foreach ($reads[0] as $read) {
			if (preg_match('/\b(?:FROM|JOIN) (?:' . $tables . ') (\w+)\b/', $read) !== 1) {
				continue;
			}

			// The account joined on that row's account_id.
			preg_match_all('/\bJOIN erp_accounts (\w+) ON (?:(\w+)\.account_id = \1\.id|\1\.id = (\w+)\.account_id)/', $read, $joins, PREG_SET_ORDER);

			foreach ($joins as $join) {
				$row = ($join[2] !== '') ? $join[2] : $join[3];

				if (preg_match('/\b(?:FROM|JOIN) (?:' . $tables . ') ' . $row . '\b/', $read) !== 1) {
					continue;
				}

				$readers[$file] = true;
				pg_assert_same(0, preg_match('/\b' . $join[1] . '\.(?:title|tax_number)\b/', $read), $file . ' reads the name through erp_account_copy_select()');
			}
		}
	}

	foreach (array('edit_erp_till.php', 'erp_dashboard.php', 'includes/erp/accountant.php', 'includes/erp/api_resources.php', 'includes/erp/bank_import.php', 'includes/erp/cash.php',
		'includes/erp/cash_forecast.php', 'includes/erp/cheques.php', 'includes/erp/export.php', 'includes/workspace/refs.php') as $file) {
		pg_assert_true(isset($readers[$file]), $file . ' is walked');
	}
}

function erp_receipt_cheque_kept_sources()
{
	$sources = array();

	foreach (array('*.php', 'includes/*.php', 'includes/erp/*.php', 'includes/erp/*/*.php', 'includes/fn/*.php', 'includes/workspace/*.php') as $pattern) {
		foreach ((array) glob(PG_FUNCTIONS_DIR . '/' . $pattern) as $path) {
			$sources[substr($path, strlen(PG_FUNCTIONS_DIR) + 1)] = (string) pg_test_read_source($path);
		}
	}

	return $sources;
}
