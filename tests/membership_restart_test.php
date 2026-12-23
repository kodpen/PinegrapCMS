<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a save that starts an ended membership again: when it does, and
 * that the contact form and an approved Workspace change put the contact
 * back into the membership group.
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

// The change carries only the fields it writes: the ones it leaves alone are
// the contact's stored ones, and the group is joined once the date is stored.
function test_membership_restart_workspace_change_joins_after_the_write()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_write_contact(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);
	$write = strpos($body, 'UPDATE contacts SET');
	$join = strpos($body, 'pg_membership_restart_join((int) $record[\'id\'], $record, array_merge($record, $values))');

	pg_assert_true(($write !== false) && ($join !== false) && ($write < $join), 'the change puts the contact back into the group');

	$record = array('id' => 5, 'member_id' => 'M1', 'expiration_date' => '2026-12-11');

	pg_assert_same(true, pg_membership_restarted($record, array_merge($record, array('expiration_date' => '2027-12-11')), '2026-12-12'), 'only the date is proposed');
	pg_assert_same(true, pg_membership_restarted($record, array_merge($record, array('expiration_date' => '')), '2026-12-12'), 'an emptied date is a membership without an end');
	pg_assert_same(false, pg_membership_restarted($record, array_merge($record, array('first_name' => 'Ada')), '2026-12-12'), 'another field');
	pg_assert_same(false, pg_membership_restarted($record, array_merge($record, array('member_id' => '', 'expiration_date' => '2027-12-11')), '2026-12-12'), 'the member id is taken away');
}
