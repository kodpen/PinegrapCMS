<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of a page or theme in the Recycle Bin on the edit
 * screens and lists: shown as its own, never as the parked "pgbin_<id>_"
 * one, and not changed by a save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');

function test_binned_row_is_shown_under_its_own_name()
{
	pg_assert_same('about', pg_row_shown_name('pgbin_12_about', 12, 4, 4), 'a page in the bin');
	pg_assert_same('site.css', pg_row_shown_name('pgbin_7_site.css', '7', '4', 4), 'a theme in the bin');
	pg_assert_same('pgbin_13_about', pg_row_shown_name('pgbin_13_about', 12, 4, 4), 'the prefix of another row is part of the name');
	pg_assert_same('about', pg_row_shown_name('about', 12, 4, 4), 'a row the bin did not park');
	pg_assert_same('pgbin_12_about', pg_row_shown_name('pgbin_12_about', 12, 6, 4), 'a live row shows the name it is stored under');
	pg_assert_same('pgbin_12_about', pg_row_shown_name('pgbin_12_about', 12, 0, 0), 'no bin on the site');
}

function test_binned_row_takes_no_other_name()
{
	pg_assert_false(pg_binned_row_renamed('about', 'pgbin_12_about', 12, 4, 4), 'its own name, as the form shows it');
	pg_assert_false(pg_binned_row_renamed(' about ', 'pgbin_12_about', 12, 4, 4), 'spaces around it');
	pg_assert_false(pg_binned_row_renamed('pgbin_12_about', 'pgbin_12_about', 12, 4, 4), 'the parked name');
	pg_assert_true(pg_binned_row_renamed('team', 'pgbin_12_about', 12, 4, 4), 'another name');
	pg_assert_true(pg_binned_row_renamed('pgbin_13_about', 'pgbin_12_about', 12, 4, 4), 'the parked name of another row');
	pg_assert_false(pg_binned_row_renamed('team', 'about', 12, 6, 4), 'a live row may be renamed');
	pg_assert_false(pg_binned_row_renamed('team', 'about', 12, 0, 0), 'no bin on the site');
}

function test_binned_folder_is_offered_under_its_own_name()
{
	$kept = pg_folder_options_keep_binned('', 10, 'pgbin_10_Docs', array(9, 10));

	pg_assert_contains('>Docs ' . lang('(in the Recycle Bin)') . '<', $kept);
	pg_assert_same(false, strpos($kept, 'pgbin_'), 'the parked name is not drawn');
}

function test_linked_binned_page_is_named_by_its_own_name()
{
	pg_assert_same('<a href="/pgbin_12_about">about</a>', pg_page_subnav_link('pgbin_12_about', '/', 12), 'the address stays the stored one');
}

function test_edit_page_save_writes_the_stored_name_back()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	$folder = strpos($source, 'pg_page_form_refuse($liveform, pg_page_form_folder_errors(');
	$refusal = strpos($source, 'pg_binned_row_renamed($name, $current_page_name');
	$kept = strpos($source, '$name = $page_binned ? $current_page_name : $clean_name[\'name\'];');
	$update = strpos($source, "page_name = '\" . escape(\$name)");

	pg_assert_true(($folder !== false) && ($folder < $refusal) && ($refusal < $kept) && ($kept < $update), 'folder, then name refused, then the stored name written');
	pg_assert_contains("array('label' => \$page_shown_name)", $source, 'the breadcrumb');
	pg_assert_contains('restore it', pg_page_form_binned_name_text());
}

function test_theme_save_writes_the_stored_name_back()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/theme_file_form.php');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_theme_file.php');

	pg_assert_contains('pg_binned_row_renamed(', $form, 'another name is refused');
	pg_assert_contains("\$name = \$binned ? \$original_name : prepare_file_name(", $form, 'the stored name is written, so the file is not renamed');
	pg_assert_contains("array('label' => \$shown_name)", $screen, 'the breadcrumb');
	pg_assert_contains('restore it', pg_theme_file_binned_name_text());
}

function test_screens_of_a_binned_page_show_its_own_name()
{
	foreach (array('edit_page.php', 'edit_theme_file.php', 'edit_page_layout.php', 'generate_layout.php', 'view_fields.php', 'includes/fn/page_list.php', 'includes/fn/theme_list_edit.php') as $file) {
		pg_assert_contains('pg_row_shown_name(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_theme_designer_opens_no_binned_theme()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/theme_designer.php');

	pg_assert_contains('pg_design_files_bin_where()', substr($source, 0, (int) strpos($source, 'system_theme_css_rules WHERE file_id')), 'before anything is read or written');
}

function test_toolbar_names_a_linked_binned_page_by_its_own_name()
{
	pg_assert_same(
		array('label' => 'Next Page', 'text' => 'about', 'url' => '/site/pgbin_12_about'),
		pg_page_fact_page('Next Page', 'pgbin_12_about', '/site/', 12),
		'the address stays the stored one');
	pg_assert_same('pgbin_13_about', pg_page_fact_page('Skip Page', 'pgbin_13_about', '/', 12)['text'], 'the prefix of another row is part of the name');
}
