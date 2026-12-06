<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the characters a region name may hold: the name is written
 * between <cregion> or <dregion> tags and the page reads it back from there,
 * so a character the page's reading cuts is refused on a new or changed
 * name (pg_region_name_refusal()), while a stored name keeps saving.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/common_region_form.php');

// The expressions get_page_content.php reads the tags with; the test below
// checks that the page still uses them.
define('REGION_NAME_TAG_TEST_CREGION', '/<cregion>.*?<\/cregion>/i');
define('REGION_NAME_TAG_TEST_DREGION', '/<dregion(.*?)>(.*?)<\/dregion>/i');

/**
 * The names the page reads back from content holding the region's tag,
 * written as the region screens show it ('<cregion>' . $name . '</cregion>').
 */
function region_name_tag_test_read_back($name)
{
	$content = '<p>Before</p><cregion>' . $name . '</cregion><p>Between</p><dregion>' . $name . '</dregion><p>After</p>';

	preg_match_all(REGION_NAME_TAG_TEST_CREGION, $content, $regions);
	preg_match_all(REGION_NAME_TAG_TEST_DREGION, $content, $dregions, PREG_SET_ORDER);

	return array(
		'cregion' => isset($regions[0][0]) ? strip_tags($regions[0][0]) : null,
		'dregion' => isset($dregions[0][2]) ? $dregions[0][2] : null,
	);
}

function test_region_name_tag_page_reads_the_tags_as_the_test_does()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("preg_match_all('" . REGION_NAME_TAG_TEST_CREGION . "', \$content, \$regions);", $page, 'common and designer region tags');
	pg_assert_contains("array_map('strip_tags', \$regions[0])", $page, 'the name is the tag with its tags stripped');
	pg_assert_contains("preg_match_all('" . REGION_NAME_TAG_TEST_DREGION . "', \$content, \$dregions, PREG_SET_ORDER);", $page, 'dynamic region tags');
}

function test_region_name_tag_round_trip_per_character()
{
	foreach (array('a>b', 'a&b', 'a"b', "a'b", 'Header & Footer', 'x -> y') as $name) {
		pg_assert_same(array('cregion' => $name, 'dregion' => $name), region_name_tag_test_read_back($name), $name . ' comes back whole');
	}

	$cut = region_name_tag_test_read_back('top<nav');
	pg_assert_same('top', $cut['cregion'], 'a "<" cuts the common region name');
}

function test_region_name_refusal_refuses_a_new_name_with_lt()
{
	$message = lang('A region name cannot contain "<": the page would not find the region.');

	pg_assert_same($message, pg_region_name_refusal('top<nav', false), 'create');
	pg_assert_same($message, pg_region_name_refusal('<', false), 'the character alone');
	pg_assert_same($message, pg_region_name_refusal('top<nav', false, 'top'), 'a rename onto it');
	pg_assert_same($message, pg_region_name_refusal('a<c', false, 'a<b'), 'a changed name that still holds it');
}

function test_region_name_refusal_keeps_a_stored_name_with_lt()
{
	pg_assert_same('', pg_region_name_refusal('top<nav', false, 'top<nav'), 'the stored name saves untouched');
}

function test_region_name_refusal_allows_what_comes_back_whole()
{
	foreach (array('a>b', 'a&b', 'a"b', "a'b", 'Header & Footer') as $name) {
		pg_assert_same('', pg_region_name_refusal($name, false), $name);
	}
}

function test_region_name_refusal_keeps_the_shared_checks_first()
{
	pg_assert_same(lang('Name is required.'), pg_region_name_refusal('', false));
	pg_assert_same(lang('The name that you entered is already in use, so please enter a different name.'), pg_region_name_refusal('top<nav', true, 'other'));
	pg_assert_same(lang('The name that you entered is already in use, so please enter a different name.'), pg_region_name_refusal('Footer', true));
	pg_assert_same(pg_region_form_name_refusal(str_repeat('a', 101), false), pg_region_name_refusal(str_repeat('a', 101), false));
}

function test_region_name_refusal_is_used_by_the_region_callers_only()
{
	$region_callers = array(
		'add_common_region.php', 'edit_common_region.php',
		'add_designer_region.php', 'edit_designer_region.php',
		'add_dynamic_region.php', 'edit_dynamic_region.php',
		'includes/fn/region_list.php', 'includes/api/resources/design_dialogs_regions.php',
	);

	foreach ($region_callers as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_region_name_refusal(', $code, $file);
		pg_assert_false(strpos($code, 'pg_region_form_name_refusal(') !== false, $file . ' calls the regions\' own check only');
	}

	foreach (array('add_custom_style.php', 'includes/forms/custom_style_form.php') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_false(strpos($code, 'pg_region_name_refusal(') !== false, $file . ' keeps the style names as they are');
	}
}
