<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the value a form list view filter stores and shows on the Edit
 * Form List View screen (pg_form_list_view_filter_value_for_storage() and
 * pg_form_list_view_filter_value_for_screen(), includes/fn/forms.php): a
 * whole date, date and time or time is converted, any other text is kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_list_view_filter_value_keeps_partial_dates()
{
	pg_assert_same('2026', pg_form_list_view_filter_value_for_storage('2026', 'date'));
	pg_assert_same('2026-11', pg_form_list_view_filter_value_for_storage('2026-11', 'date'));
	pg_assert_same('2026', pg_form_list_view_filter_value_for_storage('2026', 'date and time'));
	pg_assert_same('2026-11', pg_form_list_view_filter_value_for_storage('2026-11', 'date and time'));
	pg_assert_same('17', pg_form_list_view_filter_value_for_storage('17', 'time'));
}

function test_form_list_view_filter_value_converts_whole_dates()
{
	pg_assert_same('2026-12-06', pg_form_list_view_filter_value_for_storage('2026-12-06', 'date'));
	pg_assert_same('2026-12-06', pg_form_list_view_filter_value_for_storage(prepare_form_data_for_output('2026-12-06', 'date', false), 'date'));
	pg_assert_same(prepare_form_data_for_input(prepare_form_data_for_output('2026-12-06 10:30:00', 'date and time', false), 'date and time'), pg_form_list_view_filter_value_for_storage(prepare_form_data_for_output('2026-12-06 10:30:00', 'date and time', false), 'date and time'));
	// A date alone on a date and time field is that day.
	pg_assert_same('2026-12-06', pg_form_list_view_filter_value_for_storage(prepare_form_data_for_output('2026-12-06', 'date', false), 'date and time'));
	pg_assert_same(prepare_form_data_for_input('5:00 PM', 'time'), pg_form_list_view_filter_value_for_storage('5:00 PM', 'time'));
}

function test_form_list_view_filter_value_leaves_other_types()
{
	pg_assert_same("Ali'nin & Co", pg_form_list_view_filter_value_for_storage("Ali'nin & Co", ''));
	pg_assert_same('', pg_form_list_view_filter_value_for_storage('', 'date'));
	pg_assert_same("Ali'nin & Co", pg_form_list_view_filter_value_for_screen("Ali'nin & Co", ''));
}

function test_form_list_view_filter_value_screen_shows_kept_text()
{
	pg_assert_same('2026', pg_form_list_view_filter_value_for_screen('2026', 'date'));
	pg_assert_same('2026-11', pg_form_list_view_filter_value_for_screen('2026-11', 'date and time'));
	pg_assert_same('17', pg_form_list_view_filter_value_for_screen('17', 'time'));
}

function test_form_list_view_filter_value_screen_formats_stored_dates()
{
	pg_assert_same(prepare_form_data_for_output('2026-12-06', 'date', false), pg_form_list_view_filter_value_for_screen('2026-12-06', 'date'));
	pg_assert_same(prepare_form_data_for_output('2026-12-06 10:30:00', 'date and time', false), pg_form_list_view_filter_value_for_screen('2026-12-06 10:30:00', 'date and time'));
	pg_assert_same(prepare_form_data_for_output('2026-12-06', 'date', false), pg_form_list_view_filter_value_for_screen('2026-12-06', 'date and time'));
	pg_assert_same(prepare_form_data_for_output('17:00:00', 'time', false), pg_form_list_view_filter_value_for_screen('17:00:00', 'time'));
}

function test_form_list_view_filter_value_round_trips()
{
	foreach (array(array('2026-12-06', 'date'), array('2026-12-06 10:30', 'date and time'), array('2026', 'date'), array('2026-11', 'date and time')) as $case) {
		$shown = pg_form_list_view_filter_value_for_screen($case[0], $case[1]);
		pg_assert_same($case[0], pg_form_list_view_filter_value_for_storage($shown, $case[1]), json_encode($case));
	}
}
