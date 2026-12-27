<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the inbox and bell line of an approval request
 * (ws_approval_inbox_describe() in includes/workspace/approvals.php): a
 * request its reader answered asks them no more, and a closed one names who
 * decided, never whoever asked.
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

// The lines of one request, in a process of its own. Ada (5) asks Bo (6) and
// Cem (7); $looks: name => reader, kind, actor, approval's columns, answers
// (user_id or name => decision).
function workspace_approval_line_test_run($looks)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("WS_MESSAGE_MAX", 4000);
class db { public static $con = null; }
function e($text) { return addslashes((string) $text); }
function lang($text) { if (!is_array($text)) { return $text; } $out = $text["string"]; foreach (array_values((array) $text["vars"]) as $i => $var) { $out = str_replace("{var:" . ($i + 1) . "}", $var, $out); } return $out; }
function pg_short_time_text($at) { return "T" . $at; }
function pg_schema_has($table, $column = null) { return true; }
function ws_people($ids) { $all = array(5 => "Ada", 6 => "Bo", 7 => "Cem", 9 => "Dana"); $out = array(); foreach ($ids as $id) { if (isset($all[$id])) { $out[$id] = array("name" => $all[$id]); } } return $out; }
function ws_person_name($id) { return ws_people(array($id))[(int) $id]["name"] ?? ""; }
function ws_approval_guests_ready() { return true; }
function ws_approval_agents_ready() { return true; }
function ws_approval_agent_label($value) { return "@" . $value; }
function ws_row_ahead($kind, $id) { return false; }
$look = array(); $reads = 0;
function ws_approval_of_message($id) { global $look; return $look["approval"]; }
function db_items($sql) { global $look, $reads; $reads++; $rows = array(); foreach ($look["answers"] as $who => $decision) { $rows[] = array("approval_id" => (string) $look["approval"]["id"], "who" => is_int($who) ? "user" : ((strpos($who, "agent") === 0) ? "agent" : "guest"), "user_id" => is_int($who) ? (string) $who : "0", "name" => is_int($who) ? "" : $who, "decision" => $decision, "decided_at" => "0"); } return $rows; }
eval("?>" . str_replace("function ws_approval_of_message(", "function ws_approval_of_message_file(", (string) file_get_contents($pg_dir . "/includes/workspace/approvals.php")));
$out = array();
foreach (json_decode(' . var_export(json_encode($looks), true) . ', true) as $name => $given) {
	$look = $given;
	$look["approval"] += array("id" => 3, "title" => "Price list", "rule" => "any", "created_by" => 5, "closed_by" => 0, "closed_at" => 0, "closes_at" => 0, "outcome" => "open");
	$reads = 0;
	$line = ws_approval_inbox_describe(array("id" => $given["reader"]), array("kind" => $given["kind"], "message_id" => 5, "channel_id" => 1, "actor_id" => $given["actor"]), ws_person_name($given["actor"]), "/");
	$out[$name] = array($line["title"], $line["body"], !empty($line["settled"]), $reads);
}
echo json_encode($out);');
}

function workspace_approval_line_test_look($reader, $kind, $approval, $answers, $actor = 5)
{
	return array('reader' => $reader, 'kind' => $kind, 'actor' => $actor, 'approval' => $approval, 'answers' => $answers);
}

function test_workspace_approval_line_answered_asks_no_more()
{
	$open = array('rule' => 'all');
	$run = workspace_approval_line_test_run(array(
		'asked'    => workspace_approval_line_test_look(6, 'approval_requested', $open, array(6 => 'pending', 7 => 'pending')),
		'answered' => workspace_approval_line_test_look(6, 'approval_requested', $open, array(6 => 'approved', 7 => 'pending', 'Eva' => 'pending')),
		'reminder' => workspace_approval_line_test_look(6, 'approval_reminder', array('rule' => 'all', 'closes_at' => 99), array(6 => 'approved', 7 => 'pending')),
		'the other' => workspace_approval_line_test_look(7, 'approval_reminder', array('rule' => 'all', 'closes_at' => 99), array(6 => 'approved', 7 => 'pending')),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Ada asks you to approve', 'Price list', false, 1), $run['asked'] ?? $run);
	pg_assert_same(array('You approved: Price list', 'Still waiting for: Cem, Eva (customer)', true, 1), $run['answered'] ?? $run);
	pg_assert_same(array('You approved: Price list', 'Still waiting for: Cem', true, 1), $run['reminder'] ?? $run);
	pg_assert_same(array('Your approval is awaited until T99', 'Price list', false, 1), $run['the other'] ?? $run);
}

function test_workspace_approval_line_closed_names_who_decided()
{
	$closed = function ($outcome, $by, $rule = 'any') {
		return array('rule' => $rule, 'closed_at' => 90, 'outcome' => $outcome, 'closed_by' => $by);
	};
	$one = array(6 => 'approved', 7 => 'pending');
	$run = workspace_approval_line_test_run(array(
		'any, another'  => workspace_approval_line_test_look(7, 'approval_requested', $closed('approved', 6), $one),
		'any, reader'   => workspace_approval_line_test_look(6, 'approval_requested', $closed('approved', 6), $one),
		'any, asker'    => workspace_approval_line_test_look(5, 'approval_decided', $closed('approved', 6), $one, 6),
		'all'           => workspace_approval_line_test_look(5, 'approval_decided', $closed('approved', 7, 'all'), array(6 => 'approved', 7 => 'approved'), 7),
		'refused'       => workspace_approval_line_test_look(7, 'approval_reminder', $closed('rejected', 6, 'all'), array(6 => 'rejected', 7 => 'pending')),
		'customer'      => workspace_approval_line_test_look(5, 'approval_decided', $closed('approved', 0), array(6 => 'pending', 'Eva' => 'approved'), 0),
		'agent'         => workspace_approval_line_test_look(5, 'approval_decided', $closed('rejected', 0), array('agent:4' => 'rejected'), 0),
		'time'          => workspace_approval_line_test_look(6, 'approval_requested', $closed('expired', 0, 'all'), $one),
		'taken back'    => workspace_approval_line_test_look(6, 'approval_requested', $closed('withdrawn', 5), $one),
		'closed'        => workspace_approval_line_test_look(5, 'approval_decided', $closed('withdrawn', 9), $one, 9),
		'own flow'      => workspace_approval_line_test_look(5, 'approval_requested', $closed('approved', 5), array(5 => 'approved')),
	));

	if ($run === null) {
		return;
	}

	foreach (array(
		'any, another'  => array('Approved: Price list', 'Bo approved it.', true, 1),
		'any, reader'   => array('Approved: Price list', 'You approved it.', true, 1),
		'any, asker'    => array('Approved: Price list', 'Bo approved it.', false, 1),
		'all'           => array('Approved: Price list', 'Everybody asked approved it: Bo, Cem', false, 1),
		'refused'       => array('Rejected: Price list', 'Bo rejected it.', true, 1),
		'customer'      => array('Approved: Price list', 'Eva (customer) approved it.', false, 1),
		'agent'         => array('Rejected: Price list', '@agent:4 rejected it.', false, 1),
		'time'          => array('Expired without a decision: Price list', 'The deadline passed before it was decided.', true, 1),
		'taken back'    => array('Closed without a decision: Price list', 'Ada took it back.', true, 1),
		'closed'        => array('Closed without a decision: Price list', 'Dana closed it.', false, 1),
		'own flow'      => array('Approved: Price list', 'You approved it.', true, 1),
	) as $name => $line) {
		pg_assert_same($line, $run[$name] ?? $run, $name);
	}
}

// The bell puts a row's sender where a row has neither text nor place: no
// closed request may reach it without a text, whatever is known of its end.
function test_workspace_approval_line_is_never_left_to_the_sender()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');

	foreach (array('approved', 'rejected', 'expired', 'withdrawn') as $outcome) {
		$said = ws_approval_ended_said(array('outcome' => $outcome, 'created_by' => 5, 'closed_by' => 0), array(), 6);
		pg_assert_true(trim($said) !== '', $outcome);
	}

	pg_assert_contains("if ((place === '') && (text === '')) {", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'), 'the stand-in stays for the other rows');
}
