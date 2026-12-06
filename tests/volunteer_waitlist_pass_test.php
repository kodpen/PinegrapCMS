<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where the volunteer waitlist pass runs
 * (includes/fn/volunteer_signup.php, includes/fn/volunteer_messages.php):
 * which roles of a shift have a free place and someone waiting, the pass
 * at Sign up before a newcomer, after a volunteer's own place is given up,
 * and in the general job.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_messages.php');

function _volunteer_waitlist_pass_test_row($id, $role, $state, $swap = 0)
{
	return array('id' => $id, 'volunteer_id' => $id, 'role' => $role, 'state' => $state, 'offered_at' => 0, 'swap_from' => $swap);
}

function test_volunteer_waitlist_roles_free_place_and_someone_waiting()
{
	$shift = array('id' => 7, 'start' => '2026-12-10 09:00:00', 'end' => '2026-12-10 13:00:00', 'roles' => array('r1' => 1, 'r2' => 2, 'r3' => 1));
	$now = '2026-12-09 09:00:00';
	$rows = array(
		_volunteer_waitlist_pass_test_row(1, 'r1', 'signed'),
		_volunteer_waitlist_pass_test_row(2, 'r1', 'waiting'),
		_volunteer_waitlist_pass_test_row(3, 'r2', 'signed'),
		_volunteer_waitlist_pass_test_row(4, 'r2', 'waiting'),
		_volunteer_waitlist_pass_test_row(5, 'r3', 'cancelled'),
	);

	pg_assert_same(array('r2'), pg_volunteer_waitlist_roles($shift, $rows, $now), 'only a role with a free place and a waiting row');
	pg_assert_same(array(), pg_volunteer_waitlist_roles($shift, array(_volunteer_waitlist_pass_test_row(4, 'r2', 'waiting', 9)), $now), 'a swap waiting for a coordinator is no waitlist place');
	pg_assert_same(array(), pg_volunteer_waitlist_roles($shift, $rows, '2026-12-10 09:00:00'), 'nothing once the shift started');
	pg_assert_same(array(), pg_volunteer_waitlist_roles($shift, array(_volunteer_waitlist_pass_test_row(6, 'gone', 'waiting')), $now), 'a role the shift no longer has');
	pg_assert_same(array('r1', 'r2'), pg_volunteer_waitlist_roles($shift, array(_volunteer_waitlist_pass_test_row(2, 'r1', 'waiting'), _volunteer_waitlist_pass_test_row(4, 'r2', 'waiting')), $now), 'in the shift\'s order of roles');
	pg_assert_same(array(), pg_volunteer_waitlist_roles($shift, array(), $now), 'nobody waiting');
}

function test_volunteer_waitlist_pass_runs_before_a_newcomer_signs_up()
{
	$source = pg_test_function_source('pg_volunteer_self_act');

	pg_assert_contains('pg_volunteer_waitlist_roles($shift, $shift[\'signups\'], $now)', $source, 'Sign up looks for a waiting volunteer first');
	pg_assert_true(strpos($source, 'pg_volunteer_waitlist_write(') < strpos($source, 'pg_volunteer_shift_choices('), 'the pass runs before the newcomer\'s choices are read');
	pg_assert_true(strpos($source, '$signed = ($state') === false, 'places moved up by the pass are still announced');
}

function test_volunteer_waitlist_pass_runs_after_an_own_place_is_given_up()
{
	$source = pg_test_function_source('pg_volunteer_self_act');

	pg_assert_contains('pg_volunteer_waitlist_own(', $source, 'Cancel and a finished swap run the pass for the roles the volunteer waits on');
	pg_assert_true(strpos($source, 'RELEASE_LOCK') < strpos($source, 'pg_volunteer_waitlist_own('), 'after the shift\'s lock is released: each other shift takes its own');
	pg_assert_contains('pg_volunteer_waitlist_own(', pg_test_function_source('pg_volunteer_swap_decide'), 'an approved swap frees the offering volunteer too');
	pg_assert_contains("state = 'waiting' AND volunteer_signups.swap_from = 0", pg_test_function_source('pg_volunteer_waitlist_own'), 'only real waitlist rows');
	pg_assert_contains('GET_LOCK', pg_test_function_source('pg_volunteer_waitlist_shift'), 'each shift under its lock');
}

function test_volunteer_waitlist_pass_runs_in_the_job()
{
	pg_assert_contains('pg_volunteer_waitlist_run($now)', pg_test_function_source('pg_volunteer_job_run'), 'the general job runs the pass');
	pg_assert_true(strpos(pg_test_function_source('pg_volunteer_waitlist_run'), 'pg_volunteer_send_hour(') === false, 'a place is moved at any hour: only an e-mail goes');
	pg_assert_contains('PG_VOLUNTEER_PASS_ROWS', pg_test_function_source('pg_volunteer_waitlist_run'), 'at most the pass rows, nearest first');
}
