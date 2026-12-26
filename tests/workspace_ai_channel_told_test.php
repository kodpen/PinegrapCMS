<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two channel questions of the assistants' reading tools
 * (includes/workspace/ai.php): may whoever answers be asked in this channel
 * (ws_ai_loop_channel_allowed()), and may what another channel holds go
 * into the answer (ws_ai_loop_channel_told()). The product's own functions
 * run here over channels kept in an array; only what they read from the
 * database is stood in for.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The gates in a namespace of their own, over the stood-in rows below.
function workspace_ai_channel_told_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace ws_ai_channel_told_test;\n"
		. 'function ws_model_running() { return $GLOBALS["wact_running"]; }'
		. 'function ws_talk_assistant_on($value) { return true; }'
		. 'function ws_thread_parent_channel($channel) { return workspace_ai_channel_told_channels()[$channel["parent"]]; }'
		. 'function ws_agent_reach_row($channel, $agent_id) { return $channel["rows"][$agent_id] ?? null; }'
		. 'function workspace_ai_channel_told_channels() { return \workspace_ai_channel_told_channels(); }';

	foreach (array('ws_ai_channel_allowed', 'ws_ai_loop_channel_allowed', 'ws_ai_loop_channel_told', 'ws_model_channel_allowed', 'ws_model_channel_verdict', 'ws_report_ai_channel_passes') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

// Assistant 7 is the one asked; 8 is another one.
function workspace_ai_channel_told_channels()
{
	$row = array(7 => array('allowed' => 1));

	return array(
		'public'         => array('id' => 1, 'kind' => 'public', 'ai_access' => 0, 'rows' => $row),
		'public_alone'   => array('id' => 2, 'kind' => 'public', 'ai_access' => 0, 'rows' => array()),
		'private_model'  => array('id' => 3, 'kind' => 'private', 'ai_access' => 0, 'rows' => $row),
		'private_ai'     => array('id' => 4, 'kind' => 'private', 'ai_access' => 1, 'rows' => array()),
		'private_both'   => array('id' => 5, 'kind' => 'private', 'ai_access' => 1, 'rows' => $row),
		'closed'         => array('id' => 6, 'kind' => 'public', 'ai_access' => 2, 'rows' => $row),
		'closed_thread'  => array('id' => 7, 'kind' => 'thread', 'parent' => 'closed', 'rows' => $row),
		'private_thread' => array('id' => 8, 'kind' => 'thread', 'parent' => 'private_model', 'rows' => $row),
		'guest'          => array('id' => 9, 'kind' => 'guest', 'ai_access' => 1, 'rows' => $row),
		'switched_off'   => array('id' => 10, 'kind' => 'public', 'ai_access' => 0, 'rows' => array(7 => array('allowed' => 0))),
		'own_talk'       => array('id' => 11, 'kind' => 'assistant', 'assistant' => 'model:7'),
		'other_talk'     => array('id' => 12, 'kind' => 'assistant', 'assistant' => 'model:8'),
		'ai_talk'        => array('id' => 13, 'kind' => 'assistant', 'assistant' => 'ai'),
	);
}

// The channels a gate lets through, by name.
function workspace_ai_channel_told_open($gate, $running, $arguments = array())
{
	workspace_ai_channel_told_load();
	$GLOBALS['wact_running'] = $running;
	$open = array();

	foreach (workspace_ai_channel_told_channels() as $name => $channel) {
		if (call_user_func_array('ws_ai_channel_told_test\\' . $gate, array_merge(array($channel), $arguments))) {
			$open[] = $name;
		}
	}

	unset($GLOBALS['wact_running']);

	return $open;
}

// A model assistant reads the site where it may be asked: in its own talk
// and in a private channel opened to it alone too; not in a channel closed
// on purpose or its discussion, a guest's room, another assistant's talk.
function test_workspace_ai_channel_told_model_reads_where_asked()
{
	$asked = array('public', 'private_model', 'private_both', 'private_thread', 'own_talk');

	pg_assert_same($asked, workspace_ai_channel_told_open('ws_ai_loop_channel_allowed', array('id' => 7)));
	pg_assert_same($asked, workspace_ai_channel_told_open('ws_report_ai_channel_passes', array('id' => 7)), 'the reading tools ask the same');
}

function test_workspace_ai_channel_told_pinegrap_ai_unchanged()
{
	$open = array('public', 'public_alone', 'private_ai', 'private_both', 'switched_off', 'ai_talk');

	foreach (array('ws_ai_channel_allowed', 'ws_ai_loop_channel_allowed', 'ws_report_ai_channel_passes', 'ws_ai_loop_channel_told') as $gate) {
		pg_assert_same($open, workspace_ai_channel_told_open($gate, null), $gate);
	}

	pg_assert_same($open, workspace_ai_channel_told_open('ws_ai_loop_channel_told', null, array(3)), 'asked in a channel closed to it: still not told');
}

// Another channel's words are read by whoever reads the answer: told only
// where the channel is open to Pinegrap AI too. The request's own channel is
// told by the assistant's own rule.
function test_workspace_ai_channel_told_other_channels()
{
	$model = array('id' => 7);

	pg_assert_same(array('public', 'private_both'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', $model), 'no channel of its own');
	pg_assert_same(array('public', 'private_both'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', $model, array(1)), 'asked in a public channel: a private one opened to it alone stays there');
	pg_assert_same(array('public', 'private_model', 'private_both'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', $model, array(3)), 'asked in that channel');
	pg_assert_same(array('public', 'private_both', 'own_talk'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', $model, array(11)), 'asked in its own talk');
	pg_assert_same(array('public', 'private_both'), workspace_ai_channel_told_open('ws_ai_loop_channel_told', $model, array(6)), 'a channel closed on purpose is not told in itself either');
}

// The pair is written once, and the tools that take a channel or a message
// by its number ask about the channel they were asked in.
function test_workspace_ai_channel_told_one_place()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*_ai.php') as $file) {
		pg_assert_false((bool) preg_match('/^(?! \*).*ws_ai_channel_allowed\(/m', (string) file_get_contents($file)), basename($file) . ' asks through the loop\'s gates');
	}

	foreach (array('ws_ai_module_reads_memory', 'ws_ai_bk_read') as $function) {
		pg_assert_contains("!ws_ai_loop_channel_told(\$channel, (int) (\$here['id'] ?? 0))", pg_test_function_source($function), $function);
	}

	pg_assert_contains("(int) (ws_report_ai_request_channel(\$row)['id'] ?? 0)", pg_test_function_source('ws_ai_file_tool_run'));
	pg_assert_same(3, preg_match_all('/ws_ai_image_can_open\(\$asker, \$(?:candidate|file), \$asked_in\)/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php')), 'pictures too');
	pg_assert_contains('ws_search_ai_channel_reached($asker, $channel, $asked_in)', pg_test_function_source('ws_ai_file_channel_reached'));
}
