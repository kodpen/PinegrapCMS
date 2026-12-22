<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that several items can be picked by touch in the File Manager and
 * the Catalog Manager (view_folders.php): a screen without hover draws the
 * selection circle on every tile and every list row, at a size a finger
 * hits, and two quick taps on it do not open the item.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function explorer_touch_select_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
}

function test_explorer_touch_select_circle_shows_without_hover()
{
	pg_assert_true(
		preg_match('/@media \(hover: none\) \{\s*\.explorer-item \.sel-dot \{ display: flex; \}\s*\.explorer-item \.sel-dot::before \{[^}]*inset: -1rem -\.85rem -\.85rem -1rem;/', explorer_touch_select_test_source()) === 1,
		'the circle is drawn on every item and answers on 44 px (its 1.15rem and the insets)'
	);
	pg_assert_contains('#explorer_list_table .sel-dot::before { inset: -.925rem; }', explorer_touch_select_test_source(), 'a list row gives it 44 px that end before the name');
}

function test_explorer_touch_select_list_rows_have_the_circle()
{
	$source = explorer_touch_select_test_source();

	pg_assert_true(
		preg_match("/id: 'icon', w: touchOnly \? \d+ : 46,[^\n]*touchOnly \? SEL_DOT_HTML : ''/", $source) === 1,
		'the icon column of a list row holds the circle on a touch screen'
	);
	pg_assert_contains("SEL_DOT_HTML = '<span class=\"sel-dot\" data-role=\"sel\">", $source, 'tile and row share one circle');
}

function test_explorer_touch_select_double_tap_on_the_circle_opens_nothing()
{
	$source = explorer_touch_select_test_source();
	$start = (int) strpos($source, "content.addEventListener('dblclick'");
	$handler = substr($source, $start, (int) strpos($source, 'activateItem(item);', $start) - $start);

	pg_assert_contains("if (event.target.closest('[data-role=\"sel\"]')) { return; }", $handler, 'the circle keeps its double tap');
}

function test_explorer_touch_rename_field_does_not_zoom_the_screen()
{
	pg_assert_true(
		preg_match('/@media \(pointer: coarse\) \{ \.rename-input \{ font-size: var\(--pg-text-field-touch, 16px\); \} \}/', explorer_touch_select_test_source()) === 1,
		'the rename field has 16 px text under a finger'
	);
}

function test_explorer_touch_select_sold_out_dot_stands_beside_the_circle()
{
	pg_assert_contains(
		'#explorer_grid .stock-dot { top: .7rem; left: 1.85rem; }',
		explorer_touch_select_test_source(),
		'the circle is always drawn on a touch screen, so the sold out dot moves out of it (.4rem + 1.15rem and a gap)'
	);
}
