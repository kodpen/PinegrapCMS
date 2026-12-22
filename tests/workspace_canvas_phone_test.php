<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the canvas screens at phone width (assets/js/workspace_page_card.js,
 * workspace_wtables.php, backend.src.css): the part chips under the name,
 * Full screen at the joined card's foot, and New table floating on the
 * Data list.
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

function test_workspace_canvas_phone_card()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');

	pg_assert_true(strpos($js, "'d-none sm:d-flex flex-wrap gap-1 ms-auto'") !== false, 'chips beside the name from 576 px');
	pg_assert_true(strpos($js, "'d-flex sm:d-none flex-wrap gap-1 mt-2'") !== false, 'chips under the name on a phone');
	pg_assert_true(strpos($js, "fullButton.dataset.pageFull = '1'") !== false && strpos($js, "stage.querySelector('[data-page-full]')") !== false, 'the foot presses the page card\'s own Full screen');
	pg_assert_true(strpos($js, "if (opts.bare) {\n            fullButton.classList.add('d-none', 'sm:d-inline-flex');") !== false, 'inside the joined card the page\'s own Full screen gives way to the foot\'s on a phone');
	pg_assert_true(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.min.js'), 'data-page-full') !== false, 'the bundle is built');
	pg_assert_true(strpos($js, "h.el('div', 'pg-seg pg-seg-icons mt-2')") !== false && strpos($js, "h.el('div', 'pg-seg pg-seg-icons mb-3')") !== false, 'the Drawing / Page switch and the Versions filter are icon segments');
	pg_assert_true(strpos($js, 'btn-group') === false, 'no button group left on the card');
}

function test_workspace_canvas_phone_data_list()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	$list = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_list.php');
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	// Nothing floats over a Workspace list screen (board L1 line 3, #13222):
	// the bar's round "new" stands in the row under 576 px.
	pg_assert_true(strpos($screen . $list . $css, 'ws-wt-fab') === false, 'no floating New table');
	pg_assert_true(strpos($list, 'class="pg-button pg-button-fill d-none sm:d-inline-flex" data-bs-toggle="dialog" data-bs-target="#ws_wt_new"') !== false, 'the bar\'s New table from 576 px');
	pg_assert_true(strpos($list, "ws_bar_new_html(lang('New table'), ' data-bs-toggle=\"dialog\" data-bs-target=\"#ws_wt_new\"')") !== false, 'the round New table under it');

	pg_assert_true(strpos($css, '.pg-seg-icons .pg-seg-item:not(.is-active, [aria-pressed="true"], [aria-current]) .pg-seg-label {') !== false, 'below 576 px only the chosen segment keeps its label');

	// The bar's phone row (board L1): the search grows, then the select
	// (as wide as the chosen view) and "⋯"; the grow slot gives way.
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true(preg_match('/\.ws-bar-list > \.ws-bar-search \{\s*order: 1;\s*flex: 1 1 0;/', $src) === 1, 'the search takes the free width');
	pg_assert_true(preg_match('/\.ws-bar-list \.ws-bar-views-select \{\s*field-sizing: content;/', $src) === 1, 'the select is as wide as its view');
	pg_assert_true(preg_match('/\.ws-bar-list > \.ws-more \{\s*order: 3;/', $src) === 1, '"⋯" ends the row');

	// The phone card (board L2): only the name and the row's "⋯", no labels.
	$card = '.ws-wt-list .pg-list-table[data-pg-list-table="workspace_wtables"] .pg-list-table-grid > tbody > tr';
	pg_assert_contains($card . ' {' . "\n" . '    display: grid;', $src, 'a card is a grid of name and "⋯"');
	pg_assert_contains($card . ' > td:is([data-pg-col="name"], [data-pg-col="actions"]):not([hidden]) {', $src, 'only the name and the actions show');
	pg_assert_contains($card . ' > td::before {' . "\n" . '    content: none;', $src, 'no column labels');
	pg_assert_contains('-webkit-line-clamp: 2;', $src, 'the description in two lines at most');

	// My calendar's New plan stands in its bar: nothing floats over the footer.
	pg_assert_true(strpos($css, 'ws-mycal-fab') === false, 'no floating New plan');
}
