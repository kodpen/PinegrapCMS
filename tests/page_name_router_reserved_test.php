<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_page_name_router_reserved() (includes/fn/core.php): the
 * addresses router.php answers itself before it looks for a file, short link
 * or page, which check_name_availability() keeps from being given.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A page named "pages/offer" was sent by the router's old-address redirect
// to /offer, and one named "mcp.php" ran the MCP server: the page saved and
// never opened.
function test_page_name_router_reserved()
{
	foreach (array('sitemap.xml', 'robots.txt', 'Robots.TXT', 'mcp.php', 'MCP_compact.php', 'pages/offer', 'Files/price-list',
		'.well-known/oauth-authorization-server', '.well-known/openid-configuration',
		'.well-known/oauth-protected-resource', '.well-known/oauth-protected-resource/api', '.well-known/pinegrap.json') as $name) {
		pg_assert_true(pg_page_name_router_reserved($name), $name . ' is answered by the router');
	}

	foreach (array('pages', 'files', 'my-pages/offer', 'mcp', 'mcp.php.html', 'sitemap', '.well-known/security.txt', 'about', 'blog/pages/x') as $name) {
		pg_assert_false(pg_page_name_router_reserved($name), $name . ' reaches the page lookup');
	}
}

function test_check_name_availability_asks_router_reserved()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	$start = strpos($source, 'function check_name_availability(');
	pg_assert_true($start !== false);
	$body = substr($source, $start, 2500);
	pg_assert_true(strpos($body, 'pg_page_name_router_reserved($name)') !== false, 'check_name_availability() refuses what the router answers');
}
