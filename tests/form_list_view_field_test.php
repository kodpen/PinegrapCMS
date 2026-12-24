<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the check of an order-by or filter field picked on the form list
 * view screen (pg_form_list_view_field_allowed(), includes/fn/forms.php):
 * only a value the view's columns can store is saved.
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

function test_form_list_view_field_accepts_every_standard_field()
{
	foreach (pg_form_list_view_fields() as $field) {
		pg_assert_true(pg_form_list_view_field_allowed($field['value'], array()), $field['value']);
	}

	pg_assert_true(pg_form_list_view_field_allowed('address_name', array()));
}

function test_form_list_view_field_accepts_none_and_the_form_fields()
{
	pg_assert_true(pg_form_list_view_field_allowed('', array()));
	pg_assert_true(pg_form_list_view_field_allowed('12', array(12, 15)));
	pg_assert_true(pg_form_list_view_field_allowed(15, array('12', '15')));
}

function test_form_list_view_field_refuses_values_outside_the_list()
{
	pg_assert_false(pg_form_list_view_field_allowed('no_such_field', array()));
	pg_assert_false(pg_form_list_view_field_allowed('13', array(12, 15)));
	pg_assert_false(pg_form_list_view_field_allowed('12.0', array(12)));
	pg_assert_false(pg_form_list_view_field_allowed(array('reference_code'), array()));
	pg_assert_false(pg_form_list_view_field_allowed(null, array()));
}

function test_form_list_view_field_takes_random_only_where_allowed()
{
	pg_assert_true(pg_form_list_view_field_allowed('random', array(), true));
	pg_assert_false(pg_form_list_view_field_allowed('random', array()));
}

// The list holds what the columns held as ENUMs, and every word of it is a
// standard field with a column to read.
function test_form_list_view_field_values_are_standard_fields()
{
	$names = array();

	foreach (get_standard_fields_for_view() as $field) {
		pg_assert_true($field['sql_name'] !== '', $field['value']);
		$names[] = $field['value'];
	}

	$values = pg_form_list_view_field_values();

	pg_assert_same(18, count($values));
	pg_assert_same(array(), array_diff($values, $names), 'a word without a column would sort by nothing');
	pg_assert_same(array(), array_diff($names, $values, array('order_number', 'paid')), 'only the two of a paid form are left out');
	pg_assert_same($values, array_values(array_intersect($values, array_map(function ($field) { return $field['value']; }, pg_form_list_view_fields()))), 'the screen offers every one');
	pg_assert_same(array_merge($values, array('random')), pg_form_list_view_field_values(true));

	foreach ($values as $value) {
		pg_assert_true(strlen($value) <= 40, $value . ' fits the column');
	}
}

function test_form_list_view_field_refuses_the_fields_of_a_paid_form()
{
	pg_assert_false(pg_form_list_view_field_allowed('order_number', array()));
	pg_assert_false(pg_form_list_view_field_allowed('paid', array()));
}

function test_form_list_view_order_field_takes_only_the_list()
{
	pg_assert_same('submitter', pg_form_list_view_order_field('submitter'));
	pg_assert_same('random', pg_form_list_view_order_field('random', true));
	pg_assert_same('', pg_form_list_view_order_field('random'), 'only the first level');

	foreach (array('', null, '12', 12, '1e3', 'paid', 'SUBMITTER', 'forms.id', 'submitter DESC, (SELECT 1)', array('submitter')) as $value) {
		pg_assert_same('', pg_form_list_view_order_field($value), json_encode($value));
	}
}

// A stored word outside the list never reaches the SQL: the list page reads
// its orders through the list, and a filter on one closes the list.
function test_form_list_view_stored_words_are_read_through_the_list()
{
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');

	pg_assert_contains("\$order_by_1_standard_field = pg_form_list_view_order_field(\$properties['order_by_1_standard_field'], true);", $list);
	pg_assert_contains("\$order_by_2_standard_field = pg_form_list_view_order_field(\$properties['order_by_2_standard_field']);", $list);
	pg_assert_contains("\$order_by_3_standard_field = pg_form_list_view_order_field(\$properties['order_by_3_standard_field']);", $list);

	$all = array(array('value' => 'paid', 'sql_name' => 'forms.paid_at'), array('value' => 'submitter', 'sql_name' => 'submitter.user_username'), array('value' => '7', 'sql_name' => 'forms.id'));

	foreach (array('submitter' => '', 'paid' => 'field', '7' => 'field', 'no_such_field' => 'field') as $word => $problem) {
		pg_assert_same($problem, pg_form_list_view_filter_problem(array('standard_field' => (string) $word, 'form_field_id' => '0', 'operator' => 'contains'), array(array('id' => 7)), $all), (string) $word);
	}

	pg_assert_contains("in_array(\$field, pg_form_list_view_field_values(), true)", pg_test_function_source('pg_record_list_classic_settings'));
	pg_assert_contains("pg_form_list_view_order_field(\$properties['order_by_' . \$number . '_standard_field'], \$number == 1)", pg_test_function_source('create_or_update_page_type_record'), 'a row copied from another site');
}
