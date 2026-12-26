<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data tables of an account that is deleted: each is handed
 * over or deleted by the person who deletes, at every door.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_tables_left.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_takeover.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');

// 5 is private, 6 shared with a person and a channel, 7 on a page.
function user_tables_left_test_tables()
{
	$row = function ($name, $more = array()) {
		return $more + array('user_id' => 9, 'name' => $name, 'row_count' => 3, 'updated_at' => 0, 'site_view' => 0);
	};

	return pg_user_tables_shape(
		array(5 => $row('Ideas'), 6 => $row('Prices'), 7 => $row('Hours', array('site_view' => 3))),
		array(
			array('table_id' => 6, 'target_type' => 'user', 'channel' => null),
			array('table_id' => 6, 'target_type' => 'channel', 'channel' => 'sales'),
			array('table_id' => 99, 'target_type' => 'user', 'channel' => null),
		),
		array(7 => array('contact'))
	);
}

function test_user_tables_left_says_what_goes_with_each()
{
	$tables = user_tables_left_test_tables();

	pg_assert_same(array(5, 6, 7), array_keys($tables), 'a share of another table adds none');
	pg_assert_same('', pg_user_tables_reach_text($tables[5]));
	pg_assert_same('Shared with 1 person · Shared in #sales', pg_user_tables_reach_text($tables[6]));
	pg_assert_same('Shown on the site: contact', pg_user_tables_reach_text($tables[7]));
	pg_assert_same('Open on the site', pg_user_tables_reach_text(array('pages' => array()) + $tables[7]));
	pg_assert_same(array(false, true, true), array_values(array_map('pg_user_tables_reaches', $tables)));
}

function test_user_tables_left_every_table_has_its_answer()
{
	$tables = user_tables_left_test_tables();
	$takers = array(2 => 'Mert');
	$answer = pg_user_tables_answer($tables, $takers, null, 0, null);

	pg_assert_same(array(array(5, 6, 7), false), array($answer['missing'], $answer['ok']), 'nothing is chosen at first');

	$answer = pg_user_tables_answer($tables, $takers, array(5 => 'delete', 6 => 'hand_over', 7 => 'keep'), 2, null);
	pg_assert_same(array(array(7), false), array($answer['missing'], $answer['ok']), 'an unknown word is no answer');
	pg_assert_same('Choose for each table whether it is handed over or deleted: Hours.', pg_user_tables_refusal($answer, $tables));

	$given = array(5 => 'delete', 6 => 'hand_over', 7 => 'delete', 88 => 'delete');
	$answer = pg_user_tables_answer($tables, $takers, $given, 2, null);
	pg_assert_same(array(array(7), array(5, 7), false), array($answer['unsure'], $answer['delete'], $answer['ok']), 'one the site shows needs its tick, another\'s table is not touched');
	pg_assert_same('Others use these tables too. Confirm that they are deleted: Hours.', pg_user_tables_refusal($answer, $tables));

	foreach (array(0, 9, 'x', array(2)) as $to) {
		$answer = pg_user_tables_answer($tables, $takers, $given, $to, array(7 => '1'));
		pg_assert_same(array(0, true, false), array($answer['to'], $answer['no_taker'], $answer['ok']), 'nobody who may get them');
	}

	pg_assert_true(pg_user_tables_refusal($answer, $tables) !== '');

	$answer = pg_user_tables_answer($tables, $takers, $given, '2', array(7 => '1'));
	pg_assert_same(array(2, array(6), true), array($answer['to'], $answer['hand_over'], $answer['ok']));

	$answer = pg_user_tables_answer($tables, $takers, array(5 => 'delete', 6 => 'delete', 7 => 'delete'), 0, array(6 => '1', 7 => '1'));
	pg_assert_same(array(false, true), array($answer['no_taker'], $answer['ok']), 'no new owner is asked for when none is handed over');
	pg_assert_true(pg_user_tables_answer(array(), array(), null, 0, null)['ok'], 'an account without tables');
}

function test_user_tables_left_who_may_get_one()
{
	$team = array();

	foreach (array(1 => 0, 2 => 1, 3 => 2, 4 => 3, 9 => 1) as $id => $role) {
		$team[] = array('id' => $id, 'role' => $role, 'name' => 'P' . $id);
	}

	pg_assert_same(array(1, 2, 3), array_keys(pg_user_tables_takers_of($team, array('9'))), 'Manager and above, nobody who is being deleted');
	pg_assert_contains('ws_team_members()', pg_test_function_source('pg_user_tables_takers'), 'who is on the team now');
}

function test_user_tables_left_fields_choose_nothing_at_first()
{
	$tables = user_tables_left_test_tables();
	$html = pg_user_tables_fields($tables, array(2 => '<Mert>'));

	pg_assert_false(strpos($html, ' selected'), 'no new owner');
	pg_assert_false(strpos($html, ' checked'), 'no answer');
	pg_assert_same(6, substr_count($html, ' required>'), 'each has to have one');
	pg_assert_same(2, substr_count($html, 'name="tables_sure['), 'a tick only where others lose something');
	pg_assert_contains('&lt;Mert&gt;', $html);

	$html = pg_user_tables_fields($tables, array(2 => 'Mert'), array('tables' => array(5 => 'hand_over', 7 => 'delete'), 'tables_sure' => array(7 => '1'), 'tables_to' => '2'), array(9 => 'vera'), false);
	pg_assert_same(3, substr_count($html, ' checked'), 'drawn again as sent');
	pg_assert_same(1, substr_count($html, ' selected'));
	pg_assert_same(3, substr_count($html, 'vera'), 'whose it is, with several people');
	pg_assert_false(strpos($html, ' required>'), 'on the Data screen one may wait');
}

function test_user_tables_left_api_takes_the_same_answer()
{
	pg_assert_same(array(5 => 'hand_over', 6 => 'hand_over', 7 => 'delete'), api_user_tables_given(array('tables_hand_over' => '5, 6', 'tables_delete' => array(7))), 'an address and a body');
	pg_assert_same(array(6 => 'delete'), api_user_tables_given(array('tables_hand_over' => array(5), 'tables_delete' => array(5, 6))), 'named in both: no answer');
	pg_assert_same(array(), api_user_tables_given(array()));

	$tables = user_tables_left_test_tables();
	$errors = api_user_tables_errors(pg_user_tables_answer($tables, array(), null, 0, null), $tables, 'tables_hand_over');
	pg_assert_same(array('5: Ideas', '6: Prices (Shared with 1 person · Shared in #sales)', '7: Hours (Shown on the site: contact)'), array_column($errors, 'message'), 'every table by name');
	pg_assert_same(array_keys(api_user_table_schema()), array_keys(api_user_tables_out($tables)[0]));
}

// The three doors: asked before anything of the deletion runs, handed over
// while the owner is still there, deleted once the account is gone.
function test_user_tables_left_at_every_door()
{
	foreach (array('edit_user.php' => 'pg_user_tables_answered(', 'delete_users.php' => 'pg_user_tables_answered(', 'includes/api/resources/users.php' => 'pg_user_tables_refusal(') as $door => $asked) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $door);
		$places = array_map(function ($part) use ($code) {
			return strpos($code, $part);
		}, array($asked, 'pg_user_cancel_subscriptions(', 'pg_user_tables_hand_over(', 'pg_user_delete(', 'pg_user_tables_delete('));
		$sorted = $places;
		sort($sorted);

		pg_assert_false(in_array(false, $places, true), $door);
		pg_assert_same($sorted, $places, $door);
	}

	// An account that has anything, a table too, is not one never used: the
	// delete of submitted forms leaves it.
	pg_assert_contains('array_filter(pg_user_left_behind($user_id))', pg_test_function_source('pg_submitted_form_unused_accounts'));
	pg_assert_same('Tables whose new owner is asked for next: 2.', pg_user_left_behind_text(array('tables' => 2)));
	pg_assert_same('What is left behind: open tasks given to the account: 1. Notes nobody else can open are deleted for good: 3. Tables whose new owner is asked for next: 2.', pg_user_left_behind_text(array('tables' => 2, 'tasks' => 1, 'notes' => 3)));
}

// One write decides a hand-over: of two people at once one gets the table.
function test_user_tables_left_one_write_decides()
{
	$code = pg_test_function_source('ws_wtables_take');

	pg_assert_contains('ws_wtable_own_sql((int) $table[\'user_id\']) . " AND deleted_at = 0"', $code, 'still the old owner\'s');
	pg_assert_contains('mysqli_affected_rows(db::$con) !== 1', $code);
	pg_assert_contains('(int) $to !== (int) $by', $code, 'nobody is told of what they did');
	pg_assert_contains('ws_wtable_own_sql($table[\'user_id\'])', pg_test_function_source('pg_user_tables_delete'), 'one handed over meanwhile is not deleted');
	pg_assert_same('Table “Ideas” is yours now.', ws_wtables_take_text(array('Ideas')));
	pg_assert_same('These tables are yours now: “Ideas”, “Prices”', ws_wtables_take_text(array('Ideas', 'Prices')));
}

// Tables left by earlier deletions: listed for a Manager and above, opened to
// nobody, never deleted by a job.
function test_user_tables_left_of_earlier_deletions()
{
	$where = pg_user_tables_gone_where();

	pg_assert_contains('NOT EXISTS (SELECT 1 FROM user u WHERE u.user_id = ws_wtables.user_id)', $where);
	pg_assert_false(strpos($where, "user_id = '0'"), 'whoever had it');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	$action = substr($screen, strpos($screen, "case 'tables_left':"), 700);
	pg_assert_true(strpos($action, "(int) \$viewer['role'] > 2") < strpos($action, 'pg_user_tables_gone_answer('), 'the role is asked first');
	pg_assert_contains("\$left_view = ((int) \$viewer['role'] <= 2)", $screen);
	pg_assert_true(in_array('tables_left', ws_wtable_actions_without_workspace(), true), 'with the Workspace off too');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'), 'pg_user_tables_'), 'no job');
}

function test_user_tables_left_done_text()
{
	pg_assert_same('Tables handed over to Mert: 2. Tables deleted: 1.', pg_user_tables_done_text(2, 1, 'Mert'));
	pg_assert_same('', pg_user_tables_done_text(0, 0, ''));
}
