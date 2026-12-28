<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product lists under the site's Units choice: the Weight and
 * Dim cells of the products list and the duplicate products list, and the
 * list's quick edit of those cells, shown and taken in kilograms and
 * centimetres on a metric site and stored in pounds and inches.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

if (!defined('PATH')) {
	define('PATH', '/');
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The list's Weight cell: kilograms on a metric site, pounds as stored
// otherwise, empty for none.
function test_site_units_list_weight_text()
{
	pg_assert_same('1.25 kg', pg_measure_weight_text('2.7558', true));
	pg_assert_same('2.7558 ' . lang('lb'), pg_measure_weight_text('2.7558', false));
	pg_assert_same('', pg_measure_weight_text('0.0000', true), 'none');
}

// The list's Dim cell: centimetres on a metric site, inches as stored
// otherwise, empty when no size is set.
function test_site_units_list_dimensions_text()
{
	pg_assert_same('30 x 20 x 10.5 cm', pg_measure_dimensions_text('11.8110', '7.8740', '4.1339', true));
	pg_assert_same('12&Prime; x 3&Prime; x 4.5&Prime;', pg_measure_dimensions_text('12.0000', '3.0000', '4.5000', false));
	pg_assert_same('', pg_measure_dimensions_text('0', '0', '0', true), 'none');
}

// The quick edit opens the stored figures in the site's units.
function test_site_units_quick_edit_opens_in_site_units()
{
	pg_assert_same('1.25', pg_pb_quick_edit_value('weight', array('weight' => '2.7558'), null, true));
	pg_assert_same('2.7558', pg_pb_quick_edit_value('weight', array('weight' => '2.7558'), null, false));
	pg_assert_same('30 x 20 x 10.5', pg_pb_quick_edit_value('dim', array('length' => '11.8110', 'width' => '7.8740', 'height' => '4.1339'), null, true));
}

// A figure typed on the list in kilograms or centimetres is stored in
// pounds and inches, either separator, and one the column cannot hold once
// converted is refused.
function test_site_units_quick_edit_saves_from_site_units()
{
	pg_assert_same(array('weight' => '2.7558'), pg_pb_quick_more_change('weight', '1,25', array(), null, true)['change']);
	pg_assert_same(array('weight' => '2.7558'), pg_pb_quick_more_change('weight', '1.25', array(), null, true)['change']);
	pg_assert_same(array('weight' => '1.2500'), pg_pb_quick_more_change('weight', '1,25', array(), null, false)['change'], 'pounds as typed');
	pg_assert_false(pg_pb_quick_more_change('weight', '50000000', array(), null, true)['ok'], '50,000,000 kg is past the column');
	pg_assert_same(array('length' => '11.8110', 'width' => '7.8740', 'height' => '4.1339'), pg_pb_quick_more_change('dim', '30 x 20 x 10,5', array(), null, true)['change']);
	pg_assert_same(array('length' => '12.0000', 'width' => '3.0000', 'height' => '4.5000'), pg_pb_quick_more_change('dim', '12 x 3 x 4.5', array(), null, false)['change'], 'inches as typed');
}

// Both lists draw the cells through the helpers.
function test_site_units_lists_use_the_helpers()
{
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
	$copy = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_product_list.php');

	foreach (array('product_list.php' => $list, 'duplicate_product_list.php' => $copy) as $name => $source) {
		pg_assert_true(strpos($source, 'pg_measure_weight_text(') !== false, $name . ' draws the weight through the helper');
		pg_assert_true(strpos($source, 'pg_measure_dimensions_text(') !== false, $name . ' draws the sizes through the helper');
		pg_assert_false(strpos($source, "&Prime; x '") !== false, $name . ' draws no inches of its own');
	}
}
