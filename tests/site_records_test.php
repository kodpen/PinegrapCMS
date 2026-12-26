<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records every visitor reaches on the site
 * (includes/fn/site_records.php): get_sitemap_info() over an SQLite copy of
 * the tables it reads, with classic and designed catalogs and calendars, and
 * what the site shows of a product and of an event. The sitemap's text is
 * held as it stood before the rule moved into its own file.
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

class PgTestSiteRecords
{
	public static $pdo;
	public static $off = array();
	// Page id => the widgets it carries: settings and layout tree.
	public static $widgets = array();
	// Page id => its own layout tree, where it is not the widgets alone.
	public static $trees = array();
	public static $offers = array();
	public static $markets = false;
	public static $queries = 0;

	public static function rows($sql)
	{
		self::$queries++;

		return self::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	}
}

// The code under test, with the database and the page trees of the test.
function site_records_load()
{
	if (function_exists('PgTestSiteRecordsRun\get_sitemap_info')) {
		return;
	}

	$source = 'namespace PgTestSiteRecordsRun;'
		. 'use PgTestSiteRecords as T;'
		. 'const PATH = "/"; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com";'
		. 'class db { public static $con; }'
		. 'function e($text) { return str_replace("\'", "\'\'", (string) $text); }'
		. 'function mysqli_query($con, $sql) { return new \ArrayIterator(T::rows($sql)); }'
		. 'function mysqli_fetch_assoc($result) { $row = $result->current(); $result->next(); return $row; }'
		. 'function db_q($sql, $values = array()) { foreach ($values as $value) { $sql = preg_replace("/\\\\?/", "\'" . $value . "\'", $sql, 1); } return mysqli_query(null, $sql); }'
		. 'function db_items($sql) { return T::rows($sql); }'
		. 'function db_item($sql) { $rows = T::rows($sql); return $rows ? $rows[0] : null; }'
		. 'function db_value($sql) { $rows = T::rows($sql); return $rows ? current($rows[0]) : null; }'
		. 'function db_values($sql) { return array_map("current", T::rows($sql)); }'
		. 'function pg_page_noindex_ready() { return true; }'
		. 'function pg_page_seo_extras_ready() { return true; }'
		. 'function get_access_control_type($id) { return ((int) $id === 2) ? "private" : "public"; }'
		. 'function pg_sw_feature_off($type) { return in_array($type, T::$off, true) ? "off" : ""; }'
		. 'function pg_sitemap_canonical_elsewhere() { return false; }'
		. 'function pg_sw_form_list_types() { return array(); }'
		. 'function pg_sw_tree_reach() { return array(); }'
		. 'function pg_markets_on() { return T::$markets; }'
		. 'function pg_market_own_minor($minor) { return $minor; }'
		. 'function pg_market_visitor_price() { return null; }'
		. 'function pg_page_offer_prices($for_member = true) { return $for_member ? array() : T::$offers; }'
		. 'function pg_page_type_live_row($type) { return db_item("SELECT page_id FROM page WHERE page_type = \'" . $type . "\' ORDER BY page_id"); }'
		. 'function pg_sw_page_widgets($page_id) { $out = array(); foreach (T::$widgets[$page_id] ?? array() as $n => $widget) { $out[] = array("id" => $page_id * 10 + $n, "cfg" => $widget["cfg"]); } return $out; }'
		. 'function pg_sw_page_widget($page_id, $type) { foreach (pg_sw_page_widgets($page_id) as $widget) { if ($widget["cfg"]["regionType"] === $type) { return $widget; } } return null; }'
		. 'function pg_sw_widget_pages($type) { $out = array(); foreach (array_keys(T::$widgets) as $id) { if (pg_sw_page_widget($id, $type)) { $out[] = array("page_id" => $id, "page_name" => db_value("SELECT page_name FROM page WHERE page_id = " . $id)); } } return $out; }'
		. 'function _pg_find_system_widget_on_page($page_id, $type) { $widget = pg_sw_page_widget($page_id, $type); return $widget ? array("cfg" => $widget["cfg"], "product_group_id" => $widget["cfg"]["group"] ?? 0) : null; }'
		. 'function pg_sw_catalog_detail_page_name($id = 0) { return (string) db_value("SELECT page_name FROM page WHERE page_id = " . (int) $id); }'
		. 'function pg_page_tree_json($page_id) { if (isset(T::$trees[$page_id])) { return json_encode(T::$trees[$page_id]); } $refs = array(); foreach (pg_sw_page_widgets($page_id) as $widget) { $refs[] = array("type" => "shared_ref", "props" => array("sharedId" => $widget["id"])); } return json_encode(array("type" => "root", "children" => $refs)); }';

	$functions = array('pg_sitemap_list_widgets', 'get_sitemap_info', 'get_catalog_items_for_sitemap', '_pg_sw_calendars', '_pg_sw_calendar_event_page_id', 'pg_product_price_shown');

	foreach (array('sitemap_calendar_events', 'site_records') as $file) {
		preg_match_all('/^function (pg_[a-z_]+)\(/m', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'), $found);
		$functions = array_merge($functions, $found[1]);
	}

	foreach ($functions as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

// A layout tree of one widget that prints some values: value => the binding
// that shows it at times only, '' for everybody.
function site_records_tree($tokens)
{
	$children = array();

	foreach ($tokens as $token => $flag) {
		$children[] = array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => $flag)), 'children' => array(
			array('type' => 'semantic', 'props' => array('_bindings' => array('text' => $token)), 'children' => array())));
	}

	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

/**
 * A shop and two calendars. Groups: 1 the top, 2 bikes (browse), 3 a variant
 * set, 4 switched off, 5 under 4, 6 helmets (browse). Products: 1 in bikes, 2
 * in bikes but switched off, 3 in no group, 4 in the group switched off, 5 in
 * the variant set, 6 in helmets, 7 in bikes and helmets. Page 30 is a classic
 * catalog of bikes opening on 31; page 40 a designed one of the whole shop
 * opening on 41, 42 the home page's. Folder 2 is closed. Calendars: page 10,
 * designed, of both, opening on 11; page 20, classic, of calendar 1, opening
 * on 21. Event 1 and 2 in calendar 1, 3 in 2, 4 in 1 and not published, 5 in
 * none, 6 repeats.
 */
function site_records_site($change = '')
{
	site_records_load();

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE config (additional_sitemap_content TEXT);
		INSERT INTO config VALUES ('');
		CREATE TABLE folder (folder_id INTEGER, folder_archived INTEGER);
		INSERT INTO folder VALUES (1, 0), (2, 0), (3, 1);
		CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER, page_home TEXT DEFAULT 'no', page_timestamp INTEGER DEFAULT 1796083200,
			page_type TEXT, canonical_url TEXT DEFAULT '', sitemap INTEGER, noindex INTEGER DEFAULT 0, layout_type TEXT DEFAULT 'system');
		INSERT INTO page (page_id, page_name, page_folder, page_type, sitemap) VALUES (10, 'whats-on', 1, 'standard', 1), (11, 'event', 1, 'standard', 0),
			(20, 'calendar', 1, 'calendar view', 1), (21, 'calendar-event', 1, 'calendar event view', 1), (30, 'bikes & more', 1, 'catalog', 1), (31, 'bike', 1, 'catalog detail', 1),
			(40, 'shop', 1, 'standard', 1), (41, 'product', 1, 'standard', 0), (42, 'home', 1, 'standard', 1), (50, 'staff', 2, 'standard', 1);
		UPDATE page SET page_home = 'yes' WHERE page_id = 42;
		CREATE TABLE catalog_pages (page_id INTEGER, product_group_id INTEGER, catalog_detail_page_id INTEGER);
		INSERT INTO catalog_pages VALUES (30, 2, 31);
		CREATE TABLE product_groups (id INTEGER, parent_id INTEGER, enabled INTEGER, display_type TEXT, address_name TEXT, timestamp INTEGER);
		INSERT INTO product_groups VALUES (1, 0, 1, 'browse', 'all', 1796083100), (2, 1, 1, 'browse', 'bikes', 1796083101), (3, 2, 1, 'select', 'colours', 1796083102),
			(4, 1, 0, 'browse', 'old', 1796083103), (5, 4, 1, 'browse', 'older', 1796083104), (6, 1, 1, 'browse', 'helmets', 1796083105);
		CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, price INTEGER, selection_type TEXT DEFAULT 'checkbox', enabled INTEGER, address_name TEXT, timestamp INTEGER);
		INSERT INTO products (id, name, short_description, price, enabled, address_name, timestamp) VALUES (1, 'B-1', 'City bike', 1000, 1, 'city-bike', 1796083201), (2, 'B-2', 'Old bike', 2000, 0, 'old-bike', 1796083202),
			(3, 'B-3', 'Loose bike', 3000, 1, 'loose', 1796083203), (4, 'B-4', 'Hidden bike', 4000, 1, 'hidden', 1796083204), (5, 'B-5', 'Red bike', 5000, 1, 'red', 1796083205),
			(6, 'H-6', 'Helmet', 6000, 1, 'helmet', 1796083206), (7, 'H-7', '', 7000, 1, 'both', 1796083207);
		CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER);
		INSERT INTO products_groups_xref VALUES (1, 2), (2, 2), (4, 4), (5, 3), (6, 6), (7, 2), (7, 6);
		CREATE TABLE calendars (id INTEGER, name TEXT);
		INSERT INTO calendars VALUES (1, 'Markets'), (2, 'Workshops');
		CREATE TABLE calendar_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		INSERT INTO calendar_views_calendars_xref VALUES (20, 1);
		CREATE TABLE calendar_event_views_calendars_xref (page_id INTEGER, calendar_id INTEGER);
		INSERT INTO calendar_event_views_calendars_xref VALUES (21, 1), (21, 2);
		CREATE TABLE calendar_view_pages (page_id INTEGER, calendar_event_view_page_id INTEGER);
		INSERT INTO calendar_view_pages VALUES (20, 21);
		CREATE TABLE calendar_events (id INTEGER, name TEXT, short_description TEXT DEFAULT '', location TEXT DEFAULT '', start_time TEXT DEFAULT '2027-03-01 10:00:00', end_time TEXT DEFAULT '2027-03-01 12:00:00',
			all_day INTEGER DEFAULT 0, show_start_time INTEGER DEFAULT 1, show_end_time INTEGER DEFAULT 1, published INTEGER, last_modified_timestamp INTEGER, recurrence INTEGER DEFAULT 0, recurrence_number INTEGER DEFAULT 0, recurrence_type TEXT DEFAULT '');
		INSERT INTO calendar_events (id, name, location, published, last_modified_timestamp) VALUES (1, 'Fair', 'Hall', 1, 1796083203), (2, 'Market', '', 1, 1796083202), (3, 'Class', 'Room', 1, 1796083201), (4, 'Draft', 'Room', 0, 1796083200), (5, 'Loose', 'Room', 1, 1796083200), (6, 'Weekly', 'Yard', 1, 1796083199);
		UPDATE calendar_events SET recurrence = 1, recurrence_number = 5, recurrence_type = 'week' WHERE id = 6;
		CREATE TABLE calendar_events_calendars_xref (calendar_event_id INTEGER, calendar_id INTEGER);
		INSERT INTO calendar_events_calendars_xref VALUES (1, 1), (2, 1), (3, 2), (4, 1), (6, 1);
		CREATE TABLE calendar_event_exceptions (calendar_event_id INTEGER, recurrence_number INTEGER);
		CREATE TABLE shared_components (id INTEGER, tree_json TEXT);");

	if ($change !== '') {
		$pdo->exec($change);
	}

	PgTestSiteRecords::$pdo = $pdo;
	PgTestSiteRecords::$off = array();
	PgTestSiteRecords::$offers = array();
	PgTestSiteRecords::$markets = false;
	PgTestSiteRecords::$trees = array();
	PgTestSiteRecords::$widgets = array(
		10 => array(array('cfg' => array('regionType' => 'calendar_view', 'calendar_ids' => array(), 'event_page_id' => 11))),
		11 => array(array('cfg' => array('regionType' => 'calendar_event_view', 'calendar_ids' => array()))),
		40 => array(array('cfg' => array('regionType' => 'catalog_listing', 'detail_page_id' => 41))),
		41 => array(array('cfg' => array('regionType' => 'catalog_item_view'))),
		42 => array(array('cfg' => array('regionType' => 'catalog_listing', 'detail_page_id' => 41))),
	);
	site_records_design(11, site_records_tree(array('__event_title' => 'event_found', '__event_date_range' => 'event_found', '__event_location' => 'has_location')));
	site_records_design(41, site_records_tree(array('__short_description' => '', '__price_formatted' => '')));
}

// The layout of the first widget of a page.
function site_records_design($page_id, $tree)
{
	PgTestSiteRecords::$pdo->exec("DELETE FROM shared_components WHERE id = " . ($page_id * 10));
	PgTestSiteRecords::$pdo->exec("INSERT INTO shared_components VALUES (" . ($page_id * 10) . ", '" . str_replace("'", "''", json_encode($tree)) . "')");
}

// The sites whose sitemap is compared: name => what differs from the first.
function site_records_sites()
{
	return array(
		'as built' => array('', null),
		'the detail pages closed' => array('UPDATE page SET page_folder = 2 WHERE page_id IN (11, 21, 31, 41);', null),
		'the catalogs closed' => array('UPDATE page SET page_folder = 2 WHERE page_id IN (10, 20, 30, 40);', null),
		'no site map switch, or noindex' => array('UPDATE page SET sitemap = 0 WHERE page_id IN (21, 31, 40); UPDATE page SET noindex = 1 WHERE page_id IN (11);', null),
		'the group of the catalog off' => array('UPDATE product_groups SET enabled = 0 WHERE id = 2;', null),
		'no group chosen' => array('UPDATE catalog_pages SET product_group_id = 0;', null),
		'the shop off' => array('', function () {
			PgTestSiteRecords::$off = array('catalog_listing');
		}),
		'the calendars off' => array('', function () {
			PgTestSiteRecords::$off = array('calendar_event_view');
		}),
		'a detail page of its own group' => array('', function () {
			PgTestSiteRecords::$widgets[41][0]['cfg']['group'] = 6;
		}),
		'no detail page' => array('', function () {
			PgTestSiteRecords::$widgets[40][0]['cfg']['detail_page_id'] = 0;
			PgTestSiteRecords::$widgets[42][0]['cfg']['detail_page_id'] = 0;
		}),
		'dates taken out' => array('INSERT INTO calendar_event_exceptions VALUES (6, 0), (6, 1);', null),
	);
}

// The sitemap.xml of each of those sites.
function site_records_sitemaps()
{
	$out = array();

	foreach (site_records_sites() as $name => $site) {
		site_records_site($site[0]);

		if ($site[1]) {
			$site[1]();
		}

		$info = \PgTestSiteRecordsRun\get_sitemap_info();
		$out[$name] = $info['content'];
	}

	return $out;
}

function test_site_records_sitemap_is_the_same_byte_for_byte()
{
	$held = json_decode((string) file_get_contents(__DIR__ . '/fixtures/site_records/sitemap.json'), true);

	foreach (site_records_sitemaps() as $name => $content) {
		pg_assert_same($held[$name], $content, $name);
	}
}

function site_records_products($ids = array(1, 2, 3, 4, 5, 6, 7))
{
	return \PgTestSiteRecordsRun\pg_site_products_shown($ids);
}

function site_records_events($ids = array(1, 2, 3, 4, 5, 6))
{
	return \PgTestSiteRecordsRun\pg_site_events_shown($ids);
}

function test_site_records_products_on_the_site()
{
	site_records_site();
	$shown = site_records_products();
	ksort($shown);
	pg_assert_same(array(
		1 => array('name' => 'City bike', 'price' => 1000),
		6 => array('name' => 'Helmet', 'price' => 6000),
		7 => array('name' => '', 'price' => 7000),
	), $shown, 'not one switched off, in no group, under a group switched off or only a variant; no SKU for a missing name');
	pg_assert_same(array(), site_records_products(array()), 'nothing asked');

	site_records_site('UPDATE page SET page_folder = 2 WHERE page_id IN (31, 41);');
	pg_assert_same(array(), site_records_products(), 'the product pages in a closed folder');

	site_records_site('UPDATE page SET page_folder = 2 WHERE page_id IN (30, 40, 42);');
	pg_assert_same(array(), site_records_products(), 'the catalog pages in a closed folder');

	site_records_site();
	PgTestSiteRecords::$off = array('catalog_listing');
	pg_assert_same(array(), site_records_products(), 'the shop switched off');

	site_records_site("DELETE FROM page WHERE page_id = 30;");
	PgTestSiteRecords::$widgets[41][0]['cfg']['group'] = 6;
	pg_assert_same(array(6, 7), array_keys(site_records_products()), 'the product page answers for its own group');
}

function test_site_records_price_every_visitor_sees()
{
	$price = function () {
		$shown = site_records_products(array(6));

		return $shown[6];
	};

	site_records_site("UPDATE products SET selection_type = 'donation' WHERE id = 6;");
	pg_assert_same(array('name' => 'Helmet', 'price' => null), $price(), 'a donation has no price');

	site_records_site();
	PgTestSiteRecords::$offers = array(6 => 5000);
	pg_assert_same(null, $price()['price'], 'an offer runs on it');

	site_records_site();
	PgTestSiteRecords::$markets = true;
	pg_assert_same(null, $price()['price'], 'markets are on');

	site_records_site();
	site_records_design(41, site_records_tree(array('__short_description' => '')));
	pg_assert_same(null, $price()['price'], 'the page prints no price');

	site_records_site();
	site_records_design(41, site_records_tree(array('__price_formatted' => 'visitor_signed_in')));
	pg_assert_same(null, $price()['price'], 'the page prints it at times only');

	site_records_site();
	PgTestSiteRecords::$trees = array(41 => array('type' => 'root', 'children' => array(array('type' => 'semantic', 'props' => array('_bindings' => array('show_if' => '__signed_in')),
		'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => 410)))))));
	pg_assert_same(null, $price()['price'], 'the widget stands under a condition of the page');

	site_records_site("DELETE FROM page WHERE page_id IN (40, 42); UPDATE catalog_pages SET product_group_id = 1;");
	pg_assert_same(6000, $price()['price'], 'a classic product page');

	site_records_site("DELETE FROM page WHERE page_id IN (40, 42); UPDATE catalog_pages SET product_group_id = 1; UPDATE page SET layout_type = 'custom' WHERE page_id = 31;");
	pg_assert_same(null, $price()['price'], 'a classic page with a template of its own');
}

function test_site_records_events_on_the_site()
{
	$at = array('start_time' => '2027-03-01 10:00:00', 'end_time' => '2027-03-01 12:00:00');

	site_records_site();
	$shown = site_records_events();
	ksort($shown);
	pg_assert_same(array(
		1 => array('name' => 'Fair', 'location' => 'Hall') + $at,
		2 => array('name' => 'Market', 'location' => '') + $at,
		3 => array('name' => 'Class', 'location' => 'Room') + $at,
		6 => array('name' => 'Weekly', 'location' => 'Yard', 'start_time' => null, 'end_time' => null),
	), $shown, 'not one that is not published or in no calendar; no date of a repeated one');

	site_records_site('UPDATE page SET page_folder = 2 WHERE page_id IN (10, 20);');
	pg_assert_same(array(), site_records_events(), 'the calendar pages in a closed folder');

	site_records_site('UPDATE page SET page_folder = 2 WHERE page_id = 20;');
	site_records_design(11, site_records_tree(array('__event_title' => 'event_found', '__event_start_date' => '')));
	$shown = site_records_events(array(1));
	pg_assert_same(array('name' => 'Fair', 'location' => null, 'start_time' => '2027-03-01', 'end_time' => null), $shown[1], 'what the page prints alone');

	site_records_site('UPDATE calendar_events SET show_end_time = 0 WHERE id = 1; UPDATE calendar_events SET all_day = 1 WHERE id = 2;');
	$shown = site_records_events(array(1, 2));
	pg_assert_same(array('2027-03-01 10:00:00', '2027-03-01'), array($shown[1]['start_time'], $shown[1]['end_time']), 'an hour the page hides');
	pg_assert_same('2027-03-01', $shown[2]['start_time'], 'a whole day');

	site_records_site();
	PgTestSiteRecords::$off = array('calendar_event_view');
	pg_assert_same(array(), site_records_events(), 'Calendars switched off');
}

function test_site_records_cost_the_same_for_many()
{
	$many = '';

	for ($id = 100; $id < 1100; $id++) {
		$many .= "INSERT INTO products (id, name, short_description, price, enabled, address_name, timestamp) VALUES (" . $id . ", 'M', 'Many', 100, 1, 'm" . $id . "', 1);
			INSERT INTO products_groups_xref VALUES (" . $id . ", 6);
			INSERT INTO calendar_events (id, name, published, last_modified_timestamp) VALUES (" . $id . ", 'Many', 1, 1);
			INSERT INTO calendar_events_calendars_xref VALUES (" . $id . ", 1);";
	}

	site_records_site('BEGIN;' . $many . 'COMMIT;');

	foreach (array('site_records_products', 'site_records_events') as $ask) {
		PgTestSiteRecords::$queries = 0;
		pg_assert_same(1, count($ask(array(100))));
		$one = PgTestSiteRecords::$queries;

		PgTestSiteRecords::$queries = 0;
		pg_assert_same(1000, count($ask(range(100, 1099))));
		pg_assert_same($one, PgTestSiteRecords::$queries, $ask);
	}
}
