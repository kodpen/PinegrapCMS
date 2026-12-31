<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answers of tests/workspace_answers_record_names_test.php that are read
 * from the database: a request (ws_api_claude_request_present()) and its
 * brief (ws_agent_brief(), ws_ai_briefing()), an assistant's job
 * (ws_assist_api_job_answer()), its record in the run view, its work card and
 * its log lines, and how a flow starts (ws_flow_start_text()), each for a
 * person and for each set of scopes asked. Loaded by app_record_names_run.php, which has
 * the database and the tags.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !class_exists('db', false)) {
	exit;
}

class AnswersRecordNamesAnswer extends Exception
{
	public $data;
}

// Who calls: null for a person, else the scopes of an application.
function answers_record_names_caller($set = false)
{
	static $scopes = null;

	if ($set !== false) {
		$scopes = $set;
	}

	return $scopes;
}

function api_current_app()
{
	return (answers_record_names_caller() === null) ? null : array('id' => 7);
}

function api_current_scopes()
{
	return answers_record_names_caller();
}

function api_time($unix)
{
	return 'T' . (int) $unix;
}

function api_ok($data)
{
	$answer = new AnswersRecordNamesAnswer();
	$answer->data = $data;

	throw $answer;
}

function api_fail_not_found($what)
{
	api_ok('404');
}

function pg_user_id_is_disabled($id)
{
	return false;
}

function pg_time_format_code()
{
	return 'H:i';
}

function pg_design_ai_ready()
{
	return true;
}

function pg_folder_edit_access($folder, $user_id, $role)
{
	return ($role < 3) || (bool) db_value("SELECT aclfolder_folder FROM aclfolder WHERE aclfolder_user = " . (int) $user_id . " AND aclfolder_folder = " . (int) $folder);
}

function pg_folder_hidden($id, $person = null) { return false; }
function pg_folder_access_tree()
{
	return array('rows' => array(3 => array('folder_id' => 3, 'folder_parent' => 0, 'folder_access_control_type' => 'private')), 'bin' => 0);
}

function ws_person_name($id)
{
	return 'Ada';
}

function pg_user_is_disabled($row)
{
	return (int) ($row['user_disabled_at'] ?? 0) > 0;
}

function ws_calc_plain($text)
{
	return $text;
}

function ws_ai_schema_ready()
{
	return true;
}

function ws_ai_config()
{
	return array('enabled' => false, 'app_id' => 0);
}

function ws_change_allowed()
{
	return true;
}

// The task's other details, which no answer here gives.
function ws_ai_task_whole_present()
{
	return array();
}

function encode_url_path($path)
{
	return $path;
}

// The people of the test, as their accounts read.
function ws_ai_viewer($id)
{
	global $ask;

	return $ask['answers']['people'][$id] ?? null;
}

function ws_change_viewer_for_id($id)
{
	return ws_ai_viewer($id);
}

function ws_change_viewer_from_row($row)
{
	return ws_ai_viewer($row['user_id']);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');

foreach (array('answer_inner', 'kind_tags', 'rows_ahead', 'flow_assist_box', 'assist_site', 'assist_areas', 'assist_list', 'assist_outside', 'api_resources', 'api_claude', 'api_assist_jobs', 'assist_jobs', 'assist_record', 'assist_card', 'assist_deciders', 'assist_answers', 'assist_second', 'assist_notes', 'assist_diff', 'assist_trial', 'flow_loops', 'delegation', 'tasks', 'task_work', 'claude', 'personal_plan_mail', 'agent_tiers') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
}

foreach (array('ws_ai_task_present', 'ws_ai_task_words', 'ws_ai_task_notes_sql', 'ws_ai_author_words', 'ws_ai_text', 'ws_ai_author', 'ws_design_ai') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), $code);
	eval($code[0]);
}

foreach (array('pg_design_ai_user_may', 'pg_design_ai_is_design_request', 'pg_design_ai_is_site_request') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php'), $code);
	eval($code[0]);
}

define('PG_DESIGN_AI_SITE', '*site');
define('WS_AI_TASK_NOTES', 10);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

function ws_agent_face()
{
	return array('avatar' => '');
}

// What the briefs say beside the task, which no test here reads.
foreach (array('ws_ai_moment_line' => 'now', 'ws_ai_team_text' => 'people', 'ws_claude_task_made_told' => '', 'ws_ai_request_language' => 'English',
	'ws_agent_instructions_brief_line_for' => '', 'ws_agent_report_brief_line' => '') as $function => $said) {
	if (!function_exists($function)) {
		eval('function ' . $function . '() { return ' . var_export($said, true) . '; }');
	}
}

foreach (array('ws_ai_briefing_people_parts', 'ws_ai_memory_parts', 'ws_brief_people_parts', 'ws_ai_task_files_told', 'ws_ai_earlier_documents', 'ws_ai_briefing_head', 'ws_agent_brief_tool_lines',
	'ws_agent_waited_messages', 'ws_file_group_brief_lines', 'ws_agent_loop_guard_lines', 'ws_ai_briefing_rules', 'ws_claude_page_place_told') as $function) {
	if (!function_exists($function)) {
		eval('function ' . $function . '() { return array(); }');
	}
}

// Whoever tries the box owns the flow; the draft has no other box.
function ws_flow_share_manager()
{
	return true;
}

function ws_flow_graph_of()
{
	return array('nodes' => array(), 'edges' => array());
}

// The starts a flow is read with here.
function ws_events_catalog()
{
	return array(
		'form.submitted'       => array('label' => 'A form is submitted', 'when' => 'When a form is submitted', 'filter' => 'page'),
		'contact_group.joined' => array('label' => 'A contact joins a contact group', 'when' => 'When a contact joins a contact group', 'filter' => 'group'),
	);
}

function ws_events_forms()
{
	return array(4 => 'Complaints');
}

function ws_flow_event_takes_untracked()
{
	return false;
}

function ws_flow_event_takes_days()
{
	return false;
}

function ws_flow_anchor_kinds()
{
	return array('event' => array('label' => 'When something happens'));
}

function ws_flow_anchor_normalize($kind, $config)
{
	return $config;
}

function ws_flow_anchor_rule($kind, $config)
{
	return array('type' => $kind) + $config;
}

// No memory goes along (tests/assistant_memory_test.php).
function ws_ai_test_site()
{
	return true;
}

function ws_ai_cards_load()
{
}

function ws_ai_answers_cards_told($by, $ids)
{
	return array();
}

function ws_talk_cut($text, $max, $flat = false)
{
	return $text;
}

function ws_ai_channel_context()
{
	return '';
}

function ws_ai_agent_place($kind, $name, $number = '')
{
	return 'Asked on the ' . $kind . ' ' . $number;
}

function ws_ai_briefing_text($parts, $language)
{
	return implode("\n", $parts);
}

function pg_ai_data_block($name, $text)
{
	return $text;
}

function ws_agent_wake_of($row)
{
	return null;
}

function ws_agent_waited_row($row)
{
	return $row;
}

function ws_agents_shown()
{
	return array_column(db_items('SELECT * FROM ws_agents'), null, 'id');
}

function ws_agent_assistants()
{
	return array('agent:3' => array('key' => 'agent:3', 'name' => 'Helper', 'handle' => '@helper', 'agent_id' => 3, 'delegate' => false));
}

function ws_agent_reach_row($channel, $agent_id)
{
	return ((int) $channel['id'] === 1) ? array('allowed' => 1) : null;
}

function ws_agent_reach_rows($channel)
{
	return array();
}

function ws_agent_request_value($agent)
{
	return 'agent:' . (int) $agent['id'];
}

function ws_agents_ready()
{
	return false;
}

function ws_channel_agent_row()
{
	return null;
}

// No request here mends another's cards.
function ws_talk_work_file($request_id)
{
	return array();
}

function ws_agent_request_asker_app()
{
	return null;
}

foreach (array('ws_agent_brief', 'ws_agent_brief_task_lines', 'ws_agent_brief_who_wakes_lines', 'ws_agent_brief_followed', 'ws_agent_brief_assistants') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php'), $code);
	eval($code[0]);
}

foreach (array('ai' => array('ws_ai_briefing'), 'api_agent_requests' => array('ws_api_agent_request_or_404'), 'flow_runs' => array('ws_flow_run_steps', 'ws_flow_trigger_node'),
	'flows' => array('ws_flow_start_text', 'ws_flow_start_rule'), 'scheduled' => array('ws_scheduled_rule_text')) as $file => $functions) {
	foreach ($functions as $function) {
		if (!function_exists($function)) {
			preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $code);
			eval($code[0]);
		}
	}
}

// Taken one by one from files that bring more than a read needs.
foreach (array(
	'ws_step_rows_get_list' => 'workspace/flow_rows_get',
	'ws_flow_graph_node' => 'workspace/flow_runs',
	'ws_flow_run_access' => 'workspace/flow_runs',
	'ws_flow_run_for' => 'workspace/flow_runs',
	'ws_agent_everyone_wakes_no_agent_line' => 'workspace/agent_queue',
	'ws_flow_kinds' => 'workspace/flows',
	'ws_flow_run' => 'workspace/flow_runs',
	'ws_flow_run_context' => 'workspace/flow_runs',
	'ws_flows_ready' => 'workspace/flows',
	'ws_flow' => 'workspace/flows',
	'ws_flow_text' => 'workspace/flows',
	'ws_flow_lines' => 'workspace/flows',
	'ws_flow_runs_results' => 'workspace/flow_runs',
	'ws_flow_run_result_of' => 'workspace/flow_runs',
	'ws_flow_run_result_pick' => 'workspace/flow_runs',
	'ws_flow_result_text' => 'workspace/flow_runs',
	'ws_step_result_shown' => 'workspace/steps',
	'ws_flow_text_with_reason' => 'workspace/flow_failure_reason',
	'ws_flow_reason_text' => 'workspace/flow_failure_reason',
	'ws_flow_result_empty' => 'workspace/flow_failure_reason',
) as $function => $file) {
	if (!function_exists($function)) {
		preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php'), $code);
		eval($code[0]);
	}
}

define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.com');

// The brief of a request, as its assistant is given it; '' when refused.
function answers_record_names_brief($row, $scopes)
{
	if ((string) $row['agent'] === 'claude') {
		return ws_ai_briefing($row, ws_api_reader(ws_ai_viewer((int) $row['requested_by'])), 'claude')['text'];
	}

	return ws_agent_brief(array('id' => 3, 'name' => 'Helper', 'handle' => 'helper'), $row, (array) $scopes);
}

// The boxes of an ended run as they are kept: the job's values, a loop over
// its list, an End box and a variable that hold them, and a box of its own.
function answers_record_names_steps()
{
	$items = array();

	foreach (db_items('SELECT * FROM ws_assist_items WHERE job_id = 1 ORDER BY position') as $item) {
		$items[] = array('title' => $item['title'], 'record_type' => $item['record_type'], 'record_id' => (int) $item['record_id'], 'url' => '/at/' . $item['record_id'],
			'state' => 'question', 'question' => json_decode($item['question'], true)['text']);
	}

	$data = ws_assist_result_data(array('summary' => 'Yes', 'looked' => 3) + ws_assist_job(1), $items);
	$steps = array();

	foreach (array('job' => $data, 'loop' => array('count' => 3, 'items' => $data['items']), 'end' => array('list' => json_encode(array(null, $data['report']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
		'keep' => array('value' => $data['report']), 'other' => array('answer' => 'Yes')) as $node => $values) {
		$steps[] = array('id' => count($steps) + 1, 'node_id' => $node, 'result' => json_encode(array('text' => 'Said', 'data' => $values), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	return $steps;
}

define('WS_FLOW_STOPPED', 'stopped');
define('WS_FLOW_RUN_RESULT_CHARS', 1000);

// The version every run of the lists follows.
function ws_flow_run_graph($run)
{
	return $GLOBALS['answers_record_names_graph'];
}

// A page of runs of one box's job and its variable, as the lists of runs give
// their one line: run 1's job is the one above, the others' are copies.
function answers_record_names_lists($viewer, $steps, $runs)
{
	$boxes = array_intersect_key(array_column($steps, null, 'node_id'), array('job' => 1, 'keep' => 1));
	$page = array();
	db::$pdo->beginTransaction();
	db::$pdo->exec('DELETE FROM ws_flow_run_steps');

	for ($run = 1; $run <= $runs; $run++) {
		$page[$run] = array('id' => $run, 'status' => 'done', 'access' => 'read');

		foreach (array('job' => 2 * $run - 1, 'keep' => 2 * $run) as $node => $id) {
			$result = json_decode($boxes[$node]['result'], true);
			$result['text'] = ($node === 'keep') ? 'Set told to “' . $result['data']['value'] . '”.' : 'Said';
			db::$pdo->prepare("INSERT INTO ws_flow_run_steps (id, run_id, node_id, status, outcome, effect, result, finished_at) VALUES (?, ?, ?, 'done', 'done', '', ?, ?)")
				->execute(array($id, $run, $node, json_encode($result, JSON_UNESCAPED_UNICODE), $id));
		}

		if ($run > 1) {
			$columns = implode(', ', array_diff(db::$tables['ws_assist_jobs'], array('id', 'step_id')));
			db::$pdo->exec('INSERT INTO ws_assist_jobs (id, step_id, ' . $columns . ') SELECT ' . (100 + $run) . ', ' . (2 * $run - 1) . ', ' . $columns . ' FROM ws_assist_jobs WHERE id = 1');
			$columns = implode(', ', array_diff(db::$tables['ws_assist_items'], array('id', 'job_id')));
			db::$pdo->exec('INSERT INTO ws_assist_items (id, job_id, ' . $columns . ') SELECT id + ' . (1000 * $run) . ', ' . (100 + $run) . ', ' . $columns . ' FROM ws_assist_items WHERE job_id = 1');
		}
	}

	$before = count(db::$asked);
	$lines = ws_flow_runs_results($viewer, $page);
	$asked = count(db::$asked) - $before;
	db::$pdo->rollBack();

	return array('lines' => $lines, 'queries' => $asked);
}

function answers_record_names_values($steps)
{
	return array_map(function ($result) {
		return json_decode($result, true);
	}, array_column($steps, 'result', 'node_id'));
}

function answers_record_names_run($ask)
{
	$out = array();
	$boxes = array('nodes' => array());

	foreach (array('job' => 'assist', 'loop' => 'for_each', 'end' => 'for_each_end', 'keep' => 'set_variable', 'other' => 'ai') as $id => $kind) {
		$boxes['nodes'][] = array('id' => $id, 'kind' => $kind, 'config' => array('name' => 'told'));
	}

	$steps = answers_record_names_steps();
	$out['stored_values'] = answers_record_names_values($steps);
	$GLOBALS['answers_record_names_graph'] = $boxes;
	$run = array('id' => 1, 'flow_id' => 1, 'access' => 'edit');
	$graph = array('nodes' => array(array('id' => 'job', 'kind' => 'assist', 'config' => array())));

	// What the panel draws of the job, how a flow starts, and the briefs.
	foreach ($ask['readers'] as $name => $reader) {
		answers_record_names_caller($reader['scopes']);
		$viewer = ws_api_reader($reader['viewer']);
		$before = count(db::$asked);
		$out[$name]['run_view'] = ws_assist_records_of_run($viewer, $run, $graph)[0]['record']['lines'];
		$out[$name]['run_view_queries'] = count(db::$asked) - $before;
		$before = count(db::$asked);
		$out[$name]['card'] = ws_assist_cards_map($viewer, array(1), array())[1]['html'];
		$out[$name]['card_queries'] = count(db::$asked) - $before;
		$out[$name]['card_words'] = ws_assist_words_named($viewer, array(array('line' => 'It read <#page:4>.', 'rows' => array(array('line' => 'As <#page:4>')), 'questions' => array(array('text' => 'Is <#page:4> right?')))))[0];
		$out[$name]['looked'] = ws_assist_diff_looked(ws_assist_lines_as_read($viewer, ws_assist_log_lines((string) ws_assist_job(1)['log'])), 1, array());

		$out[$name]['values'] = function_exists('ws_assist_steps_as_read') ? answers_record_names_values(ws_assist_steps_as_read($viewer, $steps, $boxes)) : $out['stored_values'];
		$out[$name]['answering'] = array_map(function ($leave) use ($viewer) {
			return ws_assist_answer_check($viewer, 1, 1, 'Typedwords', $leave)['error'];
		}, array('typed' => false, 'left' => true));
		$out[$name]['lists'] = array(answers_record_names_lists($viewer, $steps, 1), answers_record_names_lists($viewer, $steps, 20));
		$out[$name]['trial'] = ws_assist_trial_read($viewer, array('id' => 1, 'access' => 'edit'), 2)['trial']['rows'];

		foreach ($ask['starts'] as $start => $config) {
			$out[$name]['starts'][$start] = ws_flow_start_text($viewer, array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => $config)), 'edges' => array()), function () {
				return true;
			});
		}

		foreach (db_items('SELECT * FROM ws_ai_requests WHERE task_id > 0 ORDER BY id') as $row) {
			$out[$name]['briefs'][(int) $row['id']] = answers_record_names_brief($row, $reader['scopes']);
		}
	}

	// A request is its own assistant's to read.
	foreach (array(3, 4) as $agent_id) {
		try {
			$out['of_agent'][$agent_id] = (int) ws_api_agent_request_or_404(array('id' => $agent_id), 21)['id'];
		} catch (AnswersRecordNamesAnswer $given) {
			$out['of_agent'][$agent_id] = $given->data;
		}
	}

	// With the job's own token last: a call carries it to its end.
	foreach (array('requests', 'jobs', 'own') as $answer) {
		if ($answer === 'own') {
			ws_assist_api_job(ws_assist_job(1));
		}

		foreach ($ask['readers'] as $name => $reader) {
			answers_record_names_caller($reader['scopes']);
			$viewer = ws_api_reader($reader['viewer']);

			if ($answer === 'requests') {
				foreach (db_items('SELECT * FROM ws_ai_requests ORDER BY id') as $row) {
					$out[$name][$answer][(int) $row['id']] = ws_api_claude_request_present($viewer, $row);
				}

				continue;
			}

			$before = count(db::$asked);

			try {
				ws_assist_api_job_answer($viewer, 1);
			} catch (AnswersRecordNamesAnswer $given) {
				$out[$name][$answer] = $given->data;
			}

			$out[$name][$answer . '_queries'] = count(db::$asked) - $before;
		}
	}

	return $out;
}
