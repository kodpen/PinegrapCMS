<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact's new phone number: which bookings and waiting requests of the
 * account take it (includes/fn/contact_details_moved.php), and who asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
}

function test_contact_details_moved_reads_only_a_number_that_was_replaced()
{
	$before = array('mobile_phone' => '0532 111 22 33', 'home_phone' => '0212 555 00 11', 'business_phone' => '');
	$is = function ($after) use ($before) {
		return pg_contact_phone_changes($before, $after + $before);
	};

	pg_assert_same(array(array('0532 111 22 33', '0555 999 88 77')), $is(array('mobile_phone' => ' 0555 999 88 77 ')), 'the new number of the same box');
	pg_assert_same(array(), $is(array('mobile_phone' => '+90 532 111 22 33')), 'the same number written another way');
	pg_assert_same(array(), $is(array('mobile_phone' => '')), 'a number taken out has no successor');
	pg_assert_same(array(), $is(array('mobile_phone' => 'none')), 'nor has one replaced by no number');
	pg_assert_same(array(), $is(array('business_phone' => '0555 999 88 77')), 'a number added replaces none');
	pg_assert_same(array(), $is(array('mobile_phone' => '0555 999 88 77', 'business_phone' => '0532 111 22 33')), 'a number still theirs in another box stays');
	pg_assert_same(array(), pg_contact_phone_changes(array(), $before), 'no contact before');
	pg_assert_same(array(), pg_contact_phone_changes($before, array()), 'a contact that is gone');
}

function test_contact_details_moved_gives_the_successor_of_the_same_number()
{
	$changes = array(array('0532 111 22 33', '0555 999 88 77'));

	pg_assert_same('0555 999 88 77', pg_phone_successor('+905321112233', $changes), 'however the booking has it');
	pg_assert_same('', pg_phone_successor('0533 111 22 33', $changes), 'a booking made with another number keeps it');
	pg_assert_same('', pg_phone_successor('', $changes), 'a booking without a number gets none');
}

function test_contact_details_moved_is_asked_where_a_person_changes_the_number()
{
	foreach (array(
		'includes/fn/member_profile.php' => 'pg_contact_details_moved($contact_id, $before);',
		'edit_contact.php' => 'pg_contact_details_moved((int) $contact_id, $audit_before);',
		'includes/fn/contact_list_edit.php' => 'pg_contact_details_moved($contact_id, $audit_before);',
		'includes/api/resources/customers.php' => 'pg_contact_details_moved($id, $audit_before);',
		'includes/workspace/changes.php' => "pg_contact_details_moved((int) \$record['id'], \$left_before[(int) \$record['id']] ?? array());",
	) as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, $call) !== false, $file);
	}
}
