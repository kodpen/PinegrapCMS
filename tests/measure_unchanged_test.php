<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a weight or size nobody changed on a shop that shows kilograms
 * and centimetres: the stored pounds and inches stay to the last place on
 * the product screen, in the lists' quick edits and on the container screen,
 * and a changed figure comes back as typed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/container_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/container_list_edit.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Stored figures from the smallest to 99,999, whole and odd.
 *
 * @return array decimal(12,4) texts
 */
function measure_unchanged_grid()
{
	$grid = array('0.0000', '0.0001', '0.0002', '0.0003', '0.0011', '0.1234', '0.9999', '45.0000', '45.0001', '99999.0000', '98765.4321');

	for ($step = 1; $step <= 400; $step++) {
		$grid[] = number_format($step, 4, '.', '');
		$grid[] = number_format($step * 0.0007, 4, '.', '');
		$grid[] = number_format($step * 247.1313, 4, '.', '');
	}

	return $grid;
}

/** The post of a screen opened with $stored in every measure box. */
function measure_unchanged_post($stored, $metric, $mark = '.')
{
	$post = array('measures_metric_was' => $metric ? '1' : '0');

	foreach (array('weight', 'length', 'width', 'height') as $field) {
		$post[$field] = str_replace('.', $mark, pg_pb_measure_for_screen($stored, $field, $metric));
		$post[$field . '_was'] = $stored;
	}

	return $post;
}

/** What a save of $post writes: column => value, after the unchanged ones are left out. */
function measure_unchanged_saved($post, $metric)
{
	$row = array('name' => 'case');

	foreach (array('weight', 'length', 'width', 'height') as $field) {
		$row[$field] = pg_pb_measure_from_input($post[$field], $field, $metric);
	}

	return pg_pb_drop_unchanged_columns($row, $post);
}

/** Stands in for the liveform: the values of the posted boxes. */
class measure_unchanged_form
{
	public $values;

	public function __construct($values)
	{
		$this->values = $values;
	}

	public function get_field_value($field)
	{
		return isset($this->values[$field]) ? $this->values[$field] : '';
	}
}

function test_measure_unchanged_boxes_are_not_written()
{
	$wrong = array();

	// The point, a German shop's comma, and pounds and inches as stored;
	// each saved under either Units choice.
	foreach (measure_unchanged_grid() as $stored) {
		foreach (array(array(true, '.'), array(true, ','), array(false, '.'), array(false, ',')) as $opened) {
			foreach (array(true, false) as $saved_metric) {
				$row = measure_unchanged_saved(measure_unchanged_post($stored, $opened[0], $opened[1]), $saved_metric);

				if ($row !== array('name' => 'case')) {
					$wrong[] = $stored . ' ' . json_encode($opened) . json_encode($saved_metric);
				}
			}
		}
	}

	pg_assert_same(array(), array_slice($wrong, 0, 5), 'no unchanged box is written');
}

function test_measure_typed_figures_are_written_and_come_back()
{
	foreach (array(',', '.') as $mark) {
		foreach (array('0.0001', '1.25', '20.4118', '20.4116', '1234.5678') as $typed) {
			$post = measure_unchanged_post('45.0000', true);
			$post['weight'] = str_replace('.', $mark, $typed);
			$row = measure_unchanged_saved($post, true);

			pg_assert_same(array('name', 'weight'), array_keys($row), 'only the typed weight is written: ' . $post['weight']);
			pg_assert_same($typed, pg_pb_measure_for_screen(number_format($row['weight'], 4, '.', ''), 'weight', true), 'as typed: ' . $post['weight']);
		}
	}

	$post = measure_unchanged_post('45.0000', true);
	$post['height'] = '33,3';
	$row = measure_unchanged_saved($post, true);
	pg_assert_same(array('name', 'height'), array_keys($row), 'only the typed height');
	pg_assert_same('33.3', pg_pb_measure_for_screen(number_format($row['height'], 4, '.', ''), 'height', true));

	// 45 kg typed over 45.0000 lb: the stored figure's digits are a change.
	$post = measure_unchanged_post('45.0000', true);
	$post['weight'] = '45';
	pg_assert_same(99.208, measure_unchanged_saved($post, true)['weight'], '45 kg');

	// An emptied box takes the figure off, a tiny one shown as 0 too.
	foreach (array('45.0000', '0.0001') as $stored) {
		$post = measure_unchanged_post($stored, true);
		$post['weight'] = '';
		pg_assert_same(0.0, measure_unchanged_saved($post, true)['weight'], 'emptied over ' . $stored);
	}
}

function test_measure_without_the_opened_figure_is_written()
{
	$typed = array('weight' => '20.4117');

	pg_assert_false(pg_measure_posted_unchanged($typed, 'weight'), 'a page opened before the fields existed');
	pg_assert_false(pg_measure_posted_unchanged($typed + array('weight_was' => '45.0000'), 'weight'), 'no units');
	pg_assert_false(pg_measure_posted_unchanged($typed + array('weight_was' => array('45.0000'), 'measures_metric_was' => '1'), 'weight'), 'a list');
	pg_assert_false(pg_measure_posted_unchanged($typed + array('weight_was' => '', 'measures_metric_was' => '1'), 'weight'), 'blank');
	pg_assert_false(pg_measure_posted_unchanged(array('weight_was' => '0.0000', 'measures_metric_was' => '1'), 'weight'), 'no box');
}

function test_measure_typed_under_the_old_units_is_told()
{
	foreach (array(true, false) as $opened) {
		$post = measure_unchanged_post('45.0000', $opened);
		pg_assert_false(pg_measure_units_changed($post, $opened), 'the same units');
		pg_assert_false(pg_measure_units_changed($post, !$opened), 'changed units, no box changed');

		$post['width'] = '12,5';
		pg_assert_false(pg_measure_units_changed($post, $opened), 'the same units, a typed width');
		pg_assert_true(pg_measure_units_changed($post, !$opened), 'changed units, a typed width');

		$post['width'] = '';
		pg_assert_true(pg_measure_units_changed($post, !$opened), 'changed units, an emptied box');
	}

	// A new record's boxes open with zero or blank.
	$new = array('measures_metric_was' => '1', 'weight' => '0', 'length' => '', 'width' => '0', 'height' => '0');
	pg_assert_false(pg_measure_units_changed($new, false), 'a new record, nothing typed');
	pg_assert_true(pg_measure_units_changed(array('weight' => '2,5') + $new, false), 'a new record, a typed weight');

	pg_assert_false(pg_measure_units_changed(array('weight' => '20'), false), 'a page opened before the field existed');
	pg_assert_false(pg_measure_units_changed(array('weight' => '20', 'measures_metric_was' => array('1')), false), 'a list');
	pg_assert_false(pg_measure_units_changed(array('measures_metric_was' => '1'), false), 'the shipping boxes not drawn');

	$check = pg_test_function_source('pg_pb_validate_product_post');
	pg_assert_true(strpos($check, 'pg_measure_units_changed($_POST, pg_site_metric_units())') !== false, 'both product screens ask');
	pg_assert_true(strpos(pg_test_function_source('pg_container_form_validate'), 'pg_measure_units_changed(') !== false, 'both container screens ask');
}

function test_measure_product_screen_posts_what_the_boxes_opened_with()
{
	$source = pg_test_function_source('pg_pb_render_product_screen');

	foreach (array('weight', 'length', 'width', 'height') as $field) {
		pg_assert_true(strpos($source, 'name="' . $field . '_was" value="\' . h($v(\'' . $field . '\', \'0\'))') !== false, $field . '_was');
	}

	pg_assert_true(strpos($source, 'name="measures_metric_was"') !== false, 'the units shown');
}

function test_measure_quick_edit_keeps_the_unchanged_parts()
{
	$current = array('weight' => '45.0000', 'length' => '45.0000', 'width' => '7.7777', 'height' => '0.0001');
	$wrong = array();

	foreach (measure_unchanged_grid() as $stored) {
		$row = array('weight' => $stored, 'length' => $stored, 'width' => $stored, 'height' => $stored);

		foreach (array('.', ',') as $mark) {
			$weight = str_replace('.', $mark, pg_pb_measure_for_screen($stored, 'weight', true));
			$dim = str_replace('.', $mark, implode(' x ', array_fill(0, 3, pg_pb_measure_for_screen($stored, 'length', true))));
			$other = str_replace(array('.', ','), ($mark === '.') ? ',' : '.', $weight);

			if ((pg_pb_quick_more_change('weight', $other, $row, null, true, $weight)['change'] !== array('weight' => $stored))
				|| (pg_pb_quick_more_change('dim', $dim, $row, null, true, $dim)['change'] !== array('length' => $stored, 'width' => $stored, 'height' => $stored))) {
				$wrong[] = $stored . $mark;
			}
		}
	}

	pg_assert_same(array(), array_slice($wrong, 0, 5), 'the grid stays');

	pg_assert_same(
		array('length' => '11.8110', 'width' => '7.7777', 'height' => '0.0001'),
		pg_pb_quick_more_change('dim', '30 x 19,755 x 0', $current, null, true, '114.3 x 19.755 x 0')['change'],
		'a new length leaves the width and height');

	// The width was changed elsewhere while the cell was open.
	pg_assert_same(
		array('length' => '11.8110', 'width' => '9.0000', 'height' => '0.0001'),
		pg_pb_quick_more_change('dim', '30 x 19.755 x 0', array('width' => '9.0000') + $current, null, true, '114.3 x 19.755 x 0')['change'],
		'what is stored now');

	pg_assert_same(
		array('length' => '0.0000', 'width' => '0.0000', 'height' => '0.0000'),
		pg_pb_quick_more_change('dim', '', $current, null, true, '114.3 x 19.755 x 0')['change'],
		'an emptied cell takes the three off');
	pg_assert_same(
		array('length' => '11.8110', 'width' => '7.8740', 'height' => '4.1339'),
		pg_pb_quick_more_change('dim', '30 x 20 x 10,5', array('length' => '0.0000', 'width' => '0.0000', 'height' => '0.0000'), null, true, '')['change'],
		'sizes typed into an empty cell');
	pg_assert_same(array('weight' => '45.0001'), pg_pb_quick_more_change('weight', '20.4117', $current, null, true)['change'], 'no opened value: typed');
	pg_assert_same(array('weight' => '45.0001'), pg_pb_quick_more_change('weight', '20.4117', $current, null, true, '')['change'], 'a blank opened value: typed');
	pg_assert_same(
		array('length' => '45.0000', 'width' => '7.7776', 'height' => '0.0000'),
		pg_pb_quick_more_change('dim', '114.3 x 19.755 x 0', $current, null, true, '')['change'],
		'a blank opened Dim: typed');

	pg_assert_true(preg_match('/pg_pb_quick_more_change\(\$field, \$value, \$current, \$more, null, \$was\)/', pg_test_function_source('pg_pb_quick_update')) === 1, 'the write passes the opened value');
}

function test_measure_container_screen_keeps_the_unchanged_figures()
{
	$wrong = array();

	foreach (measure_unchanged_grid() as $stored) {
		foreach (array('.', ',') as $mark) {
			$post = measure_unchanged_post($stored, true, $mark);

			// The container screen leaves a zero weight blank.
			if ((float) $stored == 0) {
				$post['weight'] = '';
			}

			if (pg_container_form_figures(new measure_unchanged_form($post), true) !== array()) {
				$wrong[] = $stored . $mark;
			}
		}
	}

	pg_assert_same(array(), array_slice($wrong, 0, 5), 'no unchanged figure is written');

	$post = measure_unchanged_post('45.0000', true, ',');
	$post['length'] = '33,3';
	pg_assert_same(array('length' => '13.1102'), pg_container_form_figures(new measure_unchanged_form($post), true), 'only the typed length');

	pg_assert_same(
		array('length' => '1.0000', 'width' => '2.0000', 'height' => '3.0000', 'weight' => '0.0000'),
		pg_container_form_figures(new measure_unchanged_form(array('length' => '1', 'width' => '2', 'height' => '3', 'weight' => '0')), false),
		'without the opened figures all are written');
}
