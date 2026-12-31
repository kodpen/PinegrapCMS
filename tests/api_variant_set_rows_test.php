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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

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

	pg_assert_same(null, pg_variant_whole_rows_problem($rows), 'the order of the pairs does not matter');
}

function test_api_variant_set_rows_same_combination_is_refused()
{
	$rows = array(
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20)),
		api_variant_set_rows_test_row('TEE-RED-M', array(1 => 10, 2 => 21)),
		api_variant_set_rows_test_row('TEE-RED-S2', array(2 => 20, 1 => 10))
	);

	pg_assert_same(array('kind' => 'clash', 'sku' => 'TEE-RED-S2', 'other' => 'TEE-RED-S', 'attribute_id' => 0),
		pg_variant_whole_rows_problem($rows), 'two rows of one combination');
}

function test_api_variant_set_rows_a_missing_attribute_is_refused()
{
	$rows = array(
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20)),
		api_variant_set_rows_test_row('TEE-RED', array(1 => 10))
	);

	pg_assert_same(array('kind' => 'missing', 'sku' => 'TEE-RED', 'other' => '', 'attribute_id' => 2),
		pg_variant_whole_rows_problem($rows), 'a row leaving out an attribute another row names');

	$rows = array(
		api_variant_set_rows_test_row('TEE-RED', array(1 => 10)),
		api_variant_set_rows_test_row('TEE-RED-S', array(1 => 10, 2 => 20))
	);

	pg_assert_same(array('kind' => 'missing', 'sku' => 'TEE-RED', 'other' => '', 'attribute_id' => 2),
		pg_variant_whole_rows_problem($rows), 'the first row is the short one');
}

function test_api_variant_set_rows_the_route_checks_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/product_groups.php');

	$start = strpos($source, 'function api_product_groups_variant_sets_create(');
	$end = strpos($source, "\nfunction ", $start + 10);
	$route = substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);

	pg_assert_contains('pg_variant_whole_plan($set)', $route, 'the route reads the set whole, which holds the rows against each other');
	pg_assert_contains('pg_variant_whole_row_problem($variants)', $route, 'and asks whether the SKUs and barcodes are free');
	pg_assert_true(strpos($route, 'pg_variant_whole_row_problem(') < strpos($route, 'api_dry_run_stop('), 'a rehearsal meets both');
}

// What the kind variant_set of a change takes, the route takes, and the
// other way round: a set proposed and a set sent are the same set.
function test_api_variant_set_the_route_and_the_kind_take_the_same_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$route = array();
	$row = array();

	foreach (api_schema() as $one) {
		foreach (($one['id'] === 'product_groups.variant_sets_create') ? $one['params'] : array() as $param) {
			$route[] = $param['name'];
			$row = ($param['name'] === 'variants') ? array_keys($param['of']) : $row;
		}
	}

	$types = pg_test_ws_change_types();
	$kind = array_keys($types['variant_set']['fields'] + $types['variant_set']['create']);

	// The route says description, as POST /products does.
	$kind = array_map(function ($name) {
		return ($name === 'full_description') ? 'description' : $name;
	}, $kind);

	sort($route);
	sort($kind);

	// The route names the unit of a weight or size in a field of its own; a
	// change takes it beside the figure ("300 g").
	pg_assert_same(array('dimension_unit', 'weight_unit'), array_values(array_diff($route, $kind)), 'only the units are the route\'s own');
	pg_assert_same($kind, array_values(array_diff($route, array('dimension_unit', 'weight_unit'))), 'the same fields');

	foreach (array('barcode', 'images', 'compare_at_price') as $name) {
		pg_assert_contains($name, $row, 'a variant of the route has its own ' . $name);
	}
}

function test_api_variant_set_price_rules_take_words()
{
	pg_assert_false(api_product_group_price_rule_dropped(array(array('attribute' => 'Size', 'mode' => 'adjust', 'options' => array(array('option' => 'XL', 'amount' => 200))))), 'an option named by its word');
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

function test_api_variant_set_parent_name_does_not_ask_for_the_top_category()
{
	$source = file_get_contents(__DIR__ . '/../pinegrap/includes/api/resources/product_groups.php');

	// The default top category beside a parent_name would read as both given,
	// and the set is refused for a parent_id the caller never sent.
	pg_assert_true(preg_match('/\$parent_id = \(empty\(\$params\[\'parent_id\'\]\).*parent_name.*\) \? 0 : api_product_group_parent_or_fail\(\$params\);/', $source) === 1, 'the default parent is asked for only when no parent_name is given');
}
