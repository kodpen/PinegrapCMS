<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the values of an Order Report's saved filters
 * (includes/fn/order_report_saved_filters.php): each is shown to a person as
 * the person may see it, a save keeps the one that was not changed and the
 * last four digits of a card number, and those are what the report compares.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/order_report_saved_filters.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report_saved_filters.php');
}

function order_report_saved_filters_viewer()
{
	return array('role' => 3, 'view_card_data' => 0);
}

function test_order_report_saved_filters_value_as_the_person_may_see_it()
{
	$viewer = order_report_saved_filters_viewer();

	foreach (array('4111111111111111' => '************1111', '*4111111111111111' => '*************1111', '************1111' => '************1111', '1111' => '1111', '11' => '11', '' => '') as $value => $shown) {
		pg_assert_same($shown, pg_order_report_filter_value_shown('card_number', $value, $viewer), 'as the order shows it: ' . $value);
		pg_assert_same($shown, pg_order_report_filter_value_shown('card_number', $value, null), 'nobody given: ' . $value);
		pg_assert_same((string) $value, pg_order_report_filter_value_shown('card_number', $value, array('role' => 3, 'view_card_data' => 1)), 'with the right: ' . $value);
		pg_assert_same((string) $value, pg_order_report_filter_value_shown('card_number', $value, array('role' => 2, 'view_card_data' => 0)), 'a manager: ' . $value);
	}

	pg_assert_same('4111111111111111', pg_order_report_filter_value_shown('order_number', '4111111111111111', $viewer), 'another field');
}

function test_order_report_saved_filters_rows_name_the_saved_one()
{
	$viewer = order_report_saved_filters_viewer();
	$filters = array();

	foreach (array('is equal to', 'contains', 'is greater than') as $index => $operator) {
		$filters[] = pg_order_report_filter_shown(array('field' => 'card_number', 'operator' => $operator, 'value' => '411111111111111' . $index), 50 + $index, $viewer);
		pg_assert_same('************111' . $index, $filters[$index]['value'], $operator);
		pg_assert_same($operator, $filters[$index]['operator'], 'the operator stays');
	}

	array_splice($filters, 1, 0, array(pg_order_report_filter_shown(array('field' => 'billing_city', 'operator' => 'contains', 'value' => 'Bursa'), 60, $viewer)));

	pg_assert_same(
		'<input type="hidden" name="filter_1_kept" value="50"><input type="hidden" name="filter_3_kept" value="51"><input type="hidden" name="filter_4_kept" value="52">',
		pg_order_report_filters_kept_html($filters),
		'the rows are numbered from 1; a value shown as it is saved names none'
	);
}

function test_order_report_saved_filters_save_keeps_or_replaces()
{
	$saved = array(
		array('id' => '7', 'field' => 'card_number', 'value' => '4111111111111111'),
		array('id' => '8', 'field' => 'card_number', 'value' => '5500000000001111'),
		array('id' => '9', 'field' => 'billing_city', 'value' => 'Bursa'),
	);
	$shown = '************1111';

	pg_assert_same('1111', pg_order_report_filter_value_kept($saved, '7', 'card_number', $shown), 'unchanged');
	pg_assert_same('1111', pg_order_report_filter_value_kept($saved, '70', 'card_number', $shown), 'saved again by somebody else meanwhile');
	pg_assert_same('4242', pg_order_report_filter_value_kept($saved, '7', 'card_number', '4242'), 'a new value');
	pg_assert_same('', pg_order_report_filter_value_kept($saved, '7', 'card_number', ''), 'emptied');
	pg_assert_same('************2222', pg_order_report_filter_value_kept($saved, '7', 'card_number', '************2222'), 'other digits');
	pg_assert_same($shown, pg_order_report_filter_value_kept($saved, '', 'card_number', $shown), 'a row that names none');
	pg_assert_same($shown, pg_order_report_filter_value_kept($saved, '7', 'billing_city', $shown), 'another field');
	pg_assert_same($shown, pg_order_report_filter_value_kept(array(), '7', 'card_number', $shown), 'another report');
}

// Whatever is typed, a save writes four digits at most and only the last ones.
function test_order_report_saved_filters_save_writes_four_digits_at_most()
{
	$cut = array(
		'4111111111111234' => '1234', '4111 1111 1111 1234' => '1234', '4111-1111-1111-1234' => '1234',
		'card 4111x1111y1111z1234 end' => '1234', '*4111111111111234' => '1234', '12345' => '2345',
		'pgenc2:A1b2C3d4E5f6' => '3456', "4111\t1111\n11111234" => '1234', '４１１１１１１１１１１１１２３４' => '１２３４',
		"4111111111111234\xff" => '1234', "４１１１１１\xff" => '', '&#52;&#49;&#49;' => '4949',
	);

	foreach ($cut as $typed => $kept) {
		pg_assert_same($kept, pg_order_report_filter_value_kept(array(), '', 'card_number', (string) $typed), 'cut: ' . $typed);
	}

	foreach (array('1234', '12', '', '12-34', '************1234', 'abc', ' 12 34 ') as $typed) {
		pg_assert_same($typed, pg_order_report_filter_value_kept(array(), '', 'card_number', $typed), 'as typed: ' . $typed);
	}

	pg_assert_same('1234', pg_order_report_filter_value_kept(array(), '', 'card_number', str_repeat('4111 ', 100000) . '1234'), 'very long');
	pg_assert_same('1234', pg_order_report_filter_value_kept(array(), '', 'card_number', 4111111111111234), 'a number');
	pg_assert_same('', pg_order_report_filter_value_kept(array(), '', 'card_number', array('4111111111111234')), 'an array');
	pg_assert_same('', pg_order_report_filter_value_kept(array(), array('7'), 'card_number', array(array('4111111111111234'))), 'an array in an array');
	pg_assert_same('4111111111111234', pg_order_report_filter_value_kept(array(), '', 'order_number', '4111111111111234'), 'another field');
}

// A value kept as typed is drawn as typed, so the report compares it whole.
function test_order_report_saved_filters_four_digits_are_shown_as_typed()
{
	pg_assert_same('12 34', pg_order_report_filter_value_shown('card_number', '12 34', order_report_saved_filters_viewer()));
	pg_assert_same('12-34', pg_order_report_filter_value_shown('card_number', '12-34', null));
}

// Four operators read the last four digits of both sides, for everybody; the
// size comparisons keep the column and the value they were given.
function test_order_report_saved_filters_compare_the_last_four()
{
	foreach (array('contains', 'does not contain', 'is equal to', 'is not equal to') as $operator) {
		foreach (array('4111111111111234', '************1234', '1234', '12-34') as $value) {
			list($column, $compared) = pg_order_report_card_number_operands('orders.card_number', $operator, $value);
			pg_assert_same('RIGHT(' . pg_order_card_number_sql(null) . ', 4)', $column, $operator);
			pg_assert_same('1234', $compared, $operator . ': ' . $value);
		}
	}

	pg_assert_same('', pg_order_report_card_number_operands('orders.card_number', 'is equal to', '')[1], 'no value');
	pg_assert_same('abc', pg_order_report_card_number_operands('orders.card_number', 'contains', 'abc')[1], 'no digit');

	foreach (array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to') as $operator) {
		pg_assert_true(pg_order_report_size_operator($operator), $operator);
		pg_assert_same(array('orders.card_number', '4111111111111234'), pg_order_report_card_number_operands('orders.card_number', $operator, '4111111111111234'), $operator);
	}

	pg_assert_true(pg_order_report_size_operator(' IS LESS THAN '), 'as the column takes it');
	pg_assert_false(pg_order_report_size_operator('contains'));
	pg_assert_false(pg_order_report_size_operator(array('is less than')), 'an array');
}

function test_order_report_saved_filters_screen_offers_no_size_comparison()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("'value' => 'card_number', 'no_sizes' => true, 'help' => lang('Only the last four digits are kept and compared.'))", $source, 'the field');
	pg_assert_contains("=== 'card_number') && pg_order_report_size_operator(", $source, 'the save refuses one');
	pg_assert_contains('list($operand_1, $operand_2) = pg_order_report_card_number_operands($operand_1, $filter[\'operator\'], $operand_2);', $source, 'the comparison');
	pg_assert_contains("update_filter_rules(filter_number, properties['operator']);", $script, 'a drawn row');
	pg_assert_contains("; update_filter_rules(' + filter_number + ')\">", $script, 'another field chosen');
}

function test_order_report_saved_filters_screen_uses_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains('$filters[] = pg_order_report_filter_shown(array(', $source, 'the filters read from the database');
	pg_assert_contains("), \$row['id'], \$user);", $source, 'for the signed-in person');
	pg_assert_contains('pg_order_report_filters_kept_html($filters)', $source, 'the form names the saved ones');
	pg_assert_contains("'kept' => (int) \$liveform->get_field_value('filter_' . \$i . '_kept'),", $source, 'also after a save that came back');
	pg_assert_contains('$filter_value = pg_order_report_filter_value_kept(', $source, 'the save');

	$read = strpos($source, '$saved_filters = db_items(');
	$deleted = strpos($source, "pg_list_rows_replace('order_report_filters'");
	pg_assert_true(($read !== false) && ($read < $deleted), 'the saved ones are read before they are replaced');
}
