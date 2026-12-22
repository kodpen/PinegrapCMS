<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Page's Folder select on a page whose folder is in the
 * Recycle Bin: the folder is offered, selected and marked, so a Save that
 * changes another field keeps the page in the bin, while a binned folder
 * the page is not in stays refused.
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

function test_folder_options_keep_a_binned_folder()
{
	$offered = '<option value="3">Pages</option><option value="4">Styles</option>';
	$kept = pg_folder_options_keep_binned($offered, 10, 'Old <Pages>', array(9, 10));

	pg_assert_same(0, strpos($kept, $offered), 'the offered folders come first, unchanged');
	pg_assert_contains('<option value="10" selected>', $kept, 'the binned folder the page is in is offered and selected');
	pg_assert_contains(h('Old <Pages>') . ' ' . lang('(in the Recycle Bin)'), $kept, 'its name is escaped and marked');
	pg_assert_same($offered, pg_folder_options_keep_binned($offered, 4, 'Styles', array(9, 10)), 'an offered folder adds nothing');
	pg_assert_same($offered, pg_folder_options_keep_binned($offered, 7, 'Live', array(9, 10)), 'a folder outside the bin adds nothing');
	pg_assert_same($offered, pg_folder_options_keep_binned($offered, 0, '', array(9, 10)), 'no folder adds nothing');
}

function test_page_save_keeps_a_binned_folder_and_refuses_another()
{
	// 1 root, 4 the Recycle Bin, 5 a folder sent to it, 6 a live folder.
	$rows = array(
		1 => array('folder_parent' => 0),
		4 => array('folder_parent' => 1),
		5 => array('folder_parent' => 4),
		6 => array('folder_parent' => 1),
	);

	pg_assert_same('', pg_page_form_folder_verdict('5', $rows, 0, 4, 5), 'a page in a binned folder keeps it');
	pg_assert_same('', pg_page_form_folder_verdict('6', $rows, 0, 4, 5), 'it may still move to a live folder');
	pg_assert_same('missing', pg_page_form_folder_verdict('5', $rows, 0, 4, 6), 'a live page cannot move into a binned folder');
	pg_assert_same('missing', pg_page_form_folder_verdict('4', $rows, 0, 4, 5), 'nor into the Recycle Bin itself');
}

function test_page_sent_to_the_bin_takes_no_other_folder()
{
	// 1 root, 2 the Workspace, 4 the Recycle Bin, 5 a folder sent to it, 6 and 7 live folders.
	$rows = array(
		1 => array('folder_parent' => 0),
		2 => array('folder_parent' => 1),
		4 => array('folder_parent' => 1),
		5 => array('folder_parent' => 4),
		6 => array('folder_parent' => 1),
		7 => array('folder_parent' => 6),
	);

	pg_assert_same('', pg_page_form_folder_verdict('4', $rows, 2, 4, 4), 'a binned page keeps the bin');
	pg_assert_same('binned', pg_page_form_folder_verdict('6', $rows, 2, 4, 4), 'it is not saved into a live folder');
	pg_assert_same('binned', pg_page_form_folder_verdict('1', $rows, 2, 4, 4), 'nor into the root');
	pg_assert_same('binned', pg_page_form_folder_verdict('5', $rows, 2, 4, 4), 'nor into a folder in the bin');
	pg_assert_same('', pg_page_form_folder_verdict('7', $rows, 2, 4, 6), 'a live page moves to a live folder');
	pg_assert_same('missing', pg_page_form_folder_verdict('4', $rows, 2, 4, 6), 'a live page is not saved into the bin');
	pg_assert_same('', pg_page_form_folder_verdict('6', $rows, 2, 0, 4), 'no bin on the site: nothing is binned');
	pg_assert_same('', pg_page_form_folder_verdict('6', $rows, 2, 4), 'a new page has no stored folder');
	pg_assert_contains('restore it', pg_page_form_binned_text());
}

function test_row_sent_to_the_bin_is_told_by_its_folder()
{
	pg_assert_true(pg_folder_holds_binned_row('4', 4), 'in the bin itself');
	pg_assert_false(pg_folder_holds_binned_row('5', 4), 'in a folder of the bin or elsewhere');
	pg_assert_false(pg_folder_holds_binned_row('0', 0), 'no bin');
}

function test_refused_form_draws_the_parked_name()
{
	pg_assert_same('pgbin_12_about', pg_binned_row_form_name('about', 'pgbin_12_about', 12), 'the name from before the bin gives way');
	pg_assert_same('team', pg_binned_row_form_name('team', 'pgbin_12_about', 12), 'another typed name stays');
	pg_assert_same('about', pg_binned_row_form_name('about', 'about', 12), 'a live row');
	pg_assert_same('about', pg_binned_row_form_name('about', 'pgbin_13_about', 12), 'the parked name of another row');
}

function test_every_folder_save_asks_for_a_binned_row()
{
	foreach (array('edit_page.php', 'edit_files.php', 'edit_theme_file.php', 'includes/explorer/handle_bulk_edit.php', 'includes/fn/page_bulk.php') as $file) {
		pg_assert_contains('pg_folder_holds_binned_row(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_edit_page_offers_the_binned_folder()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');

	pg_assert_contains("pg_page_select_folder(\$form_values['folder'], \$stored_form_folder)", $source, 'Edit Page passes the folder the page is in');
	pg_assert_contains('pg_folder_options_keep_binned(', $auth, 'the page picker keeps a binned stored folder');
}
