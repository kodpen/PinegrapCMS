<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kinds of record named in the text of the routes that take
 * changes: they come from ws_change_types(), without the ones an application
 * may not propose, wherever the text is shown, within the size of a tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// The kinds the register holds, as the catalogue of a site that runs every
// module; the tag tells a user account from the rest.
function change_kinds_text_test_types()
{
	$types = array();

	foreach (array_keys(ws_ai_parity_kinds()) as $kind) {
		$types[$kind] = array('tag' => ($kind === 'user') ? 'user_account' : '');
	}

	return $types;
}

function test_change_kinds_text_leaves_the_refused_out()
{
	$types = change_kinds_text_test_types();
	$named = explode(',', ws_api_change_kinds_text($types));

	foreach (array('user', 'setting', 'maintenance_page', 'own_status', 'own_quiet_hours', 'own_plan', 'memory_record') as $kind) {
		pg_assert_false(in_array($kind, $named, true), $kind . ' is refused, so it is not named');
	}

	foreach (array('product', 'product_attribute', 'plan_item', 'booking', 'task_note') as $kind) {
		pg_assert_true(in_array($kind, $named, true), $kind . ' is named');
	}

	pg_assert_same(count($types) - 7, count($named), 'every other kind is named');
}

function test_change_kinds_text_details_leave_user_accounts_out()
{
	$details = ws_api_changes_details('the person', true);

	pg_assert_false(strpos($details, '{kinds}') !== false, 'no placeholder');
	pg_assert_false(strpos($details, 'user: role') !== false, 'a user account is not described as a change to propose');
	pg_assert_contains('user: role', ws_api_changes_param('the person who asked')['description'], 'an answer may hold one');
}

function test_change_kinds_text_is_put_in_when_read()
{
	$param = ws_api_changes_param('the person', true, true, true);
	$said = api_param_said($param);

	pg_assert_contains('{kinds}', $param['description'], 'the route names no kind when it is declared');
	pg_assert_contains('type: ' . ws_api_change_kinds_text() . '.', $said);
	pg_assert_contains('type: ' . ws_api_change_kinds_answer_text() . '.', api_param_said(ws_api_changes_param('the person who asked')), 'an answer takes every kind');
	pg_assert_same('plain', api_param_said(array('name' => 'a', 'description' => 'plain')));
	pg_assert_same('', api_param_said(array('name' => 'a')));
}

// With every kind there is, the tool stays under its size, with room for
// more.
function test_change_kinds_text_tool_fits_with_every_kind()
{
	$budgets = pg_mcp_tool_budgets();
	$every = ws_api_change_kinds_text(change_kinds_text_test_types());
	$here = ws_api_change_kinds_text();
	$found = 0;

	foreach (ws_api_routes() as $route) {
		foreach ($route['params'] as $param) {
			if (($param['kinds'] ?? '') !== 'ws_api_change_kinds_text') {
				continue;
			}

			$found++;
			$bytes = strlen((string) pg_mcp_json_encode(pg_mcp_tool_from_route($route))) - strlen($here) + strlen($every);
			pg_assert_true($bytes + 60 <= $budgets['tool'], $route['id'] . ' has ' . $bytes . ' bytes with every kind; it needs room for two more');
		}
	}

	pg_assert_same(3, $found, 'the three routes an application proposes with');
}

// The tool list, tools_find, tools_describe, the OpenAPI document and the
// API screens of the panel, as a site with the Workspace on builds them.
function test_change_kinds_text_reaches_every_reader()
{
	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_readers_run.php') . ' 2>&1'), true);

	pg_assert_true(is_array($out) && ($out['routes'] > 700), 'the readers are built with the module\'s routes');

	foreach (is_array($out) ? $out : array() as $reader => $text) {
		if ($reader === 'routes') {
			continue;
		}

		pg_assert_false(strpos($text, '{kinds}') !== false, $reader . ' shows no placeholder');
		pg_assert_true(strpos($text, 'changes') !== false, $reader . ' holds the route');

		if ($reader !== 'find') {
			pg_assert_contains('variant_set,', $text, $reader . ' names the kinds');
		}
	}
}
