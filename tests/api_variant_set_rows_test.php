<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the variant rows of POST /product-groups/variant-sets checked
 * against each other: every row names the same attributes, and no two rows
 * hold the same combination, as the product screen's matrix gives them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_groups.php');

function api_variant_set_rows_test_row($sku, $pairs)
{
	$attributes = array();

	foreach ($pairs as $attribute_id => $option_id) {
		$attributes[] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);
	}

	return array('name' => $sku, 'attributes' => $attributes);
}

function test_api_variant_set_rows_distinct_full_rows_pass()
{
	$rows = array(
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20)),
		api_variant_set_rows_test_row('TEE-RED-M', array(1 => 10, 2 => 21)),
		api_variant_set_rows_test_row('TEE-BLUE-S', array(2 => 20, 1 => 11))
	);

	pg_assert_same(null, api_product_group_variant_rows_problem($rows), 'the order of the pairs does not matter');
}

function test_api_variant_set_rows_same_combination_is_refused()
{
	$rows = array(
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20)),
		api_variant_set_rows_test_row('TEE-RED-M', array(1 => 10, 2 => 21)),
		api_variant_set_rows_test_row('TEE-RED-S2', array(2 => 20, 1 => 10))
	);

	pg_assert_same(array('kind' => 'clash', 'sku' => 'TEE-RED-S2', 'other' => 'TEE-RED-S', 'attribute_id' => 0),
		api_product_group_variant_rows_problem($rows), 'two rows of one combination');
}

function test_api_variant_set_rows_a_missing_attribute_is_refused()
{
	$rows = array(
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20)),
		api_variant_set_rows_test_row('TEE-RED', array(1 => 10))
	);

	pg_assert_same(array('kind' => 'missing', 'sku' => 'TEE-RED', 'other' => '', 'attribute_id' => 2),
		api_product_group_variant_rows_problem($rows), 'a row leaving out an attribute another row names');

	$rows = array(
		api_variant_set_rows_test_row('TEE-RED', array(1 => 10)),
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20))
	);

	pg_assert_same(array('kind' => 'missing', 'sku' => 'TEE-RED', 'other' => '', 'attribute_id' => 2),
		api_product_group_variant_rows_problem($rows), 'the first row is the short one');
}

function test_api_variant_set_rows_the_route_checks_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/product_groups.php');

	$start = strpos($source, 'function api_product_group_variant_rows(');
	$end = strpos($source, "\nfunction ", $start + 10);

	pg_assert_contains('api_product_group_variant_rows_problem(', substr($source, $start, $end - $start), 'the row reader asks the check');
}

// The descriptions an assistant reads before its next call: after making the
// attributes, the variant set route is the one that gives a variant picker,
// and a product given option pairs on its own is not in one.
function test_api_variant_set_rows_the_tools_lead_to_the_variant_set()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$routes = array();

	foreach (api_schema() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_contains('POST /product-groups/variant-sets', $routes['product_attributes.create']['description'], 'the attribute route names the set');

	foreach (array('products.create') as $id) {
		$said = '';

		foreach ($routes[$id]['params'] as $param) {
			if ($param['name'] === 'attributes') {
				$said = $param['description'];
			}
		}

		pg_assert_contains('POST /product-groups/variant-sets', $said, $id . ' attributes');
	}
}

function test_api_variant_set_price_rule_dropped_values_are_named()
{
	$fine = array(
		array('attribute_id' => 1, 'mode' => 'multiply', 'options' => array(array('option_id' => 10, 'factor' => 1.5))),
		array('attribute_id' => 2, 'mode' => 'adjust', 'options' => array(array('option_id' => 20, 'amount' => -500), array('option_id' => 21, 'percent' => -100)))
	);

	pg_assert_false(api_product_group_price_rule_dropped($fine), 'usable values pass');

	$cases = array(
		'a factor of zero'           => array('attribute_id' => 1, 'mode' => 'multiply', 'options' => array(array('option_id' => 10, 'factor' => 0))),
		'a negative factor'          => array('attribute_id' => 1, 'mode' => 'multiply', 'options' => array(array('option_id' => 10, 'factor' => -2))),
		'a base below zero'          => array('attribute_id' => 1, 'mode' => 'set', 'options' => array(array('option_id' => 10, 'amount' => -100))),
		'a percent below -100'       => array('attribute_id' => 1, 'mode' => 'adjust', 'options' => array(array('option_id' => 10, 'percent' => -150))),
		'a set option with no amount' => array('attribute_id' => 1, 'mode' => 'set', 'options' => array(array('option_id' => 10, 'factor' => 2))),
		'an option without its id'   => array('attribute_id' => 1, 'mode' => 'set', 'options' => array(array('amount' => 100)))
	);

	foreach ($cases as $what => $rule) {
		pg_assert_true(api_product_group_price_rule_dropped(array($rule)), $what . ' would be dropped, so it is refused');
	}

	pg_assert_false(api_product_group_price_rule_dropped(array(array('attribute_id' => 1, 'mode' => 'bogus', 'options' => array()))), 'an unknown mode is left to the normalizer, which refuses the whole set');
}
