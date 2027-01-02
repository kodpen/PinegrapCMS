<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page designs a "Complete with an assistant" flow box proposes
 * (includes/workspace/assist_design.php): which page tools a job has, what
 * its limit counts, the rows and lines they stand in, and who presses them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The windows' own page tools, less the ones that reach past the page.
function test_workspace_assist_design_tool_kinds()
{
	$kinds = ws_assist_design_tool_kinds();
	$left_out = array('design_details', 'move_to_variables', 'add_site_part', 'add_folder', 'add_form', 'add_page', 'add_capability');

	pg_assert_same(array(), array_values(array_diff(array_keys($kinds), pg_design_ai_tool_names())), 'each is a page tool');
	pg_assert_same(array(), array_diff(pg_design_ai_tool_names(), array_keys($kinds), $left_out), 'a new page tool is given to a job or named here');

	foreach ($kinds as $name => $kind) {
		pg_assert_same(($kind === 'read') ? 'read' : 'propose', ws_assist_trial_tool_kinds()[$name] ?? '', $name . ' in a trial');
	}

	pg_assert_same(array_keys($kinds), ws_assist_reading_groups()['design']['tools']);
}

// The tools come for a page's design, not for a job on its words.
function test_workspace_assist_design_words()
{
	$called = function ($words) {
		return in_array('design', ws_ai_tool_groups_called($words, false, array(), ws_assist_reading_groups()), true);
	};

	pg_assert_true($called('Ana sayfanın tasarımını yaz için yenile'));
	pg_assert_true($called('Redesign the page for the summer sale'));
	pg_assert_same(false, $called('Write a search description for the page'));
}

// Applied by the job itself: taken back for seven days, and only from the page.
function test_workspace_assist_design_undo_open()
{
	$row = array('status' => 'applied', 'applied_to' => 'page', 'steps' => '{"by_job":1,"lines":[]}', 'decided_at' => 1000);

	pg_assert_true(ws_assist_design_undo_open($row, 1000 + WS_AGENT_UNDO_SECONDS));
	pg_assert_same(false, ws_assist_design_undo_open($row, 1001 + WS_AGENT_UNDO_SECONDS), 'the days are over');
	pg_assert_same(false, ws_assist_design_undo_open(array('steps' => '{"lines":["by_job"]}') + $row, 1000), 'a person pressed it: theirs to take back');
	pg_assert_same(false, ws_assist_design_undo_open(array('status' => 'reverted') + $row, 1000));
	pg_assert_same(false, ws_assist_design_undo_open(array('applied_to' => 'editor') + $row, 1000));
}

// What a proposal sets of the page is asked by name before it is written.
function test_workspace_assist_design_fields()
{
	pg_assert_same(array('address', 'title'), ws_assist_design_fields(array(array('op' => 'update', 'node' => 'a', 'text' => 'x'), array('op' => 'page_details', 'address' => 'a'), array('op' => 'page_details', 'title' => 'b', 'address' => 'c'))));
	pg_assert_same(array(), ws_assist_design_fields(null));
}

// Approvals of a page design are counted beside the changes' under its own number.
function test_workspace_assist_design_approvals()
{
	$lines = array(
		array('kind' => 'approved', 'values' => array('change' => 7, 'by' => 3)),
		array('kind' => 'approved', 'values' => array('change' => -7, 'design' => 7, 'by' => 4)),
	);
	pg_assert_same(array(4), ws_assist_approvals_of($lines, -7));
	pg_assert_same(array(3), ws_assist_approvals_of($lines, 7));
	$lines[] = array('kind' => 'not_applied', 'values' => array('change' => -7, 'waits' => 1));
	pg_assert_same(array(), ws_assist_approvals_of($lines, -7), 'a page that could not be written is asked again');

	$row = ws_assist_design_card_row('Home', array('status' => 'pending', 'error' => '', 'approvals' => '1 / 2 approvals (Ada)'));
	pg_assert_same('Page design · decided under this card · 1 / 2 approvals (Ada)', $row['line']);
}

// A page's design is one change of the job's limit, whatever was done to it.
function test_workspace_assist_design_counted()
{
	$state = array('proposals' => array('changes' => array('page:update:4' => array()), 'pages' => array(array('page_id' => 4, 'ops' => array(1, 2, 3)), array('page_id' => 9, 'ops' => array(1)))));

	pg_assert_same(array('page:update:4', 'page_design:update:4', 'page_design:update:9'), array_keys(ws_assist_design_counted($state)));
	pg_assert_same('', ws_assist_change_refusal(ws_assist_design_counted($state), 'page_design:update:9', 3), 'a page in hand goes on');
	pg_assert_true(ws_assist_change_refusal(ws_assist_design_counted($state), 'page_design:update:5', 3) !== '', 'a further page is one too many');
	pg_assert_same(array(), ws_assist_design_counted(array()));

	// A page written out whole does not fit in the room of an answer.
	pg_assert_same(array(8000, 3000), array(ws_ai_step_room(array(), array(array('function' => array('name' => 'page_rewrite')))), ws_ai_step_room(array(), array(array('function' => array('name' => 'read_page'))))));
}

// The guide of the page tools names none a job lacks.
function test_workspace_assist_design_guide()
{
	$guide = ws_assist_design_guide(implode("\n", pg_design_ai_tools_guide()));

	pg_assert_contains('page_set', $guide);

	foreach (array('add_site_part', 'add_page', 'add_form', 'add_folder', 'add_capability', 'design_details', 'move_to_variables') as $name) {
		pg_assert_same(false, strpos($guide, $name), $name);
	}
}

// Rows of the job's changes: the id of another table never meets theirs.
function test_workspace_assist_design_row()
{
	$row = function ($status, $error = '') {
		return ws_assist_design_row(array('id' => '7', 'page_id' => '4', 'status' => $status, 'error' => $error, 'assist_job_id' => '2'));
	};

	pg_assert_same(array(-7, 2, 'page_design', 4, 'pending', ''), array_values(array_slice($row('pending'), 0, 6)));
	pg_assert_same('undone', $row('reverted')['status']);
	pg_assert_same('Closed unanswered.', $row('dismissed', 'Closed unanswered.')['error']);
	pg_assert_same(false, strpos($row('stale', 'op 3: no such node')['error'], 'node'), 'an operation\'s refusal is no line for a person');
	pg_assert_same('page', ws_assist_item_type('page_design'), 'an item of its page');

	$marked = array('id' => 7, 'page_id' => 4, 'status' => 'pending', 'error' => '', 'assist_job_id' => 2, 'steps' => '{"rules_wait":2,"n":1}');
	pg_assert_same(array(0, 2), array($row('pending')['rules_wait'], ws_assist_design_row($marked)['rules_wait']), 'held for a person by the site\'s content rules');
	pg_assert_same('', ws_assist_design_waits_says($row('pending')));
	pg_assert_same('', ws_assist_design_waits_says(array('status' => 'applied') + ws_assist_design_row($marked)), 'said while it waits');

	$counts = ws_assist_counts(array(), array($row('pending'), $row('applied'), $row('reverted'), $row('stale'), $row('dismissed')));
	pg_assert_same(array(5, 1, 2, 1, 1), array($counts['proposed'], $counts['applied'], $counts['rejected'], $counts['pending'], $counts['undone']));
}

// The card counts it, has no button of its own for it and says who it waits for.
function test_workspace_assist_design_card()
{
	$job = array('id' => 2, 'status' => 'waiting', 'mode' => 'single', 'config' => '{}', 'log' => '', 'decide_until' => 0, 'proposed' => 1);
	$items = array(array('id' => 1, 'record_type' => 'page', 'record_id' => 4, 'title' => 'Home', 'status' => 'proposed'));
	$design = ws_assist_design_row(array('id' => 7, 'page_id' => 4, 'status' => 'pending', 'error' => '', 'assist_job_id' => 2));
	$waits = 'The page design waits for somebody who may change the page.';
	$card = function ($may, $changes) use ($job, $items) {
		return ws_assist_card_data($job, $items, $changes, array(), array('sees' => array('page' => true), 'closed' => array(), 'actor' => 'Ayşe', 'design' => $may), 100);
	};

	$told = $card('', array($design));
	pg_assert_same(array('Home', 'Page design · decided under this card', array(), 0), array($told['rows'][0]['title'], $told['rows'][0]['line'], $told['rows'][0]['buttons'], $told['rows'][0]['change']));
	pg_assert_same('', $told['foot']['others'], 'they press it under the card');
	pg_assert_same(0, $told['foot']['approve']);

	pg_assert_same($waits, $card($waits, array($design))['foot']['others']);

	$change = array('id' => 3, 'record_type' => 'page', 'record_id' => 4, 'status' => 'pending', 'error' => '', 'fields' => '');
	pg_assert_same('Waiting for Ayşe to decide. ' . $waits, $card($waits, array($change, $design))['foot']['others']);
	pg_assert_same('Waiting for Ayşe to decide.', $card('', array($change, $design))['foot']['others']);
}

function test_workspace_assist_design_told()
{
	$row = array('status' => 'pending', 'decided_by' => 0, 'error' => '');

	pg_assert_same('It waits for somebody who may change the page.', ws_assist_design_told($row, false));
	pg_assert_same('', ws_assist_design_told($row, true));
	pg_assert_same('Only the people the job names decide on this change.', ws_assist_design_told($row, false, true));
	pg_assert_same('Closed unanswered.', ws_assist_design_told(array('status' => 'dismissed', 'error' => 'Closed unanswered.') + $row, false));
	pg_assert_same('', ws_assist_design_told(array('status' => 'dismissed', 'decided_by' => 5) + $row, false), 'the screen names who set it aside');
}

// Words written before a design was decided say so once it is.
function test_workspace_assist_design_summary()
{
	$row = array('status' => 'pending', 'summary' => 'The change waits as a proposal for the page.');

	pg_assert_same($row['summary'], ws_assist_design_summary($row), 'true while it waits');

	foreach (array('applied', 'reverted', 'dismissed', 'stale') as $status) {
		pg_assert_same("Written when it was proposed:\n" . $row['summary'], ws_assist_design_summary(array('status' => $status) + $row), $status);
		pg_assert_same('', ws_assist_design_summary(array('status' => $status, 'summary' => '')), 'no line over nothing');
	}

	$map = pg_test_function_source('pg_design_ai_proposals_map');
	pg_assert_true(strpos($map, "\$item['summary'] = ws_assist_design_summary(\$row);") !== false, 'the workspace shows it under the card');
}

// A box may not wait for people none of whom designs pages, asked as it is
// published and never as it runs.
function test_workspace_assist_design_publish_refusal()
{
	$viewer = array('id' => 5, 'role' => 1);
	pg_assert_same('', ws_assist_design_publish_refusal($viewer, array('areas' => array('page_design' => 'propose'))), 'the box names nobody');
	pg_assert_same('', ws_assist_design_publish_refusal($viewer, array('areas' => array('page_design' => 'read'), 'deciders' => array('kind' => 'chosen', 'ids' => array(6)))), 'nothing is proposed');
	pg_assert_contains('ws_assist_design_publish_refusal($viewer', pg_test_function_source('ws_flow_publish_check'));
	pg_assert_same(false, strpos(pg_test_function_source('ws_step_assist_check'), 'ws_assist_design_publish_refusal'), 'a run is not stopped');
}

// The gate stands before the tool, and the press asks the job's rule.
function test_workspace_assist_design_wired()
{
	$run = pg_test_function_source('ws_assist_design_run');
	pg_assert_true(strpos($run, "'design', \$page_id, \$fields, 'page_design')") < strpos($run, 'pg_design_ai_tool_run('), 'every name it sets is asked first');
	pg_assert_contains("ws_assist_gate(\$job, 'page', 'design'", pg_test_function_source('ws_assist_design_go_on'), 'and again as it is kept');

	foreach (array('pg_design_ai_apply_plan', 'pg_design_ai_apply_to_editor', 'pg_design_ai_dismiss', 'pg_design_ai_ws_action', 'pg_design_ai_proposals_map') as $name) {
		pg_assert_contains('pg_design_ai_decides($', pg_test_function_source($name), $name);
	}

	foreach (array('pg_design_ai_apply_to_page', 'pg_design_ai_apply_to_editor', 'pg_design_ai_dismiss') as $name) {
		pg_assert_contains('pg_design_ai_job_told($row)', pg_test_function_source($name), $name . ' lets the flow go on');
	}

	$may = pg_test_function_source('ws_assist_design_may');
	pg_assert_true(strpos($may, '!ws_keeper_decides($viewer, ') < strpos($may, "\$deciders['kind']"), 'the Site keeper\'s is an administrator\'s to decide');

	$keep = pg_test_function_source('ws_assist_design_go_on');
	pg_assert_true(strpos($keep, 'ws_assist_design_rules_wait($row)') < strpos($keep, 'ws_assist_design_write('), 'what the content rules hold is not written by the job');
	pg_assert_contains("\$change['rules_wait'] === 0", pg_test_function_source('ws_assist_decide_close'), 'nor as the time ends');

	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('page', 'design', array('address')), 'an address is held to "Changes that cannot be undone"');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('page', 'design', array('node', 'text', 'title')));
}

// A named person who meets such a change in the Studio is told where it is
// approved, not that it is somebody else's to decide.
function test_workspace_assist_design_several_in_the_studio()
{
	$ran = pg_test_php_run('
function lang($text) { return $text; }
function pg_design_ai_proposal($id) { return array("id" => $id); }
function pg_design_ai_job_id($row) { return 9; }
function pg_design_ai_decides($user, $row) { return $user["id"] === 1; }
function pg_design_ai_job_several($row) { return true; }
' . pg_test_function_source('pg_design_ai_apply_to_editor') . '
echo json_encode(array(pg_design_ai_apply_to_editor(array("id" => 1), 5, "[]"), pg_design_ai_apply_to_editor(array("id" => 2), 5, "[]")));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(false, false), array_column($ran, 'ok'));
	pg_assert_same('This change needs more than one approval. Press "Apply to the page" under its card in the channel.', $ran[0]['error']);
	pg_assert_same('Only the people the job names decide on this change.', $ran[1]['error']);
}

// What the model reads of a page's fate is true at the level of the box: at
// "Applies" the design is written at once, or waits after all.
function test_workspace_assist_design_told_by_level()
{
	$proposes = ws_assist_design_level_told('propose');
	$applies = ws_assist_design_level_told('apply');

	pg_assert_contains('stays as it is until a person applies it', $proposes);
	pg_assert_same(false, strpos($applies, 'until a person applies'), 'the job writes it itself');
	pg_assert_contains('written to the page at once', $applies);
	pg_assert_contains('waits on the card for a person', $applies, 'a rule or the page may still ask for one');
	pg_assert_contains('neither that the page was changed nor that it waits', $applies);
	pg_assert_contains('ws_assist_design_level_told($level)', pg_test_function_source('ws_assist_design_tools'));
}

// The page tools are the windows' and the jobs' alike: their words promise
// no person's press, which a job at "Applies" does not wait for.
function test_workspace_assist_design_tools_promise_no_press()
{
	$told = array_column(array_column(pg_design_ai_tools(), 'function'), 'description', 'name');
	pg_assert_same(false, strpos($told['replace_text_many'], 'before the person applies'));
}

// A proposal decided in the Studio or over the API, or found no longer to
// fit its page, draws the channel answer it hangs under again.
function test_workspace_assist_design_decided_elsewhere_draws_the_answer()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$seen = pg_test_php_run('
$GLOBALS["touched"] = array();
function ws_message_touch($id) { $GLOBALS["touched"][] = $id; }
function pg_design_ai_workspace() { return true; }
function pg_design_ai_job_id($row) { return 0; }
' . pg_test_function_source('pg_design_ai_job_told') . '
pg_design_ai_job_told(array("id" => 7, "message_id" => "450"));
pg_design_ai_job_told(array("id" => 8, "message_id" => "0"));
pg_design_ai_job_told(array());
echo json_encode($GLOBALS["touched"]);');

	if ($seen !== null) {
		pg_assert_same(array(450), $seen, 'the answer the proposal hangs under, and no other');
	}
}
