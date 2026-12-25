<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event a designed page names as its own (pg_sw_page_item(),
 * includes/fn/seo.php): each date of an event has the canonical address the
 * calendar links to, and its page is titled and described by the event.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

class PgTestEventPageHead
{
	public static $page_id = 0;
}

// pg_sw_page_item() over a page with the event widget. Event 6 repeats six
// times and its date 2 is removed; 7 takes place once; 8 is not published; 9
// is in a calendar the page does not show.
function event_page_head_item(array $get, $home = false)
{
	if (!function_exists('PgTestEventPageHeadRun\pg_sw_page_item')) {
		eval('namespace PgTestEventPageHeadRun;'
			. 'const PATH = "/";'
			. 'function _pg_find_system_widget_on_page($page_id, $type) { return ($type === "calendar_event_view") ? array("widget_id" => 1, "cfg" => array(), "product_group_id" => 0) : null; }'
			. 'function pg_sw_calendar_event_page_allows($page_id, $event_id) { return $event_id !== 9; }'
			. 'function pg_calendar_event_occurrence_takes_place($event, $number) { return ($event["recurrence"] == 1) ? (($number <= 6) && ($number != 2)) : true; }'
			. 'function get_calendar_event($id, $number) {'
			. '    if (!in_array($id, array(6, 7, 8, 9), true)) { return false; }'
			. '    return array("id" => $id, "name" => " Craft market ", "published" => ($id === 8) ? 0 : 1, "recurrence" => ($id === 6) ? 1 : 0,'
			. '        "short_description" => ($id === 6) ? "Sixty makers & a band" : "", "full_description" => "<p>On the <b>square</b></p>"); }'
			. pg_test_function_source('pg_sw_page_item'));
	}

	// The function keeps its answers per page: each case is a page of its own.
	PgTestEventPageHead::$page_id++;
	$kept = $_GET;
	$_GET = array('page' => 'event') + $get;

	try {
		return \PgTestEventPageHeadRun\pg_sw_page_item(PgTestEventPageHead::$page_id, 'event', $home);
	} finally {
		$_GET = $kept;
	}
}

function event_page_head_address(array $get, $home = false)
{
	$item = event_page_head_item($get, $home);

	return is_array($item) ? $item['type'] . ' ' . $item['path'] . $item['query'] : null;
}

function test_event_page_head_names_each_date()
{
	pg_assert_same('calendar_event /event?id=6', event_page_head_address(array('id' => '6')), 'the first date');
	pg_assert_same('calendar_event /event?id=6', event_page_head_address(array('id' => '6', 'recurrence_number' => '0')), 'the first date by its number');
	pg_assert_same('calendar_event /event?id=6&recurrence_number=3', event_page_head_address(array('id' => '6', 'recurrence_number' => '3')), 'a later date');
	pg_assert_same('calendar_event /event?id=7', event_page_head_address(array('id' => '7', 'recurrence_number' => '3')), 'an event that takes place once has one address');
	pg_assert_same('calendar_event /?id=7', event_page_head_address(array('id' => '7'), true), 'on the home page');
}

function test_event_page_head_takes_the_events_words()
{
	$item = event_page_head_item(array('id' => '6'));
	pg_assert_same('Craft market', $item['title'], 'the title');
	pg_assert_same('Sixty makers & a band', $item['description'], 'the short description');

	$item = event_page_head_item(array('id' => '7'));
	pg_assert_same('On the square', $item['description'], 'without one, the start of the description');
}

function test_event_page_head_without_an_event_to_show()
{
	pg_assert_same(null, event_page_head_address(array()), 'the bare page');
	pg_assert_same(null, event_page_head_address(array('id' => '6', 'recurrence_number' => '2')), 'a removed date');
	pg_assert_same(null, event_page_head_address(array('id' => '99')), 'no such event');
	pg_assert_same(null, event_page_head_address(array('id' => '8')), 'not published');
	pg_assert_same(null, event_page_head_address(array('id' => '9')), 'a calendar the page does not show');
	pg_assert_same(null, event_page_head_address(array('id' => array('6'))), 'an id sent as a list');
}

// One process draws one event after another (the search index).
function test_event_page_head_is_kept_per_date()
{
	event_page_head_item(array('id' => '6'));
	$page_id = PgTestEventPageHead::$page_id;
	PgTestEventPageHead::$page_id = $page_id - 1;
	pg_assert_same('calendar_event /event?id=6&recurrence_number=4', event_page_head_address(array('id' => '6', 'recurrence_number' => '4')), 'the same page, another date');
	PgTestEventPageHead::$page_id = $page_id - 1;
	pg_assert_same('calendar_event /event?id=7', event_page_head_address(array('id' => '7')), 'the same page, another event');
}

// The widget's own answer: what the response says when there is no event to
// draw. The drawing itself is left out.
function event_page_head_widget(array $get, $published = 1)
{
	if (!function_exists('PgTestEventPageWidgetRun\_render_system_widget_calendar_event_view')) {
		eval('namespace PgTestEventPageWidgetRun; const OUTPUT_PATH = "/"; const OUTPUT_SOFTWARE_DIRECTORY = "pinegrap";'
			. 'class Said { public static $all = array(); public static $published = 1; }'
			. 'function pg_sw_item_missing($mark = null) { Said::$all[] = "missing"; }'
			. 'function pg_sw_item_view_bare($mark = null) { Said::$all[] = "bare"; }'
			. 'function _pg_inject_messages_node(&$tree, $form) {}'
			. 'function get_calendar_event($id, $number) { return ($id === 6) ? array("published" => Said::$published, "recurrence" => 1, "name" => "Craft market", "start_date_and_time" => "") : false; }'
			. 'function _pg_sw_calendar_event_calendar_ids($id) { return array(1); }'
			. 'function _pg_sw_calendar_event_allowed($cfg, $id, $ids) { return true; }'
			. 'function pg_calendar_event_occurrence_takes_place($event, $number) { return $number !== 2; }'
			. 'function lang($text) { throw new \RuntimeException("not found drawn"); }'
			. 'function strtotime($text) { throw new \RuntimeException("event drawn"); }'
			. str_replace("lang('The requested calendar event could not be found.')", "'none'", pg_test_function_source('_render_system_widget_calendar_event_view')));
		eval('namespace PgTestEventPageWidgetRun; function pg_sw_entity_values() { throw new \RuntimeException("not found drawn"); }');
	}

	\PgTestEventPageWidgetRun\Said::$all = array();
	\PgTestEventPageWidgetRun\Said::$published = $published;
	$kept = $_GET;
	$_GET = $get;

	try {
		\PgTestEventPageWidgetRun\_render_system_widget_calendar_event_view('{"type":"root"}', 1);
	} catch (\RuntimeException $drawn) {
		return trim($drawn->getMessage() . ' ' . implode(' ', \PgTestEventPageWidgetRun\Said::$all));
	} finally {
		$_GET = $kept;
	}

	return 'drawn';
}

function test_event_page_answers_404_for_a_date_that_is_not_there()
{
	pg_assert_same('event drawn', event_page_head_widget(array('id' => '6', 'recurrence_number' => '3')), 'a date that takes place');
	pg_assert_same('not found drawn missing', event_page_head_widget(array('id' => '6', 'recurrence_number' => '2')), 'a removed date');
	pg_assert_same('not found drawn missing', event_page_head_widget(array('id' => '99')), 'no such event');
	pg_assert_same('not found drawn missing', event_page_head_widget(array('id' => '6'), 0), 'taken off the site');
	pg_assert_same('not found drawn bare', event_page_head_widget(array()), 'the bare page');
}
