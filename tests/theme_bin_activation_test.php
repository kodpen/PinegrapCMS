<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a theme in the Recycle Bin on Edit Theme and in the All Themes
 * list: it cannot be made the live theme, a live one may be switched off, and
 * Download File saves it under its own name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

function test_binned_theme_is_not_activated()
{
	$off = array('activated_desktop_theme' => '0', 'activated_mobile_theme' => '0');
	$desktop = array('activated_desktop_theme' => '1', 'activated_mobile_theme' => '');
	$both = array('activated_desktop_theme' => '1', 'activated_mobile_theme' => '1');

	pg_assert_same(array('activated_desktop_theme'), pg_theme_file_bin_activations($desktop, $off, 9, array(9, 10)), 'a theme in the Recycle Bin');
	pg_assert_same(array('activated_desktop_theme', 'activated_mobile_theme'), pg_theme_file_bin_activations($both, $off, 10, array('9', '10')), 'a theme in a folder below it');
	pg_assert_same(array(), pg_theme_file_bin_activations($both, $off, 4, array(9, 10)), 'a theme in a live folder');
	pg_assert_same(array(), pg_theme_file_bin_activations($both, $off, 4, array()), 'no Recycle Bin');
}

function test_binned_live_theme_keeps_or_loses_its_activation()
{
	$stored = array('activated_desktop_theme' => '1', 'activated_mobile_theme' => '0');

	pg_assert_same(array(), pg_theme_file_bin_activations(array('activated_desktop_theme' => '1'), $stored, 9, array(9)), 'kept while another field changes');
	pg_assert_same(array(), pg_theme_file_bin_activations(array('activated_desktop_theme' => ''), $stored, 9, array(9)), 'switched off');
	pg_assert_same(array('activated_mobile_theme'), pg_theme_file_bin_activations(array('activated_desktop_theme' => '1', 'activated_mobile_theme' => '1'), $stored, 9, array(9)), 'the other device type is refused');
}

function test_theme_save_list_and_screen_ask_it()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/theme_list_edit.php');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_theme_file.php');

	pg_assert_contains('$liveform->mark_error($field, pg_theme_file_binned_activation_text())', $save, 'the shared save refuses it with its reason');
	pg_assert_contains('pg_theme_file_bin_activations(', $list, 'the list offers no switch for it');
	pg_assert_contains('pg_theme_file_bin_activations(', $screen, 'the screen offers no switch for it');
	pg_assert_contains('h(pg_theme_file_binned_activation_text())', $screen, 'the screen says why');
}

function test_binned_theme_downloads_under_its_own_name()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_theme_file.php');

	pg_assert_contains('($theme_binned ? \' download="\' . h($shown_name) . \'"\'', $screen, 'the saved file carries the shown name');
}
