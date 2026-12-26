<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that what Edit Contact reads for a list takes as many queries for
 * many rows as for a few, and answers as the one-record function does: the
 * contact's own right and the group ticks (validate_contact_group_access()),
 * the folders of the forms in the journey (pg_folder_edit_access()), the
 * bookings' people (pg_booking_agenda_contact_id()) and whether an account
 * has panel work (waf_user_id_is_staff()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The helper's answers for $many of each; null when it cannot run here.
function edit_contact_reads($many)
{
	static $runs = array();

	if (!array_key_exists($many, $runs)) {
		$runs[$many] = null;

		if (function_exists('exec') && defined('PHP_BINARY') && (PHP_BINARY !== '')) {
			$lines = array();
			@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/edit_contact_reads_run.php') . ' ' . (int) $many . ' 2>&1', $lines);
			$answer = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answer), 'the helper answers: ' . substr(implode("\n", $lines), 0, 600));
			$runs[$many] = (is_array($answer) && !isset($answer['skipped'])) ? $answer : null;
		}
	}

	return $runs[$many];
}

// Each part of the answers for a few and for many, or nothing without SQLite.
function edit_contact_reads_part($part)
{
	$few = edit_contact_reads(8);
	$many = edit_contact_reads(45);

	if (($few === null) || ($many === null)) {
		pg_assert_true(true, 'SQLite is not here');

		return array();
	}

	return array($few[$part], $many[$part]);
}

function test_edit_contact_reads_groups_once()
{
	$runs = edit_contact_reads_part('groups');

	foreach ($runs as $run) {
		foreach ($run as $role => $groups) {
			pg_assert_same($groups['rule'], $groups['list'], 'role ' . $role . ' sees the groups the rule opens');
			pg_assert_same($groups['rule_states'], $groups['states'], 'role ' . $role . ': the same ticks');
		}

		pg_assert_true(count($run[3]['list']) < count($run[2]['list']), 'a user sees only the groups given');
	}

	foreach ($runs ? array(0 => 3, 2 => 3, 3 => 4) : array() as $role => $queries) {
		pg_assert_same(array($queries, $queries), array($runs[0][$role]['queries'], $runs[1][$role]['queries']), 'role ' . $role . ': no query a group');
	}
}

function test_edit_contact_reads_contact_right_once()
{
	foreach (edit_contact_reads_part('contact') as $run) {
		pg_assert_same(array_column($run, 'rule'), array_column($run, 'list'), 'a contact opens through a group given to the user, and only so');
		pg_assert_same(array(true, true, false, false), array_slice(array_column($run, 'list'), 0, 4), 'user 5');
		pg_assert_true(max(array_column($run, 'queries')) === 1, 'no query a group');
	}
}

function test_edit_contact_reads_folders_once()
{
	foreach (edit_contact_reads_part('folders') as $run) {
		foreach ($run as $user_id => $folders) {
			pg_assert_same($folders['rule'], $folders['list'], 'account ' . $user_id . ' edits the folders the rule opens');
			pg_assert_true($folders['queries'] <= 2, 'two reads for every folder');
		}

		pg_assert_true(in_array(true, $run[5]['list'], true) && in_array(false, $run[5]['list'], true), 'some folders open, some closed');
		pg_assert_false(in_array(true, $run[7]['list'], true), 'no rights, no folder');
	}
}

function test_edit_contact_reads_booking_people_once()
{
	$runs = edit_contact_reads_part('bookings');

	foreach ($runs as $run) {
		pg_assert_same($run['rule'], $run['list'], 'each booking has the person the agenda finds');
		pg_assert_true(count(array_unique($run['list'])) > 3, 'several people and none');
	}

	if ($runs) {
		pg_assert_same($runs[0]['queries'], $runs[1]['queries'], 'no query a booking');
	}
}

function test_edit_contact_reads_accounts_once()
{
	foreach (edit_contact_reads_part('accounts') as $run) {
		foreach ($run as $kind => $accounts) {
			pg_assert_same($accounts['rule_ids'], $accounts['ids'], $kind . ': every account');
			pg_assert_same($accounts['rule'], $accounts['staff'], $kind . ': staff as the firewall says');
			pg_assert_same(!in_array($kind, array('member', 'viewer'), true), $accounts['staff'], $kind);
			pg_assert_same(1, $accounts['queries'], $kind . ': one query');
		}
	}
}

// The cards are handed the accounts the screen read.
function test_edit_contact_reads_accounts_are_handed_on()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');

	pg_assert_same(1, substr_count($screen, 'pg_lead_journey_contact_accounts('), 'read once');
	pg_assert_contains('pg_lead_journey_contact_card($id, $user, $contact_accounts)', $screen);
	pg_assert_contains('pg_lead_score_contact_card($id, $contact_accounts)', $screen);
	pg_assert_contains("\$contact_accounts['user_ids'])", $screen);
}
