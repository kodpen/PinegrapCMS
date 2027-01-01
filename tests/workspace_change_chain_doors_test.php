<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A step of a chain of proposed changes is applied by the chain alone: every
 * road that applies one proposal, or many, refuses it and leaves it waiting
 * for the person who asked. The roads run as they are written over a
 * database in memory (tests/helpers/change_chain_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/change_chain_scene.php');

// Two steps of one chain (1 and 2) and a proposal of its own (3), all of the
// job 5 and the request 1; then $road, and which of the three were applied.
function workspace_change_chain_doors_test_road($road)
{
	return pg_test_change_chain(<<<'SCENE'
db("INSERT INTO records (id, kind, title) VALUES (20, 'visit', 'A'), (21, 'visit', 'A'), (22, 'visit', 'A')");
foreach (array(20 => 1, 21 => 2, 22 => 0) as $id => $position) {
	db("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, record_id, fields, assist_job_id, chain_id, chain_position)
		VALUES (1, 3, 9, 1, 'visit', $id, '[{\"name\":\"title\",\"from\":\"A\",\"to\":\"B\"}]', 5, " . ($position ? 1 : 0) . ", $position)");
}
function ws_change_decision_text() { return array('body' => 'Changed.', 'lines' => array()); }
function ws_off_sale_facts_after() { return null; }
function ws_off_sale_said($facts) { return ''; }
function ws_agent_undo_reverse($change, $types) { return null; }
function ws_change_proposer($change) { return ''; }
function ws_change_maker($change) { return 'Claude'; }
function ws_agent_undo_ready() { return true; }
function ws_agent_tier_allows($allowed, $tier) { return true; }
function ws_channel_agent_tier_of($channel, $agent) { return 3; }
function ws_bulk_work_row_is($row) { return false; }
function ws_talk_leave_may() { return true; }
function ws_assist_job($id) { return array('id' => $id, 'status' => 'waiting', 'actor_id' => 1, 'channel_id' => 3, 'message_id' => 9, 'config' => '{}', 'log' => ''); }
function ws_assist_job_settings($job) { return array('on_close' => 'apply', 'partial' => 'some', 'deciders' => array()); }
function ws_assist_change_fields($change) { return array('title'); }
function ws_assist_change_tier($type, $action, $fields) { return 1; }
function ws_assist_gate() { return 'apply'; }
function ws_assist_pn_held_why() { return ''; }
function ws_keeper_job_stop() { return ''; }
function ws_keeper_check_stop() { return ''; }
require_once PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php';
function ws_assist_second_did_job($config) { return false; }
function ws_assist_second_close_filter($pending, $config) { return $pending; }
function ws_assist_design_set_aside($job, $why) { return 0; }
function ws_assist_design_rows($ids) { return array(); }
function ws_assist_second_aside_ids($config) { return array(); }
function ws_assist_applying($on = null) { return false; }
function ws_assist_deciding($on = null) { return false; }
function ws_assist_decide_written($on) { }
function ws_assist_job_settle($id) { }
function ws_assist_log($id, $kind, $more = array()) { $GLOBALS['job_log'][] = $kind; }
function ws_assist_decide_all_text() { return ''; }
function ws_keeper_rhythm_pressed() { return 0; }
function ws_ai_viewer($id) { return array('id' => $id, 'role' => 0); }
take('agent_tiers', array('ws_agent_applies_at_once', 'ws_agent_apply_within_tier'));
take('assistant_talk_leave', array('ws_talk_leave_row_may', 'ws_talk_leave_may', 'ws_talk_leave_standing', 'ws_talk_leave_apply'));
take('assist_deciders', array('ws_assist_decide_apply', 'ws_assist_decide_close', 'ws_assist_close_plan'));
take('assist_card', array('ws_assist_decide_all', 'ws_assist_decide_each'));
take('assist_jobs', array('ws_assist_bulk_wrote_nothing'));
take('assist_jobs', array('ws_assist_apply_at_once'));
$rows = db_items("SELECT * FROM ws_ai_changes ORDER BY id");
SCENE
		. "\n" . $road . "\n" . 'return array_map("intval", array_column(db_items("SELECT id, status = \'applied\' AS done FROM ws_ai_changes ORDER BY id"), "done", "id"));');
}

// The road applies the proposal of its own ($alone: 1) or nothing (0), and
// never a step.
function workspace_change_chain_doors_test_refused($road, $alone, $what)
{
	$ran = workspace_change_chain_doors_test_road($road);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(1 => 0, 2 => 0, 3 => $alone), $ran['out'], $what);
	pg_assert_same($alone, count($ran['did']), $what . ': nothing of the chain is written');
}

function test_workspace_change_chain_doors_the_cards_apply()
{
	workspace_change_chain_doors_test_refused('foreach ($rows as $row) { ws_change_apply($me, $row["id"]); }', 1, 'a press on one card');
}

function test_workspace_change_chain_doors_applied_at_once_whatever_is_handed_on()
{
	workspace_change_chain_doors_test_refused('foreach ($rows as $row) { ws_change_apply($me, $row["id"], true, array(), (int) $row["chain_id"]); }', 1, 'a tier that names the chain');
	workspace_change_chain_doors_test_refused('foreach ($rows as $row) { ws_change_apply($me, $row["id"], "assist", array(), (int) $row["chain_id"]); }', 1, 'a job that names the chain');
}

function test_workspace_change_chain_doors_an_agents_tier()
{
	// One step among the answer's changes: the answer waits for the person.
	workspace_change_chain_doors_test_refused('ws_agent_apply_within_tier($me, 1, "ai", ws_channel(3));', 0, 'the tier of an agent');
}

function test_workspace_change_chain_doors_a_talks_leave()
{
	workspace_change_chain_doors_test_refused('ws_talk_leave_apply($me, $rows);', 1, 'the leave of a talk');
}

function test_workspace_change_chain_doors_an_assistants_job()
{
	workspace_change_chain_doors_test_refused('foreach ($rows as $row) { ws_assist_apply_at_once(ws_assist_job(5), $me, $row, 0); }', 1, 'a job that applies by itself');
	workspace_change_chain_doors_test_refused('ws_assist_decide_apply(ws_assist_job(5), array(1, 2, 3), "assist", 0);', 1, 'the approvals of a job');
	workspace_change_chain_doors_test_refused('ws_assist_decide_close(ws_assist_job(5));', 1, 'the end of the time to decide');
}

// A step was never the job's to apply, so its log has no "not applied" for it.
function test_workspace_change_chain_doors_a_jobs_log_says_nothing_of_a_step()
{
	$ran = workspace_change_chain_doors_test_road('foreach (array($rows[0], $rows[1]) as $row) { ws_assist_apply_at_once(ws_assist_job(5), $me, $row, 0); } return $GLOBALS["job_log"] ?? array();');

	if ($ran !== null) {
		pg_assert_same(array(), $ran['out']);
	}
}

function test_workspace_change_chain_doors_approve_all()
{
	workspace_change_chain_doors_test_refused('ws_assist_decide_all($me, 5, "apply");', 1, 'Approve all on a work card');
}

// Each road asks about the chain itself too, not only the apply it ends in.
function test_workspace_change_chain_doors_the_tier_and_the_leave_ask_first()
{
	$ran = workspace_change_chain_doors_test_road('return array_map(function ($row) { return array(ws_agent_applies_at_once(array($row), 3), ws_talk_leave_row_may($row)); }, $rows);');

	if ($ran !== null) {
		pg_assert_same(array(array(false, false), array(false, false), array(true, true)), $ran['out']);
	}
}

function test_workspace_change_chain_doors_one_step_is_not_set_aside()
{
	$ran = workspace_change_chain_doors_test_road('return array_map(function ($row) use ($me) { return ws_change_dismiss_check($me, $row["id"])["ok"]; }, $rows);');

	if ($ran !== null) {
		pg_assert_same(array(false, false, true), $ran['out']);
	}
}

function test_workspace_change_chain_doors_nobody_elses_press()
{
	$ran = pg_test_change_chain('$ids = propose(array(array("type" => "order", "id" => 7, "fields" => array("title" => "B")), array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7))));
		return array(press($ids[0], "step", 1, array(), 2), press($ids[0], "leave", 1, array(), 2), press(0, "step", 1), steps());');

	if ($ran === null) {
		return;
	}

	$no = array('Only the person who asked can apply these steps.', null, null);
	pg_assert_same(array($no, $no, $no, array(1 => 'pending', 2 => 'pending')), $ran['out'], 'another person applies and closes nothing');
	pg_assert_same(array(), $ran['did']);
}

function test_workspace_change_chain_doors_a_card_offers_nothing_on_a_step()
{
	$ran = pg_test_change_chain(<<<'SCENE'
propose(array(array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7)), array("type" => "visit", "id" => "step:1", "fields" => array("place" => "Hall"))));
$entry = array("status" => "pending", "asker" => "Ann", "can_apply" => true, "can_dismiss" => true, "no_right" => true, "can_undo" => true, "choices_html" => "<input>");
$rows = db_items("SELECT * FROM ws_ai_changes ORDER BY id");
return ws_change_chain_entries($rows, array(9 => array(array("id" => 1) + $entry, array("id" => 2) + $entry, array("id" => 77) + $entry)))[9];
SCENE
	);

	if ($ran === null) {
		return;
	}

	list($first, $second, $other) = $ran['out'];

	foreach (array($first, $second) as $index => $entry) {
		pg_assert_same(array(false, false, '', true), array($entry['can_apply'], $entry['can_dismiss'], $entry['choices_html'], $entry['alone']));
		pg_assert_contains('Step ' . ($index + 1) . ' of 2.', $entry['blocked']);
	}

	pg_assert_same(array(false, true), array($first['can_undo'], $second['can_undo']), 'the first is what the second stands on');
	pg_assert_same(array(true, true, '<input>'), array($other['can_apply'], $other['can_dismiss'], $other['choices_html']), 'a change of its own keeps its buttons');
}

function test_workspace_change_chain_doors_the_panels_action_is_the_one_press()
{
	$press = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && preg_match('/(?<!function )ws_change_chain_act\(\$/', (string) file_get_contents($file->getPathname()))) {
			$press[] = $file->getFilename();
		}
	}

	pg_assert_same(array('actions.php'), $press, 'no application, flow, job or scheduled run presses a chain');
}
