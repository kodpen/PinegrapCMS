<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's theme drawer: the top bar's "Theme" button
 * before Preview, the drawer's head, body and foot
 * (pg_designer_theme_drawer()), its stylesheet in the editor's bundle and
 * the editor's glue that mounts the theme picker and wears each pick;
 * Settings › Theme's "Theme" row that opens it, the two builders opened
 * inside it and the old look and palette cards gone.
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
	// The lists, and the builder drawn in their place.
	pg_assert_contains('<div id="sd-theme-drawer-lists"></div><div class="sd-theme-drawer-builder" id="sd-theme-drawer-builder" hidden></div>', $html);
	pg_assert_contains('<button type="button" class="pg-button pg-button-ghost" id="sd-theme-drawer-undo" disabled>' . h(lang('Undo')) . '</button>', $html);
	pg_assert_contains('<button type="button" class="pg-button pg-button-fill" id="sd-theme-drawer-done">' . h(lang('Done')) . '</button>', $html);
	pg_assert_true(strpos($html, 'pg-button-ghost') < strpos($html, 'pg-button-fill'), 'Undo stands before Done');
}

function test_designer_theme_drawer_button_before_preview()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$theme = strpos($source, 'id="sd-theme-btn"');
	$preview = strpos($source, 'id="sd-preview-menu-btn"');
	pg_assert_true($theme !== false && $preview !== false && $theme < $preview, 'the Theme button stands before Preview');
	pg_assert_contains('<span class="bi bi-palette2" aria-hidden="true"></span>', substr($source, (int) $theme, 600));
	pg_assert_contains("' . pg_designer_theme_drawer() . '", $source);
}

function test_designer_theme_drawer_stylesheet_and_glue()
{
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/css/style_designer.txt');
	pg_assert_contains('assets/css/style_designer_theme_drawer.css', $list);
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/style_designer_theme_drawer.css');
	pg_assert_contains('width: 380px;', $css);

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$mount = substr($js, (int) strpos($js, 'function _sdThemeDrawerMount('), 1200);
	pg_assert_contains("width: 'drawer'", $mount);
	pg_assert_contains('open: true', $mount);
	pg_assert_contains('head: false', $mount);
	pg_assert_contains('own: true', $mount);
	pg_assert_contains("document.getElementById('sd-theme-drawer-lists')", $mount);
	pg_assert_contains('templatePairs: _sdThemeDrawerPairs()', $mount);
	// The button is hidden for a design built without a framework.
	$sync = substr($js, (int) strpos($js, 'function _sdThemeDrawerSync('), 400);
	pg_assert_contains('_sdUsesBootstrap()', $sync);
	// A pick wears both keys on the canvas at once.
	pg_assert_contains("_sdThemeWear(String(d.look || ''), String(d.palette || ''));", $js);
	pg_assert_contains('_sdThemeDrawerInit();', $js);
}

function pg_theme_drawer_js_fn($js, $name, $len)
{
	$at = strpos($js, 'function ' . $name . '(');
	pg_assert_true($at !== false, $name . '() exists');
	return substr($js, (int) $at, $len);
}

function test_designer_theme_settings_row_opens_the_drawer()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$render = pg_theme_drawer_js_fn($js, '_sdThemeRender', 9000);
	// The Theme row: the dots, "Theme", the pair's name and "Change".
	pg_assert_contains('<span class="sd-th-dots" aria-hidden="true">\' + _sdThemeDots() + \'</span>', $render);
	pg_assert_contains("esc(_sdThemeDrawerName(_sdThemeValue('look'), _sdThemeValue('palette')))", $render);
	pg_assert_contains('class="pg-button pg-button-sm pg-button-quiet ms-auto" data-th-act="drawer"', $render);
	// Colour mode and Page transition stay; the cards are gone.
	pg_assert_contains("_sdT('Colour mode')", $render);
	pg_assert_contains('data-sd-pagetrans', $render);
	pg_assert_true(strpos($render, 'sd-th-look') === false, 'no look card in the Theme pane');
	pg_assert_true(strpos($render, 'sd-th-pal') === false, 'no palette card in the Theme pane');
	pg_assert_true(strpos($js, 'function _sdThemeLookDemo(') === false, 'the look card drawing is removed');
	pg_assert_true(strpos($js, 'function _sdThemeGroup(') === false, 'the card groups are removed');
	pg_assert_true(strpos($js, 'data-th-look') === false && strpos($js, 'data-th-pal=') === false, 'no card binding is left');

	// "Change" closes Settings first, then opens the drawer.
	$from = pg_theme_drawer_js_fn($js, '_sdThemeDrawerFromSettings', 600);
	pg_assert_contains("pgUI.dialog.on(modalEl, 'hidden', _sdThemeDrawerOpen, { once: true });", $from);
	pg_assert_contains('pgUI.dialog.hide(modalEl);', $from);
	pg_assert_contains("if (act === 'drawer') {\n            _sdThemeDrawerFromSettings();", $js);

	// The Themes tab's head row opens the drawer too.
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_theme.js');
	pg_assert_contains('var _sdThemeDrawerFromSettings = K._sdThemeDrawerFromSettings;', $part);
	pg_assert_contains("lookBtn.addEventListener('click', _sdThemeDrawerFromSettings);", $part);
	pg_assert_contains('_sdThemeDrawerFromSettings: _sdThemeDrawerFromSettings,', $js);
}

function test_designer_theme_drawer_opens_the_builders()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	// A dashed tile opens its builder.
	pg_assert_contains("el.addEventListener('pg-theme-picker-new', function (e) {", $js);
	pg_assert_contains("_sdThemeAction(d.kind === 'look' ? 'look-new' : 'pal-new');", $js);
	// In place of the lists, under a back arrow that cancels it.
	$builder = pg_theme_drawer_js_fn($js, '_sdThemeBuilderRender', 2600);
	pg_assert_contains('lists.hidden = !!kind;', $builder);
	pg_assert_contains('bi-arrow-left', $builder);
	pg_assert_contains("_sdT('Back to the themes')", $builder);
	pg_assert_contains("(kind === 'look' ? 'look-cancel' : 'pal-cancel')", $builder);
	pg_assert_contains('_sdThemeLookBuilderHtml()', $builder);
	pg_assert_contains('_sdThemePaletteBuilderHtml()', $builder);
	// Closing the drawer drops a builder and its try.
	$close = pg_theme_drawer_js_fn($js, '_sdThemeDrawerClose', 700);
	pg_assert_contains('_sdThemeBuilderClose();', $close);
	$drop = pg_theme_drawer_js_fn($js, '_sdThemeBuilderClose', 500);
	pg_assert_contains("_sdThemeTry.look = '';", $drop);
	pg_assert_contains("_sdThemeTry.palette = '';", $drop);
}

// Closing a builder ("Back to the themes", "Cancel", a save) puts the focus
// back on the lists, on the worn card of its kind or its dashed tile: the
// builder's button the focus was on is gone, and it fell to the page.
function test_designer_theme_drawer_builder_close_keeps_focus()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$builder = pg_theme_drawer_js_fn($js, '_sdThemeBuilderRender', 2600);
	pg_assert_contains("var had = !act || act === document.body || box.contains(act);", $builder);
	pg_assert_contains("box.setAttribute('data-sd-kind', kind);", $builder);
	pg_assert_contains("lists.querySelector('.pgtp-grid-' + (was === 'look' ? 'looks' : 'pals') + ' [aria-checked=\"true\"]') || lists.querySelector('[data-pgtp-new=\"' + was + '\"]')", $builder);
}

// "Change" in Settings or the Themes tab with the drawer already open keeps
// the pair "Undo" goes back to: the one worn when the drawer was opened.
function test_designer_theme_drawer_open_again_keeps_undo()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$open = pg_theme_drawer_js_fn($js, '_sdThemeDrawerOpen', 600);
	pg_assert_contains("if (el.hidden) {\n            _sdThemeDrawer.start = { look: _sdThemeValue('look'), palette: _sdThemeValue('palette') };", $open);
}

// A content-level operator (Manager, User) never writes the design's look
// and palette (the save keeps only page content): the top bar's "Theme"
// button is not offered and the drawer does not open for them.
function test_designer_theme_drawer_not_for_content_level()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$sync = pg_theme_drawer_js_fn($js, '_sdThemeDrawerSync', 500);
	pg_assert_contains('var on = !!_sdThemes() && _sdUsesBootstrap() && !_sdIsContentLevel();', $sync);
	$open = pg_theme_drawer_js_fn($js, '_sdThemeDrawerOpen', 300);
	pg_assert_contains('if (!el || !_sdThemes() || !_sdUsesBootstrap() || _sdIsContentLevel()) return;', $open);
}

// The worn pair's name under "Theme" wraps: beside the Light | Dark switch
// and the close button a 380 px drawer cut "Bootstrap · Modern Soft" to
// "Bootstrap · Modern S…", hiding the look.
function test_designer_theme_drawer_worn_name_not_cut()
{
	$html = pg_designer_theme_drawer();
	pg_assert_contains('<p class="small fg-2 mb-0 mt-1" id="sd-theme-drawer-worn"></p>', $html);
}

// The picker's script failing to load wrote "The themes could not be
// loaded. Try again." with nothing to press: the drawer had to be closed
// and opened again. The message now carries "Try again", which loads again.
function test_designer_theme_drawer_load_failure_offers_try_again()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$open = pg_theme_drawer_js_fn($js, '_sdThemeDrawerOpen', 2400);
	pg_assert_contains('id="sd-theme-drawer-retry"', $open);
	pg_assert_contains("esc(_sdT('Try again'))", $open);
	pg_assert_contains("retry.addEventListener('click', _sdThemeDrawerOpen);", $open);
}
