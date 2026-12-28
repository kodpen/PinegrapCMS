<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the credit limit of "Put it on my account" with orders charged in
 * a market's currency (pg_erp_open_account_refusal(), includes/fn/ecommerce.php,
 * and erp_storefront_on_account_pending(), includes/erp/storefront.php). The
 * limit is kept in the base currency, while a market order's total is in the
 * currency it was charged in: 100.00 EUR was weighed as 100.00 TRY. Run in a
 * PHP process of its own over an in-memory SQLite table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The refusal of order $order_id with $total, on account 7 (limit 100,000.00,
// owes nothing) that holds the orders of the script; null when PHP cannot be
// started again or has no SQLite.
function on_account_market_order_test_run($total, $order_id)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgonaccountmarket');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('DB_DATABASE', 'shop');
define('DB_HOST', 'localhost');
define('BASE_CURRENCY_CODE', 'TRY');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, total INTEGER, status TEXT, erp_on_account INTEGER, erp_account_id INTEGER, erp_invoice_id INTEGER, charged_currency TEXT, charged_rate REAL)");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER, credit_limit INTEGER, balance INTEGER)");
$pdo->exec("INSERT INTO erp_accounts VALUES (7, 10000000, 0)");
// On the account already: 1,000.00 EUR at 50 (50,000.00 TRY) and 10,000.00 TRY.
$pdo->exec("INSERT INTO orders VALUES (1, 100000, 'complete', 1, 7, 0, 'EUR', 50), (2, 1000000, 'complete', 1, 7, 0, '', 0)");
// At the checkout: one in EUR, one in the base currency, one whose rate is not known.
$pdo->exec("INSERT INTO orders VALUES (3, 0, 'incomplete', 0, 0, 0, 'EUR', 50), (4, 0, 'incomplete', 0, 0, 0, '', 0), (5, 0, 'incomplete', 0, 0, 0, 'USD', 0)");
// On the account too, but invoiced outside Pinegrap: it no longer holds the limit.
$pdo->exec("ALTER TABLE orders ADD erp_invoiced_outside INTEGER NOT NULL DEFAULT 0");
$pdo->exec("INSERT INTO orders VALUES (6, 9000000, 'complete', 1, 7, 0, '', 0, 1)");
// On the account too, and paid before its invoice was made: nothing is owed for it.
$pdo->exec("ALTER TABLE orders ADD paid_at INTEGER NOT NULL DEFAULT 0");
$pdo->exec("INSERT INTO orders VALUES (7, 3000000, 'complete', 1, 7, 0, '', 0, 0, 1798485925)");

function lang($text) { return is_array($text) ? (string) $text['string'] . '|' . implode('|', (array) $text['vars']) : (string) $text; }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function erp_money_out($kurus) { return (string) $kurus; }
function pg_schema_has($table, $column = '') { return $table !== 'config_text'; }
function pg_config_text($name) { return ''; }
function waf_table_has_column($table, $column) { return true; }
function pg_erp_open_account() { return array('id' => 7); }

function db_item($sql)
{
	$row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC);
	return $row ? $row : null;
}

function db_value($sql)
{
	if ((strpos($sql, 'GET_LOCK') !== false) || (strpos($sql, 'RELEASE_LOCK') !== false)) {
		return 1;
	}
	return $GLOBALS['pdo']->query($sql)->fetchColumn();
}

require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/credit.php';
require $pg_dir . '/includes/erp/books_start.php';
require $pg_dir . '/includes/erp/storefront.php';

$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/ecommerce.php'));
$start = strpos($source, 'function pg_erp_open_account_refusal(');
eval(substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));

$pending = erp_storefront_on_account_pending(7);
$refusal = pg_erp_open_account_refusal($GLOBALS['total'], $GLOBALS['order_id']);

// The same money entered as a receipt too, then a larger and a smaller one.
$receipt = array();
foreach (array(3000000, 5000000, 1000000) as $amount) {
	$pdo->exec("UPDATE erp_accounts SET balance = -" . $amount);
	$receipt[] = erp_storefront_on_account_pending(7) - $amount;
}

echo json_encode(array('pending' => $pending, 'refusal' => $refusal, 'receipt' => $receipt));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'total\'] = ' . var_export((int) $total, true) . ";\n"
		. '$GLOBALS[\'order_id\'] = ' . var_export((int) $order_id, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('receipt' => null, 'pending' => implode("\n", $lines), 'refusal' => implode("\n", $lines));
}

// The orders already on the account count in the base currency.
function test_on_account_pending_counts_a_market_order_at_its_rate()
{
	$run = on_account_market_order_test_run(100, 4);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(6000000, $run['pending'], '50,000.00 for the EUR order and 10,000.00; not the one invoiced elsewhere, nor the one paid already');
	pg_assert_same('', $run['refusal'], 'a small order fits');
	pg_assert_same(array(6000000, 4000000, 6000000), $run['receipt'], 'a payment that is a receipt on the account too frees the limit once');
}

// 40,000.00 TRY is left: 800.00 EUR at 50 fits it exactly, a cent more does
// not, and the amounts of a base order are taken as they are.
function test_on_account_order_is_weighed_in_the_base_currency()
{
	$cases = array(array(80000, 3, true), array(80001, 3, false), array(4000000, 4, true), array(4000001, 4, false));

	foreach ($cases as $case) {
		$run = on_account_market_order_test_run($case[0], $case[1]);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		if ($case[2]) {
			pg_assert_same('', $run['refusal'], $case[0] . ' on order ' . $case[1] . ' fits');
		} else {
			pg_assert_contains('credit limit', (string) $run['refusal'], $case[0] . ' on order ' . $case[1] . ' is refused');
		}
	}
}

// A total whose worth is not known cannot be weighed.
function test_on_account_order_without_a_rate_is_refused()
{
	$run = on_account_market_order_test_run(100, 5);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('The selected payment method is not available.', $run['refusal']);
}
