<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The label a till picker shows for a till. A till made before foreign
 * currency has a blank currency column and is kept in the store currency
 * (erp_transfer_till_currency()); the pickers printed the raw column, so it
 * read "Old till ()". Every picker now builds the label through
 * erp_till_option_label().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function test_erp_till_option_label_names_a_blank_till_by_the_store_currency()
{
	pg_assert_same('Old till (TRY)', erp_till_option_label('Old till', '', 'TRY', true), 'a blank till reads as the store currency');
	pg_assert_same('Old till (TRY)', erp_till_option_label('Old till', '  ', 'TRY', true), 'spaces count as blank');
	pg_assert_same('Old till (TRY)', erp_till_option_label('Old till', null, 'TRY', true), 'a NULL column counts as blank');
	pg_assert_same('Dollars (USD)', erp_till_option_label('Dollars', ' usd ', 'TRY', true), 'a stored code is trimmed and upper-cased');
	pg_assert_same('Old till', erp_till_option_label('Old till', '', 'TRY', false), 'no currency when the picker does not show one');
}

function test_erp_till_pickers_use_the_label_helper()
{
	$files = array(
		'add_erp_receipt.php',
		'add_erp_expense.php',
		'add_erp_transfer.php',
		'edit_erp_expense.php',
		'erp_cheque.php',
		'erp_cheques.php',
		'erp_bank_statements.php',
	);

	foreach ($files as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, 'erp_till_option_label(') !== false, $file . ' builds its till label with erp_till_option_label()');
		pg_assert_true(preg_match("/\\\$till\\['name'\\] \\. [^;]*' \\('/", $source) !== 1, $file . ' no longer glues the raw currency column to the name');
	}
}
