<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for GET /workspace/polls/{id} (includes/workspace/api_channel_reads.php)
 * that need no database: the poll's state in one word, the result with each
 * option's count, voters' names only where the poll is not anonymous, the
 * route a read tool, and the four Workspace reads that stay no MCP tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_api_poll_get_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function ws_api_poll_get_test_poll($extra = array())
{
	return $extra + array(
		'id' => 12, 'message_id' => 340, 'channel_id' => 5, 'multiple' => 0, 'anonymous' => 0,
		'closes_at' => 0, 'closed_at' => 0, 'withdrawn_at' => 0, 'result_message_id' => 0,
	);
}

function ws_api_poll_get_test_map()
{
	return array(
		'voters'  => 3,
		'options' => array(
			array('id' => 1, 'label' => 'Tuesday', 'count' => 2, 'leading' => true, 'recommended' => true, 'other' => false, 'description' => 'After lunch', 'mine' => true,
				'voters' => array(array('id' => 4, 'name' => 'Ayşe', 'avatar' => 'a.png', 'text' => ''), array('id' => 0, 'name' => 'Visitor', 'avatar' => '', 'guest' => true, 'text' => ''))),
			array('id' => 2, 'label' => 'Other', 'count' => 1, 'leading' => false, 'recommended' => false, 'other' => true, 'description' => '',
				'voters' => array(array('id' => 9, 'name' => 'Mert', 'avatar' => '', 'text' => 'Friday morning'))),
		),
	);
}

function test_workspace_api_poll_state()
{
	$now = 1000;

	pg_assert_same('open', ws_api_poll_state(ws_api_poll_get_test_poll(), $now), 'no closing time: open');
	pg_assert_same('open', ws_api_poll_state(ws_api_poll_get_test_poll(array('closes_at' => 1001)), $now), 'before its time: open');
	pg_assert_same('expired', ws_api_poll_state(ws_api_poll_get_test_poll(array('closes_at' => 1000)), $now), 'its time ran out and nothing closed it');
	pg_assert_same('closed', ws_api_poll_state(ws_api_poll_get_test_poll(array('closes_at' => 900, 'closed_at' => 950)), $now), 'closed wins over expired');
	pg_assert_same('withdrawn', ws_api_poll_state(ws_api_poll_get_test_poll(array('closed_at' => 950, 'withdrawn_at' => 940)), $now), 'taken back wins');
}

function test_workspace_api_poll_result_names_voters()
{
	$result = ws_api_poll_result_present(ws_api_poll_get_test_poll(array('result_message_id' => 351, 'closed_at' => 900)), ws_api_poll_get_test_map(), 'Which day? <@user:4>', false, 1000);

	pg_assert_same('Which day? <@user:4>', $result['question'], 'the asking message\'s text');
	pg_assert_same('closed', $result['state'], 'state');
	pg_assert_same(3, $result['voter_count'], 'people who voted');
	pg_assert_same(351, $result['result_message_id'], 'the closing\'s message');
	pg_assert_same(false, $result['in_earlier_version'], 'in the current conversation');
	pg_assert_same(2, $result['options'][0]['count'], 'an option\'s count');
	pg_assert_same(array(array('name' => 'Ayşe', 'guest' => false, 'agent' => false, 'text' => ''), array('name' => 'Visitor', 'guest' => true, 'agent' => false, 'text' => '')), $result['options'][0]['voters'], 'names only: no user id or avatar');
	pg_assert_same('Friday morning', $result['options'][1]['voters'][0]['text'], 'the words on the Other row');
	pg_assert_same(false, array_key_exists('mine', $result['options'][0]), 'the reader\'s own choice is the message route\'s');
	pg_assert_same(array_keys(ws_api_poll_result_schema()), array_keys($result), 'the answer is what the schema declares');
	pg_assert_same(array_keys(ws_api_poll_result_schema()['options'][0]), array_keys($result['options'][0]), 'an option is what the schema declares');
}

function test_workspace_api_poll_result_anonymous_has_no_names()
{
	$result = ws_api_poll_result_present(ws_api_poll_get_test_poll(array('anonymous' => 1)), ws_api_poll_get_test_map(), 'Which day?', true, 1000);

	pg_assert_same(true, $result['anonymous'], 'anonymous');
	pg_assert_same(true, $result['in_earlier_version'], 'an earlier version is read as kept');

	foreach ($result['options'] as $option) {
		pg_assert_same(array(), $option['voters'], 'no name in an anonymous poll, even when the map carried some');
	}

	pg_assert_same(2, $result['options'][0]['count'], 'counts stay');
}

function test_workspace_api_poll_get_route_is_a_read_tool()
{
	$route = ws_api_poll_get_test_route('workspace.polls.get');

	pg_assert_same('GET', $route['method'], 'a read');
	pg_assert_same('/workspace/polls/{id}', $route['path'], 'by the poll\'s id');
	pg_assert_same('workspace:read', $route['scope'], 'the read scope');
	pg_assert_same(false, array_key_exists('mcp', $route), 'an MCP tool');

	$offered = array();

	foreach (pg_mcp_routes_for(ws_api_routes(), array('workspace:read'), true) as $tool) {
		$offered[] = $tool['id'];
	}

	pg_assert_same(true, in_array('workspace.polls.get', $offered, true), 'offered to a caller holding workspace:read');

	$reflection = new ReflectionFunction('ws_api_poll_get');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_contains('ws_can_read_channel(', $source, 'the panel\'s reading rule');
	pg_assert_contains('ws_api_channel_or_404(', $source, 'the application\'s limits');
	pg_assert_contains('ws_polls_map(', $source, 'counts and names as the box shows them to this reader');
}

// Four Workspace routes kept off the tool list; each reason is in
// docs/memory/api/api-mcp-no-tool-routes.md.
function test_workspace_api_poll_get_no_tool_reads_stay()
{
	foreach (array('workspace.highlights.mine', 'workspace.tables.home', 'workspace.tables.deleted', 'workspace.channels.export') as $id) {
		$route = ws_api_poll_get_test_route($id);

		pg_assert_same(false, $route['mcp'] ?? null, $id . ' is no MCP tool');
	}
}
