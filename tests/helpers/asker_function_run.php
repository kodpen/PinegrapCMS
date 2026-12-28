<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/load_by_entry_point_asker_rights_test.php, in which no
 * resource file of the API is loaded beforehand: prints, for each record
 * kind of read_site and read_module and each report, the function its read is run with for
 * two people, whom that function is given, and the one that takes the person
 * who asked, '' where the handler has none. A process of its own, as the test
 * runner has the files loaded.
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

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');

define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');

ws_report_ai_api_load();

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function asker_function_run_resources()
{
	return array_values(array_filter(array_map(function ($path) {
		return (basename(dirname($path)) === 'resources') ? basename($path, '.php') : '';
	}, get_included_files())));
}

$routes = array();

foreach (array_merge(api_all_routes(), erp_api_routes(), translate_api_routes(), ws_api_routes()) as $route) {
	$routes[$route['id']] = $route;
}

$reads = array();

foreach (array('read_site' => ws_ai_reads_catalogue(), 'read_module' => ws_ai_module_reads_catalogue()) as $tool => $kinds) {
	foreach ($kinds as $key => $kind) {
		foreach (array('list', 'get') as $which) {
			if ($kind[$which] !== '') {
				$reads[$tool . ' ' . $key . ' ' . $which] = $kind[$which];
			}
		}
	}
}

foreach (ws_report_ai_catalogue() as $key => $report) {
	// The cash flow asks the person's own right (ws_report_ai_cash_flow()).
	if ($key !== 'cash_flow') {
		$reads['read_report ' . $key] = $report['route'];
	}
}

// The function a read is run with and whom it is given, for two people.
function asker_function_run_chosen($route)
{
	$out = array('chosen' => $route['handler'], 'people' => array());

	foreach (array(array('id' => 5, 'role' => 3), array('id' => 6, 'role' => 2)) as $owner) {
		$handler = ws_report_ai_route_for($route, $owner, array('id' => (int) ($owner['id'] ?? 0)))['handler'];

		if ($handler instanceof Closure) {
			$bound = (new ReflectionFunction($handler))->getStaticVariables();
			$out['chosen'] = isset($bound['runner']) ? $bound['runner'] : 'refused';
			$out['people'][] = isset($bound['owner']['id']) ? $bound['owner']['id'] : 0;
		}
	}

	return $out;
}

// One read in a process of its own, so that no other read's files are there.
function asker_function_run_alone($route)
{
	if (!function_exists('pcntl_fork')) {
		return asker_function_run_chosen($route);
	}

	$pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
	$pid = pcntl_fork();

	if ($pid === 0) {
		fclose($pair[0]);
		fwrite($pair[1], json_encode(asker_function_run_chosen($route)));
		fclose($pair[1]);
		exit(0);
	}

	fclose($pair[1]);
	$answer = json_decode((string) stream_get_contents($pair[0]), true);
	fclose($pair[0]);
	pcntl_waitpid($pid, $status);

	return is_array($answer) ? $answer : array('chosen' => 'no answer', 'people' => array());
}

$result = array('before' => asker_function_run_resources(), 'plain' => ws_report_ai_plain_routes(), 'reads' => array());

foreach ($reads as $name => $id) {
	$result['reads'][$name] = isset($routes[$id])
		? array('route' => $id, 'handler' => $routes[$id]['handler']) + asker_function_run_alone($routes[$id])
		: array('route' => $id, 'handler' => '', 'chosen' => '', 'people' => array());
}

// A route of no read, whose handler has no function that takes the asker.
$result['unknown'] = asker_function_run_alone(array('id' => 'meta.get', 'handler' => 'asker_function_run_resources'))['chosen'];

// An asker who is not known, or whose role is not, is read nothing.
$result['nobody'] = array();

foreach (array('orders.get', 'orders.list', 'calendars.list') as $id) {
	foreach (array(null, array(), array('id' => 5), array('role' => 0)) as $owner) {
		$handler = ws_report_ai_route_for($routes[$id], $owner, array('id' => 5))['handler'];
		$bound = ($handler instanceof Closure) ? (new ReflectionFunction($handler))->getStaticVariables() : array('runner' => $handler);
		$result['nobody'][] = isset($bound['runner']) ? $bound['runner'] : 'refused';
	}
}

// Every file, to know which handlers have a function that takes the asker.
foreach (glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php') as $path) {
	require_once($path);
}

foreach ($result['reads'] as $name => $read) {
	if (isset($routes[$read['route']])) {
		api_route_load($routes[$read['route']]);
	}

	$asker = function_exists($read['handler'] . '_for') ? $read['handler'] . '_for' : '';
	$result['reads'][$name]['asker'] = $asker;

	if ($asker !== '') {
		$function = new ReflectionFunction($read['handler']);
		$lines = array_slice(file($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1);
		$result['reads'][$name]['called'] = strpos(implode('', $lines), $asker . '(') !== false;
	}
}

echo '@@RESULT@@' . json_encode($result);
