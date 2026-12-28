<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that nothing is written in the name of a disabled account by an
 * assistant: a disabled account is no reader and no writer for Pinegrap AI,
 * Claude or an agent, the person who asked stands in for a disabled owner of
 * the application, nobody writes where both are disabled, and what is left
 * unwritten says why. The functions run in a PHP of their own, over a
 * stand-in for the user table.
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
require_once(__DIR__ . '/helpers/function_text.php');

// Runs $script over the sources of the functions the writer is chosen with.
// Account 4 owns the applications, 9 asked; $disabled are the disabled ids.
// The script echoes JSON; null when PHP cannot be started again.
function workspace_assistant_disabled_writer_test_run(array $disabled, $script, array $more = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwriter');

	if ($file === false) {
		return null;
	}

	$setup = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/site_keeper_number.php';
$GLOBALS['log'] = array();
$channel = array('id' => 30, 'name' => 'general', 'kind' => 'public', 'archived_at' => 0);
$talk = array('id' => 31, 'name' => 'talk', 'kind' => 'assistant', 'archived_at' => 0);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function person($id) { return array('id' => (int) $id, 'role' => 1, 'member' => ((int) $id > 0)); }
function pg_user_id_is_disabled($id) { return in_array((int) $id, $GLOBALS['disabled'], true); }
function pg_load_user_row($id) { return ((int) $id > 0) ? array('id' => (int) $id) : null; }
function ws_viewer($row) { return person($row['id']); }
function ws_can_post_channel($viewer, $channel) { return !empty($viewer['member']) && ((int) $channel['archived_at'] === 0); }
function ws_channel_is_assistant_talk($channel) { return $channel['kind'] === 'assistant'; }
function ws_talk_answer_writer($asker, $channel) { return is_array($asker) ? $asker : null; }
function ws_ai_app() { return array('id' => 2, 'owner_user_id' => 4); }
function ws_claude_app($id = 0) { return array('id' => 3, 'owner_user_id' => 4, 'status' => 'active', 'scopes' => array()); }
function ws_ai_log($what) { $GLOBALS['log'][] = $what; }
function who($writer) { return $writer ? (int) $writer['id'] : 0; }
PHP;

	$sources = implode("\n", pg_test_functions_followed(array_merge(array('ws_ai_viewer', 'ws_ai_owner', 'ws_assistant_writer'), $more), $setup . $script));

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $setup . "\n"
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

// The answer, the digest and the suggestion of an e-mail conversation choose
// their writer with the same call: owner and asker as ws_ai_viewer() reads
// them.
function test_workspace_assistant_disabled_writer_pinegrap_ai()
{
	$script = 'echo json_encode(array("who" => who(ws_assistant_writer(ws_ai_owner(), ws_ai_viewer(9), $channel))));';

	foreach (array(array(array(), 4, 'both enabled: the owner'), array(array(4), 9, 'a disabled owner: the person who asked'), array(array(9), 4, 'a disabled asker: the owner'), array(array(4, 9), 0, 'both disabled: nobody')) as $case) {
		$result = workspace_assistant_disabled_writer_test_run($case[0], $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('who' => $case[1]), $result, $case[2]);
	}
}

// Claude's and an agent's routes hand the writer accounts read another way
// (ws_change_viewer_for_id()), so the writer asks itself; a talk is answered
// through its one person.
function test_workspace_assistant_disabled_writer_asks_itself()
{
	$script = 'echo json_encode(array("channel" => who(ws_assistant_writer(person(4), person(9), $channel)), "talk" => who(ws_assistant_writer(person(4), person(9), $talk)), "gone" => who(ws_assistant_writer(null, person(9), $channel))));';

	foreach (array(array(array(), array(4, 9, 9)), array(array(4), array(9, 9, 9)), array(array(9), array(4, 0, 0)), array(array(4, 9), array(0, 0, 0))) as $case) {
		$result = workspace_assistant_disabled_writer_test_run($case[0], $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array_combine(array('channel', 'talk', 'gone'), $case[1]), $result, 'disabled: ' . implode(', ', $case[0]));
	}
}

// A flow job's card by Claude or by an application's agent goes through the
// person the flow runs for where the application's owner is disabled.
function test_workspace_assistant_disabled_writer_job_card()
{
	$script = 'function ws_assist_agents_kind($name) { return "app"; }
		function ws_assist_agent_row($name) { return array("app_id" => 3); }
		$job = array("actor_id" => 9, "assistant" => "agent:1");
		$claude = ws_assist_claude_card_writer($job, $channel);
		$agent = ws_assist_agents_card_writer($job, $channel);
		echo json_encode(array(who($claude["writer"] ?? null), who($agent["writer"] ?? null)));';

	foreach (array(array(array(), 4), array(array(4), 9), array(array(4, 9), 0)) as $case) {
		$result = workspace_assistant_disabled_writer_test_run($case[0], $script, array('ws_assist_claude_card_writer', 'ws_assist_agents_card_writer'));

		if ($result === null) {
			return;
		}

		pg_assert_same(array($case[1], $case[1]), $result, 'disabled: ' . implode(', ', $case[0]));
	}
}

// Claude answers with its application's key, which a disabled owner's
// account closes: the asker is told at once that Claude cannot answer yet.
function test_workspace_assistant_disabled_writer_claude_not_ready()
{
	$script = 'function ws_claude_schema_ready() { return true; }
		function ws_claude_config() { return array("enabled" => true, "routine_url" => "https://example.com", "token_set" => true); }
		function ws_claude_required_scopes() { return array(); }
		function ws_claude_url_valid($url) { return true; }
		echo json_encode(ws_claude_missing());';
	$enabled = workspace_assistant_disabled_writer_test_run(array(), $script, array('ws_claude_missing'));
	$disabled = workspace_assistant_disabled_writer_test_run(array(4), $script, array('ws_claude_missing'));

	if (($enabled === null) || ($disabled === null)) {
		return;
	}

	pg_assert_same(array(), $enabled, 'an enabled owner: nothing is missing');
	pg_assert_same(array('The account that owns the application chosen for Claude is disabled.'), $disabled, 'a disabled owner is said');
}

// A suggestion nobody can write leaves a Site Log line, and asks nothing.
function test_workspace_assistant_disabled_writer_mail_suggestion()
{
	$script = 'function db_item($sql) { return array("id" => 7, "box_id" => 1, "message_id" => 11); }
		function ws_mail_box($id) { return array("id" => 1, "created_by" => 9); }
		function ws_mail_triage_due($box, $new, $ready) { return true; }
		function ws_mail_triage_ai_ready() { return true; }
		function ws_ai_config($fresh = false) { return array("hold_until" => 0); }
		function ws_message($id) { return array("id" => $id, "channel_id" => 30, "sender_id" => 5, "deleted_at" => 0); }
		function ws_channel($id) { return $GLOBALS["channel"]; }
		function ws_ai_channel_allowed($channel) { return true; }
		$sent = ws_mail_triage_run(7);
		echo json_encode(array("sent" => $sent, "log" => $GLOBALS["log"]));';
	$result = workspace_assistant_disabled_writer_test_run(array(4, 9), $script, array('ws_mail_triage_run'));

	if ($result === null) {
		return;
	}

	pg_assert_same(false, $result['sent'] ?? ($result['error'] ?? null), 'nothing is written');
	pg_assert_same(1, count($result['log'] ?? array()), 'one line in the Site Log');
}

// A note on a task goes through the same two people, and an answer the
// asker's account no longer carries says so.
function test_workspace_assistant_disabled_writer_note_and_reason()
{
	pg_assert_contains('$writer = ws_ai_owner() ?: $asker;', pg_test_function_source('ws_ai_tool_run'), 'a task note through the person who asked');
	pg_assert_contains("lang('The person who asked is no longer a member of the workspace.')", pg_test_function_source('ws_ai_deliver'), 'the reason on the request');
}
