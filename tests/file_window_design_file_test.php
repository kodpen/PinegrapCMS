<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's file window doing what Edit Design File did
 * alone: the Theme switch of a design CSS file (locked for a system theme),
 * the editor button of the file's kind, and the Theme value the window
 * saves (pg_explorer_design_file_tools(), pg_explorer_design_file_editor(),
 * pg_explorer_file_save_theme()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function file_window_design_file_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

// The editor of each kind, with the old screen's label, and send_to back to
// the window.
function test_file_window_design_file_editor()
{
	$back = urlencode('/pinegrap/view_folders.php?file=7&window=1');

	$css = pg_explorer_design_file_editor('css', false, 7, '/pinegrap/');
	pg_assert_same(lang('Edit CSS'), $css['label'] ?? null, 'a CSS file');
	pg_assert_same('/pinegrap/edit_theme_css.php?id=7&send_to=' . $back, $css['url'] ?? null, 'the CSS editor, back to the window');

	$theme = pg_explorer_design_file_editor('CSS', true, 7, '/pinegrap/');
	pg_assert_same(lang('Edit Theme'), $theme['label'] ?? null, 'a system theme');
	pg_assert_contains('/edit_theme_css.php?id=7&', $theme['url'] ?? '', 'a system theme opens the same editor');

	$js = pg_explorer_design_file_editor('js', false, 7, '/pinegrap/');
	pg_assert_same(lang('Edit JavaScript'), $js['label'] ?? null, 'a JavaScript file');
	pg_assert_contains('/edit_javascript.php?id=7&send_to=' . $back, $js['url'] ?? '', 'the JavaScript editor');

	foreach (array('json', 'txt', 'svg', 'xml') as $extension) {
		$other = pg_explorer_design_file_editor($extension, false, 7, '/pinegrap/');
		pg_assert_same(lang(array('string' => 'Edit {var:1}', 'vars' => strtoupper($extension))), $other['label'] ?? null, $extension);
		pg_assert_contains('/editor_edit_file.php?id=7&send_to=' . $back, $other['url'] ?? '', $extension . ' opens the plain editor');
	}

	foreach (array('png', 'html', 'woff2', '') as $extension) {
		pg_assert_same(null, pg_explorer_design_file_editor($extension, false, 7, '/pinegrap/'), 'no editor for ' . var_export($extension, true));
	}

	// The address the editors read back through pg_safe_back_url().
	pg_assert_same('/pinegrap/view_folders.php?file=7&window=1', pg_safe_back_url(urldecode($back), 'view_design_files.php'), 'send_to is a safe back address');
}

// Designer and up, a design file: the Theme switch for CSS, the editor for
// its kind. Anyone else, or a plain file, gets nothing.
function test_file_window_design_file_tools()
{
	$designer = array('role' => 1);
	$manager = array('role' => 2);
	$css = array('id' => 3, 'name' => 'site.css', 'type' => 'css', 'design' => '1', 'theme' => '1');

	$tools = pg_explorer_design_file_tools($css, $designer, false, '/pinegrap/');
	pg_assert_same(array('checked' => true, 'locked' => false), $tools['theme'] ?? null, 'a theme CSS file');
	pg_assert_same(lang('Edit CSS'), $tools['editor']['label'] ?? null, 'its editor');

	$off = pg_explorer_design_file_tools(array('theme' => '0') + $css, $designer, false, '/pinegrap/');
	pg_assert_same(array('checked' => false, 'locked' => false), $off['theme'] ?? null, 'a CSS file that is not a theme');

	$system = pg_explorer_design_file_tools(array('theme' => '0') + $css, $designer, true, '/pinegrap/');
	pg_assert_same(array('checked' => true, 'locked' => true), $system['theme'] ?? null, 'a system theme: on and locked');
	pg_assert_same(lang('Edit Theme'), $system['editor']['label'] ?? null, 'a system theme\'s editor');

	$js = pg_explorer_design_file_tools(array('name' => 'app.js', 'type' => 'js') + $css, $designer, false, '/pinegrap/');
	pg_assert_true(array_key_exists('theme', (array) $js) && ($js['theme'] === null), 'no Theme switch on a JavaScript file');
	pg_assert_same(lang('Edit JavaScript'), $js['editor']['label'] ?? null, 'the JavaScript editor');

	$png = pg_explorer_design_file_tools(array('name' => 'logo.png', 'type' => 'png') + $css, $designer, false, '/pinegrap/');
	pg_assert_same(array('theme' => null, 'editor' => null), $png, 'a picture: neither');

	pg_assert_same(null, pg_explorer_design_file_tools($css, $manager, false, '/pinegrap/'), 'below Designer');
	pg_assert_same(null, pg_explorer_design_file_tools(array('design' => '0') + $css, $designer, false, '/pinegrap/'), 'not a design file');
}

// The Theme value is saved as Edit Design File saved it, else kept.
function test_file_window_design_file_save_theme()
{
	$designer = array('role' => 1);
	$file = array('design' => '1');

	pg_assert_same('1', pg_explorer_file_save_theme(array('theme' => '1'), $designer, $file, 'css', false), 'on');
	pg_assert_same('0', pg_explorer_file_save_theme(array('theme' => '0'), $designer, $file, 'CSS', false), 'off');
	pg_assert_same('0', pg_explorer_file_save_theme(array('theme' => 'yes'), $designer, $file, 'css', false), 'anything else is off');

	pg_assert_same(null, pg_explorer_file_save_theme(array(), $designer, $file, 'css', false), 'not sent: kept');
	pg_assert_same(null, pg_explorer_file_save_theme(array('theme' => '0'), $designer, $file, 'css', true), 'a system theme keeps its own');
	pg_assert_same(null, pg_explorer_file_save_theme(array('theme' => '1'), $designer, $file, 'js', false), 'saved under another kind');
	pg_assert_same(null, pg_explorer_file_save_theme(array('theme' => '1'), array('role' => 2), $file, 'css', false), 'below Designer');
	pg_assert_same(null, pg_explorer_file_save_theme(array('theme' => '1'), $designer, array('design' => '0'), 'css', false), 'not a design file');
}

// The handler reads the theme column, sends the tools and writes the value.
function test_file_window_design_file_handler()
{
	pg_assert_contains('files.theme,', file_window_design_file_test_source('view_folder_and_files_f.php'), 'the window\'s row reads the Theme column');

	$handler = file_window_design_file_test_source('includes/explorer/handle_file_window.php');
	pg_assert_contains("\$payload['design_tools'] = pg_explorer_design_file_tools(", $handler, 'explorer_file_get sends the tools');
	pg_assert_contains('$theme = pg_explorer_file_save_theme($request, $user, $file, $extension,', $handler, 'explorer_file_save reads the switch');
	pg_assert_contains('" . $theme_sql . "', $handler, 'and writes it with the row');
}

// The window draws the switch and the button, and sends the switch.
function test_file_window_design_file_window()
{
	$screen = file_window_design_file_test_source('view_folders.php');

	pg_assert_contains('id="file_edit_theme_wrap"', $screen, 'the Theme switch');
	pg_assert_contains("lang('Check if Design File should be included on All Themes screen and in Theme preview')", $screen, 'with the old hint');
	pg_assert_contains("themeBox.disabled = !!(themeTool && themeTool.locked);", $screen, 'locked for a system theme');
	pg_assert_contains("payload.theme = document.getElementById('file_edit_theme').checked ? '1' : '0';", $screen, 'Save sends it');
	pg_assert_contains("theme: document.getElementById('file_edit_theme').checked,", $screen, 'a change makes the window unsaved');
	pg_assert_contains('data-file-tool="design_editor"', $screen, 'the editor button in the head\'s slot');
	pg_assert_contains("case 'design_editor':", $screen, 'which opens the editor');
	pg_assert_contains('toast(L.design_editor_save_first, false)', $screen, 'not over unsaved changes');
}

// The code editors come back to the file window: the breadcrumb names the
// file and opens its window, a copy opens in the window (a theme's CSS copy
// in Edit Theme), and Save and close returns to the window with its notice.
function test_file_window_design_file_editors_return_to_the_window()
{
	foreach (array('edit_javascript.php', 'editor_edit_file.php') as $editor) {
		$source = file_window_design_file_test_source($editor);

		pg_assert_contains("array('label' => \$file_name, 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php?file=' . \$id . '&window=1'),", $source, $editor . ': the breadcrumb opens the window');
		pg_assert_contains("'/view_folders.php?file=' . \$new_file_id . '&window=1');", $source, $editor . ': the copy opens in the window');
		pg_assert_contains("'/view_folders.php?file=' . \$id . '&window=1');", $source, $editor . ': Save and close returns to the window');
		pg_assert_same(2, substr_count($source, "new liveform('view_folder_and_files')"), $editor . ': both notices shown in the File Manager');
	}

	$css = file_window_design_file_test_source('edit_theme_css.php');
	pg_assert_contains("\$pg_breadcrumb_items[] = array('label' => \$file_name, 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php?file=' . \$id . '&window=1');", $css, 'the CSS editor\'s breadcrumb opens the window');
	pg_assert_contains("\$liveform = new liveform('view_folder_and_files');", $css, 'a CSS copy tells in the File Manager');

	$designer = file_window_design_file_test_source('theme_designer.php');
	pg_assert_contains("(\$file['theme'] ? '&from=edit_theme_file' : '')", $designer, 'the Theme Designer sends a plain CSS file to the editor without a screen to come back to');
}
