<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/api_route_files_load_test.php: loads what a Site API
 * call has before its route, then the file argv[1] of includes/api/resources/
 * the way the router does, and prints the functions its routes name that are
 * not there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_TEST_RUNNER', true);
define('ECOMMERCE', true);
define('ERP_ENABLED', false);
// Off but for a file that holds the handlers of the module's own routes.
define('WORKSPACE_ENABLED', preg_match("/'workspace\\.[a-z_.]+' *=> '" . preg_quote($argv[1], '/') . "'/",
	(string) file_get_contents(dirname(dirname(__DIR__)) . '/pinegrap/includes/api/route_files.php')) === 1);

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');

define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);

require_once(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');

$result = array('routes' => 0, 'missing' => array());

foreach (api_schema() as $route) {
	if (api_route_file($route['id']) !== $argv[1]) {
		continue;
	}

	// The first one loads the file; the rest find it there.
	api_route_load($route);
	$result['routes']++;

	foreach (array('handler', 'idempotency_restore') as $part) {
		if (isset($route[$part]) && is_string($route[$part]) && !is_callable($route[$part])) {
			$result['missing'][] = $route['id'] . ': ' . $route[$part];
		}
	}
}

// The fallback of api_route_load() would hide a wrong line of the list.
$result['all'] = count(array_filter(get_included_files(), function ($path) {
	return basename(dirname($path)) === 'resources';
}));

echo '@@RESULT@@' . json_encode($result);
