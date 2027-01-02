<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell line of the people a flow box "Complete with an
 * assistant" names to decide (includes/workspace/assist_deciders_told.php):
 * one line a job, only for who can decide as the job starts to wait, no
 * record or value in it, and once nothing waits for its reader it is read and
 * says who decided.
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

// Runs $script in a process of its own. Bo (6) and Cem (7) are chosen, Dana
// (9) too but disabled, Eva (8) chosen but may not write in the channel; the
// flow runs for Ada (5). job() gives a job, log() its log lines.
function workspace_assist_deciders_told_test_run($script)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
	$functions = '';

	foreach (array('ws_step_assist_deciders_normalize', 'ws_assist_decider_is', 'ws_assist_approvals_of', 'ws_assist_approvals_need', 'ws_assist_log_lines', 'ws_approval_ended_said', 'ws_assist_decide_ready', 'ws_assist_decide_waits', 'ws_assist_decide_waits_label') as $function) {
		$functions .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("WS_ASSIST_DECIDERS_MAX", 10);
function lang($text) { if (!is_array($text)) { return $text; } $out = $text["string"]; foreach (array_values((array) $text["vars"]) as $i => $var) { $out = str_replace("{var:" . ($i + 1) . "}", $var, $out); } foreach (array_values((array) ($text["suffix"] ?? array())) as $i => $var) { $out = str_replace("{suffix:" . ($i + 1) . "}", $var, $out); } return $out; }
' . $functions . '
function ws_person_name($id) { return array(5 => "Ada", 6 => "Bo", 7 => "Cem", 8 => "Eva", 9 => "Dana")[(int) $id] ?? ""; }
function ws_ai_viewers($ids) { $out = array(); foreach ($ids as $id) { $out[$id] = ($id === 9) ? null : array("id" => $id, "role" => 3); } return $out; }
function ws_channel($id) { return array("id" => $id); }
function ws_can_post_channel($viewer, $channel) { return $viewer["id"] !== 8; }
function ws_assist_ready() { return true; }
function ws_row_ahead($kind, $id) { return $GLOBALS["job"]; }
function ws_assist_job_settings($job) { return $job["settings"]; }
function ws_assist_decide_pending($job) { return $GLOBALS["pending"]; }
function ws_assist_design_rows($ids) { return array(array("id" => -4, "record_id" => 40)); }
function ws_assist_design_may($viewer, $row, $job) { return ($viewer["id"] === 7) && ($row["page_id"] === 40); }
function db_item($sql) { foreach ($GLOBALS["inbox"] as $line) { if (strpos($sql, "user_id = \'" . $line["user_id"] . "\'") !== false) { return $line; } } return null; }
function db_value($sql) { preg_match("/IN \(([0-9,]+)\) AND created_at <= \'([0-9]+)\'/", $sql, $m); $n = 0; foreach (explode(",", $m[1]) as $id) { $n += (($GLOBALS["made"][(int) $id] ?? 0) <= (int) $m[2]) ? 1 : 0; } return $n; }
function ws_assist_decide_in_hand($job) { return "question"; }
function db_values($sql) { $out = array(); foreach ($GLOBALS["inbox"] as $line) { if (empty($line["read"])) { $out[] = $line["user_id"]; } } return $out; }
function ws_notify($id, $kind, $data) { $GLOBALS["did"][] = array("tell", $id, $kind, $data["channel_id"], $data["message_id"], $data["actor_id"]); return 1; }
function ws_push_batch_done($queued) { $GLOBALS["did"][] = array("push", $queued); }
function ws_inbox_delete($where) { $GLOBALS["did"][] = array("delete", $where); }
function ws_inbox_settled($kinds, $column, $id, $people) { $GLOBALS["did"][] = array("settled", $kinds, $column, $id, $people); return $people; }
// Without the file of the page designs, whose two functions stand above.
eval("?>" . preg_replace("/require_once[^;]*assist_de(sign|ciders_hold)[^;]*;/", "", (string) file_get_contents($pg_dir . "/includes/workspace/assist_deciders_told.php")));
function log_of($lines) { $out = ""; foreach ($lines as $line) { $out .= json_encode(array("t" => 1, "kind" => $line[0], "values" => $line[1])) . "\n"; } return $out; }
function approved($change, $by) { return array("approved", array("change" => $change, "by" => $by)); }
function became($change, $status) { return array("decided", array("change" => $change, "status" => $status)); }
function job($ids, $need = "one", $lines = array(), $status = "waiting", $kind = "chosen") { return array("id" => 1, "channel_id" => 3, "message_id" => 30, "actor_id" => 5, "trial" => 0, "status" => $status, "config" => json_encode(array("flow_name" => "Price check")), "log" => log_of($lines), "settings" => array("deciders" => array("kind" => $kind, "ids" => $ids, "need" => $need))); }
function line_of($reader, $given, $waiting = array()) { $GLOBALS["job"] = $given; $GLOBALS["pending"] = $waiting; $line = ws_assist_decide_describe(array("id" => $reader, "role" => 3), array("channel_id" => 3, "message_id" => 30), "#reports", "/"); return array($line["title"], $line["body"], !empty($line["settled"])); }
$did = array(); $inbox = array(); $pending = array(11, 12); $made = array(11 => 100, 12 => 100);
' . $script);
}

function test_workspace_assist_deciders_told_who_gets_a_line()
{
	$ran = workspace_assist_deciders_told_test_run('
$out = array("chosen" => ws_assist_deciders_tell(job(array(6, 7, 8, 9))));
$out["did"] = $did;
$out["owner"] = ws_assist_deciders_tell(job(array(), "one", array(), "waiting", "owner"));
$out["channel"] = ws_assist_deciders_tell(job(array(), "one", array(), "waiting", "channel"));
$out["trial"] = ws_assist_deciders_tell(array("trial" => 1) + job(array(6)));
$out["approved"] = ws_assist_deciders_tell(job(array(6, 7), "all", array(approved(11, 6), approved(12, 6))));
$pending = array(-4);
$out["page"] = ws_assist_deciders_tell(job(array(6, 7)));
$pending = array();
$out["questions alone"] = ws_assist_deciders_tell(job(array(6, 7)));
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(6, 7), $ran['chosen'] ?? $ran, 'not who may not write there, nor a disabled account');
	pg_assert_same(array(array('tell', 6, 'assist_decide', 3, 30, 0), array('tell', 7, 'assist_decide', 3, 30, 0), array('push', true)), $ran['did'], 'one line each, two proposals or not');
	pg_assert_same(array(), $ran['owner'], 'the person the flow runs for is told nothing new');
	pg_assert_same(array(), $ran['channel'], 'everyone in the channel stays silent');
	pg_assert_same(array(), $ran['trial']);
	pg_assert_same(array(7), $ran['approved'], 'who approved already is not asked');
	pg_assert_same(array(7), $ran['page'], 'a page design asks who may change the page');
	pg_assert_same(array(), $ran['questions alone']);
}

// A job that waits again after an answer keeps its line; only who is asked for
// what came after the line gets it anew, in its place.
function test_workspace_assist_deciders_told_one_line_a_job()
{
	$ran = workspace_assist_deciders_told_test_run('
$inbox = array(array("id" => 70, "user_id" => 6, "created_at" => 100));
$out = array("same" => ws_assist_deciders_tell(job(array(6))));
$made = array(11 => 100, 12 => 200);
$out["one more"] = ws_assist_deciders_tell(job(array(6)));
$did = array();
$out["decided, then more"] = ws_assist_deciders_tell(job(array(6), "one", array(approved(11, 6))));
$out["did"] = $did;
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(), $ran['same'] ?? $ran);
	pg_assert_same(array(), $ran['one more'], 'the line counts it');
	pg_assert_same(array(6), $ran['decided, then more']);
	pg_assert_same(array("delete", "id = '70'"), $ran['did'][0], 'the old line goes, so the job has one');
}

function test_workspace_assist_deciders_told_read_once_nothing_waits()
{
	$ran = workspace_assist_deciders_told_test_run('
$inbox = array(array("id" => 70, "user_id" => 6), array("id" => 71, "user_id" => 7));
$out = array();
$look = function ($job) use (&$out, &$did) { $did = array(); ws_assist_deciders_settled($job); $out[] = $did[0][4] ?? null; };
$look(job(array(6, 7), "all", array(approved(11, 6))));
$look(job(array(6, 7), "all", array(approved(11, 6), approved(12, 6))));
$pending = array();
$look(job(array(6, 7)));
$look(job(array(), "one", array(), "done", "owner"));
echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array(array(), array(6), array(6, 7), null), $ran, 'one of two approved; both; all decided; no chosen people');
	}
}

function test_workspace_assist_deciders_told_line_while_it_waits()
{
	$ran = workspace_assist_deciders_told_test_run('
echo json_encode(array(
	"two" => line_of(6, job(array(6, 7)), array(11, 12)),
	"one left" => line_of(6, job(array(6, 7), "all", array(approved(11, 6))), array(11, 12)),
	"own given" => line_of(6, job(array(6, 7), "all", array(approved(11, 6), approved(12, 6))), array(11, 12)),
	"may not write" => line_of(8, job(array(6, 8)), array(11)),
	"stopped" => line_of(6, job(array(6), "one", array(), "stopped"), array(11)),
	"approved, held" => array($none = line_of(6, held("waiting"), array(11)), line_of(7, held("stopped"), array(11))),
));
function held($status) { $job = job(array(6, 7), "one", array(approved(11, 6)), $status); $job["settings"]["partial"] = "none"; return $job; }');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('A flow waits for your decision', 'Price check · 2 proposals in #reports', false), $ran['two'] ?? $ran);
	pg_assert_same(array('A flow waits for your decision', 'Price check · 1 proposal in #reports', false), $ran['one left']);
	pg_assert_same(array('You approved: Price check', 'Still waiting for: Cem', true), $ran['own given']);
	pg_assert_same(array('A flow waits for a decision', 'Price check · Still waiting for: Bo', true), $ran['may not write']);
	pg_assert_same(array('A flow waits for your decision', 'Price check · 1 proposal in #reports', false), $ran['stopped'], 'the card of a stopped job is still decided on');
	pg_assert_same(array(array('You approved: Price check', 'Approved, waits for the job\'s open question', true), array('A flow waits for a decision', 'Price check · Approved, but not applied: the run was stopped', true)),
		$ran['approved, held'], 'who is not needed any more is not asked');
}

function test_workspace_assist_deciders_told_line_once_decided()
{
	$ran = workspace_assist_deciders_told_test_run('
$no = function ($change, $by) { return array("declined", array("change" => $change, "by" => $by)); };
$done = function ($lines, $need = "one") { return job(array(6, 7), $need, $lines, "done"); };
echo json_encode(array(
	"another" => line_of(7, $done(array(approved(11, 6), became(11, "applied")))),
	"reader" => line_of(6, $done(array(approved(11, 6), became(11, "applied")))),
	"two, one is enough" => line_of(6, $done(array(approved(11, 6), became(11, "applied"), approved(12, 7), became(12, "applied")))),
	"all" => line_of(6, $done(array(approved(11, 6), approved(11, 7), became(11, "applied")), "all")),
	"refused" => line_of(7, $done(array(approved(11, 7), $no(11, 6), became(11, "dismissed")), "all")),
	"both ways" => line_of(7, $done(array(approved(11, 6), became(11, "applied"), $no(12, 7), became(12, "dismissed")))),
	"closed" => line_of(7, $done(array(array("decided", array("closed" => 2))))),
	"applied at the end" => line_of(7, $done(array(array("decided", array("applied_on_close" => 2)), became(11, "applied"), became(12, "applied"), array("decided", array("closed" => 0))))),
	"half approved, closed" => line_of(6, $done(array(approved(11, 6), array("decided", array("closed" => 1))), "all")),
	"stale" => line_of(6, $done(array(approved(11, 6), became(11, "stale")))),
	"a page" => line_of(6, $done(array(approved(-4, 7), array("decided", array("design" => 4, "status" => "applied"))))),
	"unknown" => line_of(6, $done(array())),
));');

	if ($ran === null) {
		return;
	}

	$said = array(
		'another'               => array('Approved: Price check', 'Bo approved it.'),
		'reader'                => array('Approved: Price check', 'You approved it.'),
		'two, one is enough'    => array('Approved: Price check', 'Approved by: Bo, Cem'),
		'all'                   => array('Approved: Price check', 'Everybody asked approved it: Bo, Cem'),
		'refused'               => array('Rejected: Price check', 'Bo rejected it.'),
		'both ways'             => array('Decided: Price check', 'Approved by: Bo · Rejected by: Cem'),
		'closed'                => array('Closed without a decision: Price check', 'Closed unanswered.'),
		'applied at the end'    => array('Applied: Price check', 'Applied when the decision time ended'),
		'half approved, closed' => array('Closed without a decision: Price check', 'Closed unanswered.'),
		'stale'                 => array('Not applied: Price check', 'It could not be applied.'),
		'a page'                => array('Approved: Price check', 'Cem approved it.'),
		'unknown'               => array('Decided: Price check', 'Open it to see who decided.'),
	);

	foreach ($said as $case => $line) {
		pg_assert_same(array_merge($line, array(true)), $ran[$case] ?? $ran, $case);
	}
}

function test_workspace_assist_deciders_told_as_the_job_moves()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$settle = pg_test_function_source('ws_assist_job_settle');
	pg_assert_contains('ws_assist_job_waits(', $settle);
	pg_assert_contains('ws_assist_deciders_tell(', pg_test_function_source('ws_assist_job_waits'), 'as the job starts to wait');
	pg_assert_true(strpos($settle, 'ws_assist_deciders_settled(') < strpos($settle, "array('done', 'failed', 'stopped')"), 'a stopped job\'s proposals are decided on its card too');
}

function test_workspace_assist_deciders_told_in_the_bell()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');

	pg_assert_contains('ws_assist_decide_describe(', pg_test_function_source('ws_inbox_describe'));
	pg_assert_same('', ws_notice_tool_kinds()['assist_decide'] ?? null);
	pg_assert_true(pg_notification_asks('workspace', 'assist_decide'), 'it stands under "Asked of me"');
}

// An approval that waits for the others is counted without the job moving.
function test_workspace_assist_deciders_told_own_approval_reads_the_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$count = pg_test_function_source('ws_assist_decide_count');
	$wait = substr($count, (int) strpos($count, "(\$next === 'wait')"));
	pg_assert_contains('ws_assist_deciders_settled(', substr($wait, 0, (int) strpos($wait, "'waiting' => true")));
}

// The jobs the dashboard's Assistant card and GET /workspace/my-day count for
// a chosen person.
function test_workspace_assist_deciders_told_lists_count_the_job()
{
	$ran = workspace_assist_deciders_told_test_run('
function pg_schema_has($table, $column = "") { return false; }
function db_items($sql) { $GLOBALS["asked"] = $sql; return $GLOBALS["jobs"]; }
function ws_assist_job($id) { return $GLOBALS["jobs"][$id]; }
$all = job(array(6, 7), "all", array(approved(11, 6)));
$jobs = array(1 => array("id" => 1) + $all, 2 => array("id" => 2) + job(array(7)), 3 => array("id" => 3) + job(array(), "one", array(), "waiting", "channel"));
$look = function ($id) { return array_map(function ($one) { return array($one["job"]["id"], $one["changes"], $one["pages"]); }, ws_assist_asked(array("id" => $id, "role" => 3))); };
$pending = array(11, 12, -4);
echo json_encode(array("bo" => $look(6), "cem" => $look(7), "ada" => $look(5), "sql" => $asked));');

	if ($ran !== null) {
		pg_assert_same(array(array(1, array(12), 0)), $ran['bo'] ?? $ran, 'approved one of two, and may not change the page');
		pg_assert_same(array(array(1, array(11, 12), 1), array(2, array(11, 12), 1)), $ran['cem']);
		pg_assert_same(array(), $ran['ada'], 'nobody chose the person the flow runs for');
		pg_assert_contains("j.actor_id <> '5'", $ran['sql'], 'whose own changes the lists read by who asked');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');
	pg_assert_contains('ws_assist_asked($viewer)', pg_test_function_text('includes/workspace/api_day.php', 'ws_api_my_day_get_for'));
	pg_assert_contains('ws_assist_asked($viewer)', pg_test_function_text('includes/dashboard/v2/cards/ai.php', 'pg_dashboard_v2_ai_proposals'));
}
