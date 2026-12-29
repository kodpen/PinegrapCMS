<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one function as its entry point does, with only the files that entry
 * point has loaded, and prints what it answered. A process of its own,
 * because the test runner has the other files. The first argument names the
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');

$run = (string) ($argv[1] ?? '');
$product = dirname(dirname(__DIR__)) . '/pinegrap';

// The assistant's rule is asked of a stand-in: a folder with the two files
// the call loads, so no model is ever reached.
if ($run === 'notes') {
	define('PG_FUNCTIONS_DIR', (string) $argv[2]);
} else {
	define('PG_FUNCTIONS_DIR', $product);
}

define('PG_TEST_RUNNER', true);
define('PG_INIT_LOADED', true);

$GLOBALS['written'] = array();

function lang($text)
{
	return is_array($text) ? strtr($text['string'], array('{var:1}' => implode(', ', (array) $text['vars']))) : $text;
}

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column = null) { return true; }
function waf_table_has_column($table, $column) { return true; }
function db_value($sql) { return ''; }
function db_values($sql) { return array(); }
function db_items($sql)
{
	return (strpos($sql, 'ws_ai_changes') !== false) ? array(array('title' => 'Prices', 'record_type' => 'page', 'record_id' => 3, 'reason' => '')) : array();
}
function db_item($sql) { return array(); }

if ($run === 'notes') {
	function ws_assist_job($id) { return array('id' => $id, 'log' => '', 'assistant' => 'ai'); }
	function ws_assist_log_lines($text) { return array(); }
	function ws_assist_log($id, $kind, $values) { $GLOBALS['written'][] = array($kind, $values); }
	function ws_ai_language_name() { return 'English'; }
	function pg_ai_prompt_rules($profile) { return array(); }
	function pg_ai_data_block($name, $text) { return $text; }

	require_once($product . '/includes/workspace/assist_notes.php');
	ws_assist_notes_ask(7);
	$answer = $GLOBALS['written'];
} elseif ($run === 'holder') {
	require_once($product . '/includes/fn/style_usage.php');
	$answer = array(
		pg_style_holder_name(array('id' => 9, 'name' => 'pgbin_9_Summer')),
		pg_style_holder_name(array('id' => 9, 'name' => 'Winter')),
	);
} elseif ($run === 'flow') {
	require_once($product . '/includes/workspace/flow_assist_box.php');
	$answer = array_keys(ws_step_assist_problem_list(json_decode((string) $argv[2], true), 'Upkeep'));
} elseif ($run === 'scan') {
	// In the general load (functions.php).
	require_once($product . '/includes/fn/dashboard.php');
	require_once($product . '/includes/fn/maintenance_scan_pane.php');
	$may_open = pg_maintenance_scan_may_open(array('id' => 5, 'role' => 2));
	$answer = array($may_open('general'), $may_open('workspace_assistants'));
} elseif ($run === 'studio') {
	define('WORKSPACE_ENABLED', true);
	require_once($product . '/includes/designer_ai.php');
	$folder = $product . '/data/assistant_talk';
	$made = !is_dir($folder) && mkdir($folder, 0700, true);
	$id = 2000000000 + getmypid();
	$file = $folder . '/request-' . $id . '.json';
	file_put_contents($file, json_encode(array('lines' => array(), 'settling' => (int) $argv[2])));
	$row = array('id' => $id, 'page_id' => 3, 'channel_id' => 4, 'message_id' => 5, 'agent' => 'ai', 'status' => 'answered', 'note_text' => '',
		'node_id' => '', 'requested_by' => 0, 'created_at' => 1, 'answered_at' => 2, 'error' => '', 'note_reply' => '', 'reply_message_id' => 7);
	$shown = pg_design_ai_request_present($row);
	unlink($file);

	if ($made) {
		rmdir($folder);
	}

	$answer = array($shown['status'], $shown['waiting']);
} else {
	exit(1);
}

echo '@@RESULT@@' . json_encode($answer, JSON_UNESCAPED_UNICODE);
