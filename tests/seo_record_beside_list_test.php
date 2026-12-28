<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the item a designed page names as its own (pg_sw_page_item(),
 * includes/fn/seo.php) where a record view stands beside a product list or a
 * product detail widget: the record's canonical address, a name no record
 * has, and the group or product address that still wins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the stand-ins below answer from: the page's widgets, and whether the
// record form has pretty addresses on.
class PgTestRecordBesideList
{
	public static $widgets = array();
	public static $pretty = true;
	public static $page_id = 0;
}

// pg_sw_page_item() and its helper over a site with the record Hamlet (code
// AB12, form 7), the product groups Plays (3) and Hamlet's namesake "taken"
// (4), and the product "mug".
function seo_record_beside_list_item(array $names, $page, array $get = array(), $pretty = true, $home = false)
{
	if (!function_exists('PgTestRecordBesideListRun\pg_sw_page_item')) {
		eval('namespace PgTestRecordBesideListRun; use \PgTestRecordBesideList as S;'
			. 'const PATH = "/";'
			. 'function e($value) { return $value; }'
			. 'function pg_sw_page_widgets($page_id) { return S::$widgets; }'
			. 'function _pg_find_system_widget_on_page($page_id, $type) { return \_pg_find_system_widget_in_list(S::$widgets, $type); }'
			. 'function pg_sw_form_pretty_urls($form_page_id) { return S::$pretty; }'
			. 'function pg_sw_record_reads_segment($widgets) { return \pg_sw_record_reads_segment($widgets, function () { return S::$pretty; }); }'
			. 'function pg_sw_catalog_reads_segment($widgets) { return \pg_sw_catalog_reads_segment($widgets, function () { return S::$pretty; }); }'
			. 'function pg_sw_record_comment_context($page_id, $form_id) {'
			. '    $found = isset($_GET["r"]) && ($_GET["r"] === "AB12");'
			. '    return array("custom_form_page_id" => 7, "visible" => $found,'
			. '        "form" => $found ? array("address_name" => "hamlet", "reference_code" => "AB12") : null); }'
			. 'function _pg_catalog_item_resolve_product($group_id) {'
			. '    $mug = (strpos((string) $_GET["page"], "/mug") !== false) || isset($_GET["pid"]);'
			. '    return $mug ? array("id" => 9, "address_name" => "mug", "title" => "Mug", "short_description" => "",'
			. '        "meta_description" => "", "full_description" => "", "image_name" => "") : null; }'
			. 'function db_item($sql) {'
			. '    foreach (array(3 => "plays", 4 => "taken") as $id => $name) {'
			. '        if (strpos($sql, "address_name = \'" . $name . "\'") !== false) {'
			. '            return array("id" => $id, "address_name" => $name, "short_description" => "", "full_description" => "",'
			. '                "name" => $name, "title" => "Group " . $name, "meta_description" => "", "image_name" => ""); } }'
			. '    return null; }'
			. 'function pg_catalog_group_closed($group_id) { return false; }'
			. pg_test_function_source('pg_sw_record_named_on_page')
			. pg_test_function_source('pg_sw_page_item'));
	}

	$configs = array(
		'record'  => array('regionType' => 'form_item_view', 'custom_form_page_id' => 7),
		'none'    => array('regionType' => 'catalog_listing', 'group_navigation' => 'none', 'product_group_id' => 3),
		'groups'  => array('regionType' => 'catalog_listing', 'group_navigation' => 'drill_down', 'product_group_id' => 3),
		'product' => array('regionType' => 'catalog_item_view', 'product_group_id' => 3),
	);
	PgTestRecordBesideList::$widgets = array();
	PgTestRecordBesideList::$pretty = $pretty;

	foreach ($names as $name) {
		PgTestRecordBesideList::$widgets[] = array('id' => count(PgTestRecordBesideList::$widgets) + 1, 'cfg' => $configs[$name]);
	}

	// The function keeps its answers per page: each case is a page of its own.
	PgTestRecordBesideList::$page_id++;
	$kept = $_GET;
	$_GET = array('page' => $page) + $get;

	try {
		$item = \PgTestRecordBesideListRun\pg_sw_page_item(PgTestRecordBesideList::$page_id, 'production', $home);
	} finally {
		$_GET = $kept;
	}

	return is_array($item) ? $item['type'] . ' ' . $item['path'] . $item['query'] : null;
}

// The router puts the record's code in ?r= for a name it knows and an empty
// one for a name it does not.
function test_seo_record_beside_list_is_the_record()
{
	pg_assert_same('record /production/hamlet', seo_record_beside_list_item(array('record', 'none'), 'production/hamlet', array('r' => 'AB12')), 'by its name');
	pg_assert_same('record /production/hamlet', seo_record_beside_list_item(array('none', 'record'), 'production', array('r' => 'AB12')), 'by its code');
	pg_assert_same('record /production?r=AB12', seo_record_beside_list_item(array('record', 'none'), 'production', array('r' => 'AB12'), false), 'pretty addresses off');
	pg_assert_same('record /production/hamlet', seo_record_beside_list_item(array('record'), 'production', array('r' => 'AB12')), 'no product list, as before');
	pg_assert_same(null, seo_record_beside_list_item(array('record', 'none'), 'production'), 'the bare page');
}

function test_seo_record_name_not_found_takes_no_group()
{
	pg_assert_same(null, seo_record_beside_list_item(array('record', 'none'), 'production/taken', array('r' => '')), 'a group of that address');
	pg_assert_same(null, seo_record_beside_list_item(array('record', 'none'), 'production/nobody', array('r' => '')), 'nothing of that address');
}

// A catalog widget that reads the segment answers 404 for the record's name:
// the record's own address there is the one with its code.
function test_seo_record_beside_a_widget_that_reads_the_address()
{
	foreach (array('groups', 'product') as $widget) {
		pg_assert_same('record /production?r=AB12', seo_record_beside_list_item(array('record', $widget), 'production', array('r' => 'AB12')), $widget);
	}

	pg_assert_same('product_group /production/taken', seo_record_beside_list_item(array('record', 'groups'), 'production/taken', array('r' => 'AB12')), 'the group wins');
	pg_assert_same('product /production/mug', seo_record_beside_list_item(array('record', 'product'), 'production/mug', array('r' => 'AB12')), 'the product wins');
	pg_assert_same('product /production/mug', seo_record_beside_list_item(array('record', 'product'), 'production', array('pid' => '9', 'r' => 'AB12')), 'by its id too');
}

function test_seo_list_without_a_record_as_before()
{
	pg_assert_same('product_group /production/taken', seo_record_beside_list_item(array('none'), 'production/taken'), 'a list alone opens the group');
	pg_assert_same('product_group /production/taken', seo_record_beside_list_item(array('record', 'none'), 'production/taken', array(), false), 'no pretty record names');
	pg_assert_same(null, seo_record_beside_list_item(array('groups'), 'production/plays'), 'the list\'s own group');
	pg_assert_same(null, seo_record_beside_list_item(array('groups', 'product'), 'production/mug'), 'the list before the product view');
	pg_assert_same('product_group /?cat=taken', seo_record_beside_list_item(array('record', 'none'), 'production', array('cat' => 'taken'), true, true), 'the home page\'s ?cat=');
}

// sitemap.xml lists a record under the address its page names as canonical.
function test_seo_record_sitemap_asks_the_same_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
	pg_assert_contains('$pretty = pg_sw_record_named_on_page($detail_page_id, $form_page_id);', $source);
	$rule = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_records.php');
	pg_assert_contains("'groups_shut' => \$host_is_home || pg_sw_record_reads_segment(pg_sw_page_widgets(\$host_id)),", $rule, 'and lists no group the page answers 404 for');
	pg_assert_contains("pg_sitemap_widget_catalog_item_target(\$item, \$catalog['groups_shut'])", $rule);
	pg_assert_contains('pg_site_widget_catalog_item_target($catalog, $catalog_item)', $source);
}
