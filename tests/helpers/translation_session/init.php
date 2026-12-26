<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stands in for pinegrap/init.php while tests/helpers/translation_session_run.php
 * runs translations_action.php: the sign-in, the database and the translation
 * functions are declared here, the session is a real one. Each long call
 * notes whether another request of the same browser would get the session.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!isset($GLOBALS['run_case'])) {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(dirname(__DIR__))) . '/pinegrap');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_install.php');

/**
 * A call that asks an engine or takes long. Another request takes the session
 * without waiting and leaves a mark; this one writes into it as well.
 */
function translation_session_run_call($name, $answer)
{
	$handle = fopen($GLOBALS['run_session_file'], 'r+');
	$free = $handle && flock($handle, LOCK_EX | LOCK_NB);
	$GLOBALS['run_calls'][] = $name;
	$GLOBALS['run_lock_free'][] = $free;

	if ($free) {
		fseek($handle, 0, SEEK_END);
		fwrite($handle, 'other_request|s:4:"kept";');
		fflush($handle);
		flock($handle, LOCK_UN);
	}

	if ($handle) {
		fclose($handle);
	}

	$_SESSION['software']['late'] = 'written';

	return $answer;
}

function lang($text = false)
{
	return is_array($text) ? (string) $text['string'] : (string) $text;
}

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return addslashes((string) $text); }
function encode_json($data) { return json_encode($data); }
function log_activity($description, $user = '') {}
function validate_user() { return array('id' => 7, 'role' => 1); }
function validate_area_access($user, $area) {}
function validate_token_field() {}
function pg_upload_refuse_discarded_body() {}
function pg_upload_limits() { return array('file_max' => 1000000); }
function pg_upload_file_refusal($upload, $max) { return ''; }
function pg_sheet_import_upload($field, $title, $options) { return ''; }
function pg_sheet_import_file($upload) { return true; }
function pg_csv_set_posted($field) { return ''; }
function pg_csv_read_text($read) { return ''; }
function go($url) { exit; }

function pg_tr_ready() { return true; }
function pg_tr_load() {}
function pg_tr_language_row($code) { return array('code' => $code, 'engine' => 'google'); }
function pg_tr_source_language() { return 'en'; }
function pg_tr_screen_view_query($language, $post) { return 'language=' . $language; }
function pg_tr_screen_string_ids($ids) { return (array) $ids; }
function pg_tr_job_get($job_id) { return array('id' => $job_id, 'status' => 'running', 'done_count' => 3); }

function pg_tr_update($language, $scope, $user_id, $engine, $from)
{
	return translation_session_run_call('update', array('ok' => true, 'job_id' => 1, 'pending' => 1));
}

function pg_tr_activity_retry($language, $job_id, $fallback, $user_id)
{
	return translation_session_run_call('retry', array('ok' => true, 'job_id' => 1, 'pending' => 1));
}

function pg_tr_screen_translate_again($language, $scope, $ids, $reviewed, $user_id, $engine)
{
	return translation_session_run_call('again', array('ok' => true, 'job_id' => 1, 'pending' => 1, 'kept' => array()));
}

function pg_tr_job_package($job_id, $limit)
{
	return translation_session_run_call('package', array('job' => pg_tr_job_get($job_id), 'items' => array(), 'source' => 'en'));
}

function pg_tr_job_results($job_id, $results, $user_id)
{
	return translation_session_run_call('results', array('done' => 0, 'failed' => 0, 'finished' => false));
}

function pg_tr_job_run_server($job_id, $budget)
{
	return translation_session_run_call('run', array('done' => 3, 'failed' => 0, 'finished' => false, 'busy' => false, 'error' => ''));
}

function pg_tr_csv_import($language, $csv, $user_id, $as_machine, $encoding)
{
	return translation_session_run_call('import', array('written' => 2, 'unchanged' => 0, 'skipped' => 0, 'stale' => 0, 'rejected' => 0,
		'problems' => array(), 'error' => ($GLOBALS['run_case'] === 'import_refused') ? 'Not a CSV file.' : '', 'read' => null));
}

// The session is open, and locked, when the page goes on.
pg_session_install_open();

if (!$GLOBALS['run_import']) {
	stream_wrapper_unregister('php');
	stream_wrapper_register('php', 'translation_session_run_input');
}
