<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what a typed sales invoice's credit warning says of the account's
 * orders on account that have no invoice yet (erp_credit_invoice_warning(),
 * includes/erp/credit.php): it names them and their sum, the refusal weighs
 * what is owed alone. The orders come from the checkout's own condition
 * (erp_storefront_on_account_waiting(), includes/erp/storefront.php), read in
 * a PHP process of its own over an in-memory SQLite table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The answers of $code, run after the functions are loaded over the script's
// orders; null when PHP cannot be started again or has no SQLite.
function erp_credit_waiting_orders_test_run($code, $mode = 'warn')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcreditwaiting');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('DB_DATABASE', 'shop');
define('DB_HOST', 'localhost');
define('BASE_CURRENCY_CODE', 'EUR');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, total INTEGER, status TEXT, erp_on_account INTEGER, erp_account_id INTEGER, erp_invoice_id INTEGER, charged_currency TEXT, charged_rate REAL, erp_invoiced_outside INTEGER, paid_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, direction TEXT, account_id INTEGER, order_id INTEGER)");
$pdo->exec("INSERT INTO erp_invoices VALUES (50, 'sales', 7, 0)");
$pdo->exec("INSERT INTO orders (id, order_number, total, status, erp_on_account, erp_account_id, erp_invoice_id, charged_currency, charged_rate, erp_invoiced_outside) VALUES
	(1, 1001, 30000, 'complete', 1, 7, 0, '', 0, 0),
	(2, 1002, 10000, 'exported', 1, 7, 0, 'USD', 0.5, 0),
	(3, 1003, 99900, 'complete', 1, 7, 41, '', 0, 0),
	(4, 1004, 99900, 'cancelled', 1, 7, 0, '', 0, 0),
	(5, 1005, 99900, 'complete', 1, 7, 0, '', 0, 1),
	(6, 1006, 99900, 'complete', 1, 8, 0, '', 0, 0),
	(7, 1007, 99900, 'complete', 0, 7, 0, '', 0, 0)");

function lang($text) { return is_array($text) ? (string) $text['string'] . '|' . implode('|', (array) $text['vars']) : (string) $text; }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function erp_money_out($kurus) { return (string) $kurus; }
function erp_base_currency() { return 'EUR'; }
function erp_account($id) { return array('id' => $id, 'credit_limit' => 100000, 'balance' => $GLOBALS['balance'], 'held_position' => 0, 'paid_position' => 0); }
function pg_schema_has($table, $column = '') { return $table !== 'config_text'; }
function pg_config_text($name) { return ''; }
function erp_overdue_orders($rows) { return array(); }
function erp_overdue_unpaid_documents($rows, $orders) { return $rows; }
function waf_table_has_column($table, $column) { return true; }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }

function db_value($sql)
{
	return (strpos($sql, 'erp_credit_limit_mode') !== false) ? $GLOBALS['mode'] : $GLOBALS['pdo']->query($sql)->fetchColumn();
}

require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/credit.php';
require $pg_dir . '/includes/erp/books_start.php';
require $pg_dir . '/includes/erp/storefront.php';

$draft = function ($total, $order_id = 0) {
	return erp_credit_draft_warning(array('direction' => 'sales', 'account_id' => 7, 'order_id' => $order_id, 'currency' => 'EUR', 'grand_total' => $total, 'grand_total_base' => $total));
};
$balance = 0;
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$mode = ' . var_export($mode, true) . ";\n" . $script . "\n" . 'echo json_encode(' . $code . ");\n");

	$lines = array();
	$exit = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $exit);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($exit === 0) && is_array($result)) ? $result : array(implode("\n", $lines));
}

// 300.00 and 100.00 USD at 0.5: not the invoiced order, the cancelled one, the
// one invoiced elsewhere, another account's or one that is paid.
function test_erp_credit_waiting_orders_are_the_checkouts()
{
	$run = erp_credit_waiting_orders_test_run('array(erp_storefront_on_account_waiting(7), erp_storefront_on_account_pending(7), erp_storefront_on_account_waiting(7, 1), erp_storefront_on_account_waiting(9))');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('count' => 2, 'total' => 35000, 'paid' => 0), $run[0], 'the orders with no invoice yet, in the home currency');
	pg_assert_same(35000, $run[1] ?? null, 'the figure the checkout weighs is the same');
	pg_assert_same(array('count' => 1, 'total' => 5000, 'paid' => 0), $run[2] ?? null, 'without the order the invoice is made from');
	pg_assert_same(array('count' => 0, 'total' => 0, 'paid' => 0), $run[3] ?? null, 'an account without any');
}

// Limit 1,000.00, nothing owed, 350.00 waiting.
function test_erp_credit_draft_warning_names_the_waiting_orders()
{
	$run = erp_credit_waiting_orders_test_run('array($draft(65000), $draft(65001), $draft(100001), $draft(70000, 1), $draft(97000, 1))');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('', $run[0], 'reaching the limit with them is allowed');
	pg_assert_contains('|1001, 1002|35000|100001|1|100000', $run[1] ?? '', 'a cent more: the orders, their sum, what would be owed, how far over, the limit');
	pg_assert_contains('It can still be issued.', $run[1] ?? '', 'nothing is stopped');
	pg_assert_contains('|100000|100001|1', $run[2] ?? '', 'past the limit without them: the sentence of what is owed stays');
	pg_assert_contains('|1001, 1002|35000', $run[2] ?? '', 'and the orders are named after it');
	pg_assert_same('', $run[3] ?? null, 'the order the draft is made from does not count twice');
	pg_assert_contains('|1002|5000|102000|2000|100000', $run[4] ?? '', 'the others still do');
}

// In block mode the refusal weighs what is owed alone; the warning says that
// the invoice can be issued, since it can.
function test_erp_credit_refusal_does_not_count_the_waiting_orders()
{
	$run = erp_credit_waiting_orders_test_run('array(erp_credit_refusal(erp_account(7), 65001), $draft(65001), erp_credit_refusal(erp_account(7), 100001), $draft(100001))', 'block');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('', $run[0], 'an invoice that fits what is owed is not refused');
	pg_assert_contains('It can still be issued.', $run[1] ?? '', 'and its draft says so');
	pg_assert_false(strpos((string) ($run[2] ?? ''), '1001') !== false, 'a refusal names no order it did not weigh');
	pg_assert_contains('It cannot be issued until a payment comes in or the limit is raised.', $run[3] ?? '', 'a draft past the limit by itself');
}

// Once issued the invoice is in the balance.
function test_erp_credit_issued_warning_names_the_waiting_orders()
{
	$run = erp_credit_waiting_orders_test_run('array(erp_credit_issued_warning(50), ($balance = 65001) ? erp_credit_issued_warning(50) : "", ($balance = 100001) ? erp_credit_issued_warning(50) : "", erp_credit_warning(erp_account(7)))');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('', $run[0], 'within the limit with them');
	pg_assert_contains('|1001, 1002|35000|100001|1|100000', $run[1] ?? '', 'over it with them');
	pg_assert_false(strpos((string) ($run[1] ?? ''), 'It can still be issued.') !== false, 'it is issued');
	pg_assert_contains('|1001, 1002|35000', $run[2] ?? '', 'over it without them: named after the sentence');
	pg_assert_false(strpos((string) ($run[3] ?? '1001'), '1001') !== false, 'the account\'s own standing stays what is owed');
}

// A long list is cut and counted.
function test_erp_credit_waiting_orders_named_up_to_five()
{
	pg_assert_same('1, 2, 3, 4, 5', erp_credit_waiting_names(array('1', '2', '3', '4', '5'), 5));
	pg_assert_same('1, 2, 3, 4, 5 ' . lang(array('string' => 'and {var:1} more', 'vars' => array(7))), erp_credit_waiting_names(array('1', '2', '3', '4', '5'), 12));
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit.php');
