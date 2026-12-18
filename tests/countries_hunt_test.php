<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a country is read outside the Countries screens: the
 * delivery estimate's extra days read one row even when two countries share
 * a code, and the site's order screens (View Order, Order Preview, Shipping
 * Method) name a ship-to and billing country through
 * pg_geo_country_label_site(), so a country deleted after the order still
 * shows its name from the stored code instead of an empty line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function countries_hunt_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_extra_delivery_days_read_one_row()
{
	$source = countries_hunt_test_source('shipping.php');

	// db() answers an array for two rows, and int + array is a TypeError.
	pg_assert_false(strpos($source, 'db("SELECT transit_adjustment_days') !== false, 'shipping.php no longer reads the extra days with db()');
	pg_assert_true(
		(bool) preg_match('/SELECT transit_adjustment_days FROM countries WHERE code = \? ORDER BY id LIMIT 1/', $source),
		'shipping.php reads the first country with the code, as checkout matches it'
	);
}

function test_order_screens_name_the_country_from_its_stored_code()
{
	foreach (array('get_view_order_screen_content.php', 'get_order_preview.php', 'get_shipping_method.php') as $file) {
		$source = countries_hunt_test_source($file);

		pg_assert_false(strpos($source, 'SELECT name FROM countries WHERE code') !== false, $file . ' does not look the country name up by code itself');
		pg_assert_false((bool) preg_match('/countries\.name AS (billing_)?country\b/', $source), $file . ' does not join the country name');
		pg_assert_false(strpos($source, 'LEFT JOIN countries ON') !== false, $file . ' does not join countries on the code');
		pg_assert_true(strpos($source, 'pg_geo_country_label_site(') !== false, $file . ' names the country through pg_geo_country_label_site()');
	}
}

function test_a_deleted_country_is_named_from_its_code()
{
	// No row for the code: the name comes from the code, never ''.
	$label = pg_geo_country_label_stored('DE', array());

	pg_assert_true($label !== '', 'a code the table no longer has is still named');
	pg_assert_same('XQ', pg_geo_country_label_stored('XQ', array()), 'a code nobody names stays the code');
	pg_assert_same('Germany (edited)', pg_geo_country_label_stored('de', array('DE' => 'Germany (edited)')), 'a stored, edited name is kept');
}
