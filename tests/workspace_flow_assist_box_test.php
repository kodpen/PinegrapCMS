<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Complete with an assistant" flow box
 * (includes/workspace/flow_assist_box.php, kind assist): its settings as
 * they are kept and their limits, what it lacks, its outcomes and values,
 * its tier, that it is neither offered nor published while the site runs no
 * assistant jobs, and the places the canvas names it. Read from the source
 * where a function runs a query.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A function's source without its comment lines.
function workspace_flow_assist_box_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// A flow of a manual start and one box of this kind.
function workspace_flow_assist_box_test_graph($config)
{
	return ws_flow_graph_normalize(array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual', 'config' => array()),
			array('id' => 'job', 'kind' => 'assist', 'config' => $config),
		),
		'edges' => array(array('from' => 'start', 'to' => 'job', 'on' => 'next')),
	));
}

// The problems the graph check names on the box.
function workspace_flow_assist_box_test_problems($config)
{
	$texts = array();

	foreach (ws_flow_graph_check(workspace_flow_assist_box_test_graph($config)) as $problem) {
		if (($problem['node'] === 'job') && empty($problem['warning'])) {
			$texts[] = $problem['code'] . ': ' . $problem['text'];
		}
	}

	return $texts;
}

function test_workspace_flow_assist_box_limits()
{
	pg_assert_false(defined('WS_ASSIST_READY'), 'no switch: the box is offered wherever the Workspace runs');
	pg_assert_same(4000, WS_ASSIST_INSTRUCTION_MAX);
	pg_assert_same(8000, WS_ASSIST_MEMORY_MAX);
	pg_assert_same(50, WS_ASSIST_RECORDS_MAX);
	pg_assert_same(WS_FLOW_LOOP_ITEMS_MAX, WS_ASSIST_RECORDS_MAX, 'as many records as a For each box walks');
	pg_assert_same(20, WS_ASSIST_RECORDS_DEFAULT);
	pg_assert_same(12, WS_ASSIST_STEPS_SINGLE);
	pg_assert_same(6, WS_ASSIST_STEPS_RECORD);
	pg_assert_same(20, WS_ASSIST_CHANGES_DEFAULT);
	pg_assert_same(1800, WS_ASSIST_TIME, 'thirty minutes');
	pg_assert_same(24, WS_ASSIST_CLOSES_DEFAULT);
	pg_assert_same(720, WS_ASSIST_CLOSES_MAX, 'as the Ask for approval box');
}

// A step kind of its own: the instruction takes values, what the job gave
// stays with whoever may change the flow, a role-3 member never adds it.
function test_workspace_flow_assist_box_kind()
{
	$kinds = ws_step_kinds();

	pg_assert_true(isset($kinds['assist']));
	pg_assert_same('Complete with an assistant', $kinds['assist']['label']);
	pg_assert_same(array('instruction'), $kinds['assist']['texts']);
	pg_assert_true(ws_flow_kinds()['assist']['step']);
	pg_assert_same(array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed'), ws_flow_kinds()['assist']['outcomes']);
	pg_assert_same(array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed', 'always'), ws_flow_arrow_outcomes(ws_flow_kinds()['assist']));
	pg_assert_same(array('*'), ws_step_outputs_held()['assist']);
	pg_assert_false(in_array('assist', ws_flow_member_kinds(), true), 'a role-3 member does not add it');
	pg_assert_true(in_array('assist', ws_flow_kinds_workspace(), true), 'it reports in a channel');
	pg_assert_same(array('{{node.x.y}}'), ws_flow_node_texts(array('kind' => 'assist', 'config' => array('instruction' => '{{node.x.y}}'))), 'the instruction takes values');
}

function test_workspace_flow_assist_box_outputs()
{
	$outputs = ws_step_assist_outputs();

	pg_assert_same(array('summary', 'report', 'items', 'titles', 'count', 'proposed', 'rejected', 'looked', 'skipped', 'left', 'tokens', 'duration', 'questions', 'answer', 'error', 'card', 'checks'), array_column($outputs, 'key'));
	pg_assert_same($outputs, ws_flow_kinds()['assist']['outputs']);

	foreach ($outputs as $output) {
		pg_assert_true(in_array($output['type'], ws_step_output_types(), true), $output['key'] . ' has a type');
		pg_assert_true($output['label'] !== '', $output['key'] . ' has a label');
	}

	// Every box gives text, outcome and status: no value of the box takes
	// one of those names.
	pg_assert_same(array(), array_values(array_intersect(array('text', 'outcome', 'status'), array_column($outputs, 'key'))));
	pg_assert_same('assist:12', ws_step_assist_key(12));
	pg_assert_same(12, ws_step_assist_key_job('assist:12'));
	pg_assert_same(0, ws_step_assist_key_job('ai:12'));
}

function test_workspace_flow_assist_box_settings()
{
	pg_assert_same(array(
		'assistant'   => '',
		'fallback'    => array('assistant' => '', 'after' => 15),
		'second'      => array('assistant' => ''),
		'mode'        => 'single',
		'instruction' => '',
		'memory'      => array('kind' => 'none', 'ids' => array(), 'tag' => ''),
		'channel_id'  => 0,
		'source'      => '',
		'filters'     => array(),
		'resume'      => true,
		'per_run'     => 20,
		'skip_same'   => true,
		'closes_in'   => 24,
		'areas'       => ws_assist_area_defaults(),
		'scope'       => array(),
		'never'       => array(),
		'tier3'       => false,
		'changes_max' => WS_ASSIST_CHANGES_DEFAULT,
		'made_folder_id' => 0,
		'made_max'    => WS_ASSIST_MADE_DEFAULT,
		'time'        => WS_ASSIST_TIME,
		'steps'       => WS_ASSIST_STEPS_SINGLE,
		'tokens'      => array('kind' => 'none', 'value' => 0),
		'overlap'     => 'skip',
		'hours'       => array('days' => array(1, 2, 3, 4, 5, 6, 7), 'from' => '00:00', 'to' => '00:00'),
		'live'          => true,
		'quiet_nothing' => false,
		'deciders'      => array('kind' => 'owner', 'ids' => array(), 'need' => 'one'),
		'on_close'      => 'dismiss',
		'partial'       => 'go',
		'web'           => array(),
		'mcp'           => array(),
		'web_search'    => false,
		'notes'         => true,
		'checks'        => array(),
		'publish'       => false,
		'template'      => 0,
		'outside_texts' => false,
	), ws_step_assist_normalize(array()), 'an empty box');
	pg_assert_true(ws_step_assist_normalize(array('publish' => true))['publish'], '"May publish" kept');
	pg_assert_false(ws_step_assist_normalize(array('publish' => 'yes'))['publish'], 'only a true value lets it publish');
	pg_assert_true(ws_step_assist_normalize(array('outside_texts' => true))['outside_texts'], '"May change the site, answer and publish after reading from outside" kept');
	pg_assert_false(ws_step_assist_normalize(array('outside_texts' => 'yes'))['outside_texts'], 'only a true value turns it on');
	pg_assert_same(0, ws_step_assist_normalize(array('template' => 'home'))['template'], 'a template page is a page id');
	pg_assert_true(ws_step_assist_normalize(array('tier3' => true))['tier3'], '"Changes that cannot be undone" kept');
	pg_assert_false(ws_step_assist_normalize(array('tier3' => 'yes'))['tier3'], 'only a true value turns it on');
	pg_assert_same(ws_step_assist_normalize(array()), ws_step_config_normalize('assist', 'nothing'), 'read through its normalizer');

	$config = ws_step_assist_normalize(array(
		'assistant'   => 'model:4',
		'mode'        => 'list',
		'instruction' => str_repeat('a', 5000),
		'memory'      => array('kind' => 'selected', 'ids' => array_merge(array('3', 3, -1, 'x'), range(10, 40))),
		'channel_id'  => '7',
		'source'      => 'form:12',
		'filters'     => array(array('kind' => 'not_looked', 'days' => '900', 'extra' => 1), array('kind' => 'not_looked'), array('field' => 'status', 'op' => 'eq', 'value' => 'open'), array('kind' => 'changed', 'days' => 4), 'x'),
		'resume'      => false,
		'per_run'     => 500,
		'skip_same'   => '0',
		'closes_in'   => 0,
	));

	pg_assert_same('model:4', $config['assistant']);
	pg_assert_same('list', $config['mode']);
	pg_assert_same(WS_ASSIST_INSTRUCTION_MAX, mb_strlen($config['instruction']));
	pg_assert_same(20, count($config['memory']['ids']), 'at most twenty entries');
	pg_assert_same(array(3, 10), array_slice($config['memory']['ids'], 0, 2), 'each id once, nothing else');
	pg_assert_same(7, $config['channel_id']);
	pg_assert_same('form:12', $config['source']);
	pg_assert_same(array(array('kind' => 'not_looked', 'days' => WS_ASSIST_LOOK_DAYS_MAX), array('kind' => 'changed', 'days' => 0)), $config['filters'], 'each kind once, an older shape dropped');
	pg_assert_same('', ws_step_assist_normalize(array('source' => 'Blog posts'))['source'], 'a free line of before is no source');
	pg_assert_false($config['resume']);
	pg_assert_same(WS_ASSIST_RECORDS_MAX, $config['per_run']);
	pg_assert_false($config['skip_same']);
	pg_assert_same(1, $config['closes_in']);
	pg_assert_same(WS_ASSIST_CLOSES_MAX, ws_step_assist_normalize(array('closes_in' => 9999))['closes_in']);
	pg_assert_same(1, ws_step_assist_normalize(array('per_run' => 0))['per_run']);

	// Only an assistant's request key; an unknown word is the default
	// (agent:<id> and mcp:<id>: workspace_assist_agents_test.php).
	foreach (array('claude:1', 'mcp:0', 'agent:x', 'model:0', 'model:x', ' ai ') as $key) {
		pg_assert_same(($key === ' ai ') ? 'ai' : '', ws_step_assist_normalize(array('assistant' => $key))['assistant'], $key);
	}

	pg_assert_same('single', ws_step_assist_normalize(array('mode' => 'many'))['mode']);
	pg_assert_same(array('kind' => 'none', 'ids' => array(), 'tag' => ''), ws_step_assist_normalize(array('memory' => array('kind' => 'all', 'ids' => array(3))))['memory'], 'an unknown memory choice hands nothing over');
	pg_assert_same(array(3), ws_step_assist_normalize(array('memory' => array('kind' => 'one', 'ids' => array(3, 4))))['memory']['ids'], 'one entry keeps the first');
	pg_assert_same(array(), ws_step_assist_normalize(array('memory' => array('kind' => 'general', 'ids' => array(3))))['memory']['ids'], 'the general memory names no entry');
	pg_assert_same('blog', ws_step_assist_normalize(array('memory' => array('kind' => 'tag', 'tag' => ' #Blog ')))['memory']['tag'], 'a tag as the memory keeps it');
	pg_assert_same('', ws_step_assist_normalize(array('memory' => array('kind' => 'selected', 'tag' => 'blog')))['memory']['tag']);
}

// Each sentence names the field it is about, so "Go to the box" opens the
// tab that holds it; the graph check carries it on the box's problem.
function test_workspace_flow_assist_box_problem_fields()
{
	$all = ws_step_assist_problem_list(ws_step_assist_normalize(array('mode' => 'list', 'memory' => array('kind' => 'tag'))), 'Upkeep');

	pg_assert_same(array('assistant', 'instruction', 'memory', 'channel', 'records'), array_keys($all), 'the five fields, in the order the panel draws them');
	pg_assert_same(array_values($all), ws_step_assist_problems(ws_step_assist_normalize(array('mode' => 'list', 'memory' => array('kind' => 'tag'))), 'Upkeep'), 'the sentences are the same');
	pg_assert_contains('“Report” group of “Limits and approval”', $all['channel'], 'the channel named where the panel shows it');

	$fields = array();

	foreach (ws_flow_graph_check(workspace_flow_assist_box_test_graph(array('assistant' => 'ai', 'instruction' => 'Bring the post up to date.'))) as $problem) {
		if (($problem['node'] === 'job') && empty($problem['warning'])) {
			$fields[] = $problem['field'] ?? '';
		}
	}

	pg_assert_same(array('channel'), $fields, 'the check carries the field');

	// "One job" with a ready text that needs the records of a list: a
	// problem on the instruction, which stops publishing; over a list, or
	// with the record named, none.
	$post = array_column(ws_assist_ready_instructions(), 'text', 'key')['post'];
	$one = ws_step_assist_problem_list(ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => $post, 'channel_id' => 4)), 'Upkeep');

	pg_assert_same(array('instruction'), array_keys($one), 'the ready text on one job');
	pg_assert_same('The ready instruction of the box Upkeep works on records of a list: choose “Over a list” and its records, or name the record in the instruction.', $one['instruction']);
	pg_assert_same(array(), ws_step_assist_problem_list(ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => $post, 'channel_id' => 4, 'mode' => 'list', 'source' => 'page')), 'Upkeep'), 'over a list');
	pg_assert_same(array(), ws_step_assist_problem_list(ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => $post . ' The post: Spring news.', 'channel_id' => 4)), 'Upkeep'), 'the record named');

	$fields = array();

	foreach (ws_flow_graph_check(workspace_flow_assist_box_test_graph(array('assistant' => 'ai', 'instruction' => $post, 'channel_id' => 4))) as $problem) {
		if (($problem['node'] === 'job') && empty($problem['warning'])) {
			$fields[] = $problem['field'] ?? '';
		}
	}

	pg_assert_same(array('instruction'), $fields, 'the check stops publishing on the instruction');

	foreach (ws_flow_graph_check(ws_flow_graph_normalize(array('nodes' => array(array('id' => 'start', 'kind' => 'manual', 'config' => array()), array('id' => 'p', 'kind' => 'post', 'config' => array())), 'edges' => array(array('from' => 'start', 'to' => 'p', 'on' => 'next'))))) as $problem) {
		pg_assert_false(isset($problem['field']), 'another kind names no field: ' . $problem['text']);
	}
}

function test_workspace_flow_assist_box_problems()
{
	$problems = ws_step_assist_problems(ws_step_assist_normalize(array()), 'Upkeep');

	pg_assert_same(array(
		'The box Upkeep needs the assistant who does the job.',
		'The box Upkeep needs the instruction that says what to do.',
		'Choose the channel the box Upkeep reports to, in the “Report” group of “Limits and approval”.',
	), $problems);

	$whole = array('assistant' => 'ai', 'instruction' => 'Bring the post up to date.', 'channel_id' => 4);

	pg_assert_same(array(), ws_step_assist_problems(ws_step_assist_normalize($whole), 'Upkeep'));

	foreach (array(array('kind' => 'selected'), array('kind' => 'one'), array('kind' => 'tag')) as $memory) {
		pg_assert_same(array('The box Upkeep needs the memory entries it hands the assistant.'), ws_step_assist_problems(ws_step_assist_normalize($whole + array('memory' => $memory)), 'Upkeep'), $memory['kind']);
	}

	pg_assert_same(array(), ws_step_assist_problems(ws_step_assist_normalize($whole + array('memory' => array('kind' => 'general'))), 'Upkeep'));

	// The check with somebody's rights names what is gone and what they may
	// not use.
	$check = workspace_flow_assist_box_test_source('ws_step_assist_check');

	pg_assert_contains('ws_step_assist_assistants($viewer)', $check, 'an assistant the person may use');
	pg_assert_contains('ws_memory_can_read($viewer, $row)', $check, 'a memory entry that is there for them');
	pg_assert_contains("ws_memory_can_read(\$viewer, array('channel_id' => 0))", $check, 'the general memory they read');
	pg_assert_contains('ws_can_post_channel($viewer, $channel)', $check, 'a channel they write in');
	pg_assert_contains("return ws_step_assist_check(\$viewer, \$config);", workspace_flow_assist_box_test_source('ws_step_check'));

	$who = workspace_flow_assist_box_test_source('ws_step_assist_assistants');

	pg_assert_contains("ws_ai_ready()", $who, 'Pinegrap AI while it is set up');
	pg_assert_contains("strpos((string) \$key, 'model:') === 0", $who, 'model assistants and no other kind');
	pg_assert_contains('ws_step_agent_form_list($viewer)', $who, 'allowed in a channel the person writes in');
}

// A flow holding a whole box is published, and a run that meets it starts
// the job.
function test_workspace_flow_assist_box_published()
{
	$whole = array('assistant' => 'ai', 'instruction' => 'Bring the post up to date.', 'channel_id' => 4);
	pg_assert_same(array(), workspace_flow_assist_box_test_problems($whole));
	pg_assert_same(3, count(workspace_flow_assist_box_test_problems(array())), 'three settings');
	pg_assert_contains('ws_assist_job_start($run, $step, $node, $owner, ws_step_assist_apart($check[\'action\'], $values, (array) $graph[\'nodes\']), $values);', workspace_flow_assist_box_test_source('ws_step_run'), 'a run starts the job');
	pg_assert_false(function_exists('ws_step_assist_not_ready'), 'no sentence holds it back');
}

// Offered on the canvas and to Pinegrap AI's drafts; the canvas is offered
// nothing only before the database holds the jobs' tables.
function test_workspace_flow_assist_box_offered()
{
	pg_assert_false(in_array('assist', ws_flow_kinds_not_offered(), true));
	pg_assert_contains('ws_assist_ready()', workspace_flow_assist_box_test_source('ws_step_assist_form'), 'the tables are there');
	pg_assert_false(ws_step_assist_form(array('id' => 1)), 'without the database the canvas is offered nothing');

	$offered = array_column(ws_flow_ai_catalogue_hints(array_values(array_filter(ws_flow_kind_catalogue(), function ($kind) {
		return !in_array($kind['kind'], ws_flow_kinds_not_offered(), true);
	})), array()), 'kind');

	pg_assert_true(in_array('assist', $offered, true), 'Pinegrap AI may draft it');
	pg_assert_contains("'assist'] = function_exists('ws_step_assist_form') ? ws_step_assist_form(\$viewer) : false;", workspace_flow_assist_box_test_source('ws_flow_js_config'));
}

// A list's source whose records the assistant's application may not read
// is named as the box is published: the job's gate would read nothing.
function test_workspace_flow_assist_box_source_gate()
{
	pg_assert_same('', ws_step_assist_source_refusal('Pinegrap AI', 'Blog posts', 'form', array('form' => 'Form', 'page' => 'Page')));
	pg_assert_same('Pinegrap AI may not read Blog posts: its application has no permission for these records.', ws_step_assist_source_refusal('Pinegrap AI', 'Blog posts', 'form', array('page' => 'Page')));

	$check = workspace_flow_assist_box_test_source('ws_step_assist_check');
	pg_assert_contains('ws_step_assist_readable($viewer, $model)', $check, 'the kinds the gate reads, through the assistant\'s application');
	pg_assert_contains('ws_ai_readable_types($viewer)', workspace_flow_assist_box_test_source('ws_step_assist_readable'), 'the gate\'s own list');
	pg_assert_contains('ws_ai_readable_types($actor)', workspace_flow_assist_box_test_source('ws_assist_gate'), 'which the gate asks');
}

function test_workspace_flow_assist_box_tier_and_catalogue()
{
	pg_assert_same(ws_flow_box_tiers()['agent'], ws_flow_box_tiers()['assist'], 'the tier of Ask an agent while it only proposes');
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier(array('kind' => 'assist', 'config' => array())));

	$catalogue = ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array());
	$entry = array_values(array_filter($catalogue, function ($kind) {
		return $kind['kind'] === 'assist';
	}))[0];
	$settings = array_column($entry['settings'], null, 'key');

	pg_assert_contains('proposes changes', $entry['hint'], 'a hint line for Pinegrap AI');
	pg_assert_same(array('single', 'list'), $settings['mode']['values']);
	pg_assert_same('object', $settings['memory']['type']);
	pg_assert_same('object', $settings['filters']['of']);
	pg_assert_contains('model:ID', $settings['assistant']['hint']);
	pg_assert_contains('"kind":"tag"', $settings['memory']['hint']);
	pg_assert_same(array('instruction'), $entry['texts']);
}

// The canvas: its kind and arrows, the palette group after People, the
// default settings, the instruction as a value field, the Job and Outputs
// tabs and the line icon.
function test_workspace_flow_assist_box_canvas()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("assist: { name: 'fl_kind_assist', group: 'assist', into: true, out: ['changed', 'nothing', 'question', 'partial', 'rejected', 'failed'] },", $source);
	pg_assert_contains("['assist', 'fl_kind_assist'],", $source, 'in the palette');
	pg_assert_contains("['people', 'fl_group_people'],\n        ['assist', 'fl_group_assist'],", $source, 'the group Assistant after People');
	pg_assert_contains("['message', 'people', 'assist', 'logic', 'records', 'system']", $source, 'in Steps');
	pg_assert_contains("((item[0] !== 'assist') || !!stepLists().assist)", $source, 'offered while the server offers it');
	pg_assert_contains("assist: [['instruction', 'fl_assist_instruction', 4000]],", $source, 'the instruction takes values');
	pg_assert_contains("var tabs = (kind === 'assist') ? ['settings', 'perm', 'limits', 'outputs', 'links'] : ['settings', 'links'];", $source, 'the Permissions, Limits and Outputs tabs');
	pg_assert_contains("memory: { kind: assistLists().general ? 'general' : 'none', ids: [], tag: '' },", $source, 'a new box starts at the general memory where the person reads it');
	pg_assert_contains('channel_id: homeChannelId(), source:', $source, 'and reports in the flow\'s channel');

	foreach (array('assistFields', 'assistMemoryField', 'assistOutputs', 'assistMeta') as $function) {
		pg_assert_contains('function ' . $function . '(', $source, $function);
	}

	pg_assert_contains("assist: ['M2.5 2.5h7v11h-7z'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'its line icon');

	$strings = ws_flow_js_strings();

	foreach (array('fl_kind_assist', 'fl_group_assist', 'fl_on_changed', 'fl_on_nothing', 'fl_on_question', 'fl_on_partial', 'fl_assist_tab_job', 'fl_assist_tab_outputs') as $key) {
		pg_assert_true(isset($strings[$key]), $key);
	}
}
