<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the search of the ERP invoice register
 * (includes/erp/invoice_search.php): it asks the database over every
 * invoice, reads the note, the lines and the account's phone number, and the
 * screen's other filters keep it.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/invoice_search.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_search.php');
}

function test_erp_invoice_search_reads_note_lines_and_account()
{
	$where = erp_invoice_search_where('SN-7781');

	foreach (array('i.full_number LIKE ?', 'i.notes LIKE ?', 'sl.description LIKE ?', 'sa.title LIKE ?', 'so.order_number LIKE ?') as $part) {
		pg_assert_contains($part, $where['sql']);
	}

	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
	pg_assert_false(strpos($where['sql'], 'i.grand_total LIKE') !== false, 'a serial number is no amount');
	pg_assert_same(array('sql' => '', 'params' => array()), erp_invoice_search_where(''));
}

function test_erp_invoice_search_phone_is_one_word()
{
	$where = erp_invoice_search_where('Ayşe 0532 000 00 01');

	pg_assert_same(2, substr_count($where['sql'], 'i.full_number LIKE ?'), 'a name and one number');
	pg_assert_true(in_array('%5320000001%', $where['params'], true), 'by its digits, however it was stored');
}

function test_erp_invoice_search_left_out_word()
{
	$where = erp_invoice_search_where('pump !gasket !x');

	pg_assert_same(1, substr_count($where['sql'], 'NOT COALESCE('), 'a one-letter !word is skipped');
	pg_assert_true(in_array('%gasket%', $where['params'], true));
}

function test_erp_invoice_search_amount_and_labels()
{
	pg_assert_same('186000', erp_invoice_search_amount('1.860,00'));
	pg_assert_same('186000', erp_invoice_search_amount('1,860.00'));
	pg_assert_same('', erp_invoice_search_amount('SN-1860'));
	pg_assert_same('', erp_invoice_search_date('SN-1860'));

	$where = erp_invoice_search_where('Paid', array(array('expr' => 'i.status', 'labels' => array('paid' => 'Paid', 'draft' => 'Draft'))));
	pg_assert_contains('i.status IN (?)', $where['sql'], 'the status as shown');
}

function test_erp_invoice_search_text()
{
	pg_assert_same('SN 1', erp_invoice_search_text(' SN 1 '));
	pg_assert_same('', erp_invoice_search_text(array('x')));
	pg_assert_same(200, mb_strlen(erp_invoice_search_text(str_repeat('ş', 300)), 'UTF-8'));
}

function test_erp_invoice_search_narrows_the_register()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php');
	$condition = strpos($source, '$conditions[] = pg_db_bind(');

	pg_assert_true($condition !== false, 'the search is one of the conditions the rows and their count share');
	pg_assert_true($condition < strpos($source, "\$where = !empty(\$conditions)"), 'before the query');
	pg_assert_contains("name=\"search\"", $source, 'the box is sent to the server');
	pg_assert_false(strpos($source, "pg_list_table_search_box('erp_invoices')") !== false, 'not only over the printed rows');
	pg_assert_contains("'closed', 'search') as \$self_key", $source, 'a bulk action comes back to the search');
}
