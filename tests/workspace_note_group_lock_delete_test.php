<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for deleting a locked note group behind the closed notes lock
 * (includes/workspace/note_groups.php, actions.php, assets/js/
 * workspace_note_groups.js): the group's notes come out from behind the
 * lock with it, so the delete is refused with code note_locked until the
 * person's PIN is sent with it, and the group menu asks for the PIN.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_groups.php');

/**
 * A function's source, up to its closing brace.
 *
 * @param string $file relative to pinegrap/
 * @param string $name
 * @return string
 */
function workspace_note_group_lock_delete_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start + 3);
}

// Only a locked group, while the person has a PIN and the lock is closed
// for the list, needs the PIN.
function test_workspace_note_group_lock_delete_needs_pin()
{
	pg_assert_true(function_exists('ws_note_group_delete_needs_pin'), 'the decision is a function');

	$locked = array('id' => 4, 'user_id' => 7, 'locked' => '1');
	$open = array('id' => 5, 'user_id' => 7, 'locked' => '0');

	pg_assert_true(ws_note_group_delete_needs_pin($locked, true, false), 'locked, PIN set, lock closed');
	pg_assert_false(ws_note_group_delete_needs_pin($locked, true, true), 'the lock is open for the list');
	pg_assert_false(ws_note_group_delete_needs_pin($locked, false, false), 'no PIN set: nothing is behind a lock');
	pg_assert_false(ws_note_group_delete_needs_pin($open, true, false), 'a group not locked');
	pg_assert_false(ws_note_group_delete_needs_pin(null, true, false), 'no group');
}

// The refusal comes before any write, the notes let out or the shares
// taken back.
function test_workspace_note_group_lock_delete_refuses_before_writing()
{
	$body = workspace_note_group_lock_delete_body('includes/workspace/note_groups.php', 'ws_note_group_delete');
	$gate = strpos($body, 'ws_note_group_delete_needs_pin(');

	pg_assert_true($gate !== false, 'the delete asks whether the PIN is needed');
	pg_assert_contains("ws_note_lock_refusal('note_locked'", $body, 'answering code note_locked');
	pg_assert_contains('ws_note_lock_verify($me, $pin)', $body, 'a PIN sent with it is checked');

	foreach (array('ws_note_lock_group_follows(', 'ws_note_group_shares_forget(', 'db(') as $after) {
		$at = strpos($body, $after);

		pg_assert_true(($at !== false) && ($gate < $at), $after . ' comes after the gate');
	}
}

// The panel action sends the PIN on and answers the refusal's code.
function test_workspace_note_group_lock_delete_action_answers_the_code()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($source, "case 'ws_note_group_delete':");

	pg_assert_true($start !== false, 'the action is found');

	$case = substr($source, $start, strpos($source, 'case ', $start + 10) - $start);

	pg_assert_contains("\$request['pin']", $case, 'the PIN is sent on');
	pg_assert_contains("'code' => (string) (\$result['code'] ?? '')", $case, 'the code is answered');
}

// The group menu's Delete asks for the PIN on note_locked and sends the
// delete again with it.
function test_workspace_note_group_lock_delete_screen_asks_the_pin()
{
	$groups = workspace_note_group_lock_delete_body('assets/js/workspace_note_groups.js', 'deleteGroup');
	$lock = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_lock.js');

	pg_assert_contains("error.code === 'note_locked'", $groups, 'the refusal is told apart');
	pg_assert_contains('PGWsNoteLock.withPin(', $groups, 'the PIN is asked');
	pg_assert_contains("kit.api('ws_note_group_delete', { group_id: group.id, pin: pin })", $groups, 'and sent again with the delete');
	pg_assert_contains('withPin: withPin,', $lock, 'the lock script hands the dialog over');
	pg_assert_contains("'nlock_delete_ask'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/note_lock_screen.php'), 'its text is in the screen\'s texts');
}
