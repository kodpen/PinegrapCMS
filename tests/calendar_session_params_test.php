<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar values kept in the session. A calendar view page
 * wrote ?date[]=x, ?view[]=x and ?view=x into the session as they came: from
 * then on every calendar drawn in that session wrote PHP warnings ("Array to
 * string conversion", undefined variables) and an unknown view left the
 * calendar empty. Now an array or unknown value counts as not given, and
 * get_calendar() drops a date that is not text (one an older version kept).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The calendar view page writes calendar_id and date to the session only
// when the value is text; the view is chosen by pg_calendar_view_kind(),
// which takes only a view the page draws (tests/calendar_view_date_test.php).
function test_calendar_session_params_view_page_checks_values()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_view_screen_content.php');

	foreach (array('calendar_id', 'date') as $parameter) {
		$read = preg_quote("\$_GET['" . $parameter . "']", '/');

		pg_assert_true((bool) preg_match('/isset\(\s*' . $read . '\s*\)\s*&&\s*is_string\(\s*' . $read . '\s*\)/', $source), $parameter . ' not checked with is_string()');
		pg_assert_false((bool) preg_match('/isset\(\s*' . $read . '\s*\)\s*==\s*true/', $source), $parameter . ' written with a bare isset()');
	}

	pg_assert_true(strpos($source, '= pg_calendar_view_kind(') !== false, 'view not chosen by pg_calendar_view_kind()');
	pg_assert_same('weekly', pg_calendar_view_kind('monthly', 'weekly', null, 'desktop'));
	pg_assert_same('monthly', pg_calendar_view_kind('monthly', 'bogus', 'bogus', 'desktop'));
}

// get_calendar() turns a date that is not text into "no date" before it
// splits it, instead of casting it to the string "Array".
function test_calendar_session_params_get_calendar_drops_non_text_date()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	// The check lives in pg_calendar_view_date() (calendar_view_date_test.php
	// covers an array date); get_calendar() must pass the date through it
	// before splitting it.
	$body = substr($source, strpos($source, 'function get_calendar('));
	$guard = strpos($body, '$date = pg_calendar_view_date($date);');
	$split = strpos($body, "explode('-', \$date)");

	pg_assert_true($guard !== false, 'get_calendar(): the date is not checked by pg_calendar_view_date()');
	pg_assert_true(($split !== false) && ($guard < $split), 'get_calendar(): date split before pg_calendar_view_date()');
	pg_assert_false(strpos($source, '(string) $date') !== false, 'get_calendar(): date cast with (string)');
}

// The first opening of the calendar screen in a session has nothing kept yet:
// its mark is read without a warning, and the kept values give the same mark
// as before.
function test_calendar_session_params_first_opening_has_a_mark()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/calendars.php');

	pg_assert_same(1, preg_match("/data-pg-records-view=\"calendar_' \. (md5\(.+?\)) \. '\"/", $source, $found), 'the mark of the kept view');

	$mark = function ($kept) use ($found) {
		$before = $_SESSION ?? null;
		$_SESSION = array('software' => $kept);
		$made = eval('return ' . $found[1] . ';');
		$_SESSION = $before;

		return $made;
	};

	pg_assert_same(md5('null'), $mark(array()));
	pg_assert_same(md5('{"view":"weekly"}'), $mark(array('calendars' => array('view' => 'weekly'))));
}
