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
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_measures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function test_api_every_measure_names_its_unit()
{
	$units = array('weight' => 'pounds', 'length' => 'inches', 'width' => 'inches', 'height' => 'inches');
	$found = 0;

	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('products.create', 'products.update', 'product_groups.variant_sets_create', 'product_groups.variant_sets_update'), true)) {
			continue;
		}

		$params = array_column($route['params'], null, 'name');
		pg_assert_same(api_product_measure_units(), array('weight_unit' => $params['weight_unit']['values'], 'dimension_unit' => $params['dimension_unit']['values']), $route['id']);

		foreach ($route['params'] as $param) {
			if (isset($units[$param['name']]) && ($param['type'] === 'decimal')) {
				$found++;
				pg_assert_same($units[$param['name']], $param['unit'] ?? '', $route['id'] . ' ' . $param['name']);
				pg_assert_same('In ' . $units[$param['name']] . ', unless ' . (($param['name'] === 'weight') ? 'weight_unit' : 'dimension_unit') . ' is sent.', api_param_said($param), $route['id'] . ' ' . $param['name']);
			}
		}
	}

	pg_assert_same(16, $found);
}

function test_api_unit_follows_the_description()
{
	pg_assert_same('Of the parcel. In pounds.', api_param_said(array('description' => 'Of the parcel.', 'unit' => 'pounds')));
	pg_assert_same('', api_param_said(array('name' => 'x')));
}

function test_mcp_product_tools_name_the_units_once()
{
	$said = 'Weight in pounds; length, width, height in inches unless you send a unit; this site\'s screens show ' . (pg_site_metric_units() ? 'kg and cm.' : 'lb and in.');
	$seen = 0;

	foreach (api_schema() as $route) {
		if ((strpos($route['id'], 'products.') !== 0) && (strpos($route['id'], 'product_groups.variant_sets_') !== 0)) {
			continue;
		}

		$tool = pg_mcp_tool_from_route($route);
		$takes = in_array($route['id'], array('products.create', 'products.update', 'product_groups.variant_sets_create', 'product_groups.variant_sets_update'), true);

		$seen += $takes ? 1 : 0;
		pg_assert_same($takes ? 1 : 0, substr_count($tool['description'], $said), $tool['name']);
		pg_assert_true(!isset($tool['inputSchema']['properties']->weight['description']), $tool['name']);
	}

	pg_assert_same(4, $seen);
	pg_assert_same('Weight in pounds.', pg_mcp_tool_units(array('params' => array(array('name' => 'weight', 'unit' => 'pounds')))));
	pg_assert_same('', pg_mcp_tool_units(array('params' => array(array('name' => 'id')))));
}

function test_api_product_reads_name_the_units()
{
	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('products.list', 'products.get'), true)) {
			pg_assert_contains('weight is in weight_unit, length, width and height are in dimension_unit', $route['description'], $route['id']);
			pg_assert_same(array('stored', 'site'), array_column($route['params'], null, 'name')['units']['values'], $route['id']);
		}
	}
}
