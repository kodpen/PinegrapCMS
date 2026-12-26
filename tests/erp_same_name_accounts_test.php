<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account lists of the ERP's forms with two accounts of one
 * name (erp_account_list_labels() in includes/erp/accounts.php) and for the
 * aging report's (erp_aging_labelled() in includes/erp/aging.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_two_accounts_of_one_name_are_told_apart_in_a_list()
{
	pg_assert_same(array(
		4 => 'Hof Winkler',
		7 => 'Johann Huber (ATU12345675 · Gleisdorf · #7)',
		9 => 'johann huber  (Feldbach · #9)',
		12 => 'Johann Huber (#12)',
	), erp_account_list_labels(array(
		array('id' => '4', 'title' => 'Hof Winkler', 'tax_number' => 'ATU1', 'city' => 'Hartberg'),
		array('id' => '7', 'title' => 'Johann Huber', 'tax_number' => 'ATU12345675', 'city' => 'Gleisdorf'),
		array('id' => '9', 'title' => 'johann huber ', 'tax_number' => '', 'city' => 'Feldbach'),
		array('id' => '12', 'title' => 'Johann Huber'),
	)), 'only the repeated name carries its tax number, city and account number');

	pg_assert_same(array(), erp_account_list_labels(array()), 'no accounts');
}

function test_the_forms_that_list_accounts_read_the_labels()
{
	foreach (array('add_erp_receipt.php', 'erp_cheque.php', 'erp_bank_statement.php', 'erp_account_prices.php', 'includes/erp/invoice_form.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('erp_account_list_labels(', $source, $file . ' lists accounts by their labels');
	}
}

function test_the_button_of_a_suggested_bank_line_says_which_account_of_the_name()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php');
	$start = (int) strpos($source, "elseif (\$suggestion['account_id'] > 0)");
	$branch = substr($source, $start, (int) strpos($source, "'Record for {var:1}'", $start) - $start);

	pg_assert_contains("\$suggestion_labels[(int) \$suggestion['account_id']]", $branch, 'Record for … names the account by its label');
	pg_assert_contains('$suggestion_labels = erp_bank_suggestion_labels($suggestions);', $source, 'the labels of the suggestions are read together');

	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
	$start = (int) strpos($import, 'function erp_bank_suggestion_labels(');
	pg_assert_contains('erp_account_labels(', substr($import, $start, (int) strpos($import, "\n}", $start) - $start), 'the accounts of one name are labelled together');
}

function test_the_aging_report_says_which_account_of_the_name()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$asked = array();
$rows = array(
	7 => array('id' => '7', 'tax_number' => 'ATU12345675', 'city' => 'Gleisdorf'),
	9 => array('id' => '9', 'tax_number' => '', 'city' => 'Feldbach'),
);
function lang($text) { return is_array($text) ? $text['string'] : (string) $text; }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return array_values($GLOBALS['rows']); }
require $pg_dir . '/includes/erp/accounts.php';
require $pg_dir . '/includes/erp/aging.php';
$account = function ($id, $title) { return array('id' => $id, 'title' => $title, 'total' => 100 * $id); };
$labels = function ($accounts) { return array_map(function ($account) { return $account['label'] . '/' . $account['total']; }, erp_aging_labelled($accounts)); };
$one = $labels(array(9 => $account(9, 'Johann Huber'), 4 => $account(4, 'Hof Winkler')));
$before = count($asked);
$two = $labels(array(9 => $account(9, 'Johann Huber'), 4 => $account(4, 'Hof Winkler'), 7 => $account(7, 'Johann Huber'), 12 => $account(12, 'Johann Huber')));
echo json_encode(array('one' => $one, 'before' => $before, 'two' => $two, 'asked' => $asked, 'none' => erp_aging_labelled(array())));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(9 => 'Johann Huber/900', 4 => 'Hof Winkler/400'), $run['one'] ?? $run, 'names that differ stay as they are');
	pg_assert_same(0, $run['before'], 'and nothing is read for them');
	pg_assert_same(array(
		9 => 'Johann Huber (Feldbach · #9)/900',
		4 => 'Hof Winkler/400',
		7 => 'Johann Huber (ATU12345675 · Gleisdorf · #7)/700',
		12 => 'Johann Huber (#12)/1200',
	), $run['two'], 'in the order given; an account that is gone by its number');
	pg_assert_same(array('SELECT id, tax_number, city FROM erp_accounts WHERE id IN (9,7,12)'), $run['asked'], 'one read, of the shared names alone');
	pg_assert_same(array(), $run['none'], 'no accounts');
}

function test_the_screens_of_the_aging_figures_show_the_label()
{
	foreach (array('erp_aging.php' => "h(\$account['label'])", 'erp_dashboard.php' => "erp_aging_labelled(\$receivables['top'])", 'erp_invoices.php' => 'erp_account_labels(array($filter_account_id))') as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains($call, $source, $file);
		pg_assert_true(strpos($source, "h(\$account['title'])") === false, $file . ' prints no bare name');
	}
}
