<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pressed AI buttons among the site's places for requests that
 * wait for a model (pg_ai_press() and pg_ai_chat() in
 * includes/translate/engine_ai.php, includes/workspace/run_lock.php), and for
 * the work of jobs that waits for its next round where no place is left
 * (includes/workspace/ai_later.php, ws_step_ai_put_off()). The places are
 * taken by a process of their own, whose command line is told to be a web
 * request.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

// Runs a script in a folder of its own, with the files it names copied from
// the product: $line says whether the run is a command line's. full(true)
// has others hold every place, full(false) lets them go.
function ai_press_places_run($script, $files, $line = false)
{
	$read = pg_test_php_run('$home = sys_get_temp_dir() . "/pg_ai_press_" . getmypid();
define("PG_FUNCTIONS_DIR", $home);
foreach (array("' . implode('", "', array_merge(array('includes/workspace/run_lock.php'), $files)) . '") as $file) {
	@mkdir(dirname($home . "/" . $file), 0755, true);
	copy($pg_dir . "/" . $file, $home . "/" . $file);
}
$asked = array();
$others = array();
function pg_command_line() { return ' . ($line ? 'true' : 'false') . '; }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function held() { return count(ws_run_slot()) > 0; }
function full($on) {
	global $others, $home;
	$others = array();
	@mkdir($home . "/data/assistant_talk", 0755, true);
	for ($number = 1; $on && ($number <= 3); $number++) {
		$others[$number] = fopen($home . "/data/assistant_talk/run-slot-" . $number . ".lock", "c");
		flock($others[$number], LOCK_EX);
	}
}
register_shutdown_function(function () use ($home) {
	foreach (array("data/assistant_talk", "data", "includes/workspace", "includes/translate", "includes") as $dir) {
		array_map("unlink", array_filter((array) glob($home . "/" . $dir . "/*"), "is_file"));
		@rmdir($home . "/" . $dir);
	}
	@rmdir($home);
});
' . $script . '
echo json_encode($out);');

	if (is_array($read) && isset($read['error'])) {
		pg_assert_same('', $read['error'], 'the run ended well');
	}

	return $read;
}

// What pg_ai_chat() and pg_ai_press() ask: a ready Pinegrap AI whose answer
// $GLOBALS["answer"] gives, and the day's drafts.
function ai_press_places_model()
{
	return '
define("WORKSPACE_ENABLED", 1);
$drafts = 0; $cap = 5; $answer = "ok"; $seen = null;
function ws_ai_ready() { return true; }
function ws_ai_missing() { return array(); }
function ws_ai_config() { return array("hold_until" => 0, "error" => ""); }
function ws_ai_model() { return "m"; }
function ws_ai_clean($text) { return $text; }
function ws_ai_http_error($response) { return "no answer"; }
function ws_ai_response_problem($response) { return $response["problem"]; }
function pg_ai_write_daily_cap() { return $GLOBALS["cap"]; }
function pg_ai_write_usage_take($cap) {
	if ($GLOBALS["drafts"] >= $cap) { return array("taken" => false, "count" => $cap); }
	return array("taken" => true, "count" => ++$GLOBALS["drafts"]);
}
function ws_ai_http() {
	$GLOBALS["seen"] = ws_run_slot()["times"] ?? 0;
	if ($GLOBALS["answer"] === "throws") { throw new RuntimeException("cut"); }
	return ($GLOBALS["answer"] === "ok")
		? array("problem" => "", "json" => array("choices" => array(array("message" => array("content" => "words")))))
		: array("problem" => $GLOBALS["answer"], "json" => null);
}
require PG_FUNCTIONS_DIR . "/includes/translate/engine_ai.php";
';
}

function test_ai_press_takes_a_place_and_gives_it_back_on_every_way_out()
{
	$read = ai_press_places_run(ai_press_places_model() . '
$press = function ($how) { $GLOBALS["answer"] = $how; $GLOBALS["seen"] = null;
	try { $reply = pg_ai_press(array()); } catch (RuntimeException $e) { $reply = array("stop" => "thrown"); }
	return array($reply["stop"], !empty($reply["ok"]), $GLOBALS["seen"] > 0, held());
};
$out = array("answer" => $press("ok"), "failed" => $press("error"), "cut" => $press("throws"), "drafts" => $drafts);
$cap = 3;
$out["cap"] = $press("ok");
$cap = 9;
full(true);
$out["full"] = $press("ok");
$out["said"] = pg_ai_press(array())["error"];
$out["still"] = $drafts;
$out["chat"] = pg_ai_chat(array());
full(false);
$out["again"] = $press("ok");
pg_ai_place_take();
full(false);
$second = array();
foreach (array(2, 3) as $number) { $second[$number] = fopen($home . "/data/assistant_talk/run-slot-" . $number . ".lock", "c"); flock($second[$number], LOCK_EX); }
$reply = pg_ai_chat(array());
$out["inside"] = array($reply["ok"], $seen, ws_run_slot()["times"]);
pg_ai_place_leave();
', array('includes/translate/engine_ai.php'));

	if ($read === null) {
		return;
	}

	// stop, answered, a place was held during the call, held after it.
	pg_assert_same(array('', true, true, false), $read['answer'], 'an answer');
	pg_assert_same(array('', false, true, false), $read['failed'], 'an error');
	pg_assert_same(array('thrown', false, true, false), $read['cut'], 'a call cut off half way');
	pg_assert_same(3, $read['drafts']);
	pg_assert_same(array('cap', false, false, false), $read['cap'], 'the day\'s drafts used up');
	pg_assert_same(array('busy', false, false, false), $read['full'], 'no place left: the model is not asked');
	pg_assert_same('Several AI answers are being written on this site at the moment. Try again in a moment.', $read['said']);
	pg_assert_same(3, $read['still'], 'and no draft is counted');
	pg_assert_same(array(false, true), array($read['chat']['ok'], $read['chat']['busy']), 'a job reads that nothing was asked');
	pg_assert_same(array('', true, true, false), $read['again']);
	pg_assert_same(array(true, 2, 1), $read['inside'], 'a request that holds a place goes on in it');
}

// A process that dies in the middle of a call leaves no place behind.
function test_ai_press_a_dead_request_leaves_its_place()
{
	$read = ai_press_places_run('
require PG_FUNCTIONS_DIR . "/includes/workspace/run_lock.php";
mkdir($home . "/data/assistant_talk", 0755, true);
$code = "<?php function pg_command_line() { return false; } define(\"PG_FUNCTIONS_DIR\", " . var_export($home, true) . "); require PG_FUNCTIONS_DIR . \"/includes/workspace/run_lock.php\"; echo ws_run_slot_take() ? 1 : 0; fflush(STDOUT); sleep(20);";
file_put_contents($home . "/data/hold.php", $code);
$held = array();
for ($number = 0; $number < 3; $number++) {
	$held[$number] = proc_open((DIRECTORY_SEPARATOR === "/" ? "exec " : "") . escapeshellarg(PHP_BINARY) . " " . escapeshellarg($home . "/data/hold.php"), array(1 => array("pipe", "w")), $pipes[$number]);
	fread($pipes[$number][1], 1);
}
$out = array("full" => ws_run_slot_take());
proc_terminate($held[1], 9);
for ($try = 0; ($try < 50) && !($out["freed"] = ws_run_slot_take()); $try++) { usleep(100000); }
foreach ($held as $process) { proc_terminate($process, 9); proc_close($process); }
', array());

	if ($read !== null) {
		pg_assert_same(array('full' => false, 'freed' => true), $read);
	}
}

function test_ai_press_command_line_needs_no_place_and_a_web_request_always_does()
{
	foreach (array(true, false) as $line) {
		$read = ai_press_places_run('
require PG_FUNCTIONS_DIR . "/includes/workspace/run_lock.php";
$out = array("took" => ws_run_slot_take(), "held" => held());
ws_run_slot_leave();
full(true);
$out["full"] = ws_run_slot_take();
', array(), $line);

		if ($read !== null) {
			pg_assert_same($line ? array('took' => true, 'held' => false, 'full' => true) : array('took' => true, 'held' => true, 'full' => false), $read, 'the SAPI\'s name alone decides nothing');
		}
	}

	$job = array('argv' => array('/srv/job.php'), 'argc' => 1, 'SCRIPT_FILENAME' => '/srv/job.php');
	$web = array('REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.7', 'REQUEST_URI' => '/api.php?/srv/job.php', 'SCRIPT_FILENAME' => '/srv/job.php');
	pg_assert_true(pg_command_line('litespeed', $job), 'lsphp in a crontab line');

	foreach (array(
		array(),
		array('argv' => array('/srv/job.php'), 'argc' => 1),
		array('HTTP_ARGV' => '/srv/job.php', 'HTTP_PHP_SAPI' => 'cli', 'HTTP_X_REQUEST_METHOD' => ''),
		array('PHP_SAPI' => 'cli', 'SHELL' => '/bin/sh', 'argv' => array('/srv/job.php')),
	) as $carried) {
		pg_assert_same(false, pg_command_line('litespeed', $carried + $web), 'whatever a request carries');
		pg_assert_same(false, pg_command_line('fpm-fcgi', $carried + $web));
	}
}

// The doors of the buttons: one helper takes the place, then the draft.
function test_ai_press_every_button_goes_through_the_one_door()
{
	foreach (array('ai_write' => 'pg_ai_write', 'site_plan' => 'pg_site_plan_request', 'site_banner' => 'pg_site_banner_request', 'document_sort' => 'pg_document_sort_request', 'sketch_ai' => 'pg_sketch_ai_request') as $file => $name) {
		$body = pg_test_function_text('includes/fn/' . $file . '.php', $name);
		pg_assert_contains('$reply = pg_ai_press(', $body, $name . '()');
		pg_assert_same(false, strpos($body, 'pg_ai_write_usage_take('), $name . '() counts no draft of its own');
		pg_assert_same(false, strpos($body, 'pg_ai_chat('), $name . '() asks nothing past it');
	}
}

// A suggestion or a rule that found no place waits for a round, which one of
// two that meet carries out.
function test_ai_press_background_work_waits_for_its_round()
{
	$read = ai_press_places_run('
class db { public static $con = null; }
$rows = array(); $won = 0; $done = array();
function mysqli_affected_rows_kept() { return $GLOBALS["won"]; }
function db_q($sql, $with) {
	global $rows, $won;
	if (strpos($sql, "INSERT IGNORE") === 0) { $rows += array($with[0] => $with[1]); }
	else { $won = isset($rows[$with[0]]) ? 1 : 0; unset($rows[$with[0]]); }
}
file_put_contents($home . "/includes/workspace/ai_later.php", str_replace("mysqli_affected_rows(db::\$con)", "mysqli_affected_rows_kept()", file_get_contents($home . "/includes/workspace/ai_later.php")));
require PG_FUNCTIONS_DIR . "/includes/workspace/ai_later.php";
$work = function () { $GLOBALS["done"][] = held(); };
full(true);
$out = array("full" => array(ws_ai_later_do("mail", 7, $work), ws_ai_later_do("mail", 7, $work), array_keys($rows), $done));
$out["round_full"] = array(ws_ai_later_do("mail", 7, $work, true), count($rows));
full(false);
$out["round"] = array(ws_ai_later_do("mail", 7, $work, true), ws_ai_later_do("mail", 7, $work, true), count($rows), $done, held());
$out["first"] = array(ws_ai_later_do("rule", 3, $work), count($rows), count($done));
try { ws_ai_later_do("rule", 4, function () { throw new RuntimeException(); }); } catch (RuntimeException $e) { $out["thrown"] = held(); }
$out["names"] = array(ws_ai_later_of("ws_ai_later_mail_7"), ws_ai_later_of("ws_ai_later_rule_0"), ws_ai_later_of("ws_ai_later_else_7"));
', array('includes/workspace/ai_later.php'));

	if ($read === null) {
		return;
	}

	pg_assert_same(array(false, false, array('ws_ai_later_mail_7'), array()), $read['full'], 'kept once, not carried out');
	pg_assert_same(array(false, 1), $read['round_full'], 'a round without a place leaves it');
	pg_assert_same(array(true, false, 0, array(true), false), $read['round'], 'carried out once, in a place that is given back');
	pg_assert_same(array(true, 0, 2), $read['first'], 'with a place nothing is kept');
	pg_assert_same(false, $read['thrown']);
	pg_assert_same(array(array('kind' => 'mail', 'id' => 7), null, null), $read['names']);

	foreach (array('workspace_recurring_job.php', 'workspace_mail_job.php') as $job) {
		pg_assert_contains('ws_ai_later_round();', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $job), $job . ' has a round');
	}

	pg_assert_contains("ws_ai_later_do('mail', ", pg_test_function_text('includes/workspace/mail_triage.php', 'ws_mail_triage_flush'));
	pg_assert_contains("ws_ai_later_do('rule', ", pg_test_function_text('includes/workspace/assist_notes.php', 'ws_assist_notes_ask_later'));
}

// What has a queue of its own stays in it: no try, no failure, no text lost.
function test_ai_press_queued_work_stays_in_its_queue()
{
	$flush = pg_test_function_text('includes/workspace/flow_ai_box.php', 'ws_step_ai_flush');
	pg_assert_true(strpos($flush, 'if (!pg_ai_place_take()) {') < strpos($flush, 'ws_step_ai_put_off($id);'));
	pg_assert_true(strpos($flush, 'ws_step_ai_put_off($id);') < strpos($flush, 'ws_step_ai_call($id);'), 'a box without a place is not asked for');

	$off = pg_test_function_text('includes/workspace/flow_ai_box.php', 'ws_step_ai_put_off');
	pg_assert_contains("array('asked' => 0) +", $off, 'no call is said to be out');
	$look = ws_step_ai_look_data(array('asked' => 0, 'prompt' => 'p'), 50, 10, 'The box asks again in a moment.');
	pg_assert_same(array('asked' => 50, 'prompt' => 'p'), $look, 'and the next look tells of none');
	pg_assert_same(false, strpos($off, 'ws_step_ai_tries'), 'no try is counted');
	pg_assert_contains("min((int) \$step['wake_at'],", $off, 'never past the look it had');

	$bulk = pg_test_function_text('includes/workspace/bulk.php', 'ws_bulk_step');
	$busy = strpos($bulk, 'if (!ws_run_slot_take()) {');
	pg_assert_true(($busy !== false) && ($busy < strpos($bulk, 'ws_bulk_generate(')));
	pg_assert_true($busy < strpos($bulk, "\$state['ai_tries'] = (int)"), 'a slice without a place costs no try');

	$job = pg_test_function_text('includes/translate/jobs.php', 'pg_tr_job_run_server');
	pg_assert_true(strpos($job, 'if ($placed && !pg_ai_place_take()) {') < strpos($job, "SET status = 'running'"), 'the texts of a translation stay waiting');

	$alone = pg_test_function_text('includes/workspace/site_keeper_news_alone.php', 'ws_keeper_news_alone_ask');
	pg_assert_true(strpos($alone, 'if (!pg_ai_place_take()) {') < strpos($alone, 'ws_keeper_news_alone_claim('), 'an entry without a place is not claimed');
}
