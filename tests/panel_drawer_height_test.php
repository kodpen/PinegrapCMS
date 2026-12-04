<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pin for the height of the panel's menu drawer: a phone browser's
 * 100vh is the window with its address bar hidden, so the drawer measures
 * itself with 100dvh where the browser knows it and keeps 100vh as the
 * fallback; otherwise its foot ran under the screen while the bar showed.
 * Pins assets/css/backend.src.css.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_panel_drawer_height_follows_the_seen_window()
{
	$css = (string) pg_css_bundle_text('assets/css/backend.min.css');
	$vh = '.software-sidebar {' . "\n" . '  top: calc(var(--pg-navbar-h) - 1px);' . "\n" . '  height: calc(100vh - var(--pg-navbar-h) + 1px);';
	$dvh = '@supports (height: 100dvh) {' . "\n" . '  .software-sidebar {' . "\n" . '    height: calc(100dvh - var(--pg-navbar-h) + 1px);';

	$at = strpos($css, $vh);
	pg_assert_true($at !== false, 'the drawer keeps 100vh as the fallback');
	pg_assert_true($at !== false && strpos($css, $dvh, $at) !== false, 'the drawer takes 100dvh after it where the browser knows it');
}
