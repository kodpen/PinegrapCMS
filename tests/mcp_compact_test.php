<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MCP server's compact list (mcp_compact.php,
 * includes/mcp/tools.php): its size, how tools_find, tools_describe,
 * tools_read and tools_write reach a route, the money rule, and the second
 * address being the same OAuth resource.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// Every route of the core and of the modules, as tools for a caller holding
// every scope they use.
function mcp_compact_test_routes()
{
	static $routes = null;

	if ($routes === null) {
		$all = array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());

		$scopes = array();

		foreach ($all as $route) {
			if (isset($route['scope']) && ($route['scope'] !== '')) {
				$scopes[$route['scope']] = true;
			}
		}

		$routes = pg_mcp_routes_for($all, array_keys($scopes));
	}

	return $routes;
}

function mcp_compact_test_names($tools)
{
	$names = array();

	foreach ($tools as $tool) {
		$names[] = $tool['name'];
	}

	return $names;
}

// The list without its money tools stays under 8 KB, whatever the caller
// holds: it is what an assistant reads before its first question.
function test_mcp_compact_list_is_small()
{
	$routes = mcp_compact_test_routes();

	$tools = pg_mcp_compact_tools_list($routes);

	$without_money = array();

	$money = 0;

	foreach ($tools as $tool) {
		if (isset($routes[$tool['name']]) && pg_mcp_route_moves_money($routes[$tool['name']])) {
			$money++;
			continue;
		}

		$without_money[] = $tool;
	}

	$bytes = strlen((string)pg_mcp_json_encode($without_money));

	pg_assert_true($bytes < 8192, 'the compact list without money tools is ' . $bytes . ' bytes');
	pg_assert_same(array('guide_read', 'tools_find', 'tools_describe', 'tools_read', 'tools_write'), mcp_compact_test_names($without_money));
	pg_assert_true($money > 0, 'the money tools are listed by their own names');

	$full = strlen((string)pg_mcp_json_encode(pg_mcp_tools_list($routes)));

	pg_assert_true($full > 10 * $bytes, 'the full list is many times larger (' . $full . ' bytes)');
}

// Every money route the caller holds is on the compact list, and no other
// route is.
function test_mcp_compact_list_names_every_money_tool()
{
	$routes = mcp_compact_test_routes();

	$listed = mcp_compact_test_names(pg_mcp_compact_tools_list($routes));

	foreach ($routes as $name => $route) {
		if (pg_mcp_route_moves_money($route) || ($name === 'guide_read')) {
			pg_assert_true(in_array($name, $listed, true), $name . ' is listed');
		} else {
			pg_assert_false(in_array($name, $listed, true), $name . ' is not listed');
		}
	}

	$without = pg_mcp_compact_tools_list(array());

	pg_assert_same(array('tools_find', 'tools_describe', 'tools_read', 'tools_write'), mcp_compact_test_names($without), 'a caller with no tool');
}

function test_mcp_compact_write_refuses_money_and_reads()
{
	$routes = mcp_compact_test_routes();

	pg_assert_true(isset($routes['orders_create']) && pg_mcp_route_moves_money($routes['orders_create']), 'orders.create moves money');

	$money = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'orders_create', 'arguments' => array()));

	pg_assert_same(400, $money['refuse'][0]);
	pg_assert_same('tool_moves_money', $money['refuse'][1]);

	$read = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_list', 'arguments' => array()));

	pg_assert_same('tool_reads', $read['refuse'][1], 'a GET through tools_write');

	$write = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_update', 'arguments' => array('id' => 3)));

	pg_assert_same('tool_writes', $write['refuse'][1], 'a write through tools_read');

	$money_read = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'orders_create'));

	pg_assert_same('tool_writes', $money_read['refuse'][1], 'a money route through tools_read');
}

// tools_write's own dry_run never cancels a rehearsal the tool's arguments
// ask for: a client that fills the optional field with null or false while
// the model put dry_run true inside arguments must still rehearse.
function test_mcp_compact_top_dry_run_never_cancels_a_rehearsal()
{
	$routes = mcp_compact_test_routes();

	foreach (array(null, false, 'false', 0) as $top) {

		$write = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => array('id' => 3, 'dry_run' => true), 'dry_run' => $top));

		$split = pg_mcp_arguments($write['route'], $write['arguments']);

		pg_assert_same(true, $split['dry_run'], 'the inner rehearsal holds under ' . var_export($top, true));

	}

	$top_only = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => array('id' => 3, 'dry_run' => false), 'dry_run' => true));

	pg_assert_same(true, pg_mcp_arguments($top_only['route'], $top_only['arguments'])['dry_run'], 'the outer rehearsal holds over an inner false');

	$unreadable = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => array('id' => 3, 'dry_run' => 'maybe'), 'dry_run' => false));

	pg_assert_same(null, pg_mcp_arguments($unreadable['route'], $unreadable['arguments'])['dry_run'], 'an unreadable inner value is still refused');

	$null_alone = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => array('id' => 3), 'dry_run' => null));

	pg_assert_same(false, pg_mcp_arguments($null_alone['route'], $null_alone['arguments'])['dry_run'], 'null alone is a write, as on the tool itself');
}

// A route runs as itself: the target is the route, so pg_mcp_route_run()
// applies its own scope, validation and dry run.
function test_mcp_compact_runs_the_route_itself()
{
	$routes = mcp_compact_test_routes();

	$read = pg_mcp_compact_target($routes, 'tools_read', array('name' => 'products_list', 'arguments' => array('limit' => 5)));

	pg_assert_same($routes['products_list'], $read['route']);
	pg_assert_same(array('limit' => 5), $read['arguments']);

	$write = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => array('id' => 3, 'price' => 1999), 'dry_run' => true));

	pg_assert_same($routes['products_update'], $write['route']);
	pg_assert_same(array('id' => 3, 'price' => 1999, 'dry_run' => true), $write['arguments'], 'dry_run is passed on as the tool takes it');

	$split = pg_mcp_arguments($write['route'], $write['arguments']);

	pg_assert_same(true, $split['dry_run']);

	$none = pg_mcp_compact_target(array(), 'tools_read', array('name' => 'products_list'));

	pg_assert_same(404, $none['refuse'][0], 'a tool the caller does not hold is no tool here either');

	$bad = pg_mcp_compact_target($routes, 'tools_write', array('name' => 'products_update', 'arguments' => 'id=3'));

	pg_assert_same('arguments', $bad['refuse'][3]);

	$nameless = pg_mcp_compact_target($routes, 'tools_read', array());

	pg_assert_same('name', $nameless['refuse'][3]);
}

function test_mcp_compact_find()
{
	$routes = mcp_compact_test_routes();

	$found = pg_mcp_compact_target($routes, 'tools_find', array('words' => 'update products'));

	$names = mcp_compact_test_names($found['answer']['tools']);

	pg_assert_true(in_array('products_update', $names, true), 'products_update is found');
	pg_assert_true(count($names) <= 20, 'at most 20');

	foreach ($found['answer']['tools'] as $tool) {
		pg_assert_true(mb_strlen($tool['description']) <= 200, $tool['name'] . ': one short sentence');
	}

	$area = pg_mcp_compact_find($routes, '', 'erp');

	pg_assert_true(!empty($area['tools']), 'an area alone lists its tools');

	foreach ($area['tools'] as $tool) {
		pg_assert_same('erp', pg_mcp_tool_area($routes[$tool['name']]['id']), $tool['name']);
	}

	pg_assert_same('validation_failed', pg_mcp_compact_target($routes, 'tools_find', array())['refuse'][1], 'neither words nor area');
	pg_assert_same('area', pg_mcp_compact_target($routes, 'tools_find', array('area' => 'nowhere'))['refuse'][3]);
	pg_assert_same(array('product', 'price', 'address'), pg_mcp_find_words('Products, PRICE address a'));
}

function test_mcp_compact_describe()
{
	$routes = mcp_compact_test_routes();

	$described = pg_mcp_compact_target($routes, 'tools_describe', array('names' => array('products_update', 'products_list', 'orders_create', 'nope')));

	pg_assert_same(array('nope'), $described['answer']['unknown']);
	pg_assert_same(array('tools_write', 'tools_read', 'own_name'), array_map(function ($tool) {
		return $tool['run_with'];
	}, $described['answer']['tools']));
	pg_assert_same(pg_mcp_json_encode(pg_mcp_tool_from_route($routes['products_update'])['inputSchema']), pg_mcp_json_encode($described['answer']['tools'][0]['inputSchema']), 'the tool\'s own input schema');

	$too_many = pg_mcp_compact_target($routes, 'tools_describe', array('names' => array('a', 'b', 'c', 'd', 'e', 'f')));

	pg_assert_same('names', $too_many['refuse'][3], 'at most five');
}

// The compact address is the same OAuth resource, with its own
// protected-resource document.
//
// The addresses are built from the site's constants, which this runner leaves
// undefined: other tests read their absence as their own fallback folder, so
// this one defines none and checks the addresses only where they exist.
function test_mcp_compact_address_is_the_mcp_resource()
{
	$router = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/router.php');

	pg_assert_contains("if (\$item_name_lowercase == 'mcp_compact.php') {\n    require(dirname(__FILE__) . '/mcp_compact.php');", $router, 'the router hands the site address to the file');

	$entry = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/mcp_compact.php');

	pg_assert_contains("define('PG_MCP_COMPACT', true);", $entry);
	pg_assert_contains("require(dirname(__FILE__) . '/mcp.php');", $entry, 'the same server');

	// The addresses are built from the site's constants: a process of its own
	// sets them, so no other test of the run sees them.
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. ' define("PG_INIT_LOADED", true); define("HOSTNAME_SETTING", "shop.example"); define("URL_SCHEME", "https://");'
		. ' define("PATH", "/"); define("SOFTWARE_DIRECTORY", "pinegrap");'
		. ' require PG_FUNCTIONS_DIR . "/includes/oauth/server.php";'
		. ' $compact = array();'
		. ' foreach (pg_oauth_mcp_compact_addresses() as $url) {'
		. ' $compact[$url] = array(pg_oauth_resource_key($url), pg_oauth_resource_is_compact($url), pg_oauth_resource_for_suffix((string) parse_url($url, PHP_URL_PATH)));'
		. ' }'
		. ' $addresses = pg_oauth_resource_addresses(); $resources = pg_oauth_resources();'
		. ' echo json_encode(array("compact" => $compact, "mcp" => $addresses["mcp"], "full" => pg_oauth_resource_is_compact($addresses["mcp"][0]), "given" => $resources["mcp"]));';
	$out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code));
	$answer = json_decode($out, true);

	pg_assert_true(is_array($answer), 'the addresses are read: ' . $out);
	pg_assert_same(4, count($answer['mcp']));
	pg_assert_same(array('https://shop.example/mcp_compact.php', 'https://shop.example/pinegrap/mcp_compact.php'), array_keys($answer['compact']));

	foreach ($answer['compact'] as $url => $found) {
		pg_assert_same(array('mcp', true, $url), $found, 'the MCP resource, compact, its own document: ' . $url);
	}

	pg_assert_same(false, $answer['full'], 'mcp.php is the full list');
	pg_assert_same($answer['mcp'][0], $answer['given'], 'the address given out stays mcp.php');
}

// The opening instructions on the compact address say how the tools are
// reached, and stay within the guide's size for them.
function test_mcp_compact_instructions()
{
	$sizes = pg_agent_guide_sizes();

	$full = pg_mcp_instructions();

	pg_assert_contains(pg_mcp_instructions_tools(false), $full, 'the full address keeps its sentence');

	$compact = str_replace(pg_mcp_instructions_tools(false), pg_mcp_instructions_tools(true), $full);

	foreach (pg_mcp_compact_tool_names() as $name) {
		pg_assert_contains($name, $compact);
	}

	pg_assert_true(strlen($compact) <= $sizes['instructions'], 'the compact instructions are ' . strlen($compact) . ' bytes');
}

// On the compact address a caller the money tools are closed to (an OAuth
// connection) is not told that they are listed by their own names.
function test_mcp_compact_instructions_follow_the_money_rule()
{
	pg_assert_contains('called by its own name', pg_mcp_instructions_tools(true, true), 'money open: listed by name');

	$closed = pg_mcp_instructions_tools(true, false);

	pg_assert_true(strpos($closed, 'called by its own name') === false, 'money closed: not told they are listed');
	pg_assert_contains('panel', $closed, 'money closed: the person does it in the panel');
	pg_assert_same(pg_mcp_instructions_tools(false, true), pg_mcp_instructions_tools(false, false), 'the full address says no more either way');

	$sizes = pg_agent_guide_sizes();

	$compact = str_replace(pg_mcp_instructions_tools(false), $closed, pg_mcp_instructions());

	pg_assert_true(strlen($compact) <= $sizes['instructions'], 'the compact instructions are ' . strlen($compact) . ' bytes');
}

// Who is offered a money route: an application key (no device) and a team
// devices session keep them; an OAuth connection never, whichever client.
function test_mcp_money_open_by_caller()
{
	pg_assert_true(pg_mcp_money_open(null), 'an application key keeps the money tools');
	pg_assert_true(pg_mcp_money_open(array('id' => 4, 'oauth_client_id' => 0)), 'a team devices session keeps them');
	pg_assert_true(pg_mcp_money_open(array('id' => 4)), 'a device row without a client keeps them');
	pg_assert_true(!pg_mcp_money_open(array('id' => 9, 'oauth_client_id' => 3)), 'an OAuth connection is offered none');
	pg_assert_true(!pg_mcp_money_open(array('id' => 9, 'oauth_client_id' => '12')), 'the column read as text counts too');
}

// With money closed no marked route is a tool, so it is neither on the full
// nor on the compact list, nor found, described or run through tools_write;
// every other route stays.
function test_mcp_money_closed_leaves_out_every_marked_route()
{
	$all = array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());

	$scopes = array();

	foreach ($all as $route) {
		if (isset($route['scope']) && ($route['scope'] !== '')) {
			$scopes[$route['scope']] = true;
		}
	}

	$scopes = array_keys($scopes);

	$open = pg_mcp_routes_for($all, $scopes);

	$closed = pg_mcp_routes_for($all, $scopes, false, false);

	$money = array();

	foreach ($open as $name => $route) {
		if (pg_mcp_route_moves_money($route)) {
			$money[] = $name;
		}
	}

	pg_assert_true(in_array('orders_create', $money, true), 'orders.create is a money tool when open');
	pg_assert_same(array(), array_values(array_intersect($money, array_keys($closed))), 'no money tool when closed');
	$media = array();

	foreach ($open as $name => $route) {
		if (pg_mcp_route_makes_media($route)) {
			$media[] = $name;
		}
	}

	pg_assert_same(array('workspace_messages_voice'), $media, 'the voice tool makes media');
	$agents = array_keys(array_filter($open, function ($route) {
		return !empty($route['agents_only']);
	}));
	sort($agents);

	pg_assert_same(array('workspace_assist_jobs_changes_propose', 'workspace_assist_jobs_tools_list', 'workspace_assist_jobs_tools_run', 'workspace_canvases_page_put', 'workspace_channels_pages_create', 'workspace_messages_page_edit'), $agents, 'what only an agent can use');
	pg_assert_same(array(), array_values(array_intersect($agents, array_keys($closed))), 'left out for a sign-in connection');
	pg_assert_same(array(), array_values(array_diff($agents, array_keys(pg_mcp_routes_for($all, $scopes, false, false, null, true)))), 'kept by a connection whose application is an agent');
	pg_assert_same('agents_only', pg_mcp_closed_tool_refusal($all, $scopes, false, 'workspace_channels_pages_create')[1], 'a call by name says why');
	pg_assert_same(null, pg_mcp_closed_tool_refusal($all, array('workspace:read'), false, 'workspace_channels_pages_create'), 'without the permission it is not named as closed');
	pg_assert_same(count($open) - count($money) - count($media) - count($agents), count($closed), 'every other tool stays');

	foreach (array('channels_canvases_create', 'messages_canvas_edit', 'messages_canvas_motion', 'messages_canvas_photo', 'messages_canvas_save', 'canvases_drawing_put') as $name) {
		pg_assert_true(isset($closed['workspace_' . $name]), $name . ' is offered with workspace:write');
		pg_assert_false(isset(pg_mcp_routes_for($all, array_values(array_diff($scopes, array('workspace:write'))), false, false)['workspace_' . $name]), $name . ' is not without it');
	}

	pg_assert_same(array('guide_read', 'tools_find', 'tools_describe', 'tools_read', 'tools_write'), mcp_compact_test_names(pg_mcp_compact_tools_list($closed)));

	foreach ($money as $name) {
		pg_assert_true(pg_mcp_money_tool_closed($all, $scopes, false, $name), $name . ' is refused as closed');
	}

	pg_assert_true(!pg_mcp_money_tool_closed($all, $scopes, false, 'products_list'), 'a tool that moves no money is not refused as one');
	pg_assert_true(!pg_mcp_money_tool_closed($all, array('products:read'), false, 'orders_create'), 'a money tool the caller holds no scope for is unknown, not closed');

	$is_closed = function ($name) use ($all, $scopes) {
		return pg_mcp_money_tool_closed($all, $scopes, false, $name);
	};

	foreach (array('tools_write', 'tools_read') as $tool) {
		$target = pg_mcp_compact_target($closed, $tool, array('name' => 'orders_create', 'arguments' => array()), $is_closed);

		pg_assert_same(403, $target['refuse'][0], $tool);
		pg_assert_same('moves_money_closed', $target['refuse'][1], $tool);
		pg_assert_contains('panel', $target['refuse'][2]);
	}

	$unknown = pg_mcp_compact_target($closed, 'tools_write', array('name' => 'no_such_tool'), $is_closed);

	pg_assert_same('not_found', $unknown['refuse'][1], 'an unknown name stays not_found');

	$described = pg_mcp_compact_describe($closed, array('orders_create'));

	pg_assert_same(array('orders_create'), $described['unknown']);

	$found = pg_mcp_compact_find($closed, 'refund return gift card label', '');

	foreach ($found['tools'] as $tool) {
		pg_assert_true(!in_array($tool['name'], $money, true), $tool['name'] . ' is not found when closed');
	}
}

// The guide names as callable only the tools a caller holds: with money
// closed (an OAuth connection over MCP) the store topic's money tools are
// marked as not on this connection, and the line naming nothing else is
// left out, as for a scope the caller lacks.
function test_mcp_money_closed_guide_names_no_money_tool()
{
	$schema = api_schema();

	$scopes = array('orders:read', 'orders:write', 'products:read', 'products:write', 'returns:read', 'returns:write');

	$open = api_guide_route_ids_for($schema, $scopes, true);

	$closed = api_guide_route_ids_for($schema, $scopes, false);

	pg_assert_true(in_array('orders.labels.create', $open, true), 'money open: the label tool is named');
	pg_assert_true(!in_array('orders.labels.create', $closed, true), 'money closed: the label tool is not named');
	pg_assert_true(!in_array('orders.create', $closed, true), 'money closed: the counter sale is not named');
	pg_assert_true(in_array('orders.list', $closed, true), 'money closed: a read stays');
	pg_assert_true(in_array('products.update', $closed, true), 'money closed: a write that moves no money stays');

	$registry = pg_agent_guide_registry();

	$text = pg_agent_guide_topic_text($registry, 'store', array('store'), '', $closed);

	pg_assert_true(is_string($text) && (strpos($text, 'orders_list') !== false), 'the store topic is read');
	pg_assert_same(0, preg_match('/(orders_labels_create|orders_create|returns_update)(?! \(not on this connection\))\b/', $text), 'no money tool named as callable');

	$text_open = pg_agent_guide_topic_text($registry, 'store', array('store'), '', $open);

	pg_assert_same(1, preg_match('/orders_labels_create(?! \(not on this connection\))/', $text_open), 'money open: the label tool is named as callable');
}
