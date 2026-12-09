<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_calendar_view_date() in includes/fn/calendar.php: the
 * MM-DD-YYYY date a calendar view is asked for, checked and written with
 * two-digit months and days so the date-range comparisons keep working.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_calendar_view_date_keeps_a_padded_date()
{
	pg_assert_same('03-01-2026', pg_calendar_view_date('03-01-2026'));
}

function test_calendar_view_date_pads_the_month_and_day()
{
	pg_assert_same('03-01-2026', pg_calendar_view_date('3-1-2026'));
	pg_assert_same('11-05-2026', pg_calendar_view_date('011-005-02026'));
}

function test_calendar_view_date_drops_what_is_not_a_date()
{
	pg_assert_same('', pg_calendar_view_date(''));
	pg_assert_same('', pg_calendar_view_date('02-30-2026'), 'no 30 February');
	pg_assert_same('', pg_calendar_view_date('2026-03-01'), 'year first');
	pg_assert_same('', pg_calendar_view_date('03-01'), 'two parts');
	pg_assert_same('', pg_calendar_view_date('03-x1-2026'));
	pg_assert_same('', pg_calendar_view_date(array('03-01-2026')), 'not text');
	pg_assert_same('', pg_calendar_view_date(null));
}

// mktime() reads years 0 to 100 as 1970 to 2069, so ?date=01-01-0005 drew
// January 2005 while its events were looked for in the year 5; a five-digit
// year left every event outside the range. Event dates are DATETIME, 1000 to
// 9999, so a year outside that is no date.
function test_calendar_view_date_drops_a_year_outside_four_digits()
{
	pg_assert_same('', pg_calendar_view_date('01-01-0005'), 'year 5');
	pg_assert_same('', pg_calendar_view_date('01-01-0100'), 'year 100');
	pg_assert_same('', pg_calendar_view_date('01-01-999'), 'year 999');
	pg_assert_same('', pg_calendar_view_date('01-01-10000'), 'five digits');
	pg_assert_same('', pg_calendar_view_date('01-01-32767'), 'largest checkdate() year');
	pg_assert_same('01-01-1000', pg_calendar_view_date('01-01-1000'));
	pg_assert_same('12-31-9999', pg_calendar_view_date('12-31-9999'));
}

function test_calendar_view_kind_upcoming_page_is_always_upcoming()
{
	pg_assert_same('upcoming', pg_calendar_view_kind('upcoming', 'monthly', 'weekly', 'desktop'));
	pg_assert_same('upcoming', pg_calendar_view_kind('upcoming', null, null, 'mobile'));
}

function test_calendar_view_kind_takes_the_asked_view_first()
{
	pg_assert_same('weekly', pg_calendar_view_kind('monthly', 'weekly', 'monthly', 'desktop'));
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', 'monthly', 'weekly', 'mobile'));
	pg_assert_same('', pg_calendar_view_kind('weekly', '', 'weekly', 'desktop'), 'empty view is the month');
}

function test_calendar_view_kind_phone_gets_the_week()
{
	pg_assert_same('weekly', pg_calendar_view_kind('monthly', null, 'monthly', 'mobile'));
}

function test_calendar_view_kind_keeps_the_kept_view_or_the_default()
{
	pg_assert_same('weekly', pg_calendar_view_kind('monthly', null, 'weekly', 'desktop'));
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', null, null, 'desktop'));
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', 'x', 'y', 'desktop'), 'unknown views');
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', array('weekly'), null, 'desktop'), 'not text');
}

// The upcoming list draws no view picker: on a month or week page it held a
// visitor who followed ?view=upcoming, or who kept it from the time the page
// was an upcoming page, with no way back.
function test_calendar_view_kind_upcoming_only_on_an_upcoming_page()
{
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', 'upcoming', null, 'desktop'), 'asked');
	pg_assert_same('weekly', pg_calendar_view_kind('weekly', null, 'upcoming', 'desktop'), 'kept');
}

// The site's month links wrote two class attributes in one tag, so the
// second ("previous", "next") was dropped by the browser.
function test_calendar_view_links_have_one_class_attribute()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	pg_assert_false((bool) preg_match('/class="[^"]*" class="/', $source), 'a tag with two class attributes');
}

// A calendar view page draws nothing while Calendars is switched off, like
// the calendar system widget (pg_sw_feature_off()).
function test_calendar_view_page_draws_nothing_while_calendars_off()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_view_screen_content.php');
	pg_assert_true(strpos($source, "pg_sw_feature_off('calendar_view') !== ''") !== false, 'no Calendars feature check');
}
