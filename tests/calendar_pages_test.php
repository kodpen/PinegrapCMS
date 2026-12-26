<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/calendar_pages.php, over an SQLite copy of the tables
 * it reads: which pages of the site show a calendar, the address an event
 * opens at, and what the calendar screens say when a visitor finds neither.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_pages.php');
require_once(__DIR__ . '/helpers/source_reader.php');

class PgTestCalendarPages
{
	public static $pdo;
	public static $off = false;
	public static $may_view = true;
	public static $widgets = array();
	public static $queries = 0;

	public static function rows($sql)
	{
		self::$queries++;

		return self::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	}
}

// The code under test, with the database and the page trees of the test.
// Folder 1 is public, 2 private, 3 archived and 4 the Recycle Bin.
function calendar_pages_load()
{
	if (function_exists('PgTestCalendarPagesRun\pg_calendar_view_pages')) {
		return;
	}

	$source = 'namespace PgTestCalendarPagesRun;'
		. 'use PgTestCalendarPages as T;'
		. 'const OUTPUT_PATH = "/";'
		. 'function lang($text) { return is_array($text) ? str_replace("{var:1}", $text["vars"][0], $text["string"]) : $text; }'
		. 'function db_items($sql) { return T::rows($sql); }'
		. 'function db_item($sql) { $rows = T::rows($sql); return $rows ? $rows[0] : null; }'
		. 'function db_values($sql) { return array_map("current", T::rows($sql)); }'
		. 'function pg_page_off_site_folder_ids() { return array(4); }'
		. 'function get_access_control_type($id) { return ((int) $id === 2) ? "private" : "public"; }'
		. 'function get_access_control_type_name($type) { return ucfirst($type); }'
		. 'function check_view_access($id) { return T::$may_view || ((int) $id !== 2); }'
		. 'function pg_sw_feature_off() { return T::$off ? "calendars" : ""; }'
		. 'function pg_page_type_live_row($type) { return db_item("SELECT page_id FROM page WHERE page_type = \'" . $type . "\' ORDER BY page_id"); }'
		. 'function _pg_member_page_url($id) { return "/" . current(db_values("SELECT page_name FROM page WHERE page_id = " . (int) $id)); }'
		. 'function pg_sw_page_widgets($page_id) { $out = array(); foreach (T::$widgets[$page_id] ?? array() as $cfg) { $out[] = array("cfg" => $cfg); } return $out; }'
		. 'function pg_sw_page_widget($page_id, $type) { foreach (pg_sw_page_widgets($page_id) as $widget) { if ($widget["cfg"]["regionType"] === $type) { return $widget; } } return null; }'
		. 'function pg_sw_widget_pages($type) { $out = array(); foreach (array_keys(T::$widgets) as $id) { if (pg_sw_page_widget($id, $type)) { $out[] = db_item("SELECT page_id, page_name, page_folder FROM page WHERE page_id = " . (int) $id); } } return $out; }';

	foreach (array('_pg_sw_calendars', '_pg_sw_calendar_event_page_id', '_pg_sw_calendar_event_allowed', '_pg_sw_calendar_event_calendar_ids',
		'pg_sitemap_event_view_calendars', 'pg_sitemap_event_query', 'pg_calendar_view_pages', 'pg_calendar_off_site_folders',
		'pg_calendar_views_of', 'pg_calendar_event_address', 'pg_calendar_event_address_better', 'pg_calendar_event_page',
		'pg_calendar_event_other_pages', 'pg_calendar_page_link_html', 'pg_calendar_pages_html', 'pg_calendar_pages_how',
		'pg_calendar_event_page_how', 'pg_calendar_event_address_html') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

// Calendars 1 to 3, event 1 in calendar 1. No page shows any of them;
// $change is SQL run after that.
function calendar_pages_site($change = '', array $widgets = array())
{
	calendar_pages_load();

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE folder (folder_id INTEGER, folder_archived INTEGER);
		INSERT INTO folder VALUES (1, 0), (2, 0), (3, 1), (4, 0);
		CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER, page_type TEXT);
		CREATE TABLE calendars (id INTEGER, name TEXT);
		INSERT INTO calendars VALUES (1, 'Markets'), (2, 'Workshops'), (3, 'Talks');
		CREATE TABLE calendar_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		CREATE TABLE calendar_event_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		CREATE TABLE calendar_view_pages (page_id INTEGER, calendar_event_view_page_id INTEGER);
		CREATE TABLE calendar_events (id INTEGER, published INTEGER, reservations INTEGER DEFAULT 0, recurrence INTEGER DEFAULT 0, recurrence_number INTEGER DEFAULT 0, recurrence_type TEXT DEFAULT '');
		INSERT INTO calendar_events (id, published) VALUES (1, 1);
		CREATE TABLE calendar_events_calendars_xref (calendar_event_id INTEGER, calendar_id INTEGER);
		INSERT INTO calendar_events_calendars_xref VALUES (1, 1);
		CREATE TABLE calendar_event_exceptions (calendar_event_id INTEGER, recurrence_number INTEGER);" . $change);

	PgTestCalendarPages::$pdo = $pdo;
	PgTestCalendarPages::$off = false;
	PgTestCalendarPages::$may_view = true;
	PgTestCalendarPages::$widgets = $widgets;
	PgTestCalendarPages::$queries = 0;
}

// A classic calendar page (20) of calendars 1 and 2 and its event page (21).
function calendar_pages_classic_sql($folder = 1, $event_folder = 1)
{
	return "INSERT INTO page VALUES (20, 'calendar', " . $folder . ", 'calendar view'), (21, 'calendar-event', " . $event_folder . ", 'calendar event view');
		INSERT INTO calendar_view_pages VALUES (20, 21);
		INSERT INTO calendar_views_calendars_xref VALUES (20, 1), (20, 2);
		INSERT INTO calendar_event_views_calendars_xref VALUES (21, 1);";
}

function calendar_pages_names($calendar_id)
{
	return array_column(\PgTestCalendarPagesRun\pg_calendar_views_of(\PgTestCalendarPagesRun\pg_calendar_view_pages(), array($calendar_id)), 'page_name');
}

function calendar_pages_address($event_id = 1)
{
	return \PgTestCalendarPagesRun\pg_calendar_event_address($event_id, \PgTestCalendarPagesRun\pg_calendar_view_pages());
}

function test_a_calendar_no_page_shows_says_so()
{
	calendar_pages_site();
	pg_assert_same(array(), calendar_pages_names(1), 'no page');
	pg_assert_contains('No page shows this yet.', \PgTestCalendarPagesRun\pg_calendar_pages_html(array()), 'the sentence');

	$place = calendar_pages_address();
	pg_assert_same('none', $place['state'], 'the event has no page either');
	$html = \PgTestCalendarPagesRun\pg_calendar_event_address_html($place);
	pg_assert_contains('No page shows this yet.', $html, 'the same sentence');
	pg_assert_contains('Calendar View widget', $html, 'and the way to a page');
}

function test_a_classic_calendar_page_is_named_and_leads_to_the_event()
{
	calendar_pages_site(calendar_pages_classic_sql());
	pg_assert_same(array('calendar'), calendar_pages_names(1), 'calendar 1');
	pg_assert_same(array(), calendar_pages_names(3), 'calendar 3 is on no page');

	$place = calendar_pages_address();
	pg_assert_same(array('shown', '/calendar-event?id=1', true), array($place['state'], $place['url'], $place['listed']), 'the address');
}

function test_a_calendar_widget_without_calendars_shows_every_one()
{
	calendar_pages_site("INSERT INTO page VALUES (10, 'whats-on', 1, 'standard'), (11, 'event', 1, 'standard'), (12, 'talks', 1, 'standard')", array(
		10 => array(array('regionType' => 'calendar_view', 'calendar_ids' => array(), 'event_page_id' => 0)),
		11 => array(array('regionType' => 'calendar_event_view', 'calendar_ids' => array())),
		12 => array(array('regionType' => 'calendar_view', 'calendar_ids' => array(3))),
	));
	pg_assert_same(array('whats-on'), calendar_pages_names(1), 'every calendar');
	pg_assert_same(array('whats-on', 'talks'), calendar_pages_names(3), 'and the one a widget names');
	pg_assert_same('/event?id=1', calendar_pages_address()['url'], 'the designed event page');
}

function test_a_page_no_visitor_is_served_does_not_count()
{
	foreach (array(3 => 'archived', 4 => 'in the Recycle Bin') as $folder => $where) {
		calendar_pages_site(calendar_pages_classic_sql($folder, $folder));
		pg_assert_same(array(), calendar_pages_names(1), $where);
		pg_assert_same('none', calendar_pages_address()['state'], 'the event, ' . $where);
	}

	calendar_pages_site(calendar_pages_classic_sql());
	PgTestCalendarPages::$off = true;
	pg_assert_same(array(), calendar_pages_names(1), 'Calendars switched off');
	pg_assert_same('none', calendar_pages_address()['state'], 'the event too');
	pg_assert_contains('switched off', \PgTestCalendarPagesRun\pg_calendar_pages_how(), 'the reason');
}

function test_an_event_a_visitor_does_not_get_is_said_so()
{
	calendar_pages_site(calendar_pages_classic_sql() . "UPDATE calendar_events SET published = 0");
	$place = calendar_pages_address();
	pg_assert_same('unpublished', $place['state'], 'not published');
	pg_assert_same(false, strpos(\PgTestCalendarPagesRun\pg_calendar_event_address_html($place), '<a ') !== false, 'no link to an error page');

	$weekly = "UPDATE calendar_events SET recurrence = 1, recurrence_number = 1, recurrence_type = 'week';";
	calendar_pages_site(calendar_pages_classic_sql() . $weekly . "INSERT INTO calendar_event_exceptions VALUES (1, 0)");
	pg_assert_same('/calendar-event?id=1&recurrence_number=1', calendar_pages_address()['url'], 'the first date left');

	calendar_pages_site(calendar_pages_classic_sql() . $weekly . "INSERT INTO calendar_event_exceptions VALUES (1, 0), (1, 1)");
	pg_assert_same('no_date', calendar_pages_address()['state'], 'no date left');
}

function test_a_page_only_some_may_open_is_marked_and_not_named_to_others()
{
	calendar_pages_site(calendar_pages_classic_sql(2, 2));
	$html = \PgTestCalendarPagesRun\pg_calendar_event_address_html(calendar_pages_address());
	pg_assert_contains('/calendar-event?id=1', $html, 'the address');
	pg_assert_contains('(Private)', $html, 'who may open it');

	PgTestCalendarPages::$may_view = false;
	$views = \PgTestCalendarPagesRun\pg_calendar_views_of(\PgTestCalendarPagesRun\pg_calendar_view_pages(), array(1));

	foreach (array(\PgTestCalendarPagesRun\pg_calendar_event_address_html(calendar_pages_address()), \PgTestCalendarPagesRun\pg_calendar_pages_html($views)) as $html) {
		pg_assert_contains('A page you may not open', $html, 'said without its name');
		pg_assert_same(false, strpos($html, 'calendar-event') !== false || strpos($html, '<a ') !== false, 'neither name nor link');
	}

	// A public page is taken before the private one, whichever comes first.
	calendar_pages_site(calendar_pages_classic_sql(2, 2) . "INSERT INTO page VALUES (30, 'open-calendar', 1, 'calendar view'), (31, 'open-event', 1, 'calendar event view');
		INSERT INTO calendar_view_pages VALUES (30, 31);
		INSERT INTO calendar_views_calendars_xref VALUES (30, 1);
		INSERT INTO calendar_event_views_calendars_xref VALUES (31, 1);");
	pg_assert_same('/open-event?id=1', calendar_pages_address()['url'], 'the public address');
}

function test_an_event_page_that_refuses_the_calendar_gives_no_address()
{
	calendar_pages_site(calendar_pages_classic_sql() . "DELETE FROM calendar_event_views_calendars_xref");
	$place = calendar_pages_address();
	pg_assert_same(array('shown', '', 'calendar'), array($place['state'], $place['url'], $place['page']['page_name']), 'the calendar page alone shows it');

	calendar_pages_site(calendar_pages_classic_sql() . "DELETE FROM calendar_views_calendars_xref");
	$place = calendar_pages_address();
	pg_assert_same(array('/calendar-event?id=1', false), array($place['url'], $place['listed']), 'an address no calendar leads to');
}

function test_an_event_without_a_page_of_its_own_says_how_to_get_one()
{
	$html = function () {
		return \PgTestCalendarPagesRun\pg_calendar_event_address_html(calendar_pages_address());
	};
	$page = "INSERT INTO page VALUES (10, 'whats-on', 1, 'standard'), (11, 'event', 1, 'standard');";
	$calendar = array(10 => array(array('regionType' => 'calendar_view', 'calendar_ids' => array(1))));

	calendar_pages_site($page, $calendar);
	pg_assert_contains('opens no page of its own for it. To give the event a page, put the Calendar Event widget on a page', $html(), 'a designed calendar');
	pg_assert_same(false, strpos($html(), 'cannot reserve') !== false, 'an event without reservations');

	calendar_pages_site($page . 'UPDATE calendar_events SET reservations = 1', $calendar);
	pg_assert_contains('choose the calendar there. Visitors cannot reserve a place until then.', $html(), 'an event that accepts them');

	// A classic calendar links only the event page chosen in its settings.
	calendar_pages_site(calendar_pages_classic_sql() . 'UPDATE calendar_view_pages SET calendar_event_view_page_id = 0; UPDATE calendar_events SET reservations = 1');
	pg_assert_contains('then choose that page under Calendar Event View', $html(), 'a classic calendar');
	pg_assert_contains('Visitors cannot reserve a place until then.', $html(), 'with reservations');

	calendar_pages_site($page . 'UPDATE calendar_events SET reservations = 1', $calendar + array(11 => array(array('regionType' => 'calendar_event_view', 'calendar_ids' => array()))));
	pg_assert_contains('href="/event?id=1"', $html(), 'with an event page the address stands');
	pg_assert_same(false, strpos($html(), 'To give the event a page') !== false || strpos($html(), 'cannot reserve') !== false, 'and nothing is missing');
}

function test_a_long_list_of_calendars_costs_one_read()
{
	calendar_pages_site(calendar_pages_classic_sql());
	$views = \PgTestCalendarPagesRun\pg_calendar_view_pages();
	$queries = PgTestCalendarPages::$queries;

	for ($id = 1; $id <= 100; $id++) {
		\PgTestCalendarPagesRun\pg_calendar_pages_html(\PgTestCalendarPagesRun\pg_calendar_views_of($views, array($id)), 3);
	}

	pg_assert_same($queries, PgTestCalendarPages::$queries, 'no query a calendar');
}

function test_the_fields_reservations_need_are_marked_required()
{
	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
	pg_assert_contains("'maxlength'=>'50', 'aria-required'=>'true'", $form, 'Reserve Button Label');
	pg_assert_contains("array('aria_required' => true, 'describedby' => 'next_page_id_help')", $form, 'Next Page');
	pg_assert_contains("'aria_required' => true, 'describedby' => 'product_id_help'", $form, 'Reservation Product, the picker');
	pg_assert_contains("'aria-required'=>'true', 'aria-describedby'=>'product_id_help'", $form, 'Reservation Product, the select');
	pg_assert_contains('input[aria-required="true"], select[aria-required="true"]', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'), 'the mark is drawn from it');

	$view = array('state' => 'empty', 'text' => '', 'meta' => '', 'note' => '', 'tone' => '', 'thumb' => '', 'icon' => '');
	pg_assert_contains(' aria-required="true"', pg_picker_field_markup('page', 'next_page_id', '', $view, array('aria_required' => true)), 'the picker says it');
	pg_assert_same(false, strpos(pg_picker_field_markup('page', 'next_page_id', '', $view), 'required') !== false, 'only when asked');
}
