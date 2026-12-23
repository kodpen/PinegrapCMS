<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a person finds on their first morning back after weeks
 * away: banners held for a leave that was shortened, requests settled
 * meanwhile, meetings that are over, tasks a colleague finished or moved,
 * and a second notice about a task whose first one was never read
 * (includes/workspace/notify.php, approvals.php, tasks.php, reminders.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// The start of a run in a process of its own: the database's answers are
// functions the run sets, and what it writes is kept in $writes.
function workspace_back_from_leave_stubs()
{
	return <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$writes = array(); $settled = array(); $deleted = array(); $notified = array(); $affected = 1;
class db { public static $con = null; }
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), (array) $text['vars'] + array('', ''), $text['string']) : $text; }
function db($sql) { global $writes; $writes[] = preg_replace('/\s+/', ' ', trim($sql)); return true; }
PHP;
}

// The body of a function in a file of the software, with its spaces folded.
function workspace_back_from_leave_source($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, "\nfunction " . $function . '(');

	return ($start === false) ? '' : (string) preg_replace('/\s+/', ' ', substr($source, $start, strpos($source, "\n}\n", $start) - $start));
}

// A leave entered for three weeks and shortened to one: the banners held for
// its old end are asked again now and then, each person once, and a send
// that waits for its retry keeps its wait.
function test_workspace_back_from_leave_held_banners_follow_a_shortened_leave()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
$mark = 0; $asked = array();
function pg_schema_has($table, $column = "") { return true; }
function db_value($sql) { global $mark; return (strpos($sql, "cron_runs") !== false) ? $mark : 0; }
function db_values($sql) { global $asked; $asked[] = preg_replace("/\s+/", " ", $sql); return array(75, 80); }
require $pg_dir . "/includes/fn/quiet_hours.php";
require $pg_dir . "/includes/workspace/notify.php";
$out = array();
$requeued = array();
$requeue = function ($user_id) use (&$requeued) { $requeued[] = $user_id; };
$now = 1800000000;
$out["first"] = ws_push_held_look($now, $requeue);
$out["people"] = $requeued;
$out["asked"] = $asked[0] ?? "";
$out["written"] = $writes[0] ?? "";
$mark = $now - 60; $requeued = array();
$out["soon"] = ws_push_held_look($now, $requeue);
$out["soon_people"] = $requeued;
$mark = $now - WS_PUSH_HELD_LOOK - 1;
$out["later"] = ws_push_held_look($now, $requeue);
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['first'] ?? $run, 'both people with held banners');
	pg_assert_same(array(75, 80), $run['people']);
	pg_assert_contains("source = 'ws'", $run['asked']);
	pg_assert_contains('attempts = 0', $run['asked'], 'a retry keeps its wait');
	pg_assert_contains('cron_runs', $run['written'], 'the look is marked');
	pg_assert_same(0, $run['soon'], 'not at every run of the queue');
	pg_assert_same(array(), $run['soon_people']);
	pg_assert_same(2, $run['later']);
	pg_assert_contains('ws_push_held_look($now)', workspace_back_from_leave_source('includes/push.php', 'pg_push_queue_run'), 'the queue asks');
}
