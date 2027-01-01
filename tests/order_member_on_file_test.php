<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the member already on file that View Order names when a
 * membership went to another contact, and for what the question of a contact
 * merge says of member numbers: which one stays and which go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_member_on_file.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_member_id.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** A contact as a merge reads it. */
function pg_test_member_row($id, $member_id, $end = '0000-00-00', $email = 'info@firm.test', array $values = array())
{
	return $values + array('id' => (string) $id, 'email_address' => $email, 'first_name' => 'Deniz', 'last_name' => 'Öz', 'company' => '', 'user_id' => '',
		'mobile_phone' => '', 'business_phone' => '', 'home_phone' => '', 'business_country' => '', 'home_country' => '',
		'member_id' => $member_id, 'expiration_date' => $end, 'warning_expiration_date' => '0000-00-00');
}

function test_order_member_on_file_needs_the_name_and_a_number_of_its_own()
{
	$ids = function (array $contacts, $name = 'DENİZ  ÖZ') {
		return array_column(pg_order_member_on_file_pick($contacts, $name, 9, '7LI254I6KZ'), 'id');
	};

	pg_assert_same(array('1'), $ids(array(pg_test_member_row(1, 'M103'), pg_test_member_row(9, '7LI254I6KZ'))), 'capitals, spaces and the Turkish i are no difference');
	pg_assert_same(array('1'), $ids(array(pg_test_member_row(1, 'M103')), 'Öz Deniz'), 'nor the order of the names');
	pg_assert_same(array(), $ids(array(pg_test_member_row(1, 'M103')), 'Derya Öz'), 'another person of the address');
	pg_assert_same(array(), $ids(array(pg_test_member_row(1, 'M103')), ' '), 'an order without a name');
	pg_assert_same(array(), $ids(array(pg_test_member_row(1, ' '), pg_test_member_row(2, ''))), 'no member number');
	pg_assert_same(array(), $ids(array(pg_test_member_row(1, '7li254i6kz '))), 'the same number: renewed together');
	pg_assert_same(array(), $ids(array(pg_test_member_row(9, 'M103'))), 'the order\'s own contact');
	pg_assert_same(array('1', '2'), $ids(array(pg_test_member_row(1, 'M103'), pg_test_member_row(2, 'M104'))));
}

function test_order_member_on_file_asks_who_may_open_the_contact()
{
	$source = pg_test_function_source('pg_order_member_on_file');

	pg_assert_true(strpos($source, 'validate_contacts_access($user, true)') < strpos($source, 'db_item'), 'asked before anything is read');
	pg_assert_contains('pg_can_open_contact($user, $contact[\'id\'], true)', $source, 'each contact as its own screen asks');
}

// A counter sale writes no address on the order: its customer's own is compared.
function test_order_member_on_file_reads_the_address_of_a_counter_sale()
{
	pg_assert_same('info@firm.test', pg_order_member_on_file_address(' info@firm.test ', 'card@firm.test'), 'the address the order was placed with');
	pg_assert_same('card@firm.test', pg_order_member_on_file_address(null, 'card@firm.test '), 'a counter sale');
	pg_assert_same('card@firm.test', pg_order_member_on_file_address('', 'card@firm.test'));
	pg_assert_same('', pg_order_member_on_file_address('no address', ''), 'nothing to compare');
	pg_assert_contains('pg_order_member_on_file_address($order[\'billing_email_address\'] ?? \'\', $contact[\'email_address\'] ?? \'\')', pg_test_function_source('pg_order_member_on_file'), 'the notice asks it');
}

function test_contact_merge_member_id_outcome_is_what_the_merge_writes()
{
	$cases = array(
		'the merged one runs longer' => array(pg_test_member_row(1, 'M103', '2026-12-31'), array(pg_test_member_row(2, 'NEW', '2028-01-01')), 'M103', '2028-01-01', array('NEW')),
		'the kept one is newer and runs longer' => array(pg_test_member_row(2, 'NEW', '2028-01-01'), array(pg_test_member_row(1, 'M103', '2026-12-31')), 'M103', '2028-01-01', array('NEW')),
		'the kept one has the account' => array(pg_test_member_row(2, 'NEW', '2028-01-01', 'info@firm.test', array('user_id' => '7')), array(pg_test_member_row(1, 'M103', '2026-12-31')), 'M103', '2028-01-01', array('NEW')),
		'the site gave its number before the office' => array(pg_test_member_row(2, 'M103', '2028-01-01'), array(pg_test_member_row(1, 'SITE', '2026-12-31')), 'SITE', '2028-01-01', array('M103')),
		'a membership without an end' => array(pg_test_member_row(2, 'NEW', '2028-01-01'), array(pg_test_member_row(1, 'M103')), 'M103', '', array('NEW')),
		'the newer one has no end' => array(pg_test_member_row(1, 'M103', '2028-01-01'), array(pg_test_member_row(2, 'NEW')), 'M103', '', array('NEW')),
		'a tie' => array(pg_test_member_row(1, 'M103', '2028-01-01'), array(pg_test_member_row(2, 'NEW', '2028-01-01')), 'M103', '2028-01-01', array('NEW')),
		'the oldest has none' => array(pg_test_member_row(1, ' '), array(pg_test_member_row(3, 'B', '2027-01-01'), pg_test_member_row(2, 'A', '2026-01-01')), 'A', '2027-01-01', array('B')),
		'two of three have the same' => array(pg_test_member_row(3, 'm103', '2026-01-01'), array(pg_test_member_row(2, 'NEW', '2027-01-01'), pg_test_member_row(1, 'M103', '2025-01-01')), 'm103', '2027-01-01', array('NEW')),
		'the kept one has an older number of an earlier merge' => array(pg_test_member_row(7, 'M103', '2026-01-01', 'info@firm.test', array('number_from' => 3)), array(pg_test_member_row(5, 'NEW', '2027-01-01')), 'M103', '2027-01-01', array('NEW')),
	);

	foreach ($cases as $name => $case) {
		list($keep, $merged, $stays, $end, $goes) = $case;

		pg_assert_same(array('stays' => $stays, 'end' => $end, 'goes' => $goes), pg_contact_merge_member_id_outcome($keep, $merged), $name);
		pg_assert_same($stays, (pg_contact_merge_membership($keep, $merged) + $keep)['member_id'], $name . ': as decided');
	}

	pg_assert_contains('pg_contact_merge_membership($keep, $merged)', pg_test_function_source('pg_contact_merge_columns'), 'the merge writes by the same function');
	pg_assert_same(null, pg_contact_merge_member_id_outcome(pg_test_member_row(1, 'M103'), array(pg_test_member_row(2, ''))), 'only one has a number');
	pg_assert_same(null, pg_contact_merge_member_id_outcome(pg_test_member_row(1, 'M103'), array(pg_test_member_row(2, 'm103 '))), 'both have the same');
}

function test_contact_merge_member_id_groups_hold_two_numbers()
{
	$contacts = array(
		pg_test_member_row(1, 'M103'), pg_test_member_row(2, 'NEW', '2028-01-01', 'INFO@firm.test'), pg_test_member_row(3, ''),
		pg_test_member_row(4, 'M200', '0000-00-00', 'one@firm.test'), pg_test_member_row(5, '', '0000-00-00', 'one@firm.test'),
		pg_test_member_row(6, '300', '0000-00-00', 'same@firm.test'), pg_test_member_row(7, '300', '0000-00-00', 'same@firm.test'),
		pg_test_member_row(8, 'M400', '0000-00-00', ''), pg_test_member_row(9, 'M401', '0000-00-00', ''),
	);

	pg_assert_same(array(array(1, 2)), pg_contact_merge_member_id_groups($contacts, false));
	pg_assert_same(array(), pg_contact_merge_member_id_groups(array_slice($contacts, 2, 3), false));
	pg_assert_same('', pg_contact_merge_member_ids_text(array_slice($contacts, 2, 5)), 'nothing is said');
	pg_assert_same('', pg_contact_merge_member_ids_count_text(array_slice($contacts, 2)));

	$phone = array('mobile_phone' => '+1 212 555 0147');
	$contacts = array(pg_test_member_row(1, 'M103', '2026-12-31', 'a@firm.test', $phone), pg_test_member_row(2, 'NEW', '2028-01-01', 'b@firm.test', $phone));
	pg_assert_same(array(array(1, 2)), pg_contact_merge_member_id_groups($contacts, true), 'ticked contacts of one phone number');
	pg_assert_same(array(), pg_contact_merge_member_id_groups($contacts, false), 'which the Merge button leaves');
}
