<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the permission a tool of Pinegrap AI needs of its application
 * (includes/workspace/assistant_permission_needs.php): every tool says it in
 * a way the card "Permission needed" reads, a group that hides itself for a
 * missing permission still lets the assistant ask, and a flow is asked for
 * before it is drawn. Claude's side: its answer's flow and its MCP tools.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

// A tool as ws_ai_tools() makes them.
function assistant_permission_needs_test_tool($name, $properties = array(), $description = 'Reads.')
{
	return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description,
		'parameters' => array('type' => 'object', 'properties' => (object) $properties, 'required' => array())));
}

function assistant_permission_needs_test_reach($more = array())
{
	return array_merge(array(
		'records' => array('order' => 'orders:read', 'page' => 'pages:read'),
		'reports' => array('sales' => 'reports:read', 'visitors' => 'visitors:read'),
		'page'    => array('design:read', 'design:write'),
	), $more);
}

function assistant_permission_needs_test_named($tools, $name)
{
	foreach ($tools as $tool) {
		if ($tool['function']['name'] === $name) {
			return $tool['function'];
		}
	}

	return null;
}

// A tool with no place in the register would say its stop in words of its
// own, and no card would ask.
function test_assistant_permission_needs_register_is_whole()
{
	$register = ws_ai_permission_tool_register();
	$placed = array_merge($register['needs'], array_keys($register['refusal']), $register['own'], $register['ready'], $register['none']);
	$tools = array_merge(ws_ai_tool_names(), pg_design_ai_tool_names());

	foreach (ws_ai_tool_groups() as $group) {
		$tools = array_merge($tools, (array) $group['tools']);
	}

	foreach (ws_ai_parity() as $family) {
		$tools = array_merge($tools, (array) ($family['tools'] ?? array()));
	}

	$tools = array_values(array_unique($tools));

	pg_assert_same(array(), array_values(array_diff($tools, $placed)), 'a tool with no line in ws_ai_permission_tool_register()');
	pg_assert_same(array(), array_values(array_diff($placed, $tools)), 'a line for a tool that is gone');
	pg_assert_same(array(), array_keys(array_filter(array_count_values($placed), function ($times) {
		return $times > 1;
	})), 'one line a tool');
	pg_assert_same(array(), array_values(array_diff(pg_design_ai_tool_names(), ws_ai_permission_page_tools(), array('answer', 'fail'), $register['none'])), 'a page tool asks for the page permissions');
}

// Every refusal the register names, called for an application that holds
// nothing, names its permission in the wording the card reads.
function test_assistant_permission_needs_refusals_name_the_permission()
{
	$calls = array('ws_ai_reads_scope_refusal' => array(array('orders:read')), 'ws_ai_module_reads_scope_refusal' => array(array('orders:read')), 'ws_ai_posts_scope_refusal' => array(array('forms:write', false)));

	foreach (array_keys(ws_ai_store_scopes() + ws_ai_content_scopes()) as $type) {
		$calls['ws_ai_store_scope_refusal'][] = array($type, array());
	}

	foreach (ws_ai_wk_scopes() as $type => $row) {
		$calls['ws_ai_wk_scope_refusal'][] = array($type, '', '', array());

		foreach (array_keys($row['fields']) as $field) {
			$calls['ws_ai_wk_scope_refusal'][] = array($type, $field, '1', $row['scopes']);
		}
	}

	foreach (array_keys(ws_ai_wf_scopes()) as $type) {
		$calls['ws_ai_wf_scope_refusal'][] = array($type, array());
	}

	foreach (array_keys(ws_ai_ws_writes_scopes()) as $type) {
		$calls['ws_ai_ws_writes_scope_refusal'][] = array($type, array());
	}

	$calls['ws_ai_mk_bulk_refusal'][] = array(array('type' => 'mail_state', 'ids' => '1'), array(), array());
	$named = array_unique(call_user_func_array('array_merge', array_values(ws_ai_permission_tool_register()['refusal'])));

	foreach ($named as $function) {
		pg_assert_true(!empty($calls[$function]), $function . ' is tried here');

		foreach ((array) ($calls[$function] ?? array()) as $args) {
			$said = call_user_func_array($function, $args);
			pg_assert_true(ws_ai_permission_codes(array('error' => $said)) !== array(), $function . '(' . json_encode($args[0]) . ') names no permission: ' . $said);
		}
	}

	pg_assert_same(array('orders:read', 'pages:read'), ws_ai_permission_codes(ws_ai_permission_refusal(array('orders:read', 'pages:read'), 'not read.')));
}

// A sentence of a tool that starts as the shared one and names no permission
// raises no card.
function test_assistant_permission_needs_no_sentence_of_its_own()
{
	$shared = "/^Pinegrap AI\\\\'s application lacks the (permission '|permission [a-z_]+:[a-z_]+|[a-z_]+:[a-z_]+ permission)/";

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/ai*.php') as $file) {
		preg_match_all("/'(?:error' => '|)(Pinegrap AI\\\\'s application [^\n]*)/", (string) file_get_contents($file), $found);

		foreach ($found[1] as $said) {
			if (strpos($said, ' lacks ') !== false) {
				pg_assert_true(preg_match($shared, $said) === 1, basename($file) . ': ' . substr($said, 0, 120));
			}
		}
	}
}

// A group of tools that hides itself says why here: a new one that hides for
// a permission no request starts without is turned red until its kind of
// stop is named.
function test_assistant_permission_needs_groups_that_hide()
{
	// Hides for a permission, and is offered back by ws_ai_permission_tools_with().
	$back = array('ws_report_ai_offered');
	// Asks only for the permissions no request starts without.
	$ready = array('ws_mail_ai_offered', 'ws_search_ai_offered', 'ws_runs_ai_base_offered', 'ws_runs_ai_flows_offered', 'ws_runs_ai_waiting_offered', 'ws_page_ai_offered', 'ws_canvas_ai_offered');
	// Hides by the person's own right or the request alone; the tool's own
	// refusal names the permission.
	$person = array('ws_ai_allowance_offered', 'ws_ai_module_reads_offered', 'ws_ai_own_plans_offered', 'ws_ai_posts_offered', 'ws_ai_reads_offered', 'ws_ai_screen_offered', 'ws_flow_ai_offered', 'ws_scheduled_draft_ai_offered');
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		preg_match_all('/^function (ws_[a-z_]+_offered)\(\$row, \$asker/m', (string) file_get_contents($file), $names);
		$found = array_merge($found, $names[1]);
	}

	sort($found);
	$known = array_merge($back, $ready, $person);
	sort($known);
	pg_assert_same($known, $found, 'each group of tools names here how it hides');

	foreach ($person as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true(strpos($source, 'scopes') === false && strpos($source, 'scope_held') === false, $function . ' hides for a permission');
	}

	foreach (array('ws_mail_ai_scope_held', 'ws_search_ai_scope_held', 'ws_runs_ai_scope_held') as $function) {
		preg_match_all("/'([a-z_]+:[a-z_]+)'/", pg_test_function_source($function), $asked);
		pg_assert_true($asked[1] !== array(), $function . ' names what it asks');
		pg_assert_same(array(), array_values(array_diff($asked[1], ws_ai_required_scopes())), $function . ' asks for more than a request starts with');
	}
}

// What only the application's permission keeps away stays known.
function test_assistant_permission_needs_tools_stay_known()
{
	$tools = array(
		assistant_permission_needs_test_tool('search_records', array('type' => array('type' => 'string', 'enum' => array('all', 'user', 'page')))),
		assistant_permission_needs_test_tool('read_record', array('type' => array('type' => 'string', 'enum' => array('page')))),
	);
	$reach = assistant_permission_needs_test_reach();
	$app = array('workspace:read', 'pages:read', 'visitors:read');
	$out = ws_ai_permission_tools_with($tools, $reach, $app);

	pg_assert_same(array('all', 'user', 'page', 'order'), assistant_permission_needs_test_named($out, 'search_records')['parameters']['properties']->type['enum']);
	pg_assert_contains('asks a person for it', assistant_permission_needs_test_named($out, 'search_records')['description']);
	pg_assert_same($tools[1], $out[1], 'said once');
	pg_assert_same(array('sales'), assistant_permission_needs_test_named($out, 'read_report')['parameters']['properties']->report['enum']);
	pg_assert_true(assistant_permission_needs_test_named($out, 'read_page') !== null, 'the page tools are known in a channel');
	pg_assert_same(array('all', 'user', 'page'), $tools[0]['function']['parameters']['properties']->type['enum'], 'the tools handed in stay as they were');

	$talk = ws_ai_permission_tools_with(array(assistant_permission_needs_test_tool('ask_page_design')), $reach, $app);
	pg_assert_same(null, assistant_permission_needs_test_named($talk, 'read_page'), 'a talk asks through ask_page_design');
}

// Nothing is sent more when nothing is missing, nor for a person without
// the right.
function test_assistant_permission_needs_tools_unchanged()
{
	$tools = array(assistant_permission_needs_test_tool('search_records', array('type' => array('type' => 'string', 'enum' => array('all')))));
	$none = array('records' => array(), 'reports' => array(), 'page' => array());

	pg_assert_same($tools, ws_ai_permission_tools_with($tools, assistant_permission_needs_test_reach(), array('orders:read', 'pages:read', 'reports:read', 'visitors:read', 'design:read', 'design:write')));
	pg_assert_same($tools, ws_ai_permission_tools_with($tools, $none, array()), 'the person lacks the right');
}

// The tools brought back are named in load_tools' line, not sent in every
// step.
function test_assistant_permission_needs_tools_are_loaded_when_called_for()
{
	$sent = ws_ai_tools_pick(ws_ai_permission_tools_with(array(assistant_permission_needs_test_tool('answer')), assistant_permission_needs_test_reach(), array()), array());

	pg_assert_same(null, assistant_permission_needs_test_named($sent, 'read_report'));
	pg_assert_same(null, assistant_permission_needs_test_named($sent, 'read_page'));
	pg_assert_contains('read_report', json_encode(assistant_permission_needs_test_named($sent, 'load_tools')));

	foreach (array('ws_ai_tools_offered', 'ws_ai_load_tools_run') as $function) {
		pg_assert_contains('ws_ai_request_tools($row)', pg_test_function_source($function));
	}

	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_step'), 'ws_ai_permission_tool_run('), 'both places a step runs a tool');
	pg_assert_true(strpos(pg_test_function_source('ws_ai_step'), 'ws_ai_tool_run(') === false);
}

function test_assistant_permission_needs_of_a_call()
{
	$reach = assistant_permission_needs_test_reach();

	pg_assert_same(array('orders:read'), ws_ai_permission_needs('search_records', array('type' => 'Order', 'query' => 'x'), $reach));
	pg_assert_same(array('pages:read'), ws_ai_permission_needs('read_record', array('type' => 'page', 'id' => 4), $reach));
	pg_assert_same(array(), ws_ai_permission_needs('read_record', array('type' => 'invoice', 'id' => 4), $reach), 'the person has no right to it');
	pg_assert_same(array(), ws_ai_permission_needs('search_records', array('type' => array('order')), $reach));
	pg_assert_same(array('reports:read'), ws_ai_permission_needs('read_report', array('report' => 'sales'), $reach));
	pg_assert_same(array('design:read', 'design:write'), ws_ai_permission_needs('page_css', array(), $reach));
	pg_assert_same(array('design:read', 'design:write'), ws_ai_permission_needs('load_tools', array('names' => array('read_page', 'page_css')), $reach));
	pg_assert_same(array(), ws_ai_permission_needs('load_tools', array('names' => array('read_page', 'read_report')), $reach), 'the rest is loaded');
	pg_assert_same(array(), ws_ai_permission_needs('propose_task', array(), $reach));
}

function test_assistant_permission_needs_search_says_where_it_did_not_look()
{
	$empty = array('results' => array(), 'count' => 0, 'note' => 'Nothing matched.');

	pg_assert_contains('order, invoice', ws_ai_permission_search_note($empty, array('type' => 'all'), array('order', 'invoice'))['note']);
	pg_assert_same($empty, ws_ai_permission_search_note($empty, array('type' => 'page'), array('order')));
	pg_assert_same($empty, ws_ai_permission_search_note($empty, array('type' => 'all'), array()));
	pg_assert_same(array('results' => array(1)), ws_ai_permission_search_note(array('results' => array(1)), array('type' => 'all'), array('order')));
}

// One place names what each kind of box needs; a new kind has to be there.
function test_assistant_permission_needs_every_box_kind()
{
	foreach (array_keys(ws_flow_kinds()) as $kind) {
		pg_assert_true(is_array(ws_flow_box_needs($kind)), $kind . ' has no line in ws_flow_box_needs()');
	}

	pg_assert_same(null, ws_flow_box_needs('nothing'));
	pg_assert_same(array(array('forms:write', 'pages:write')), ws_flow_box_needs('write_post'));
	pg_assert_same(array(array('forms:write')), ws_flow_box_needs('write_post', array('home' => '12')));
	pg_assert_same(array(array('pages:write')), ws_flow_box_needs('write_post', array('home' => -3)));
	pg_assert_same(array(array('forms:read')), ws_flow_box_needs('assist', array('mode' => 'list', 'source' => 'form:5')));
	pg_assert_same(array(), ws_flow_box_needs('assist', array('mode' => 'list', 'source' => 'form:5', 'assistant' => 'claude')));
}

function test_assistant_permission_needs_boxes_lack()
{
	$sent = ws_flow_ai_sent_boxes(array('boxes' => array(array('id' => 'a', 'kind' => 'schedule'), array('id' => 'b', 'kind' => 'write_post', 'label' => 'Weekly post'), 'x')));
	$changes = ws_flow_ai_sent_boxes(array('changes' => array(array('op' => 'remove', 'id' => 'a'), array('op' => 'add', 'kind' => 'write_post', 'settings' => array('home' => 4)))));
	$person = array('forms:write', 'pages:write', 'workspace:read');

	pg_assert_same(array('schedule', 'write_post'), array_column($sent, 'kind'));
	pg_assert_same(4, $changes[0]['config']['home']);
	pg_assert_same(array('permission' => array('forms:write'), 'boxes' => array('"Weekly post"'), 'person' => array()), ws_flow_boxes_lack($sent, array('workspace:read'), $person));
	pg_assert_same(array('pages:write'), ws_flow_boxes_lack($sent, array(), $person, false, 'pages:write')['permission']);
	pg_assert_same(array(), ws_flow_boxes_lack($sent, array('pages:write'), $person)['permission'], 'one of the two is enough');
	pg_assert_same(array('forms:write'), ws_flow_boxes_lack($sent, array('pages:write'), $person, false)['permission'], 'unless it opens no place');
	pg_assert_same(array('permission' => array(), 'boxes' => array(), 'person' => array('"Weekly post"')), ws_flow_boxes_lack($sent, array(), array('workspace:read')), 'the person\'s own right is never asked for');
}

// One question at a time: the place first, then the channel.
function test_assistant_permission_needs_flow_question()
{
	$box = function ($kind, $config = array()) {
		return array('kind' => $kind, 'name' => '', 'config' => $config);
	};
	$homes = array(array('home' => 4, 'name' => 'Our journal'), array('home' => -2, 'name' => 'News'));
	$both = array($box('write_post'), $box('post'));

	pg_assert_contains('Our journal (home 4); News (home -2)', ws_flow_boxes_question($both, $homes));
	pg_assert_contains('has no channel', ws_flow_boxes_question($both, array($homes[0])), 'one place needs no question');
	pg_assert_same('', ws_flow_boxes_question(array($box('write_post', array('home' => 4)), $box('post', array('channel_id' => 3))), $homes));
	pg_assert_same('', ws_flow_boxes_question(array($box('post', array('channel_id' => -1)), $box('email')), $homes), 'the channel joined');
}

// Claude: the flow of its answer and an MCP tool behind a permission.
function test_assistant_permission_needs_claude()
{
	$refusal = pg_test_function_source('ws_flow_draft_answer_refusal');
	pg_assert_true(strpos($refusal, 'ws_ai_permission_claude_flow_stop(') < strpos($refusal, 'ws_flow_ai_problem_texts('), 'asked before the draft is checked');
	pg_assert_contains("ws_ai_permission_keep(\$row, \$stop['permission'], 'ai')", pg_test_function_source('ws_ai_permission_claude_flow_stop'), 'the box is Pinegrap AI\'s');

	$mcp = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
	$mcp = substr($mcp, strpos($mcp, 'function pg_mcp_caller_tool_refusal('), 1200);
	pg_assert_contains('api_fail_scope_card(', $mcp);
}
