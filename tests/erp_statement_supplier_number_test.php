<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the supplier's own invoice number on an account's statement
 * (includes/erp/ledger.php): the reconciliation letter goes to a supplier who
 * has never seen the store's numbers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');

function test_erp_statement_supplier_number_is_named()
{
	$rows = array(
		array('doc_type' => 'invoice', 'doc_id' => '4', 'description' => 'PGFA2026000000004'),
		array('doc_type' => 'payment', 'doc_id' => '4', 'description' => 'PGFA2026000000004'),
		array('doc_type' => 'invoice', 'doc_id' => '5', 'description' => 'PGFA2026000000005'),
		array('doc_type' => 'invoice', 'doc_id' => '6', 'description' => 'S-6'),
		array('doc_type' => 'invoice', 'doc_id' => '7', 'description' => ''),
		array('doc_type' => 'return', 'doc_id' => '8', 'description' => 'PGFAI2026000000001'),
	);
	$named = erp_statement_supplier_numbers($rows, array(4 => 'ABC-118', 5 => ' ', 6 => 'S-6', 7 => 'S-7', 8 => 'ABC-118'));

	pg_assert_same('PGFA2026000000004 (ABC-118)', $named[0]['description'], 'a purchase names both numbers');
	pg_assert_same('PGFA2026000000004', $named[1]['description'], 'a till movement with the same id is another record');
	pg_assert_same('PGFA2026000000005', $named[2]['description'], 'no number was typed');
	pg_assert_same('S-6', $named[3]['description'], 'one number is not written twice');
	pg_assert_same('S-7', $named[4]['description'], 'no number of the store: the supplier\'s alone');
	pg_assert_same('PGFAI2026000000001 (ABC-118)', $named[5]['description'], 'goods given back name the delivery they came off');
}

// A payment typed without a description was an empty line on the letter.
function test_erp_statement_money_without_words_is_named()
{
	$rows = erp_statement_money_words(array(
		array('doc_type' => 'payment', 'doc_id' => '2', 'description' => ' '),
		array('doc_type' => 'collection', 'doc_id' => '3', 'description' => ''),
		array('doc_type' => 'payment', 'doc_id' => '4', 'description' => 'Rent <b>'),
		array('doc_type' => 'invoice', 'doc_id' => '5', 'description' => ''),
	));

	pg_assert_same(lang('Payment') . ' #2', $rows[0]['description']);
	pg_assert_same(lang('Receipt') . ' #3', $rows[1]['description']);
	pg_assert_same('Rent <b>', $rows[2]['description'], 'typed words stay');
	pg_assert_same('', $rows[3]['description'], 'only money movements are named');
}

function test_erp_statement_supplier_number_is_read_by_the_statement()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');

	pg_assert_contains('erp_statement_supplier_numbers(', substr($source, (int) strpos($source, 'function erp_account_statement(')), 'every reader of the statement sees it');
	pg_assert_contains("IF(i.doc_type = 'return', p.supplier_invoice_no, i.supplier_invoice_no)", $source, 'a return reads the number of the invoice it was raised against');
	pg_assert_contains('erp_statement_money_words(', substr($source, (int) strpos($source, 'function erp_account_statement(')), 'the money too');
}
