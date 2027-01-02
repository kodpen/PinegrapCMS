<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a change whose write was cut half way, in the answers given for
 * many at once: "Approve all" on the assistant's card
 * (includes/workspace/assist_card.php) and a set's "Apply all" in the Studio
 * (includes/designer_ai.php) leave it waiting, the card says why, and it is
 * approved on its own row, which ends its mark.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

const WORKSPACE_ASSIST_CUT_APPROVE_SAYS = 'the work was cut off while it was being written, so check what stands there first';

function workspace_assist_cut_approve_line($change, $kind = 'not_applied', $values = array('why' => 'cut'))
{
	return array('t' => 1, 'kind' => $kind, 'values' => array('change' => $change) + $values, 'tokens' => 0, 'item' => 0);
}

function workspace_assist_cut_approve_job($lines, $fields = array())
{
	return $fields + array('id' => 1, 'status' => 'waiting', 'outcome' => '', 'mode' => 'one', 'config' => '{}', 'log' => implode("\n", array_map('ws_assist_log_line', $lines)),
		'created_at' => 1000, 'started_at' => 1000, 'finished_at' => 0, 'decide_until' => 0);
}

// The card of a job with the pending changes 11, 12 and 13.
function workspace_assist_cut_approve_card($job, $entry = array())
{
	$changes = array();
	$entries = array();

	foreach (array(11, 12, 13) as $id) {
		$changes[] = array('id' => $id, 'record_type' => 'page', 'record_id' => $id, 'status' => 'pending', 'error' => '');
		$entries[$id] = ($entry[$id] ?? array()) + array('id' => $id, 'type_label' => 'Page', 'status' => 'pending', 'can_apply' => true, 'can_dismiss' => true);
	}

	return ws_assist_card_data($job, array(), $changes, $entries, array('told' => true, 'sees' => array('page' => true), 'may_stop' => true, 'run_url' => '', 'actor' => 'Ada', 'stopped_by' => ''), 2000);
}

// One cut and two clean changes of one request: "Approve all" applies the
// two, the third waits and is approved on its own. The functions that decide
// are the product's; what a single approval does is one row and its log line.
function test_workspace_assist_cut_approve_all_applies_the_clean_ones()
{
	$code = '';

	foreach (array('ws_assist_decide_all', 'ws_assist_decide_all_takes', 'ws_assist_decide_all_listed', 'ws_assist_decide_each', 'ws_assist_decided_as', 'ws_assist_bulk_wrote_nothing', 'ws_assist_decide_all_text', 'ws_assist_card_plural', 'ws_assist_cut_left_text',
		'ws_assist_cut_ids', 'ws_assist_log_lines', 'ws_assist_log_line', 'ws_assist_second_aside_ids') as $function) {
		$code .= preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_function_source($function)) . "\n";
	}

	$ran = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
$pdo = pg_test_sqlite(array("IF" => function ($if, $then, $else) { return $if ? $then : $else; }));
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT, record_type TEXT, action TEXT, fields TEXT, snapshot TEXT, status TEXT)");
function lang($text) { if (!is_array($text)) { return $text; } $out = $text["string"]; foreach (array_values((array) $text["vars"]) as $i => $var) { $out = str_replace(array("{var:" . ($i + 1) . "}", "{suffix:" . ($i + 1) . "}"), array($var, ($text["suffix"][$i] ?? ((array) ($text["suffix"] ?? array()))[0] ?? "")), $out); } return $out; }
function db_items($sql) { return $GLOBALS["pdo"]->query(str_replace("IF(action = \'bulk\', snapshot, \'\')", "\'\'", $sql))->fetchAll(PDO::FETCH_ASSOC); }
function ws_assist_job($id) { return $GLOBALS["job"]; }
function ws_channel($id) { return array("id" => $id); }
function ws_can_read_channel($viewer, $channel) { return true; }
function ws_change_person_only($type) { return false; }
function ws_change_types() { return array(); }
function ws_change_row_asks_always($row, $types) { return false; }
function ws_assist_change_fields($change) { return array(); }
function ws_assist_decide_waits($job) { return ""; }
function ws_change_apply_check($viewer, $id) { return array("ok" => !in_array($id, $GLOBALS["shut"], true)); }
function ws_change_dismiss_check($viewer, $id) { return array("ok" => true); }
function decide($id, $status, $kind) {
	$GLOBALS["pdo"]->exec("UPDATE ws_ai_changes SET status = \'" . $status . "\' WHERE id = " . $id);
	$GLOBALS["job"]["log"] .= "\n" . ws_assist_log_line(array("t" => 2, "kind" => $kind, "values" => array("change" => $id, "by" => 5), "tokens" => 0, "item" => 0));
	return array("ok" => true, "error" => "", "waiting" => false);
}
function ws_change_apply($viewer, $id) { return decide($id, "applied", "approved"); }
function ws_change_dismiss($viewer, $id) { return decide($id, "dismissed", "declined"); }
function ws_assist_decide_change($viewer, $id, $decision) { return ($decision === "apply") ? ws_change_apply($viewer, $id) : ws_change_dismiss($viewer, $id); }
' . $code . '
$begin = function () {
	$GLOBALS["shut"] = array();
	$GLOBALS["pdo"]->exec("DELETE FROM ws_ai_changes");
	foreach (array(11, 12, 13) as $id) { $GLOBALS["pdo"]->exec("INSERT INTO ws_ai_changes VALUES (" . $id . ", 1, \'page\', \'update\', \'{}\', \'\', \'pending\')"); }
	$GLOBALS["job"] = array("id" => 1, "channel_id" => 3, "message_id" => 30, "config" => "{}", "log" => ws_assist_log_line(array("t" => 1, "kind" => "not_applied", "values" => array("change" => 12, "why" => "cut"), "tokens" => 0, "item" => 0)));
};
$press = function ($decision = "apply", $listed = "11,12,13") {
	$answer = ws_assist_decide_all(array("id" => 5), 1, $decision, $listed);
	return array(array_column(db_items("SELECT status FROM ws_ai_changes ORDER BY id"), "status"), $answer["done"], $answer["left"], $answer["cut"], $answer["text"]);
};
$out = array();
$begin(); $out["all"] = $press(); $out["again"] = $press();
ws_change_apply(array("id" => 5), 12); $out["alone"] = array_column(db_items("SELECT status FROM ws_ai_changes ORDER BY id"), "status");
$begin(); $out["no list"] = $press("apply", null);
$begin(); $out["approved once"] = (function () use ($press) { $GLOBALS["job"]["log"] .= "\n" . ws_assist_log_line(array("t" => 2, "kind" => "approved", "values" => array("change" => 12, "by" => 6), "tokens" => 0, "item" => 0)); return $press(); })();
$begin(); $shut = array(12); $out["not theirs"] = $press();
$begin(); $out["dismiss"] = $press("dismiss");
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	$left = '1 left out: cut off while being written, to be approved on its own row.';
	pg_assert_same(array(array('applied', 'pending', 'applied'), 2, 0, 1, '2 changes applied. ' . $left), $ran['all'] ?? $ran);
	pg_assert_same(array('applied', 'pending', 'applied'), $ran['again'][0], 'a second press leaves it too');
	pg_assert_same(1, $ran['again'][3]);
	pg_assert_same(array('applied', 'applied', 'applied'), $ran['alone']);
	pg_assert_same($ran['all'], $ran['no list'], 'a caller that names no changes');
	pg_assert_same(array(array('applied', 'applied', 'applied'), 3, 0, 0, '3 changes applied.'), $ran['approved once'], 'a person approved it, others still to come');
	pg_assert_same(array(1, 0), array($ran['not theirs'][2], $ran['not theirs'][3]), 'left for who may approve it');
	pg_assert_same(array(array('dismissed', 'dismissed', 'dismissed'), 3), array_slice($ran['dismiss'], 0, 2), 'setting aside writes nothing');
}

function test_workspace_assist_cut_approve_mark_ends_with_the_approval()
{
	$ids = function ($lines) {
		return array_keys(ws_assist_cut_ids(workspace_assist_cut_approve_job($lines)));
	};
	$cut = workspace_assist_cut_approve_line(12);

	pg_assert_same(array(), ws_assist_cut_ids(array('log' => null)));
	pg_assert_same(array(12, -4), $ids(array($cut, workspace_assist_cut_approve_line(-4))), 'a page design by a number of its own');
	pg_assert_same(array(), $ids(array($cut, workspace_assist_cut_approve_line(12, 'approved', array('by' => 5)))));
	pg_assert_same(array(), $ids(array($cut, workspace_assist_cut_approve_line(12, 'not_applied', array('waits' => 1)))), 'approved, held by something else');
	pg_assert_same(array(12), $ids(array($cut, workspace_assist_cut_approve_line(11, 'approved', array('by' => 5)))), 'the approval of another');
	pg_assert_same(array(12), $ids(array(workspace_assist_cut_approve_line(12, 'approved', array('by' => 5)), $cut)), 'cut after it was approved');
}

// The line is the only mark, so a long log never loses it.
function test_workspace_assist_cut_approve_mark_outlives_a_long_log()
{
	$log = array(workspace_assist_cut_approve_line(12));

	for ($i = 1; $i <= WS_ASSIST_LOG_LINES + 5; $i++) {
		$log[] = workspace_assist_cut_approve_line($i + 100, 'decided', array('status' => 'applied'));
	}

	$log = ws_assist_log_add($log, 'ended', array('outcome' => 'changed'), 0, 0, 4);
	pg_assert_same(array(12 => true), ws_assist_cut_ids(workspace_assist_cut_approve_job($log)));
}

// It is written before the change waits again: "Approve all" pressed between
// the two would take a cut change for a clean one.
function test_workspace_assist_cut_approve_mark_is_written_first()
{
	$source = pg_test_function_source('ws_assist_finish_turn_back');
	pg_assert_true(strpos($source, "'why' => 'cut'") < strpos($source, "SET status = 'pending'"));
}

function test_workspace_assist_cut_approve_card_says_it()
{
	$card = workspace_assist_cut_approve_card(workspace_assist_cut_approve_job(array(workspace_assist_cut_approve_line(12))));
	$html = ws_assist_card_html($card);
	$lines = array_column($card['rows'], 'line');

	pg_assert_same(array(2, 1, 3, ''), array($card['foot']['approve'], $card['foot']['cut'], $card['foot']['dismiss'], $card['foot']['others']));
	pg_assert_same(array(false, true, false), array_map(function ($line) { return strpos($line, WORKSPACE_ASSIST_CUT_APPROVE_SAYS) !== false; }, $lines));
	pg_assert_same(array('diff', 'apply', 'dismiss'), $card['rows'][1]['buttons'], 'approved on its own row');
	pg_assert_contains('data-count="2" data-cut="1 left out: cut off while being written, to be approved on its own row."', $html);

	// The job's record says it in the same words.
	pg_assert_contains(WORKSPACE_ASSIST_CUT_APPROVE_SAYS, ws_assist_cut_says());
	pg_assert_contains("'cut' => ws_assist_cut_says()", pg_test_function_source('ws_assist_record_sentence'));

	$card = workspace_assist_cut_approve_card(workspace_assist_cut_approve_job(array()));
	pg_assert_same(array(3, 0), array($card['foot']['approve'], $card['foot']['cut']));
	pg_assert_same(false, strpos(ws_assist_card_html($card), 'data-cut'));

	// Nothing but cut ones: no "Approve all", and nobody else is waited for.
	$card = workspace_assist_cut_approve_card(workspace_assist_cut_approve_job(array_map('workspace_assist_cut_approve_line', array(11, 12, 13))));
	pg_assert_same(array(0, 3, ''), array($card['foot']['approve'], $card['foot']['cut'], $card['foot']['others']));
	pg_assert_same(false, strpos(ws_assist_card_html($card), 'apply-all'));
}

function test_workspace_assist_cut_approve_page_design_row()
{
	$row = ws_assist_design_card_row('Home', array('id' => -4, 'status' => 'pending', 'error' => '', 'cut' => true));
	pg_assert_contains(WORKSPACE_ASSIST_CUT_APPROVE_SAYS, $row['line']);
	$row = ws_assist_design_card_row('Home', array('id' => -4, 'status' => 'pending', 'error' => '', 'cut' => false));
	pg_assert_same(false, strpos($row['line'], WORKSPACE_ASSIST_CUT_APPROVE_SAYS));
}

// The end of the decision time applies none of them by itself.
function test_workspace_assist_cut_approve_time_end_leaves_it()
{
	$source = pg_test_function_source('ws_assist_decide_close');
	pg_assert_same(2, substr_count($source, "=== 'apply') && !ws_assist_cut_once(\$job, (int) \$change['id'])"), 'a change and a page design');
}

// The Studio's "Apply all" over the designs of one request.
function test_workspace_assist_cut_approve_studio_set()
{
	$ran = pg_test_php_run('
function lang($text) { return $text; }
function pg_design_ai_workspace() { return $GLOBALS["workspace"]; }
function pg_design_ai_job_id($row) { return $row["job"]; }
function pg_design_ai_proposal_component_id($row) { return 0; }
function pg_design_ai_apply_to_page($user, $id) { $GLOBALS["applied"][] = $id; return array("ok" => true, "code" => "applied"); }
function _pg_dai_set_action($user, $request, $statuses, $run) { return pg_design_ai_set_run($GLOBALS["rows"], $statuses, $run); }
function ws_assist_job($id) { return array("log" => $GLOBALS["log"]); }
' . pg_test_function_source('ws_assist_log_lines') . pg_test_function_source('ws_assist_cut_ids') . pg_test_function_source('ws_assist_cut_once') . pg_test_function_source('pg_design_ai_set_run') . pg_test_function_source('pg_design_ai_set_apply') . '
$log = ' . var_export(ws_assist_log_line(workspace_assist_cut_approve_line(-4)), true) . ';
$out = array();
foreach (array(array(true, 1), array(true, 0), array(false, 1)) as $case) {
	$workspace = $case[0]; $applied = array(); $rows = array();
	foreach (array(3, 4, 5) as $id) { $rows[] = array("id" => $id, "page_id" => $id, "status" => "pending", "job" => $case[1]); }
	$out[] = array(pg_design_ai_set_apply(array(), 1)["counts"], $applied);
}
echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array('applied' => 2, 'cut' => 1), $ran[0][0] ?? $ran);
		pg_assert_same(array(3, 5), $ran[0][1]);
		pg_assert_same(array(3, 4, 5), $ran[1][1], 'a person\'s own request has no job');
		pg_assert_same(array(3, 4, 5), $ran[2][1], 'no Workspace, no job');
	}
}
