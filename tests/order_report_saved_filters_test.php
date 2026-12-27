<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the values of an Order Report's saved filters
 * (includes/fn/order_report_saved_filters.php): each is shown to a person as
 * the person may see it, and a save keeps the one that was not changed.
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

	pg_assert_same('4111111111111111', pg_order_report_filter_value_kept($saved, '7', 'card_number', $shown), 'unchanged');
	pg_assert_same('5500000000001111', pg_order_report_filter_value_kept($saved, '8', 'card_number', $shown), 'two shown the same are told apart');
	pg_assert_same('4111111111111111', pg_order_report_filter_value_kept($saved, '70', 'card_number', $shown), 'saved again by somebody else meanwhile');
	pg_assert_same('4242', pg_order_report_filter_value_kept($saved, '7', 'card_number', '4242'), 'a new value');
	pg_assert_same('', pg_order_report_filter_value_kept($saved, '7', 'card_number', ''), 'emptied');
	pg_assert_same('************2222', pg_order_report_filter_value_kept($saved, '7', 'card_number', '************2222'), 'other digits');
	pg_assert_same($shown, pg_order_report_filter_value_kept($saved, '', 'card_number', $shown), 'a row that names none');
	pg_assert_same($shown, pg_order_report_filter_value_kept($saved, '7', 'billing_city', $shown), 'another field');
	pg_assert_same($shown, pg_order_report_filter_value_kept(array(), '7', 'card_number', $shown), 'another report');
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
	$deleted = strrpos($source, 'DELETE FROM order_report_filters');
	pg_assert_true(($read !== false) && ($read < $deleted), 'the saved ones are read before they are replaced');
}
