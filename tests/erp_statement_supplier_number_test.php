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
	);
	$named = erp_statement_supplier_numbers($rows, array(4 => 'ABC-118', 5 => ' ', 6 => 'S-6', 7 => 'S-7'));

	pg_assert_same('PGFA2026000000004 (ABC-118)', $named[0]['description'], 'a purchase names both numbers');
	pg_assert_same('PGFA2026000000004', $named[1]['description'], 'a till movement with the same id is another record');
	pg_assert_same('PGFA2026000000005', $named[2]['description'], 'no number was typed');
	pg_assert_same('S-6', $named[3]['description'], 'one number is not written twice');
	pg_assert_same('S-7', $named[4]['description'], 'no number of the store: the supplier\'s alone');
}

function test_erp_statement_supplier_number_is_read_by_the_statement()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');

	pg_assert_contains('erp_statement_supplier_numbers(', substr($source, (int) strpos($source, 'function erp_account_statement(')), 'every reader of the statement sees it');
}
