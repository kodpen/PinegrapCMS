<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Complete with an assistant" box of a flow
 * (includes/workspace/flow_assist_box.php): the kind and its places, its
 * settings as a draft keeps them, what it lacks, its outcomes and outputs,
 * the reach check, and that it is neither offered nor published before it
 * can run. Read from the source where a function runs a query.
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

// A step kind of its own: its instruction takes values, its outputs stay
// with whoever may change the flow, its arrows are the six ends of a job.
function test_workspace_flow_assist_box_kind()
{
	$kinds = ws_step_kinds();

	pg_assert_true(isset($kinds['assist']));
	pg_assert_same('Complete with an assistant', $kinds['assist']['label']);
	pg_assert_same(array('instruction'), $kinds['assist']['texts']);
	pg_assert_same(array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed'), ws_flow_kinds()['assist']['outcomes']);
	pg_assert_same(array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed', 'always'), ws_flow_arrow_outcomes(ws_flow_kinds()['assist']));
	pg_assert_true(ws_flow_kinds()['assist']['step']);
	pg_assert_same(array('summary', 'report', 'items', 'titles', 'count', 'proposed', 'rejected', 'looked', 'skipped', 'left', 'tokens', 'duration', 'questions', 'answer', 'error', 'card'),
		array_column(ws_flow_kinds()['assist']['outputs'], 'key'));
	pg_assert_same(array('*'), ws_step_outputs_held()['assist']);
	pg_assert_same(WS_TIER_READ, ws_flow_box_tiers()['assist'], 'it only proposes, as an agent asked');
	pg_assert_false(in_array('assist', ws_flow_member_kinds(), true), 'a role-3 member never adds it');
	pg_assert_true(in_array('assist', ws_flow_kinds_workspace(), true), 'its work card is posted in a channel');
}

// Not offered while WS_ASSIST_READY is false; the palette is told by the
// form's data, Pinegrap AI by the catalogue that leaves it out.
function test_workspace_flow_assist_box_not_offered_until_ready()
{
	pg_assert_same(!WS_ASSIST_READY, in_array('assist', ws_flow_kinds_not_offered(), true));
	pg_assert_true(in_array('start_action', ws_flow_kinds_not_offered(), true));

	$form = pg_test_function_source('ws_step_assist_form');

	pg_assert_contains('if (!WS_ASSIST_READY)', $form);
	pg_assert_contains('return false;', $form);
	pg_assert_contains("\$steps['assist'] = function_exists('ws_step_assist_form') ? ws_step_assist_form(\$viewer) : false;", pg_test_function_source('ws_flow_js_config'));
	pg_assert_contains("((item[0] !== 'assist') || !!stepLists().assist)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
}

function test_workspace_flow_assist_box_settings()
{
	$empty = ws_step_assist_normalize(array());

	pg_assert_same(array(
		'assistant'   => '',
		'mode'        => 'single',
		'instruction' => '',
		'memory'      => array('kind' => 'none', 'ids' => array(), 'tag' => ''),
		'channel_id'  => 0,
		'source'      => '',
		'filters'     => array(),
		'resume'      => true,
		'per_run'     => WS_ASSIST_RECORDS_DEFAULT,
		'skip_same'   => true,
		'closes_in'   => WS_ASSIST_CLOSES_DEFAULT,
	), $empty);
	pg_assert_same($empty, ws_step_config_normalize('assist', array()));

	pg_assert_same('ai', ws_step_assist_normalize(array('assistant' => 'ai'))['assistant']);
	pg_assert_same('model:7', ws_step_assist_normalize(array('assistant' => ' model:7 '))['assistant']);
	pg_assert_same('', ws_step_assist_normalize(array('assistant' => 'claude'))['assistant'], 'no other kind yet');
	pg_assert_same('', ws_step_assist_normalize(array('assistant' => 'agent:3'))['assistant']);
	pg_assert_same('', ws_step_assist_normalize(array('assistant' => 'model:0'))['assistant']);

	pg_assert_same('list', ws_step_assist_normalize(array('mode' => 'list'))['mode']);
	pg_assert_same('single', ws_step_assist_normalize(array('mode' => 'loop'))['mode']);
	pg_assert_same(WS_ASSIST_INSTRUCTION_MAX, mb_strlen(ws_step_assist_normalize(array('instruction' => str_repeat('a', 5000)))['instruction']));
	pg_assert_same(12, ws_step_assist_normalize(array('channel_id' => '12'))['channel_id']);
	pg_assert_same(0, ws_step_assist_normalize(array('channel_id' => -4))['channel_id']);
	pg_assert_same('form:12', ws_step_assist_normalize(array('source' => 'Form:12'))['source']);
	pg_assert_same('page', ws_step_assist_normalize(array('source' => 'page'))['source']);
	pg_assert_same('', ws_step_assist_normalize(array('source' => 'form:12; drop'))['source']);
	pg_assert_same(WS_ASSIST_RECORDS_MAX, ws_step_assist_normalize(array('per_run' => 900))['per_run']);
	pg_assert_same(1, ws_step_assist_normalize(array('per_run' => 0))['per_run']);
	pg_assert_same(WS_ASSIST_CLOSES_MAX, ws_step_assist_normalize(array('closes_in' => 5000))['closes_in']);
	pg_assert_false(ws_step_assist_normalize(array('resume' => false))['resume']);
	pg_assert_false(ws_step_assist_normalize(array('skip_same' => '0'))['skip_same']);
}

function test_workspace_flow_assist_box_memory_and_filters()
{
	pg_assert_same(array('kind' => 'selected', 'ids' => array(3, 5), 'tag' => ''), ws_step_assist_memory(array('kind' => 'selected', 'ids' => array(3, '5', 3, -1, 'x'), 'tag' => 'blog')));
	pg_assert_same(array('kind' => 'one', 'ids' => array(4), 'tag' => ''), ws_step_assist_memory(array('kind' => 'one', 'ids' => array(4, 9))));
	pg_assert_same(array('kind' => 'general', 'ids' => array(), 'tag' => ''), ws_step_assist_memory(array('kind' => 'general', 'ids' => array(4))));
	pg_assert_same(array('kind' => 'tag', 'ids' => array(), 'tag' => 'blog'), ws_step_assist_memory(array('kind' => 'tag', 'tag' => ' #Blog ')));
	pg_assert_same(array('kind' => 'none', 'ids' => array(), 'tag' => ''), ws_step_assist_memory(array('kind' => 'all')));
	pg_assert_same(WS_ASSIST_MEMORY_IDS_MAX, count(ws_step_assist_memory(array('kind' => 'selected', 'ids' => range(1, 40)))['ids']));

	pg_assert_same(array(
		array('key' => 'review_due', 'days' => 0),
		array('key' => 'not_looked', 'days' => WS_ASSIST_FILTER_DAYS_DEFAULT),
	), ws_step_assist_filters(array(array('key' => 'review_due', 'days' => 9), array('key' => 'not_looked'), array('key' => 'review_due'), array('key' => 'nope'), 'x')));
	pg_assert_same(WS_ASSIST_FILTER_DAYS_MAX, ws_step_assist_filters(array(array('key' => 'not_looked', 'days' => 9999)))[0]['days']);
}

function test_workspace_flow_assist_box_problems()
{
	pg_assert_same(3, count(ws_step_assist_problems(ws_step_assist_normalize(array()), 'Upkeep')), 'assistant, instruction, channel');

	$config = ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => 'Check {{trigger.record_id}}', 'channel_id' => 4));

	pg_assert_same(array(), ws_step_assist_problems($config, 'Upkeep'));
	pg_assert_same(array(), ws_step_config_problems('assist', $config, 'Upkeep'));

	$config['memory'] = array('kind' => 'one', 'ids' => array(), 'tag' => '');
	pg_assert_same(array('The box Upkeep needs the memory entries it reads.'), ws_step_assist_problems($config, 'Upkeep'));

	$config['memory'] = array('kind' => 'tag', 'ids' => array(), 'tag' => '');
	pg_assert_same(array('The box Upkeep needs the tag of the memory entries it reads.'), ws_step_assist_problems($config, 'Upkeep'));
}

// What the person reaches decides: the assistant, the report channel, each
// memory entry named.
function test_workspace_flow_assist_box_reach_problem()
{
	$config = ws_step_assist_normalize(array('assistant' => 'model:3', 'instruction' => 'x', 'channel_id' => 4,
		'memory' => array('kind' => 'selected', 'ids' => array(8, 9))));
	$rows = array(8 => array('id' => 8, 'channel_id' => 0, 'expires_at' => 0), 9 => array('id' => 9, 'channel_id' => 4, 'expires_at' => 0));
	$all = function () {
		return true;
	};
	$now = 1000000;

	pg_assert_same('', ws_step_assist_reach_problem($config, array('ai', 'model:3'), true, $rows, $all, $now));
	pg_assert_contains('that assistant', ws_step_assist_reach_problem($config, array('ai'), true, $rows, $all, $now));
	pg_assert_same('Pinegrap AI is not set up on this site.', ws_step_assist_reach_problem(array('assistant' => 'ai') + $config, array(), true, $rows, $all, $now));
	pg_assert_same('You cannot post in that channel.', ws_step_assist_reach_problem($config, array('model:3'), false, $rows, $all, $now));
	pg_assert_contains('#9', ws_step_assist_reach_problem($config, array('model:3'), true, array(8 => $rows[8], 9 => null), $all, $now), 'an entry that is gone');
	pg_assert_contains('#9', ws_step_assist_reach_problem($config, array('model:3'), true, array(9 => array('expires_at' => $now - 1) + $rows[9]) + $rows, $all, $now), 'an expired entry');
	pg_assert_contains('#8', ws_step_assist_reach_problem($config, array('model:3'), true, $rows, function ($row) {
		return (int) $row['channel_id'] !== 0;
	}, $now), 'an entry out of reach');
}

// The check refuses the box at its end until it can run, so a flow holding
// it is never published and no run meets it.
function test_workspace_flow_assist_box_not_published_yet()
{
	pg_assert_false(ws_step_assist_runs());

	$check = pg_test_function_source('ws_step_assist_check');

	pg_assert_contains('if (!ws_step_assist_runs())', $check);
	pg_assert_contains("if (\$kind === 'assist') {\n        return ws_step_assist_check(\$viewer, \$config);", pg_test_function_source('ws_step_check'));
	pg_assert_contains('ws_step_check($viewer, $node[\'kind\'], $node[\'config\']', pg_test_function_source('ws_flow_publish_check'));
}

function test_workspace_flow_assist_box_counter()
{
	pg_assert_same('', ws_step_assist_counter('ai', 100, 0));
	pg_assert_same('12,400 / 50,000 tokens today', ws_step_assist_counter('ai', 12400, 50000));
	pg_assert_same('3 / 1,000 tokens this month', ws_step_assist_counter('model:2', 3, 1000));
}

// Pinegrap AI drafts it from the catalogue, with a hint for the kind and
// its settings; the canvas knows its kind, arrows, form and line icon.
function test_workspace_flow_assist_box_catalogue_and_canvas()
{
	$text = ws_flow_ai_catalogue_text(ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array()));

	pg_assert_contains('hands an assistant a job', $text);
	pg_assert_contains('model:ID', $text);
	pg_assert_same(array('single', 'list'), ws_flow_setting_values()['assist.mode']);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("assist: { name: 'fl_kind_assist', group: 'assist', into: true, out: ['changed', 'nothing', 'question', 'partial', 'rejected', 'failed'] }", $js);
	pg_assert_contains("['assist', 'fl_group_assist'],", $js);
	pg_assert_contains("['message', 'people', 'assist', 'logic', 'records', 'system']", $js);
	pg_assert_contains("assist: [['instruction', 'fl_assist_instruction', 4000]],", $js);
	pg_assert_contains('function assistFields(box, node)', $js);
	pg_assert_contains('function assistOutputsTab(node)', $js);
	pg_assert_contains('assist: [', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	$strings = ws_flow_js_strings();

	foreach (array('fl_kind_assist', 'fl_group_assist', 'fl_on_changed', 'fl_on_nothing', 'fl_on_question', 'fl_on_partial', 'fl_assist_tab_job', 'fl_assist_tab_outputs') as $key) {
		pg_assert_true(isset($strings[$key]), $key);
	}

	foreach (ws_step_assist_outcomes() as $outcome) {
		pg_assert_true(isset($strings['fl_assist_on_' . $outcome]), $outcome . ' has its line');
	}

	foreach (ws_step_assist_memory_kinds() as $kind) {
		pg_assert_true(isset($strings['fl_assist_memory_' . $kind]) && isset($strings['fl_assist_memory_help_' . $kind]), $kind . ' has its words');
	}
}

// The values a finished job gives: counts from its row, the items as a
// list For each walks, the applied titles and the questions.
function test_workspace_flow_assist_box_answers()
{
	$job = array('summary' => 'Two posts updated.', 'applied' => 2, 'proposed' => 3, 'rejected' => 1, 'looked' => 5, 'skipped' => 1,
		'left_over' => 4, 'tokens_in' => 100, 'tokens_out' => 20, 'started_at' => 1000, 'finished_at' => 1090, 'message_id' => 77);
	$items = array(
		array('title' => 'Shipping', 'action' => 'update', 'record_type' => 'form', 'record_id' => 3, 'url' => '/blog/shipping', 'state' => 'applied'),
		array('title' => 'Prices', 'action' => 'update', 'record_type' => 'form', 'record_id' => 4, 'url' => '', 'state' => 'question', 'question' => 'Which year?'),
	);
	$data = ws_step_assist_answers($job, $items);

	pg_assert_same(array_column(ws_step_assist_outputs(), 'key'), array_keys($data), 'every output, in its order');
	pg_assert_same(2, $data['count']);
	pg_assert_same(4, $data['left']);
	pg_assert_same(120, $data['tokens']);
	pg_assert_same(90, $data['duration']);
	pg_assert_same(77, $data['card']);
	pg_assert_same('Shipping', $data['titles']);
	pg_assert_same('Prices: Which year?', $data['questions']);
	pg_assert_same(2, count(json_decode($data['items'], true)));
	pg_assert_same(array('title', 'action', 'record_type', 'record_id', 'url', 'state'), array_keys(json_decode($data['items'], true)[0]));

	$many = array_fill(0, 80, array('title' => str_repeat('x', 250), 'state' => 'nothing'));
	$list = json_decode(ws_step_assist_answers(array(), $many)['items'], true);

	pg_assert_true(count($list) <= WS_FLOW_LOOP_ITEMS_MAX);
	pg_assert_true(strlen(ws_step_assist_answers(array(), $many)['items']) <= WS_FLOW_LOOP_LIST_BYTES);
	pg_assert_same(0, ws_step_assist_answers(array('started_at' => 50), array())['duration'], 'a job not finished has no duration');
}
