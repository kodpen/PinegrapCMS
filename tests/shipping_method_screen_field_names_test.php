<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins the set of field names Create Shipping Method and Edit Shipping
 * Method post (add_shipping_method.php, edit_shipping_method.php and the
 * shared includes/forms/shipping_method_form.php). A layout change moves
 * fields between cards or folds; it never adds, drops or renames a posted
 * name, or the save reads a different form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

/**
 * Every name="…" of the three files as written in the source, sorted and
 * without repeats. A name built in a loop keeps its PHP expression, so the
 * loop's variable is pinned with it.
 */
function pg_shipping_method_screen_field_names_drawn()
{
	$names = array();

	foreach (array('includes/forms/shipping_method_form.php', 'add_shipping_method.php', 'edit_shipping_method.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		preg_match_all('/\bname="([^"]*)"/', $source, $matches);
		$names = array_merge($names, $matches[1]);
	}

	$names = array_values(array_unique($names));
	sort($names);

	return $names;
}

/**
 * Every name the form posts, the loops expanded: the day boxes, the cut-off
 * times, the weight and item rates and the variable base rate bands.
 */
function pg_shipping_method_screen_field_names_expanded()
{
	$names = array();
	$days = pg_shipping_method_form_days();

	foreach (pg_shipping_method_screen_field_names_drawn() as $name) {
		if (strpos($name, "' . \$prefix . '_' . \$short . '") !== false) {
			foreach (array('handle', 'ship') as $prefix) {
				foreach (array_keys($days) as $short) {
					$names[] = $prefix . '_' . $short;
				}
			}
		} elseif (strpos($name, "' . \$field . '") !== false) {
			foreach ($days as $long) {
				$names[] = str_replace("' . \$field . '", 'available_on_' . $long, $name);
			}
		} elseif (strpos($name, "' . \$rate . '") !== false) {
			foreach (array('primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $rate) {
				$names[] = str_replace("' . \$rate . '", $rate, $name);
			}
		} elseif (strpos($name, "' . \$number . '") !== false) {
			for ($number = 2; $number <= 4; $number++) {
				$names[] = str_replace("' . \$number . '", (string) $number, $name);
			}
		} else {
			$names[] = $name;
		}
	}

	sort($names);

	return $names;
}

function test_shipping_method_screen_field_names_unchanged()
{
	$expected = array(
		"' . \$field . '",
		"' . \$field . '_cutoff_time",
		"' . \$number . '",
		"' . \$prefix . '_' . \$short . '",
		"' . \$rate . '",
		"' . \$rate . '_first_item_excluded",
		'adjust_transit',
		'allowed_zones[]',
		'base_rate',
		'base_transit_days',
		'carrier_title',
		'code',
		'description',
		'end_of_day',
		'end_time',
		'excluded_transit_dates',
		'form',
		'handle_days',
		'id',
		'label_link',
		'label_service_code',
		'name',
		'po_box',
		'protected',
		'realtime_rate',
		'rename_unsaid',
		'service',
		'start_time',
		'status',
		'stock_location_id',
		'street_address',
		'submit_create',
		'submit_delete',
		'submit_save',
		'transit_on_saturday',
		'transit_on_sunday',
		'variable_base_rate',
	);

	$drawn = array_map(function ($name) {
		// base_rate_' . $number . '… reads as one loop entry.
		return (strpos($name, "base_rate_' . \$number . '") === 0) ? "' . \$number . '" : $name;
	}, pg_shipping_method_screen_field_names_drawn());

	$drawn = array_values(array_unique($drawn));
	sort($drawn);
	sort($expected);

	pg_assert_same($expected, $drawn, 'the shipping method screens post the same names');
}

function test_shipping_method_screen_field_names_expanded()
{
	$names = pg_shipping_method_screen_field_names_expanded();

	pg_assert_same(71, count($names), 'every posted name, the loops expanded');

	foreach (array('handle_sun', 'ship_sat', 'available_on_sunday', 'available_on_sunday_cutoff_time', 'item_rate_first_item_excluded', 'base_rate_4_subtotal', 'base_rate_2') as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is posted');
	}
}

// The carrier's tax number is drawn by a shared field of its own.
function test_shipping_method_screen_carrier_number_field()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

	pg_assert_same(1, substr_count($source, "pg_carrier_number_field(\$value('carrier_vkn'))"), 'carrier_vkn is drawn once');
}
