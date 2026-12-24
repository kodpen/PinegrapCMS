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
