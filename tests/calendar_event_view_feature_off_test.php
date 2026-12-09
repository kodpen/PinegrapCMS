<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a calendar event view page while Calendars is switched off
 * (Site Settings > Features): the page and its .ics answer give no event,
 * like the calendar event system widget.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A calendar event view page draws nothing while Calendars is switched off
// (Site Settings > Features), like the calendar event system widget
// (pg_sw_feature_off()): the check comes before the event is read.
function test_calendar_event_view_page_draws_nothing_while_calendars_off()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');
	$check = strpos($source, "if (pg_sw_feature_off('calendar_event_view') !== '') {");
	pg_assert_true($check !== false, 'no Calendars feature check');
	pg_assert_true($check < strpos($source, 'get_calendar_event('), 'feature check after the event is read');
}

// The .ics answer of the same page (get_page.php ?icalendar=true) gives no
// event while Calendars is switched off.
function test_calendar_event_ics_refused_while_calendars_off()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$branch = strpos($source, "\$_GET['icalendar'] == 'true'");
	pg_assert_true($branch !== false, 'iCalendar branch not found');
	$check = strpos($source, "pg_sw_feature_off('calendar_event_view') !== ''", $branch);
	pg_assert_true($check !== false, 'no Calendars feature check in the iCalendar answer');
	pg_assert_true($check < strpos($source, 'get_calendar_event(', $branch), 'feature check after the event is read');
}

function test_calendar_event_view_feature_needs_calendars()
{
	pg_assert_same('calendars', pg_sw_feature_off('calendar_event_view', array('calendars' => false, 'ecommerce' => true)));
	pg_assert_same('', pg_sw_feature_off('calendar_event_view', array('calendars' => true, 'ecommerce' => false)));
}
