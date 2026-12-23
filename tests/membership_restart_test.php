<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a save that starts an ended membership again: when it does, and
 * that the contact form puts the contact back into the membership group.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_membership_restart_rule()
{
	$row = function ($member_id, $end) {
		return array('member_id' => $member_id, 'expiration_date' => $end);
	};
	$today = '2026-12-12';
	$ended = $row('M1', '2026-12-11');

	pg_assert_same(true, pg_membership_restarted($ended, $row('M1', '2027-12-11'), $today), 'a later date');
	pg_assert_same(true, pg_membership_restarted($ended, $row('M1', '2026-12-12'), $today), 'the last day counts');
	pg_assert_same(true, pg_membership_restarted($ended, $row('M1', '0000-00-00'), $today), 'without an end');
	pg_assert_same(false, pg_membership_restarted($ended, $row('M1', '2026-12-10'), $today), 'still ended');
	pg_assert_same(false, pg_membership_restarted($ended, $row(' ', '2027-12-11'), $today), 'the member id was taken away');
	pg_assert_same(false, pg_membership_restarted($row('M1', '2026-12-12'), $row('M1', '2027-12-11'), $today), 'it had not ended');
	pg_assert_same(false, pg_membership_restarted($row('M1', '0000-00-00'), $row('M1', '2027-12-11'), $today), 'it had no end');
	pg_assert_same(false, pg_membership_restarted($row('', '2026-12-11'), $row('M1', '2027-12-11'), $today), 'it was no member');
	pg_assert_same(false, pg_membership_restarted(array(), $row('M1', '2027-12-11'), $today), 'a new contact');
}

function test_membership_restart_contact_form_joins_after_the_ticks()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');
	$ticks = strpos($source, 'pg_contact_form_save_groups(');
	$join = strpos($source, 'pg_membership_restart_join(');

	pg_assert_true(($ticks !== false) && ($join !== false) && ($ticks < $join), 'the empty tick box does not take it out again');
}
