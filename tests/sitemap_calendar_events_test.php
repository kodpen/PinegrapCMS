<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar events of sitemap.xml: get_sitemap_info() with
 * includes/fn/sitemap_calendar_events.php, over an SQLite copy of the tables
 * it reads. The events of a calendar on a designed page are listed as those
 * of a classic calendar page are: once, under the address the calendar links
 * to, and only what a visitor who is not signed in may open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sitemap_calendar_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_records.php');
require_once(__DIR__ . '/helpers/source_reader.php');

class PgTestSitemapEvents
{
	public static $pdo;
	public static $calendars_off = false;
	// Page id => settings of the widgets it carries.
	public static $widgets = array();
	public static $queries = 0;

	public static function rows($sql)
	{
		self::$queries++;

		return self::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	}
}

// The code under test, with the database and the page trees of the test.
function sitemap_events_load()
{
	if (function_exists('PgTestSitemapEventsRun\get_sitemap_info')) {
		return;
	}

	$source = 'namespace PgTestSitemapEventsRun;'
		. 'use PgTestSitemapEvents as T;'
		. 'const PATH = "/"; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com";'
		. 'class db { public static $con; }'
		. 'function mysqli_query($con, $sql) { return new \ArrayIterator(T::rows($sql)); }'
		. 'function mysqli_fetch_assoc($result) { $row = $result->current(); $result->next(); return $row; }'
		. 'function db_q($sql, $values = array()) { foreach ($values as $value) { $sql = preg_replace("/\\\\?/", "\'" . $value . "\'", $sql, 1); } return mysqli_query(null, $sql); }'
		. 'function db_items($sql) { return T::rows($sql); }'
		. 'function db_item($sql) { $rows = T::rows($sql); return $rows ? $rows[0] : null; }'
		. 'function db_values($sql) { return array_map("current", T::rows($sql)); }'
		. 'function pg_page_noindex_ready() { return true; }'
		. 'function pg_page_seo_extras_ready() { return true; }'
		. 'function get_access_control_type($id) { return ((int) $id === 2) ? "private" : "public"; }'
		. 'function pg_sw_feature_off($type) { return (T::$calendars_off && (strpos($type, "calendar") === 0)) ? "calendars" : ""; }'
		. 'function pg_sitemap_canonical_elsewhere() { return false; }'
		. 'function pg_sw_form_list_types() { return array(); }'
		. 'function pg_sw_tree_reach() { return array(); }'
		. 'function pg_page_type_live_row($type) { return db_item("SELECT page_id FROM page WHERE page_type = \'" . $type . "\' ORDER BY page_id"); }'
		. 'function pg_sw_page_widgets($page_id) { $out = array(); foreach (T::$widgets[$page_id] ?? array() as $cfg) { $out[] = array("cfg" => $cfg); } return $out; }'
		. 'function pg_sw_page_widget($page_id, $type) { foreach (pg_sw_page_widgets($page_id) as $widget) { if ($widget["cfg"]["regionType"] === $type) { return $widget; } } return null; }'
		. 'function pg_sw_widget_pages($type) { $out = array(); foreach (array_keys(T::$widgets) as $id) { if (pg_sw_page_widget($id, $type)) { $out[] = array("page_id" => $id); } } return $out; }';

	foreach (array('pg_sitemap_list_widgets', 'get_sitemap_info', '_pg_sw_calendars', '_pg_sw_calendar_event_page_id',
		'pg_sitemap_event_target_add', 'pg_sitemap_event_view_calendars', 'pg_sitemap_designed_calendar_targets',
		'pg_sitemap_event_query', 'pg_sitemap_event_entries', 'pg_site_public_folder_ids', 'pg_site_listed_pages',
		'pg_site_standard_pages', 'pg_site_indexable_pages', 'pg_site_event_targets', 'pg_site_widget_catalogs') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

// A site with two calendars. Page 10 is a designed calendar of both, whose
// events open on page 11, a designed event page left out of the sitemap
// itself. Events 1 and 2 are in calendar 1, 3 in calendar 2, 4 in both but
// not published. $change is SQL run after that.
function sitemap_events_site($change = '')
{
	sitemap_events_load();

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE config (additional_sitemap_content TEXT);
		INSERT INTO config VALUES ('');
		CREATE TABLE folder (folder_id INTEGER, folder_archived INTEGER);
		INSERT INTO folder VALUES (1, 0), (2, 0), (3, 1);
		CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER, page_home TEXT DEFAULT 'no', page_timestamp INTEGER DEFAULT 1796083200,
			page_type TEXT, canonical_url TEXT DEFAULT '', sitemap INTEGER, noindex INTEGER DEFAULT 0);
		INSERT INTO page (page_id, page_name, page_folder, page_type, sitemap) VALUES (10, 'whats-on', 1, 'standard', 1), (11, 'event', 1, 'standard', 0);
		CREATE TABLE calendars (id INTEGER, name TEXT);
		INSERT INTO calendars VALUES (1, 'Markets'), (2, 'Workshops');
		CREATE TABLE calendar_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		CREATE TABLE calendar_event_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		CREATE TABLE calendar_view_pages (page_id INTEGER, calendar_event_view_page_id INTEGER);
		CREATE TABLE calendar_events (id INTEGER, published INTEGER, last_modified_timestamp INTEGER, recurrence INTEGER DEFAULT 0, recurrence_number INTEGER DEFAULT 0, recurrence_type TEXT DEFAULT '');
		INSERT INTO calendar_events (id, published, last_modified_timestamp) VALUES (1, 1, 1796083203), (2, 1, 1796083202), (3, 1, 1796083201), (4, 0, 1796083200);
		CREATE TABLE calendar_events_calendars_xref (calendar_event_id INTEGER, calendar_id INTEGER);
		INSERT INTO calendar_events_calendars_xref VALUES (1, 1), (2, 1), (3, 2), (4, 1), (4, 2);
		CREATE TABLE calendar_event_exceptions (calendar_event_id INTEGER, recurrence_number INTEGER);");

	if ($change !== '') {
		$pdo->exec($change);
	}

	PgTestSitemapEvents::$pdo = $pdo;
	PgTestSitemapEvents::$calendars_off = false;
	PgTestSitemapEvents::$widgets = array(
		10 => array(array('regionType' => 'calendar_view', 'calendar_ids' => array(), 'event_page_id' => 11)),
		11 => array(array('regionType' => 'calendar_event_view', 'calendar_ids' => array())),
	);
}

// A classic calendar page 20 of calendar 1, whose events open on page 21.
function sitemap_events_classic($change = '')
{
	sitemap_events_site("INSERT INTO page (page_id, page_name, page_folder, page_type, sitemap) VALUES (20, 'calendar', 1, 'calendar view', 1), (21, 'calendar-event', 1, 'calendar event view', 1);
		INSERT INTO calendar_view_pages VALUES (20, 21);
		INSERT INTO calendar_views_calendars_xref VALUES (20, 1);
		INSERT INTO calendar_event_views_calendars_xref VALUES (21, 1), (21, 2);" . $change);
}

// The event addresses the sitemap lists, in its order.
function sitemap_events_listed()
{
	PgTestSitemapEvents::$queries = 0;
	$info = \PgTestSitemapEventsRun\get_sitemap_info();
	preg_match_all('~<loc>https://example\.com(/[^<]*\?id=[^<]*)</loc>~', $info['content'], $found);

	return $found[1];
}

function test_sitemap_lists_the_events_of_a_designed_calendar()
{
	sitemap_events_site();
	pg_assert_same(array('/event?id=1', '/event?id=2', '/event?id=3'), sitemap_events_listed(), 'the published events, though the bare event page is not listed');

	$info = \PgTestSitemapEventsRun\get_sitemap_info();
	pg_assert_contains("<loc>https://example.com/event?id=1</loc>\n        <lastmod>2026-12-01T00:00:03Z</lastmod>", $info['content'], 'with the date the event changed');
}

function test_sitemap_event_page_is_the_one_the_calendar_links_to()
{
	sitemap_events_site();
	PgTestSitemapEvents::$widgets[10][0]['event_page_id'] = 0;
	pg_assert_same(3, count(sitemap_events_listed()), 'none chosen: the page with the event widget');

	PgTestSitemapEvents::$widgets[11] = array();
	pg_assert_same(array(), sitemap_events_listed(), 'no event page at all');

	PgTestSitemapEvents::$widgets[10][0]['event_page_id'] = 11;
	pg_assert_same(array(), sitemap_events_listed(), 'a chosen page without the event widget shows no event');

	sitemap_events_classic();
	PgTestSitemapEvents::$widgets = array(10 => array(array('regionType' => 'calendar_view', 'calendar_ids' => array(), 'event_page_id' => 0)));
	pg_assert_same(array('/calendar-event?id=1', '/calendar-event?id=2', '/calendar-event?id=3'), sitemap_events_listed(), 'the classic event page, shared with the classic calendar');
}

function test_sitemap_lists_an_event_once()
{
	$second = "INSERT INTO page (page_id, page_name, page_folder, page_type, sitemap) VALUES (12, 'markets', 1, 'standard', 1), (13, 'market', 1, 'standard', 0);";

	sitemap_events_site($second);
	PgTestSitemapEvents::$widgets[12] = PgTestSitemapEvents::$widgets[10];
	pg_assert_same(array('/event?id=1', '/event?id=2', '/event?id=3'), sitemap_events_listed(), 'two calendars, one event page');

	PgTestSitemapEvents::$widgets[13] = PgTestSitemapEvents::$widgets[11];
	PgTestSitemapEvents::$widgets[10][0]['calendar_ids'] = array(1);
	PgTestSitemapEvents::$widgets[12][0]['event_page_id'] = 13;
	pg_assert_same(array('/event?id=1', '/event?id=2', '/market?id=3'), sitemap_events_listed(), 'two calendars with an event page each');

	sitemap_events_classic();
	pg_assert_same(array('/calendar-event?id=1', '/calendar-event?id=2', '/event?id=3'), sitemap_events_listed(), 'a classic calendar beside a designed one');
}

function test_sitemap_lists_no_event_of_a_calendar_page_that_is_not_listed()
{
	foreach (array(
		'a calendar page in a private folder' => 'UPDATE page SET page_folder = 2 WHERE page_id = 10',
		'a calendar page in an archived folder' => 'UPDATE page SET page_folder = 3 WHERE page_id = 10',
		'a calendar page with the site map switch off' => 'UPDATE page SET sitemap = 0 WHERE page_id = 10',
		'a calendar page marked noindex' => 'UPDATE page SET noindex = 1 WHERE page_id = 10',
		'an event page in a private folder' => 'UPDATE page SET page_folder = 2 WHERE page_id = 11',
		'an event page in an archived folder' => 'UPDATE page SET page_folder = 3 WHERE page_id = 11',
		'an event page marked noindex' => 'UPDATE page SET noindex = 1 WHERE page_id = 11',
		'an event page that is gone' => 'DELETE FROM page WHERE page_id = 11',
	) as $case => $change) {
		sitemap_events_site($change);
		pg_assert_same(array(), sitemap_events_listed(), $case);
	}

	sitemap_events_site();
	PgTestSitemapEvents::$calendars_off = true;
	pg_assert_same(array(), sitemap_events_listed(), 'Calendars switched off');
}

function test_sitemap_classic_event_page_behind_a_designed_calendar_keeps_its_rules()
{
	foreach (array('page_folder = 2', 'page_folder = 3', 'sitemap = 0', 'noindex = 1') as $change) {
		sitemap_events_classic("UPDATE page SET $change WHERE page_id = 21");
		PgTestSitemapEvents::$widgets[10][0]['event_page_id'] = 21;
		pg_assert_same(array(), sitemap_events_listed(), 'an event page with ' . $change);
	}
}

function test_sitemap_lists_only_the_events_both_pages_show()
{
	sitemap_events_site();
	PgTestSitemapEvents::$widgets[10][0]['calendar_ids'] = array(1);
	pg_assert_same(array('/event?id=1', '/event?id=2'), sitemap_events_listed(), 'a calendar the calendar page does not show');

	sitemap_events_site();
	PgTestSitemapEvents::$widgets[11][0]['calendar_ids'] = array(2);
	pg_assert_same(array('/event?id=3'), sitemap_events_listed(), 'a calendar the event page does not answer for');

	PgTestSitemapEvents::$widgets[10][0]['calendar_ids'] = array(1);
	pg_assert_same(array(), sitemap_events_listed(), 'no calendar in common');

	PgTestSitemapEvents::$pdo->exec('INSERT INTO calendar_events_calendars_xref VALUES (2, 2)');
	pg_assert_same(array('/event?id=2'), sitemap_events_listed(), 'an event in a calendar of each');

	sitemap_events_classic('DELETE FROM calendar_event_views_calendars_xref WHERE calendar_id = 1');
	PgTestSitemapEvents::$widgets = array();
	pg_assert_same(array(), sitemap_events_listed(), 'a classic event page that refuses the event');
}

function test_sitemap_names_a_date_that_takes_place()
{
	$repeat = "UPDATE calendar_events SET recurrence = 1, recurrence_number = 2, recurrence_type = 'week' WHERE id = 3;";

	sitemap_events_site($repeat . 'INSERT INTO calendar_event_exceptions VALUES (3, 1)');
	pg_assert_same('/event?id=3', sitemap_events_listed()[2], 'the first date stands');

	sitemap_events_site($repeat . 'INSERT INTO calendar_event_exceptions VALUES (3, 0), (3, 1)');
	pg_assert_same('/event?id=3&amp;recurrence_number=2', sitemap_events_listed()[2], 'the first dates were removed');

	sitemap_events_site($repeat . 'INSERT INTO calendar_event_exceptions VALUES (3, 0), (3, 1), (3, 2)');
	pg_assert_same(array('/event?id=1', '/event?id=2'), sitemap_events_listed(), 'every date was removed');

	sitemap_events_site('INSERT INTO calendar_event_exceptions VALUES (3, 0)');
	pg_assert_same('/event?id=3', sitemap_events_listed()[2], 'an event that takes place once has no removed date');
}

function test_sitemap_events_cost_no_query_each()
{
	sitemap_events_classic();
	sitemap_events_listed();
	$few = PgTestSitemapEvents::$queries;

	for ($id = 100; $id < 300; $id++) {
		PgTestSitemapEvents::$pdo->exec("INSERT INTO calendar_events (id, published, last_modified_timestamp, recurrence, recurrence_number, recurrence_type) VALUES ($id, 1, 1, 1, 3, 'day');
			INSERT INTO calendar_events_calendars_xref VALUES ($id, 1);
			INSERT INTO calendar_event_exceptions VALUES ($id, 0);");
	}

	pg_assert_same(203, count(sitemap_events_listed()), 'every event is listed');
	pg_assert_same($few, PgTestSitemapEvents::$queries, 'with the same number of queries');
}
