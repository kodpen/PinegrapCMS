<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an answer typed before its field became a date, or a date and
 * time, is printed as it was given (includes/fn/form_stored_date.php,
 * prepare_form_data_for_output()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Words, and a date in another order, came out as "//next week".
function test_form_stored_date_prints_words_as_given()
{
	foreach (array('date', 'date and time') as $type) {
		foreach (array('next week', 'soon', '15.03.2026', '5/5/2027', 'mid-March', 'between-now-and then') as $answer) {
			foreach (array('', 'Y', 'relative') as $format) {
				pg_assert_same($answer, prepare_form_data_for_output($answer, $type, false, $format), $type . ' ' . $answer . ' ' . $format);
			}
		}
	}
}

// The words are a visitor's: escaped in HTML as any other answer.
function test_form_stored_date_escapes_the_words()
{
	pg_assert_same('&lt;b&gt;soon&lt;/b&gt;', prepare_form_data_for_output('<b>soon</b>', 'date', true));
	pg_assert_same('&lt;b&gt;soon&lt;/b&gt;', prepare_form_data_for_output('<b>soon</b>', 'date and time', true, 'Y'));
}

// A stored date is read as before.
function test_form_stored_date_reads_a_date()
{
	$day = (DATE_FORMAT == 'month_day') ? '3/5/2026' : '5/3/2026';

	pg_assert_same($day, prepare_form_data_for_output('2026-03-05', 'date', false));
	pg_assert_same('05.03.2026', prepare_form_data_for_output('2026-03-05', 'date', false, 'd.m.Y'));
	pg_assert_same($day . ' ' . pg_form_output_time('17:05:00'), prepare_form_data_for_output('2026-03-05 17:05:00', 'date and time', false));
	pg_assert_same($day . ' ' . pg_form_output_time('17:05'), prepare_form_data_for_output('2026-03-05T17:05', 'date and time', false));
	pg_assert_same('05.03.2026 17:05', prepare_form_data_for_output('2026-03-05 17:05:00', 'date and time', false, 'd.m.Y H:i'));
	pg_assert_same('', prepare_form_data_for_output('', 'date', false));
}

// A date field and a date and time field turned into each other: the edit
// forms show the stored text; a format of the layout still reads its date.
function test_form_stored_date_of_the_other_date_type()
{
	pg_assert_same('2026-03-05 17:05:00', prepare_form_data_for_output('2026-03-05 17:05:00', 'date', false));
	pg_assert_same('2026-03-05', prepare_form_data_for_output('2026-03-05', 'date and time', false));
	pg_assert_same('05.03.2026', prepare_form_data_for_output('2026-03-05 17:05:00', 'date', false, 'd.m.Y'));
	pg_assert_same('05.03.2026', prepare_form_data_for_output('2026-03-05', 'date and time', false, 'd.m.Y'));
}
