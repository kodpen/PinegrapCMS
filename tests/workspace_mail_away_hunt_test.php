<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in "I am away" (mail_away.php): a stand-in who is
 * away too passes the conversation on along the chain, a disabled account
 * is never a stand-in, and two saves at once keep one "Away" plan.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_mail_away_hunt_test_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_away.php');
	$start = (int) strpos($source, 'function ' . $name . '(');
	pg_assert_true($start > 0, $name . ' is there');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

function test_workspace_mail_away_hunt_chain_passes_an_away_stand_in()
{
	// Each person's usable stand-in today, 0 when they are not away or have none.
	$next = function ($map) {
		return function ($id) use ($map) {
			return (int) ($map[(int) $id] ?? 0);
		};
	};

	pg_assert_same(5, ws_mail_away_chain(5, $next(array())), 'not away: the person');
	pg_assert_same(8, ws_mail_away_chain(5, $next(array(5 => 8))), 'away: the stand-in');
	pg_assert_same(9, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 9))), 'a stand-in away too: their stand-in');
	pg_assert_same(8, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 5))), 'A and B stand in for each other, both away: no loop, the first stand-in');
	pg_assert_same(9, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 9, 9 => 8))), 'a loop further on stops where it closes');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => 5))), 'never their own stand-in');

	$long = array();

	for ($id = 1; $id < 100; $id++) {
		$long[$id] = $id + 1;
	}

	pg_assert_true(ws_mail_away_chain(1, $next($long)) <= 1 + WS_MAIL_AWAY_CHAIN, 'a long chain is cut');

	$body = workspace_mail_away_hunt_test_function('ws_mail_away_stand_in');
	pg_assert_contains('ws_mail_away_chain(', $body, 'a conversation given by hand, the API or a rule follows the chain');
}

function test_workspace_mail_away_hunt_stand_in_on_the_team()
{
	// A disabled account keeps its role, so ws_rights() still calls it a
	// member; only the team's list leaves it out.
	$body = workspace_mail_away_hunt_test_function('ws_mail_away_stand_in_next');
	pg_assert_contains('ws_is_team_member(', $body, 'a stand-in whose account was disabled is passed over');
	pg_assert_contains('ws_mail_can_answer(', $body, 'and one who may not answer there');
}

function test_workspace_mail_away_hunt_one_save_at_a_time()
{
	$body = workspace_mail_away_hunt_test_function('ws_mail_away_write');
	pg_assert_contains('GET_LOCK(', $body, 'two saves at once do not both make a plan');
	pg_assert_contains('RELEASE_LOCK(', $body, 'the lock is let go');
	pg_assert_true(strpos($body, 'GET_LOCK(') < (int) strpos($body, 'ws_mail_away_write_locked('), 'the kept range is read under the lock');
	pg_assert_contains('$old = ws_mail_away($user_id);', workspace_mail_away_hunt_test_function('ws_mail_away_write_locked'), 'read there');
}
