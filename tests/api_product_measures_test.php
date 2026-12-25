<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units of a product's weight and sizes over the API: a write
 * that names its unit, one that does not, and a read in the site's units.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/product_measures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

function api_product_measures_test_written($params)
{
	return api_product_measures_read($params)['params'] ?? null;
}

function test_api_product_measures_named_unit_is_converted()
{
	pg_assert_same(2.7558, api_product_measures_test_written(array('weight' => 1.25, 'weight_unit' => 'kg'))['weight']);
	pg_assert_same(0.6614, api_product_measures_test_written(array('weight' => 300.0, 'weight_unit' => 'g'))['weight']);
	pg_assert_same(0.5, api_product_measures_test_written(array('weight' => 8.0, 'weight_unit' => 'oz'))['weight']);
	pg_assert_same(1.25, api_product_measures_test_written(array('weight' => 1.25, 'weight_unit' => 'lb'))['weight']);

	$sizes = api_product_measures_test_written(array('length' => 30.0, 'width' => 305.0, 'height' => 0, 'dimension_unit' => 'mm'));
	pg_assert_same(array(1.1811, 12.0079, 0.0), array($sizes['length'], $sizes['width'], $sizes['height']));
	pg_assert_same(11.811, api_product_measures_test_written(array('length' => 30, 'dimension_unit' => 'cm'))['length']);
}

function test_api_product_measures_bare_figure_is_as_before()
{
	foreach (array(
		array('weight' => 1.25, 'length' => 10.123456),
		array('name' => 'A'),
		// The unit of the other figure, or of a figure that is not sent.
		array('weight' => 1.25, 'dimension_unit' => 'cm'),
		array('weight_unit' => 'kg'),
	) as $params) {
		pg_assert_same($params, api_product_measures_test_written($params));
	}
}

function test_api_product_measures_refuses_what_the_column_cannot_keep()
{
	pg_assert_same(array('refused' => 'weight'), api_product_measures_read(array('weight' => 99999999, 'weight_unit' => 'kg')));
	pg_assert_same(array('refused' => 'weight'), api_product_measures_read(array('weight' => 0.01, 'weight_unit' => 'g')));
	pg_assert_same(array('refused' => 'height'), api_product_measures_read(array('height' => 1, 'dimension_unit' => 'm2')));
}

// What was sent in the site's unit comes back as it was sent.
function test_api_product_measures_round_trip()
{
	foreach (array(1.25, 0.3, 0.005, 0.001, 0.0005, 0.0001, 12.3456, 999.9999) as $kg) {
		$stored = api_product_measures_test_written(array('weight' => $kg, 'weight_unit' => 'kg'))['weight'];
		pg_assert_same($kg, api_product_measure_weight($stored, true), $kg . ' kg');

		$stored = api_product_measures_test_written(array('weight' => $kg * 1000, 'weight_unit' => 'g'))['weight'];
		pg_assert_same($kg, api_product_measure_weight($stored, true), ($kg * 1000) . ' g');
	}

	foreach (array(1, 2, 4, 8, 16, 0.4) as $oz) {
		$stored = api_product_measures_test_written(array('weight' => $oz, 'weight_unit' => 'oz'))['weight'];
		pg_assert_same((float)($oz / 16), api_product_measure_weight($stored), $oz . ' oz');
	}

	pg_assert_same(null, api_product_measure_weight('0.0000', true));
	pg_assert_same(1.25, api_product_measure_weight('1.2500'));
	pg_assert_same(array('weight_unit' => 'lb', 'dimension_unit' => 'in'), api_product_measure_unit_names());
	pg_assert_same(array('weight_unit' => 'kg', 'dimension_unit' => 'cm'), api_product_measure_unit_names(true));
}

// The same for a size, in centimetres and in the inches the column keeps.
function test_api_product_measures_sizes_round_trip()
{
	foreach (array(12.5, 33.3, 0.1, 0.01, 10.123, 250, 9999.999) as $cm) {
		$stored = api_product_measures_test_written(array('width' => $cm, 'dimension_unit' => 'cm'))['width'];
		pg_assert_same((float)$cm, api_product_measure_size($stored, true), $cm . ' cm');

		$stored = api_product_measures_test_written(array('height' => $cm * 10, 'dimension_unit' => 'mm'))['height'];
		pg_assert_same((float)$cm, api_product_measure_size($stored, true), ($cm * 10) . ' mm');
	}

	// On a site in pounds and inches, and in an answer nobody asked a unit of.
	foreach (array(null, false) as $metric) {
		pg_assert_same(4.9213, api_product_measure_size('4.9213', $metric));
		pg_assert_same(12.5, api_product_measure_size('12.5000', $metric));
		pg_assert_same(null, api_product_measure_size('0.0000', $metric));
	}

	pg_assert_same(null, api_product_measure_size(null, true));
}

// Every size a write takes is read from its column and is in the answer.
function test_api_product_answer_carries_the_sizes()
{
	$schema = api_product_schema();
	$select = pg_test_function_source('api_product_select');
	$present = pg_test_function_source('api_product_present');

	foreach (array('length', 'width', 'height') as $field) {
		pg_assert_same('number?', $schema[$field] ?? '', $field);
		pg_assert_contains('products.' . $field . ',', $select, $field);
		pg_assert_contains("api_product_measure_size(\$row['" . $field . "'], \$metric)", $present, $field);
	}
}

function test_api_product_measures_units_are_known_to_the_converter()
{
	foreach (api_product_measure_units() as $param => $units) {
		foreach ($units as $unit) {
			pg_assert_true(isset(pg_measure_units(($param === 'weight_unit') ? 'weight' : 'length')[$unit]), $unit);
		}
	}
}
