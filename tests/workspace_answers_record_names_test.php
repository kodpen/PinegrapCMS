<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that three answers of the Workspace's API name a record to an
 * application only with the scope that reads such a record: what a flow
 * chooses from (GET /workspace/flow-choices), a request to an assistant
 * (/workspace/claude/requests, /workspace/agent-requests) and an assistant's
 * job (GET /workspace/assist-jobs/{id}), whose records are named by the
 * access of the moment. Every field of these answers stands in a list here,
 * so a new one is asked whether it names a record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

// The paths of a schema that hold words: 'a.b[].c' => true.
function workspace_answers_record_names_test_words($schema, $path = '')
{
	$out = array();

	foreach ((array) $schema as $key => $type) {
		$here = is_int($key) ? $path . '[]' : ltrim($path . '.' . $key, '.');

		if (is_array($type)) {
			$out += workspace_answers_record_names_test_words($type, $here);
		} elseif (!preg_match('/^(integer|boolean|datetime|date|number)(\[\])?\??$/', $type)) {
			$out[$here] = true;
		}
	}

	return $out;
}

// ── What a flow chooses from ───────────────────────────────────────────

function workspace_answers_record_names_test_choices($scopes)
{
	$events = array('list' => array(
		'form.submitted'       => array('label' => 'A form is submitted', 'filter' => 'page'),
		'contact_group.joined' => array('label' => 'A contact joins', 'filter' => 'group', 'filter_label' => 'Contact group', 'options' => array(array(5, 'Friends'))),
		'order.status_changed' => array('label' => 'An order changes status', 'filter' => 'status'),
	), 'forms' => array(array(4, 'Complaints')), 'statuses' => array(array('complete', 'Complete')), 'channels' => array(array(1, '#sales')), 'stages' => array());

	return ws_flow_choices(array('build' => true, 'steps' => array('events' => $events)), array(), $scopes);
}

function test_workspace_answers_record_names_choices()
{
	$person = array_column(workspace_answers_record_names_test_choices(null)['events'], null, 'event');

	pg_assert_same(array(array('key' => '4', 'label' => 'Complaints')), $person['form.submitted']['options'], 'a person is offered every form');
	pg_assert_same(array(array('key' => '5', 'label' => 'Friends')), $person['contact_group.joined']['options']);

	$narrow = workspace_answers_record_names_test_choices(array('workspace:read'));
	$given = array_column($narrow['events'], null, 'event');

	pg_assert_same(array(), $given['form.submitted']['options'], 'the forms are left out');
	pg_assert_same(array(), $given['contact_group.joined']['options'], 'the contact groups are left out');
	pg_assert_same(array('page_id', 'status'), array($given['form.submitted']['filter'], $given['contact_group.joined']['filter']), 'the start still says which key its filter fills');
	pg_assert_same(array_keys($person), array_keys($given), 'every start is still offered');
	pg_assert_same($person['order.status_changed'], $given['order.status_changed'], 'the fixed words stay');
	pg_assert_same('sales', $narrow['channels'][0]['name']);

	$forms = array_column(workspace_answers_record_names_test_choices(array('workspace:read', 'forms:read'))['events'], null, 'event');
	pg_assert_same($person['form.submitted'], $forms['form.submitted'], 'each list by its own scope');
	pg_assert_same(array(), $forms['contact_group.joined']['options']);

	$both = workspace_answers_record_names_test_choices(array('workspace:read', 'forms:read', 'contact_groups:read'));
	pg_assert_same(array_values($person), $both['events'], 'with both scopes, as a person');

	pg_assert_contains('ws_change_reader_scopes()', pg_test_function_source('ws_api_flow_choices_get'), 'the route asks who reads');
}

// A choice left out of the list stays in a flow that holds it: a save reads
// the graph alone.
function test_workspace_answers_record_names_flow_keeps_its_choice()
{
	foreach (array(array('event' => 'form.submitted', 'page_id' => 4), array('event' => 'contact_group.joined', 'status' => '5')) as $config) {
		$graph = array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => $config), array('id' => 'end', 'kind' => 'end')), 'edges' => array(array('from' => 'start', 'to' => 'end', 'on' => 'next')));
		$kept = ws_flow_graph_normalize(ws_flow_graph_normalize($graph))['nodes'][0]['config'];

		pg_assert_same($config, array_intersect_key($kept, $config), $config['event']);
	}
}

// A start's filter offers fixed words, or a kind of record of the list.
function test_workspace_answers_record_names_every_filter()
{
	$words = array('', 'status', 'task_status', 'outcome', 'transport', 'problem_kind', 'rhythm_stage', 'stage');
	preg_match_all("/'filter' => '([a-z_]*)'/", pg_test_function_source('ws_events_catalog'), $filters);
	pg_assert_true(count($filters[1]) > 20, 'the catalogue is read');

	foreach (array_unique($filters[1]) as $filter) {
		$kind = ws_change_event_filter_kind($filter);
		pg_assert_true(in_array($filter, $words, true) !== isset(ws_change_named_kinds()[$kind]), 'the filter "' . $filter . '" offers words, or a kind of record');
	}
}

function test_workspace_answers_record_names_every_choice()
{
	// Words of the software, the site's own settings, and the Workspace's
	// channels, columns and task fields, which workspace:read reads.
	$words = array('kinds', 'count_operators', 'hours_kinds', 'events[].event', 'events[].label', 'events[].filter', 'events[].filter_label',
		'events[].outputs[].key', 'events[].outputs[].type', 'events[].outputs[].label', 'events[].outputs[].values[].key', 'events[].outputs[].values[].label',
		'channels[].name', 'channels[].columns[].name', 'channels[].columns[].status', 'channels[].task_fields[].name', 'channels[].task_fields[].type', 'channels[].task_fields[].options',
		'start_outputs[].kind', 'start_outputs[].outputs[].key', 'start_outputs[].outputs[].type', 'start_outputs[].outputs[].label', 'start_outputs[].outputs[].values[].key', 'start_outputs[].outputs[].values[].label',
		'subjects[].key', 'subjects[].label', 'operators[].key', 'operators[].label', 'counts[].key', 'counts[].label', 'counts[].scope',
		'repeats[].key', 'repeats[].label', 'leave[].event', 'leave[].label', 'retry.kinds');

	foreach (array('records', 'changes') as $list) {
		foreach (array('type', 'label', 'tag', 'fields[].name', 'fields[].kind', 'fields[].label', 'fields[].values[].key', 'fields[].values[].label') as $field) {
			$words[] = $list . '[].' . $field;
		}
	}

	$words[] = 'changes[].actions';
	// Held by test_workspace_answers_record_names_choices().
	$named = array('events[].options[].key', 'events[].options[].label');
	$fields = array_keys(workspace_answers_record_names_test_words(ws_api_flow_choices_schema()));

	pg_assert_same(array(), array_values(array_diff($fields, $words, $named)), 'a new field of the choices: does it name a record?');
	pg_assert_same(array(), array_values(array_diff(array_merge($words, $named), $fields)), 'a field that is gone');
}

// ── A request and a job ────────────────────────────────────────────────

// The requests on a task: whose request, the task's channel (1 lets the
// assistants be asked, 2 does not), who the task is handed to, the request's
// state, who asked (5 does not see it), and whether the task is given.
function workspace_answers_record_names_test_task_requests()
{
	return array(
		21 => array('agent:3', 1, 'agent:3', 'running', 1, true),
		22 => array('agent:3', 1, 'agent:3', 'queued', 1, true),
		23 => array('agent:3', 1, '', 'running', 1, true),
		24 => array('agent:3', 1, 'agent:3', 'answered', 1, false),
		25 => array('agent:3', 1, 'agent:3', 'failed', 1, false),
		26 => array('agent:3', 1, 'agent:3', 'cancelled', 1, false),
		27 => array('agent:3', 2, 'agent:3', 'running', 1, false),
		28 => array('agent:3', 0, 'agent:3', 'running', 1, false),
		31 => array('claude', 1, 'claude', 'running', 1, true),
		32 => array('claude', 0, 'claude', 'running', 1, true),
		33 => array('claude', 1, '', 'queued', 1, true),
		34 => array('claude', 1, 'claude', 'answered', 1, false),
		35 => array('claude', 1, 'claude', 'failed', 1, false),
		36 => array('claude', 1, 'claude', 'cancelled', 1, false),
		37 => array('claude', 2, 'claude', 'running', 1, false),
		38 => array('claude', 0, 'claude', 'running', 5, false),
	);
}

// $open: whether the folder of the page is open to the person the job runs
// for. $more: how many further pages the job took. $gone: the page is no more.
// $status: how the page's question stands.
function workspace_answers_record_names_test_run($open, $more = 0, $gone = false, $status = 'question')
{
	static $answers = array();
	$key = (int) $open . '-' . $more . '-' . (int) $gone . '-' . $status;

	if (isset($answers[$key])) {
		return $answers[$key];
	}

	$at = 1700000000;
	$request = array('id' => 1, 'channel_id' => 0, 'message_id' => 0, 'note_id' => 0, 'note_text' => '', 'note_reply' => '', 'requested_by' => 1, 'status' => 'running', 'agent' => 'claude',
		'reply_message_id' => 0, 'error' => '', 'created_at' => $at, 'claimed_at' => $at, 'answered_at' => 0, 'ai_state' => '', 'page_id' => 0, 'node_id' => '', 'task_id' => 0, 'assist_job_id' => 0, 'mcp_task_note' => '');
	$log = '';

	foreach (array(array('started', array('mode' => 'single'), 0), array('record_read', array('record_type' => 'page', 'record_id' => 4, 'title' => 'Aboutpage'), 1),
		array('question', array('record_type' => 'page', 'record_id' => 4), 1), array('record_read', array('record_type' => 'product', 'record_id' => 7, 'title' => 'Bluebike'), 2),
		array('record_read', array('record_type' => 'comment', 'record_id' => 9, 'title' => 'Nicewords'), 3)) as $line) {
		$log .= json_encode(array('t' => $at, 'kind' => $line[0], 'values' => $line[1], 'tokens' => 0, 'item' => $line[2])) . "\n";
	}

	$item = array('id' => 1, 'job_id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 4, 'title' => 'Aboutpage', 'status' => 'question',
		'question' => json_encode(array('text' => 'Which?', 'choices' => array())), 'answer' => '', 'note' => '', 'tokens' => 0);
	$asked = array('status' => $status, 'question' => json_encode(array('text' => 'Askwords', 'choices' => array('Choicewords'))), 'answer' => 'Answerwords', 'note' => 'Itemnote') + $item;
	$person = array('id' => 1, 'role' => 0, 'member' => true, 'ecommerce' => true, 'contacts' => true);
	$other = array('id' => 5, 'role' => 3, 'ecommerce' => false) + $person;

	$ask = array(
		'readers' => array(),
		'queries' => array(),
		'answers' => array(
			'people'  => array(1 => $person, 5 => $other),
			'readers' => array(
				'person' => array('viewer' => $person, 'scopes' => null),
				'other'  => array('viewer' => $other, 'scopes' => null),
				'narrow' => array('viewer' => $person, 'scopes' => array('workspace:read')),
				'wide'   => array('viewer' => $person, 'scopes' => array('workspace:read', 'pages:read', 'products:read', 'comments:read', 'tasks:read', 'forms:read', 'contact_groups:read')),
			),
			'starts'  => array(
				'form'  => array('event' => 'form.submitted', 'page_id' => 4),
				'group' => array('event' => 'contact_group.joined', 'status' => '5'),
			),
		),
		'tables'  => array(
			'products'       => array(array('id' => 7, 'name' => 'Sku7', 'short_description' => 'Bluebike', 'enabled' => 1, 'price' => 0, 'recycled' => 0, 'timestamp' => 0)),
			'page'           => array(array('page_id' => 4, 'page_name' => 'Aboutpage', 'page_folder' => 3)),
			'comments'       => array(array('id' => 9, 'page_id' => 4, 'message' => 'Nicewords', 'published' => 1, 'item_type' => '', 'item_id' => 0)),
			'config'         => array(array('ws_claude_enabled' => 1, 'ws_claude_app_id' => 7, 'ws_claude_routine_url' => '', 'ws_claude_token' => '', 'ws_claude_hold_until' => 0, 'ws_claude_error' => '')),
			'ws_ai_drafts'   => array(array('status' => '')),
			'ws_task_checks' => array(array('task_id' => 0)),
			'aclfolder'      => array(array('aclfolder_user' => $open ? 5 : 6, 'aclfolder_folder' => 3, 'aclfolder_rights' => 2)),
			'user'           => array(array('user_id' => 1, 'user_username' => 'ada', 'user_role' => 0, 'user_contact' => 0, 'manage_workspace' => 1, 'user_disabled_at' => 0)),
			'ws_channels'    => array(array('id' => 1, 'name' => 'sales', 'kind' => 'public', 'topic' => '', 'icon' => '', 'department_id' => 0, 'contact_id' => 0, 'archived_at' => 0, 'agent_channel' => 0, 'claude_access' => 1),
				array('id' => 2, 'name' => 'closed', 'kind' => 'public', 'topic' => '', 'icon' => '', 'department_id' => 0, 'contact_id' => 0, 'archived_at' => 0, 'agent_channel' => 0, 'claude_access' => 2)),
			'ws_channel_members' => array(array('channel_id' => 1, 'user_id' => 1, 'via_group' => 0)),
			'ws_messages'    => array(array('id' => 1, 'channel_id' => 1, 'parent_id' => 0, 'sender_kind' => 'user', 'sender_id' => 1, 'kind' => 'message', 'body' => 'see <#page:4> and <#task:2>', 'task_id' => 0,
				'file_id' => 0, 'file_name' => '', 'file_group' => 0, 'marked_at' => 0, 'marked_by' => 0, 'deleted_at' => 0, 'locked' => 0, 'created_at' => $at)),
			'ws_tasks'       => array(array('id' => 2, 'title' => 'Moveplan', 'description' => 'Innerwords', 'channel_id' => 0, 'creator_id' => 1, 'department_id' => 0, 'status' => 'doing', 'priority' => 'high',
				'start_date' => '2026-12-01', 'due_date' => '2026-12-31', 'delegate' => 'claude', 'delegated_by' => 1, 'deleted_at' => 0, 'notes_count' => 1)),
			'ws_agents'      => array(array('id' => 3, 'name' => 'Helper', 'handle' => 'helper')),
			'contact_groups' => array(array('id' => 5, 'name' => 'Friends')),
			'ws_flow_run_steps' => array(array('id' => 1, 'run_id' => 1, 'node_id' => 'job', 'pass' => 0, 'status' => 'waiting', 'outcome' => '', 'result' => '', 'effect' => '', 'finished_at' => 0)),
			'ws_task_assignees' => array(array('task_id' => 2, 'user_id' => 1, 'assigned_at' => 0)),
			'ws_task_notes'  => array(array('id' => 1, 'task_id' => 2, 'body' => 'Notewords', 'sender_kind' => 'user', 'sender_id' => 1, 'created_at' => $at, 'deleted_at' => 0)),
			'ws_ai_changes'  => array(array('id' => 1, 'request_id' => 1, 'task_id' => 0, 'assist_job_id' => 0, 'record_type' => 'page', 'record_id' => 4, 'action' => 'update', 'status' => 'pending', 'error' => '', 'fields' => '', 'snapshot' => '')),
			'ws_ai_requests' => array(
				array('page_id' => 4, 'node_id' => 'n1', 'note_text' => 'change it') + $request,
				array('id' => 2, 'channel_id' => 1, 'message_id' => 1) + $request,
				array('id' => 4, 'task_id' => 2, 'note_text' => 'do it') + $request,
				array('id' => 3, 'task_id' => 2, 'note_text' => 'Earlierask', 'note_reply' => 'Earlierwords', 'status' => 'answered', 'answered_at' => $at) + $request,
			),
			'ws_assist_jobs' => array(array('id' => 1, 'flow_id' => 1, 'run_id' => 1, 'node_id' => 'job', 'channel_id' => 1, 'message_id' => 1, 'step_id' => 1, 'actor_id' => 5, 'assistant' => 'ai', 'mode' => 'single', 'trial' => 0,
				'status' => 'waiting', 'outcome' => '', 'error' => '', 'config' => '{"read":["page:4","product:7","comment:9"]}', 'log' => $log, 'summary' => 'Sumwords', 'decide_until' => $at + 9, 'created_at' => $at, 'started_at' => $at, 'updated_at' => $at)),
			'ws_assist_items' => array($asked, array('id' => 2, 'position' => 2, 'record_type' => 'product', 'record_id' => 7, 'title' => 'Bluebike') + $item,
				array('id' => 3, 'position' => 3, 'record_type' => 'comment', 'record_id' => 9, 'title' => 'Nicewords') + $item),
		),
	);

	// The requests on a task of the table below, each on a task of its own.
	foreach (workspace_answers_record_names_test_task_requests() as $id => $case) {
		$ask['tables']['ws_tasks'][] = array_merge($ask['tables']['ws_tasks'][0], array('id' => $id, 'title' => 'Handed' . $id, 'channel_id' => $case[1], 'delegate' => $case[2], 'creator_id' => 1));
		$ask['tables']['ws_ai_requests'][] = array('id' => $id, 'agent' => $case[0], 'status' => $case[3], 'requested_by' => $case[4], 'task_id' => $id, 'note_text' => 'do it');
	}

	foreach ($ask['tables']['ws_ai_requests'] as $index => $row) {
		$ask['tables']['ws_ai_requests'][$index] = array_merge($request, $row);
	}

	if ($gone) {
		$ask['tables']['page'][0]['page_id'] = 77;
	}

	for ($id = 101; $id <= 100 + $more; $id++) {
		$ask['tables']['page'][] = array('page_id' => $id, 'page_name' => 'Page' . $id, 'page_folder' => 3);
		$ask['tables']['ws_assist_items'][] = array('id' => $id, 'position' => $id, 'record_id' => $id, 'title' => 'Page' . $id, 'status' => 'failed') + $item;
	}

	// The page of a trial of the box, asked about or noted.
	$trial = array('question' => array('kind' => 'question', 'values' => array('record_type' => 'page', 'record_id' => 4, 'text' => 'Askwords'), 'item' => 51));
	$ask['tables']['ws_assist_jobs'][] = array_merge($ask['tables']['ws_assist_jobs'][0], array('id' => 2, 'run_id' => 0, 'step_id' => 0, 'message_id' => 0, 'trial' => 1, 'status' => 'done', 'config' => json_encode(array('trial_flow' => 1)),
		'log' => isset($trial[$status]) ? json_encode(array('t' => $at, 'tokens' => 0) + $trial[$status]) . "\n" : ''));
	$ask['tables']['ws_assist_items'][] = array('id' => 51, 'job_id' => 2) + $asked;

	foreach ($ask['tables']['ws_assist_items'] as $index => $row) {
		$ask['tables']['ws_assist_items'][$index] = array_merge($item, $row);
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/app_record_names_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);

	if (!is_array($answer)) {
		throw new RuntimeException('The run gave no answer: ' . substr(implode("\n", $lines), 0, 900));
	}

	return $answers[$key] = $answer;
}

function test_workspace_answers_record_names_request()
{
	$run = workspace_answers_record_names_test_run(true);

	pg_assert_same('Aboutpage', $run['person']['requests'][1]['design']['page_name'], 'a person');
	$wide = $run['wide']['requests'];
	pg_assert_same(array_diff_key($run['person']['requests'], array(2 => 0)), array_diff_key($wide, array(2 => 0)), 'with the scopes, as a person');
	pg_assert_same($run['person']['requests'][2]['channel'], $wide[2]['channel']);
	pg_assert_same(false, strpos($wide[2]['message']['text'], 'Moveplan'), 'the queue holds requests of several places: a tag there is named as everybody may read it');
	pg_assert_contains('Aboutpage', $wide[2]['message']['text']);

	$design = $run['narrow']['requests'][1]['design'];
	pg_assert_same('', $design['page_name'], 'the name is given empty');
	pg_assert_same(array(4, 'n1', 'node', true), array($design['page_id'], $design['node_id'], $design['scope'], $design['from_editor']), 'the request still says where it was asked');
	pg_assert_same('change it', $run['narrow']['requests'][1]['message']['text']);

	// The task of the request itself is given by the hand-over.
	pg_assert_same('Moveplan', $run['person']['requests'][4]['task']['title']);
	pg_assert_same($run['person']['requests'][4]['task'], $run['narrow']['requests'][4]['task']);
	pg_assert_same('do it', $run['narrow']['requests'][4]['message']['text']);

	pg_assert_contains('Aboutpage', json_encode($run['person']['requests']), 'a person reads the page');
	pg_assert_same(false, strpos(json_encode($run['narrow']['requests']), 'Aboutpage'));
	// A task a message names is not handed over.
	pg_assert_contains('Moveplan', $run['person']['requests'][2]['message']['text']);
	pg_assert_same(false, strpos($run['narrow']['requests'][2]['message']['text'], 'Moveplan'));
}

// The task block and the brief of a request give its task alike: to the
// assistant it is addressed to, while the request is open, the person who
// asked sees the task and its channel lets the assistant be asked.
function test_workspace_answers_record_names_handed_task()
{
	$run = workspace_answers_record_names_test_run(true);

	foreach (workspace_answers_record_names_test_task_requests() as $id => $case) {
		foreach (array('narrow', 'wide') as $reader) {
			$what = $id . ' ' . $reader . ': ' . implode(', ', array_map('strval', array_slice($case, 0, 5)));
			$task = $run[$reader]['requests'][$id]['task'];
			$brief = $run[$reader]['briefs'][$id];

			pg_assert_same($case[5] ? array($id, 'Handed' . $id, 'Innerwords') : array(0, '', ''), array($task['id'], $task['title'], $task['description']), 'the block, ' . $what);
			pg_assert_same($case[5], strpos($brief, 'Handed' . $id) !== false, 'the brief, ' . $what);
			pg_assert_same($case[5], strpos($brief, 'Innerwords') !== false, 'the brief, ' . $what);
			pg_assert_same($case[5] && ($case[2] !== ''), $task['handed_over'], 'handed over, ' . $what);
		}
	}

	pg_assert_same(array(3 => 21, 4 => '404'), $run['of_agent'], 'another agent does not read the request');

	// Claude's routine alone works on a task run, never a connection.
	$row = array('id' => 31, 'status' => 'running', 'task_id' => 31, 'message_id' => 0, 'requested_by' => 1, 'claimed_device_id' => 0, 'created_at' => 1);
	$holder = ws_claude_request_holder($row, false, true, 2);
	pg_assert_true(ws_claude_caller_may($holder, $row, 0, 0));
	pg_assert_false(ws_claude_caller_may($holder, $row, 1, 9));

	pg_assert_contains('ws_delegation_status_open(', pg_test_function_source('ws_api_agent_request_brief'), 'the brief of a closed request on a task is refused');
}

// ── Every door by one table ────────────────────────────────────────────

// Each door that names a record: what it gives a reader, and the record's
// name. A new door gets its line here and meets every row below.
function workspace_answers_record_names_test_doors()
{
	$json = function ($value) {
		return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	};

	return array(
		'the flow choices, a form'  => array('site', 'Complaints', function ($given, $scopes) use ($json) {
			return $json(workspace_answers_record_names_test_choices($scopes)['events']);
		}),
		'the flow choices, a group' => array('site', 'Friends', function ($given, $scopes) use ($json) {
			return $json(workspace_answers_record_names_test_choices($scopes)['events']);
		}),
		'a flow\'s start, a form'   => array('site', 'Complaints', function ($given) {
			return $given['starts']['form'];
		}),
		'a flow\'s start, a group'  => array('site', 'Friends', function ($given) {
			return $given['starts']['group'];
		}),
		'the page of a request'     => array('site', 'Aboutpage', function ($given) use ($json) {
			return $json($given['requests'][1]);
		}),
		'a job over the API'        => array('moment', 'Aboutpage', function ($given) use ($json) {
			return $json($given['jobs']);
		}),
		'the run view'              => array('moment', 'Aboutpage', function ($given) use ($json) {
			return $json($given['run_view']);
		}),
		'the work card'             => array('moment', 'Aboutpage', function ($given) {
			return $given['card'];
		}),
		'"Where it looked"'         => array('moment', 'Aboutpage', function ($given) use ($json) {
			return $json($given['looked']);
		}),
	);
}

function test_workspace_answers_record_names_every_door()
{
	$scopes = array('narrow' => array('workspace:read'), 'wide' => array('workspace:read', 'pages:read', 'forms:read', 'contact_groups:read'));
	// The reader, whether the record is open to them now or gone, and whether
	// its name is given.
	$rows = array(
		array('person', 'open', true), array('wide', 'open', true), array('narrow', 'open', false),
		array('other', 'open', true), array('other', 'closed', false), array('person', 'closed', true), array('narrow', 'closed', false),
		array('person', 'gone', false), array('other', 'gone', false), array('wide', 'gone', false),
	);
	$runs = array('open' => workspace_answers_record_names_test_run(true), 'closed' => workspace_answers_record_names_test_run(false), 'gone' => workspace_answers_record_names_test_run(true, 0, true));

	foreach (workspace_answers_record_names_test_doors() as $door => $of) {
		foreach ($rows as $row) {
			// What a person reads of a flow or a request is the panel's to say;
			// these doors are asked by scope.
			if (($of[0] === 'site') && (($row[0] === 'other') || ($row[1] !== 'open'))) {
				continue;
			}

			$given = call_user_func($of[2], $runs[$row[1]][$row[0]], $scopes[$row[0]] ?? null);
			pg_assert_same($row[2], strpos($given, $of[1]) !== false, $door . ', ' . $row[0] . ', ' . $row[1] . ': ' . mb_substr($given, 0, 300));

			if (!$row[2] && ($of[0] === 'moment') && ($row[0] !== 'narrow')) {
				pg_assert_contains((($row[0] === 'wide') && ($door === 'a job over the API')) ? 'Page #4' : 'A record', $given, $door . ', ' . $row[0] . ', ' . $row[1]);
			}
		}
	}
}

function test_workspace_answers_record_names_start()
{
	$run = workspace_answers_record_names_test_run(true);

	pg_assert_same(array('form' => 'When a form is submitted: Complaints', 'group' => 'When a contact joins the contact group Friends'), $run['person']['starts'], 'a person');
	pg_assert_same($run['person']['starts'], $run['wide']['starts'], 'with the scopes, as a person');
	pg_assert_same(array('form' => 'When a form is submitted: A record', 'group' => 'When a contact joins a contact group: A record'), $run['narrow']['starts'], 'the kind and "A record"');
}

// The panel reads the records in sets too, and no pass asks them for itself.
function test_workspace_answers_record_names_panel_queries()
{
	$few = workspace_answers_record_names_test_run(true);
	$many = workspace_answers_record_names_test_run(true, 40);

	foreach (array('person', 'other') as $reader) {
		foreach (array('run_view_queries', 'card_queries') as $figure) {
			pg_assert_same($few[$reader][$figure], $many[$reader][$figure], $reader . ', ' . $figure);
		}
	}
}

function test_workspace_answers_record_names_every_request_field()
{
	// The person's words, spelled out by the reader's scopes where they are
	// tags; the Workspace's own things; states of the request.
	$words = array('status', 'channel.name', 'channel.kind', 'message.text', 'message.body', 'message.reply_to_text', 'message.transcript', 'message.reply_to_transcript',
		'message.files[].name', 'message.files[].kind', 'message.files[].api_url',
		// Held by test_workspace_forward_told_is_not_the_askers_word().
		'message.forwards[].source_channel_name', 'message.forwards[].sender', 'message.forwards[].text', 'message.forwards[].file_name',
		'message.reply_to_forwards[].source_channel_name', 'message.reply_to_forwards[].sender', 'message.reply_to_forwards[].text', 'message.reply_to_forwards[].file_name', 'note.title', 'note.body', 'design.node_id', 'design.scope', 'task.number', 'wake.kind', 'wake.note',
		'requested_by.name', 'requested_by.app_handle', 'requested_by.app_name', 'error', 'progress.text',
		'poll.question', 'poll.options[].label', 'poll.options[].description');
	// Held by test_workspace_answers_record_names_request().
	$named = array('design.page_name', 'task.title', 'task.description', 'task.status', 'task.priority', 'task.assignees[]', 'task.notes[]',
		'task.earlier[].assistant', 'task.earlier[].asked_by', 'task.earlier[].instruction', 'task.earlier[].answer', 'task.earlier[].error');
	$fields = array_keys(workspace_answers_record_names_test_words(array_diff_key(ws_api_claude_request_schema(), array('fill' => 1))));

	pg_assert_same(array(), array_values(array_diff($fields, $words, $named)), 'a new field of a request: does it name a record?');
	pg_assert_same(array(), array_values(array_diff(array_merge($words, $named), $fields)), 'a field that is gone');
}

// The names a job's answer gives: of its questions, then of its log.
function workspace_answers_record_names_test_names($job)
{
	return array(array_column(array_column($job['questions'], 'record'), 'name'), array_slice(array_column($job['log'], 'detail'), 1));
}

function test_workspace_answers_record_names_job()
{
	$run = workspace_answers_record_names_test_run(true);

	pg_assert_same(array(array('Aboutpage', 'Bluebike', 'Nicewords'), array('Aboutpage', 'Aboutpage', 'Bluebike', 'Nicewords')), workspace_answers_record_names_test_names($run['person']['jobs']), 'a person');
	pg_assert_same($run['person']['jobs'], $run['wide']['jobs'], 'with the scopes, as a person');
	pg_assert_same(array(array('Page #4', 'Product #7', 'Comment #9'), array('Page #4', 'Page #4', 'Product #7', 'Comment #9')), workspace_answers_record_names_test_names($run['narrow']['jobs']), 'by kind and number');
	pg_assert_same(array('Aboutpage', 'A record', 'Nicewords'), workspace_answers_record_names_test_names($run['other']['jobs'])[0], 'a kind that is not open to the person');
}

// A record closed to the person after the job took it is not named.
function test_workspace_answers_record_names_job_access_of_the_moment()
{
	$open = workspace_answers_record_names_test_run(true);
	$closed = workspace_answers_record_names_test_run(false);

	// With the job's own token the answer reads as the person the job is for.
	pg_assert_same(array('Aboutpage', 'A record'), array_slice(workspace_answers_record_names_test_names($open['narrow']['own'])[0], 0, 2));
	pg_assert_same(array('A record', 'A record'), array_slice(workspace_answers_record_names_test_names($closed['narrow']['own'])[0], 0, 2), 'closed since');
	pg_assert_same(false, strpos(json_encode($closed['narrow']['own']), 'Aboutpage'));

	pg_assert_same('Aboutpage', workspace_answers_record_names_test_names($open['other']['jobs'])[0][0]);
	pg_assert_same(false, strpos(json_encode($closed['other']['jobs']), 'Aboutpage'), 'the same for a person who reads the job');
	pg_assert_same('Aboutpage', workspace_answers_record_names_test_names($closed['person']['jobs'])[0][0], 'whoever may still open it reads its name');
}

// The records are read in sets: a job of many items asks no more queries.
function test_workspace_answers_record_names_job_queries()
{
	$few = workspace_answers_record_names_test_run(true);
	$many = workspace_answers_record_names_test_run(true, 40);

	pg_assert_same(43, count($many['person']['jobs']['questions']));
	pg_assert_same($few['person']['jobs_queries'], $many['person']['jobs_queries'], 'a person');
	pg_assert_same($few['narrow']['jobs_queries'], $many['narrow']['jobs_queries'], 'an application');
}

// ── The words of a record ──────────────────────────────────────────────

// Each door that tells what was asked, answered or noted of a record: how the
// question stands, its words, and what it gives a reader.
function workspace_answers_record_names_test_word_doors()
{
	$json = function ($door) {
		return function ($given) use ($door) {
			return json_encode($given[$door], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		};
	};

	return array(
		'the work card, asked'     => array('question', array('Askwords'), $json('card')),
		'the work card, answered'  => array('answered', array('Answerwords', 'Itemnote'), $json('card')),
		'a trial, asked'           => array('question', array('Askwords'), $json('trial')),
		'a trial, noted'           => array('nothing', array('Itemnote'), $json('trial')),
		'a job over the API'       => array('answered', array('Askwords', 'Choicewords', 'Answerwords'), $json('jobs')),
		'the values of a box'      => array('question', array('Askwords'), $json('values')),
	);
}

// The words follow the name: one rule, the reader's access at the moment.
function test_workspace_answers_record_names_words_follow_the_name()
{
	// The job runs for "other"; "person" is an administrator.
	$rows = array(
		array('person', 'open', true), array('other', 'open', true), array('wide', 'open', true), array('narrow', 'open', false),
		array('other', 'closed', false), array('person', 'closed', true), array('narrow', 'closed', false),
		array('person', 'gone', false), array('other', 'gone', false), array('wide', 'gone', false),
	);

	foreach (workspace_answers_record_names_test_word_doors() as $door => $of) {
		foreach ($rows as $row) {
			$run = workspace_answers_record_names_test_run($row[1] !== 'closed', 0, $row[1] === 'gone', $of[0]);
			$given = call_user_func($of[2], $run[$row[0]]);

			foreach ($of[1] as $word) {
				pg_assert_same($row[2], strpos($given, $word) !== false, $door . ', ' . $word . ', ' . $row[0] . ', ' . $row[1] . ': ' . mb_substr($given, 0, 400));
			}
		}
	}
}

// The row of an answered record still says that it was answered.
function test_workspace_answers_record_names_answered_row()
{
	$card = workspace_answers_record_names_test_run(false, 0, false, 'answered')['other']['card'];

	pg_assert_contains('Answered', $card);
	pg_assert_same(false, strpos($card, 'Nothing to do'));
}

// The words of a job's card name a tagged record as its reader may read it.
function test_workspace_answers_record_names_card_words()
{
	$run = workspace_answers_record_names_test_run(false);
	$words = $run['person']['card_words'];

	pg_assert_contains('Aboutpage', $words['line']);
	pg_assert_contains('Aboutpage', $words['rows'][0]['line']);
	pg_assert_contains('Aboutpage', $words['questions'][0]['text']);

	$words = json_encode($run['other']['card_words']);
	pg_assert_same(false, strpos($words, 'Aboutpage'), $words);
	pg_assert_same(false, strpos($words, 'page:4'), 'nor its tag: ' . $words);
}

// Without the key's scope for the record, or without the person's access to
// it, an application is told its kind and number and nothing more.
function test_workspace_answers_record_names_words_of_a_job()
{
	$open = workspace_answers_record_names_test_run(true, 0, false, 'answered');
	$gone = workspace_answers_record_names_test_run(true, 0, true, 'answered');
	$bare = array('item_id' => 1, 'position' => 1, 'record' => array('type' => 'page', 'id' => 4, 'name' => 'Page #4'), 'question' => '', 'choices' => array(), 'answer' => '', 'open' => false);

	pg_assert_same($bare, $open['narrow']['jobs']['questions'][0], 'without the scope');
	pg_assert_same($bare, $gone['wide']['jobs']['questions'][0], 'without the access');
	pg_assert_same('A record', $gone['person']['jobs']['questions'][0]['record']['name'], 'a person');

	$told = array('Aboutpage', 'Askwords', 'Answerwords');
	pg_assert_same($told, array($open['wide']['jobs']['questions'][0]['record']['name'], $open['wide']['jobs']['questions'][0]['question'], $open['wide']['jobs']['questions'][0]['answer']), 'with both');
	pg_assert_same('Askwords', $open['narrow']['own']['questions'][0]['question'], 'the job\'s own token reads as the person it runs for');

	pg_assert_same(array('Sumwords', '', 'Sumwords'), array($open['person']['jobs']['summary'], $open['narrow']['jobs']['summary'], $open['wide']['jobs']['summary']), 'the summary, to a reader of every record');
}

// The titles an assistant box kept in its step's result, where a run's values
// are printed, in the boxes that hold them whole too.
function test_workspace_answers_record_names_step_values()
{
	$open = workspace_answers_record_names_test_run(true);
	$closed = workspace_answers_record_names_test_run(false);

	pg_assert_same($open['stored_values'], $open['person']['values'], 'a reader of every record is given what is stored, to the letter');
	pg_assert_contains('Aboutpage', json_encode($open['stored_values']));

	foreach (array('job', 'loop', 'end', 'keep') as $box) {
		pg_assert_contains('Aboutpage', json_encode($open['other']['values'][$box]), $box . ': a record that is open');
		pg_assert_same(false, strpos(json_encode($closed['other']['values'][$box]), 'Aboutpage'), $box . ': one that is not');
		pg_assert_same(false, strpos(json_encode($open['narrow']['values'][$box]), 'Aboutpage'), $box . ': an application without the scope');
		pg_assert_contains('Page #4', json_encode($closed['other']['values'][$box]), $box . ': kind and number');
	}

	$data = $closed['other']['values']['job']['data'];
	pg_assert_same("Page #4: Has a question\nProduct #7: Has a question\nComment #9: Has a question", $data['report']);
	pg_assert_same(array('title' => 'Page #4', 'action' => 'read', 'record_type' => 'page', 'record_id' => 4, 'url' => '', 'state' => 'question'), json_decode($data['items'], true)[0]);
	pg_assert_same(array('', '', ''), array($data['summary'], $data['answer'], $data['questions']), 'the job\'s own words');
	pg_assert_same($open['stored_values']['job']['data']['looked'], $data['looked'], 'the counts stay');
	pg_assert_same(array(null, $data['report']), json_decode($closed['other']['values']['end']['data']['list'], true));
	pg_assert_same('Yes', $closed['other']['values']['other']['data']['answer'], 'a box of its own words is left alone');

	foreach (array('ws_api_flow_run_present', 'ws_flow_box_try_run') as $function) {
		pg_assert_contains('ws_assist_steps_as_read($viewer, ', pg_test_function_source($function), $function);
	}

	pg_assert_same(false, strpos(pg_test_function_source('ws_step_run_values'), 'as_read'), 'a box inside the run is handed what is stored');
}

// Whoever may not open the record of a question only leaves it, whatever door
// the answer comes in by.
function test_workspace_answers_record_names_answering()
{
	$open = workspace_answers_record_names_test_run(true);
	$closed = workspace_answers_record_names_test_run(false);
	$refused = 'You cannot open the record this question is about, so you can only leave it.';

	pg_assert_same(array('typed' => '', 'left' => ''), $open['other']['answering'], 'a record that is open');
	pg_assert_same(array('typed' => $refused, 'left' => ''), $closed['other']['answering'], 'one that is not');
}

// The one line a list of runs gives of each run: a variable's sentence that
// holds what an assistant box kept is told as the run's answer tells it, in
// as many queries for a page of runs as for one. A webhook's body stays as
// stored.
function test_workspace_answers_record_names_run_lists()
{
	$open = workspace_answers_record_names_test_run(true);
	$closed = workspace_answers_record_names_test_run(false);
	$stored = 'Set told to “' . $open['stored_values']['keep']['data']['value'] . '”.';

	pg_assert_same($stored, $open['person']['lists'][0]['lines'][1], 'a reader of every record');
	pg_assert_contains('Aboutpage', $open['other']['lists'][0]['lines'][1], 'a record that is open');

	foreach (array('other' => $closed, 'narrow' => $open) as $reader => $given) {
		list($one, $page) = $given[$reader]['lists'];
		pg_assert_contains('Set told to “Page #4: ', $one['lines'][1], $reader . ': kind and number');
		pg_assert_same(false, strpos($one['lines'][1], 'Aboutpage'), $reader);
		pg_assert_same(array_fill(1, 20, $one['lines'][1]), $page['lines'], $reader . ': each run of a page');
		pg_assert_same($one['queries'], $page['queries'], $reader . ': as many queries for twenty runs as for one');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/webhook_payloads.php');
	$webhook = pg_test_function_source('ws_flow_run_event_outputs') . pg_test_function_source('ws_flow_run_event_text') . pg_test_function_source('ws_flow_run_event_box');
	pg_assert_same(false, strpos($webhook, 'as_read'), 'the body of a run\'s webhook');
	pg_assert_same(3, substr_count(json_encode(ws_webhook_event_payloads()), 'The body carries the flow\'s own values as the run kept them.'), 'which its help says');
}
