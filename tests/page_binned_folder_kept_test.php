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

function test_edit_page_offers_the_binned_folder()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');

	pg_assert_contains("pg_page_select_folder(\$form_values['folder'], \$stored_form_folder)", $source, 'Edit Page passes the folder the page is in');
	pg_assert_contains('pg_folder_options_keep_binned(', $auth, 'the page picker keeps a binned stored folder');
}
