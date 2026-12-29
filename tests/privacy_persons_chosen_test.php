<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that every section of a person's data copy follows the
 * persons chosen, and that an erasure takes the same records
 * (pg_privacy_export_collect(), pg_privacy_erase_where()); and which ERP
 * accounts are the person's own (pg_privacy_person_accounts()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');

/**
 * What tests/helpers/privacy_persons_chosen_run.php answers, null without
 * pdo_sqlite.
 */
function _privacy_persons_chosen_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_persons_chosen_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

function test_privacy_persons_chosen_the_copy_follows_them()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	pg_assert_same(array(31, 33, 35), $got['ayla']['copy'], 'by the name, the account and the order');
	pg_assert_same(array(32, 34, 36), $got['bora']['copy'], 'the other person in their place');
	pg_assert_same(array(31, 32, 33, 34, 35, 36), $got['both']['copy'], 'both ticked');
	pg_assert_same(array(31, 33, 35, 37), $got['address_only']['copy'], 'one without a name with its own tick');
	pg_assert_same(array(41, 42, 43), $got['solo']['copy'], 'an address of one person: all of it');
}

function test_privacy_persons_chosen_what_is_left_out_is_counted()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	foreach (array('ayla' => 1, 'bora' => 1, 'both' => 1, 'address_only' => 0, 'solo' => 0) as $case => $left) {
		pg_assert_same($left, $got[$case]['copy_left'], $case);
	}
}

function test_privacy_persons_chosen_the_erasure_agrees()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	unset($got['accounts']);

	foreach ($got as $case => $took) {
		pg_assert_same($took['erase'], $took['copy'], $case);
		pg_assert_same($took['erase_left'], $took['copy_left'], $case . ': left out');
	}
}

function test_privacy_persons_chosen_no_section_reads_an_address_alone()
{
	preg_match_all('/_pg_privacy_export_in\([^()]*\$(?:emails|phones)\b[^()]*\)/', pg_test_function_source('pg_privacy_export_collect'), $found);
	pg_assert_same(array(), $found[0], 'pg_privacy_address_where() asks whose the record is');
}

function test_privacy_persons_chosen_accounts_of_others_stay_out()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	$got = $got['accounts'];
	pg_assert_same(array(61), $got['ayla']['own'], 'by the contact it is linked to');
	pg_assert_same(array(62, 63, 64, 65, 66, 67, 68, 71, 78), $got['ayla']['left'], 'companies, other people, the name alone and the address alone, one only their contact names; not the walk-in account');
	pg_assert_same(array(63, 79), $got['bora']['own'], 'the other person in their place');
	pg_assert_same(array('own' => array(63, 79), 'left' => array()), $got['unbilled'], 'another account of the address alone is not on their orders');
	pg_assert_same(array('own' => array(64), 'left' => array(61, 65, 78)), $got['solo'], 'an address of one person: the same rule');
}

function test_privacy_persons_chosen_an_account_without_a_contact()
{
	if (($got = _privacy_persons_chosen_run()) === null) {
		return;
	}

	$got = $got['accounts'];
	pg_assert_same(array(61, 72, 73, 74), $got['alike']['own'], 'the name with the e-mail address, the number or the postal address');
	pg_assert_same(array(62, 71, 75, 76, 77, 78, 79), $got['alike']['left'], 'another name, half an address, an account that another contact is linked to or names');
	pg_assert_same(array('own' => array(80), 'left' => array(81)), $got['guest'], 'a person without a contact goes by the name on their bills');
	pg_assert_true(in_array(81, $got['by_user']['left'], true), 'a bill of somebody else that their account placed proves nothing');
}

function test_privacy_persons_chosen_the_copy_and_the_erasure_read_one_function()
{
	$copy = pg_test_function_source('pg_privacy_export_collect');
	pg_assert_contains('$erase_scope = pg_privacy_erase_scope($found, true);', $copy, 'the copy asks the erasure\'s scope');
	pg_assert_contains("\$account_ids = \$erase_scope['account_ids'];", $copy, 'the documents follow the accounts of the person');
	pg_assert_contains("count(\$erase_scope['left_account_ids'])", $copy, 'the number too');
	pg_assert_same(1, substr_count($copy, 'FROM erp_accounts'), 'no second read of the accounts');

	$scope = pg_test_function_source('pg_privacy_erase_scope');
	pg_assert_same(1, substr_count($scope, 'pg_privacy_person_accounts('), 'the one function');
	pg_assert_same(0, substr_count($scope, 'FROM erp_accounts'), 'and no read beside it');
	pg_assert_same(array('id' => 'account_ids'), pg_privacy_erase_tables()['erp_accounts']['find'], 'the erasure writes those alone');
}
