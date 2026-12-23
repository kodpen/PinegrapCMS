<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tabs of a product page whose marked pane came out empty
 * (pg_sw_finish_drop_tabs() in includes/fn/widgets_finish.php): the tab goes
 * with its pane, the first tab left opens, the last one takes the menu and
 * the frame along, and the editor's own product layout marks its Details.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The product layout's tab set: Details marked, then one pane per text.
function _widget_finish_tabs_html($details, $others = array(), $bind = '')
{
	$nav = '';
	$panes = '';
	foreach (array_merge(array($details), $others) as $n => $text) {
		$on = $n === 0;
		$nav .= "\n  <li class=\"nav-item\" role=\"presentation\">\n    <button class=\"nav-link" . ($on ? ' active' : '') . ' h-100" type="button" data-bs-toggle="tab" data-bs-target="#t_' . $n . '" role="tab"' . ($on ? ' aria-selected="true"' : '') . '>Tab ' . $n . '</button></li>';
		$panes .= '<div id="t_' . $n . '" class="tab-pane fade' . ($on ? ' show active pg-hide-if-empty' : '') . '" role="tabpanel"><p class="mb-0"' . ($on ? $bind : '') . '>' . $text . '</p></div>';
	}
	return '<p>Before</p><div class="mt-5"><ul class="nav nav-tabs" role="tablist">' . $nav . "\n</ul>\n<div class=\"tab-content p-3 border\">" . $panes . '</div></div><p>After</p>';
}

function test_widget_finish_tabs_full_stay()
{
	$html = _widget_finish_tabs_html('Oak', array('Card'));
	pg_assert_same($html, pg_sw_finish_hide_empty($html, 'catalog_item_view'));
}

function test_widget_finish_tabs_empty_pane_takes_its_tab()
{
	$html = pg_sw_finish_hide_empty(_widget_finish_tabs_html('', array('Card', 'Reviews')), 'catalog_item_view');
	pg_assert_false(strpos($html, 't_0'), 'the pane and its trigger are gone');
	pg_assert_same(2, substr_count($html, '<li '), 'two tabs left');
	pg_assert_contains('class="nav-link h-100 active" type="button" data-bs-toggle="tab" data-bs-target="#t_1" role="tab" aria-selected="true"', $html, 'the first tab left is the open one');
	pg_assert_contains('id="t_1" class="tab-pane fade show active"', $html, 'and its pane shows');
	pg_assert_contains('id="t_2" class="tab-pane fade"', $html, 'the other stays closed');
	pg_assert_contains('<p>Before</p>', $html);
	pg_assert_contains('<p>After</p>', $html);
}

function test_widget_finish_tabs_last_pane_takes_menu_and_frame()
{
	pg_assert_same('<p>Before</p><p>After</p>', pg_sw_finish_hide_empty(_widget_finish_tabs_html(''), 'catalog_item_view'));
}

// What stands beside the tabs keeps the element around them.
function test_widget_finish_tabs_holder_with_more_stays()
{
	$html = str_replace('<div class="mt-5">', '<div class="mt-5"><h2>More</h2>', _widget_finish_tabs_html(''));
	pg_assert_same('<p>Before</p><div class="mt-5"><h2>More</h2></div><p>After</p>', pg_sw_finish_hide_empty($html, 'catalog_item_view'));
}

// Two empty panes at the front: the first pane with content opens.
function test_widget_finish_tabs_two_empty_panes()
{
	$html = str_replace('id="t_1" class="tab-pane fade"', 'id="t_1" class="tab-pane fade pg-hide-if-empty"', _widget_finish_tabs_html('', array('', 'Reviews')));
	$html = pg_sw_finish_hide_empty($html, 'catalog_item_view');
	pg_assert_same(1, substr_count($html, '<li '), 'one tab left');
	pg_assert_contains('id="t_2" class="tab-pane fade show active"', $html, 'and it is the open one');
	pg_assert_same(1, preg_match('/class="nav-link[^"]* active"[^>]*data-bs-target="#t_2"/', $html));
}

// A variant may fill the pane later: it waits hidden, its tab with it, and
// the first tab with content is the open one.
function test_widget_finish_tabs_waiting_pane_hides_its_tab()
{
	$script = '<script>pgCivVariants.push({})</script>';
	$html = pg_sw_finish_hide_empty($script . _widget_finish_tabs_html('', array('Card'), ' data-pg-bind="text:details"'), 'catalog_item_view');
	pg_assert_contains('<li class="nav-item" role="presentation" hidden data-pg-empty-wait>', $html, 'the tab waits');
	pg_assert_contains('id="t_0" class="tab-pane fade pg-hide-if-empty" role="tabpanel" hidden data-pg-empty-wait', $html, 'its pane is closed');
	pg_assert_contains('id="t_1" class="tab-pane fade show active"', $html, 'the next one is open');
	pg_assert_same(1, substr_count($html, 'aria-selected="true"'));
	pg_assert_same(1, preg_match_all('/class="nav-link[^"]*\bactive\b/', $html));
	pg_assert_same($html, pg_sw_finish_hide_empty($html, 'catalog_item_view'), 'a second pass changes nothing');
}

function test_widget_finish_tabs_only_waiting_panes_hide_menu_and_frame()
{
	$html = pg_sw_finish_hide_empty('<script>pgCivVariants.push({})</script>' . _widget_finish_tabs_html('', array(), ' data-pg-bind="text:details"'), 'catalog_item_view');
	pg_assert_contains('<ul class="nav nav-tabs" role="tablist" hidden data-pg-empty-wait>', $html);
	pg_assert_contains('<div class="tab-content p-3 border" hidden data-pg-empty-wait>', $html);
}

function test_widget_finish_tabs_product_layout_marks_details()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("cssClass: 'tab-pane fade show active pg-hide-if-empty', id: civTabPfx + '_0', customName: _sdT('Details Pane')", $js);
}
