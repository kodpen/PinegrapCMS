<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account lists of the ERP's forms with two accounts of one
 * name (erp_account_list_labels() in includes/erp/accounts.php).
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
	pg_assert_contains('erp_account_list_labels(', substr($import, $start, (int) strpos($import, "\n}", $start) - $start), 'the accounts of one name are labelled together');
}
