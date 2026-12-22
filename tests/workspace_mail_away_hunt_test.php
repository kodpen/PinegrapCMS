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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_mail_away_hunt_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_away.php');
	$start = (int) strpos($source, 'function ' . $name . '(');
	pg_assert_true($start > 0, $name . ' is there');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

function test_workspace_mail_away_hunt_chain_passes_an_away_stand_in()
{
	// One step for each person: 0 when they are not away (they hold it),
	// their usable stand-in when away, -1 when away with nobody usable.
	$next = function ($map) {
		return function ($id) use ($map) {
			return (int) ($map[(int) $id] ?? 0);
		};
	};

	pg_assert_same(5, ws_mail_away_chain(5, $next(array())), 'not away: the person');
	pg_assert_same(8, ws_mail_away_chain(5, $next(array(5 => 8))), 'A away, B present: B');
	pg_assert_same(9, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 9))), 'A away, B away, C present: C');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => 8, 8 => -1))), 'A away, B away, C disabled: nobody reached, A keeps it');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => -1))), 'A away, stand-in disabled or none: A');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 5))), 'A and B stand in for each other, both away: nobody reached, A');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => 8, 8 => 9, 9 => 8))), 'a loop further on: nobody reached, A');
	pg_assert_same(5, ws_mail_away_chain(5, $next(array(5 => 5))), 'never their own stand-in');

	$long = array();

	for ($id = 1; $id < 100; $id++) {
		$long[$id] = $id + 1;
	}

	pg_assert_same(1, ws_mail_away_chain(1, $next($long)), 'a chain cut before anybody present: the person it was given to');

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

function test_workspace_mail_away_hunt_lock_is_per_site()
{
	// GET_LOCK names belong to the whole database server: without the
	// database in the name, user 1 of two sites on one server would wait on
	// each other and then save without the lock.
	$body = workspace_mail_away_hunt_test_function('ws_mail_away_write');
	pg_assert_contains("\$lock = \"CONCAT('pg_ws_mail_away_', MD5(CONCAT(DATABASE(), ':', \" . \$user_id . \")))\";", $body, 'the database is part of the name');
	pg_assert_contains('GET_LOCK(" . $lock . ", 5)', $body, 'taken by that name');
	pg_assert_contains('RELEASE_LOCK(" . $lock . ")', $body, 'and let go by the same name');
}

function test_workspace_mail_away_hunt_no_server_wide_lock_names()
{
	// Every named lock under includes/ carries the database, so two sites on
	// one MySQL server never share one.
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));
	foreach ($files as $file) {
		if (substr((string) $file, -4) !== '.php') {
			continue;
		}
		foreach (explode("\n", (string) file_get_contents((string) $file)) as $number => $line) {
			if (preg_match('/(GET|RELEASE)_LOCK\([\'"]pg_/', $line)) {
				$found[] = substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1) . ':' . ($number + 1);
			}
		}
	}
	pg_assert_same(array(), $found, 'a lock name without the database');
}
