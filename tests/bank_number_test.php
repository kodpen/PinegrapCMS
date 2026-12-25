<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a bank account is paid to (includes/fn/bank_number.php):
 * what is an IBAN and what an account number, what is refused and with which
 * sentence, and what a country calls its bank code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_bank_number_tells_an_iban_from_an_account_number()
{
	foreach (array(
		'TR330006100519786457841326' => 'iban',
		'tr33 0006 1005 1978 6457 8413 26' => 'iban',
		'TR33-0006-1005-1978-6457-8413-26' => 'iban',
		'IBAN: TR33 0006 1005 1978 6457 8413 26' => 'iban',
		'TR330006100519786457841327' => 'iban',
		'NO9386011117947' => 'iban',
		'003 01234 1234567' => 'account',
		'AB1234567' => 'account',
		'SBIN 1234567890123456' => 'account',
		'6457841-326' => 'account',
		'' => '',
		'ask us' => '',
	) as $number => $kind) {
		pg_assert_same($kind, pg_bank_number_kind((string) $number), (string) $number);
	}
}

function test_bank_number_is_stored_as_an_iban_or_as_written()
{
	pg_assert_same('TR330006100519786457841326', pg_bank_number_stored(' tr33 0006 1005 1978 6457 8413 26 '));
	pg_assert_same('TR330006100519786457841326', pg_bank_number_stored('IBAN TR33-0006-1005-1978-6457-8413-26'));
	pg_assert_same('003 01234 1234567', pg_bank_number_stored(' 003 01234 1234567 '));
	pg_assert_same('ab-12 34', pg_bank_number_stored('ab-12 34'), 'small letters and marks stay');
}

function test_bank_number_refuses_what_was_mistyped()
{
	$mistyped = lang('This IBAN is not valid. Check it for a typing mistake.');
	$none = lang('This is not an IBAN. For an account without one, choose "Account number".');

	foreach (array('iban', 'account') as $chosen) {
		pg_assert_same('', pg_bank_number_refusal('', $chosen), 'the box empty');
		pg_assert_same('', pg_bank_number_refusal('   ', $chosen), 'only spaces');
		pg_assert_same('', pg_bank_number_refusal('tr33 0006 1005 1978 6457 8413 26', $chosen), 'a valid IBAN');
		pg_assert_same($mistyped, pg_bank_number_refusal('TR33 0006 1005 1978 6457 8413 27', $chosen), 'a wrong digit is never kept as an account number');
		pg_assert_same($mistyped, pg_bank_number_refusal('TR33 0006 1005 1978 6457 8413 2', $chosen), 'a digit short');
		pg_assert_same($mistyped, pg_bank_number_refusal('TR33 0006 1005 1978 6457 8413 26 0000 0000 00', $chosen), 'too long for an IBAN');
	}

	pg_assert_same($none, pg_bank_number_refusal('003 01234 1234567', 'iban'));
	pg_assert_same($none, pg_bank_number_refusal('003 01234 1234567', ''), 'nothing chosen is an IBAN');
	pg_assert_same('', pg_bank_number_refusal('003 01234 1234567', 'account'));
	pg_assert_same('', pg_bank_number_refusal('AB1234567', 'account'), 'an account number that starts with letters');
	pg_assert_same(lang('Enter the account number with its digits.'), pg_bank_number_refusal('ask us', 'account'));
	pg_assert_same('', pg_bank_number_refusal(str_repeat('1', 34), 'account'));
	pg_assert_true(pg_bank_number_refusal(str_repeat('1', 35), 'account') !== '', 'longer than the column');
	pg_assert_true(pg_bank_number_refusal("123\n456", 'account') !== '', 'two lines');
	pg_assert_true(pg_bank_number_refusal("123\xff456", 'account') !== '', 'not UTF-8');
}

function test_bank_local_code_is_kept_as_written()
{
	foreach (array('', '01234-003', '062 000', 'ABCD0123456', '12-34-56') as $code) {
		pg_assert_same('', pg_bank_text_refusal($code, 'Bank code'), $code);
	}

	pg_assert_true(pg_bank_text_refusal(str_repeat('1', 35), 'Bank code') !== '');
}

function test_bank_swift_code_has_eight_or_eleven()
{
	pg_assert_same('ABCDCA2TXXX', pg_bank_swift_stored(' abcd ca 2t xxx '));

	foreach (array('', 'ABCDCA2T', 'abcdca2t', 'ABCD CA 2T XXX') as $code) {
		pg_assert_same('', pg_bank_swift_refusal($code), $code);
	}

	foreach (array('ABCDCA2TX', 'ABCDCA2TXX', 'ABCDCA2', 'ABCD1A2T', 'ABCDCA2TXXXX', 'ABCDCA2-') as $code) {
		pg_assert_same(lang('This SWIFT code is not valid. It has 8 or 11 letters and digits.'), pg_bank_swift_refusal($code), $code);
	}
}

function test_bank_country_says_the_number_and_the_code()
{
	foreach (array(
		'CA' => array(false, 'Transit and institution number'),
		'US' => array(false, 'Routing number'),
		'AU' => array(false, 'BSB'),
		'IN' => array(false, 'IFSC'),
		'NZ' => array(false, 'Bank code'),
		'JP' => array(false, 'Bank code'),
		'GB' => array(true, 'Sort code'),
		'TR' => array(true, 'Bank code'),
		'AE' => array(true, 'Bank code'),
		'tr' => array(true, 'Bank code'),
		'' => array(true, 'Bank code'),
	) as $country => $said) {
		pg_assert_same(array('iban' => $said[0], 'code' => lang($said[1])), pg_bank_country_rules($country), (string) $country);
	}
}

function test_bank_columns_come_with_the_open_version()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$at = (int) strpos($sql, 'CREATE TABLE `erp_cash_accounts`');
	$table = substr($sql, $at, (int) strpos($sql, ";\n", $at) - $at);

	pg_assert_contains("  `bank_name` varchar(100) NOT NULL DEFAULT '',\n  `swift_code` varchar(11) NOT NULL DEFAULT '',\n  `routing_code` varchar(34) NOT NULL DEFAULT '',\n", $table);

	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($file, "\tupgrade_2026_11_0_till_bank_codes();"));
	pg_assert_contains("install_add_column('erp_cash_accounts', 'swift_code', \"VARCHAR(11) NOT NULL DEFAULT '' AFTER bank_name\");", $file);
	pg_assert_contains("install_add_column('erp_cash_accounts', 'routing_code', \"VARCHAR(34) NOT NULL DEFAULT '' AFTER swift_code\");", $file);
}

function test_bank_number_in_the_api_stands_under_its_own_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

	$row = array('id' => 1, 'name' => 'Main', 'kind' => 'bank', 'currency' => 'CAD', 'bank_name' => 'Maple', 'iban' => '003 01234 1234567', 'balance' => 0, 'is_active' => 1);
	$said = erp_api_cash_account_present($row + array('routing_code' => '01234-003', 'swift_code' => 'ABCDCA2T'), 'CA');

	pg_assert_same(array('', '003 01234 1234567', '01234-003', 'ABCDCA2T'), array($said['iban'], $said['account_number'], $said['routing_code'], $said['swift_code']));
	pg_assert_same(lang('Transit and institution number'), $said['routing_code_label'], 'the name the store\'s country gives the code');
	pg_assert_same(array_keys(erp_api_cash_account_schema()), array_keys($said), 'the contract names every field');

	$said = erp_api_cash_account_present(array('iban' => 'TR330006100519786457841326') + $row, 'TR');
	pg_assert_same(array('TR330006100519786457841326', '', '', ''), array($said['iban'], $said['account_number'], $said['routing_code'], $said['swift_code']), 'an IBAN reads as before, also without the two columns');
}
