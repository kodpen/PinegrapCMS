<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail of a "joined a group" campaign profile when a person
 * has more than one contact (a file imported again, a form sent by somebody
 * already on file): an address already mailed through another contact of the
 * group is not mailed again (includes/fn/contact_group_joined_once.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_group_joined_once.php');

function _joined_once_member($id, $address, $taken = 1)
{
	return array('id' => (string) $id, 'email_address' => $address, 'taken' => (string) $taken);
}

function test_joined_once_address_already_in_the_group()
{
	$members = array(_joined_once_member(5, 'ayse@firma.test'), _joined_once_member(40, 'Ayse@Firma.test'), _joined_once_member(41, 'can@firma.test'));

	pg_assert_same(array(41), pg_contact_group_first_joins(array(40, 41), $members), 'the second contact of the address gets no second mail');
}

function test_joined_once_two_rows_of_one_file()
{
	$members = array(_joined_once_member(40, 'ayse@firma.test'), _joined_once_member(41, 'ayse@firma.test'));

	pg_assert_same(array(40), pg_contact_group_first_joins(array(40, 41), $members), 'the first of the two is mailed');
	pg_assert_same(array(41), pg_contact_group_first_joins(array(41, 40), $members), 'first as added, not by number');
}

// A member who takes no mail of the group was never mailed: somebody who
// says yes now through a new contact gets the mail.
function test_joined_once_a_member_who_takes_no_mail_holds_nobody_back()
{
	$members = array(_joined_once_member(5, 'ayse@firma.test', 0), _joined_once_member(40, 'ayse@firma.test'));

	pg_assert_same(array(40), pg_contact_group_first_joins(array(40), $members));

	$members = array(_joined_once_member(40, 'ayse@firma.test', 0), _joined_once_member(41, 'ayse@firma.test'));

	pg_assert_same(array(40, 41), pg_contact_group_first_joins(array(40, 41), $members), 'the refused one is left to the profile, which skips it');
}

function test_joined_once_without_an_address_or_a_row()
{
	$members = array(_joined_once_member(5, ''), _joined_once_member(40, ''), _joined_once_member(41, null));

	pg_assert_same(array(40, 41, 42), pg_contact_group_first_joins(array(40, 41, 42), $members));
}

function test_joined_once_narrows_only_joins()
{
	$data = array('id' => 4, 'added' => array(), 'removed' => array(9));

	pg_assert_same($data, pg_contact_group_joins_once('contact_group.members_changed', $data), 'nobody joined');
	pg_assert_same(array('id' => 4), pg_contact_group_joins_once('customer.created', array('id' => 4)), 'another event');

	$listeners = pg_test_function_source('pg_announce_listeners');
	pg_assert_contains('pg_contact_group_joined_heard($event, pg_contact_group_joins_once($event, (array) $data))', $listeners, 'the profiles hear the narrowed list');
}

// The members read: only the group's, only of the addresses that joined, and
// whether each takes the group's commercial mail.
function test_joined_once_members_query()
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE NOCASE, opt_in INT)');
	$db->exec('CREATE TABLE contact_groups (id INT, email_subscription INT)');
	$db->exec('CREATE TABLE contacts_contact_groups_xref (contact_id INT, contact_group_id INT)');
	$db->exec('CREATE TABLE opt_in (contact_id INT, contact_group_id INT, opt_in INT)');
	$db->exec("INSERT INTO contacts VALUES (1, 'a@x.test', 1), (2, 'A@x.test', 1), (3, 'a@x.test', 0), (4, 'a@x.test', 1), (5, 'b@x.test', 1), (6, 'a@x.test', 1)");
	$db->exec('INSERT INTO contact_groups VALUES (9, 1)');
	$db->exec('INSERT INTO contacts_contact_groups_xref VALUES (1, 9), (2, 9), (3, 9), (4, 9), (5, 9), (6, 8)');
	$db->exec('INSERT INTO opt_in VALUES (4, 9, 0)');

	$read = function ($commercial) use ($db) {
		$out = array();

		foreach ($db->query(str_replace('AS BINARY)', 'AS BLOB)', pg_contact_group_joined_members_query(9, array(2), $commercial)))->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$out[(int) $row['id']] = (int) $row['taken'];
		}

		ksort($out);

		return $out;
	};

	pg_assert_same(array(1 => 1, 2 => 1, 3 => 0, 4 => 0), $read(true), 'commercial: an opt-out and a left list take none');
	pg_assert_same(array(1 => 1, 2 => 1, 3 => 1, 4 => 1), $read(false), 'transactional: every member was mailed');
}
