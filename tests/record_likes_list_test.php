<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The likes of records in lists (includes/fn/record_likes.php): the number
 * on a card, the order of the designed and of the classic list, and the
 * API's like_count.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_record_likes_list_order_counts_the_rows()
{
	pg_assert_true(in_array('record_like_count', pg_sw_form_order_counters(), true));
	pg_assert_same('', pg_sw_counter_order_sql('record_like_count', 'DESC', 12, null, true), 'no table yet: the date order');
	pg_assert_same(array(), pg_sw_counter_order('record_like_count', 'DESC', 12, null, true, 'sort_data'));

	$source = pg_test_function_source('pg_sw_counter_order_sql');
	pg_assert_contains('(SELECT COUNT(*) FROM record_likes pg_ord_l WHERE pg_ord_l.form_id = forms.id) $dir', $source);
	pg_assert_true(strpos($source, "'ASC' : 'DESC'") < strpos($source, 'pg_ord_l'), 'the direction is one of two words');
}

function test_record_likes_list_number_on_a_card()
{
	pg_assert_same(array(5 => 0, 7 => 0), pg_record_like_counts(array('5', 7, 0, 'x')), 'every record asked for, 0 without a table');
	pg_assert_same(array(), pg_record_like_counts(array()));

	foreach (array(0 => '', 3 => '3') as $count => $shown) {
		pg_assert_same('<b>' . $shown . '</b>', pg_sw_sweep_tokens(pg_sw_apply_tokens('<b>^^record_like_count^^</b>', array(), array(), array('record_like_count' => pg_record_like_count_shown($count)))));
	}

	$source = pg_test_function_source('_render_system_widget_form_list');
	pg_assert_contains("isset(\$template_tokens['record_like_count']) && !in_array('record_like_count', \$form_yields, true)", $source, 'asked only for a card that prints it, and not over a field of that name');
}

function test_record_likes_list_classic_list_orders_and_never_filters()
{
	pg_assert_same('record_like_count', pg_form_list_view_order_field('record_like_count'));
	pg_assert_true(pg_form_list_view_order_allowed('record_like_count', array()));
	pg_assert_false(pg_form_list_view_field_allowed('record_like_count', array()), 'no filter');
	pg_assert_true(in_array('record_like_count', array_column(pg_form_list_view_order_fields(), 'value'), true));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
	pg_assert_same('record_like_count', pg_layout_widget_order_field(array('order_by_1_standard_field' => 'record_like_count'), 1, array()), 'kept as a list widget');
}

function test_record_likes_list_api_count()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

	pg_assert_same('integer', api_form_submission_schema()['like_count']);
	pg_assert_contains('pg_record_like_counts($ids)', pg_test_function_source('api_form_submissions_for'), 'one query for a page of records');
	pg_assert_contains("'like_count'", pg_test_function_source('api_form_submission_owned'), 'one record');
}
