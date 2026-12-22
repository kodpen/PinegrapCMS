<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer the "Find my site" box on pinegrap.com/claude reads
 * from a site, in the browser, from another origin: where the protected
 * resource document of the site's MCP address is, for a site at the root of
 * its host and in a folder, its `resource` and `resource_name`, the open
 * origin header, and the 404 while sign-in is off.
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

// The addresses are built from PATH, the host and the organization's name,
// constants other tests define for themselves, so each install shape is read
// in a process of its own. The process prints what the page relies on as
// JSON; null when no process can be started.
function claude_connect_page_test_read($path, $name, $well_known = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgconnectpage');

	if ($file === false) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR;

	// With $well_known set, the router's call is made with no database, as on
	// a site whose sign-in is off, and the status it ends with is printed.
	$body = ($well_known !== '')
		? "register_shutdown_function(function () { echo \"\\n\" . http_response_code(); });\n"
			. 'pg_oauth_well_known(' . var_export($well_known, true) . ");\n"
		: "\$mcp = pg_oauth_resource_addresses()['mcp'][0];\n"
			. "\$url = pg_oauth_resource_metadata_url(\$mcp);\n"
			. "\$name = substr(\$url, strlen(pg_oauth_scheme() . pg_oauth_host() . PATH . '.well-known/'));\n"
			. "\$resource = pg_oauth_resource_for_suffix(substr(\$name, strlen('oauth-protected-resource')));\n"
			. "echo json_encode(array('mcp' => \$mcp, 'url' => \$url, 'name' => \$name, 'resource' => \$resource,"
			. " 'document' => pg_oauth_resource_metadata(\$resource), 'link' => pg_oauth_claude_connect_link(pg_oauth_resource_addresses()['mcp'][1], ORGANIZATION_NAME)));\n";

	file_put_contents($file, '<?php' . "\n"
		. "error_reporting(E_ALL & ~E_DEPRECATED);\n"
		. "define('PG_INIT_LOADED', true);\n"
		. "define('PG_OAUTH_ENTRY', true);\n"
		. "define('PG_API_ENTRY', true);\n"
		. 'define(\'PATH\', ' . var_export($path, true) . ");\n"
		. "define('SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. 'define(\'ORGANIZATION_NAME\', ' . var_export($name, true) . ");\n"
		// No database: the schema reads as missing, so no sign-in application.
		. "function db_value() { return 0; }\n"
		. "function db_item() { return array(); }\n"
		. "function pg_send_nosniff() { }\n"
		. 'require_once ' . var_export($dir . '/includes/oauth/rules.php', true) . ";\n"
		. 'require_once ' . var_export($dir . '/includes/oauth/server.php', true) . ";\n"
		. 'require_once ' . var_export($dir . '/includes/oauth/endpoints.php', true) . ";\n"
		. $body);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'read: ' . implode("\n", array_slice($out, 0, 8)));

	if ($well_known !== '') {
		pg_assert_true(count($out) === 2, 'one answer, then the status: ' . implode("\n", array_slice($out, 0, 8)));

		return array('body' => json_decode((string)reset($out), true), 'status' => (int)end($out));
	}

	$read = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($read), 'read as JSON: ' . implode("\n", array_slice($out, 0, 8)));

	return is_array($read) ? $read : array();
}

// The router hands the well-known name to oauth.php: the page asks the
// address the site names in its 401 answers.
function claude_connect_page_test_router_takes($name)
{
	$router = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/router.php');

	if (!preg_match("/preg_match\\('(#\\^\\\\\\.well-known\\/\\(oauth-authorization-server[^']*)'/", $router, $match)) {
		return false;
	}

	return (bool)preg_match($match[1], '.well-known/' . $name);
}

// A site at the root: example.com/.well-known/oauth-protected-resource/mcp.php,
// whose resource is example.com/mcp.php.
function test_claude_connect_page_reads_a_site_at_the_root()
{
	$read = claude_connect_page_test_read('/', 'Acme');

	if ($read === null) {
		return;
	}

	pg_assert_same('https://example.com/mcp.php', $read['mcp'], 'the MCP address the site gives out');
	pg_assert_same('https://example.com/.well-known/oauth-protected-resource/mcp.php', $read['url'], 'the address the page asks');
	pg_assert_true(claude_connect_page_test_router_takes($read['name']), 'the router answers it');
	pg_assert_same('https://example.com/mcp.php', $read['resource'], 'the name points at the MCP address');
	pg_assert_same('https://example.com/mcp.php', $read['document']['resource'], 'resource: https, ends in /mcp.php, on the host asked');
	pg_assert_same('Acme MCP', $read['document']['resource_name'], 'resource_name: the site name and " MCP"');
	pg_assert_same('https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=Acme&connectorUrl=https%3A%2F%2Fexample.com%2Fpinegrap%2Fmcp.php', $read['link'], 'the panel button\'s link, which the page builds the same way');
}

// A site in a folder: the folder comes twice, in front of the well-known name
// and in the resource's path after it.
function test_claude_connect_page_reads_a_site_in_a_folder()
{
	$read = claude_connect_page_test_read('/shop/', 'Shop & Co');

	if ($read === null) {
		return;
	}

	pg_assert_same('https://example.com/shop/mcp.php', $read['mcp'], 'the MCP address the site gives out');
	pg_assert_same('https://example.com/shop/.well-known/oauth-protected-resource/shop/mcp.php', $read['url'], 'the address the page asks');
	pg_assert_true(claude_connect_page_test_router_takes($read['name']), 'the router answers it');
	pg_assert_same('https://example.com/shop/mcp.php', $read['document']['resource'], 'resource');
	pg_assert_same('Shop & Co MCP', $read['document']['resource_name'], 'resource_name');
}

// The answer is read by a script on another origin, so every answer, the
// refusal included, carries the open origin header, and a preflight is
// answered with it too.
function test_claude_connect_page_answer_is_open_to_any_origin()
{
	$endpoints = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/oauth/endpoints.php');

	foreach (array('pg_oauth_send', 'pg_oauth_preflight') as $function) {
		$start = strpos($endpoints, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . ' is there');
		$end = strpos($endpoints, "\n}\n", (int)$start);
		pg_assert_contains("header('Access-Control-Allow-Origin: *');", substr($endpoints, (int)$start, (int)$end - (int)$start), $function . ' sends the open origin header');
	}
}

// While the API or sign-in is off the site answers 404 not_found as if it had
// no authorization server, and the page reads that as "no Pinegrap site with
// sign-in answers here".
function test_claude_connect_page_sign_in_off_is_404()
{
	$read = claude_connect_page_test_read('/', 'Acme', 'oauth-protected-resource/mcp.php');

	if ($read === null) {
		return;
	}

	pg_assert_same(404, $read['status'], 'status');
	pg_assert_same(array('error' => 'not_found'), $read['body'], 'body');
}
