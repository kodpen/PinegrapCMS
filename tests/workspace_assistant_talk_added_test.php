<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line written while a talk's assistant works
 * (includes/workspace/assistant_talk_added.php): it joins the open request
 * and opens none, a late one is asked next, once, a stopped request's lines
 * ask nobody, and its mark and the talk's turns say what became of it. How a
 * step takes one in is in workspace_request_steps_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs a scenario over an SQLite talk: channel 12 of person 1 with
 * Pinegrap AI, its line 62 asked and request 1 of it running.
 *
 * @param string $scenario echoes one JSON value
 * @return array|null null without SQLite
 */
function workspace_talk_added_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = pg_test_function_source('ws_talk_work_file') . "\n" . pg_test_function_source('ws_talk_work_file_change') . "\n"
		. pg_test_function_source('ws_talk_ask') . "\n" . pg_test_function_source('ws_message_asked_none') . "\n"
		. pg_test_function_source('ws_talk_model_id') . "\n";

	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_MESSAGE_UNATTENDED', 'unattended');
define('WS_TALK_TOLD_WHOLE', 4000);
require_once($pg_dir . '/../tests/helpers/sqlite.php');
$pdo = pg_test_sqlite();
$dir = sys_get_temp_dir() . '/pg_added_' . getmypid();
register_shutdown_function(function () use ($dir) { array_map('unlink', (array) glob($dir . '/*')); @rmdir($dir); });
$queries = 0; $reads = true; $refuse = false; $log = array(); $on_status = '';
class db { public static $con = null; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql)
{
	if (($GLOBALS['on_status'] !== '') && (strpos($sql, 'SELECT status') === 0)) { $GLOBALS['pdo']->exec($GLOBALS['on_status']); $GLOBALS['on_status'] = ''; }
	$rows = db_values($sql);
	return $rows ? $rows[0] : null;
}
function ws_talk_work_path($id) { return $GLOBALS['dir'] . '/request-' . $id . '.json'; }
function ws_channel($id) { return array('id' => $id, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 1); }
function ws_channel_is_assistant_talk($channel) { return $channel['kind'] === 'assistant'; }
function ws_channel_floor($id) { return $GLOBALS['floor'] ?? 0; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_ai_viewer($id) { return array('id' => $id, 'member' => true); }
function ws_talk_asker_reads($asker, $channel) { return $GLOBALS['reads']; }
function ws_talk_ask_plan($assistant, $skip = array()) { return $assistant; }
function ws_talk_ask_refusal() { return $GLOBALS['refuse'] ? 'no' : ''; }
function ws_talk_ai_spent() { return $GLOBALS['spent'] ?? false; }
function ws_ai_ready() { return true; }
function ws_talk_screen_view_keep($id, $user, $text) { $GLOBALS['log'][] = 'screen ' . $id . ' ' . $text; }
function ws_ai_own_marks() { return array('plan_read', 'memory_read'); }
function ws_ai_own_plans_since($channel, $marks) { return $GLOBALS[$marks[0]] ?? 0; }
function ws_ai_own_plans_mark_read($id, $mark) { $GLOBALS['log'][] = $mark . ' known ' . $id; }
function ws_message_system($channel, $text) { $GLOBALS['log'][] = 'said ' . $text; }
function ws_ai_after_send($viewer, $channel, $message_id, $body, $followed = false, $answer = false)
{
	ask($message_id);
	return true;
}
function ask($message_id) { $GLOBALS['pdo']->exec("INSERT INTO ws_ai_requests (channel_id, message_id, status) VALUES (12, $message_id, 'queued')"); }
$pdo->exec("CREATE TABLE ws_messages (id INT, channel_id INT DEFAULT 12, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 1, body TEXT DEFAULT 'More', asked_place TEXT DEFAULT '', deleted_at INT DEFAULT 0);
INSERT INTO ws_messages (id) VALUES (62), (63), (64), (65);
INSERT INTO ws_messages (id, sender_id) VALUES (70, 2);
INSERT INTO ws_messages (id, asked_place) VALUES (71, 'unattended:3');
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, requested_by INT DEFAULT 1, status TEXT, agent TEXT DEFAULT 'ai', page_id INT DEFAULT 0, note_id INT DEFAULT 0, task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, mcp_server_id INT DEFAULT 0, design_base TEXT DEFAULT '');
INSERT INTO ws_ai_requests (channel_id, message_id, status) VALUES (12, 62, 'running');");
$viewer = array('id' => 1);
$talk = ws_channel(12);
function say($id) { return ws_talk_ask($GLOBALS['viewer'], $GLOBALS['talk'], $id, 'More'); }
function status($to, $id = 1) { $GLOBALS['pdo']->exec("UPDATE ws_ai_requests SET status = '$to' WHERE id = $id"); }
function requests() { return array_map('intval', db_values("SELECT message_id FROM ws_ai_requests ORDER BY id")); }
function held($id = 1) { return array_keys(ws_talk_added_of(ws_talk_work_file($id))); }
function marks() { $out = array(); foreach (ws_talk_added_now($GLOBALS['viewer'], $GLOBALS['talk']) as $line) { $out[$line['id']] = $line['mark']; } return $out; }
function take($id) { ws_talk_added_change(1, function ($entries) use ($id) { $entries[$id]['taken'] = 5; return $entries; }); }
PHP
		. "\n" . $sources . "require_once(\$pg_dir . '/includes/workspace/assistant_talk_added.php');\n"
		. $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// A line sent while the request runs, or waits, opens none, and is held once.
function test_workspace_talk_added_a_line_joins_the_open_request()
{
	$run = workspace_talk_added_run(<<<'PHP'
$asked = array(say(63), say(64), say(63));
$queued = array();
status('queued'); say(65); $queued = held();
echo json_encode(array('asked' => $asked[0], 'requests' => requests(), 'held' => $queued, 'marks' => marks(), 'log' => $log));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['asked']['ai'], 'the assistant is told as asked');
	pg_assert_same(array(62), $run['requests'], 'one request stands');
	pg_assert_same(array(63, 64, 65), $run['held'], 'each line once, in order');
	pg_assert_same(array('63' => 'waiting', '64' => 'waiting', '65' => 'waiting'), $run['marks'], 'marked as waiting');
	pg_assert_same(array(), $run['log'], 'and nothing is refused');
}

// What must not join: another person's line, a schedule's, "Go on", a line to
// another assistant than the talk's open request asks, and a
// line of a page to a request about something else.
function test_workspace_talk_added_what_does_not_join()
{
	$run = workspace_talk_added_run(<<<'PHP'
$out = array('other' => ws_talk_added_join($viewer, $talk, 70, 'ai'), 'schedule' => ws_talk_added_join($viewer, $talk, 71, 'ai'),
	'page' => ws_talk_added_join($viewer, $talk, 63, 'ai', 8), 'another' => ws_talk_added_join($viewer, $talk, 63, 'claude'));
ws_talk_added_apart(true); say(63); ws_talk_added_apart(false);
echo json_encode($out + array('requests' => requests(), 'held' => held()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('other' => 0, 'schedule' => 0, 'page' => 0, 'another' => 0, 'requests' => array(62, 63), 'held' => array()), $run, 'none is held');
}

// The answer came before a step told the lines: the first is asked, the
// other goes with it, and a second look asks nothing.
function test_workspace_talk_added_a_late_line_is_asked_next_once()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); say(64); say(65); take(63);
status('answered');
$n = $queries; $first = ws_talk_added_settle(1); $again = ws_talk_added_settle(1);
$healed = ws_talk_added_heal($viewer, $talk);
echo json_encode(array('first' => $first, 'again' => $again, 'requests' => requests(), 'second' => held(2), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['first'], 'both late lines are asked');
	pg_assert_same(0, $run['again'], 'once');
	pg_assert_same(array(62, 64), $run['requests'], 'one new request');
	pg_assert_same(array(65), $run['second'], 'the later line goes with it');
	pg_assert_same(array('63' => 'taken', '64' => '', '65' => 'waiting'), $run['marks'], 'a question of its own has no mark');
}

// The request closes while the line is being given to it.
function test_workspace_talk_added_a_line_meets_the_closing_request()
{
	$run = workspace_talk_added_run(<<<'PHP'
$on_status = "UPDATE ws_ai_requests SET status = 'answered' WHERE id = 1";
say(63); $answered = requests();
$pdo->exec("DELETE FROM ws_ai_requests WHERE id > 1"); status('running');
$on_status = "UPDATE ws_ai_requests SET status = 'cancelled' WHERE id = 1";
say(64);
echo json_encode(array('answered' => $answered, 'cancelled' => requests(), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(62, 63), $run['answered'], 'closed by its answer: asked next, once');
	pg_assert_same(array(62, 64), $run['cancelled'], 'stopped: an ordinary question');
}

// Stop: the waiting line asks nobody and loses its mark.
function test_workspace_talk_added_stop_takes_the_waiting_line_along()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); status('cancelled');
echo json_encode(array('asked' => ws_talk_added_settle(1), 'heal' => ws_talk_added_heal($viewer, $talk), 'requests' => requests(), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('asked' => 0, 'heal' => false, 'requests' => array(62), 'marks' => array('63' => '')), $run, 'nothing is asked');
}

// A proposal waits for the person: its request is answered, so a line then
// is an ordinary question.
function test_workspace_talk_added_a_line_while_a_proposal_waits()
{
	$run = workspace_talk_added_run(<<<'PHP'
status('answered'); say(63);
echo json_encode(array('requests' => requests(), 'held' => held(), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('requests' => array(62, 63), 'held' => array(), 'marks' => array()), $run, 'its own request, no mark');
}

// Refused as a whole: said once. No longer the person's to read, or taken
// back: not asked.
function test_workspace_talk_added_a_late_line_is_refused_once()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); say(64); status('failed'); $refuse = true;
$out = array('refused' => ws_talk_added_settle(1), 'log' => $log);
ws_talk_added_change(1, function () { return array(array('id' => 63), array('id' => 64)); });
$refuse = false; $reads = false; $out['unread'] = ws_talk_added_settle(1);
ws_talk_added_change(1, function () { return array(array('id' => 63), array('id' => 64)); });
$reads = true; $pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 63"); $out['deleted'] = ws_talk_added_settle(1);
echo json_encode($out + array('requests' => requests()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('refused' => 0, 'log' => array('said no'), 'unread' => 0, 'deleted' => 1, 'requests' => array(62, 64)), $run, 'each case');
}

// The process that closed the request was cut before asking: a reader asks,
// and one cut while asking is asked again after a while, never twice.
function test_workspace_talk_added_a_reader_heals_what_was_cut()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); status('answered');
ws_talk_added_change(1, function ($entries) { $entries[63]['late'] = time(); return $entries; });
$out = array('fresh' => ws_talk_added_heal($viewer, $talk), 'then' => requests());
ws_talk_added_change(1, function ($entries) { $entries[63]['late'] = time() - 60; return $entries; });
$out['old'] = ws_talk_added_heal($viewer, $talk); $out['now'] = requests();
ws_talk_added_change(1, function ($entries) { $entries[63]['late'] = time() - 60; unset($entries[63]['asked']); return $entries; });
ws_talk_added_settle(1); $out['twice'] = requests();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('fresh' => true, 'then' => array(62), 'old' => true, 'now' => array(62, 63), 'twice' => array(62, 63)), $run, 'asked once');
}

// Nothing waiting: neither a step nor the end of a request asks the database.
function test_workspace_talk_added_costs_nothing_without_lines()
{
	$run = workspace_talk_added_run(<<<'PHP'
$queries = 0; $state = array('messages' => array());
ws_talk_added_take(array('id' => 1, 'channel_id' => 12, 'requested_by' => 1), $state); ws_talk_added_settle(1);
echo json_encode(array('queries' => $queries, 'state' => $state));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('queries' => 0, 'state' => array('messages' => array())), $run, 'no query');
}

// A failed request asked again tells the lines it held anew.
function test_workspace_talk_added_a_retry_takes_the_lines_along()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); say(64); take(63); status('cancelled'); ask(62);
ws_talk_added_change(1, function ($entries) { $entries[65] = array('id' => 65, 'late' => 5, 'asked' => 1); return $entries; });
ws_talk_added_carry(1, 2);
echo json_encode(array('held' => held(2), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(63, 64), $run['held'], 'those with no question of their own');
	pg_assert_same(array('63' => 'waiting', '64' => 'waiting', '65' => ''), $run['marks'], 'waiting again');
}

// The screen's text goes to the request that has the line, and along with a
// late one.
function test_workspace_talk_added_keeps_the_screen_with_the_line()
{
	$run = workspace_talk_added_run(<<<'PHP'
say(63); ws_talk_added_screen_keep($talk, 63, 1, 'Orders'); ws_talk_added_screen_keep($talk, 62, 1, 'Other');
$kept = ws_talk_added_of(ws_talk_work_file(1));
status('answered'); ws_talk_added_settle(1);
echo json_encode(array('kept' => array_column($kept, 'screen_view', 'id'), 'log' => $log));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('kept' => array('63' => 'Orders'), 'log' => array('screen 63 Orders')), $run, 'kept and handed on');
}

// What a line of the Artifact Canvas is sent with goes to its own request
// at once; one that joined running work gives it to the question it becomes
// when it came too late, also through a second request it joined.
function test_workspace_talk_added_a_late_line_keeps_its_canvas()
{
	$sources = pg_test_function_source('ws_talk_canvas_keep') . "\n" . pg_test_function_source('ws_talk_think_keep') . "\n" . pg_test_function_source('ws_talk_canvas_asked') . "\n";
	$run = workspace_talk_added_run($sources . <<<'PHP'
function ws_talk_canvas_notes_write($id, $outline) {}
function ws_talk_canvas_outline_write($id, $outline) {}
function ws_talk_canvas_state($outline) { return json_encode(array('canvas' => $outline)); }
function ws_talk_canvas_asked_of($outline) { return array('scope' => 'canvas', 'layers' => $outline['layers'], 'live' => true); }
function ws_talk_canvas_picture_write($id, $jpeg) { return true; }
function ws_talk_canvas_picture_meta($picture) { return array('w' => $picture['w']); }
$pdo->exec("ALTER TABLE ws_ai_requests ADD COLUMN ai_state TEXT DEFAULT ''");
function sent($id, $think = false) { say($id); ws_talk_canvas_keep($id, 1, array('layers' => array('l' . $id => 'Circle'), 'picture' => array('jpeg' => 'x', 'w' => $id))); ws_talk_think_keep($id, 1, $think); }
sent(63, true); sent(64);
$running = ws_talk_canvas_asked(1);
$ends = function ($id) { status('answered', $id); ws_talk_added_settle($id); };
$ends(1);
$first = ws_talk_work_file(2);
$ends(2);
$second = ws_talk_work_file(3);
status('answered', 3);
sent(65);
echo json_encode(array('running' => $running, 'first' => array($first['canvas_asked'] ?? null, $first['think'] ?? 0), 'second' => array($second['canvas_asked'] ?? null, $second['think'] ?? 0),
	'own' => ws_talk_canvas_asked(4), 'requests' => requests(), 'left' => array_filter(array_column(ws_talk_added_of(ws_talk_work_file(1)), 'with'))));
PHP
	);

	if ($run === null) {
		return;
	}

	$asked = function ($id) {
		return array('scope' => 'canvas', 'layers' => array('l' . $id => 'Circle'), 'live' => true, 'picture' => array('w' => $id));
	};
	pg_assert_same(array(62, 63, 64, 65), $run['requests'], 'each late line is a question');
	pg_assert_same(null, $run['running'], 'the running request keeps its own');
	pg_assert_same(array($asked(63), 1), $run['first'], 'the canvas and the thinking of the first late line');
	pg_assert_same(array($asked(64), 0), $run['second'], 'the second\'s own');
	pg_assert_same($asked(65), $run['own'], 'an ordinary line as before');
	pg_assert_same(array(), $run['left'], 'and nothing is kept twice');
}

// The queue is carried by any open session: a late line never reads the
// "Read my plans" switch of that one, and each of the talk's own marks stays.
function test_workspace_talk_added_reads_no_switch_of_another_session()
{
	$run = workspace_talk_added_run(<<<'PHP'
$_SESSION = array('pg_assistant_panel_plans' => 1); $plan_read = 60; $memory_read = 61;
say(63); status('answered'); ws_talk_added_settle(1);
echo json_encode(array('log' => $log, 'file' => ws_talk_work_file(2)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('log' => array('plan_read known 2', 'memory_read known 2'), 'file' => array('lines' => array())), $run, 'the plans are not opened');
}

// "For this job" was given for the work as it was asked then: a line taken
// in ends it, on the job's first request. A "No" and one taken back stay.
function test_workspace_talk_added_ends_the_leave_of_the_job()
{
	$sources = '';

	foreach (array('ws_talk_leave_clean', 'ws_talk_job_ids', 'ws_talk_job_holds', 'ws_talk_job_first_of', 'ws_talk_leave_ended_by_line') as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	$run = workspace_talk_added_run($sources . <<<'PHP'
define('WS_TALK_JOB_MOST', 20);
ask(63);
function leave($leave)
{
	ws_talk_work_file_change(1, function ($file) use ($leave) { return array('leave' => $leave, 'job' => array(2)) + $file; });
	ws_talk_work_file_change(2, function ($file) { $file['continues'] = 1; return $file; });
	$ok = ws_talk_leave_ended_by_line(array('id' => 2, 'channel_id' => 12, 'requested_by' => 1));
	return array($ok, ws_talk_job_first_of(array('id' => 2, 'channel_id' => 12, 'requested_by' => 1)), ws_talk_work_file(1)['leave'] ?? null);
}
$no = array('choice' => 'no', 'by' => 1, 'at' => 5, 'back_at' => 0);
echo json_encode(array('job' => leave(array('choice' => 'job') + $no), 'no' => leave($no), 'back' => leave(array('choice' => 'job', 'back_at' => 9) + $no)));
PHP
	);

	if ($run === null) {
		return;
	}

	$no = array('choice' => 'no', 'by' => 1, 'at' => 5, 'back_at' => 0);
	pg_assert_same(array(true, 1, null), $run['job'], 'the leave is gone from the first request');
	pg_assert_same(array(true, 1, $no), array($run['no'][0], $run['no'][1], array_merge($no, (array) $run['no'][2])), 'a No stays');
	pg_assert_same(9, $run['back'][2]['back_at'], 'one taken back stays as it was');
}

// A line the last step never saw may take back what was asked: the changes
// of that answer are not applied under the leave given before it.
function test_workspace_talk_added_a_line_nobody_read_stops_the_leave()
{
	$sources = '';

	foreach (array('ws_talk_leave_clean', 'ws_talk_leave_stands', 'ws_talk_job_ids', 'ws_talk_job_holds', 'ws_talk_job_first_of', 'ws_talk_leave_ended_by_line', 'ws_talk_leave_apply', 'ws_talk_job_leave_run') as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	$run = workspace_talk_added_run($sources . <<<'PHP'
define('WS_TALK_JOB_MOST', 20);
function ws_agent_undo_ready() { return true; }
function ws_change_types() { return array(); }
function ws_talk_leave_row_may($row, $types) { return true; }
function ws_talk_leave_at_once($row, $rows) { return $rows; }
function ws_talk_job_waiting($channel_id, $ids) { return array(array('id' => 1, 'request_id' => 2), array('id' => 2, 'request_id' => 2)); }
function ws_change_apply($viewer, $id, $by) { $GLOBALS['applied'][] = $id; if ($GLOBALS['meanwhile']) { $GLOBALS['meanwhile'](); } return array('ok' => true); }
$pdo->exec("ALTER TABLE ws_messages ADD COLUMN created_at INT DEFAULT 50");
ask(63); status('answered', 2);
function run($entries, $meanwhile = null)
{
	$GLOBALS['applied'] = array(); $GLOBALS['meanwhile'] = $meanwhile;
	ws_talk_work_file_change(1, function ($file) { return array('leave' => array('choice' => 'job', 'by' => 1, 'at' => 40), 'job' => array(2)); });
	ws_talk_work_file_change(2, function ($file) use ($entries) { return array('continues' => 1, 'added' => $entries); });
	ws_talk_job_leave_run(array('id' => 2, 'channel_id' => 12, 'requested_by' => 1));
	return array($GLOBALS['applied'], isset(ws_talk_work_file(1)['leave']));
}
$out = array('none' => run(array()), 'waiting' => run(array(array('id' => 64))), 'taken' => run(array(array('id' => 64, 'taken' => 5))), 'gone' => run(array(array('id' => 64, 'gone' => 5))));
$out['between'] = run(array(), function () { ws_talk_added_change(2, function ($entries) { $entries[64] = array('id' => 64, 'late' => 9, 'asked' => 1); return $entries; }); });
$pdo->exec("UPDATE ws_messages SET created_at = 30 WHERE id = 64");
$out['before'] = run(array(array('id' => 64, 'late' => 9, 'asked' => 1)));
$pdo->exec("UPDATE ws_messages SET created_at = 50, deleted_at = 60 WHERE id = 64");
$out['deleted'] = run(array(array('id' => 64)));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$all = array(array(1, 2), true);
	pg_assert_same($all, $run['none'], 'no line: every change is applied');
	pg_assert_same(array(array(), false), $run['waiting'], 'a line nobody read: nothing is applied and the card asks again');
	pg_assert_same(array(array(1), false), $run['between'], 'one written while they are applied stops the next');
	pg_assert_same($all, $run['taken'], 'one the work took in was heeded');
	pg_assert_same($all, $run['gone'], 'one taken away says nothing');
	pg_assert_same($all, $run['before'], 'one written before the leave was given stops nothing');
	pg_assert_same($all, $run['deleted'], 'a deleted one says nothing');
}

function test_workspace_talk_added_marks_and_turns()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
	$entry = array('id' => 5, 'taken' => 0, 'late' => 0, 'gone' => 0);
	pg_assert_same('waiting', ws_talk_added_mark($entry, 'running'), 'open');
	pg_assert_same('', ws_talk_added_mark($entry, 'cancelled'), 'stopped');
	pg_assert_same('taken', ws_talk_added_mark(array('taken' => 9) + $entry, 'cancelled'), 'taken stays');
	pg_assert_same('', ws_talk_added_mark(array('late' => 9) + $entry, 'answered'), 'its own question');

	$lines = ws_talk_added_lines(array(array('id' => 4), array('id' => 5)), array(5 => 'taken', 4 => ''));
	pg_assert_same(array(array('id' => 4), array('id' => 5, 'added' => 'taken')), $lines, 'only a line with a mark carries one');

	$held = array('entry' => array('taken' => 9) + $entry, 'status' => 'answered', 'to' => 3);
	$rows = array(
		array('id' => 3, 'sender_kind' => 'user', 'sender_id' => 1, 'created_at' => 1, 'text' => 'Ask', 'place' => ''),
		array('id' => 5, 'sender_kind' => 'user', 'sender_id' => 1, 'created_at' => 2, 'text' => 'More', 'place' => ''),
		array('id' => 6, 'sender_kind' => 'app', 'sender_id' => 9, 'created_at' => 3, 'text' => 'Both done', 'place' => ''),
	);
	$turns = ws_talk_turns($rows, 1, array(3 => array('status' => 'answered', 'reply_message_id' => 6, 'error' => ''), 5 => ws_talk_added_turn($held)), array());
	pg_assert_same('Both done', $turns[0]['answer'], 'the answer is of the question');
	pg_assert_contains('taken into that work', $turns[1]['answer'], 'the line says where its answer is');
}

// A line's words follow the person's; the message says when it was written
// and that the answer names what it took in.
function test_workspace_talk_added_what_the_assistant_is_told()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
	$line = ws_talk_added_line_told(array('id' => 63, 'created_at' => 0, 'text' => 'And the prices', 'place' => 'Orders'), array('Its files: one'));
	$told = ws_talk_added_told(array($line, 'Second'));
	pg_assert_contains("Orders\nAnd the prices\nIts files: one", $line, 'place, words, what it came with');
	pg_assert_contains('while you were working, in the order', $told, 'when it was written');
	pg_assert_contains('say in your answer in a few words what you took in', $told, 'the answer names it');
	pg_assert_contains("\n\nSecond", $told, 'each on its own');
}

// Both loops that carry requests ask the late lines after a step, before
// they look for the next request.
function test_workspace_talk_added_the_loops_ask_the_late_lines()
{
	foreach (array('ws_ai_kick', 'ws_model_agent_steps') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains("ws_ai_usage_request(0);", $source, $name . ' carries a step');
		pg_assert_true(strrpos($source, 'ws_talk_added_settle((int) $row[\'id\'])') > strpos($source, 'ws_ai_usage_request(0);'), $name . ' asks after it');
	}

	pg_assert_contains('ws_talk_added_carry((int) $row[\'id\'], $request_id)', pg_test_function_source('ws_agent_activity_retry_locked'), 'asked again');
}

// A late line of the Studio's tab asks about the page it was written on, on
// the page as the closed request had it, and its later lines go with it.
function test_workspace_talk_added_a_late_studio_line_asks_about_its_page()
{
	$run = workspace_talk_added_run(<<<'PHP'
function pg_load_user_row($id) { return array('id' => $id); }
function pg_design_ai_ask($user, $args, $line)
{
	$GLOBALS['log'][] = array($user['id'], $args['page_id'], $args['node_id'], $args['tree_json'], $line['message_id']);
	if ($GLOBALS['refuse']) { return array('ok' => false, 'error' => 'no'); }
	ask($line['message_id']);
	$GLOBALS['pdo']->exec("UPDATE ws_ai_requests SET page_id = 8 WHERE id = 2");
	return array('ok' => true, 'error' => '');
}
$pdo->exec("UPDATE ws_ai_requests SET page_id = 8, design_base = 'tree'");
$joined = array(ws_talk_added_join($viewer, $talk, 63, 'ai', 8, array('node' => 'n4')), ws_talk_added_join($viewer, $talk, 64, 'ai', 8));
status('answered'); ws_talk_added_settle(1);
echo json_encode(array('joined' => $joined, 'log' => $log, 'requests' => requests(), 'second' => held(2)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1, 1), $run['joined'], 'the page\'s request takes both');
	pg_assert_same(array(array(1, 8, 'n4', 'tree', 63)), $run['log'], 'asked about the page, the element and the tree it had');
	pg_assert_same(array(62, 63), $run['requests'], 'one new request');
	pg_assert_same(array(64), $run['second'], 'the later line goes with it');
}

// A screen reads the talk as running while a left line is being asked.
function test_workspace_talk_added_a_screen_keeps_reading_for_a_late_line()
{
	$run = workspace_talk_added_run("function ws_talk_open_requests(\$v, \$c) { return array_map('intval', db_values(\"SELECT id FROM ws_ai_requests WHERE status IN ('queued', 'running')\")); }\n" . <<<'PHP'
say(63); $open = ws_talk_added_open_now($viewer, $talk);
status('answered'); $asked = ws_talk_added_open_now($viewer, $talk);
status('answered', 2); $closed = ws_talk_added_open_now($viewer, $talk);
ws_talk_added_change(2, function ($entries) { $entries[64] = array('id' => 64, 'late' => time()); return $entries; });
echo json_encode(array($open, $asked, $closed, ws_talk_added_open_now($viewer, $talk)));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array(1), array(2), array(), array(0)), $run, 'open, asked, closed, being asked');
	}
}

// What the Studio's tab may give to an open request.
function test_workspace_talk_added_studio_words_that_ask_on_their_own()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	foreach (array(array('page_id' => 8, 'continues' => 3), array('page_id' => 8, 'fix' => 1), array('page_id' => 8, 'attachments' => array(array('id' => 1))), array('page_id' => 0)) as $args) {
		pg_assert_same(null, pg_design_ai_ask_joins(array('id' => 1), 'ai', $args), 'asks on its own: ' . json_encode($args));
	}

	$ask = pg_test_function_source('pg_design_ai_ask');
	pg_assert_contains('if (!$joins && pg_design_ai_usage_spent($usage))', $ask, 'a spent day refuses no joining line');
	pg_assert_contains('is_array($line) ? null : pg_design_ai_ask_joins(', $ask, 'a talk\'s own page request stays its own');
	pg_assert_true(strpos($ask, 'ws_talk_added_join(') < strpos($ask, 'INSERT INTO ws_ai_requests'), 'joined before a request is made');
}

// The panel: "Go on" asks apart, the screen goes with a joined line, and a
// sync carries the marks.
function test_workspace_talk_added_the_panel_hands_the_line_on()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
	$send = pg_test_function_source('pg_assistant_talk_send');
	pg_assert_true(strpos($send, 'ws_talk_added_apart($claim !== 0)') < strpos($send, "ws_handle_action('ws_send'"), 'set before the line is sent');
	pg_assert_true(strpos($send, 'ws_talk_added_apart(false)') > strpos($send, "ws_handle_action('ws_send'"), 'and let go after');

	foreach (array('pg_assistant_talk_send', 'pg_assistant_talk_attach') as $name) {
		pg_assert_contains('ws_talk_added_screen_keep(', pg_test_function_source($name), $name);
	}

	pg_assert_contains("'added'   => ws_talk_added_now(", pg_test_function_source('pg_assistant_talk_sync'), 'the marks are read again');
}
