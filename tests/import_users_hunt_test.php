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
	pg_assert_same('0', $read['values']['opt_in'], 'an unknown yes/no is no');
	pg_assert_same('2026-12-31', $read['values']['expiration_date'], 'a dotted date in site order is read');
	pg_assert_same('', $read['values']['affiliate_code'], 'a taken affiliate code is left empty');

	pg_assert_same(3, count($read['problems']), 'the cut cell, the unknown yes/no and the taken code are named');
	pg_assert_contains('Last Name', $read['problems'][0], 'the problem names the file heading');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('pg_user_import_contact_row(', $source, 'the writing loop reads the contact cells with their problems');
	pg_assert_contains('$contact_problems', $source, 'the problems reach the result');
}

function test_import_users_file_without_rows_refused()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');

	pg_assert_contains("if (!\$users_to_be_imported) {", $source, 'a file with no row under its headings is refused');
	pg_assert_contains("The file has no rows under its headings, so no user was imported.", $source, 'with its reason, not a green 0');
}
