<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an assistant's job that waits while the people who decide on it
 * change (includes/workspace/assist_deciders.php, assist_deciders_told.php,
 * assist_decide_record.php, assist_card.php): no approval is lost or counted
 * for what is closed, and the card, the line in the bell and a refusal say
 * who stands in the way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Five people who each approve 120 proposals write more lines than the log
// keeps of a job's work: none of the approvals goes, nor the line that starts
// them again.
function test_workspace_assist_deciders_days_log_keeps_approvals()
{
	$log = ws_assist_log_add(array(), 'not_applied', array('change' => 1, 'waits' => 1), 0, 0, 1);
	$lines = array();

	foreach (array(4, 5, 6, 7, 8) as $by) {
		for ($change = 1; $change <= 120; $change++) {
			$lines[] = array('t' => 1, 'kind' => 'approved', 'values' => array('change' => $change, 'by' => $by), 'tokens' => 0, 'item' => 0);
		}
	}

	$log = ws_assist_log_add(array_merge($log, $lines), 'decided', array('change' => 1, 'status' => 'applied'), 0, 0, 2);

	pg_assert_same(602, count($log));
	pg_assert_same('not_applied', $log[0]['kind']);
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 1));
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 120));

	// What is no decision of a person is held to the limit as before.
	for ($i = 1; $i <= WS_ASSIST_LOG_LINES + 5; $i++) {
		$log[] = array('t' => 3, 'kind' => 'decided', 'values' => array('change' => $i, 'status' => 'applied'), 'tokens' => 0, 'item' => 0);
	}

	$log = ws_assist_log_add($log, 'ended', array('outcome' => 'changed'), 0, 0, 4);
	pg_assert_same(601 + WS_ASSIST_LOG_LINES, count($log));
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 60));
	pg_assert_same('ended', $log[count($log) - 1]['kind']);

	// Shortened in place of the text it was read as, or a line another press
	// added meanwhile would go.
	pg_assert_contains('WHERE id = ? AND log = ?', pg_test_function_source('ws_assist_log'));
}

// Runs $script where job 1 of person 5 (Ada) waits with the pending changes
// of $pending; Bo (6), Cem (7) and Dana (9) are people, $gone holds who may
// no longer decide or write. $log is the job's log.
function workspace_assist_deciders_days_test_run($functions, $script)
{
	$code = '';

	foreach ($functions as $function) {
		$code .= preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_function_source($function)) . "\n";
	}

	return pg_test_php_run('
function lang($text) { if (!is_array($text)) { return $text; } $out = $text["string"]; foreach (array_values((array) $text["vars"]) as $i => $var) { $out = str_replace("{var:" . ($i + 1) . "}", $var, $out); } return $out; }
function ws_person_name($id) { return array(5 => "Ada", 6 => "Bo", 7 => "Cem", 9 => "Dana")[(int) $id] ?? ""; }
function ws_ai_viewer($id) { return in_array((int) $id, $GLOBALS["gone"], true) ? null : array("id" => (int) $id, "role" => 2); }
function ws_ai_viewers($ids) { $out = array(); foreach ($ids as $id) { $out[$id] = ws_ai_viewer($id); } return $out; }
function ws_channel($id) { return array("id" => $id); }
function ws_can_post_channel($viewer, $channel) { return !in_array($viewer["id"], $GLOBALS["left"], true); }
function ws_step_assist_deciders_normalize($deciders) { return $deciders; }
function ws_assist_job_settings($job) { return $GLOBALS["settings"]; }
function ws_assist_job($id) { return $GLOBALS["job"]; }
function ws_assist_log_lines($log) { return $GLOBALS["log"]; }
function ws_assist_log($id, $kind, $values) { $GLOBALS["log"][] = array("kind" => $kind, "values" => $values); }
function db_value($sql) { return ""; }
function ws_message_touch($id) {}
function ws_keeper_job_is($job) { return false; }
function settings($need = "all", $ids = array(6, 7, 9)) { return array("deciders" => array("kind" => "chosen", "ids" => $ids, "need" => $need), "partial" => "go", "on_close" => "apply"); }
$gone = array(); $left = array(); $log = array(); $pending = array(11, 12); $settings = settings();
$job = array("id" => 1, "actor_id" => 5, "channel_id" => 3, "message_id" => 30, "log" => "");
' . $code . $script);
}

// An approval that arrives as the time ends, or as somebody refuses, is not
// told that it waits for the others.
function test_workspace_assist_deciders_days_yes_to_a_closed_proposal()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_approvals_of', 'ws_assist_approvals_need', 'ws_assist_approval_next', 'ws_assist_decide_next', 'ws_assist_decide_count'), '
function ws_assist_decide_pending($job) { return $GLOBALS["pending"]; }
function ws_assist_deciders_settled($job) {}
function ws_assist_decide_apply($job, $ids, $by_app, $by) { return array(); }
$yes = function ($id) { $done = ws_assist_decide_count(array("id" => 6), $GLOBALS["job"], $GLOBALS["settings"], $id, "apply"); return array($done["ok"], $done["error"], !empty($done["waiting"])); };
echo json_encode(array($yes(11), $yes(13)));');

	if ($ran !== null) {
		pg_assert_same(array(true, '', true), $ran[0] ?? $ran, 'it waits for Cem and Dana');
		pg_assert_same(array(false, 'Somebody has already decided about this proposal.', false), $ran[1], 'closed meanwhile');
	}
}
