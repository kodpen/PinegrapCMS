<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests: what an address answers while the software is not installed
 * (includes/fn/not_installed.php), and that only a config.php as shipped
 * sends a visitor to the installer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/db_guard.php';

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/not_installed.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/not_installed.php';
}

function test_not_installed_config_as_shipped()
{
	pg_assert_true(pg_not_installed_config_shipped('<?php ?>'));
	pg_assert_true(pg_not_installed_config_shipped("<?php\n\n?>\n"));
}

function test_not_installed_config_that_may_be_a_sites()
{
	pg_assert_false(pg_not_installed_config_shipped("<?php define('DB_HOST', 'localhost'); ?>"));
	pg_assert_false(pg_not_installed_config_shipped("<?php\n// define('DB_HOST', 'localhost');\n?>"), 'commented out');
	pg_assert_false(pg_not_installed_config_shipped("<?php define('DB_DATABASE', 'site'); ?>"), 'half a configuration');
	pg_assert_false(pg_not_installed_config_shipped("<?php require_once '/etc/site.php';"), 'kept in another file');
	pg_assert_false(pg_not_installed_config_shipped(''), 'emptied');
	pg_assert_false(pg_not_installed_config_shipped(false), 'unreadable');
}

function test_not_installed_answer_kind()
{
	$kind = function ($uri, array $server = array()) {
		return pg_not_installed_answer_kind('fpm-fcgi', $server + array('REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'SCRIPT_NAME' => '/index.php'));
	};

	foreach (array('/', '/a/b?x=1.css', '/version-2.0', '/page.html', '/pinegrap/', '//x/y') as $uri) {
		pg_assert_same('visit', $kind($uri), $uri);
	}

	foreach (array('/favicon.ico', '/a/robots.txt', '/song.mp3', '/a.7z', '/.well-known/acme-challenge/x', '/.env') as $uri) {
		pg_assert_same('line', $kind($uri), $uri);
	}

	pg_assert_same('visit', $kind('/', array('REQUEST_METHOD' => 'HEAD')));
	pg_assert_same('visit', $kind('/', array('HTTP_SEC_FETCH_MODE' => 'navigate')));
	pg_assert_same('line', $kind('/', array('HTTP_SEC_FETCH_MODE' => 'no-cors')));
	pg_assert_same('page', $kind('/', array('REQUEST_METHOD' => 'POST')));
	pg_assert_same('line', $kind('/', array('REQUEST_METHOD' => '')));
	pg_assert_same('line', $kind('/pinegrap/job.php', array('SCRIPT_NAME' => '/pinegrap/job.php')));
	pg_assert_same('api', $kind('/pinegrap/integration.php/v1/pages', array('SCRIPT_NAME' => '/pinegrap/integration.php')));
	pg_assert_same('api', $kind('/pinegrap/mcp.php', array('SCRIPT_NAME' => '/pinegrap/mcp.php')));
	pg_assert_same('json', $kind('/pinegrap/api.php', array('SCRIPT_NAME' => '/pinegrap/api.php')));
	pg_assert_same('text', pg_not_installed_answer_kind('cli', array()));
}

function test_not_installed_software_address()
{
	// The site root's index.php, at the root and in a sub-directory.
	pg_assert_same('/pinegrap', pg_not_installed_software_address('/index.php', 'pinegrap', true));
	pg_assert_same('/shop/pinegrap', pg_not_installed_software_address('/shop/index.php', 'pinegrap', true));
	pg_assert_same('/my%20shop/panel', pg_not_installed_software_address('/my shop/index.php', 'panel', true));

	// A panel screen, a screen below a folder, a site folder of the same name.
	pg_assert_same('/pinegrap', pg_not_installed_software_address('/pinegrap/index.php', 'pinegrap', false));
	pg_assert_same('/shop/pinegrap', pg_not_installed_software_address('/shop/pinegrap/a/b.php', 'pinegrap', false));
	pg_assert_same('/pinegrap/pinegrap', pg_not_installed_software_address('/pinegrap/pinegrap/index.php', 'pinegrap', false));
	pg_assert_same('/PineGrap', pg_not_installed_software_address('/PineGrap/index.php', 'pinegrap', false));
	pg_assert_same('/alias', pg_not_installed_software_address('/alias/index.php', 'pinegrap', false));

	// Never the start of an address on another host.
	pg_assert_same('/evil.example/pinegrap', pg_not_installed_software_address('//evil.example/index.php', 'pinegrap', true));
	pg_assert_same('/evil.example/pinegrap', pg_not_installed_software_address('\\\\evil.example\\index.php', 'pinegrap', true));
}

// Both front doors ask it only while config.php defines no DB_HOST, so a site
// whose database is wrong or down keeps its own answers.
function test_not_installed_asked_only_without_db_host()
{
	foreach (array('router.php', 'init.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(1, preg_match_all("/if \\(defined\\('DB_HOST'\\) == false\\) \\{[^}]*(?:\\}[^}]*)?pg_not_installed_stop\\(\\);/", $source), $file);
		pg_assert_same(1, substr_count($source, 'pg_not_installed_stop('), $file);
	}
}

// Every picture the error page asks for is shipped.
function test_error_page_asks_for_no_missing_file()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/router.php') . @file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/not_installed.php');
	preg_match_all('#/(assets/images/[a-z0-9_/.-]+)#i', $source, $files);

	foreach ($files[1] as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
