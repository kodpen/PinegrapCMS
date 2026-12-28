<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Site API call loads the file of the route it names (api_route_files()),
 * not every file of includes/api/resources/. So each route has to have its
 * file listed, and whoever else names a function of such a file loads it
 * before that line: a missing line would be an undefined function, or, behind
 * function_exists(), a check that is not made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/file_loads.php';

function api_route_files_load_test_run($route = '')
{
	static $results = array();

	if (!isset($results[$route])) {
		$output = function_exists('shell_exec') ? (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 '
			. escapeshellarg(__DIR__ . '/helpers/api_route_files_run.php') . (($route !== '') ? ' ' . escapeshellarg($route) : '') . ' 2>&1') : '';
		$marker = strrpos($output, '@@RESULT@@');
		$decoded = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		$results[$route] = is_array($decoded) ? $decoded : array('error' => substr($output, 0, 2000));
	}

	return $results[$route];
}

// What the files of resources/ load and the general loads do not.
function api_route_files_load_test_apart()
{
	$apart = array();

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/api/resources/*.php') as $path) {
		$apart += file_loads_reach('includes/api/resources/' . basename($path));
	}

	return array_diff_key($apart, file_loads_reach('includes/api/bootstrap.php'), file_loads_reach('functions.php'));
}

function test_every_routes_file_is_listed()
{
	$result = api_route_files_load_test_run();

	pg_assert_same('', $result['error'] ?? '', 'the helper answered');
	pg_assert_true(($result['routes'] ?? 0) > 900, 'every route table is read: ' . ($result['routes'] ?? 0));
	pg_assert_same(array(), $result['missing'] ?? null, 'the listed file reaches every function a route names');
	pg_assert_same(array(), $result['unused'] ?? null, 'every line of the list has a route');
}

function test_a_call_loads_the_files_of_its_route_alone()
{
	$orders = api_route_files_load_test_run('orders.list');
	$loaded = $orders['loaded'] ?? array();

	pg_assert_true($orders['callable'] ?? false);
	pg_assert_true(in_array('resources/orders.php', $loaded, true), implode(' ', $loaded));

	foreach (array('design', 'design_bundles', 'store', 'pages', 'files', 'bookings', 'offers_create') as $name) {
		pg_assert_false(in_array('resources/' . $name . '.php', $loaded, true), $name . '.php is not loaded for orders.list');
	}
}

// Each file of the list in a process of its own, as a call has it: nothing
// another route loaded is there.
function test_each_file_alone_has_its_routes_functions()
{
	$files = array_values(array_unique(array_values(api_route_files_load_test_run()['files'] ?? array())));
	$files = array_values(array_diff($files, array('')));
	$total = 0;
	$wrong = array();

	foreach (array_chunk($files, 8) as $chunk) {
		$running = array();

		foreach ($chunk as $file) {
			$running[$file] = popen(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 '
				. escapeshellarg(__DIR__ . '/helpers/api_route_file_alone_run.php') . ' ' . escapeshellarg($file) . ' 2>&1', 'r');
		}

		foreach ($running as $file => $pipe) {
			$output = (string) stream_get_contents($pipe);
			pclose($pipe);
			$marker = strrpos($output, '@@RESULT@@');
			$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

			if (!is_array($result) || $result['missing'] || ($result['routes'] === 0) || ($result['all'] > 40)) {
				$wrong[] = $file . ': ' . (is_array($result) ? json_encode($result) : substr($output, 0, 500));
			}

			$total += $result['routes'] ?? 0;
		}
	}

	pg_assert_same(array(), $wrong, 'every route finds its functions in a fresh process');
	pg_assert_true($total > 400, 'routes tried: ' . $total);
}

// That what names a function of theirs loads the file first is read with every
// other file's (tests/functions_manifest_load_test.php).
function test_the_resources_files_are_not_in_the_general_load()
{
	$apart = api_route_files_load_test_apart();

	pg_assert_true(count($apart) > 140, 'the files apart are found: ' . count($apart));

	foreach (array('design', 'orders', 'products', 'store', 'files', 'pages', 'users', 'webhooks', 'order_payment_refund') as $name) {
		pg_assert_true(isset($apart['includes/api/resources/' . $name . '.php']), $name . '.php is not in the general load');
	}
}

// The list of a route table names functions as strings alone.
function test_the_route_table_calls_no_resources_function()
{
	$named = api_route_files_load_test_run()['named'] ?? array();
	$apart = array();
	$seen = 0;
	$left = array();

	foreach (array_keys(api_route_files_load_test_apart()) as $file) {
		$apart += file_loads_file($file)['declared'];
	}

	foreach (array('schema.php' => 'api_schema', 'storefront.php' => 'api_storefront_routes') as $file => $function) {
		foreach (file_loads_file('includes/api/' . $file)['names'][$function] ?? array() as $name) {
			$seen++;

			if (isset($apart[$name[0]]) && !isset($named[$name[0]])) {
				$left[$name[0]] = $name[0];
			}
		}
	}

	pg_assert_true($seen > 400, 'the names of the tables are read: ' . $seen);
	pg_assert_same(array(), $left, 'names in the table that are no row\'s own');
}

function test_a_route_id_finds_its_file()
{
	if (!function_exists('api_route_file')) {
		defined('PG_API_PANEL') || define('PG_API_PANEL', true);
		require_once dirname(__DIR__) . '/pinegrap/includes/api/route_files.php';
	}

	pg_assert_same('orders', api_route_file('orders.list'));
	pg_assert_same('orders_create', api_route_file('orders.create'));
	pg_assert_same('order_proofs', api_route_file('orders.proofs.add'));
	pg_assert_same('customer_credit', api_route_file('customers.credit'));
	pg_assert_same('batch', api_route_file('batch'));
	pg_assert_same('', api_route_file('tasks.list'), 'a module loads its own files');
	pg_assert_same('', api_route_file(''));
}
