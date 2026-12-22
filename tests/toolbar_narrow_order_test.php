<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the shared admin screen toolbar wraps on narrow screens at the
 * position its controls take in the markup: the location and the search keep
 * full-width lines but no `order`, an empty spacer is hidden instead of taking
 * a line, a bar in rows is a head row and a tools row that never wrap (the
 * tools scrolling sideways, a menu in them anchored to the bar), `order`
 * only from 768 px up, and the File/Catalog Manager carries no phone order
 * of its own, so Tab and screen readers follow the rows as drawn.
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

function toolbar_narrow_order_test_shared_block()
{
	$source = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$anchor = strpos($source, '.btn-text.theme-secondary.active {');
	$start = $anchor === false ? false : strpos($source, '@media (max-width: 767.98px) {', $anchor);

	pg_assert_true($start !== false, 'shared toolbar narrow block exists');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}", $start);

	return (string) substr($source, $start, $end === false ? 1200 : $end - $start);
}

function test_toolbar_narrow_order_shared_rules_keep_markup_order()
{
	$block = toolbar_narrow_order_test_shared_block();

	pg_assert_true(strpos($block, 'order:') === false, 'location and search are not reordered');
	pg_assert_true(preg_match('/\.pg-toolbar-grow,\s*\.pg-toolbar-search\s*\{[^}]*flex: 1 1 100%/', $block) === 1, 'location and search keep a full-width line');
	pg_assert_true(preg_match('/\.pg-toolbar-grow:empty\s*\{\s*display: none;\s*\}/', $block) === 1, 'an empty spacer takes no line');
}

function test_toolbar_narrow_order_bar_in_rows_on_a_phone()
{
	$block = toolbar_narrow_order_test_shared_block();

	pg_assert_true(preg_match('/\.pg-toolbar-head\s*\{[^}]*flex-wrap: nowrap/', $block) === 1, 'the head row never wraps');
	pg_assert_true(preg_match('/\.pg-toolbar-tools\s*\{[^}]*flex-wrap: nowrap[^}]*overflow-x: auto[^}]*scrollbar-width: none/', $block) === 1, 'the tools row scrolls sideways with no scrollbar');
	pg_assert_true(preg_match('/\.pg-toolbar-tools \.pg-menu-wrap,\s*#button_bar \.pg-toolbar-tools \.pg-menu-wrap\s*\{\s*position: static;\s*\}/', $block) === 1, 'a menu in the tools row is not clipped by it');
	pg_assert_true(preg_match('/\.pg-toolbar-rows\s*\{\s*position: relative;\s*\}/', $block) === 1, 'the bar anchors that menu');
}

function test_toolbar_narrow_order_wide_bar_keeps_its_slot_places()
{
	$source = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$start = strpos($source, '@media (min-width: 768px) {', (int) strpos($source, '.pg-toolbar-grow:empty { display: none; }'));
	$block = ($start === false) ? '' : (string) substr($source, $start, (int) strpos($source, "\n}", $start) - $start);

	pg_assert_true(preg_match('/\.pg-toolbar-rows :is\(\.pg-toolbar-head, \.pg-toolbar-tools\)\s*\{\s*display: contents;\s*gap: inherit;\s*\}/', $block) === 1, 'the rows dissolve on a wide screen and pass the bar\'s gap on');
	pg_assert_contains('.pg-toolbar-rows { reading-flow: flex-visual; }', $block, 'Tab follows the drawn order where known');
	foreach (array(1, 2, 4, 5, 6, 7) as $at) {
		pg_assert_contains('.pg-toolbar-rows .pg-toolbar-at-' . $at . ' > * { order: ' . $at . '; }', $block, 'slot place ' . $at);
	}
	pg_assert_contains('.pg-toolbar-rows .pg-toolbar-grow { order: 3; }', $block, 'the grow between the clusters');
}

function test_toolbar_narrow_order_minified_rules_keep_markup_order()
{
	$min = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.min.css');

	pg_assert_true(preg_match('/\.pg-toolbar-search\s*\{\s*order:/', $min) !== 1, 'minified search is not reordered');
	pg_assert_true(preg_match('/\.pg-toolbar-grow:empty\s*\{\s*display:\s*none;?\s*\}/', $min) === 1, 'minified empty spacer is hidden');
}

function test_toolbar_narrow_order_file_manager_has_no_phone_order()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	foreach (array('#new_menu_wrap', '#explorer_transfer_wrap', '#up_button', '#explorer_filter_wrap', '#file_scope_wrap', '#explorer_view_group', '#recycle_bin_button', '#explorer_more_wrap') as $id) {
		pg_assert_true(preg_match('/' . preg_quote($id, '/') . '\s*\{[^}]*order:/', $source) !== 1, $id . ' is not reordered');
	}
}

function test_toolbar_narrow_order_part_passes_the_gap_on()
{
	$source = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	// A group taking gap: inherit inside a part (All Orders' period
	// navigator) lost the bar's spacing when the part's gap was normal.
	pg_assert_true(preg_match('/\n\.pg-toolbar-part\s*\{\s*display: contents;\s*gap: inherit;\s*\}/', $source) === 1, 'a part hands the row gap on');
}

function test_toolbar_narrow_order_all_orders_on_a_phone()
{
	$source = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$orders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_contains('class="pg-toolbar pg-toolbar-rows navigation"', $orders, 'All Orders draws its bar in rows');
	pg_assert_contains('<div class="pg-toolbar-head"><div class="pg-toolbar-part">', $orders, 'Add Order is the head row');
	pg_assert_contains('<div class="pg-toolbar-tools"><div class="pg-toolbar-part">', $orders, 'the rest is the tools row');
	pg_assert_true(preg_match('/\.pg-toolbar-tools \.pg-orders-bar-rule\s*\{\s*display: none;\s*\}/', $source) === 1, 'the rule is no line break on the scrolling row');
	pg_assert_true(preg_match('/\.pg-seg\.pg-seg-wrap\.pg-orders-quick\s*\{\s*flex-wrap: nowrap;\s*overflow-x: auto;\s*scrollbar-width: none;/', $source) === 1, 'the quick filters scroll on one line');
}
