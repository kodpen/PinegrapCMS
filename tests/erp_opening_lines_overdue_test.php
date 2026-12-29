<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One account has one overdue sum wherever it is read: the aging report, My
 * Invoices, the menu's count, the Workspace's amount, the dashboard's Next up
 * card and the warning on an order, with the open lines of its opening balance in it. The real queries
 * run on SQLite.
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

// Runs $rows, which plants the books, and answers $read, a list of values.
function erp_opening_lines_overdue_test_run($rows, $read)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('BASE_CURRENCY_SYMBOL', '₺');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', 'EUR,USD');
class db { public static $con = null; }
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/function_text.php';
$pdo = pg_test_sqlite(array('IF' => function ($a, $b, $c) { return $a ? $b : $c; }, 'GREATEST' => function (...$all) { return max($all); }));
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, currency)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_date, kind, direction, amount INTEGER, currency, exchange_rate REAL, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', amount_base INTEGER, doc_type DEFAULT '', doc_id INTEGER DEFAULT 0, held_deposit INTEGER DEFAULT 0, opening_number DEFAULT '', opening_date DEFAULT '0000-00-00', opening_due_date DEFAULT '0000-00-00')");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER DEFAULT 0, opening_txn_id INTEGER DEFAULT 0, account_txn_id INTEGER DEFAULT 0, doc_date, amount INTEGER, amount_base INTEGER)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, account_title DEFAULT '', direction, doc_type DEFAULT 'invoice', full_number, currency, exchange_rate REAL DEFAULT 1, issue_date, due_date, grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER DEFAULT 0, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number)");
$pdo->exec("INSERT INTO erp_accounts VALUES (7, 'Lines', 'TRY'), (8, 'One amount', 'TRY'), (9, 'Euro', 'EUR')");
function sql($sql) { return preg_replace(array('/\bIF\(/', '/ (FORCE|USE) INDEX ?\([^)]*\)/'), array('"IF"(', ''), $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }
$ready = true;
function pg_schema_has($table, $column = null) { return $GLOBALS['ready']; }
function pg_order_cod_on_road_sql() { return ''; }
// No deposit is marked here.
function erp_overdue_column_exists($table, $column) { return false; }
function erp_overdue_orders($rows) { return array(); }
function erp_invoice_returned_total($id) { return 0; }
require $pg_dir . '/includes/fn/erp_settled.php';
require $pg_dir . '/includes/fn/erp_opening_lines.php';
require $pg_dir . '/includes/fn/order_currency.php';
pg_test_functions_define(array('includes/fn/ecommerce.php' => array('pg_erp_overdue_badge_sql', 'pg_erp_overdue_amount_sql', 'pg_erp_overdue_list_url')), '', null,
	'function pg_order_cod_on_road_sql() {}');
pg_test_functions_define(array('includes/dashboard/v2/cards/queue.php' => array('pg_dashboard_v2_queue_overdue')), '', null,
	'function erp_aging_invoices() {} function erp_opening_lines_joined() {}');
foreach (array('money', 'fx', 'held_deposit', 'open_deposits', 'aging', 'held_money', 'reconciliation', 'notify', 'storefront') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	$code = preg_replace_callback('/^function (\w+)\(/m', function ($m) { return 'function ' . (function_exists($m[1]) ? 'real_' : '') . $m[1] . '('; }, $code);
	eval(str_replace("__DIR__", var_export($pg_dir . '/includes/erp', true), $code));
}
function day($ago) { return date('Y-m-d', strtotime(sprintf('%+d days', -$ago))); }
function insert($table, $row) { $GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' (' . implode(',', array_keys($row)) . ") VALUES ('" . implode("','", $row) . "')"); return (int) $GLOBALS['pdo']->lastInsertId(); }
function entry($account, $kind, $direction, $amount, $more = array()) { return insert('erp_account_transactions', $more + array('account_id' => $account, 'doc_date' => day(60), 'kind' => $kind, 'direction' => $direction, 'amount' => $amount, 'currency' => 'TRY', 'exchange_rate' => 1, 'amount_base' => $amount)); }
function line($account, $number, $due, $amount, $more = array()) { return entry($account, 'opening', 'debit', $amount, $more + array('opening_number' => $number, 'opening_date' => day($due + 30), 'opening_due_date' => day($due))); }
function pay($account, $line, $amount, $ago = 5) { $id = entry($account, 'collection', 'credit', $amount, array('doc_date' => day($ago), 'doc_type' => 'cash', 'doc_id' => 1)); if ($line) { insert('erp_settlements', array('opening_txn_id' => $line, 'account_txn_id' => $id, 'doc_date' => day($ago), 'amount' => $amount, 'amount_base' => $amount)); } return $id; }
function invoice($id, $account, $due, $total) { insert('erp_invoices', array('id' => $id, 'account_id' => $account, 'direction' => 'sales', 'full_number' => 'INV-' . $id, 'currency' => 'TRY', 'issue_date' => day($due + 10), 'due_date' => day($due), 'grand_total' => $total, 'grand_total_base' => $total)); entry($account, 'invoice', 'debit', $total, array('doc_date' => day($due + 10), 'doc_type' => 'invoice', 'doc_id' => $id)); }
// What each reader calls overdue, as "count sum", the only account being this one.
function overdue($account)
{
	$today = date('Y-m-d');
	$aging = erp_aging_summary('sales', $today);
	$mine = erp_storefront_account_figures($account);
	$listed = array_filter(erp_storefront_documents($account), function ($row) { return $row['state'] === 'overdue'; });
	$order = erp_overdue_accounts(array($account))[$account] ?? array();
	return array(
		'aging' => $aging['overdue_count'] . ' ' . $aging['overdue_base'],
		'my account' => $mine['overdue_count'] . ' ' . $mine['overdue'],
		'my invoices' => count($listed) . ' ' . array_sum(array_column($listed, 'open_base')),
		'menu and workspace' => (int) db_value(pg_erp_overdue_badge_sql($today)) . ' ' . (int) db_value(pg_erp_overdue_amount_sql($today)),
		'next up card' => count($card = pg_dashboard_v2_queue_overdue($today)) . ' ' . array_sum(array_column($card, 'open_base')),
		'order' => count($order) . ' ' . array_sum(array_column($order, 'open_base')),
	);
}
PHP
		. "\n" . $rows . "\n" . 'echo json_encode(array(' . $read . '));');
}

function erp_opening_lines_overdue_test_is($expected, $rows, $read, $message)
{
	$run = erp_opening_lines_overdue_test_run($rows, $read);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

function erp_opening_lines_overdue_test_all($figure)
{
	return array_fill_keys(array('aging', 'my account', 'my invoices', 'menu and workspace', 'next up card', 'order'), $figure);
}

// 1,000.00 late, 500.00 of which 200.00 is paid late, 700.00 paid, 900.00 due
// in ten days and an invoice of 250.00 late: 1,550.00 in three documents.
function test_erp_opening_lines_overdue_is_one_sum_everywhere()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('3 155000'), 'erp_aging.php?direction=sales'), '
		line(7, "A-1", 40, 100000);
		pay(7, line(7, "A-2", 20, 50000), 20000);
		pay(7, line(7, "A-3", 30, 70000), 70000);
		line(7, "A-4", -10, 90000);
		invoice(1, 7, 15, 25000);
	', 'overdue(7), pg_erp_overdue_list_url()', 'the open part of what is past due');
}

// A payment dated tomorrow has paid nothing yet, and a euro line counts at the
// rate it was booked at.
function test_erp_opening_lines_overdue_by_day_and_rate()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 5000000')), '
		pay(9, line(9, "E-1", 3, 100000, array("currency" => "EUR", "exchange_rate" => 50, "amount_base" => 5000000)), 100000, -1);
	', 'overdue(9)', 'nothing is paid today');
}

// What the account was owed for before the lines: a line of the other side is
// no sale, and one due today is not late.
function test_erp_opening_lines_overdue_leaves_out_what_is_not_late()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('0 0'), 'erp_invoices.php?filter=overdue&direction=sales'), '
		line(7, "A-1", 0, 100000);
		line(7, "S-1", 40, 30000, array("direction" => "credit"));
	', 'overdue(7), pg_erp_overdue_list_url()', 'nothing is overdue');
}

// An opening in one amount has no due date: the invoice alone is late, before
// the software update has run and after it.
function test_erp_opening_lines_overdue_one_amount_stays()
{
	$rows = 'entry(8, "opening", "debit", 100000); invoice(1, 8, 15, 25000);';

	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 25000'), 1), $rows, 'overdue(8), count(erp_storefront_documents(8))', 'one amount');
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 25000')), $rows . '$ready = false;', 'overdue(8)', 'before the update');
}

// Money on the account that no document has taken covers the lira line whole
// and nothing of the euro one, so an order's warning names that one alone; the
// other readers say what is open.
function test_erp_opening_lines_overdue_order_leaves_out_what_the_money_covers()
{
	erp_opening_lines_overdue_test_is(array(array(array('E-1')), '2 5030000'), '
		line(7, "A-1", 40, 30000);
		line(7, "E-1", 20, 100000, array("currency" => "EUR", "exchange_rate" => 50, "amount_base" => 5000000));
		pay(7, 0, 30000);
	', 'array_map(function ($rows) { return array_column($rows, "full_number"); }, array_values(erp_overdue_accounts(array(7)))), overdue(7)["my account"]', 'only one line is asked for');
}

// The letter's sentence: 300.00 held against 800.00 of old documents and an
// invoice of 250.00 leaves 750.00, the ledger's own balance.
function test_erp_opening_lines_overdue_held_money_adds_up_to_the_balance()
{
	erp_opening_lines_overdue_test_is(array(array(30000, 105000, 75000), 75000), '
		line(7, "A-1", 40, 30000);
		line(7, "A-2", -20, 50000);
		invoice(1, 7, 15, 25000);
		pay(7, 0, 30000);
		$held = erp_held_money(7, date("Y-m-d"))[0];
	', 'array($held["held"], $held["open"], $held["left"]), erp_storefront_account_figures(7)["balance"]', 'the figures of the letter');
}

// My Invoices names the open line with its number and dates, newest document
// first, keeps to its limit and counts what it does not list.
function test_erp_opening_lines_overdue_my_invoices_lists_the_line()
{
	erp_opening_lines_overdue_test_is(array(
		array('INV-1 overdue 25000', 'A-2 overdue 30000', 'A-1 open 100000'),
		array(2, 3),
		true,
	), '
		$late = line(7, "A-2", 20, 50000);
		pay(7, $late, 20000);
		line(7, "A-1", -10, 100000, array("opening_date" => day(90)));
		pay(7, line(7, "A-3", 30, 70000), 70000);
		invoice(1, 7, 15, 25000);
		$all = erp_storefront_documents(7);
	', 'array_map(function ($row) { return $row["full_number"] . " " . $row["state"] . " " . $row["open"]; }, $all),
		array(count(erp_storefront_documents(7, 2)), erp_storefront_document_count(7, 2, 2)), $all[1]["id"] === -$late && $all[1]["opening"] && $all[1]["booked_on"] === day(60)', 'the documents behind the sum');
}
