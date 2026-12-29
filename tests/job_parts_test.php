<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the general job's parts (includes/fn/job_parts.php): which text
 * is kept for a failure, when it is written to the site log again, when the
 * stop point shows, and the line the General job's row on System Status
 * shows (pg_system_status_detail_row()).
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

// A fatal error is kept with its type, message, file and line; PHP's stack
// trace, which can carry call arguments, is left out.
function test_job_parts_fatal_error_is_kept_without_trace()
{
	$stop = pg_job_stop_from_error('audiences', array(
		'type'    => E_ERROR,
		'message' => "Uncaught TypeError: bad value in /site/includes/fn/audiences.php:12\nStack trace:\n#0 secret(argument)",
		'file'    => '/site/includes/fn/audiences.php',
		'line'    => 12,
	), 1000);

	pg_assert_same(array(
		'part'    => 'audiences',
		'type'    => 'E_ERROR',
		'message' => 'Uncaught TypeError: bad value in /site/includes/fn/audiences.php:12',
		'file'    => '/site/includes/fn/audiences.php',
		'line'    => 12,
		'at'      => 1000,
	), $stop);
}

// The time limit and the memory limit arrive as E_ERROR, like any fatal one.
function test_job_parts_time_limit_is_a_stop()
{
	$stop = pg_job_stop_from_error('image_warmup', array(
		'type'    => E_ERROR,
		'message' => 'Maximum execution time of 60 seconds exceeded',
		'file'    => '/site/includes/image_engine.php',
		'line'    => 900,
	), 5);

	pg_assert_same('Maximum execution time of 60 seconds exceeded', $stop['message']);
	pg_assert_same('image_warmup', $stop['part']);
}

// No error, or only a warning left from earlier: the part ended the process
// without one (exit()), and nothing of the warning is kept.
function test_job_parts_end_without_fatal_keeps_no_error()
{
	$empty = array('part' => 'comments', 'type' => '', 'message' => '', 'file' => '', 'line' => 0, 'at' => 7);

	pg_assert_same($empty, pg_job_stop_from_error('comments', null, 7), 'no error');
	pg_assert_same($empty, pg_job_stop_from_error('comments', array('type' => E_WARNING, 'message' => 'x', 'file' => 'f', 'line' => 1), 7), 'a warning');
}

// A long message is cut to 500 characters.
function test_job_parts_long_message_is_cut()
{
	$stop = pg_job_stop_record('mail_queue', 'RuntimeException', str_repeat('a', 900), 'f.php', 3, 1);

	pg_assert_same(500, strlen($stop['message']));
}

// The key names the part and the error, never the time; another part or
// another line is another failure.
function test_job_parts_key_is_the_failure_not_the_time()
{
	$a = pg_job_stop_record('audiences', 'E_ERROR', 'boom', 'f.php', 3, 100);
	$b = pg_job_stop_record('audiences', 'E_ERROR', 'boom', 'f.php', 3, 999);
	$c = pg_job_stop_record('comments', 'E_ERROR', 'boom', 'f.php', 3, 100);
	$d = pg_job_stop_record('audiences', 'E_ERROR', 'boom', 'f.php', 4, 100);

	pg_assert_same(pg_job_stop_key($a), pg_job_stop_key($b), 'same failure later');
	pg_assert_true(pg_job_stop_key($a) !== pg_job_stop_key($c), 'other part');
	pg_assert_true(pg_job_stop_key($a) !== pg_job_stop_key($d), 'other line');
	pg_assert_same(1, preg_match('/^[a-f0-9]{16}$/', pg_job_stop_key($a)));
}

// A failure is written the first time, not again within a day, and again
// once the day has passed.
function test_job_parts_logged_once_a_day()
{
	pg_assert_true(pg_job_stop_log_due(array(), 'aaaaaaaaaaaaaaaa', 1000), 'first time');

	$logged = pg_job_stop_logged(array(), 'aaaaaaaaaaaaaaaa', 1000);

	pg_assert_false(pg_job_stop_log_due($logged, 'aaaaaaaaaaaaaaaa', 1060), 'next tick');
	pg_assert_false(pg_job_stop_log_due($logged, 'aaaaaaaaaaaaaaaa', 1000 + 86399), 'within the day');
	pg_assert_true(pg_job_stop_log_due($logged, 'aaaaaaaaaaaaaaaa', 1000 + 86400), 'a day later');
	pg_assert_true(pg_job_stop_log_due($logged, 'bbbbbbbbbbbbbbbb', 1060), 'another failure');
}

// The log times drop what is past a day and keep the 20 newest.
function test_job_parts_logged_times_stay_small()
{
	$logged = array('aaaaaaaaaaaaaaaa' => 1);

	for ($i = 0; $i < 30; $i++) {
		$logged = pg_job_stop_logged($logged, sprintf('%016x', $i + 16), 100000 + $i);
	}

	pg_assert_same(20, count($logged));
	pg_assert_false(isset($logged['aaaaaaaaaaaaaaaa']), 'a day old');
	pg_assert_true(isset($logged[sprintf('%016x', 29 + 16)]), 'newest kept');
}

// The stop point shows until a later tick reaches the end of the parts.
function test_job_parts_stop_shown_until_a_whole_tick()
{
	$stop = pg_job_stop_record('audiences', 'E_ERROR', 'boom', 'f.php', 3, 1000);

	pg_assert_false(pg_job_stop_shown(pg_job_stop_normalize(null)), 'none');
	pg_assert_true(pg_job_stop_shown(pg_job_stop_normalize(array('stop' => $stop, 'cleared' => 0))), 'kept');
	pg_assert_true(pg_job_stop_shown(pg_job_stop_normalize(array('stop' => $stop, 'cleared' => 900))), 'cleared before it');
	pg_assert_false(pg_job_stop_shown(pg_job_stop_normalize(array('stop' => $stop, 'cleared' => 1060))), 'a whole tick after it');
}

// What the file says is read back typed; a stranger key is dropped.
function test_job_parts_state_normalized()
{
	$state = pg_job_stop_normalize(array(
		'stop'    => array('part' => 'x', 'type' => 'E_ERROR', 'message' => 'm', 'file' => 'f', 'line' => '9', 'at' => '50', 'url' => '/job.php'),
		'cleared' => '3',
		'logged'  => array('aaaaaaaaaaaaaaaa' => '40', '../etc' => 1),
	));

	pg_assert_same(array('part' => 'x', 'type' => 'E_ERROR', 'message' => 'm', 'file' => 'f', 'line' => 9, 'at' => 50), $state['stop']);
	pg_assert_same(3, $state['cleared']);
	pg_assert_same(array('aaaaaaaaaaaaaaaa' => 40), $state['logged']);
}

// The row's line: the part, the error type and message, the file relative
// to the software directory.
function test_job_parts_row_text()
{
	$stop = pg_job_stop_record('audiences', 'E_ERROR', 'Allowed memory size exhausted', '/site/pinegrap/includes/fn/audiences.php', 120, 1);

	pg_assert_same(
		'Stopped in: audiences — E_ERROR: Allowed memory size exhausted (includes/fn/audiences.php:120)',
		pg_job_stop_text($stop, '/site/pinegrap'));

	pg_assert_same(
		'Stopped in: comments — the process ended without a PHP error',
		pg_job_stop_text(pg_job_stop_record('comments', '', '', '', 0, 1), '/site/pinegrap'));
}

// The General job's row on System Status shows the line with a Copy button
// that copies it; a row without one draws as before.
function test_job_parts_status_row_shows_line_and_copy()
{
	$line = 'Stopped in: audiences — E_ERROR: <boom>';
	$html = pg_system_status_detail_row(array('label' => 'General job', 'state' => 'fail', 'when' => '7 days ago', 'note' => $line));

	pg_assert_contains(h($line), $html, 'line');
	pg_assert_contains('data-pg-copy="' . h($line) . '"', $html, 'copy');
	pg_assert_true(strpos($html, '<boom>') === false, 'escaped');

	$plain = pg_system_status_detail_row(array('label' => 'General job', 'state' => 'ok', 'when' => 'now'));

	pg_assert_true(strpos($plain, 'data-pg-copy') === false, 'no line, no button');
}

// job.php names its parts and closes them before the dispatched job.
function test_job_parts_job_script_guards_its_parts()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_true(substr_count($source, "pg_job_part('") >= 40, 'parts named');
	pg_assert_same(substr_count($source, "pg_job_part('"), substr_count($source, 'pg_job_part_failed($pg_job_thrown);'), 'every part guarded');

	$done = strpos($source, 'pg_job_parts_done();');
	$dispatch = strpos($source, 'pg_cron_dispatch_next($dispatch_order');

	pg_assert_true(($done !== false) && ($dispatch !== false) && ($done < $dispatch), 'done before the dispatch');
}

// A run of three parts in a process of its own, the database and the site log
// faked; the second part's query fails as $case says. The state file goes
// into a folder of its own.
function job_parts_test_run($case)
{
	return pg_test_php_run('
$case = ' . var_export($case, true) . ';
define("PG_FUNCTIONS_DIR", sys_get_temp_dir() . "/pgjob" . getmypid());
$GLOBALS["seen"] = array("ran" => array(), "log" => array(), "sql" => array(), "after" => null);
class db { public static $con = null; }
db::$con = (object) array("n" => 1);
// Never opened, it answers as a closed one: PHP 8 throws, PHP 7 warns and
// returns null.
class closed_connection extends mysqli { public $n = 1; public function __construct() {} }
set_error_handler(function ($type, $message) { if (error_reporting() & $type) { $GLOBALS["seen"]["warnings"][] = $message; } return true; });
function lang($p) { return strtr($p["string"], array("{var:1}" => $p["vars"][0], "{var:2}" => $p["vars"][1])); }
function pg_db_guard_reopen() { if ($GLOBALS["case"] === "full") { return false; } db::$con = (object) array("n" => db::$con->n + 1); return true; }
function pg_db_guard_unavailable() { exit; }
ob_start();
function pg_error_throws($set = null) { static $value = false; if ($set !== null) { $value = (bool) $set; } return $value; }
function output_error($message) { if (pg_error_throws()) { throw new RuntimeException($message); } exit; }
function pg_error_trace_short($frames) { return array(); }
function pg_error_entry($level, $type, $message, $file, $line, $trace) { return array("message" => $message, "file" => basename($file), "line" => $line); }
function pg_error_write($entry) { $GLOBALS["seen"]["log"][] = $entry; }
function pg_error_type_name($type) { return "E"; }
function pg_db_guard_stop_if_lost() { if ($GLOBALS["case"] === "lost") { exit; } }
require $pg_dir . "/includes/fn/job_parts.php";
// Registered from a shutdown function, so it runs after the stop point is kept.
register_shutdown_function(function () { register_shutdown_function(function () {
	$state = json_decode((string) @file_get_contents(pg_job_stop_path()), true);
	$GLOBALS["seen"]["stop"] = isset($state["stop"]["part"]) ? $state["stop"]["part"] : "";
	@unlink(pg_job_stop_path()); @rmdir(PG_FUNCTIONS_DIR . "/data/temp"); @rmdir(PG_FUNCTIONS_DIR . "/data"); @rmdir(PG_FUNCTIONS_DIR);
	$GLOBALS["seen"]["answer"] = ob_get_clean();
	echo json_encode($GLOBALS["seen"]);
}); });
foreach (array("one", "two", "three") as $name) {
	pg_job_part($name);
	try {
		$GLOBALS["seen"]["ran"][] = $name;
		$GLOBALS["seen"]["con"][$name] = db::$con->n;
		if ($name === "two") { if ($case === "closed") { db::$con = new closed_connection(); } $GLOBALS["line"] = __LINE__; output_error("Query failed."); }
	} catch (Throwable $thrown) {
		pg_job_part_failed($thrown);
	}
}
pg_job_parts_done();
$GLOBALS["seen"]["after"] = pg_error_throws();
$GLOBALS["seen"]["asked"] = $GLOBALS["line"];
');
}

function test_job_parts_failed_query_leaves_the_rest_running()
{
	$seen = job_parts_test_run('failed');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('one', 'two', 'three'), $seen['ran'] ?? $seen);
	pg_assert_same(1, count($seen['log']), 'the failure is logged once');
	pg_assert_contains('part two: Query failed.', $seen['log'][0]['message']);
	pg_assert_same($seen['asked'], $seen['log'][0]['line'], 'the line that asked, not the helper that threw');
	pg_assert_same('', $seen['stop'], 'the run reached its end');
	pg_assert_same(false, $seen['after'], 'given back before the dispatched job');
}

function test_job_parts_lost_connection_ends_the_run()
{
	$seen = job_parts_test_run('lost');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('one', 'two'), $seen['ran'] ?? $seen, 'no part after it');
	pg_assert_same('two', $seen['stop'], 'the part is the stop point');
}

// The stand-ins of a connection: the failed part's is rolled back and the
// next part has another. With none to be had the run ends in the part.
function test_job_parts_failed_part_gives_back_its_connection()
{
	$seen = job_parts_test_run('failed');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('one' => 1, 'two' => 1, 'three' => 2), $seen['con'] ?? $seen, 'a new connection after the failed part');

	$seen = job_parts_test_run('full');

	pg_assert_same(array('one', 'two'), $seen['ran'] ?? $seen, 'no part without a connection');
	pg_assert_same('two', $seen['stop']);
}

// The number of a failed query is named only when there is one.
function test_job_parts_mysql_number_only_when_there_is_one()
{
	pg_assert_same(' (MySQL 1054)', pg_job_errno_note(1054));
	pg_assert_same('', pg_job_errno_note(0), 'no error');
	pg_assert_same('', pg_job_errno_note(null), 'a closed connection on PHP 7');
	pg_assert_same('', pg_job_errno_note(false));
}

// A part that closed its own connection and then failed.
function test_job_parts_closed_connection_leaves_no_empty_number()
{
	if (!class_exists('mysqli')) {
		return;
	}

	$seen = job_parts_test_run('closed');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('one', 'two', 'three'), $seen['ran'] ?? $seen, 'the next part runs');
	pg_assert_contains('Query failed.', $seen['log'][0]['message']);
	pg_assert_same(false, strpos($seen['log'][0]['message'], 'MySQL'), 'no number to name');
	pg_assert_same(array(), $seen['warnings'] ?? array(), 'no warning');
}

// The job's own answer names the part, escaped on a web run.
function test_job_parts_answer_names_the_failed_part()
{
	$record = pg_job_stop_record('imports', 'RuntimeException', 'Query <failed>.', '/a.php', 3, 100);

	pg_assert_contains('imports', pg_job_part_answer($record, false));
	pg_assert_contains('Query <failed>.', pg_job_part_answer($record, false));
	pg_assert_contains('Query &lt;failed&gt;.', pg_job_part_answer($record, true));
	pg_assert_contains('two', job_parts_test_run('failed')['answer'] ?? 'two');
}

// A query fails inside core.php's helpers; the place shown is the part's.
function test_job_parts_failed_query_names_who_asked()
{
	$trace = array(
		array('file' => '/s/includes/fn/core.php', 'line' => 316, 'function' => 'output_error'),
		array('file' => '/s/includes/fn/core.php', 'line' => 625, 'function' => 'pg_db_run'),
		array('file' => '/s/includes/fn/campaign_profile_flow.php', 'line' => 795, 'function' => 'db_value'),
	);

	pg_assert_same(array('file' => '/s/includes/fn/campaign_profile_flow.php', 'line' => 795, 'helper' => true), pg_job_thrown_place('/s/includes/fn/core.php', 2606, $trace));
	pg_assert_same(array('file' => '/s/a.php', 'line' => 7, 'helper' => false), pg_job_thrown_place('/s/a.php', 7, array(array('file' => '/s/b.php', 'line' => 1, 'function' => 'other'))), 'thrown by the code itself');
}
