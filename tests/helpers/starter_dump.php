<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a test reads a starter site's dump. english_default ships under
 * data/backups; turkish_default is no longer in the package, and the tests
 * that still compare both setups read its dump, layouts, scripts.js and
 * bootstrap.css from tests/fixtures/turkish_default.
 *
 * Not a test file (tools/test.php runs tests/*_test.php only): a test
 * requires it with require_once(__DIR__ . '/helpers/starter_dump.php').
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The absolute path of $path (such as 'sql.sql' or 'layouts/126.php')
 * inside the starter site $site; with no $path, its folder.
 */
function pg_test_starter_path($site, $path = '')
{
	$dir = ($site === 'turkish_default')
		? dirname(__DIR__) . '/fixtures/turkish_default'
		: PG_FUNCTIONS_DIR . '/data/backups/' . $site;
	return ($path === '') ? $dir : $dir . '/' . ltrim($path, '/');
}
