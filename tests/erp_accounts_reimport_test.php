<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the ERP accounts file coming back from a spreadsheet: the Account
 * ID finds the account whose name or e-mail was changed in the file, a number
 * that lost its leading zero keeps the stored value, and a row that changes
 * nothing is not an update.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

function erp_accounts_reimport_row($changes = array())
{
	return $changes + array('title' => 'Muhasebe A', 'email' => 'ofis@example.com', 'tax_number' => '', 'phone' => '', 'postcode' => '', 'mapped' => array());
}

function erp_accounts_reimport_stored($changes = array())
{
	return $changes + array(
		'id' => '7', 'kind' => 'customer', 'title' => 'Muhasebe A', 'is_person' => '0', 'tax_number' => '0123456789', 'tax_office' => '',
		'email' => 'Ofis@example.com', 'phone' => '05321112233', 'address' => '', 'district' => '', 'city' => 'Ankara', 'state' => '',
		'country_code' => 'TR', 'postcode' => '06100', 'currency' => 'TRY', 'contact_id' => '0', 'status' => 'active',
		'notes' => "Bir\r\nİki", 'payment_days' => '30', 'overdue_notify_days' => '0', 'lead_days' => '0', 'balance_fc' => '0',
	);
}

function test_erp_import_reads_the_account_id_column()
{
	$fields = array('title' => array('length' => 255), 'account_id' => array('length' => 10));
	$defaults = array('kind' => 'customer', 'country_code' => 'TR', 'currency' => 'TRY');
	$account = erp_import_normalize_row(array('Güneş', '17'), array('title', 'account_id'), $defaults, $fields);

	pg_assert_same(17, $account['account_id'], 'the number is read');
	pg_assert_same(array('title' => true), $account['mapped'], 'an update never writes it');

	$account = erp_import_normalize_row(array('Güneş', 'C-17'), array('title', 'account_id'), $defaults, $fields);
	pg_assert_same(0, $account['account_id'], 'another program\'s code is no account ID');
}

function test_erp_import_id_match_needs_one_more_thing_in_common()
{
	$stored = erp_accounts_reimport_stored();

	pg_assert_true(erp_import_id_match_usable(erp_accounts_reimport_row(array('email' => 'yeni@example.com')), $stored), 'the e-mail was changed, the name is the same');
	pg_assert_true(erp_import_id_match_usable(erp_accounts_reimport_row(array('title' => 'Yeni')), $stored), 'the name was changed, the e-mail is the same');
	pg_assert_true(erp_import_id_match_usable(erp_accounts_reimport_row(array('title' => 'Yeni', 'email' => '', 'tax_number' => '123456789')), $stored), 'the tax number lost its zero');
	pg_assert_true(erp_import_id_match_usable(erp_accounts_reimport_row(array('title' => 'Yeni', 'email' => '', 'phone' => '532 111 22 33')), $stored), 'only the phone is the same');
	pg_assert_false(erp_import_id_match_usable(erp_accounts_reimport_row(array('title' => 'Başka', 'email' => 'b@example.com')), $stored), 'another site\'s account 7 is somebody else');
	pg_assert_false(erp_import_id_match_usable(erp_accounts_reimport_row(array('title' => 'Başka', 'email' => '')), erp_accounts_reimport_stored(array('email' => '', 'phone' => '', 'tax_number' => ''))), 'two empty cells are nothing in common');
}

function test_erp_import_keeps_the_numbers_a_spreadsheet_damaged()
{
	$row = erp_accounts_reimport_row(array('tax_number' => '123456789', 'phone' => '5321112233', 'postcode' => '6100'));
	$account = erp_import_restore_numbers($row, erp_accounts_reimport_stored());

	pg_assert_same('0123456789', $account['tax_number'], 'tax number');
	pg_assert_same('05321112233', $account['phone'], 'phone');
	pg_assert_same('06100', $account['postcode'], 'postal code');

	$account = erp_import_restore_numbers(erp_accounts_reimport_row(array('postcode' => '6200')), erp_accounts_reimport_stored());
	pg_assert_same('6200', $account['postcode'], 'a changed postal code is written');
}

function test_erp_import_row_that_changes_nothing_is_not_an_update()
{
	$stored = erp_accounts_reimport_stored();
	$row = erp_accounts_reimport_row(array('notes' => "Bir\nİki", 'mapped' => array('title' => true, 'email' => true, 'notes' => true)));

	pg_assert_true(erp_import_changes_nothing($stored, erp_import_merge($stored, $row)), 'the exported row as it was');

	$row['title'] = 'Muhasebe a';
	pg_assert_false(erp_import_changes_nothing($stored, erp_import_merge($stored, $row)), 'a changed name');
}

function test_erp_import_plan_and_template_know_the_account_id()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

	pg_assert_contains('erp_import_id_match_usable($account, $named)', $source, 'the plan asks for the named account');
	pg_assert_contains("array_diff_key(erp_import_fields(), array('account_id' => true))", $source, 'the template of new accounts has no such column');
	pg_assert_contains('$account[\'account_id\']);', $source, 'and a new account is saved without it');
}

// Two people of one name: the row with the second one's phone and address was
// written over the first one's card.
function test_erp_import_name_of_two_accounts_names_neither()
{
	$two = array(array('id' => '1', 'phone' => '+43 664 111'), array('id' => '2', 'phone' => '0664 222'));

	pg_assert_same(array('id' => 1, 'by' => 'title'), erp_import_title_pick(array($two[0]), ''), 'one account of the name');
	pg_assert_same(array('id' => 0, 'by' => ''), erp_import_title_pick(array(), '1'), 'no account of the name');
	pg_assert_same(array('id' => 2, 'by' => 'title'), erp_import_title_pick($two, '664-222'), 'the phone says which');
	pg_assert_same(array('id' => 0, 'by' => 'titles'), erp_import_title_pick($two, '0664 333'), 'another phone does not');
	pg_assert_same(array('id' => 0, 'by' => 'titles'), erp_import_title_pick($two, ''), 'nor does none');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/import.php');
	pg_assert_contains("\$existing['by'] === 'titles'", $source, 'the plan refuses such a row');
}
