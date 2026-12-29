<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A bank line whose words may mean several accounts (two of one name, or one
 * that is passive) is offered an open invoice of those accounts only, never a
 * third one's; a line that names nobody keeps the one open invoice of its
 * amount (erp_bank_line_suggestion(), includes/erp/bank_import.php). The
 * suggestion runs on SQLite in a PHP process of its own.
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

/**
 * What each line is offered, beside the accounts and invoices given.
 *
 * @param array $invoices  account_id, amount and what differs from an open sales invoice in euro
 * @param array $lines     label => description, amount, till (1 euro, 2 dollar; 1 when left out)
 * @return array|null label => 'account/invoice' ('0/0' for none); null when PHP cannot be started again
 */
function erp_bank_line_several_accounts_run($invoices, $lines)
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	$run = pg_test_php_run('$invoices = ' . var_export($invoices, true) . ";\n" . '$lines = ' . var_export($lines, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function erp_fx_enabled() { return true; }
function pg_schema_has($table, $column = '') { return false; }
function erp_base_currency() { return 'EUR'; }
function pg_list_search_fold($text) { return mb_strtolower((string) $text); }
function pg_transliterate_to_ascii($text) { return (string) $text; }
$db = new SQLite3(':memory:');
$db->enableExceptions(true);
// MySQL compares a number with a quoted number as numbers, SQLite does not.
function db_items($sql) {
	$result = $GLOBALS['db']->query(preg_replace("/= '(\d+)'/", '= $1', $sql));
	$rows = array();
	while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; }
	return $rows;
}
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }

$db->exec("CREATE TABLE erp_accounts (id INTEGER, title TEXT, tax_number TEXT, status TEXT)");
$db->exec("INSERT INTO erp_accounts VALUES
	(1, 'Johann Huber', '', 'active'), (2, 'Johann Huber', '', 'active'), (3, 'Hof Winkler', 'ATU87654321', 'active'),
	(4, 'Maria Gruber', 'ATU12345675', 'passive'), (5, 'Maria Gruber', '', 'active'), (6, 'Alte Muhle', '', 'passive'),
	(7, 'Bergmann Obst', '', 'active')");
$db->exec("CREATE TABLE erp_cash_accounts (id INTEGER, currency TEXT)");
$db->exec("INSERT INTO erp_cash_accounts VALUES (1, 'EUR'), (2, 'USD')");
$db->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, direction TEXT, doc_type TEXT, status TEXT, currency TEXT, exchange_rate REAL, grand_total INTEGER, paid_total INTEGER, parent_invoice_id INTEGER)");

foreach ($invoices as $id => $invoice) {
	$invoice += array('direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued', 'currency' => 'EUR', 'exchange_rate' => 1, 'paid_total' => 0, 'parent_invoice_id' => 0, 'id' => $id);
	$db->exec('INSERT INTO erp_invoices (' . implode(', ', array_keys($invoice)) . ") VALUES ('" . implode("', '", $invoice) . "')");
}

require $pg_dir . '/includes/erp/bank_import.php';

$offered = array();

foreach ($lines as $label => $line) {
	$suggestion = erp_bank_line_suggestion(array('description' => $line[0], 'amount' => $line[1], 'cash_account_id' => $line[2] ?? 1));
	$offered[$label] = (int) $suggestion['account_id'] . '/' . (int) $suggestion['invoice_id'];
}

echo json_encode($offered);
PHP
	);

	return $run;
}

function erp_bank_line_several_accounts_assert($invoices, $cases)
{
	$lines = array();

	foreach ($cases as $label => $case) {
		$lines[$label] = array_slice($case, 1);
	}

	$offered = erp_bank_line_several_accounts_run($invoices, $lines);

	if ($offered === null) {
		pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
		return;
	}

	foreach ($cases as $label => $case) {
		pg_assert_same($case[0], $offered[$label] ?? json_encode($offered), $label);
	}
}

function test_a_bank_line_of_two_accounts_is_never_offered_a_third_ones_invoice()
{
	erp_bank_line_several_accounts_assert(array(
		31 => array('account_id' => 3, 'grand_total' => 10000),
		32 => array('account_id' => 3, 'grand_total' => 20000, 'direction' => 'purchase'),
	), array(
		'money in' => array('0/0', 'SEPA JOHANN HUBER NOVEMBER', 10000),
		'money out' => array('0/0', 'SEPA JOHANN HUBER NOVEMBER', -20000),
		'a passive account alone' => array('0/0', 'ALTE MUHLE MIETE', 10000),
		'the tax number of a passive account' => array('0/0', 'MARIA GRUBER ATU12345675', 10000),
		'a line that names nobody, money in' => array('3/31', 'SEPA GUTSCHRIFT 4711', 10000),
		'a line that names nobody, money out' => array('3/32', 'SEPA LASTSCHRIFT 4711', -20000),
		'a line with no words' => array('3/31', '', 10000),
		'a line that names one account' => array('7/0', 'BERGMANN OBST', 10000),
	));
}

function test_a_bank_line_of_two_accounts_is_offered_their_one_open_invoice()
{
	erp_bank_line_several_accounts_assert(array(
		11 => array('account_id' => 1, 'grand_total' => 10000),
		21 => array('account_id' => 2, 'grand_total' => 10000),
		12 => array('account_id' => 1, 'grand_total' => 15000),
		33 => array('account_id' => 3, 'grand_total' => 15000),
		22 => array('account_id' => 2, 'grand_total' => 15000, 'direction' => 'purchase'),
		13 => array('account_id' => 1, 'grand_total' => 30000, 'paid_total' => 5000, 'status' => 'partially_paid'),
		14 => array('account_id' => 1, 'grand_total' => 40000, 'currency' => 'USD', 'exchange_rate' => 0.9),
		34 => array('account_id' => 3, 'grand_total' => 40000),
		15 => array('account_id' => 1, 'grand_total' => 50000, 'status' => 'paid', 'paid_total' => 50000),
		16 => array('account_id' => 1, 'grand_total' => 6000, 'doc_type' => 'return', 'parent_invoice_id' => 15),
		35 => array('account_id' => 3, 'grand_total' => 6000),
	), array(
		'one invoice of the amount each' => array('0/0', 'JOHANN HUBER', 10000),
		'only one of them has one, beside a third account' => array('1/12', 'JOHANN HUBER', 15000),
		'the customer and the supplier of one name, money out' => array('2/22', 'JOHANN HUBER', -15000),
		'what a partly paid invoice still asks for' => array('1/13', 'JOHANN HUBER', 25000),
		'its whole total' => array('0/0', 'JOHANN HUBER', 30000),
		'a line in dollars' => array('1/14', 'JOHANN HUBER', 40000, 2),
		'the same amount in euro' => array('0/0', 'JOHANN HUBER', 40000, 1),
		'only a return of the amount' => array('0/0', 'JOHANN HUBER', 6000),
	));
}

function test_a_bank_line_of_a_passive_account_and_its_namesake()
{
	erp_bank_line_several_accounts_assert(array(
		41 => array('account_id' => 4, 'grand_total' => 10000),
		51 => array('account_id' => 5, 'grand_total' => 20000),
		42 => array('account_id' => 4, 'grand_total' => 30000),
		52 => array('account_id' => 5, 'grand_total' => 30000),
	), array(
		'the invoice of the passive one' => array('0/0', 'MARIA GRUBER', 10000),
		'the invoice of the active one' => array('5/51', 'MARIA GRUBER', 20000),
		'one of each' => array('0/0', 'MARIA GRUBER', 30000),
		'the active one, beside the tax number of the passive one' => array('0/0', 'MARIA GRUBER ATU12345675', 20000),
	));
}

function test_a_bank_line_that_names_two_accounts_of_other_names()
{
	erp_bank_line_several_accounts_assert(array(
		71 => array('account_id' => 7, 'grand_total' => 10000),
		31 => array('account_id' => 3, 'grand_total' => 20000),
		72 => array('account_id' => 7, 'grand_total' => 30000),
		32 => array('account_id' => 3, 'grand_total' => 30000),
		33 => array('account_id' => 3, 'grand_total' => 40000, 'direction' => 'purchase'),
		61 => array('account_id' => 6, 'grand_total' => 50000),
		11 => array('account_id' => 1, 'grand_total' => 60000),
	), array(
		'the invoice of the longer name' => array('7/71', 'HOF WINKLER BERGMANN OBST', 10000),
		'the invoice of the shorter name' => array('3/31', 'HOF WINKLER BERGMANN OBST', 20000),
		'an invoice of each' => array('0/0', 'HOF WINKLER BERGMANN OBST', 30000),
		'money out' => array('3/33', 'HOF WINKLER BERGMANN OBST', -40000),
		'the invoice of a passive one' => array('0/0', 'ALTE MUHLE BERGMANN OBST', 50000),
		'the active one beside a passive one' => array('7/71', 'ALTE MUHLE BERGMANN OBST', 10000),
		'a passive one keeps the money from the other' => array('0/0', 'ALTE MUHLE BERGMANN OBST', 70000),
		'the invoice of an account not named' => array('0/0', 'HOF WINKLER BERGMANN OBST', 60000),
		'three accounts, two of them of one name' => array('1/11', 'JOHANN HUBER BERGMANN OBST', 60000),
		'a tax number goes before a name' => array('3/0', 'BERGMANN OBST ATU87654321', 10000),
	));
}
