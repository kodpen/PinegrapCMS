<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a disabled account stands for nobody when an assistant reads:
 * a channel is read through the next person whose request to Claude is open,
 * or through nobody, and the task of a run, a request's change kinds and
 * records, an agent's brief and the channel a discussion an agent concludes
 * is about are read as nobody. The functions run in a
 * PHP of their own, over a stand-in for the user table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $script over the sources of $functions, with the accounts $disabled
// disabled. The script echoes JSON; null when PHP cannot be started again.
function workspace_assistant_disabled_reader_test_run(array $disabled, array $functions, $script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgreader');

	if ($file === false) {
		return null;
	}

	$setup = <<<'PHP'
function ws_viewer($user) { return array('id' => (int) ($user['id'] ?? 0), 'role' => 3, 'member' => ((int) ($user['id'] ?? 0) > 0)); }
function ws_viewer_scoped($viewer, $scopes) { return $viewer; }
function ws_api_reader($viewer) { return $viewer; }
function ws_change_viewer_for_id($id) { return ((int) $id > 0) ? ws_viewer(array('id' => $id)) : null; }
function pg_user_id_is_disabled($id) { return in_array((int) $id, $GLOBALS['disabled'], true); }
PHP;

	$sources = '';

	foreach ($functions as $function) {
		$sources .= pg_test_function_source($function) . "\n";
	}

	file_put_contents($file, '<?php' . "\n" . $setup . "\n"
		. '$GLOBALS[\'disabled\'] = ' . var_export($disabled, true) . ";\n"
		. 'eval(' . var_export($sources, true) . ");\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code !== 0) || !is_array($result)) ? array('error' => implode("\n", $lines)) : $result;
}

// Three people have a request to Claude open in the channel, asked in the
// order 9, 8, 7; 7 does not read the channel.
function test_workspace_assistant_disabled_reader_channel()
{
	$script = 'function ws_claude_schema_ready() { return true; }
		function ws_claude_config() { return array("enabled" => true); }
		function ws_claude_only($alias = "") { return ""; }
		function db_items($sql) { return array(
			array("id" => 1, "requested_by" => 9, "status" => "queued"),
			array("id" => 2, "requested_by" => 8, "status" => "queued"),
			array("id" => 3, "requested_by" => 7, "status" => "queued")); }
		function ws_app_reads_channel($viewer, $channel) { return !empty($viewer["member"]) && ($viewer["id"] !== 7); }
		$asker = ws_claude_channel_asker(array("id" => 30), 0);
		echo json_encode(array("asker" => $asker ? $asker["id"] : null));';

	foreach (array(array(array(), 9, 'all enabled: the first request\'s asker'), array(array(9), 8, 'a disabled asker: the next request\'s asker'), array(array(9, 8), null, 'nobody left: null')) as $case) {
		$result = workspace_assistant_disabled_reader_test_run($case[0], array('ws_claude_channel_asker', 'ws_claude_asker_order'), $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('asker' => $case[1]), $result, $case[2]);
	}
}

// The task of a run handed to Claude is read as the person who asked. With
// the account off the request itself is closed: its reader is asked in
// tests/workspace_request_place_test.php ("task, account off").
function test_workspace_assistant_disabled_reader_task_of_a_run()
{
	$script = '$GLOBALS["reader"] = 0;
		function ws_task_run_given($asker, $row) { $GLOBALS["reader"] = $asker["id"]; return array("context" => null, "error" => "gone"); }
		$task = ws_api_claude_task_present(array("id" => 1, "task_id" => 5, "requested_by" => 9));
		echo json_encode(array("reader" => $GLOBALS["reader"], "task" => $task["id"]));';

	$result = workspace_assistant_disabled_reader_test_run(array(), array('ws_api_claude_task_present'), $script);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('reader' => 9, 'task' => 0), $result, 'read as the person who asked');
}

// The kinds of change and the records of a request are its asker's.
function test_workspace_assistant_disabled_reader_request()
{
	$script = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function lang($text) { return $text; }
		function api_fail_not_found($what) { echo json_encode(array("asker" => 0, "missing" => $what)); exit(0); }
		$asker = ws_api_claude_asker(array("id" => 0, "requested_by" => 9));
		echo json_encode(array("asker" => $asker["id"], "missing" => ""));';

	foreach (array(array(array(), array('asker' => 9, 'missing' => '')), array(array(9), array('asker' => 0, 'missing' => 'Request'))) as $case) {
		$result = workspace_assistant_disabled_reader_test_run($case[0], array('ws_api_claude_asker'), $script);

		if ($result === null) {
			return;
		}

		pg_assert_same($case[1], $result, 'disabled: ' . implode(', ', $case[0]));
	}
}

// An agent's brief reads the task and the tags as the person who asked: a
// disabled account is a reader with no rights, as one that is gone (0).
function test_workspace_assistant_disabled_reader_agent_brief()
{
	$script = 'function ws_agent_wake_of($row) { return null; }
		function ws_agent_request_asker_app($row) { return null; }
		function ws_agent_waited_row($row) { return $row; }
		function ws_agent_waited_messages($row, $asker) { return array(); }
		function ws_task_run_given($asker, $row) { echo json_encode(array("id" => $asker["id"], "member" => $asker["member"] ?? null)); exit(0); }
		ws_agent_brief(array("id" => 1, "name" => "Helper", "handle" => "helper"), array("id" => 1, "requested_by" => $asked_by, "channel_id" => 0, "task_id" => 5), array());';

	foreach (array(array(array(), 9, true), array(array(9), 9, false), array(array(), 0, false)) as $case) {
		$result = workspace_assistant_disabled_reader_test_run($case[0], array('ws_agent_brief'), '$asked_by = ' . $case[1] . ";\n" . $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('id' => $case[1], 'member' => $case[2]), $result, 'asked by ' . $case[1] . ', disabled: ' . implode(', ', $case[0]));
	}
}

// An agent concludes a discussion at the request of a person who reads the
// channel it is about.
function test_workspace_assistant_disabled_reader_conclude()
{
	$script = 'function ws_channel($id) { return array("id" => $id, "kind" => "thread"); }
		function ws_channel_is_thread($channel) { return $channel["kind"] === "thread"; }
		function ws_thread($id) { return array("channel_id" => $id, "closed_at" => 0); }
		function ws_message($id) { return array("id" => $id); }
		function ws_thread_parent_channel($channel) { return array("id" => 30, "kind" => "public"); }
		function ws_channel_membership($channel_id, $user_id) { return array("user_id" => $user_id); }
		function ws_can_read_channel($viewer, $channel) { return !empty($viewer["member"]); }
		function ws_thread_agent_close_problem($thread, $row, $message, $asker_in) { return $asker_in ? "" : "not in"; }
		echo json_encode(ws_thread_close_for_agent(array("channel_id" => 31, "message_id" => 5, "requested_by" => 9), "helper", true));';

	foreach (array(array(array(), true, ''), array(array(9), false, 'not in')) as $case) {
		$result = workspace_assistant_disabled_reader_test_run($case[0], array('ws_thread_close_for_agent'), $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('ok' => $case[1], 'error' => $case[2]), $result, 'disabled: ' . implode(', ', $case[0]));
	}
}
