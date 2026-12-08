<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guide's text per caller (includes/fn/agent_guide.php): a
 * line naming only tools the caller may not call is left out, a line naming
 * tools of both kinds marks the others "(not on this connection)", a line
 * naming no tool is unchanged, a section left with no line goes with its
 * heading, and a caller holding every route reads the text byte for byte as
 * without route ids.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// Every route of the core and of the modules, switched on or not.
function agent_guide_scope_test_routes()
{
	return array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());
}

// The route ids a holder of api_plugin_scopes() may call, with the scope
// groups built from the routes' own scopes, as api_scope_groups() writes
// them, so no database is needed.
function agent_guide_scope_test_plugin_route_ids()
{
	$groups = array();

	foreach (agent_guide_scope_test_routes() as $route) {
		$scope = isset($route['scope']) ? (string) $route['scope'] : '';

		if (strpos($scope, ':') === false) {
			continue;
		}

		list($key, $half) = explode(':', $scope, 2);

		if (!in_array($half, array('read', 'write'), true)) {
			$key .= '_' . $half;
		}

		if (!isset($groups[$key])) {
			$groups[$key] = array('read' => '', 'write' => '');
		}

		$groups[$key][($half === 'read') ? 'read' : 'write'] = $scope;
	}

	return array_values(array_unique(pg_agent_guide_route_ids(agent_guide_scope_test_routes(), api_plugin_scopes($groups))));
}

function agent_guide_scope_test_all_route_ids()
{
	$ids = array();

	foreach (agent_guide_scope_test_routes() as $route) {
		$ids[] = (string) $route['id'];
	}

	return array_values(array_unique($ids));
}

function test_agent_guide_scope_line_filter()
{
	$held = array('pages.list');

	pg_assert_same('Read pages_list first.', pg_agent_guide_line_for('Read {tool:pages.list} first.', $held), 'a held tool, written as its name');
	pg_assert_same(null, pg_agent_guide_line_for('Write with {tool:orders.update}.', $held), 'only tools not held: the line goes');
	pg_assert_same('List with pages_list, then orders_update (not on this connection).', pg_agent_guide_line_for('List with {tool:pages.list}, then {tool:orders.update}.', $held), 'both kinds: the others marked');
	pg_assert_same('No tool here.', pg_agent_guide_line_for('No tool here.', $held), 'a line naming no tool is unchanged');
	pg_assert_same('No tool here.', pg_agent_guide_line_for('No tool here.', array()), 'nor for a caller holding nothing');
	pg_assert_same(pg_agent_guide_line('Write with {tool:orders.update}.'), pg_agent_guide_line_for('Write with {tool:orders.update}.', null), 'no route ids: as before');
}

function test_agent_guide_scope_section_filter()
{
	$section = array('id' => 'one', 'heading' => 'One', 'lines' => array(
		'Plain line.',
		'Use {tool:pages.list}.',
		'Use {tool:orders.update}.'
	));

	pg_assert_same("## One (#one)\n- Plain line.\n- Use pages_list.\n", pg_agent_guide_section_text($section, array(), array('pages.list')), 'the line of a tool not held goes');
	pg_assert_same("## One (#one)\n- Plain line.\n- Use pages_list.\n- Use orders_update.\n", pg_agent_guide_section_text($section, array()), 'no route ids: every line');

	$emptied = array('id' => 'two', 'heading' => 'Two', 'lines' => array('Use {tool:orders.update}.', 'Then {tool:orders.ship}.'));

	pg_assert_same('', pg_agent_guide_section_text($emptied, array(), array('pages.list')), 'a section left with no line goes with its heading');
}

// A topic file holding an emptied section: the topic's text leaves it out,
// and asking for that section alone answers the section is not there.
function test_agent_guide_scope_topic_drops_an_emptied_section()
{
	$dir = sys_get_temp_dir() . '/pg_agent_guide_scope_test_' . getmypid();
	@mkdir($dir);
	$file = $dir . '/agent_guide_scopeonly.php';
	file_put_contents($file, "<?php\nfunction pg_agent_guide_scopeonly_sections() { return array(array('id' => 'one', 'heading' => 'One', 'lines' => array('Use {tool:pages.list}.')), array('id' => 'two', 'heading' => 'Two', 'lines' => array('Use {tool:orders.update}.'))); }\n");

	$registry = array('scopeonly' => array('title' => 'Scope', 'when' => 'Now.', 'module' => '', 'tools' => array(), 'file' => $file));

	$text = pg_agent_guide_topic_text($registry, 'scopeonly', array(), '', array('pages.list'));

	pg_assert_same("# Scope\nNow.\n\n## One (#one)\n- Use pages_list.\n", $text, 'the emptied section is not printed');

	$answer = pg_agent_guide_answer($registry, array('scopeonly'), array(), 'scopeonly', 'two', array('pages.list'));

	pg_assert_same(404, $answer['status']);
	pg_assert_same('section', $answer['what']);

	$full = pg_agent_guide_answer($registry, array('scopeonly'), array(), 'scopeonly');

	pg_assert_contains('orders_update', $full['body']['text'], 'no route ids: the whole topic');

	@unlink($file);
	@rmdir($dir);
}

// A caller holding every route reads each topic byte for byte as the panel's
// page, which passes no route ids.
function test_agent_guide_scope_every_scope_is_unchanged()
{
	$registry = pg_agent_guide_registry();
	$modules = array('store', 'workspace', 'erp');
	$all = agent_guide_scope_test_all_route_ids();

	foreach (pg_agent_guide_listed($registry, $all, $modules) as $id) {
		pg_assert_same(pg_agent_guide_topic_text($registry, $id, $modules), pg_agent_guide_topic_text($registry, $id, $modules, '', $all), $id . ': the same text');

		$plain = pg_agent_guide_answer($registry, array($id), $modules, $id);
		$held = pg_agent_guide_answer($registry, array($id), $modules, $id, '', $all);

		pg_assert_same($plain['body']['digest'], $held['body']['digest'], $id . ': the same digest');
	}
}

// With api_plugin_scopes(), no topic names a tool the caller may not call
// unless the mark follows it, and each topic stays within its size.
function test_agent_guide_scope_plugin_scopes_mark_every_other_tool()
{
	$registry = pg_agent_guide_registry();
	$modules = array('store', 'workspace', 'erp');
	$held = agent_guide_scope_test_plugin_route_ids();
	$sizes = pg_agent_guide_sizes();
	$mark = ' (not on this connection)';

	$other = array();

	foreach (agent_guide_scope_test_all_route_ids() as $route_id) {
		if (!in_array($route_id, $held, true)) {
			$other[pg_agent_guide_tool_name($route_id)] = true;
		}
	}

	// The tools a sandbox found named unmarked. The workspace task tools seen
	// there too depend on the site's scope groups, which these routes build
	// whole, so they are not asserted outside.
	foreach (array('launch_read', 'design_proposals_create', 'design_pages_create', 'forms_submission_reply', 'orders_update', 'orders_ship', 'orders_create', 'orders_labels_create', 'orders_returns_create') as $name) {
		pg_assert_true(isset($other[$name]), $name . ' is outside api_plugin_scopes()');
	}

	foreach (pg_agent_guide_listed($registry, $held, $modules) as $id) {
		$text = (string) pg_agent_guide_topic_text($registry, $id, $modules, '', $held);

		pg_assert_true(strlen($text) <= $sizes['topic'], $id . ' is ' . strlen($text) . ' bytes');

		preg_match_all('/[a-z][a-z0-9_\-]*(?: \(not on this connection\))?/', $text, $found);

		foreach ($found[0] as $word) {
			$name = (substr($word, -strlen($mark)) === $mark) ? substr($word, 0, -strlen($mark)) : $word;

			if (isset($other[$name]) && ($name === $word)) {
				pg_assert_true(false, $id . ' names ' . $name . ' unmarked');
			}
		}
	}
}
