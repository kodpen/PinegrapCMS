<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds the Site API's route table with every module on, as a call does, and
 * prints as JSON which file holds the functions each row names. Run by
 * tests/api_route_files_load_test.php as a process of its own: with an
 * argument it also loads that route's files as a call of it does.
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
define('ERP_ENABLED', true);
define('WORKSPACE_ENABLED', true);

$repository = dirname(dirname(__DIR__));

require_once($repository . '/pinegrap/functions.php');

define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);

require_once(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
require_once(__DIR__ . '/file_loads.php');

// The function names standing anywhere in a row.
function api_route_files_names($value, &$names)
{
	if (is_array($value)) {
		foreach ($value as $inner) {
			api_route_files_names($inner, $names);
		}
	} elseif (is_string($value) && preg_match('/^[a-z][a-z0-9]*_[a-z0-9_]+$/', $value)) {
		$names[$value] = true;
	}
}

$home = array();

foreach (glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php') as $path) {
	$file = 'includes/api/resources/' . basename($path);
	$home += array_fill_keys(array_keys(file_loads_file($file)['declared']), $file);
}

$routes = api_schema();
$result = array('routes' => count($routes), 'files' => array(), 'missing' => array(), 'named' => array());

foreach ($routes as $route) {
	$file = api_route_file($route['id']);
	$reach = ($file === '') ? array() : file_loads_reach('includes/api/resources/' . $file . '.php');
	$own = isset($route['file']) ? array_flip(array_keys(file_loads_file('includes/' . $route['file'])['declared'])) : array();
	$reach += isset($route['file']) ? file_loads_reach('includes/' . $route['file']) : array();
	$names = array();
	api_route_files_names($route, $names);

	$result['files'][$route['id']] = $file;

	if (!is_string($route['handler']) || (!function_exists($route['handler']) && !isset($home[$route['handler']]) && !isset($own[$route['handler']]))) {
		$result['missing'][] = $route['id'] . ': nobody declares its handler';
	}

	foreach (array_keys($names) as $name) {
		if (isset($home[$name])) {
			$result['named'][$name] = true;
		}

		if (isset($home[$name]) && !function_exists($name) && !isset($reach[$home[$name]])) {
			$result['missing'][] = $route['id'] . ': ' . $name . ' of ' . $home[$name];
		}
	}

	if (isset($argv[1]) && ($argv[1] === $route['id'])) {
		$before = array_flip(get_included_files());
		api_route_load($route);
		$result['loaded'] = array_values(array_map(function ($path) {
			return basename(dirname($path)) . '/' . basename($path);
		}, array_keys(array_diff_key(array_flip(get_included_files()), $before))));
		$result['callable'] = is_callable($route['handler']);
	}
}

$result['unused'] = array();

foreach (api_route_files() as $key => $file) {
	if (!is_file(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file . '.php')) {
		$result['missing'][] = $key . ': no file ' . $file;
	}

	$used = array_filter(array_keys($result['files']), function ($id) use ($key) {
		return ($id === $key) || ((substr($key, -1) === '.') && (strpos($id, $key) === 0));
	});

	if (!$used) {
		$result['unused'][] = $key;
	}
}

echo '@@RESULT@@' . json_encode($result);
