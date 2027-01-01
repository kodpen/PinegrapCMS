<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every text a reader of the API is shown, built as a site with the
 * Workspace on builds it: run by change_kinds_text_test.php on its own, as
 * the module is switched on by a constant. Prints one JSON object.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '1');

foreach (array('PG_INIT_LOADED', 'PG_API_ENTRY', 'PG_API_PANEL', 'PG_MCP_ENTRY', 'WORKSPACE_ENABLED', 'ECOMMERCE', 'CALENDARS') as $name) {
	define($name, true);
}

class db
{
	public static $con = null;
}

// A site with no OAuth application: the document asks for it in the database.
function pg_oauth_app()
{
	return null;
}

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');

foreach (array('api/response.php', 'api/schema.php', 'api/modules.php', 'api/scopes.php', 'api/openapi.php', 'api/console_view.php', 'workspace/api.php', 'mcp/protocol.php', 'mcp/tools.php') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/' . $file);
}

$routes = array();

foreach (api_schema() as $route) {
	$routes[pg_mcp_tool_name($route['id'])] = $route;
}

$own = 'workspace_changes_propose';

echo json_encode(array(
	'routes'   => count($routes),
	'tools'    => json_encode(array_map('pg_mcp_tool_from_route', array_values($routes))),
	'find'     => json_encode(pg_mcp_compact_find($routes, 'propose record changes', '')),
	'describe' => json_encode(pg_mcp_compact_describe($routes, array($own))),
	'openapi'  => json_encode(api_openapi_build()),
	'console'  => json_encode(api_console_endpoints_html()),
));
