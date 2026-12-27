<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The whole OpenAPI description, every route and every object of it: it is
 * built without a word from PHP and names no schema it does not hold,
 * whichever way the modules are switched. A route that declares its answer in
 * a way the builder does not read fails here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What tests/helpers/api_openapi_whole_run.php found, read once per mode.
function api_openapi_whole_result($mode)
{
	static $results = array();

	if (!isset($results[$mode])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_openapi_whole_run.php') . ' ' . escapeshellarg($mode) . ' 2>&1');
		$marker = strrpos($output, '@@RESULT@@');
		$decoded = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

		pg_assert_true(is_array($decoded), 'the description is built (' . $mode . '): ' . substr($output, 0, 1000));

		$results[$mode] = $decoded;
	}

	return $results[$mode];
}

function test_api_openapi_whole_is_built_without_a_warning()
{
	foreach (array('modules', 'alone') as $mode) {
		$result = api_openapi_whole_result($mode);

		pg_assert_true(($result['places'] > 500) && ($result['references'] > 300), $mode . ': the whole description is read');
		pg_assert_same(array(), $result['said'], $mode);
	}
}

function test_api_openapi_whole_names_no_missing_schema()
{
	foreach (array('modules', 'alone') as $mode) {
		pg_assert_same(array(), api_openapi_whole_result($mode)['missing'], $mode);
	}
}

function test_api_openapi_whole_a_row_declared_in_place_is_described()
{
	$schema = api_openapi_whole_result('modules')['screens'];

	pg_assert_same(array(
		'type'  => 'array',
		'items' => array('type' => 'object', 'properties' => array('label' => array('type' => 'string'), 'address' => array('type' => 'string'))),
	), $schema['properties']['data']);
	pg_assert_same(array('$ref' => '#/components/schemas/Paging'), $schema['properties']['page']);
}
