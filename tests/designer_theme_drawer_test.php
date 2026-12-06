<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's theme drawer: the top bar's "Theme" button
 * before Preview, the drawer's head, body and foot
 * (pg_designer_theme_drawer()), its stylesheet in the editor's bundle and
 * the editor's glue that mounts the theme picker and wears each pick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

function test_designer_theme_drawer_markup()
{
	$html = pg_designer_theme_drawer();
	pg_assert_contains('id="sd-theme-drawer" role="dialog" aria-modal="false" aria-labelledby="sd-theme-drawer-title" data-bs-theme="dark" hidden>', $html);
	pg_assert_contains('<h5 class="drawer-title mb-0" id="sd-theme-drawer-title">' . h(lang('Theme')) . '</h5>', $html);
	pg_assert_contains('id="sd-theme-drawer-worn"', $html);
	pg_assert_contains('data-sd-theme-mode="light"', $html);
	pg_assert_contains('data-sd-theme-mode="dark"', $html);
	pg_assert_contains('class="btn-close" id="sd-theme-drawer-close"', $html);
	pg_assert_contains('id="sd-theme-drawer-body"', $html);
	pg_assert_contains('<button type="button" class="pg-button pg-button-ghost" id="sd-theme-drawer-undo" disabled>' . h(lang('Undo')) . '</button>', $html);
	pg_assert_contains('<button type="button" class="pg-button pg-button-fill" id="sd-theme-drawer-done">' . h(lang('Done')) . '</button>', $html);
	pg_assert_true(strpos($html, 'pg-button-ghost') < strpos($html, 'pg-button-fill'), 'Undo stands before Done');
}

function test_designer_theme_drawer_button_before_preview()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$theme = strpos($source, 'id="sd-theme-btn"');
	$preview = strpos($source, 'id="sd-preview-menu-btn"');
	pg_assert_true($theme !== false && $preview !== false && $theme < $preview, 'the Theme button stands before Preview');
	pg_assert_contains('<span class="bi bi-palette2" aria-hidden="true"></span>', substr($source, (int) $theme, 600));
	pg_assert_contains("' . pg_designer_theme_drawer() . '", $source);
}

function test_designer_theme_drawer_stylesheet_and_glue()
{
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/css/style_designer.txt');
	pg_assert_contains('assets/css/style_designer_theme_drawer.css', $list);
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/style_designer_theme_drawer.css');
	pg_assert_contains('width: 380px;', $css);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$mount = substr($js, (int) strpos($js, 'function _sdThemeDrawerMount('), 1200);
	pg_assert_contains("width: 'drawer'", $mount);
	pg_assert_contains('open: true', $mount);
	pg_assert_contains('head: false', $mount);
	pg_assert_contains('templatePairs: _sdThemeDrawerPairs()', $mount);
	// The button is hidden for a design built without a framework.
	$sync = substr($js, (int) strpos($js, 'function _sdThemeDrawerSync('), 400);
	pg_assert_contains('_sdUsesBootstrap()', $sync);
	// A pick wears both keys on the canvas at once.
	pg_assert_contains("_sdThemeWear(String(d.look || ''), String(d.palette || ''));", $js);
	pg_assert_contains('_sdThemeDrawerInit();', $js);
}
