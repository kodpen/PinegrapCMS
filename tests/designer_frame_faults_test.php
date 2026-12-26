<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's frame: the strip's menus over the splitters, the
 * size badge in the Prototype view, tab words that are never cut, the Share
 * prototype form of a design without a draft and the autosave's question.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/source_reader.php');

function test_designer_frame_open_menu_and_badge_layers()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css');

	pg_assert_same(1, preg_match('/\.sd-toolbar\.sd-toolbar-tabs:has\(\[data-bs-toggle="menu"\]\[aria-expanded="true"\]\) \{ z-index: (\d+); \}/', $css, $strip), 'the strip rises while a menu of it is open');
	pg_assert_same(1, preg_match('/\.sd-canvas-size-badge \{\s*position:absolute;[^}]*z-index:(\d+);/', $css, $badge), 'the badge has its layer');
	pg_assert_true((int) $strip[1] > (int) $badge[1], 'over the badge, and so over the splitters and docked panels');
	pg_assert_contains('.sd-proto-on .sd-canvas-size-badge { visibility: hidden; }', $css, 'no size badge over the Prototype view');
}

function test_designer_frame_tabs_fit_or_show_icons()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css');

	pg_assert_contains("_sdTabsFit(_panelTabs, '.sd-pal-tab-txt');", $js, 'the left column is measured');
	pg_assert_contains("_sdTabsFit(ui.sideTabs, '.sd-rcol-tab-txt');", $js, 'and the Prototype view\'s panel');
	pg_assert_contains('t.title = text;', $js, 'whose tabs carry their word as the tip');
	pg_assert_contains('#sd-panel-tabs.sd-tabs-tight .sd-panel-tab:not(.active) .sd-pal-tab-ic { display: inline-block; }', $css);
	pg_assert_contains('.sd-proto-side-head .sd-tabs-tight .sd-rcol-tab:not(.active) .sd-rcol-tab-txt {', $css);
}

function test_designer_share_form_says_no_draft_before_it_is_filled_in()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("var none = !state.pages.length;", $js);
	pg_assert_contains("newForm.classList.toggle('d-none', none || fold);", $js, 'the form is not drawn without a draft');
	pg_assert_contains("el.querySelector('[data-ps-none]').classList.toggle('d-none', !none);", $js, 'the sentence stands in its place');
}

function test_designer_autosave_asks_in_the_panel_dialog()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, "panel.querySelectorAll('.sd-snap-load:not(.sd-rev-compare)");
	$part = ($from !== false) ? substr($js, $from, strpos($js, 'loadRevisions(0);', $from) - $from) : '';

	pg_assert_contains("title: id === '__autosave__' ? _sdT('Load the autosave?') : _sdT('Load the snapshot?'),", $part);
	pg_assert_contains("window.pgConfirm({ title: _sdT('Delete the autosave?')", $part);
	pg_assert_same(2, substr_count($part, "if (typeof window.pgConfirm !== 'function') {"), 'the browser asks only where the panel cannot');
	pg_assert_contains("if (ev.target.closest && ev.target.closest('dialog')) return;", $js, 'a press in the question leaves the History panel open');
}
