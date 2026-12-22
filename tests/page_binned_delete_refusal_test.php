<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Page's refusal to delete a page with submitted forms: a page
 * in the Recycle Bin is not told to move to another folder, which it cannot.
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

function test_submissions_refusal_names_a_way_that_is_open()
{
	$live = pg_page_form_submissions_text(false);
	$binned = pg_page_form_submissions_text(true);
	$move = 'You may archive this page by moving it to a private folder.';

	pg_assert_contains($move, $live, 'a live page may be archived');
	pg_assert_same(false, strpos($binned, $move), 'a page in the Recycle Bin takes no other folder');
	pg_assert_contains('All submitted forms for this page must be deleted before', $binned, 'it is told what is in the way');
	pg_assert_contains('stays in the Recycle Bin', $binned, 'and where it is until then');
}

function test_edit_page_asks_for_the_refusal()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');

	pg_assert_contains('pg_page_form_submissions_text(pg_folder_holds_binned_row($current_page_folder, pg_recycle_bin_folder_id()))', $source, 'the delete tells a binned page apart');
}
