<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import Users (import_users.php): the length checks of a row's
 * e-mail address and user name, and the contact cells read and named per
 * line as Import Contacts reads them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('DATE_FORMAT')) {
	define('DATE_FORMAT', 'day_month');
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

function test_import_users_row_too_long()
{
	$long_email = str_repeat('a', 95) . '@example.com';

	pg_assert_same(array(), pg_user_import_row_problems('ali@example.com', 'ali'), 'a short row has no problem');
	pg_assert_same(array(), pg_user_import_row_problems('ali@example.com', ''), 'an empty user name is made later');

	$problems = pg_user_import_row_problems($long_email, '');
	pg_assert_same(1, count($problems), 'an address longer than the user_email column is named');
	pg_assert_contains('too long', $problems[0], 'the reason says why');

	pg_assert_same(2, count(pg_user_import_row_problems($long_email, str_repeat('b', 101))), 'both fields are named');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('pg_user_import_row_problems($row_email_address, $row_username)', $source, 'the check loop reads both lengths');
}

function test_import_users_contact_cells_named()
{
	$columns = array('email', 'username', 'Last Name', 'Opt In', 'Expiration Date', 'Affiliate Code');
	$column_names = array(0 => 'email_address', 1 => 'username', 2 => 'last_name', 3 => 'opt_in', 4 => 'expiration_date', 5 => 'affiliate_code');
	$lengths = array('email_address' => 100, 'last_name' => 50, 'affiliate_code' => 50);
	$taken = function ($code) {
		return $code === 'TAKEN';
	};

	$row = array(' ali@example.com ', 'ali', str_repeat('Ç', 60), 'maybe', '31.12.2026', 'TAKEN');
	$read = pg_user_import_contact_row($row, $column_names, $columns, $lengths, $taken);

	pg_assert_same(array('email_address', 'last_name', 'opt_in', 'expiration_date', 'affiliate_code'), array_keys($read['values']), 'the username column is no contact column');
	pg_assert_same('ali@example.com', $read['values']['email_address'], 'cells are trimmed');
	pg_assert_same(50, mb_strlen($read['values']['last_name'], 'UTF-8'), 'a long cell is cut to its column');
	pg_assert_same('', $read['values']['opt_in'], 'an unknown yes/no says nothing');
	pg_assert_same('2026-12-31', $read['values']['expiration_date'], 'a dotted date in site order is read');
	pg_assert_same('', $read['values']['affiliate_code'], 'a taken affiliate code is left empty');

	pg_assert_same(3, count($read['problems']), 'the cut cell, the unknown yes/no and the taken code are named');
	pg_assert_contains('Last Name', $read['problems'][0], 'the problem names the file heading');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('pg_user_import_contact_row(', $source, 'the writing loop reads the contact cells with their problems');
	pg_assert_contains('$contact_problems', $source, 'the problems reach the result');
}

// A phone or member number the spreadsheet shortened is no value: it was
// stored as 9,05321E+11 without a word.
function test_import_users_names_a_shortened_number()
{
	$columns = array('email', 'Cep Telefonu', 'Member ID', 'Description');
	$column_names = array(0 => 'email_address', 1 => 'mobile_phone', 2 => 'member_id', 3 => 'description');

	$read = pg_user_import_contact_row(array('ali@example.com', '9,05321E+11', '1.23457E+15', '9E+11'), $column_names, $columns, array('mobile_phone' => 50, 'member_id' => 50));

	pg_assert_same(array('email_address' => 'ali@example.com', 'mobile_phone' => '', 'member_id' => '', 'description' => '9E+11'), $read['values'], 'the numbers are left empty, the rest of the row is kept');
	pg_assert_same(array(
		pg_contact_import_value('mobile_phone', '9,05321E+11', 50, 'Cep Telefonu')['problem'],
		pg_contact_import_value('member_id', '1.23457E+15', 50, 'Member ID')['problem'],
	), $read['problems'], 'each is named as Import Contacts names it');

	$read = pg_user_import_contact_row(array('ali@example.com', '+905321112233', '000123', ''), $column_names, $columns, array('mobile_phone' => 50, 'member_id' => 50));
	pg_assert_same('+905321112233', $read['values']['mobile_phone'], 'the plus sign stays');
	pg_assert_same('000123', $read['values']['member_id'], 'first zeros stay');
	pg_assert_same(array(), $read['problems'], 'and nothing is named');
}

function test_import_users_file_without_rows_refused()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');

	pg_assert_contains("if (!\$users_to_be_imported && (", $source, 'a file with no row under its headings is refused');
	pg_assert_contains("The file has no rows under its headings, so no user was imported.", $source, 'with its reason, not a green 0');
}
