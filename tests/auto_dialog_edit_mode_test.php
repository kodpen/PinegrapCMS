<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a site page prints its auto dialogs: not over the page
 * editor's Edit mode, where a pop-up covered the regions being edited and
 * was remembered as seen by the editor's browser; a preview still opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_auto_dialogs_open_on_a_page_but_not_in_its_edit_mode()
{
	pg_assert_same(true, pg_auto_dialogs_open_in_mode('preview'), 'a page as visitors see it');
	pg_assert_same(false, pg_auto_dialogs_open_in_mode('edit'), 'not over the page editor');
	pg_assert_same(true, pg_auto_dialogs_open_in_mode(''), 'no mode reads as the page');
	pg_assert_same(true, pg_auto_dialogs_open_in_mode(null), 'no mode reads as the page');
}

function test_the_page_asks_the_mode_before_printing_the_enabled_dialogs()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$preview = strpos($source, "pg_auto_dialog_preview_id(\$_GET['preview_auto_dialog'] ?? null)");
	$asked = strpos($source, '} elseif (pg_auto_dialogs_open_in_mode($mode)) {');

	pg_assert_true($preview !== false, 'the preview branch is there');
	pg_assert_true(($asked !== false) && ($asked > $preview), 'the enabled dialogs are printed only where the mode allows, after the preview, which opens in either mode');
}

function test_the_list_names_a_one_time_popup_as_the_summary_does()
{
	// A frequency of 0 opens a pop-up once: the edit screen's Summary says
	// Once, the list's Frequency column was blank.
	pg_assert_same(lang('Once'), pg_auto_dialog_frequency_label(0), 'no frequency opens once');
	pg_assert_contains('24', pg_auto_dialog_frequency_label(24), 'the hours of a recurring pop-up');
	pg_assert_contains('pg_auto_dialog_frequency_label($frequency)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_auto_dialogs.php'), 'the list cell reads it');
}
