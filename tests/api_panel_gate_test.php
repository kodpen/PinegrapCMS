<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * includes/api/keys.php and scopes.php stop at their gate unless PG_API_ENTRY
 * or PG_API_PANEL is defined. Panel code that loads them from a function
 * (Connections > GitHub making the "GitHub" application, the assistant cards)
 * goes through pg_api_panel_require(), which opens the gate first; a bare
 * require from a screen that defines neither constant ended the request with
 * an empty page. Only a root entry point that defines a constant before the
 * require may load them itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every PHP file under pinegrap/ except includes/api/ and third-party trees.
function test_api_panel_gate_files()
{
	$root = rtrim(str_replace('\\', '/', PG_FUNCTIONS_DIR), '/');
	$files = array();
	$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($walk as $file) {
		$path = str_replace('\\', '/', (string) $file);

		if (substr($path, -4) !== '.php') {
			continue;
		}

		$relative = substr($path, strlen($root) + 1);

		if (preg_match('~^(includes/api/|data/|vendor/|includes/dompdf/|includes/phpmailer/)~i', $relative)) {
			continue;
		}

		$files[$relative] = $path;
	}

	return $files;
}

function test_api_keys_and_scopes_are_loaded_through_the_open_gate()
{
	$bare = array();

	foreach (test_api_panel_gate_files() as $relative => $path) {
		$code = (string) file_get_contents($path);

		if (!preg_match_all('~\b(?:require|include)(?:_once)?\s*\(?\s*(?:PG_FUNCTIONS_DIR|dirname|__DIR__)[^;\n]*includes/api/(?:keys|scopes)\.php~', $code, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		// A root entry point defines its constant before the first require.
		$defined = false;

		if (strpos($relative, '/') === false && preg_match('~define\(\s*\'PG_API_(?:PANEL|ENTRY)\'~', $code, $m, PREG_OFFSET_CAPTURE)) {
			$defined = ($m[0][1] < $found[0][0][1]);
		}

		if (!$defined) {
			$bare[] = $relative;
		}
	}

	pg_assert_same(array(), $bare, 'files loading includes/api/keys.php or scopes.php without pg_api_panel_require()');
}

function test_api_panel_require_refuses_a_path()
{
	pg_assert_same(false, pg_api_panel_require('../config'), 'a path is refused');
	pg_assert_same(false, pg_api_panel_require('keys.php'), 'an extension is refused');
	pg_assert_same(false, pg_api_panel_require(''), 'an empty name is refused');
}

function test_api_panel_require_opens_the_gate_and_loads()
{
	pg_assert_same(true, pg_api_panel_require('keys'), 'keys loads');
	pg_assert_true(defined('PG_API_PANEL') || defined('PG_API_ENTRY'), 'the gate is open');
	pg_assert_true(function_exists('api_app_create'), 'api_app_create() is declared');
}
