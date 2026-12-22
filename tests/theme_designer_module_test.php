<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One Theme Designer module (get_theme_designer_module.php): the module id
 * parsed into area, object and module, stored lengths split into amount and
 * unit, the property set every form reads, and the source guards on the
 * endpoint's region queries and its refusal of foreign module ids.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/theme_designer_module.php');

function test_theme_designer_module_parse_plain_areas()
{
	pg_assert_same(array('area' => 'site_wide', 'object' => 'base_object', 'module' => 'site_wide_primary_buttons'), pg_theme_designer_module_parse('site_wide_primary_buttons'), 'site wide keeps its name');
	pg_assert_same(array('area' => 'sidebar', 'object' => 'base_object', 'module' => '_background_borders_and_spacing'), pg_theme_designer_module_parse('sidebar_background_borders_and_spacing'), 'area cut off');
	pg_assert_same(array('area' => 'page_content', 'object' => 'r1c2', 'module' => '_text'), pg_theme_designer_module_parse('page_content_r1c2_text'), 'row and column object');
	pg_assert_same(array('area' => '', 'object' => 'base_object', 'module' => 'body'), pg_theme_designer_module_parse('body'), 'body');
}

function test_theme_designer_module_parse_regions()
{
	pg_assert_same(array('area' => 'ad_region', 'object' => 'banner', 'module' => '_ad_region_menu_item'), pg_theme_designer_module_parse('ad_region_banner_ad_region_menu_item'), 'ad region');
	pg_assert_same(array('area' => 'ad_region', 'object' => 'top_ads', 'module' => '_links_hover'), pg_theme_designer_module_parse('ad_region_top_ads_links_hover'), 'ad region with an underscore');
	pg_assert_same(array('area' => 'menu_region', 'object' => 'main', 'module' => '_menu_region_layout'), pg_theme_designer_module_parse('menu_region_main_menu_region_layout'), 'menu region');
}

// A region named "menu" made the module id lose its module part too
// (menu_region_menu_menu_region_menu_item became "__item"), so its Menu Item
// opened the region's base form.
function test_theme_designer_module_parse_region_named_like_a_module()
{
	pg_assert_same(array('area' => 'menu_region', 'object' => 'menu', 'module' => '_menu_region_menu_item'), pg_theme_designer_module_parse('menu_region_menu_menu_region_menu_item'), 'menu region called menu');
	pg_assert_same(array('area' => 'ad_region', 'object' => 'menu', 'module' => '_ad_region_menu_item_hover'), pg_theme_designer_module_parse('ad_region_menu_ad_region_menu_item_hover'), 'ad region called menu');
	pg_assert_same(array('area' => 'ad_region', 'object' => 'MENU', 'module' => '_ad_region_menu'), pg_theme_designer_module_parse('ad_region_MENU_ad_region_menu'), 'case kept');
}

// The object went into element ids and onclick handlers unescaped.
function test_theme_designer_module_parse_refuses_foreign_characters()
{
	pg_assert_same(null, pg_theme_designer_module_parse('ad_region_x"><script>alert(1)</script>_text'), 'markup');
	pg_assert_same(null, pg_theme_designer_module_parse("menu_region_a');alert(1);//_menu_region_layout"), 'script');
	pg_assert_same(null, pg_theme_designer_module_parse('sidebar text'), 'space');
	pg_assert_same(array('area' => '', 'object' => 'base_object', 'module' => ''), pg_theme_designer_module_parse(''), 'empty id opens the default form');
}

function test_theme_designer_split_length()
{
	pg_assert_same(array('12', 'px'), pg_theme_designer_split_length('12px'), 'px');
	pg_assert_same(array('1.5', 'em'), pg_theme_designer_split_length('1.5em'), 'em');
	pg_assert_same(array('100', '%'), pg_theme_designer_split_length('100%'), 'percent');
	pg_assert_same(array('', ''), pg_theme_designer_split_length(''), 'blank');
	pg_assert_same(array('auto', ''), pg_theme_designer_split_length('auto'), 'no unit');
}

// The amount was put into a pattern unquoted: "1(px" failed to compile and
// the unit came back null.
function test_theme_designer_split_length_pattern_characters()
{
	pg_assert_same(array('1(', 'px'), pg_theme_designer_split_length('1(px'), 'parenthesis');
	pg_assert_same(array('50/2', 'em'), pg_theme_designer_split_length('50/2em'), 'slash');
}

function test_theme_designer_module_properties_fill_missing()
{
	$properties = pg_theme_designer_module_properties(array('width' => '50%', 'font_family' => null));

	pg_assert_same('50%', $properties['width'], 'stored value kept');
	pg_assert_same('', $properties['font_family'], 'null blank');
	pg_assert_same('', $properties['shadow_color'], 'missing blank');
	pg_assert_same('', $properties['previous_and_next_buttons_toggle'], 'region property blank');
	pg_assert_same('', pg_theme_designer_module_properties(null)['advanced_styling'], 'no properties at all');
}

// Every property the module form reads is in the set.
function test_theme_designer_module_properties_cover_the_form()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_theme_designer_module.php');
	preg_match_all("/\\\$properties\\['([a-z_]+)'\\]/", $source, $matches);
	$filled = pg_theme_designer_module_properties(array());

	foreach (array_unique($matches[1]) as $name) {
		pg_assert_true(array_key_exists($name, $filled), $name . ' is filled');
	}
}

// An ad or menu region's module read every module's rules of the region:
// a module never saved showed (and on save stored) a sibling's values.
function test_theme_designer_module_region_queries_filter_the_module()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_theme_designer_module.php');

	pg_assert_contains("AND (region_type = 'ad') \n                    AND (region_name = ?)\n                    AND (module = ?)", $source, 'ad region by module');
	pg_assert_contains("AND (region_type = 'menu') \n                    AND (region_name = ?)\n                    AND (module = ?)", $source, 'menu region by module');
	pg_assert_contains('$parsed = pg_theme_designer_module_parse($_GET[\'module_id\'] ?? \'\');', $source, 'the id is parsed by the helper');
	pg_assert_contains("output_error(lang('Record not found.'), 404);", substr($source, strpos($source, '$parsed = ')), 'a foreign id is not found');
}
