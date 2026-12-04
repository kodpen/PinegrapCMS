<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the File Manager and Catalogue Manager toolbar
 * (view_folders.php, #explorer_toolbar) is drawn as the shared phone rows:
 * New, the search box and the more menu in the head, every other tool in the
 * scrolling tools row, each part carrying its wide slot place, and the
 * location sized and unanchored for that row below 768 px.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function explorer_toolbar_rows_test_markup()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, '<div id="explorer_toolbar"');
	$end = ($start === false) ? false : strpos($source, '<div id="explorer_filters_bar"', $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the explorer toolbar is found');

	return (($start === false) || ($end === false)) ? '' : (string) substr($source, $start, $end - $start);
}

// The id's offset in the markup, or -1 when it is missing.
function explorer_toolbar_rows_test_at($markup, $id)
{
	$at = strpos($markup, 'id="' . $id . '"');

	return ($at === false) ? -1 : $at;
}

function test_explorer_toolbar_rows_bar_takes_the_shared_classes()
{
	$markup = explorer_toolbar_rows_test_markup();

	pg_assert_contains('<div id="explorer_toolbar" class="pg-toolbar pg-toolbar-rows">', $markup, 'the bar is in rows');
	pg_assert_true(substr_count($markup, '<div class="pg-toolbar-head">') === 1, 'one head row');
	pg_assert_true(substr_count($markup, '<div class="pg-toolbar-tools">') === 1, 'one tools row');
}

function test_explorer_toolbar_rows_head_and_tools_hold_every_control()
{
	$markup = explorer_toolbar_rows_test_markup();
	$tools = (int) strpos($markup, '<div class="pg-toolbar-tools">');

	$head_ids = array('new_menu_wrap', 'explorer_search_wrap', 'explorer_more_wrap');
	$tool_ids = array('explorer_transfer_wrap', 'up_button', 'explorer_breadcrumb', 'explorer_filter_wrap', 'file_scope_wrap', 'explorer_view_group', 'recycle_bin_button');

	$last = -1;

	foreach ($head_ids as $id) {
		$at = explorer_toolbar_rows_test_at($markup, $id);
		pg_assert_true(($at > $last) && ($at < $tools), $id . ' is in the head, in order');
		$last = $at;
	}

	$last = $tools;

	foreach ($tool_ids as $id) {
		$at = explorer_toolbar_rows_test_at($markup, $id);
		pg_assert_true($at > $last, $id . ' is in the tools row, in order');
		$last = $at;
	}
}

function test_explorer_toolbar_rows_parts_keep_the_wide_slot_order()
{
	$markup = explorer_toolbar_rows_test_markup();

	// Each control's slot place from 768 px up: the bar there reads New,
	// import/export and Up, the location (the grow, place 3), the search,
	// the filters, the view switch and the bin, the more menu.
	$places = array(
		'new_menu_wrap' => 1,
		'explorer_search_wrap' => 4,
		'explorer_more_wrap' => 7,
		'explorer_transfer_wrap' => 2,
		'up_button' => 2,
		'explorer_filter_wrap' => 5,
		'file_scope_wrap' => 5,
		'explorer_view_group' => 6,
		'recycle_bin_button' => 6,
	);

	foreach ($places as $id => $place) {
		$at = explorer_toolbar_rows_test_at($markup, $id);
		$open = strrpos(substr($markup, 0, max(0, $at)), '<div class="pg-toolbar-part pg-toolbar-at-');
		$part = ($open === false) ? '' : substr($markup, $open + strlen('<div class="pg-toolbar-part pg-toolbar-at-'), 1);

		pg_assert_true($part === (string) $place, $id . ' takes slot place ' . $place);
	}

	pg_assert_contains('<div id="explorer_breadcrumb" class="pg-toolbar-grow">', $markup, 'the location is the grow');
}

function test_explorer_toolbar_rows_location_fits_the_scrolling_row()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$anchored = strpos($source, '#explorer_breadcrumb { position: relative; }');
	$phone = strpos($source, '#explorer_breadcrumb { display: block; flex: 1 1 auto; min-width: 8rem; position: static; }');

	pg_assert_true($phone !== false, 'the location flexes, keeps 8rem and is no containing block on a phone');
	pg_assert_true(($anchored !== false) && ($phone !== false) && ($phone > $anchored), 'the phone rule comes after the rule it overrides');
	pg_assert_true(preg_match('/@media \(min-width: 768px\) \{\s*#explorer_toolbar:has\(#file_scope_wrap:not\(\.d-none\)\) #explorer_search_wrap/', $source) === 1, 'the search gives up room for the scope menu only from 768 px up');
}

function test_explorer_toolbar_rows_menu_clamp_measures_from_its_box()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('var anchor = menu.offsetParent || wrap;', $source, 'a menu is pulled in from the box it is placed in');
}
