<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group the checkout puts buyers into
 * (includes/fn/audience_doors.php): it is found by its stored id, so a
 * renamed group is still the one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_orders_contact_group_is_found_by_its_stored_id()
{
	pg_assert_same(7, pg_audience_orders_group_choice(7, true, 0), 'renamed: no group is named Orders any more');
	pg_assert_same(7, pg_audience_orders_group_choice(7, true, 3), 'another group took the name');
}

function test_orders_contact_group_without_a_stored_id_goes_by_the_name()
{
	pg_assert_same(3, pg_audience_orders_group_choice(0, false, 3), 'the group named Orders');
	pg_assert_same(0, pg_audience_orders_group_choice(0, false, 0), 'none: one is made');
}

function test_orders_contact_group_deleted_is_replaced_by_a_new_one()
{
	pg_assert_same(0, pg_audience_orders_group_choice(7, false, 0), 'deleted');
	pg_assert_same(0, pg_audience_orders_group_choice(7, false, 3), 'a second group of the name is not taken over');
}

// The three checkout files ask the one function and look nothing up themselves.
function test_orders_contact_group_has_one_door()
{
	foreach (array('express_order.php', 'billing_information.php', 'submit_order.php') as $file) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
		pg_assert_same(1, substr_count($source, 'pg_audience_door_join($contact_id, pg_audience_orders_group_id());'), $file);
		pg_assert_false(strpos($source, 'contact_groups') !== false, $file . ' reads no contact group itself');
	}
}
