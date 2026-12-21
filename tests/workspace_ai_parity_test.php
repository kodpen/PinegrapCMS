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

// Every route id the Site API can answer: its own and every module's,
// whichever modules this site has switched on.
function ws_ai_parity_test_route_ids()
{
	$routes = array_merge(api_all_routes(), ws_api_routes(), erp_api_routes(), translate_api_routes());
	$ids = array();

	foreach ($routes as $route) {
		$ids[$route['id']] = true;
	}

	return array_keys($ids);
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
		pg_assert_true(($family['step'] === '') || (bool) preg_match('/^PP([2-9]|1[0-8])$/', $family['step']), $key . ': step ' . $family['step'] . ' is a step of the plan');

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
