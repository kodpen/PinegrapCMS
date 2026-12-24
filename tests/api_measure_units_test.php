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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function test_api_every_measure_names_its_unit()
{
	$units = array('weight' => 'pounds', 'length' => 'inches', 'width' => 'inches', 'height' => 'inches');
	$found = 0;

	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('products.create', 'products.update', 'product_groups.variant_sets_create'), true)) {
			continue;
		}

		foreach ($route['params'] as $param) {
			if (isset($units[$param['name']]) && ($param['type'] === 'decimal')) {
				$found++;
				pg_assert_same($units[$param['name']], $param['unit'] ?? '', $route['id'] . ' ' . $param['name']);
				pg_assert_same('In ' . $units[$param['name']] . '.', api_param_said($param), $route['id'] . ' ' . $param['name']);
			}
		}
	}

	pg_assert_same(12, $found);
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

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'products.') !== 0) {
			continue;
		}

		$tool = pg_mcp_tool_from_route($route);
		$takes = in_array($route['id'], array('products.create', 'products.update'), true);

		$seen += $takes ? 1 : 0;
		pg_assert_same($takes ? 1 : 0, substr_count($tool['description'], $said), $tool['name']);
		pg_assert_true(!isset($tool['inputSchema']['properties']->weight['description']), $tool['name']);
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
