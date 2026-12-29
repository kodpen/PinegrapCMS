<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A booking one person makes for another: whose it is when the personal data
 * of the one who made it is exported or erased (booking_phone_person.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');

function test_booking_of_another_person_needs_their_name_and_address()
{
	$contacts = array(array('first_name' => 'Selin', 'last_name' => 'Aras'));
	$emails = array('Selin@example.com', 'selin@münchen.example');
	$other = function ($name, $email) use ($contacts, $emails) {
		return pg_booking_is_anothers(array('name' => $name, 'email' => $email), $contacts, $emails);
	};

	pg_assert_true($other('Nermin Aras', 'nermin@example.com'), 'the mother');
	pg_assert_false($other('Nermin Aras', 'selin@EXAMPLE.com'), 'her name, the address of the one who booked');
	pg_assert_false($other('Nermin Aras', 'selin@xn--mnchen-3ya.example'), 'the same domain in its other spelling');
	pg_assert_false($other('Nermin Aras', ''), 'no address of her own');
	pg_assert_false($other('SELİN ARAS', 'work@example.com'), 'another address of the same person');
	pg_assert_false($other('Aras Selin', 'work@example.com'), 'the last name first');
	pg_assert_false($other('Selin Kaya', 'work@example.com'), 'a last name changes');
	pg_assert_false($other('S. Aras', 'work@example.com'), 'an initial');
	pg_assert_false($other('', 'work@example.com'), 'no name');
}

function test_booking_of_another_person_is_told_from_every_contact()
{
	$booking = array('name' => 'Nermin Aras', 'email' => 'nermin@example.com');

	pg_assert_false(pg_booking_is_anothers($booking, array(), array()), 'nobody to tell it from');
	pg_assert_false(pg_booking_is_anothers($booking, array(array('first_name' => '', 'last_name' => '')), array()), 'a contact without a name');
	pg_assert_false(pg_booking_is_anothers($booking, array(array('first_name' => 'Selin', 'last_name' => 'Aras'), array('first_name' => 'Nermin', 'last_name' => 'Aras')), array()), 'one of the contacts');
}

// A parent's account books for each child with the parent's address: once
// staff said who is meant, the name on the booking says whose it is.
function test_booking_of_a_child_is_the_childs_by_its_name()
{
	$people = pg_privacy_people(array(
		array('id' => 4, 'first_name' => 'Selin', 'last_name' => 'Aras'),
		array('id' => 5, 'first_name' => 'Deniz', 'last_name' => 'Aras'),
	), array(array('user_id' => 7, 'user_username' => 'selin', 'user_contact' => 4), array('user_id' => 8, 'user_username' => 'shop', 'user_contact' => 0)), array());
	$keys = array_combine(array_column($people['people'], 'name'), array_keys($people['people']));
	$found = array('people' => $people, 'meant' => pg_privacy_people_choice($people, array($keys['Selin Aras']), false));
	$others = pg_privacy_people_other_names($found);
	$contacts = array(array('first_name' => 'Selin', 'last_name' => 'Aras'));
	$is = function ($name) use ($contacts, $others) {
		return pg_booking_is_anothers(array('name' => $name, 'email' => 'selin@example.com'), $contacts, array('selin@example.com'), $others);
	};

	pg_assert_same(array('deniz aras'), $others, 'a username is no name');
	pg_assert_true($is('Deniz  ARAS'), 'the child, listed and not ticked');
	pg_assert_false($is('Selin Aras'), 'the parent');
	pg_assert_false($is('D. Aras'), 'nobody on the list');
	pg_assert_same(array(), pg_privacy_people_other_names(array('contacts' => array())), 'nobody to choose from');
	pg_assert_true(!empty(pg_privacy_address_owners()['bookings']['name_first']), 'found by the address, the name goes before the account');
}

// The account alone no longer leads to such a booking; the address does.
function test_booking_of_another_person_is_left_out_of_the_accounts_bookings()
{
	$find = pg_privacy_erase_tables()['bookings']['find'];
	$scope = array('user_ids' => array(7), 'emails' => array('selin@example.com'), 'booking_ids' => array());

	pg_assert_same(false, strpos(pg_privacy_erase_where($find, $scope, 'bookings'), 'NOT'));

	$where = pg_privacy_erase_where($find, $scope + array('other_booking_ids' => array(31, 32)), 'bookings');

	pg_assert_contains('NOT (`id` IN', $where);
	pg_assert_contains('32', $where);
	pg_assert_contains('selin@example.com', $where);
	pg_assert_contains("\$erase_scope['other_booking_ids']", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'));
}

// It keeps its slot, its name and its link, and lets go of the account.
function test_booking_of_another_person_only_loses_the_account()
{
	$entry = pg_privacy_erase_tables()['other_bookings'];

	pg_assert_same('bookings', $entry['table']);
	pg_assert_same(array('id' => 'other_booking_ids'), $entry['find']);
	pg_assert_same(array('user_id' => 0), $entry['fields']);
	pg_assert_same(array('identity', 'contact'), $entry['categories'], 'the notes stay, so the screen does not name them');
	pg_assert_true(isset(pg_privacy_erase_labels()['other_bookings']));

	// It is no record kept of the person, so the answer does not name it.
	$lists = pg_privacy_request_gather_lists('erase', array('tables' => array('other_bookings' => array('action' => 'anonymise', 'rows' => 1))));
	pg_assert_same(array(), array_merge($lists['kept'], $lists['deleted'], $lists['shared'], $lists['answered']));
}
