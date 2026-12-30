<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address the writers of record links give a record whose page
 * also carries a product list that opens its groups, or a product detail
 * widget: that widget reads the last part of the address, so the record's
 * name answers 404 there and the link names its reference code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the stand-ins answer from: the widgets of each page by its id.
class PgTestRecordLink
{
	public static $pages = array();
	public static $last_id = 100;
}

// The product's functions over stand-ins for the database: form 7 has pretty
// addresses on and one record, Hamlet with the code AB12; page 5 is the list.
function record_link_test_functions()
{
	if (function_exists('PgTestRecordLinkRun\pg_sw_list_detail_target')) {
		return;
	}

	eval('namespace PgTestRecordLinkRun; use \PgTestRecordLink as S;'
		. 'const PATH = "/";'
		. 'function e($value) { return $value; }'
		. 'function defined($name) { return $name === "PATH"; }'
		. 'function function_exists($name) { return false; }'
		. 'function pg_sw_page_widgets($page_id) { return isset(S::$pages[$page_id]) ? S::$pages[$page_id] : array(); }'
		. 'function pg_sw_page_widget($page_id, $type, $match = null) { foreach (pg_sw_page_widgets($page_id) as $w) {'
		. '    if ($w["cfg"]["regionType"] === $type && ($match === null || $match($w["cfg"]))) return $w; } return null; }'
		. 'function pg_sw_form_widget_form_page_id($cfg) { return \pg_sw_form_widget_form_page_id($cfg); }'
		. 'function pg_sw_form_list_types() { return array("form_list_view"); }'
		. 'function pg_sw_form_pretty_urls($form_page_id) { return $form_page_id === 7; }'
		. 'function pg_sw_catalog_reads_segment($widgets) { return \pg_sw_catalog_reads_segment($widgets, function ($id) { return $id === 7; }); }'
		. 'function pg_sw_form_widget_public($cfg) { return true; }'
		. 'function pg_preview_as_page_view_access($page_id, $folder, $guest) { return true; }'
		. 'function pg_sw_record_view_filters($cfg) { return array(); }'
		. 'function pg_sw_record_passes_filters($form, $filters, $id, $page) { return true; }'
		. 'function pg_sw_record_by_address($form, $name) { return $name === "hamlet" ? array("id" => 1, "reference_code" => "AB12", "address_name" => "hamlet") : null; }'
		. 'function pg_sw_record_url($page, $code, $name, $pretty, $base = null) { return \pg_sw_record_url($page, $code, $name, $pretty, "/"); }'
		. 'function pg_designer_not_binned_sql($column) { return " AND $column NOT IN (99)"; }'
		. 'function pg_page_name_for_link($page_id) { return "play"; }'
		. 'function pg_sw_live_page_name($page_id) { return "play"; }'
		. 'function db_value($sql) { return null; }'
		. 'function db_item($sql) { return array("page_name" => "play", "page_folder" => 1); }'
		. pg_test_function_source('pg_sw_record_named_on_page')
		. pg_test_function_source('pg_sw_list_detail_target')
		. pg_test_function_source('pg_sw_route_record_address'));
}

// A record page of its own for each case, as the functions keep their
// answers by page; $beside is the catalog widget's settings, null for none.
function record_link_test_page($beside)
{
	record_link_test_functions();
	$id = ++PgTestRecordLink::$last_id;
	PgTestRecordLink::$pages[$id] = array(array('cfg' => array('regionType' => 'form_item_view', 'custom_form_page_id' => 7)));
	if ($beside !== null) {
		PgTestRecordLink::$pages[$id][] = array('cfg' => $beside);
	}
	return $id;
}

function record_link_test_cases()
{
	return array(
		'the record alone'        => array(null, true),
		'a list without groups'   => array(array('regionType' => 'catalog_listing', 'group_navigation' => 'none'), true),
		'a list with sets alone'  => array(array('regionType' => 'catalog_listing', 'group_navigation' => 'variant_sets'), true),
		'a list that drills down' => array(array('regionType' => 'catalog_listing', 'group_navigation' => 'drill_down'), false),
		'a list to group pages'   => array(array('regionType' => 'catalog_listing', 'group_navigation' => 'page'), false),
		'a product detail'        => array(array('regionType' => 'catalog_item_view'), false),
	);
}

function test_record_link_of_a_list_opens()
{
	foreach (record_link_test_cases() as $case => $c) {
		$page_id = record_link_test_page($c[0]);
		$target = \PgTestRecordLinkRun\pg_sw_list_detail_target($page_id, 7);
		pg_assert_same(array('page_name' => 'play', 'pretty' => $c[1]), $target, $case);
	}
}

// A record's name under the list's own address is sent on to an address that
// opens.
function test_record_name_under_a_list_is_sent_to_an_address_that_opens()
{
	$kept = $_GET;
	$_GET = array();
	$got = array();
	try {
		foreach (record_link_test_cases() as $case => $c) {
			$detail = record_link_test_page($c[0]);
			$list = ++PgTestRecordLink::$last_id;
			PgTestRecordLink::$pages[$list] = array(array('cfg' => array('regionType' => 'form_list_view', 'custom_form_page_id' => 7, 'detail_page_id' => $detail)));
			$got[$case] = \PgTestRecordLinkRun\pg_sw_route_record_address($list, 'hamlet');
		}
	} finally {
		$_GET = $kept;
	}
	foreach (record_link_test_cases() as $case => $c) {
		pg_assert_same($c[1] ? '/play/hamlet' : '/play?r=AB12', $got[$case], $case);
	}
}

// The other writers ask about the page as well, none about the form alone.
function test_record_link_writers_ask_about_the_page()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php';
	$writers = array(
		'pg_sw_record_staff_preview_page_url'  => "pg_sw_record_named_on_page(\$page['page_id'], \$form_page_id)",
		'_render_system_widget_form_item_view' => 'pg_sw_record_named_on_page(_pg_sw_current_page_id(), $custom_form_page_id)',
		'_render_system_widget_my_account'     => 'pg_sw_record_named_on_page($detail_page_id, $detail_form_id)',
		'pg_sw_form_feed_pick'                 => 'pg_sw_record_named_on_page($page_id, $form_page_id)',
		'_pg_sw_list_tree_page'                => "pg_sw_record_named_on_page(\$page['page_id'], \$form_page_id)",
		'pg_ap_record_fields'                  => "pg_sw_record_named_on_page((int) \$record_page['page_id'], (int) \$record_page['form_page_id'])",
	);
	foreach ($writers as $name => $call) {
		$source = pg_test_function_source($name);
		pg_assert_contains($call, $source, $name);
		pg_assert_false(strpos($source, 'pg_sw_form_pretty_urls(') !== false, $name . ' asks about the form alone');
	}
	$files = array(
		'includes/fn/widgets_comments_recent.php' => 'pg_sw_record_named_on_page($page_id, $form_id)',
		'update_search_index.php'                 => 'pg_sw_record_named_on_page($detail_page_id, $form_page_id)',
		'includes/api/resources/forms.php'        => "pg_sw_record_named_on_page((int)\$page['page_id'], \$form_page_id)",
	);
	foreach ($files as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($call, $source, $file);
		pg_assert_false(strpos($source, 'pg_sw_form_pretty_urls(') !== false, $file . ' asks about the form alone');
	}
}
