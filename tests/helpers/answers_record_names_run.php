<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two answers of tests/workspace_answers_record_names_test.php that are
 * read from the database: a request (ws_api_claude_request_present()) and an
 * assistant's job (ws_assist_api_job_answer()), each for a person and for
 * each set of scopes asked. Loaded by app_record_names_run.php, which has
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

function ws_person_name($id)
{
	return 'Ada';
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');

foreach (array('api_resources', 'api_claude', 'api_assist_jobs', 'assist_jobs', 'assist_record', 'assist_card', 'delegation', 'tasks', 'task_work', 'claude', 'personal_plan_mail', 'agent_tiers') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
}

foreach (array('ws_ai_task_present', 'ws_ai_author_words', 'ws_ai_text', 'ws_ai_author', 'ws_design_ai') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), $code);
	eval($code[0]);
}

foreach (array('pg_design_ai_user_may', 'pg_design_ai_is_design_request', 'pg_design_ai_is_site_request') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php'), $code);
	eval($code[0]);
}

define('PG_DESIGN_AI_SITE', '*site');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

function answers_record_names_run($ask)
{
	$out = array();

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
