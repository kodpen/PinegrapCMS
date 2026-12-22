<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the panel's menu drawer. Its height: a phone browser's
 * 100vh is the window with its address bar hidden, so the drawer measures
 * itself with 100dvh where the browser knows it and keeps 100vh as the
 * fallback; otherwise its foot ran under the screen while the bar showed.
 * The open panel's head sticks at the menu's top, the Workspace's search
 * under it. Pins assets/css/backend.src.css.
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

function test_panel_drawer_height_follows_the_seen_window()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$vh = '.software-sidebar {' . "\n" . '  top: calc(var(--pg-navbar-h) - 1px);' . "\n" . '  height: calc(100vh - var(--pg-navbar-h) + 1px);';
	$dvh = '@supports (height: 100dvh) {' . "\n" . '  .software-sidebar {' . "\n" . '    height: calc(100dvh - var(--pg-navbar-h) + 1px);';

	$at = strpos($css, $vh);
	pg_assert_true($at !== false, 'the drawer keeps 100vh as the fallback');
	pg_assert_true($at !== false && strpos($css, $dvh, $at) !== false, 'the drawer takes 100dvh after it where the browser knows it');
}

// #13269: the open panel's head (Back and the name) sticks at the top of the
// menu in every panel, and the Workspace's search sticks under it.
function test_panel_drawer_height_panel_head_sticks_above_the_search()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('#menu .pg-menu-panel.is-open > .pg-menu-panel-head {' . "\n" . '  position: sticky;' . "\n" . '  top: -0.5rem;' . "\n" . '  z-index: 3;', $css, 'the open panel\'s head sticks at the menu\'s top edge');
	pg_assert_contains('#ws-menu-side .ws-side-head {' . "\n" . '  position: sticky;' . "\n" . '  top: 2rem;', $css, 'the Workspace search sticks under the head');
	pg_assert_true(strpos($css, '#ws-menu-side .ws-side-head {' . "\n" . '  position: sticky;' . "\n" . '  top: 0;') === false, 'the search no longer takes the head\'s place');
}
