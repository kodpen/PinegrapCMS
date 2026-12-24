<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units of a product's weight and sizes over the API. The columns keep
 * pounds and inches, and a figure sent without a unit is in them, as every
 * running client sends it. A write may name another unit (weight_unit,
 * dimension_unit); a read names the unit beside the figure and gives the
 * site's own units when asked (units=site).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/measure_units.php');

// The units a write may name, by the parameter that names them. Each is one
// pg_measure_units() converts.
function api_product_measure_units() {

	return array(
		'weight_unit'    => array('kg', 'g', 'lb', 'oz'),
		'dimension_unit' => array('cm', 'mm', 'in')
	);

}

// The unit a read is in: the site's (true for kilograms and centimetres) or,
// for null, the pounds and inches the columns keep. Pure.
function api_product_measure_unit_names($metric = null) {

	return $metric
		? array('weight_unit' => 'kg', 'dimension_unit' => 'cm')
		: array('weight_unit' => 'lb', 'dimension_unit' => 'in');

}

// The units a read asked for: the site's choice for units=site, else null.
function api_product_measure_asked($params) {

	return (isset($params['units']) && ($params['units'] === 'site')) ? pg_site_metric_units() : null;

}

// The figures of a write in the pounds and inches their columns keep.
//
// Answers 'params', the same request with the figures converted, or
// 'refused', the field whose figure its column cannot keep: too large once
// converted, or so small that it would be stored as 0, which is no weight. A
// figure without a unit is left exactly as it came. Pure.
function api_product_measures_read($params) {

	$fields = array('weight' => 'weight_unit', 'length' => 'dimension_unit', 'width' => 'dimension_unit', 'height' => 'dimension_unit');

	foreach ($fields as $field => $named_by) {

		if (!isset($params[$field]) || !isset($params[$named_by])) {

			continue;

		}

		$stored = pg_measure_with_unit(number_format((float)$params[$field], 10, '.', '') . ' ' . $params[$named_by], $field);

		if (($stored === null) || ($stored > 99999999.9999) || (($stored == 0) && ((float)$params[$field] != 0))) {

			return array('refused' => $field);

		}

		$params[$field] = $stored;

	}

	return array('params' => $params);

}

// api_product_measures_read() for a route: a figure that cannot be kept ends
// the request with 422.
function api_product_measures_or_fail($params) {

	$read = api_product_measures_read($params);

	if (isset($read['refused'])) {

		api_fail_validation(lang(array('string' => '{var:1}: the value is out of range.', 'vars' => $read['refused'])), $read['refused']);

	}

	return $read['params'];

}

// A stored weight as the answer gives it, null for none: in pounds as it is
// kept, or in the site's unit in the figure Edit Product shows. $metric as in
// api_product_measure_unit_names(). Pure.
function api_product_measure_weight($stored, $metric = null) {

	if ((float)$stored <= 0) {

		return null;

	}

	return (float)($metric ? pg_pb_measure_for_screen($stored, 'weight', true) : $stored);

}

// A stored length, width or height as the answer gives it, null for none: in
// inches as it is kept, or in the site's unit in the figure Edit Product
// shows. $metric as in api_product_measure_unit_names(). Pure.
function api_product_measure_size($stored, $metric = null) {

	if ((float)$stored <= 0) {

		return null;

	}

	return (float)($metric ? pg_pb_measure_for_screen($stored, 'length', true) : $stored);

}
