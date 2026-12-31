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

function test_privacy_persons_chosen_an_account_their_contact_names()
{
	if (($got = _privacy_persons_chosen_run()) !== null) {
		pg_assert_same(array(array(64), array()), $got['accounts']['held'], 'older than the number, it is theirs when their contact names it');
	}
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

// Accounts left out may be the only thing found: neither the screens nor the
// prepared answer then say that nothing is kept.
function test_privacy_persons_chosen_only_accounts_left_out()
{
	$nothing = lang('The site keeps nothing for this person.');

	pg_assert_contains($nothing, pg_privacy_accounts_none_html(0), 'nothing at all');
	pg_assert_contains(h(pg_privacy_accounts_left_text(4)), pg_privacy_accounts_none_html(4), 'the number');
	pg_assert_same(false, strpos(pg_privacy_accounts_none_html(4), $nothing), 'and not "nothing"');

	foreach (array('information' => lang('We keep no personal data about you.'), 'erasure' => 'there was nothing to erase') as $kind => $none) {
		pg_assert_contains($none, pg_privacy_request_answer_text($kind, '', 'Site', array()), $kind . ': nothing at all');
		$text = pg_privacy_request_answer_text($kind, '', 'Site', array(), 4);
		pg_assert_same(false, strpos($text, $none), $kind . ': not "nothing"');
		pg_assert_contains('We found no record that we can tell is yours', $text, $kind);
		pg_assert_contains('another name or a company name', $text, $kind . ': how to go on');
		pg_assert_same(0, preg_match('/\d|account/i', $text), $kind . ': no number and no word of an account');
		pg_assert_same($text, pg_privacy_request_answer_text($kind, '', 'Site', array(), 1), $kind . ': the same for any number');
	}

	// Something is found and accounts are left out: the list is not the whole.
	foreach (array('information' => array('found' => array('Orders' => 3)), 'erasure' => array('deleted' => array('Contact' => 3))) as $kind => $lists) {
		$whole = pg_privacy_request_answer_text($kind, '', 'Site', $lists);
		$part = pg_privacy_request_answer_text($kind, '', 'Site', $lists, 4);
		pg_assert_same(false, strpos($whole, 'another name'), $kind . ': none left out');
		pg_assert_contains('another name or a company name', $part, $kind . ': some left out');
		pg_assert_same(false, strpos($part, '4'), $kind . ': no number of them');
		pg_assert_same(false, strpos($part, 'We found no record'), $kind . ': records were found');
	}

	pg_assert_same(lang('No record of this person'), pg_privacy_request_gather_line(array('status' => 'not_found', 'lists' => array())), 'the gather line: nothing at all');
	pg_assert_same(lang('Nothing was found that is surely this person\'s.'), pg_privacy_request_gather_line(array('status' => 'not_found', 'lists' => array(), 'accounts_left' => 4)), 'the gather line: some left out');

	// The opened Gather step says the same as its line.
	foreach (array('information' => 'found', 'erasure' => 'deleted') as $kind => $list) {
		$request = array('id' => 7, 'kind' => $kind, 'status' => 'open', 'source' => 'staff', 'verified_at' => 5, 'email' => 'a@example.test', 'name' => '', 'contact_id' => 0, 'user_id' => 0, 'answer' => '');
		$gathered = array('status' => 'not_found', 'lists' => array($list => array()));
		$none = h(lang('Nothing of this person was found.')) . '</p>';
		$unsure = h(lang('Nothing was found that is surely this person\'s.')) . '</p>';
		$pane = pg_privacy_request_answer_pane($request, $gathered);
		pg_assert_contains($none, $pane, $kind . ': nothing at all');
		pg_assert_same(false, strpos($pane, $unsure), $kind . ': nothing at all');
		$pane = pg_privacy_request_answer_pane($request, $gathered + array('accounts_left' => 4));
		pg_assert_contains($unsure, $pane, $kind . ': some left out');
		pg_assert_same(false, strpos($pane, $none), $kind . ': not "nothing"');
	}

	$box = pg_test_function_source('pg_privacy_request_answer_box');
	pg_assert_contains("(int) (\$gathered['accounts_left'] ?? 0)", $box, 'the box hands the number over');

	foreach (array('privacy_export.php', 'privacy_erase.php') as $screen) {
		pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), 'pg_privacy_accounts_none_html('), $screen);
	}
}
