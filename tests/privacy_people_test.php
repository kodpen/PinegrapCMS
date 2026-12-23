<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/privacy_people.php: a personal data request answered
 * for one person never hands out or erases another person's records. Who
 * shares an address, what a tick takes, and whose a record is.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
}

function _privacy_people_contact($id, $first, $last)
{
	return array('id' => (string) $id, 'first_name' => $first, 'last_name' => $last, 'email_address' => 'home@example.com');
}

function _privacy_people_family()
{
	return pg_privacy_people(
		array(
			_privacy_people_contact(5, 'Mehmet', 'Yılmaz'),
			_privacy_people_contact(8, 'Ayşe', 'Yılmaz'),
			_privacy_people_contact(9, 'AYŞE ', ' yılmaz'),
			_privacy_people_contact(11, '', ''),
		),
		array(
			array('user_id' => '3', 'user_username' => 'ayse', 'user_contact' => '8'),
			array('user_id' => '4', 'user_username' => 'shop', 'user_contact' => '0'),
		),
		array('Zeynep Yılmaz', 'ayşe  yılmaz', '')
	);
}

function test_privacy_people_shared_only_with_two_names()
{
	$a = _privacy_people_contact(1, 'Ayşe', 'Yılmaz');

	pg_assert_false(pg_privacy_people_shared(array()), 'nobody');
	pg_assert_false(pg_privacy_people_shared(array($a)), 'one contact');
	pg_assert_false(pg_privacy_people_shared(array($a, _privacy_people_contact(2, 'AYŞE', 'YILMAZ'))), 'one name, typed differently');
	pg_assert_false(pg_privacy_people_shared(array($a, _privacy_people_contact(2, '', ''))), 'a contact without a name');
	pg_assert_true(pg_privacy_people_shared(array($a, _privacy_people_contact(2, 'Mehmet', 'Yılmaz'))), 'two names');
}

function test_privacy_people_lists_each_person_once()
{
	$people = _privacy_people_family();

	pg_assert_same(array('Mehmet Yılmaz', 'Ayşe Yılmaz', 'shop', 'Zeynep Yılmaz'), array_values(array_column($people['people'], 'name')), 'the names');
	pg_assert_same(array(array(5), array(8, 9), array(), array()), array_values(array_column($people['people'], 'contact_ids')), 'their contacts');
	pg_assert_same(array(array(), array(3), array(4), array()), array_values(array_column($people['people'], 'user_ids')), 'their accounts');
	pg_assert_same(array(11), $people['nameless_ids'], 'the contact without a name stands apart');
}

// What is not on the list is not taken, whatever the form says.
function test_privacy_people_choice()
{
	$people = _privacy_people_family();
	$keys = array_combine(array_column($people['people'], 'name'), array_keys($people['people']));

	pg_assert_same(null, pg_privacy_people_choice($people, null, false), 'not asked yet');
	pg_assert_same(null, pg_privacy_people_choice($people, array(), false), 'nothing ticked');
	pg_assert_same(null, pg_privacy_people_choice($people, array('nabc', array('x'), 7), false), 'keys of nobody');
	pg_assert_same(null, pg_privacy_people_choice($people, 'x', false), 'no list');

	$ayse = pg_privacy_people_choice($people, array($keys['Ayşe Yılmaz'], 'nabc'), false);
	pg_assert_same(array(8, 9), $ayse['contact_ids'], 'her contacts');
	pg_assert_same(array(3), $ayse['user_ids'], 'her account');
	pg_assert_same(false, $ayse['address_only'], 'not the records without a name');

	$both = pg_privacy_people_choice($people, array($keys['Ayşe Yılmaz']), true);
	pg_assert_same(array(8, 9, 11), $both['contact_ids'], 'with the contact without a name');

	$only = pg_privacy_people_choice($people, array(), true);
	pg_assert_same(array(11), $only['contact_ids'], 'the records without a name alone');
	pg_assert_same(array(), $only['names'], 'and no person');
}

// Whose a record found by the address is: its own contact or account first,
// then the name it carries, and only then the tick of the address.
function test_privacy_row_is_meant()
{
	$people = _privacy_people_family();
	$keys = array_combine(array_column($people['people'], 'name'), array_keys($people['people']));
	$ayse = pg_privacy_people_choice($people, array($keys['Ayşe Yılmaz']), false);
	$with = pg_privacy_people_choice($people, array($keys['Ayşe Yılmaz']), true);
	$live = array('contacts' => array(5, 8, 9, 11), 'users' => array(3, 4));

	pg_assert_true(pg_privacy_row_is_meant(8, 0, '', $ayse, $live), 'her contact');
	pg_assert_true(pg_privacy_row_is_meant(0, 3, '', $ayse, $live), 'her account');
	pg_assert_false(pg_privacy_row_is_meant(5, 0, 'Ayşe Yılmaz', $with, $live), 'another contact, whatever the name');
	pg_assert_false(pg_privacy_row_is_meant(0, 4, '', $with, $live), 'another account');
	pg_assert_true(pg_privacy_row_is_meant(77, 0, 'ayşe yılmaz', $ayse, $live), 'a contact that is gone: by name');
	pg_assert_false(pg_privacy_row_is_meant(0, 0, 'Zeynep Yılmaz', $with, $live), 'another name, also with the address ticked');
	pg_assert_same(null, pg_privacy_row_is_meant(0, 0, '', $ayse, $live), 'no name: left out without its tick');
	pg_assert_true(pg_privacy_row_is_meant(0, 0, '', $with, $live), 'no name: with its tick');
}

function test_privacy_people_own()
{
	pg_assert_same(array('1'), pg_privacy_people_own(array('1', '2'), array('2', '3')), 'what somebody else has too is not their own');
}

function test_privacy_people_input()
{
	pg_assert_same(array('people' => null, 'address_only' => false), pg_privacy_people_input(array()), 'not sent');
	pg_assert_same(array('people' => null, 'address_only' => false), pg_privacy_people_input(array('people' => 'n1', 'address_only' => 'x')), 'no list, no tick');
	pg_assert_same(array('people' => array('n1'), 'address_only' => true), pg_privacy_people_input(array('people' => array('n1', array('n2')), 'address_only' => '1')), 'the ticks');
}

function test_privacy_address_left_counts_a_record_once()
{
	pg_assert_same(0, pg_privacy_address_left(null, array(), true), 'none');
	pg_privacy_address_left('orders', array(4, 5));
	pg_privacy_address_left('orders', array(5));
	pg_assert_same(3, pg_privacy_address_left('bookings', array(5)), 'two orders and a booking');
	pg_privacy_address_left(null, array(), true);
	pg_assert_same('', pg_privacy_address_left_text(0), 'nothing to say');
}
