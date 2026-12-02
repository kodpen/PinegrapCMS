<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product screen's weight, dimension and commission rate
 * limit fields (product_builder.php): how a typed value with either decimal
 * separator reaches the columns, how much of a metric figure survives the
 * conversion to pounds and inches, and how the screen names its units.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The rich text is stored with {path} for the site's path; without a request
// the path is the root, as elsewhere in the tests.
if (!defined('PATH')) {
	define('PATH', '/');
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function product_screen_units_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
}

/**
 * Runs pg_pb_common_from_post() over the given post and gives the post back
 * as it was.
 */
function product_screen_units_test_common($post)
{
	$kept = $_POST;
	$_POST = $post;

	$common = pg_pb_common_from_post(false);

	$_POST = $kept;

	return $common;
}

// A rate typed with a comma or a dot is the same figure, stored as the
// decimal(5,2) column holds it; blank is 0.00, no limit.
function test_commission_rate_limit_reads_either_separator()
{
	pg_assert_same('7.50', pg_pb_commission_rate_from_input('7,5'));
	pg_assert_same('7.50', pg_pb_commission_rate_from_input('7.5'));
	pg_assert_same('12.50', pg_pb_commission_rate_from_input('12.50'));
	pg_assert_same('15.00', pg_pb_commission_rate_from_input(' 15 '), 'a whole number');
	pg_assert_same('0.00', pg_pb_commission_rate_from_input(''), 'blank');
	pg_assert_same('0.00', pg_pb_commission_rate_from_input('0'));
	pg_assert_same('0.00', pg_pb_commission_rate_from_input(null));
	pg_assert_same('7.56', pg_pb_commission_rate_from_input('7,555'), 'rounded to the column');
}

// What decimal(5,2) unsigned cannot hold is cut to its top.
function test_commission_rate_limit_held_by_the_column()
{
	pg_assert_same('999.99', pg_pb_commission_rate_from_input('1000'));
	pg_assert_same('999.99', pg_pb_commission_rate_from_input('999,995'), 'rounding past the top');
	pg_assert_same('999.99', pg_pb_commission_rate_from_input('999.99'));
	pg_assert_same('0.00', pg_pb_commission_rate_from_input('abc'), 'no digits');
}

// The post reader stores the rate through that reader, not the raw text.
function test_commission_rate_limit_posted_through_the_reader()
{
	$source = pg_test_function_source('pg_pb_common_from_post');

	pg_assert_true(strpos($source, "pg_pb_commission_rate_from_input(\$post('commission_rate_limit'))") !== false, 'the rate is read');
	pg_assert_false(strpos($source, "\$post('commission_rate_limit');") !== false, 'the raw text is not stored');
}

// The site's Units choice: false (pounds and inches) while the column is
// missing, which is the case without a database.
function test_site_metric_units_reader_without_the_column()
{
	pg_assert_same(false, pg_site_metric_units());

	$source = pg_test_function_source('pg_site_metric_units');
	pg_assert_contains("pg_schema_has('config', 'ecommerce_metric_units')", $source, 'probed by exact name');
}

// Typed kilograms and centimetres are stored as pounds and inches with the
// four places the decimal(12,4) columns hold, whichever separator was used.
function test_metric_figures_stored_as_pounds_and_inches()
{
	foreach (array('0,125', '0.125') as $typed) {
		pg_assert_same(0.2756, pg_pb_measure_from_input($typed, 'weight', true), 'kg to lb: ' . $typed);
		pg_assert_same(0.0492, pg_pb_measure_from_input($typed, 'length', true), 'cm to in: ' . $typed);
		pg_assert_same(0.125, pg_pb_measure_from_input($typed, 'width', false), 'imperial as typed: ' . $typed);
	}
}

// A stored figure is shown in the site's units, to four places, with no
// trailing zeros; in pounds and inches it is shown as stored.
function test_stored_figures_shown_in_the_site_units()
{
	pg_assert_same('0.125', pg_pb_measure_for_screen('0.2756', 'weight', true), 'lb to kg');
	pg_assert_same('0.125', pg_pb_measure_for_screen('0.0492', 'height', true), 'in to cm');
	pg_assert_same('2.54', pg_pb_measure_for_screen('1.0000', 'length', true));
	pg_assert_same('0', pg_pb_measure_for_screen('0.0000', 'weight', true), 'zero');
	pg_assert_same('0.2756', pg_pb_measure_for_screen('0.2756', 'weight', false), 'imperial as stored');
}

// What is typed in kilograms comes back as typed on the next open.
function test_metric_round_trip_returns_the_typed_figure()
{
	foreach (array('0.11', '0.125', '2.5', '12.3456', '1000') as $typed) {
		$stored = pg_pb_measure_from_input($typed, 'weight', true);
		pg_assert_same($typed, pg_pb_measure_for_screen(number_format($stored, 4, '.', ''), 'weight', true), 'weight ' . $typed);
	}

	foreach (array('0.125', '2.5', '10', '33.3') as $typed) {
		$stored = pg_pb_measure_from_input($typed, 'length', true);
		pg_assert_same($typed, pg_pb_measure_for_screen(number_format($stored, 4, '.', ''), 'length', true), 'length ' . $typed);
	}
}

// The save converts by the site's choice: a metric site's figures become
// pounds and inches, and a posted convert_to_metric_system is ignored both
// ways.
function test_save_converts_by_the_setting_not_a_posted_flag()
{
	$_POST_kept = $_POST;

	$_POST = array('convert_to_metric_system' => '1', 'weight' => '0,11', 'length' => '2,5', 'width' => '10', 'height' => '');
	$common = pg_pb_common_from_post(false);
	pg_assert_same(0.11, $common['weight'], 'a pounds site stores the figure as typed despite the flag');
	pg_assert_same(2.5, $common['length']);

	$_POST = array('weight' => '0,11', 'length' => '2,5', 'width' => '10', 'height' => '');
	$common = pg_pb_common_from_post(true);
	pg_assert_same(0.2425, $common['weight'], 'kg to lb without any flag');
	pg_assert_same(0.9843, $common['length'], 'cm to in');
	pg_assert_same(3.937, $common['width']);
	pg_assert_same(0.0, $common['height'], 'blank');

	$_POST = $_POST_kept;

	pg_assert_false(strpos(product_screen_units_test_source(), 'convert_to_metric_system') !== false, 'the switch and its flag are gone');
}

// The size check reads the figure in the site's units too: 50,000,000 kg is
// past what the pounds column holds, 50,000,000 lb is not.
function test_size_check_follows_the_setting()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('weight' => '50000000', 'convert_to_metric_system' => '1'), ',', false), 'pounds, flag ignored');
	pg_assert_true(pg_pb_number_fields_problem(array('weight' => '50000000'), ',', true) !== '', 'kilograms');
}

// Without the site's choice the typed figure is the stored one, whichever
// separator was used.
function test_imperial_dimensions_stored_as_typed()
{
	$common = product_screen_units_test_common(array(
		'weight' => '0,2500',
		'length' => '12.5',
		'width'  => '0',
		'height' => '1',
	));

	pg_assert_same(0.25, $common['weight']);
	pg_assert_same(12.5, $common['length']);
	pg_assert_same(0.0, $common['width']);
	pg_assert_same(1.0, $common['height']);
}

// The unit labels beside the fields go through lang(), and the commission
// rate limit box takes a decimal of the column's width.
function test_product_screen_units_and_rate_box()
{
	$source = product_screen_units_test_source();

	pg_assert_contains("\$unit_weight = pg_measure_unit_label('weight', \$metric_units);", $source, 'weight unit');
	pg_assert_contains("\$unit_size = pg_measure_unit_label('length', \$metric_units);", $source, 'size unit');
	pg_assert_true(strpos($source, "for=\"weight\">' . \$unit_weight . '</label>") !== false, 'weight label');
	foreach (array('length', 'width', 'height') as $field) {
		pg_assert_true(strpos($source, "for=\"" . $field . "\">' . \$unit_size . '</label>") !== false, $field . ' label');
	}
	pg_assert_false(strpos($source, '>lbs</label>') !== false, 'no literal lbs');
	pg_assert_false(strpos($source, '>inc</label>') !== false, 'no literal inc');

	pg_assert_true(preg_match('/<input[^>]*name="commission_rate_limit"[^>]*>/', $source, $box) === 1, 'the rate box');
	pg_assert_true(strpos($box[0], 'inputmode="decimal"') !== false, 'a decimal keyboard');
	pg_assert_true(strpos($box[0], 'maxlength="6"') !== false, 'as wide as 999.99');
	pg_assert_false(strpos($box[0], 'maxlength="3"') !== false);
}

// A required field's label carries no hand-written asterisk: the panel
// script adds the one marker for every required control.
function test_product_screen_labels_carry_no_hand_written_asterisk()
{
	$source = product_screen_units_test_source();

	pg_assert_false(strpos($source, ">*' . lang(") !== false, 'no label starts with *');
	pg_assert_true(strpos($source, "for=\"name\" class=\"form-label\">' . lang('Product ID / SKU') . '</label>") !== false, 'the SKU label');
}

// The unit beside a weight or size box (pg_measure_unit_label(), shared by
// the product screen and the shipping containers).
function test_measure_unit_label_follows_the_units()
{
	pg_assert_same('kg', pg_measure_unit_label('weight', true));
	pg_assert_same('cm', pg_measure_unit_label('height', true));
	pg_assert_same(lang('lbs'), pg_measure_unit_label('weight', false));
	pg_assert_same(lang('in'), pg_measure_unit_label('length', false));
}
