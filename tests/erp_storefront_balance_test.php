<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the balance a customer reads on My Account
 * (erp_storefront_account_figures(), includes/erp/storefront.php) and the
 * position it is taken from (erp_reconciliation_balance(),
 * includes/erp/reconciliation.php). An account kept in euros whose customer
 * paid in dollars, or a shop that switched foreign currencies off, showed the
 * euro movements alone beside a statement that said something else. Run in a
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

// The figures of an EUR account in a USD shop with these ledger rows
// (kind, direction, amount, currency, amount_base); null when PHP cannot be
// started again or has no SQLite.
function erp_storefront_balance_test_run($rows, $fx_on = true)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpbalance');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER, currency TEXT)");
$pdo->exec("CREATE TABLE erp_account_transactions (account_id INTEGER, doc_date TEXT, kind TEXT, direction TEXT, amount INTEGER, currency TEXT, amount_base INTEGER)");
$pdo->exec("INSERT INTO erp_accounts VALUES (7, 'EUR')");
$add = $pdo->prepare("INSERT INTO erp_account_transactions VALUES (7, '2026-03-01', ?, ?, ?, ?, ?)");
foreach ($rows as $row) { $add->execute($row); }

function escape($value) { return addslashes((string) $value); }
function erp_base_currency() { return 'USD'; }
function erp_fx_enabled() { return $GLOBALS['fx_on']; }
function erp_overdue_orders($rows) { return array(); }
function erp_overdue_unpaid_documents($rows, $orders) { return $rows; }
// The invoice's id, as here no line of an opening balance is there.
function erp_overdue_row_key($row) { return (int) $row['id']; }
function erp_aging_invoices() { return array(); }
function erp_aging_as_of($day) { return $day; }
// No opening balance is kept in lines here.
function pg_schema_has($table, $column = null) { return false; }
function erp_held_money() { return array(); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }

require $pg_dir . '/includes/erp/reconciliation.php';
// The deposit's mark is not in this schema.
function erp_overdue_column_exists($table, $column) { return false; }
require $pg_dir . '/includes/erp/held_deposit.php';
require $pg_dir . '/includes/erp/storefront.php';

$figures = erp_storefront_account_figures(7);
echo json_encode(array($figures['balance'], $figures['currency']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$rows = ' . var_export($rows, true) . ";\n"
		. '$fx_on = ' . var_export($fx_on, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : implode("\n", $lines);
}

function erp_storefront_balance_test_is($expected, $rows, $fx_on, $message)
{
	$run = erp_storefront_balance_test_run($rows, $fx_on);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

// Everything in the account's own currency: that figure is the balance, and an
// exchange difference does not change it.
function test_erp_storefront_balance_in_the_accounts_currency()
{
	$rows = array(
		array('invoice', 'debit', 100000, 'EUR', 110000),
		array('collection', 'credit', 40000, 'EUR', 48000),
		array('fx_diff', 'debit', 4000, 'USD', 4000),
	);

	erp_storefront_balance_test_is(array(60000, 'EUR'), $rows, true, '600.00 EUR is owed');
}

// 1,000.00 EUR invoiced (1,100.00 USD) and 1,150.00 USD paid: the statement
// says 50.00 USD in the customer's favour, not 1,000.00 EUR owed.
function test_erp_storefront_balance_counts_money_of_another_currency()
{
	$rows = array(
		array('invoice', 'debit', 100000, 'EUR', 110000),
		array('collection', 'credit', 115000, 'USD', 115000),
	);

	erp_storefront_balance_test_is(array(-5000, 'USD'), $rows, true, 'the statement\'s balance');
}

// A dollar payment entered and cancelled leaves nothing: the euros stand alone.
function test_erp_storefront_balance_after_a_cancelled_payment()
{
	$rows = array(
		array('invoice', 'debit', 100000, 'EUR', 110000),
		array('collection', 'credit', 50000, 'USD', 50000),
		array('adjustment', 'debit', 50000, 'USD', 50000),
	);

	erp_storefront_balance_test_is(array(100000, 'EUR'), $rows, true, 'the account\'s own figure again');
}

// Foreign currencies switched off: the panel and the statement state the base
// balance alone, and so does the customer's page.
function test_erp_storefront_balance_with_foreign_currencies_off()
{
	$rows = array(array('invoice', 'debit', 100000, 'EUR', 110000));

	erp_storefront_balance_test_is(array(110000, 'USD'), $rows, false, 'the base balance');
}
