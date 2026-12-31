<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the editing button box over a site page
 * (#software_pinegrap_button_container in get_page.php): a row in the
 * top-right corner, open by default at every width,
 * with the SEO panel and the inline save/cancel pair opening under it.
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

function site_button_strip_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The CSS block that follows $selector, up to its closing brace.
function site_button_strip_block($source, $selector)
{
	$start = strpos($source, $selector);

	return ($start === false) ? '' : substr($source, $start, strpos($source, '}', $start) - $start);
}

// A row in the top-right corner. No transform: it would turn the box into
// the containing block of the fixed pair and arrow inside it.
function test_site_button_box_sits_in_the_top_right_corner()
{
	$page = site_button_strip_source('get_page.php');
	$box = site_button_strip_block($page, "#software_pinegrap_button_container{\n");
	$pair = site_button_strip_block($page, "#software_inline_editing_buttons{");

	pg_assert_true($box !== '', 'the box rule is found');
	pg_assert_true(strpos($box, 'flex-direction:row;') !== false, 'the buttons sit in a row');
	pg_assert_true(strpos($box, 'top: 0px;') !== false, 'the box sits at the top');
	pg_assert_true(strpos($box, 'bottom: 0px;') === false && strpos($box, 'margin: auto 0;') === false, 'the box is not centred on the edge');
	pg_assert_true(strpos($box, 'transform') === false, 'the box has no transform');
	pg_assert_true($pair !== '' && strpos($pair, 'top: 50%') === false, 'the save/cancel pair is not centred on the edge');
}

// Open by default at every width, a phone too (#11187); the session choice
// wins once made.
function test_site_button_box_starts_open_on_every_screen()
{
	$page = site_button_strip_source('get_page.php');

	pg_assert_true(strpos($page, 'max-width: 767.98px') === false, 'a narrow screen no longer starts collapsed');
	pg_assert_true(strpos($page, "state = \"show\";\n") !== false, 'without a choice the box is open');
	pg_assert_true(strpos($page, 'if (state !== "show" && state !== "hide") {') !== false, 'the default applies only without a stored choice');
	pg_assert_true(strpos($page, 'id="software_pinegrap_button_container" role="toolbar" aria-label=') !== false, 'the box is a labelled toolbar');
	pg_assert_true(strpos($page, 'aria-orientation="vertical"') === false, 'the box is not a vertical toolbar');
	pg_assert_true(strpos($page, 'setAttribute("aria-expanded"') !== false, 'the arrow says whether the box is open');
}

// The SEO panel opens under the box on the site, under the bar in the toolbar.
function test_site_button_box_seo_panel_under_it()
{
	$panel = site_button_strip_block(site_button_strip_source('seo.php'), "#software_seo_panel{\n                position: fixed;");
	$toolbar = site_button_strip_source('toolbar.php');

	pg_assert_true(strpos($panel, 'top: 50px;') !== false, 'the panel opens under the box');
	pg_assert_true(strpos($panel, 'right: 0;') !== false, 'the panel keeps to the right edge');
	pg_assert_true(strpos($panel, 'translateY') === false, 'the panel is not centred on the edge');
	pg_assert_true(strpos($toolbar, "right: 0;\n                transform: none;") !== false, 'the toolbar copy keeps its column place');
}

// The text editor's dialog (10010) and its backdrop (10000) stood far under
// the pencils and the box: on a phone a tap on a field opened another screen
// and the close button could not be reached (#19017). CKEditor marks the
// body while a dialog is open; the editing buttons go under it then.
function test_site_button_box_goes_under_an_open_editor_dialog()
{
	$page = site_button_strip_source('get_page.php');
	$rule = site_button_strip_block($page, 'body.cke_dialog_open .software_pinegrap_inline_edit_button,');

	pg_assert_true(strpos($rule, 'body.cke_dialog_open #software_pinegrap_button_container') !== false, 'the box too');
	pg_assert_true(strpos($rule, 'body.cke_dialog_open #software_seo_panel') !== false, 'and its SEO panel');
	pg_assert_same(1, preg_match('/z-index: (\d+) !important;/', $rule, $match), 'over the pencils\' own !important');
	pg_assert_true(isset($match[1]) && ((int) $match[1] < 10000), 'under the backdrop');

	$panel = site_button_strip_block($page, "\t.cke_panel{");
	pg_assert_same(1, preg_match('/z-index: (\d+) !important;/', $panel, $match), 'the editor\'s drop-downs are lifted');
	pg_assert_true(isset($match[1]) && ((int) $match[1] > 99999999), 'over the pencils and the arrow');
}

function site_button_strip_guide()
{
	if (!function_exists('pg_site_box_guide_html')) {
		$file = dirname(__DIR__) . '/pinegrap/includes/fn/site_button_box.php';

		if (is_file($file)) {
			require_once($file);
		}
	}

	return function_exists('pg_site_box_guide_html');
}

// The guide's link: named and described for a screen reader and a mouse, in a
// new tab.
function test_site_button_box_guide_link_has_a_name_and_an_address()
{
	pg_assert_true(site_button_strip_guide(), 'pg_site_box_guide_html() exists');
	$html = pg_site_box_guide_html('/panel/agent_guide.php?a=1&b=2');

	pg_assert_same(1, substr_count($html, '<a '), 'one link');
	pg_assert_true(strpos($html, 'id="software_agent_guide_link"') !== false, 'with its own id');
	pg_assert_true(strpos($html, 'href="/panel/agent_guide.php?a=1&amp;b=2"') !== false, 'to the address it is given');
	pg_assert_true(strpos($html, 'target="_blank" rel="noopener"') !== false, 'in a new tab');
	pg_assert_true(strpos($html, 'title="' . h(lang('AI agent guide')) . '"') !== false, 'a tooltip');
	pg_assert_true(strpos($html, 'aria-label="' . h(lang('AI agent guide')) . '"') !== false, 'a name');
}

// On a page of another language the name stays in the panel's: staff read it.
function test_site_button_box_guide_link_is_worded_for_staff()
{
	$source = site_button_strip_source('includes/fn/site_button_box.php');

	pg_assert_true((bool) preg_match('/pg_staff_lang\(function \(\) \{\s*return lang\(\'AI agent guide\'\);/', $source), 'worded inside pg_staff_lang()');
}

// Inside the branch only the toolbar's viewers reach, between the full-screen
// button and the collapse arrow.
function test_site_button_box_guide_link_stands_before_the_arrow()
{
	$page = site_button_strip_source('get_page.php');
	$staff = strpos($page, "if (\$toolbar == true)\n");
	$full = strpos($page, 'id="software_fullscreen_toggle"');
	$link = strpos($page, 'pg_site_box_guide_html(pg_agent_guide_url())');
	$arrow = strpos($page, 'id="softwareminimizebuttons"');

	pg_assert_same(1, substr_count($page, 'pg_site_box_guide_html(pg_agent_guide_url())'), 'drawn once');
	pg_assert_true($staff !== false && $staff < $link, 'only with the toolbar');
	pg_assert_true($full !== false && $full < $link && $link < $arrow, 'after full screen, before the arrow');
	pg_assert_true(strpos($page, 'pg_site_box_guide_css()') !== false, 'with its rules');
}

// A site's theme writes rules for every link; none may reach this one. It
// folds away with the box and shows where the keyboard is.
function test_site_button_box_guide_link_keeps_its_own_look()
{
	pg_assert_true(site_button_strip_guide(), 'pg_site_box_guide_css() exists');
	$css = pg_site_box_guide_css();
	$rule = site_button_strip_block($css, '#software_pinegrap_button_container #software_agent_guide_link{');

	pg_assert_true(strpos($rule, 'all: initial !important;') !== false, 'the theme\'s link rules are dropped');
	pg_assert_true(strpos($rule, 'width: 32px !important;') !== false && strpos($rule, 'height: 40px !important;') !== false, 'the size of the other buttons');
	pg_assert_same(substr_count($rule, ";\n"), substr_count($rule, " !important;\n"), 'over a theme\'s own !important');
	pg_assert_true(strpos($css, '#software_agent_guide_link::after{') !== false && strpos($css, 'content: none !important;') !== false, 'no mark a theme adds to outside links');
	pg_assert_true((bool) preg_match('/\.collapsed #software_agent_guide_link\{\s*display: none !important;/', $css), 'folded with the box');

	$ring = site_button_strip_block($css, '#software_pinegrap_button_container button:focus-visible,');
	pg_assert_true(strpos($ring, '#software_agent_guide_link:focus-visible{') !== false && strpos($ring, 'outline: 2px solid #1976d2 !important;') !== false, 'the keyboard\'s place is seen on every button, over a theme\'s ring');
	pg_assert_true(strpos($css, "'") === false, 'no quote: the page\'s style block is a quoted string');
}
