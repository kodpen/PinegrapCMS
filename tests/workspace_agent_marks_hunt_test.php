<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an agent that was switched off or removed is named and
 * marked where it stands from before: a task it holds, an approval it was
 * asked for, its tag in a message, its row in Channel info.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/function_text.php');

// Functions copied under a prefix, what they ask of the site answered here.
function workspace_agent_marks_hunt_copy($prefix, $names, $answers)
{
	if (function_exists($prefix . $names[0])) {
		return;
	}

	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function ' . $prefix . $name . '() { ' . $body . " }\n";
	}

	foreach ($names as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($names, array_keys($answers))) . ')\(/', $prefix . '$1(', $code));
}

function test_workspace_agent_marks_hunt_name_of_a_task_holder()
{
	workspace_agent_marks_hunt_copy('amha_', array('ws_assistant_name', 'ws_agent_name_of_key'), array(
		'ws_assistant'         => 'return null;',
		'ws_proposal_name'     => 'return "";',
		'ws_assistant_mcp_id'  => 'return 0;',
		'ws_agent'             => '$rows = array(13 => array("id" => 13, "kind" => "app", "name" => "Scout", "handle" => "scout"), 17 => array("id" => 17, "kind" => "model", "name" => "", "handle" => "gem")); return $rows[func_get_arg(0)] ?? null;',
	));

	pg_assert_same('Scout', amha_ws_assistant_name('agent:13'), 'one switched off keeps its name');
	pg_assert_same('@gem', amha_ws_assistant_name('model:17'), 'one without a name reads as its handle');
	pg_assert_same(lang('The agent'), amha_ws_assistant_name('agent:21'), 'a removed one never reads as its key');
	pg_assert_same(lang('AI assistant'), amha_ws_assistant_name('model:20'));
	pg_assert_same(lang('The agent'), amha_ws_assistant_name('agent:17'), 'a number that is another kind\'s now');
	pg_assert_same('Claude', amha_ws_assistant_name('claude'));
}

function test_workspace_agent_marks_hunt_name_on_an_approval()
{
	workspace_agent_marks_hunt_copy('amhb_', array('ws_approval_agents_card', 'ws_approval_agent_label'), array(
		'ws_approval_agents_ready' => 'return true;',
		'db_items'                 => 'return array(array("approval_id" => 4, "agent" => "agent:21", "decision" => "pending", "note" => "", "decided_at" => 0));',
		'ws_approval_agent_row'    => 'return null;',
		'ws_agent'                 => 'return null;',
		'ws_agent_name_of_key'     => 'return ws_agent_name_shown(func_get_arg(0), null);',
	));

	pg_assert_same(lang('The agent'), amhb_ws_approval_agents_card(array(4))[4][0]['name'], 'on the card');
	pg_assert_same(lang('The agent'), amhb_ws_approval_agent_label('agent:21'), 'in the result line');
}

function test_workspace_agent_marks_hunt_tag_of_one_switched_off()
{
	workspace_agent_marks_hunt_copy('amhc_', array('ws_agent_tags_drawn'), array(
		'ws_agent_tags'   => 'return array(5 => array("handle" => "scout", "name" => "Scout", "face" => array()));',
		'ws_agents_ready' => 'return true;',
		'db_items'        => '$GLOBALS["amhc"][] = func_get_arg(0); return array(array("id" => 17, "kind" => "model", "app_id" => 23, "handle" => "gem", "name" => "Gem", "provider" => "gemini", "avatar" => ""));',
	));

	$GLOBALS['amhc'] = array();
	$tags = amhc_ws_agent_tags_drawn(array(5, 23));

	pg_assert_same('gem', $tags[23]['handle'], 'an earlier mention still reads as the agent');
	pg_assert_same('mark', $tags[23]['face']['avatar_kind']);
	pg_assert_same('scout', $tags[5]['handle']);

	amhc_ws_agent_tags_drawn(array(5));
	pg_assert_same(1, count($GLOBALS['amhc']), 'nothing is read while every tag is an active agent\'s');

	foreach (array('refs.php', 'messages.php') as $file) {
		pg_assert_contains('ws_agent_tags_drawn(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' draws tags with it');
	}
}

function test_workspace_agent_marks_hunt_paused_assistant_is_not_ready()
{
	$row = array('agent' => array('id' => 17, 'kind' => 'model', 'handle' => 'gem', 'name' => 'Gem', 'status' => 'paused'), 'wake_rule' => 'mention');
	$paused = ws_channel_member_agent($row, 1700000000, array());

	pg_assert_same(array('', '', 'paused'), array($paused['seen'], $paused['seen_rest'], $paused['state']));

	$row['agent']['status'] = 'active';
	pg_assert_same(lang('Always ready'), ws_channel_member_agent($row, 1700000000, array())['seen']);
}
