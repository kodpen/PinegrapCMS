<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Welcome dashboard on paper: the print block of assets/css/pg_dash.src.css
 * prints the boxes with their figures, whole and side by side, and leaves out
 * the buttons, menus and lists of periods.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The print block with its comments taken out and its white space collapsed.
function dashboard_print_page_block()
{
	$css = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/pg_dash.src.css');
	$at = strpos($css, '@media print');

	return $at === false ? '' : preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $at)));
}

function test_dashboard_print_page_leaves_out_the_controls()
{
	$block = dashboard_print_page_block();
	$hidden = substr($block, 0, (int) strpos($block, '{ display: none !important'));

	foreach (array('.pg-dash-switch', '.pg-dash-btn', '.pg-dash-btn-sm', '.pg-dash-brief-again', '.pg-dash-actions', '.pg-dash-status-links', '.pg-dash-card-menu', '.pg-dash-card-edit', '.pg-dash-card-more', '.pg-dash-chips:has(> button)', '.pg-dash-notes-add', '.pg-dash-addtile') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}

	// A figure is read with its period, so its words are printed.
	pg_assert_false(strpos($hidden, '.pg-dash-card-period') !== false, 'the period is printed');
	pg_assert_contains('.pg-dash-card-period::after { content: none; }', $block, 'without its drop mark');
}

function test_dashboard_print_page_keeps_boxes_whole()
{
	$block = dashboard_print_page_block();

	pg_assert_true((bool) preg_match('/\.pg-dash-grid \{ align-items: start;/', $block), 'a box is not stretched to its row');
	pg_assert_contains('.pg-dash-cardbox { break-inside: avoid; }', $block, 'nor torn in two');
}

// Text painted by a clipped background is invisible when the print dialog
// leaves the background graphics out: every such text has a colour on paper.
function test_dashboard_print_page_gradient_text_has_ink()
{
	$css = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/pg_dash.src.css');
	$at = strpos($css, '@media print');
	pg_assert_true($at !== false, 'print block');
	preg_match_all('/([^{}]*)\{[^{}]*[^-]background-clip: text;[^{}]*\}/', preg_replace('~/\*.*?\*/~s', '', substr($css, 0, (int) $at)), $found);
	pg_assert_true(count($found[1]) >= 3, 'gradient texts found');
	preg_match('/([^{}]*)\{ background: none; color: var\(--pgd-strong\); \}/', dashboard_print_page_block(), $ink);

	foreach ($found[1] as $selector) {
		pg_assert_contains(trim($selector), isset($ink[1]) ? $ink[1] : '', trim($selector));
	}
}
