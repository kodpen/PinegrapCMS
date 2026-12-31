<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The PHP that sets up, in a process of its own, the books of a few accounts
 * on SQLite with the real files that read the open lines of opening balances:
 * for tests/erp_opening_lines_overdue_test.php and
 * tests/erp_overdue_lines_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_opening_lines_world_code()
{
	return <<<'PHP'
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
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_date, kind, direction, amount INTEGER, currency, exchange_rate REAL, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', amount_base INTEGER, doc_type DEFAULT '', doc_id INTEGER DEFAULT 0, held_deposit INTEGER DEFAULT 0, opening_number DEFAULT '', opening_date DEFAULT '0000-00-00', opening_due_date DEFAULT '0000-00-00', created_at INTEGER DEFAULT 0, overdue_notified_at INTEGER DEFAULT 0, overdue_second_notified_at INTEGER DEFAULT 0, overdue_snoozed_until INTEGER DEFAULT 0, customer_notified_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER DEFAULT 0, opening_txn_id INTEGER DEFAULT 0, account_txn_id INTEGER DEFAULT 0, doc_date, amount INTEGER, amount_base INTEGER, created_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, account_title DEFAULT '', direction, doc_type DEFAULT 'invoice', full_number, currency, exchange_rate REAL DEFAULT 1, issue_date, due_date, grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER DEFAULT 0, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0, overdue_notified_at INTEGER DEFAULT 0, overdue_second_notified_at INTEGER DEFAULT 0, overdue_snoozed_until INTEGER DEFAULT 0, customer_notified_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number, order_date INTEGER DEFAULT 0, po_number DEFAULT '')");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1)");
$pdo->exec("INSERT INTO erp_accounts VALUES (7, 'Lines', 'TRY'), (8, 'One amount', 'TRY'), (9, 'Euro', 'EUR')");
function sql($sql) { return preg_replace(array('/\bIF\(/', '/ (FORCE|USE) INDEX ?\([^)]*\)/', '/ FOR UPDATE$/'), array('"IF"(', '', ''), $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }
$ready = true;
$missing = array();
// Whether the invoices carry the reminders' stamps; no deposit is marked here.
$stamped = false;
function pg_schema_has($table, $column = null) { return $GLOBALS['ready'] && !in_array($column, $GLOBALS['missing'], true); }
function pg_order_cod_on_road_sql() { return ''; }
function erp_overdue_column_exists($table, $column) { return $GLOBALS['stamped'] && ($column !== 'held_deposit'); }
function erp_overdue_orders($rows) { return array(); }
function erp_invoice_returned_total($id) { return 0; }
require $pg_dir . '/includes/fn/erp_settled.php';
require $pg_dir . '/includes/fn/erp_opening_lines.php';
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/invoice_orders.php';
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
PHP;
}
