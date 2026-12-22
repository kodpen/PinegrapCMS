<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the register of what Claude reaches against what Pinegrap AI
 * has (ai_parity.php): every route of the Site API, the modules' included,
 * is in one family; a family Claude has names a tool or a reason; every
 * tool named exists; the channel's tools are folded in.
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

// Every route id the Site API can answer: its own and every module's,
// whichever modules this site has switched on.
function ws_ai_parity_test_route_ids()
{
	return array_keys(ws_ai_parity_test_methods());
}

// Every route id with its method.
function ws_ai_parity_test_methods()
{
	$routes = array_merge(api_all_routes(), ws_api_routes(), erp_api_routes(), translate_api_routes());
	$methods = array();

	foreach ($routes as $route) {
		$methods[$route['id']] = strtoupper((string) $route['method']);
	}

	return $methods;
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
		pg_assert_true(($family['step'] === '') || (bool) preg_match('/^PP([2-9]|1[0-9])[a-z]?$/', $family['step']), $key . ': step ' . $family['step'] . ' is a step of the plan');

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
	$names = ws_ai_tool_names();

	// A tool sent only when its group is called for (write_document) is
	// given too.
	foreach (ws_ai_tool_groups() as $group) {
		$names = array_merge($names, (array) $group['tools']);
	}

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
	pg_assert_same('partial', ws_ai_parity_state(array('tools' => array('read_channel'), 'step' => 'PP6') + $base));
	pg_assert_same('missing', ws_ai_parity_state(array('step' => 'PP5') + $base));
	pg_assert_same('not_for', ws_ai_parity_state(array('not_for' => 'security') + $base));
}

// A family with a writes list holds every write route it has, and only
// those; each write names a tool the family gives (a change kind that
// the leave card classes), the step that owes it or the decision that leaves
// it out, and the family's step is read from it.
function test_ws_ai_parity_writes_listed()
{
	$families = ws_ai_parity();
	$methods = ws_ai_parity_test_methods();
	// A kind's table may be missing without a database (ws_change_types()
	// drops it), so the leave card's classes name the kinds.
	$kinds = ws_talk_leave_kinds();
	$listed = 0;

	foreach ($families as $key => $family) {
		if (empty($family['writes'])) {
			continue;
		}

		$listed++;

		foreach ($methods as $id => $method) {
			if (($method !== 'GET') && (ws_ai_parity_family_of($id, $families) === $key)) {
				pg_assert_true(isset($family['writes'][$id]), $key . ': write route ' . $id . ' is listed');
			}
		}

		foreach ($family['writes'] as $id => $value) {
			pg_assert_true(isset($methods[$id]) && ($methods[$id] !== 'GET'), $key . ': ' . $id . ' is a write route');
			pg_assert_same($key, ws_ai_parity_family_of($id, $families), $key . ': ' . $id . ' is a route of the family');

			if (ws_ai_parity_is_step($value)) {
				continue;
			}

			if (ws_ai_parity_left_out($value) !== '') {
				pg_assert_true(is_file(dirname(__DIR__) . '/docs/memory/workflow/' . ws_ai_parity_left_out($value) . '.md'), $key . ': ' . $id . ' is left out by a decision on file');

				continue;
			}

			$parts = explode(':', $value, 2);
			pg_assert_contains($parts[0], $family['tools'], $key . ': ' . $id . ' is done by a tool of the family');

			if (isset($parts[1])) {
				pg_assert_same('propose_change', $parts[0], $key . ': a kind is named on propose_change');
				pg_assert_true(isset($kinds[$parts[1]]), $key . ': change kind ' . $parts[1] . ' exists');
			}
		}

		pg_assert_same(ws_ai_parity_writes_step($family['writes']), $family['step'], $key . ': its step is read from its writes');
	}

	pg_assert_true($listed >= 4, 'files, tasks, notes and plans list their writes');
}

// PP5 is finished: no family names it, and the four Workspace families
// list their writes.
function test_ws_ai_parity_no_family_names_pp5()
{
	$families = ws_ai_parity();

	foreach ($families as $key => $family) {
		pg_assert_true($family['step'] !== 'PP5', $key . ': does not name PP5');
	}

	foreach (array('files', 'tasks', 'notes', 'plans') as $key) {
		pg_assert_true(!empty($families[$key]['writes']), $key . ': lists its writes');
	}

	pg_assert_same('agents', ws_ai_parity_family_of('workspace.commands.register', $families), 'an application\'s commands are plumbing');
	pg_assert_contains('propose_change', $families['calendars']['tools'], 'calendars and bookings are proposed');
}

// The step a writes list waits on.
function test_ws_ai_parity_writes_step()
{
	pg_assert_same('', ws_ai_parity_writes_step(array('a' => 'propose_change:task', 'b' => 'add_task_note')));
	pg_assert_same('PP5d', ws_ai_parity_writes_step(array('a' => 'propose_change:task', 'b' => 'PP5d')));
	pg_assert_same('', ws_ai_parity_writes_step(array('a' => 'left_out:decisions-made-product-276')), 'a write left out on purpose waits on no step');
	pg_assert_same('', ws_ai_parity()['plans']['step'], 'the plans family has all it is to have');
	pg_assert_true(ws_ai_parity_is_step('PP12'));
	pg_assert_true(!ws_ai_parity_is_step('propose_change'));
}
