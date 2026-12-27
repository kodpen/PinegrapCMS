<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_contact_values_test.php: the fields the
 * routes behind read_site, read_module and read_report give, by the shapes
 * they declare. Prints how many were read and those named like a contact
 * value that are neither on the list nor here with why not.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

ws_report_ai_api_load();

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// The files that declare a shape are loaded by the routes that need them.
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
	if (preg_match('#/includes/(api|erp|translate|workspace)/.*\.php$#', (string) $file) && preg_match('/^function \w+_schema\(/m', (string) file_get_contents((string) $file))) {
		require_once((string) $file);
	}
}

$objects = array();

foreach (get_defined_functions()['user'] as $function) {
	if (preg_match('/openapi_objects$/', $function)) {
		$objects += $function();
	}
}

/** The named fields of a shape, those of the objects in it too but for one that is left out whole: path => type. */
function contact_value_reads_walk($shape, $objects, $path = '', $depth = 0)
{
	$name = is_string($shape) ? rtrim($shape, '?[]') : '';

	if (isset($objects[$name]) && function_exists($objects[$name])) {
		$shape = $objects[$name]();
	}

	$out = array();

	foreach (is_array($shape) && ($depth < 8) ? $shape : array() as $key => $value) {
		$at = is_int($key) ? $path : ltrim($path . '.' . $key, '.');
		$out += (is_int($key) ? array() : array($at => is_string($value) ? $value : 'object'))
			+ (is_string($key) && ws_contact_value_listed('reading', $key) ? array() : contact_value_reads_walk($value, $objects, $at, $depth + 1));
	}

	return $out;
}

$routes = array();

foreach (array_merge(api_all_routes(), erp_api_routes(), translate_api_routes(), ws_api_routes()) as $route) {
	$routes[$route['id']] = $route;
}

$not = array(
	// How far a thing has come, not a part of a country.
	'state', 'deposit_state', 'shipping_state', 'ticket_state',
	// What is charged, a product's class and a code of the tax law.
	'tax', 'taxes', 'tax_lines', 'tax_names', 'tax_class', 'vat_exemption_code',
	// Areas of the map a rule or a sum is over, and where a product is made.
	'country', 'country_codes', 'states', 'zip_code_prefix', 'origin_country',
	// The name a till is called by, and a record's name in its URL.
	'cash_account_name', 'bank_cash_account_name', 'portfolio_cash_account_name', 'address_name',
);
$told = array('read' => 0, 'missing' => array());

foreach (ws_ai_reads_catalogue() + ws_ai_module_reads_catalogue() + array_map(function ($report) {
	return array('list' => $report['route'], 'get' => '');
}, ws_report_ai_catalogue()) as $kind => $one) {
	foreach (array_filter(array($one['list'], $one['get'])) as $id) {
		foreach (contact_value_reads_walk($routes[$id]['returns'] ?? array(), $objects) as $path => $type) {
			$told['read']++;
			$name = substr(strrchr('.' . $path, '.'), 1);

			if (preg_match('/^(string|object|array)/', $type) && ws_contact_value_called($name) && !ws_contact_value_listed('reading', $name) && !in_array($name, $not, true)) {
				$told['missing'][] = $kind . ' ' . $path . ' (' . $type . ')';
			}
		}
	}
}

echo json_encode($told);
