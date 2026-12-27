<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record kinds only the panel's search box finds (menus, calendars,
 * campaign profiles, styles, regions, short links): what each role is
 * answered with, asked of pg_panel_backend_search() itself with a stand-in
 * for the database, and that ws_panel_record_kinds() is the one place that
 * says how they are searched, while the Workspace offers none of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');

// The stored rows of the panel's own kinds: table => rows.
function panel_own_record_kinds_test_rows()
{
	return array(
		'menus' => array(array('id' => '3', 'name' => 'Yıldız menu')),
		'calendars' => array(array('id' => '4', 'name' => 'Yıldız calendar')),
		'email_campaign_profiles' => array(array('id' => '5', 'name' => 'Yıldız profile')),
		'style' => array(
			array('id' => '6', 'name' => 'yildiz-custom', 'style_type' => 'custom'),
			array('id' => '7', 'name' => 'yildiz-system', 'style_type' => 'system'),
			array('id' => '8', 'name' => 'yildiz-none', 'style_type' => ''),
		),
		'cregion' => array(
			array('id' => '9', 'name' => 'yildiz-common', 'cregion_designer_type' => 'no'),
			array('id' => '10', 'name' => 'yildiz-design', 'cregion_designer_type' => 'yes'),
		),
		'login_regions' => array(array('id' => '11', 'name' => 'yildiz-login')),
		'short_links' => array(array('id' => '12', 'name' => 'yildiz-link', 'destination_type' => 'url')),
	);
}

// The answer of pg_panel_backend_search() to a viewer: its code run in a
// namespace of its own, where the functions that ask the database or the
// session are the stand-ins below. $modules: the site features switched on.
// Returns results and queries (the queries of the panel's own tables).
function panel_own_record_kinds_test_ask($role, $search, $modules = array('CALENDARS'))
{
	static $ready = false;

	if (!$ready) {
		$ready = true;
		$source = str_replace('exit();', 'return;', pg_test_function_source('pg_panel_backend_search'));
		$shared = var_export(array('order', 'product', 'product_group', 'offer', 'contact', 'user_account', 'form', 'booking', 'file', 'page'), true);

		eval('namespace PanelOwnRecordKindsTest;
			const USER_LOGGED_IN = true;
			const PATH = "/";
			const SOFTWARE_DIRECTORY = "pinegrap";
			class State { public static $role = 0; public static $modules = array(); public static $queries = array(); }
			function validate_user() { return array("id" => 9, "role" => State::$role, "manage_contacts" => true, "manage_emails" => true, "manage_calendars" => true); }
			function pg_panel_search_viewer_gates($user) {
				return \pg_panel_search_chip_gates(array("role" => $user["role"], "calendar" => true, "manage_emails" => true, "calendars_module" => in_array("CALENDARS", State::$modules, true))) + array("content_review" => false);
			}
			function pg_settings_reader($user) { return array("workspace" => false); }
			function pg_settings_link() { return "settings"; }
			function pg_settings_categories_for() { return array(); }
			function pg_settings_tool_groups() { return array(); }
			function pg_list_search_turkish_charset() { return "utf8mb4"; }
			function get_folders_that_user_has_access_to() { return array(); }
			function pg_booking_ready() { return false; }
			function escape($text) { return addslashes($text); }
			function pg_panel_search_match_sql($columns, $search, $turkish = null) { return \pg_panel_search_match_sql($columns, $search, $turkish); }
			function ws_record_module_on($kind) { return ($kind !== "calendar") || in_array("CALENDARS", State::$modules, true); }
			function ws_record_search_scope($kind, $reader) { return in_array($kind, ' . $shared . ', true) ? "" : \ws_record_search_scope($kind, $reader); }
			function db_items($sql) {
				foreach (\panel_own_record_kinds_test_rows() as $table => $rows) {
					if (!preg_match("/FROM " . $table . "\s+WHERE/", $sql)) { continue; }
					State::$queries[$table][] = preg_replace("/\s+/", " ", str_replace($table . ".", "", $sql));
					preg_match_all("/(\w+) AS (\w+)/", $sql, $named, PREG_SET_ORDER);
					$rows = array_filter($rows, function ($row) use ($sql) {
						return !isset($row["cregion_designer_type"]) || (strpos($sql, "cregion_designer_type = \'" . $row["cregion_designer_type"] . "\'") !== false);
					});
					return array_values(array_map(function ($row) use ($named) {
						foreach ($named as $name) { $row += isset($row[$name[1]]) ? array($name[2] => $row[$name[1]]) : array(); }
						return $row;
					}, $rows));
				}
				return array();
			}
			' . $source);
	}

	\PanelOwnRecordKindsTest\State::$role = $role;
	\PanelOwnRecordKindsTest\State::$modules = $modules;
	\PanelOwnRecordKindsTest\State::$queries = array();

	ob_start();
	\PanelOwnRecordKindsTest\pg_panel_backend_search(array('search' => $search), 'backend_search');
	$answer = json_decode(ob_get_clean(), true);

	return array('results' => $answer['results'], 'queries' => \PanelOwnRecordKindsTest\State::$queries);
}

// Each result as one line: type, id, second line, score, address.
function panel_own_record_kinds_test_lines($results)
{
	return array_map(function ($row) {
		return $row['type'] . ' ' . $row['id'] . ' [' . $row['sub'] . '] ' . $row['score'] . ' ' . $row['url'];
	}, $results);
}

function panel_own_record_kinds_test_manager_lines()
{
	return array(
		'calendar 4 [] 60 /pinegrap/edit_calendar.php?id=4',
		'email_campaign 5 [] 60 /pinegrap/edit_email_campaign_profile.php?id=5',
		'short_link 12 [url] 60 /pinegrap/edit_short_link.php?id=12',
	);
}

function test_panel_own_kinds_answer_per_role()
{
	$designer = array(
		'menu 3 [] 60 /pinegrap/edit_menu.php?id=3',
		'calendar 4 [] 60 /pinegrap/edit_calendar.php?id=4',
		'email_campaign 5 [] 60 /pinegrap/edit_email_campaign_profile.php?id=5',
		'style 6 [] 60 /pinegrap/edit_custom_style.php?id=6',
		'style 7 [] 60 /pinegrap/edit_system_style.php?id=7',
		'style 8 [] 60 /pinegrap/view_styles.php',
		'common_region 9 [] 60 /pinegrap/edit_common_region.php?id=9',
		'design_region 10 [] 60 /pinegrap/edit_designer_region.php?id=10',
		'login_region 11 [] 60 /pinegrap/edit_login_region.php?id=11',
		'short_link 12 [url] 60 /pinegrap/edit_short_link.php?id=12',
	);

	foreach (array(0 => $designer, 1 => $designer, 2 => panel_own_record_kinds_test_manager_lines(), 3 => array()) as $role => $expected) {
		pg_assert_same($expected, panel_own_record_kinds_test_lines(panel_own_record_kinds_test_ask($role, 'yildiz')['results']), 'role ' . $role);
	}

	pg_assert_same(array(), panel_own_record_kinds_test_ask(3, 'yildiz')['queries'], 'no table read for a user');
}

function test_panel_own_kinds_calendars_switched_off()
{
	$lines = panel_own_record_kinds_test_lines(panel_own_record_kinds_test_ask(2, 'yildiz', array())['results']);
	pg_assert_same(array_slice(panel_own_record_kinds_test_manager_lines(), 1), $lines, 'no calendar while the feature is off');
}

// The text is matched as typed ("#2024" is part of a name here, no number),
// with the Turkish letters folded, best match first and capped.
function test_panel_own_kinds_queries()
{
	$names = array(
		'menus' => array('name', 'id'), 'calendars' => array('name', 'id'), 'email_campaign_profiles' => array('name', 'id'),
		'style' => array('style_name', 'style_id'), 'cregion' => array('cregion_name', 'cregion_id'),
		'login_regions' => array('name', 'id'), 'short_links' => array('name', 'id'),
	);
	$queries = panel_own_record_kinds_test_ask(0, '#2024 i')['queries'];
	$typed = panel_own_record_kinds_test_ask(0, '#2024')['queries'];
	pg_assert_same(array(), array_diff(array_keys($names), array_keys($queries)), 'every table is asked');

	foreach ($names as $table => $columns) {
		pg_assert_same(($table === 'cregion') ? 2 : 1, count($queries[$table]), $table . ': asked once a kind');

		foreach ($queries[$table] as $sql) {
			pg_assert_contains($columns[0] . " LIKE '%#2024 i%'", $sql, $table);
			pg_assert_contains("CONVERT(" . $columns[0] . " USING utf8mb4), 'İ', 'i')", $sql, $table . ': the Turkish letters folded');
			pg_assert_contains("ORDER BY CASE WHEN " . $columns[0] . " = '#2024 i' THEN 0 WHEN " . $columns[0] . " LIKE '#2024 i%' THEN 1 ELSE 2 END, " . $columns[1] . ' LIMIT 100', $sql, $table . ': best first');
		}

		pg_assert_contains($columns[0] . " LIKE '%#2024%'", $typed[$table][0], $table . ': # belongs to the name');
		pg_assert_contains($columns[0] . " = '#2024' THEN 0", $typed[$table][0], $table . ': ranked as typed');
	}

	pg_assert_contains("name <> ''", $queries['short_links'][0], 'a link with no name is not offered');
}

// Every kind of the panel's box is described once: the shared ones in
// ws_record_kinds(), its own in ws_panel_record_kinds(), with the same parts.
function test_panel_own_kinds_one_list()
{
	$own = ws_panel_record_kinds();
	pg_assert_same(array('menu', 'calendar', 'email_campaign', 'style', 'common_region', 'design_region', 'login_region', 'short_link'), array_keys($own), 'the kinds');
	pg_assert_same(array(), array_intersect(array_keys($own), array_keys(ws_record_kinds())), 'no kind in both lists');

	$shared = array('form' => 'page', 'user' => 'user_account');

	foreach (pg_panel_search_types() as $type) {
		pg_assert_true(isset(ws_searched_record_kind($shared[$type] ?? $type)['search']), $type . ' is searched by a list');
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($own), pg_panel_search_types())), 'each has its place in the order');
	pg_assert_same(array(), ws_searched_record_kind('nope'), 'no such kind');

	foreach ($own as $kind => $entry) {
		pg_assert_same(array('from', 'id', 'title', 'names', 'exact', 'people', 'detail'), array_keys($entry['search']), $kind);
		pg_assert_true(in_array($entry['role'], array(1, 2), true), $kind . ': its role');

		foreach ((array) $entry['address'] as $address) {
			pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . strtok($address, '?')), $kind . ': its screen is there');
		}
	}

	$panel = pg_test_function_source('pg_panel_backend_search');

	foreach (array('menus', 'calendars', 'email_campaign_profiles', 'style', 'cregion', 'login_regions', 'short_links') as $table) {
		pg_assert_same(0, preg_match('/FROM ' . $table . '\b/', $panel), 'the search names no table ' . $table);
	}

	foreach (array($panel, pg_test_function_source('pg_panel_search_address')) as $source) {
		pg_assert_false(strpos($source, 'edit_') !== false, 'nor an edit screen');
	}
}

// They are the panel's own: no list of the Workspace takes one in.
function test_panel_own_kinds_not_in_the_workspace()
{
	$rights = array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars', 'emails', 'designs');
	$viewer = array('id' => 1, 'role' => 0, 'member' => true) + array_fill_keys($rights, true);
	$own = array_keys(ws_panel_record_kinds());

	pg_assert_same(array(), array_intersect($own, array_keys(ws_ref_types($viewer))), 'the search, its # list and the pickers');
	pg_assert_same(array(), array_intersect($own, ws_record_type_keys()), 'the record kinds');
	pg_assert_same(array(), array_intersect($own, ws_tag_type_keys()), 'the tags');
	pg_assert_same(array(), array_intersect($own, ws_customer_types()), 'the customer kinds');

	foreach ($own as $kind) {
		pg_assert_same(array(), ws_ref_search($viewer, $kind, 'yildiz', 8), $kind . ': asked by name, nothing is found');
	}

	foreach (array('ws_ref_types', 'ws_record_type_keys', 'ws_ref_search', 'ws_palette_search', 'ws_api_search') as $function) {
		pg_assert_false(strpos(pg_test_function_source($function), 'ws_panel_record_kinds') !== false, $function . '() does not read the panel\'s list');
	}
}

// Which rows are left out: a screen that would refuse the record.
function test_panel_own_kinds_scope()
{
	$reader = array('id' => 9, 'role' => 2);

	foreach (array('menu', 'calendar', 'style', 'login_region') as $kind) {
		pg_assert_same('', ws_record_search_scope($kind, $reader), $kind . ': every one');
	}

	pg_assert_same(" AND cregion.cregion_designer_type = 'no'", ws_record_search_scope('common_region', $reader));
	pg_assert_same(" AND cregion.cregion_designer_type = 'yes'", ws_record_search_scope('design_region', $reader));
	pg_assert_contains(" AND short_links.name <> ''", ws_record_search_scope('short_link', $reader));

	// What asks the database is read from source.
	$source = pg_test_function_source('ws_record_search_scope');
	pg_assert_contains("pg_schema_has('short_links', 'recycled') ? \" AND short_links.recycled = '0'\"", $source, 'no short link of the Recycle Bin, which its screen refuses');
	pg_assert_contains('pg_profile_flow_left_sql(pg_profile_flow_converted())', $source, 'a profile that is a flow now, only for who may open flows');
}

function test_panel_own_kinds_address_by_column()
{
	pg_assert_same('/p/edit_system_style.php?id=7', ws_record_address('style', 7, '/p/', 'system'));
	pg_assert_same('/p/edit_custom_style.php?id=7', ws_record_address('style', 7, '/p/', 'custom'));
	pg_assert_same('/p/view_styles.php', ws_record_address('style', 7, '/p/', 'other'), 'no edit screen: the list');
	pg_assert_same('/p/edit_menu.php?id=7', ws_record_address('menu', 7, '/p/'));
}
