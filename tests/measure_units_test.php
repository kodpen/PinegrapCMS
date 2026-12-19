<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edge cases of includes/fn/measure_units.php: the decimal reader with
 * blank, stray and signed input, the kilogram and centimetre conversion
 * and its four-place rounding, the screen figure of odd stored values, and
 * the list cells of a weight or size that is not set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Blank, letters only and separators alone read as zero; spaces, a
// currency-style grouping and a trailing separator are tolerated.
function test_measure_decimal_reader_edges()
{
	pg_assert_same(0.0, pg_pb_decimal_from_input('   '), 'spaces');
	pg_assert_same(0.0, pg_pb_decimal_from_input('abc'), 'letters');
	pg_assert_same(0.0, pg_pb_decimal_from_input('.'), 'a dot alone');
	pg_assert_same(0.0, pg_pb_decimal_from_input(','), 'a comma alone');
	pg_assert_same(0.0, pg_pb_decimal_from_input(null), 'null');
	pg_assert_same(5.0, pg_pb_decimal_from_input('5.'), 'a trailing dot');
	pg_assert_same(5.0, pg_pb_decimal_from_input('5,'), 'a trailing comma');
	pg_assert_same(1234.56, pg_pb_decimal_from_input(' 1 234,56 '), 'a space as the grouping');
	pg_assert_same(2.5, pg_pb_decimal_from_input('2,5 kg'), 'a unit typed after it');
	pg_assert_same(0.0001, pg_pb_decimal_from_input('0,0001'), 'four places kept');
	pg_assert_same(7.0, pg_pb_decimal_from_input(7), 'an integer');
}

// The reader keeps no sign: a weight or a size is never below zero, so a
// typed minus is dropped, as every other non-digit is.
function test_measure_decimal_reader_drops_a_sign()
{
	pg_assert_same(5.0, pg_pb_decimal_from_input('-5'), 'minus');
	pg_assert_same(0.5, pg_pb_decimal_from_input('-0,5'), 'minus half');
}

// Zero stays zero both ways; a non-scalar is zero; imperial is as typed.
function test_measure_conversion_zero_and_blank()
{
	pg_assert_same(0.0, pg_pb_measure_from_input('', 'weight', true), 'blank kg');
	pg_assert_same(0.0, pg_pb_measure_from_input('0', 'length', true), 'zero cm');
	pg_assert_same(0.0, pg_pb_measure_from_input(array('5'), 'weight', true), 'an array');
	pg_assert_same(0.0, pg_pb_measure_from_input(null, 'height', false), 'null');
	pg_assert_same(1.23456, pg_pb_measure_from_input('1,23456', 'width', false), 'imperial is not rounded');
	pg_assert_same('0', pg_pb_measure_for_screen('', 'weight', true), 'blank stored');
	pg_assert_same('0', pg_pb_measure_for_screen(null, 'length', true), 'null stored');
	pg_assert_same('', pg_pb_measure_for_screen('', 'weight', false), 'imperial blank as stored');
}

// Metric is rounded to four places of the column, half away from zero:
// 1 kg is 2.20462262 lb, stored 2.2046; 1 cm is 0.39370 in, stored 0.3937.
function test_measure_conversion_rounds_to_four_places()
{
	pg_assert_same(2.2046, pg_pb_measure_from_input('1', 'weight', true), '1 kg');
	pg_assert_same(0.3937, pg_pb_measure_from_input('1', 'length', true), '1 cm');
	pg_assert_same(0.0, pg_pb_measure_from_input('0,00002', 'weight', true), 'below half a place');
	pg_assert_same(0.0, pg_pb_measure_from_input('0,0001', 'length', true), '0.0000394 in rounds down');
	pg_assert_same(0.0001, pg_pb_measure_from_input('0,0002', 'length', true), '0.0000787 in rounds up');
	pg_assert_same(220462.2622, pg_pb_measure_from_input('100000', 'weight', true), 'a large figure keeps its places');
}

// Every figure typed to the screen's precision comes back as typed after a
// save through the four-place column.
function test_measure_round_trip_at_screen_precision()
{
	foreach (array('0,001', '0,11', '0,5', '1,25', '12,3456', '999,9999') as $typed) {
		$stored = number_format(pg_pb_measure_from_input($typed, 'weight', true), 4, '.', '');
		pg_assert_same(str_replace(',', '.', $typed), pg_pb_measure_for_screen($stored, 'weight', true), 'kg ' . $typed);
	}

	foreach (array('0,1', '2,54', '33,3', '120,125') as $typed) {
		$stored = number_format(pg_pb_measure_from_input($typed, 'height', true), 4, '.', '');
		pg_assert_same(str_replace(',', '.', $typed), pg_pb_measure_for_screen($stored, 'height', true), 'cm ' . $typed);
	}
}

// A stored negative (an import, an old row) is shown converted with its
// sign; one that rounds to nothing is a plain 0, never "-0".
function test_measure_screen_figure_of_a_negative()
{
	pg_assert_same('-2.54', pg_pb_measure_for_screen('-1.0000', 'length', true), 'negative inch');
	pg_assert_same('0', pg_pb_measure_for_screen('-0.0001', 'weight', true), 'no minus zero kg');
	pg_assert_same('0', pg_pb_measure_for_screen('-0.0001', 'width', true), 'no minus zero cm');
	pg_assert_same('10', pg_pb_measure_for_screen('3.9370', 'length', true), 'trailing zeros of a whole number');
}

// List cells: a weight or size not set (zero, blank, negative) is an empty
// cell; one size set draws all three, the missing ones as 0.
function test_measure_list_cells_when_not_set()
{
	pg_assert_same('', pg_measure_weight_text('', true), 'blank weight');
	pg_assert_same('', pg_measure_weight_text('-1', false), 'negative weight');
	pg_assert_same('', pg_measure_dimensions_text('', '', '', true), 'blank sizes');
	pg_assert_same('', pg_measure_dimensions_text('-1', '0', '-2', false), 'negative sizes');
	pg_assert_same('0 x 5.08 x 0 cm', pg_measure_dimensions_text('', '2', '', true), 'one metric size');
	pg_assert_same('0&Prime; x 2&Prime; x 0&Prime;', pg_measure_dimensions_text('', '2.0000', '', false), 'one inch size');
	pg_assert_same('1.5 ' . lang('lb'), pg_measure_weight_text('1.5000', false), 'trailing zeros of pounds');
}

// The unit beside a size box is the same for every dimension.
function test_measure_unit_label_for_every_size()
{
	foreach (array('length', 'width', 'height') as $field) {
		pg_assert_same('cm', pg_measure_unit_label($field, true), $field . ' metric');
		pg_assert_same(lang('in'), pg_measure_unit_label($field, false), $field . ' imperial');
	}
}
