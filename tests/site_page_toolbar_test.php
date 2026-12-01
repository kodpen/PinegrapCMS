<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the editor toolbar over a site page: the frame
 * #software_toolbar that get_page.php draws for a signed-in member of staff,
 * the bar inside it (toolbar.php) and the script of the site page that opens
 * and shuts it (frontend.src.js and its hand-made twin frontend.min.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function site_page_toolbar_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A bar left open opens again on the next page. The opening waited for the
// frame's load event, bound on the page's DOM ready: where the site page's own
// scripts took longer than the bar, the event had passed already and the bar
// stayed shut. The readiness poll starts at once now, in both twins.
function test_site_page_toolbar_open_on_load_does_not_wait_for_the_frame_event()
{
	$src = site_page_toolbar_source('frontend.src.js');
	$min = site_page_toolbar_source('frontend.min.js');

	pg_assert_true(strpos($src, "toolbar.on('load'") === false, 'frontend.src.js does not wait for the frame load event');
	pg_assert_true(strpos($min, 'o.on("load",function(){var e=0') === false, 'frontend.min.js does not wait for the frame load event');
	pg_assert_contains('a.hasClass("up_button")&&(function(){var e=0', $min, 'frontend.min.js polls at once');
}

// The site's cookie notice (pg_consent.css, z-index 2147483000) lay over the
// open bar: the main menu's lower rows, the account menu and the page panel
// were under it, on a phone most of the account menu.
function test_site_page_toolbar_frame_is_above_the_cookie_notice()
{
	$page = site_page_toolbar_source('get_page.php');
	$css = site_page_toolbar_source('assets/css/pg_consent.css');

	$iframe = (preg_match('/<iframe id="software_toolbar"[^>]*>/', $page, $m) === 1) ? $m[0] : '';
	$frame_z = (preg_match('/z-index:\s*(\d+)/', $iframe, $m) === 1) ? (int) $m[1] : 0;
	$notice_z = (preg_match('/\.pg-cc\s*\{[^}]*z-index:\s*(\d+)/', $css, $m) === 1) ? (int) $m[1] : 0;

	pg_assert_true($notice_z > 0, 'the cookie notice has a z-index');
	pg_assert_true($frame_z > $notice_z, 'the open bar is above the cookie notice');
	pg_assert_true($frame_z <= 2147483647, 'the z-index is a valid 32-bit value');
}

// The bar went in after every "<body" of the page, so a page whose script or
// attribute held that text got two bars, two button boxes and their scripts.
function test_site_page_toolbar_is_inserted_once()
{
	$page = site_page_toolbar_source('get_page.php');

	pg_assert_contains("preg_replace('/(<body\\b[^>]*>)/i', '\$1' . pg_regex_replacement(\$output_toolbar), \$content, 1)", $page, 'once after the first body tag');
	pg_assert_contains("preg_replace('/(<html\\b[^>]*>)/i', '\$1' . pg_regex_replacement(\$output_toolbar), \$content, 1)", $page, 'once after the first html tag');
}

// Ctrl+E inside the open bar reached only the edit-mode toggle; a page built
// in the Page Design Studio has the editor button instead, as the site page's
// own shortcut already knew.
function test_site_page_toolbar_ctrl_e_opens_the_editor_from_the_bar()
{
	$src = site_page_toolbar_source('assets/js/backend.src.js');
	$start = strpos($src, "var grid_toggle = $(parent.document).find('#grid_toggle');");

	pg_assert_true($start !== false, 'the bar has the Ctrl+E shortcut');
	pg_assert_contains("find('#pg_visual_edit')", substr($src, $start, 600), 'Ctrl+E falls back to the editor button');
}

// On a phone the collapse arrow (18 px) and the SEO panel's close button
// (about 14 px) were below the 24 px a touch target needs.
function test_site_page_toolbar_touch_targets()
{
	$page = site_page_toolbar_source('get_page.php');
	$seo = site_page_toolbar_source('seo.php');

	pg_assert_true(preg_match('/@media \(pointer: coarse\)\s*\{\s*#softwareminimizebuttons\s*\{[^}]*width:\s*24px;[^}]*height:\s*24px;/', $page) === 1, 'the arrow is 24 px on touch');
	pg_assert_true(preg_match('/#software_seo_close\s*\{[^}]*min-width:\s*24px;[^}]*min-height:\s*24px;/', $seo) === 1, 'the SEO close button is 24 px');
}
