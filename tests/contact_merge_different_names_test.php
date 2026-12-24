<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses the "Merge" button of All Duplicate Contacts
 * leaves, because their contacts have different first names (a family, an
 * office), for the notice that counts them, and for the question of "Merge
 * Selected", which names them.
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

/** A contact as a merge reads it. */
function pg_test_merge_name_row($id, $first_name, $last_name = '', $email = 'family@example.com', $user_id = '')
{
	return array('id' => (string) $id, 'email_address' => $email, 'first_name' => $first_name, 'last_name' => $last_name, 'user_id' => $user_id);
}

function test_contact_merge_names_two_people_of_one_address_differ()
{
	pg_assert_true(pg_contact_merge_names_differ(array('Mehmet', 'Ayşe')));
	pg_assert_true(pg_contact_merge_names_differ(array('Ayşe', 'Ayse', 'Zeynep')), 'two are one person, the third is not: the whole address');
	pg_assert_true(pg_contact_merge_names_differ(array('', 'Ayşe', 'Mehmet')), 'a contact without a name does not join two people');
	pg_assert_true(pg_contact_merge_names_differ(array('A.', 'Ayşe', 'Ahmet')), 'nor does an initial');
	pg_assert_true(pg_contact_merge_names_differ(array('Ayşe Nur', 'Ayşe', 'Nur')), 'nor a double name that holds both');
}

function test_contact_merge_names_of_one_person_do_not_differ()
{
	pg_assert_false(pg_contact_merge_names_differ(array()));
	pg_assert_false(pg_contact_merge_names_differ(array('Ayşe')));
	pg_assert_false(pg_contact_merge_names_differ(array('Ayşe', 'AYSE', 'ayşe ')), 'accents and letter case');
	pg_assert_false(pg_contact_merge_names_differ(array('José', 'Jose')), 'accents of another language');
	pg_assert_false(pg_contact_merge_names_differ(array('Ayşe Nur', 'Ayşe')), 'a second name');
	pg_assert_false(pg_contact_merge_names_differ(array('J.', 'John')), 'an initial');
	pg_assert_false(pg_contact_merge_names_differ(array('', null, ' ', '-', 'Ayşe')), 'no first name is no difference');
	pg_assert_false(pg_contact_merge_names_differ(array('', '')), 'no names at all');
	pg_assert_false(pg_contact_merge_names_differ(array('山田', '山田')), 'another alphabet, the same name');
}

function test_contact_merge_names_a_doubt_is_a_difference()
{
	pg_assert_true(pg_contact_merge_names_differ(array('Ольга', 'Olga')), 'one name in two alphabets');
	pg_assert_true(pg_contact_merge_names_differ(array('山田', '太郎')), 'the family name in the first name field of one');
	pg_assert_true(pg_contact_merge_names_differ(array('Ayşe Yılmaz', 'Mehmet Yılmaz')), 'whole names in the first name field share the family name');
	pg_assert_true(pg_contact_merge_names_differ(array('Bob', 'Robert')), 'a short form');
}

function test_contact_merge_different_names_by_address()
{
	$rows = array(
		pg_test_merge_name_row(1, 'Mehmet', 'Yılmaz', 'Family@example.com'),
		pg_test_merge_name_row(2, 'Ayşe', 'Yılmaz'),
		pg_test_merge_name_row(3, 'Ayse', 'Yılmaz'),
		pg_test_merge_name_row(4, 'John', 'Smith', 'john@example.com'),
		pg_test_merge_name_row(5, 'J.', 'Smith', 'john@example.com'),
		pg_test_merge_name_row(6, 'Olga', '', 'alone@example.com'),
	);

	pg_assert_same(array('family@example.com' => array('Mehmet Yılmaz', 'Ayşe Yılmaz', 'Ayse Yılmaz')), pg_contact_merge_different_names($rows), 'the address in any letter case, with everybody on it');

	$accounts = array(
		pg_test_merge_name_row(1, 'Mehmet', '', 'family@example.com', '7'),
		pg_test_merge_name_row(2, 'Ayşe', '', 'family@example.com', '8'),
	);

	pg_assert_same(array(), pg_contact_merge_different_names($accounts), 'accounts are never merged, so there is nothing to leave');

	$accounts[] = pg_test_merge_name_row(3, 'Mehmet');
	pg_assert_same(array('family@example.com' => array('Mehmet', 'Ayşe')), pg_contact_merge_different_names($accounts), 'the second account shows a second person');
}

function test_merge_contacts_leaves_different_names_unless_ticked_by_hand()
{
	$merge = pg_test_function_source('merge_contacts');

	pg_assert_contains('$by_hand = false', $merge, 'a caller that says nothing leaves them');
	pg_assert_contains('$by_hand ? array() : pg_contact_merge_different_names($contacts)', $merge);
	pg_assert_same(2, substr_count($merge, "array('names')"), 'both branches ask');

	pg_assert_contains('merge_contacts($contacts_to_merge, $refused_groups)', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php'), 'Merge is not by hand');
	pg_assert_contains('merge_contacts($duplicate_contacts_to_merge, $refused_groups, true)', pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contacts.php'), 'Merge Selected is');
}

function test_contact_merge_notice_counts_the_addresses_left_for_their_names()
{
	$said = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: the contacts of the address have different first names, so they may be different people. To merge contacts of one person, select them and use Merge Selected.', 'vars' => '2'));

	pg_assert_same($said, pg_contact_merge_notice(0, array('names' => 2)));
}

function test_merge_selected_question_names_the_different_names()
{
	pg_assert_same('', pg_contact_merge_question(array(pg_test_merge_name_row(1, 'Ayşe'), pg_test_merge_name_row(2, 'Ayse'))), 'one person: the button asks its own question');

	$question = pg_contact_merge_question(array(pg_test_merge_name_row(1, 'Mehmet', 'Yılmaz'), pg_test_merge_name_row(2, 'Ayşe', 'Yılmaz')));

	pg_assert_contains('family@example.com: Mehmet Yılmaz, Ayşe Yılmaz', $question);
	pg_assert_contains(lang(array('string' => 'WARNING: The selected duplicate {var:1} will be merged together.', 'vars' => array(lang('contacts')))), $question, 'the question of the button stands first');

	$rows = array();

	for ($at = 1; $at <= 12; $at++) {
		$rows[] = pg_test_merge_name_row($at * 2, 'Mehmet', '', 'family' . $at . '@example.com');
		$rows[] = pg_test_merge_name_row($at * 2 + 1, 'Ayşe', '', 'family' . $at . '@example.com');
	}

	$question = pg_contact_merge_question($rows);

	pg_assert_contains('family10@example.com: Mehmet, Ayşe', $question);
	pg_assert_false(strpos($question, 'family11@example.com') !== false, 'a long list is cut');
	pg_assert_contains(lang(array('string' => '{var:1} more address(es)', 'vars' => '2')), $question, 'and the rest counted');
}
