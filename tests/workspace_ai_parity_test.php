<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the register of what Claude reaches against what Pinegrap AI
 * has (ai_parity.php): every route of the Site API, the modules' included,
 * is in one family; a family Claude has names a tool or a reason; every
 * tool named exists; the channel's tools are folded in. The other way: each
 * tool, change kind and write route has its row, a route that is no MCP tool
 * its reason; a missing row is printed as the line to add.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// Every route id the Site API can answer: its own and every module's,
// whichever modules this site has switched on.
function ws_ai_parity_test_route_ids()
{
	return array_keys(ws_ai_parity_test_methods());
}

// Every route id with its method.
function ws_ai_parity_test_methods()
{
	$methods = array();

	foreach (ws_ai_parity_test_routes() as $id => $route) {
		$methods[$id] = strtoupper((string) $route['method']);
	}

	return $methods;
}

// The route rows by id.
function ws_ai_parity_test_routes()
{
	static $routes = null;

	if ($routes === null) {
		$routes = array_column(array_merge(api_all_routes(), ws_api_routes(), erp_api_routes(), translate_api_routes()), null, 'id');
	}

	return $routes;
}

// Whether an id is the second address of a route that is there: it stands
// with that route and has no row.
function ws_ai_parity_test_is_twin($id)
{
	return (substr($id, -5) === '_post') && isset(ws_ai_parity_test_routes()[substr($id, 0, -5)]);
}

// Every tool Pinegrap AI may be given; a tool sent only when its group is
// called for (write_document) is given too.
function ws_ai_parity_test_tools()
{
	$names = ws_ai_tool_names();

	foreach (ws_ai_tool_groups() as $group) {
		$names = array_merge($names, (array) $group['tools']);
	}

	return array_values(array_unique($names));
}

// Every change kind: what ws_change_types() gives here, what the leave card
// classes, and every kind written in the module's files, as a test run has
// no tables and ws_change_types() drops what a site does not run.
function ws_ai_parity_test_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = array_merge(array_keys(ws_change_types()), array_keys(ws_talk_leave_kinds()));

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
			preg_match_all("/(?:'([a-z_0-9]+)'\s*=>|\\$[a-z_]+\['([a-z_0-9]+)'\]\s*=)\s*array\(\s*'label'\s*=>[^\n]*\n(?:\s*'area'\s*=>[^\n]*\n)?\s*'right'\s*=>/", (string) file_get_contents($file), $found);
			$kinds = array_merge($kinds, array_filter($found[1]), array_filter($found[2]));
		}

		$kinds = array_values(array_unique($kinds));
	}

	return $kinds;
}

// A row that names no route or tool: a sentence of what is missed, or a
// file of the memory. '' when it is right, null for a row that names one.
function ws_ai_parity_test_reason_fault($value)
{
	if (strpos($value, 'owed:') === 0) {
		return (strlen(ws_ai_parity_owed($value)) > 10) ? '' : 'owed: says in one line what a person would miss';
	}

	if (strpos($value, 'left_out:') === 0) {
		$file = 'docs/memory/' . ws_ai_parity_left_out($value) . '.md';

		return is_file(dirname(__DIR__) . '/' . $file) ? '' : $file . ' is not there';
	}

	return null;
}

// The words a missing row is reported with: the line and where it goes.
function ws_ai_parity_test_add($what, $id, $file, $function, $example)
{
	return $what . ' ' . $id . " has no row. Add to " . $function . "() in pinegrap/includes/workspace/" . $file . ":  '" . $id . "' => '" . $example . "',  or 'owed:<what a person would miss>', or 'left_out:<file under docs/memory>'";
}

// Every route is in a family, so a route added later fails here until it
// is placed.
function test_ws_ai_parity_every_route_placed()
{
	$families = ws_ai_parity();
	$ids = ws_ai_parity_test_route_ids();

	pg_assert_true(count($ids) > 800, 'the modules\' routes are counted too');

	foreach ($ids as $id) {
		pg_assert_true(ws_ai_parity_family_of($id, $families) !== '', 'route ' . $id . ' is in a family of ws_ai_parity()');
	}
}

// Every entry matches a route, and no entry stands in two families: a
// route belongs to one family only.
function test_ws_ai_parity_entries_match_once()
{
	$ids = ws_ai_parity_test_route_ids();
	$seen = array();

	foreach (ws_ai_parity() as $key => $family) {
		foreach ($family['routes'] as $entry) {
			pg_assert_true(!isset($seen[$entry]), $key . ': ' . $entry . ' is in one family only');
			$seen[$entry] = $key;

			$prefix = (substr($entry, -2) === '.*') ? substr($entry, 0, -1) : '';
			$matches = array_filter($ids, function ($id) use ($entry, $prefix) {
				return ($prefix !== '') ? (strpos($id, $prefix) === 0) : ($id === $entry);
			});

			pg_assert_true(count($matches) > 0, $key . ': ' . $entry . ' matches a route');
		}
	}
}

// The longest entry decides: a pin is in the pins family, not in messages.
function test_ws_ai_parity_longest_entry_wins()
{
	$families = ws_ai_parity();

	pg_assert_same('pins', ws_ai_parity_family_of('workspace.messages.pin', $families));
	pg_assert_same('messages', ws_ai_parity_family_of('workspace.messages.create', $families));
	pg_assert_same('canvas', ws_ai_parity_family_of('workspace.messages.canvas.get', $families));
	pg_assert_same('agents', ws_ai_parity_family_of('workspace.channels.agents.list', $families));
	pg_assert_same('channels', ws_ai_parity_family_of('workspace.channels.list', $families));
	pg_assert_same('', ws_ai_parity_family_of('nothing.like.this', $families));
	pg_assert_same('', ws_ai_parity_family_of('workspace.searchable', $families), 'an exact entry is not a prefix');
}

// A family Claude has names a tool, a step that brings it or the reason it
// is not given; a reason never stands beside a tool or a step.
function test_ws_ai_parity_tool_or_reason()
{
	$reasons = ws_ai_parity_reasons();

	foreach (ws_ai_parity() as $key => $family) {
		pg_assert_true(in_array($family['area'], array('inputs', 'workspace', 'store', 'content', 'not_given'), true), $key . ': known area');
		pg_assert_true($family['label'] !== '', $key . ': has a label');
		pg_assert_true(in_array($family['step'], array('', 'owed'), true), $key . ': waits for a row or for nothing');

		if ($family['not_for'] !== '') {
			pg_assert_true(isset($reasons[$family['not_for']]), $key . ': its reason is listed');
			pg_assert_same(array(), $family['tools'], $key . ': not given, so no tool');
			pg_assert_same('', $family['step'], $key . ': not given, so no step');
		} else {
			pg_assert_true(!empty($family['tools']) || ($family['step'] !== ''), $key . ': a tool, a step or a reason');
		}

		if ($family['area'] === 'not_given') {
			pg_assert_true($family['not_for'] !== '', $key . ': the not-given area says why');
		}
	}
}

// Every tool named is one Pinegrap AI is given.
function test_ws_ai_parity_tools_exist()
{
	$names = ws_ai_parity_test_tools();

	foreach (ws_ai_parity() as $key => $family) {
		foreach ($family['tools'] as $tool) {
			pg_assert_true(in_array($tool, $names, true), $key . ': tool ' . $tool . ' is given to Pinegrap AI');
		}
	}
}

// Each channel tool is a family, with its routes and assistant tools, and
// a tool kept from the assistants is a family not given.
function test_ws_ai_parity_channel_tools_folded_in()
{
	$families = ws_ai_parity();
	$folded = array();

	foreach ($families as $key => $family) {
		if ($family['channel_tool'] !== '') {
			$folded[$family['channel_tool']] = $key;
		}
	}

	foreach (ws_channel_tools() as $name => $tool) {
		pg_assert_true(isset($folded[$name]), 'channel tool ' . $name . ' is a family');

		if (!isset($folded[$name])) {
			continue;
		}

		$family = $families[$folded[$name]];

		foreach ($tool['routes'] as $id) {
			pg_assert_same($folded[$name], ws_ai_parity_family_of($id, $families), $name . ': route ' . $id . ' stays in its family');
		}

		foreach ($tool['assistant_tools'] as $assistant_tool) {
			pg_assert_contains($assistant_tool, $family['tools'], $name . ': ' . $assistant_tool);
		}

		pg_assert_same(isset($tool['not_for']['assistants']), $family['not_for'] !== '', $name . ': kept from the assistants in both lists');
	}
}

// The state each line draws.
function test_ws_ai_parity_state()
{
	$base = array('tools' => array(), 'step' => '', 'not_for' => '');

	pg_assert_same('done', ws_ai_parity_state(array('tools' => array('read_report')) + $base));
	pg_assert_same('partial', ws_ai_parity_state(array('tools' => array('read_channel'), 'step' => 'owed') + $base));
	pg_assert_same('missing', ws_ai_parity_state(array('step' => 'owed') + $base));
	pg_assert_same('not_for', ws_ai_parity_state(array('not_for' => 'security') + $base));
}

// Every write route of a family Pinegrap AI is given has its row, and only
// those: a tool the family gives (a change kind that is there), what a
// person would miss, or the reason's file. A family not given says why
// itself.
function test_ws_ai_parity_writes_listed()
{
	$families = ws_ai_parity();
	$methods = ws_ai_parity_test_methods();
	$kinds = ws_ai_parity_test_kinds();

	foreach ($methods as $id => $method) {
		$key = ws_ai_parity_family_of($id, $families);

		if (($method === 'GET') || ($key === '') || ($families[$key]['not_for'] !== '') || ws_ai_parity_test_is_twin($id)) {
			continue;
		}

		pg_assert_true(isset($families[$key]['writes'][$id]), ws_ai_parity_test_add('the write route', $id, 'ai_parity_writes.php', 'ws_ai_parity_writes', 'propose_change:<kind>') . ' (list "' . $key . '")');
	}

	foreach (ws_ai_parity_writes() as $key => $writes) {
		pg_assert_true(isset($families[$key]) && ($families[$key]['not_for'] === ''), $key . ': the list is of a family that is given');

		foreach ($writes as $id => $value) {
			pg_assert_true(isset($methods[$id]) && ($methods[$id] !== 'GET') && !ws_ai_parity_test_is_twin($id), $key . ': ' . $id . ' is a write route; take the row out when the route is gone');
			pg_assert_same($key, ws_ai_parity_family_of($id, $families), $key . ': ' . $id . ' is a route of the family');

			$fault = ws_ai_parity_test_reason_fault($value);

			if ($fault !== null) {
				pg_assert_same('', $fault, $key . ': ' . $id);

				continue;
			}

			$parts = explode(':', $value, 2);
			pg_assert_contains($parts[0], $families[$key]['tools'], $key . ': ' . $id . ' is done by a tool of the family');

			if (isset($parts[1])) {
				pg_assert_same('propose_change', $parts[0], $key . ': a kind is named on propose_change');
				pg_assert_true(in_array($parts[1], $kinds, true), $key . ': change kind ' . $parts[1] . ' exists');
			}
		}
	}
}

// Each tool of Pinegrap AI names what gives Claude the same, and no row is
// left of a tool that is gone.
function test_ws_ai_parity_tools_both_ways()
{
	$rows = ws_ai_parity_tools();
	$tools = ws_ai_parity_test_tools();
	$routes = ws_ai_parity_test_routes();

	foreach ($tools as $tool) {
		pg_assert_true(isset($rows[$tool]), ws_ai_parity_test_add('the tool', $tool, 'ai_parity_claude.php', 'ws_ai_parity_tools', '<route id>'));
	}

	foreach ($rows as $tool => $value) {
		pg_assert_true(in_array($tool, $tools, true), $tool . ' is a tool; take the row out when the tool is gone');

		$fault = ws_ai_parity_test_reason_fault($value);
		pg_assert_same('', ($fault === null) ? (isset($routes[$value]) ? '' : $value . ' is no route') : $fault, 'tool ' . $tool);
	}
}

// Each change kind the same; the kinds no application may propose are the
// ones that never name the proposal route, and their own route is one whose
// row says Pinegrap AI has it.
function test_ws_ai_parity_kinds_both_ways()
{
	$rows = ws_ai_parity_kinds();
	$kinds = ws_ai_parity_test_kinds();
	$routes = ws_ai_parity_test_routes();
	$families = ws_ai_parity();

	pg_assert_true(count($kinds) > 85, 'the kinds a test run has no tables for are read too');

	foreach ($kinds as $kind) {
		pg_assert_true(isset($rows[$kind]), ws_ai_parity_test_add('the change kind', $kind, 'ai_parity_claude.php', 'ws_ai_parity_kinds', '<route id>'));
	}

	foreach ($rows as $kind => $value) {
		pg_assert_true(in_array($kind, $kinds, true), $kind . ' is a kind; take the row out when the kind is gone');

		$fault = ws_ai_parity_test_reason_fault($value);

		if ($fault !== null) {
			pg_assert_same('', $fault, 'kind ' . $kind);

			continue;
		}

		pg_assert_true(isset($routes[$value]) && ($routes[$value]['method'] !== 'GET'), 'kind ' . $kind . ': ' . $value . ' is a write route');

		$types = array($kind => array('tag' => ($kind === 'user') ? 'user_account' : ''));
		$closed = ws_proposal_closed_change(array(array('type' => $kind)), $types) >= 0;
		pg_assert_false($closed && ($value === 'workspace.changes.propose'), 'kind ' . $kind . ' is refused by the proposal route, so it names another');

		$write = $families[ws_ai_parity_family_of($value, $families)]['writes'][$value] ?? '';
		pg_assert_true(($write !== '') && (ws_ai_parity_test_reason_fault($write) === null), 'kind ' . $kind . ': the row of ' . $value . ' names the tool that proposes it');
	}
}

// A write route, and a route a tool or a kind names, that is no MCP tool
// has its reason; an entry whose route became a tool, or is gone, fails.
function test_ws_ai_parity_off_mcp_has_reason()
{
	$routes = ws_ai_parity_test_routes();
	$off = ws_ai_parity_off_mcp();
	$named = array_flip(array_merge(array_values(ws_ai_parity_tools()), array_values(ws_ai_parity_kinds())));

	foreach ($routes as $id => $route) {
		if (((strtoupper($route['method']) === 'GET') && !isset($named[$id])) || ws_ai_parity_test_is_twin($id)) {
			continue;
		}

		$said = ws_ai_parity_mcp_of($id);

		if (pg_mcp_route_is_offered($route)) {
			pg_assert_same('tool', $said, $id . ' is an MCP tool: take its row out of ws_ai_parity_off_mcp() in pinegrap/includes/workspace/ai_parity_claude.php');
		} else {
			pg_assert_true(($said !== 'tool') && ($said !== 'twin'), "the route " . $id . " is no MCP tool and has no reason. Add to ws_ai_parity_off_mcp() in pinegrap/includes/workspace/ai_parity_claude.php:  '" . $id . "' => '<file under docs/memory>',  or 'owed:<what a person would miss>'");
		}
	}

	foreach ($off as $entry => $value) {
		$prefix = (substr($entry, -2) === '.*') ? substr($entry, 0, -1) : '';
		$matches = array_filter(array_keys($routes), function ($id) use ($entry, $prefix) {
			return ($prefix !== '') ? (strpos($id, $prefix) === 0) : ($id === $entry);
		});

		pg_assert_true(count($matches) > 0, $entry . ' matches a route');
		pg_assert_same('', ws_ai_parity_test_reason_fault((strpos($value, 'owed:') === 0) ? $value : 'left_out:' . $value), $entry);
	}

	pg_assert_same('twin', ws_ai_parity_mcp_of('workspace.tasks.delete_post'));
	pg_assert_same('tool', ws_ai_parity_mcp_of('workspace.tasks.update'));
	pg_assert_same('api/api-mcp-no-tool-routes', ws_ai_parity_mcp_of('workspace.claude.requests.answer'));
}

// The Workspace screen's own actions: each is a case of actions.php and
// says what is missed or why it stays out.
function test_ws_ai_parity_screen_actions()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (ws_ai_parity_screen_actions() as $action => $value) {
		pg_assert_true(strpos($source, "case '" . $action . "':") !== false, $action . ' is an action of the screen');
		pg_assert_same('', ws_ai_parity_test_reason_fault($value), $action);
	}
}

// What a value says.
function test_ws_ai_parity_values()
{
	pg_assert_same('', ws_ai_parity_writes_step(array('a' => 'propose_change:task', 'b' => 'add_task_note')));
	pg_assert_same('owed', ws_ai_parity_writes_step(array('a' => 'propose_change:task', 'b' => 'owed:a task moved')));
	pg_assert_same('', ws_ai_parity_writes_step(array('a' => 'left_out:workflow/decisions-made-product-276')), 'a write left out on purpose waits for nothing');
	pg_assert_same('', ws_ai_parity()['plans']['step'], 'the plans family has all it is to have');
	pg_assert_same('a task moved', ws_ai_parity_owed('owed:a task moved'));
	pg_assert_same('', ws_ai_parity_owed('propose_change'));
	pg_assert_same('agents', ws_ai_parity_family_of('workspace.commands.register', ws_ai_parity()), 'an application\'s commands are plumbing');
}
