<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel screens on paper: the print block of backend.src.css (no fixed bar,
 * no clipped box, a list that stays a table, whole rows and heading rows).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_print_page_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The print block with its comments taken out and its white space collapsed.
function panel_print_page_block()
{
	$css = panel_print_page_source('assets/css/backend.src.css');
	$start = strpos($css, '/* A panel screen on paper');

	if ($start === false) {
		return '';
	}

	return preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $start)));
}

function test_panel_print_page_hides_what_is_pressed()
{
	$block = panel_print_page_block();

	pg_assert_contains('@layer custom { @media print {', $block);
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	foreach (array('#button_bar', '.pg-toolbar', '.btn:not(.btn-check:has(:checked))', '.position-sticky.order-3', '.pg-list-table-bar', '.toast-container', '.ws-composer') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}
}

function test_panel_print_page_cuts_nothing()
{
	$block = panel_print_page_block();

	pg_assert_true((bool) preg_match('/\.pg-list-table-scroll,[^{}]*\.pg-report-frame-body,[^{}]*\.ws-pane,[^{}]*\{ max-height: none !important; overflow: visible !important;/', $block), 'scroll boxes are released');
	pg_assert_contains('thead { display: table-header-group; }', $block);
	pg_assert_contains('tfoot { display: table-row-group; }', $block);
	pg_assert_true((bool) preg_match('/ tr, .list-group-item, canvas,[^{}]*\{ break-inside: avoid;/', $block), 'rows and charts stay whole');
	pg_assert_contains(':is(.pg-sort-btn, .pg-list-table-sort) { display: contents !important; }', $block);
}

// A portrait page is narrower than the phone width, where a list is drawn as
// cards: the print block makes it a table again.
function test_panel_print_page_lists_stay_tables()
{
	$block = panel_print_page_block();
	$list = ':is(.pg-list-table-grid, .wsf-flow-table)';

	pg_assert_contains($list . ' { display: table !important;', $block);
	pg_assert_contains($list . ' > thead { display: table-header-group !important; position: static !important;', $block);
	pg_assert_contains($list . ' > * > tr:not([hidden]) { display: table-row !important;', $block);
	pg_assert_contains(':not([hidden], [data-pg-col="actions"], .pg-list-table-card-more) { display: table-cell !important;', $block);
	pg_assert_contains('white-space: normal !important; overflow-wrap: break-word !important; }', $block, 'a name is not split into letters');
	pg_assert_contains('th:nth-child(12 of :not([hidden]))) > :is(thead, tbody, tfoot) > tr > :is(th, td) { padding: 3px 3px !important; font-size: 11px !important;', $block, 'a list of many columns fits the sheet');
	pg_assert_contains($list . ' > tbody > tr > td::before { content: none !important; }', $block, 'no column name in front of a value');
}

// A stretched card moved to the next sheet kept its earlier height, and the
// days after a full one were drawn over its bookings.
function test_panel_print_page_cards_do_not_overlap()
{
	$block = panel_print_page_block();

	pg_assert_contains('.card.h-100 { height: auto !important; }', $block);
	pg_assert_contains('.pg-bookings-week { display: block; }', $block);
	pg_assert_contains(' tr, .list-group-item,', $block, 'a booking stays whole');
	pg_assert_contains('.mb-12 { margin-bottom: 1rem !important; }', $block, 'no empty last sheet');
}

// The printed order: its payment lines follow the totals, without the gap
// that sent them to a sheet of their own.
function test_panel_print_page_order_payment_follows_totals()
{
	$source = panel_print_page_source('print_order.php');
	$start = (int) strpos($source, '$output_payment_information =' . "\n");
	$part = substr($source, $start, (int) strpos($source, '$output_user_row', $start) - $start);

	pg_assert_contains("lang('Payment Method')", $part);
	pg_assert_true(strpos($part, 'mt-5') === false, 'no gap above');
	pg_assert_true(strpos($part, '<br/>') === false, 'no empty line below');
}
