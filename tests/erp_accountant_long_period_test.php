<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the accountant pack of a busy year is built to its end
 * (includes/erp/accountant.php): it ran past the memory limit with the
 * documents held whole, and past the time limit while the PDFs were drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** The text of one function of the pack. */
function erp_accountant_long_test_body($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() exists');

	return substr($source, (int) $start, strpos($source, "\n}\n", (int) $start) - (int) $start);
}

// An invoice has about eighty columns and the pack reads twenty-one: ten
// thousand of them whole were most of the memory of a year's pack.
function test_erp_accountant_long_period_reads_only_its_columns()
{
	$query = erp_accountant_long_test_body('erp_accountant_documents');
	pg_assert_true(strpos($query, 'i.*') === false, 'no whole rows');

	// Every column the readers of these rows name is among them.
	$readers = erp_accountant_long_test_body('erp_accountant_base')
		. erp_accountant_long_test_body('erp_accountant_document_figures')
		. erp_accountant_long_test_body('erp_accountant_collect')
		. erp_accountant_long_test_body('erp_accountant_screen_documents')
		. file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');
	preg_match_all("/\\\$(?:document|invoice)\\['([a-z0-9_]+)'\\]/", $readers, $matches);
	$columns = array_diff(array_unique($matches[1]), array('return_rest', 'order_number'));
	pg_assert_true(count($columns) > 20, 'the readers were found');

	pg_assert_contains('erp_invoices_order_numbers(', $query, 'the numbers of the orders');

	foreach ($columns as $column) {
		pg_assert_true((bool) preg_match('/(\bi\.| AS |o\.)' . $column . '\b/', $query), $column . ' is read');
	}
}

function test_erp_accountant_long_period_gives_the_documents_back()
{
	$body = erp_accountant_long_test_body('erp_accountant_collect');

	pg_assert_contains('unset($documents[$index], $lines[$id]);', $body);
	pg_assert_true(strpos($body, "array('document' => \$document,") === false, 'the pack keeps no whole document');
	pg_assert_true(strpos($body, 'db_value(') === false, 'no query for each cancelled movement');
}

// A year of 7,500 invoices takes some fifteen minutes of drawing: the five
// the pack asks for start again with each document.
function test_erp_accountant_long_period_asks_for_time_as_it_goes()
{
	$body = erp_accountant_long_test_body('erp_accountant_build');
	$loop = strpos($body, "foreach (\$collected['documents'] as \$entry)");
	$drawn = strpos($body, 'erp_accountant_document_file($entry, true', (int) $loop);

	pg_assert_true(($loop !== false) && ($drawn !== false), 'the loop that draws');
	pg_assert_contains('erp_accountant_more_time();', substr($body, $loop, $drawn - $loop));
	pg_assert_contains('pg_time_limit(300)', erp_accountant_long_test_body('erp_accountant_more_time'));
}
