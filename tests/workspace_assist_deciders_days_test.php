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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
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
function ws_assist_decide_written($on) {}
function ws_assist_decide_waits($job) { return ""; }
function ws_assist_decide_waits_label($waits) { return ""; }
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

// What only the person the flow runs for lacks is said of that person, not of
// who approves; where they approve themselves it is said to them.
function test_workspace_assist_deciders_days_refusal_names_who_it_is_about()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_decide_refused'), '
function ws_change_reader_scopes() { return null; }
function ws_change_values_read($viewer, $change) { return true; }
$said = function ($viewer, $error) { return ws_assist_decide_refused(array("id" => $viewer), $GLOBALS["job"], array(), array("ok" => false, "error" => $error))["error"]; };
echo json_encode(array($said(6, "You cannot post in that channel."), $said(6, "You may not change a record of this kind."), $said(6, "Your account can read the ERP but not change anything in it."),
	$said(5, "You cannot post in that channel."), $said(6, "Somebody has already decided about this proposal."), $said(6, "The record is gone.")));');

	if ($ran !== null) {
		pg_assert_same(array('The person the flow runs for cannot write in the channel.', 'The person the flow runs for may not change this record.', 'The person the flow runs for may not change this record.',
			'You cannot post in that channel.', 'Somebody has already decided about this proposal.', 'The record is gone.'), $ran);
	}

	// The API keeps its answer for a missing right.
	$refused = pg_test_function_source('ws_api_change_refused');
	pg_assert_contains("lang('The person the flow runs for cannot write in the channel.')", $refused);
	pg_assert_contains("lang('The person the flow runs for may not change this record.')", $refused);
}

// A proposal nobody can have written while the person the flow runs for is
// gone, or may not write it, offers no Approve and says why; it can still be
// set aside.
function test_workspace_assist_deciders_days_card_says_who_stands_in_the_way()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_decide_routed', 'ws_assist_approvals_of', 'ws_assist_approvals_need', 'ws_assist_approvals_label', 'ws_assist_decide_entries', 'ws_assist_decide_actor_refusal'), '
function db_items($sql) { return array(array("id" => 11, "chain_id" => 0, "record_type" => "contact", "record_id" => 1), array("id" => 12, "chain_id" => 0, "record_type" => "contact", "record_id" => 2)); }
function ws_assist_decider_may($viewer, $job, $settings, $change, $decision) { return $viewer["id"] !== 8; }
function ws_change_types() { return array("contact" => array("right" => "")); }
function ws_change_allowed($viewer, $type, $id) { return ($viewer["id"] !== 5) || ($id !== $GLOBALS["shut"]); }
$shut = 0;
$look = function ($reader = 6) { $out = array(); foreach (ws_assist_decide_entries(array("id" => $reader), $GLOBALS["job"], array(11 => array(), 12 => array("record_gone" => true))) as $entry) { $out[] = array($entry["can_apply"], $entry["can_dismiss"], $entry["held"]); } return $out; };
$out = array("fine" => $look());
$gone = array(5); $out["gone"] = $look(); $out["gone, a reader"] = $look(8); $gone = array();
$left = array(5); $out["left the channel"] = $look(); $left = array();
$shut = 1; $out["no right"] = $look();
echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array(array(true, true, ''), array(false, true, '')), $ran['fine'] ?? $ran, 'a record that is gone says so itself');
		pg_assert_same(array(false, true, 'The person the flow runs for is gone.'), $ran['gone'][0]);
		pg_assert_same(array(false, false, 'The person the flow runs for is gone.'), $ran['gone, a reader'][0]);
		pg_assert_same(array(false, true, 'The person the flow runs for cannot write in the channel.'), $ran['left the channel'][0]);
		pg_assert_same(array(false, true, 'The person the flow runs for may not change this record.'), $ran['no right'][0]);
	}

	$change = array('id' => 7, 'status' => 'pending', 'error' => '');
	$row = ws_assist_card_change_row('waiting', 'Page', 'page', $change, array('can_apply' => false, 'can_dismiss' => true, 'held' => 'The person the flow runs for is gone.'), false);
	pg_assert_same(array('diff', 'dismiss'), $row['buttons']);
	pg_assert_same('The person the flow runs for is gone.', $row['line']);
}

// Such a row, and one whose record is gone, waits for no other person.
function test_workspace_assist_deciders_days_foot_counts_who_else_is_waited_for()
{
	$job = array('id' => 1, 'status' => 'waiting', 'outcome' => '', 'mode' => 'one', 'config' => '{}', 'log' => '', 'created_at' => 1000, 'started_at' => 1000, 'finished_at' => 0, 'decide_until' => 0);
	$others = function ($second, $decides = true) use ($job) {
		$changes = array();
		$entries = array();

		foreach (array(101 => array('can_apply' => $decides), 102 => $second) as $id => $entry) {
			$changes[] = array('id' => $id, 'record_type' => 'page', 'record_id' => $id, 'status' => 'pending', 'error' => '');
			$entries[$id] = $entry + array('id' => $id, 'type_label' => 'Page', 'status' => 'pending', 'can_apply' => false, 'can_dismiss' => $decides, 'blocked' => 'The record is gone.');
		}

		$reader = array('told' => true, 'sees' => array('page' => true), 'may_stop' => true, 'run_url' => '', 'actor' => 'Ada', 'stopped_by' => '', 'waits_for' => 'Bo, Cem');

		return ws_assist_card_data($job, array(), $changes, $entries, $reader, 2000)['foot']['others'];
	};

	pg_assert_same('1 of them wait for another person.', $others(array()), 'approved already');
	pg_assert_same('', $others(array('record_gone' => true)));
	pg_assert_same('', $others(array('held' => 'The person the flow runs for is gone.')));
	pg_assert_same('Waiting for Bo, Cem to decide.', $others(array('record_gone' => true), false), 'who decides nothing');
}

// "Apply none" holds a change everybody approved until the others are decided:
// nobody is waited for on its row, so the card's foot does not count it.
function test_workspace_assist_deciders_days_an_approved_change_waits_for_nobody()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_decide_routed', 'ws_assist_approvals_of', 'ws_assist_approvals_need', 'ws_assist_approvals_label', 'ws_assist_decide_entries', 'ws_assist_decide_actor_refusal'), '
function db_items($sql) { return array(array("id" => 11, "chain_id" => 0, "record_type" => "contact", "record_id" => 1), array("id" => 12, "chain_id" => 0, "record_type" => "contact", "record_id" => 2)); }
function ws_assist_decider_may($viewer, $job, $settings, $change, $decision) { return true; }
function ws_change_types() { return array("contact" => array("right" => "")); }
function ws_change_allowed($viewer, $type, $id) { return true; }
$yes = function ($id, $by) { return array("kind" => "approved", "at" => 1, "values" => array("change" => $id, "by" => $by)); };
$settings = settings("all", array(6, 7));
$look = function (array $log) { $GLOBALS["log"] = $log; $out = array(); foreach (ws_assist_decide_entries(array("id" => 6), $GLOBALS["job"], array(11 => array(), 12 => array())) as $entry) { $out[] = $entry["waits_job"]; } return $out; };
echo json_encode(array($look(array($yes(11, 6))), $look(array($yes(11, 6), $yes(11, 7)))));');

	if ($ran !== null) {
		pg_assert_same(array(array(false, false), array(true, false)), $ran, 'one of two yeses, both');
	}
}

// The end of the time says how many proposals it did write: one whose record
// changed meanwhile, or that could not be written and is closed, is none.
function test_workspace_assist_deciders_days_end_counts_what_it_wrote()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');

	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_decide_apply'), '
function ws_assist_deciding($on) {} function ws_assist_applying($on) {} function ws_keeper_rhythm_pressed($by) {} function ws_assist_job_settle($id) { $GLOBALS["log"][] = "settled"; }
function ws_keeper_words_pages($rows) { return array(); } function ws_keeper_words_within($job, $pages, $do) { return $do(); } function db_item($sql) { return array(); }
function ws_change_apply($viewer, $id, $by_app) { return array("ok" => $id !== 11, "error" => ($id === 11) ? "The record changed." : ""); }
$out = array(); foreach (array(array(11, 12, 13), array(11)) as $ids) { $log = array(); ws_assist_decide_apply($job, $ids, "assist", 0); $out[] = $log; } echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array(array('kind' => 'decided', 'values' => array('applied_on_close' => 2)), 'settled'), $ran[0] ?? $ran, 'before the job ends');
		pg_assert_same(array('settled'), $ran[1], 'nothing written, nothing said');
	}

	$became = function ($change, $status) {
		return array('kind' => 'decided', 'values' => array('change' => $change, 'status' => $status));
	};
	$end = ws_assist_decided_by(array($became(11, 'stale'), $became(12, 'applied'), array('kind' => 'decided', 'values' => array('applied_on_close' => 1))), 1);
	pg_assert_same(array(1, true), array($end['applied'], $end['failed']));
	pg_assert_true(ws_assist_decided_by(array($became(11, 'stale')), 1)['failed'], 'though nobody approved it');
	pg_assert_same(false, strpos(pg_test_function_source('ws_assist_decide_close'), 'applied_on_close'));
}

// A change approved but refused by its record names who approved it, not the
// person it was to be written for.
function test_workspace_assist_deciders_days_refused_change_names_the_approver()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_decide_apply'), '
function ws_assist_deciding($on) {} function ws_assist_applying($on) {} function ws_keeper_rhythm_pressed($by) {} function ws_assist_job_settle($id) {}
function ws_keeper_words_pages($rows) { return array(); } function ws_keeper_words_within($job, $pages, $do) { return $do(); } function db_item($sql) { return array(); }
function db($sql) { $GLOBALS["ran"][] = preg_replace("/\s+/", " ", $sql); }
function ws_change_apply($viewer, $id, $by_app) { return array("ok" => false, "error" => $GLOBALS["error"]); }
$out = array(); foreach (array("The record changed.", "Somebody has already decided about this proposal.") as $error) { $ran = array(); ws_assist_decide_apply($job, array(11), false, 6); $out[] = $ran; } echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array("UPDATE ws_ai_changes SET decided_by = '6' WHERE id = '11' AND status IN ('stale', 'failed')"), $ran[0] ?? $ran);
		pg_assert_same(array(), $ran[1], 'decided by somebody else');
	}
}

// "One of them is enough": a person who can no longer decide is not among
// those the card waits for, while somebody else can.
function test_workspace_assist_deciders_days_waits_for_who_can_decide()
{
	$ran = workspace_assist_deciders_days_test_run(array('ws_assist_approvals_of', 'ws_assist_decide_waits_for'), '
$who = function () { return ws_assist_decide_waits_for($GLOBALS["job"], array(11)); };
$settings = settings("one"); $out = array($who()); $gone = array(7); $left = array(9); $out[] = $who(); $left = array(6, 9); $out[] = $who();
$settings = settings("all"); $out[] = $who(); echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array('Bo, Cem, Dana', 'Bo', 'Bo, Cem, Dana', 'Bo, Cem, Dana'), $ran, 'all; one disabled and one out of the channel; nobody left; everyone has to approve');
	}
}
