<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the contacts list (includes/fn/contact_list.php):
 * the advanced filters opening from the picked group, the duplicates view's
 * order for addresses that differ only in case, and the views a user role
 * may read through the list's source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

function test_contact_list_hunt_advanced_filters_open_from_the_picked_group()
{
	$state = array('advanced_filters' => false, 'contact_group' => '7', 'contact_groups' => array('3', '4'));

	$opened = pg_contact_list_advanced_toggle($state, 'true');
	pg_assert_true($opened['advanced_filters'] === true, 'turned on');
	pg_assert_false(isset($opened['contact_groups']), 'the boxes ticked last time are dropped, so the picked group is ticked again');

	$kept = pg_contact_list_advanced_toggle(array('advanced_filters' => true, 'contact_groups' => array('3')), 'true');
	pg_assert_same(array('3'), $kept['contact_groups'], 'already on: the ticked boxes stay');

	$closed = pg_contact_list_advanced_toggle(array('advanced_filters' => true, 'contact_groups' => array('3')), 'false');
	pg_assert_true($closed['advanced_filters'] === false, 'turned off');

	pg_assert_same($state, pg_contact_list_advanced_toggle($state, null), 'no toggle asked: nothing changes');
}

function test_contact_list_hunt_duplicates_order_ignores_case()
{
	$contacts = array(
		array('id' => 1, 'email_address' => 'bob@example.com', 'user_id' => ''),
		array('id' => 2, 'email_address' => 'Bob@Example.com', 'user_id' => '9'),
		array('id' => 3, 'email_address' => 'zoe@example.com', 'user_id' => ''),
	);

	pg_assert_same(array(2, 1, 3), array_column(pg_contact_list_duplicates_order($contacts), 'id'), 'the copy with a user account leads its address whatever its case');
}

function test_contact_list_hunt_user_role_may_not_read_duplicates()
{
	pg_assert_false(pg_contact_list_view_allowed(array('role' => 3), 'all_duplicate_contacts'), 'the duplicates view is not a user\'s');
	pg_assert_true(pg_contact_list_view_allowed(array('role' => 2), 'all_duplicate_contacts'), 'a manager may');
	pg_assert_true(pg_contact_list_view_allowed(array('role' => 3), 'default'), 'the default view');
	pg_assert_true(pg_contact_list_view_allowed(array('role' => 3), 'my_subscribers'), 'a view of the menu');
}
