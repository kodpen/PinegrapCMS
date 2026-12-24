<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units the external API names: a product's weight is taken
 * and given in pounds, its length, width and height in inches, and the
 * OpenAPI document and the MCP tools say so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/mcp_tool_budget_test.php');

function test_api_every_measure_names_its_unit()
{
	$units = array('weight' => 'pounds', 'length' => 'inches', 'width' => 'inches', 'height' => 'inches');
	$found = 0;

	foreach (api_schema() as $route) {
		foreach ($route['params'] as $param) {
			// The sizes in pixels are whole numbers.
			if (isset($units[$param['name']]) && ($param['type'] === 'decimal')) {
				$found++;
				pg_assert_same($units[$param['name']], $param['unit'] ?? '', $route['id'] . ' ' . $param['name']);
				pg_assert_same('In ' . $units[$param['name']] . '.', api_param_said($param), $route['id'] . ' ' . $param['name']);
			}
		}
	}

	pg_assert_same(8, $found);
}

function test_api_unit_follows_the_description()
{
	pg_assert_same('Of the parcel. In pounds.', api_param_said(array('description' => 'Of the parcel.', 'unit' => 'pounds')));
	pg_assert_same('', api_param_said(array('name' => 'x')));
}

function test_mcp_product_tools_name_the_units_once()
{
	$said = 'Weight in pounds; length, width, height in inches.';
	$seen = 0;

	foreach (mcp_tool_budget_test_tools() as $tool) {
		if (in_array($tool['name'], array('products_create', 'products_update'), true)) {
			$seen++;
			pg_assert_same(1, substr_count($tool['description'], $said), $tool['name']);
			pg_assert_true(!isset($tool['inputSchema']['properties']->weight['description']), $tool['name']);
		} else {
			pg_assert_same(0, substr_count($tool['description'], $said), $tool['name']);
		}
	}

	pg_assert_same(2, $seen);
	pg_assert_same('', pg_mcp_tool_units(array('params' => array(array('name' => 'id')))));
}

function test_api_product_reads_name_the_unit_of_weight()
{
	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('products.list', 'products.get'), true)) {
			pg_assert_contains('weight is in pounds', $route['description'], $route['id']);
		}
	}
}
