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

// The bar went in after every "<body" of the page, so a page whose script
// held that text got two bars, two button boxes and their scripts, one copy
// written into the script's string.
function test_site_page_toolbar_is_inserted_once()
{
	$bar = '<div id="bar">$1 \\</div>';

	pg_assert_same(
		'<html><head><script>var t = "<body class=x>";</script><!-- <body> --></head><body class="a">' . $bar . '<p>x</p><body></body></html>',
		pg_insert_after_open_tag('<html><head><script>var t = "<body class=x>";</script><!-- <body> --></head><body class="a"><p>x</p><body></body></html>', $bar),
		'once, after the real body tag, the markup kept as it is');
	pg_assert_same('<html lang="tr">' . $bar . '<p>x</p>', pg_insert_after_open_tag('<html lang="tr"><p>x</p>', $bar), 'after the html tag without a body');
	pg_assert_same($bar . '<p>x</p><script>"<body>"</script>', pg_insert_after_open_tag('<p>x</p><script>"<body>"</script>', $bar), 'at the start without either tag');
	pg_assert_same($bar . '<bodyguard>x', pg_insert_after_open_tag('<bodyguard>x', $bar), 'a longer tag name is not the body tag');
	pg_assert_contains('pg_insert_after_open_tag($content, $output_toolbar)', site_page_toolbar_source('get_page.php'), 'get_page.php uses it');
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

// The bar left open is opened again on the next site page. Its menu, page
// name, search and bell all lead into the panel, so the flag stayed on after
// every such trip and the next visit to the site came up with the bar open,
// covering the page. A panel screen opened as a top-level page (Sec-Fetch-Dest
// "document") ends it; the site page itself, the bar's frame, a dialog's frame
// and Ajax calls keep it.
function test_site_page_toolbar_state_ends_on_a_panel_page()
{
	pg_assert_true(pg_site_toolbar_state_ends('/pinegrap/view_pages.php', 'document'), 'a panel screen ends it');
	pg_assert_true(pg_site_toolbar_state_ends('/pinegrap/workspace.php', 'Document'), 'the header is read without case');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/router.php', 'document'), 'a site page keeps it');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/get_page.php', 'document'), 'get_page.php keeps it');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/toolbar.php', 'iframe'), 'the bar itself keeps it');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/edit_page.php', 'iframe'), 'a panel screen in a frame keeps it');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/api.php', 'empty'), 'an Ajax call keeps it');
	pg_assert_true(!pg_site_toolbar_state_ends('/pinegrap/view_pages.php', ''), 'a browser without the header keeps the old behaviour');

	$auth = site_page_toolbar_source('includes/fn/auth.php');
	pg_assert_contains("pg_site_toolbar_state_ends(\$_SERVER['SCRIPT_NAME'] ?? '', \$_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')", $auth, 'validate_user() asks it');
}
